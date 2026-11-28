<?php
/**
 * tkt Mady — test de vista de carga rápida v4 (WP-91).
 *
 * CLI + HTTP autenticado: hace login real de admin por curl/cookie jar y
 * verifica que carga_rapida.php conserve los IDs del contrato y que el CSS
 * de página aplique el ritmo vertical de 12 px sin el margen extra del
 * picker. Contrato: docs/contratos.md § 14.4 / plan.md § 11.
 *
 * Uso: docker compose exec -T web php tests/carga_rapida_view_test.php
 * Sale 0 si todo pasa, 1 si hay fallas. No escribe en la base.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../inc/config.php';

$crv_pass = 0;
$crv_fail = 0;
$crv_tmp = [];
$crv_php_errors = [];

/** Imprime el resultado de una verificación y lleva el conteo. */
function crv_check(string $label, bool $ok, string $detail = ''): void
{
    global $crv_pass, $crv_fail;
    echo ($ok ? 'OK   ' : 'FAIL ') . $label
        . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
    if ($ok) {
        $crv_pass++;
    } else {
        $crv_fail++;
    }
}

/** Crea un archivo temporal y lo registra para limpiar al final. */
function crv_temp(string $prefix): string
{
    global $crv_tmp;
    $path = @tempnam(sys_get_temp_dir(), $prefix);
    if ($path === false) {
        $path = sys_get_temp_dir() . '/' . $prefix . bin2hex(random_bytes(6));
    }
    $crv_tmp[] = $path;

    return $path;
}

function crv_cleanup(): void
{
    global $crv_tmp;
    foreach ($crv_tmp as $path) {
        @unlink($path);
    }
    $crv_tmp = [];
}
register_shutdown_function('crv_cleanup');

/**
 * Request HTTP con cabeceras y cuerpo separados.
 *
 * @param array<string,string> $post
 * @return array{status:int,headers:string,body:string,error:string}
 */
function crv_request(string $url, ?string $cookieJar = null, array $post = []): array
{
    $ch = curl_init($url);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_PROXY => '',
    ];
    if ($cookieJar !== null) {
        $options[CURLOPT_COOKIEJAR] = $cookieJar;
        $options[CURLOPT_COOKIEFILE] = $cookieJar;
    }
    if ($post !== []) {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = http_build_query($post, '', '&', PHP_QUERY_RFC3986);
    }
    curl_setopt_array($ch, $options);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = (string) curl_error($ch);
    curl_close($ch);

    $raw = is_string($raw) ? $raw : '';
    $pos = strpos($raw, "\r\n\r\n");
    if ($pos === false) {
        return ['status' => $status, 'headers' => $raw, 'body' => '', 'error' => $error];
    }

    return [
        'status' => $status,
        'headers' => substr($raw, 0, $pos),
        'body' => substr($raw, $pos + 4),
        'error' => $error,
    ];
}

/** Devuelve el valor de una cabecera (comparación insensible a mayúsculas). */
function crv_header(string $block, string $name): string
{
    foreach (preg_split('/\R/', $block) ?: [] as $line) {
        if (stripos($line, $name . ':') === 0) {
            return trim(substr($line, strlen($name) + 1));
        }
    }

    return '';
}

/** Detecta textos de warning/notice en el HTML devuelto por Apache/PHP. */
function crv_body_has_php_error(string $body): bool
{
    return preg_match(
        '/(?:<b>)?(?:Warning|Notice|Deprecated|Fatal error|Parse error)(?::|\s)/i',
        $body
    ) === 1;
}

// Captura warnings/notices del propio proceso de test como falla explícita.
set_error_handler(static function (int $severity, string $message): bool {
    global $crv_php_errors;
    if (in_array($severity, [E_WARNING, E_NOTICE, E_USER_WARNING, E_USER_NOTICE, E_DEPRECATED, E_USER_DEPRECATED], true)) {
        $crv_php_errors[] = $severity . ': ' . $message;
    }

    return false;
});

// --- Descubrir la base URL (dentro del contenedor Apache escucha en :80) -----
$candidates = ['http://127.0.0.1', 'http://localhost'];
$configuredUrl = trim((string) config('app.url', ''));
if ($configuredUrl !== '') {
    $candidates[] = rtrim($configuredUrl, '/');
}
$candidates[] = 'http://127.0.0.1:8090';

