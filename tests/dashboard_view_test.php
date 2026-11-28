<?php
/**
 * tkt Mady — test HTTP del dashboard v4 (WP-90).
 *
 * Uso: docker compose exec -T web php tests/dashboard_view_test.php
 *
 * Hace login de admin con curl + cookie jar y verifica, sobre el HTML real:
 * - dashboard.php responde 200 y los presets 7 / ano / todo responden 200.
 * - no quedan el hero ni la barra inferior (ni sus textos).
 * - están el toolbar, el chip, Personalizar y la lista de actividad con foco.
 * - el modal de filtros se conserva y hay un solo disparador.
 * - el HTML no trae warnings/notices de PHP.
 *
 * Solo lectura: no crea ni modifica tickets. Limpia su cookie jar al terminar.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (!extension_loaded('curl')) {
    fwrite(STDERR, 'FAIL extensión curl no disponible' . PHP_EOL);
    exit(1);
}

$GLOBALS['dash_pass'] = 0;
$GLOBALS['dash_fail'] = 0;

function dash_check(string $label, bool $ok, string $detail = ''): void
{
    echo ($ok ? 'OK   ' : 'FAIL ') . $label
        . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
    $GLOBALS['dash_pass'] += $ok ? 1 : 0;
    $GLOBALS['dash_fail'] += $ok ? 0 : 1;
}

/**
 * Request HTTP con cabeceras separadas del cuerpo.
 *
 * @return array{code:int, headers:string, body:string, error:string}
 */
function dash_request(string $url, ?string $cookieJar, string $method = 'GET', array $post = []): array
{
    $ch = curl_init();
    if ($ch === false) {
        return ['code' => 0, 'headers' => '', 'body' => '', 'error' => 'curl_init falló'];
    }

    $options = [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_NOPROXY => '*',
        CURLOPT_USERAGENT => 'tktmady-dashboard-view-test/1.0',
    ];
    if ($cookieJar !== null) {
        $options[CURLOPT_COOKIEJAR] = $cookieJar;
        $options[CURLOPT_COOKIEFILE] = $cookieJar;
    }
    if ($method === 'POST') {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = http_build_query($post);
    }
    curl_setopt_array($ch, $options);

    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $error = curl_error($ch);
    curl_close($ch);

    if (!is_string($raw)) {
        return ['code' => $code, 'headers' => '', 'body' => '', 'error' => $error];
    }

    return [
        'code' => $code,
        'headers' => substr($raw, 0, $headerSize),
        'body' => substr($raw, $headerSize),
        'error' => $error,
    ];
}

/** Texto visible del chip de período (sin el title). */
function dash_chip_text(string $html): ?string
{
    if (preg_match('~<span class="period-chip"[^>]*>([^<]*)</span>~', $html, $m) !== 1) {
        return null;
    }

    return trim($m[1]);
}

// --- Descubrir la base URL (dentro del contenedor sirve el puerto 80) ---------
$configured = getenv('DASH_TEST_BASE_URL');
$configured = is_string($configured) ? trim($configured) : '';
$candidates = $configured !== ''
    ? [$configured]
    : ['http://127.0.0.1', 'http://localhost', 'http://127.0.0.1:8090'];

$baseUrl = '';
foreach ($candidates as $candidate) {
    $probe = dash_request(rtrim($candidate, '/') . '/index.php', null);
    if ($probe['code'] === 200) {
        $baseUrl = rtrim($candidate, '/');
        break;
    }
}
dash_check('servidor web alcanzable', $baseUrl !== '', $baseUrl === ''
    ? 'ningún candidato respondió 200 en /index.php' : $baseUrl);
if ($baseUrl === '') {
    echo PHP_EOL . 'Resultado: ' . $GLOBALS['dash_pass'] . ' OK, '
        . ($GLOBALS['dash_fail'] + 1) . ' FAIL' . PHP_EOL;
    exit(1);
}

$jar = sys_get_temp_dir() . '/tktmady-dash-view-' . getmypid() . '-'
    . bin2hex(random_bytes(4)) . '.txt';
@touch($jar);