$base = '';
foreach ($candidates as $candidate) {
    $probe = crv_request(rtrim($candidate, '/') . '/index.php');
    if ($probe['error'] === '' && $probe['status'] === 200) {
        $base = rtrim($candidate, '/');
        break;
    }
}
crv_check('servidor web alcanzable', $base !== '', 'probados: ' . implode(', ', $candidates));

$body = '';
$headers = '';
if ($base !== '') {
    // --- Login real de admin (curl + cookie jar, como tests/export_test.php) --
    $cookieJar = crv_temp('tkt_crv_cookie_');
    file_put_contents($cookieJar, '');

    $loginPage = crv_request($base . '/index.php', $cookieJar);
    crv_check('GET /index.php', $loginPage['status'] === 200 && $loginPage['error'] === '',
        'status=' . $loginPage['status'] . ' error=' . $loginPage['error']);
    preg_match('/name="_csrf"\s+value="([a-f0-9]+)"/', $loginPage['body'], $matches);
    $csrf = $matches[1] ?? '';
    crv_check('token CSRF obtenido del login', $csrf !== '');
    crv_check('login sin warnings/notices', !crv_body_has_php_error($loginPage['body']));

    $loginPost = crv_request($base . '/api/auth.php', $cookieJar, [
        'username' => 'admin',
        'password' => 'admin123',
        '_csrf' => $csrf,
    ]);
    crv_check('login admin (303 a dashboard)',
        $loginPost['status'] === 303
        && stripos(crv_header($loginPost['headers'], 'Location'), '/dashboard.php') !== false,
        'status=' . $loginPost['status'] . ' location=' . crv_header($loginPost['headers'], 'Location'));

    // --- Vista de carga rápida ------------------------------------------------
    $view = crv_request($base . '/carga_rapida.php', $cookieJar);
    $status = $view['status'];
    $body = $view['body'];
    $headers = $view['headers'];
    crv_check('GET carga_rapida.php status 200', $status === 200 && $view['error'] === '',
        'status=' . $status . ' error=' . $view['error']);

    foreach (['cliente-picker', 'cliente_id', 'texto', 'btnProcess', 'btnSave'] as $id) {
        crv_check('conserva id="' . $id . '"', strpos($body, 'id="' . $id . '"') !== false);
    }

    preg_match('/<textarea\b[^>]*\bid="texto"[^>]*>/i', $body, $textareaMatch);
    $textoTags = $textareaMatch[0] ?? '';
    crv_check('#texto conserva rows="6"', $textoTags !== ''
        && preg_match('/\brows="6"/', $textoTags) === 1,
        'tag=' . substr($textoTags, 0, 160));

    crv_check('respuesta sin warnings/notices', !crv_body_has_php_error($body));
} else {
    crv_check('GET carga_rapida.php status 200', false, 'sin base URL');
}

// --- CSS de la página: ritmo vertical y sin margen extra del picker ----------
$cssPath = __DIR__ . '/../assets/css/pages/carga-rapida.css';
$css = is_file($cssPath) ? (string) @file_get_contents($cssPath) : '';
crv_check('carga-rapida.css legible', $css !== '');

// El margen de 18 px del picker debe estar eliminado: ningún bloque que
// mencione .qr-client-field puede declarar margin-bottom: 18px.
crv_check('sin margin-bottom: 18px en .qr-client-field',
    preg_match('/\.qr-client-field\s*\{[^}]*margin-bottom\s*:\s*18px/s', $css) !== 1);

crv_check('ritmo vertical con gap: 12px',
    preg_match('/\.qr-page\s+\.qr-left\s*\{[^}]*gap\s*:\s*12px/s', $css) === 1
    && strpos($css, 'gap: 12px') !== false);

restore_error_handler();
crv_check('sin warnings/notices en el proceso del test', $crv_php_errors === [],
    implode(' | ', $crv_php_errors));

echo PHP_EOL . 'Resumen: ' . $crv_pass . ' OK, ' . $crv_fail . ' FAIL' . PHP_EOL;
exit($crv_fail === 0 ? 0 : 1);