try {
    // --- Login admin con CSRF -------------------------------------------------
    $loginPage = dash_request($baseUrl . '/index.php', $jar);
    dash_check('GET /index.php -> 200', $loginPage['code'] === 200, (string) $loginPage['code']);

    $csrf = '';
    if (preg_match('/name="_csrf" value="([a-f0-9]{64})"/', $loginPage['body'], $m) === 1) {
        $csrf = $m[1];
    }
    dash_check('CSRF del login (64 hex)', strlen($csrf) === 64);

    $auth = dash_request($baseUrl . '/api/auth.php', $jar, 'POST', [
        'username' => 'admin',
        'password' => 'admin123',
        '_csrf' => $csrf,
    ]);
    dash_check('POST /api/auth.php -> 303', $auth['code'] === 303, (string) $auth['code']);
    dash_check('redirect del login a /dashboard.php',
        preg_match('~^Location:\s*/dashboard\.php\s*$~mi', $auth['headers']) === 1);

    // --- Vista principal ------------------------------------------------------
    $page = dash_request($baseUrl . '/dashboard.php', $jar);
    dash_check('dashboard.php -> 200', $page['code'] === 200, (string) $page['code']);
    dash_check('sin error de curl en dashboard.php', $page['error'] === '', $page['error']);
    $html = $page['body'];

    foreach (['Pulso de la operación', 'Lo que pasó', 'dash-hero', 'period-bar'] as $prohibido) {
        dash_check('HTML sin "' . $prohibido . '"', !str_contains($html, $prohibido));
    }
    foreach ([
        'dash-toolbar', 'period-chip', 'dashFilterOpen', 'activity-list',
        'tabindex="0"', 'role="region"', 'aria-label="Movimientos recientes"',
        'id="dashboardFilterModal"',
    ] as $necesario) {
        dash_check('HTML con "' . $necesario . '"', str_contains($html, $necesario));
    }

    dash_check('sin <h1> nuevo en el dashboard', preg_match('/<h1\b/i', $html) !== 1);
    dash_check('único disparador #dashFilterOpen',
        preg_match_all('/id="dashFilterOpen"/', $html) === 1);

    $toolbarPos = strpos($html, 'class="dash-toolbar"');
    $kpiPos = strpos($html, 'class="grid kpi-grid"');
    dash_check('toolbar antes de los KPIs', $toolbarPos !== false && $kpiPos !== false
        && $toolbarPos < $kpiPos);

    dash_check('chip visible = Últimos 30 días (default)',
        dash_chip_text($html) === 'Últimos 30 días', dash_chip_text($html) ?? 'sin chip');

    // --- Presets del modal por query string ----------------------------------
    foreach ([
        '7' => 'Últimos 7 días',
        'ano' => 'Este año',
        'todo' => 'Todo el histórico',
    ] as $preset => $esperado) {
        $resp = dash_request($baseUrl . '/dashboard.php?periodo=' . rawurlencode((string) $preset), $jar);
        dash_check('dashboard.php?periodo=' . $preset . ' -> 200',
            $resp['code'] === 200, (string) $resp['code']);
        $chip = dash_chip_text($resp['body']);
        dash_check('chip de ' . $preset . ' = ' . $esperado, $chip === $esperado,
            $chip ?? 'sin chip');
    }

    // --- Warnings/notices filtrados en el HTML --------------------------------
    $sospechosos = [];
    foreach ([
        '/<b>Warning<\/b>/i', '/\bWarning:/i', '/\bNotice:/i',
        '/\bDeprecated:/i', '/\bFatal error:/i', '/\bParse error:/i',
        '/\bStrict Standards:/i',
    ] as $patron) {
        if (preg_match($patron, $html) === 1) {
            $sospechosos[] = $patron;
        }
    }
    dash_check('sin warnings/notices en el HTML', $sospechosos === [],
        implode(', ', $sospechosos));
} finally {
    @unlink($jar);
}

echo PHP_EOL . 'Resultado: ' . $GLOBALS['dash_pass'] . ' OK, '
    . $GLOBALS['dash_fail'] . ' FAIL' . PHP_EOL;
exit($GLOBALS['dash_fail'] === 0 ? 0 : 1);
