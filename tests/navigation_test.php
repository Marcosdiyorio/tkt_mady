<?php
/**
 * Test HTTP de navegación anti-lock (WP-93, contrato § 14.5).
 * Login admin con curl/cookie jar; verifica no-store, ausencia de
 * warnings/notices y 20 requests rápidos al dashboard sin 5xx.
 * Uso: docker compose exec -T web php tests/navigation_test.php
 */
declare(strict_types=1);

require_once __DIR__ . '/../inc/config.php';

$GLOBALS['nav_passed'] = 0;
$GLOBALS['nav_failed'] = 0;

if (!function_exists('nav_check')) {
    function nav_check(string $label, bool $ok, string $detail = ''): void
    {
        echo ($ok ? 'OK   ' : 'FAIL ') . $label
            . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
        $GLOBALS['nav_passed'] += $ok ? 1 : 0;
        $GLOBALS['nav_failed'] += $ok ? 0 : 1;
    }
}

/** @return array{status:int,body:string,headers:string,error:string} */
if (!function_exists('nav_http')) {
    function nav_http(string $url, string $cookieJar = '', ?array $post = null, int $timeout = 10): array
    {
        $ch = curl_init($url);
        $headers = [];
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => false,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_PROXY => '',
            CURLOPT_NOPROXY => '*',
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers): int {
                $headers[] = $line;

                return strlen($line);
            },
        ];
        if ($cookieJar !== '') {
            $options[CURLOPT_COOKIEJAR] = $cookieJar;
            $options[CURLOPT_COOKIEFILE] = $cookieJar;
        }
        if ($post !== null) {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = http_build_query($post, '', '&', PHP_QUERY_RFC3986);
        }
        curl_setopt_array($ch, $options);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = (string) curl_error($ch);
        curl_close($ch);

        return [
            'status' => $status,
            'body' => is_string($body) ? $body : '',
            'headers' => implode('', $headers),
            'error' => $error,
        ];
    }
}

if (!function_exists('nav_header_has')) {
    function nav_header_has(array $response, string $name, string $needle): bool
    {
        foreach (explode("\r\n", $response['headers']) as $line) {
            if (stripos($line, $name . ':') === 0 && stripos($line, $needle) !== false) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('nav_cache_control')) {
    function nav_cache_control(array $response): string
    {
        foreach (explode("\r\n", $response['headers']) as $line) {
            if (stripos($line, 'Cache-Control:') === 0) {
                return trim($line);
            }
        }

        return '(sin header Cache-Control)';
    }
}

if (!function_exists('nav_has_diagnostics')) {
    function nav_has_diagnostics(string $body): bool
    {
        foreach (['Warning:', 'Notice:', 'Deprecated:', 'Fatal error:', 'Parse error:'] as $needle) {
            if (stripos($body, $needle) !== false) {
                return true;
            }
        }

        return false;
    }
}

// --- Descubrir la base URL (dentro del contenedor Apache escucha en :80) ------
$candidates = ['http://127.0.0.1', 'http://localhost'];
$configuredUrl = trim((string) config('app.url', ''));
if ($configuredUrl !== '') {
    $candidates[] = rtrim($configuredUrl, '/');
}
$candidates[] = 'http://127.0.0.1:8090';

$base = '';
foreach ($candidates as $candidate) {
    $probe = nav_http(rtrim($candidate, '/') . '/index.php', '', null, 5);
    if ($probe['error'] === '' && $probe['status'] === 200) {
        $base = rtrim($candidate, '/');
        break;
    }
}
nav_check('servidor web alcanzable', $base !== '', 'probados: ' . implode(', ', $candidates));

if ($base === '') {
    echo PHP_EOL . 'Resultado: ' . $GLOBALS['nav_passed'] . ' OK, ' . $GLOBALS['nav_failed'] . ' FAIL' . PHP_EOL;
    exit(1);
}

// --- Login admin con cookie jar ----------------------------------------------
$jar = (string) tempnam(sys_get_temp_dir(), 'tktnav');
if ($jar === '' || !is_writable($jar)) {
    nav_check('cookie jar temporal escribible', false, $jar);
    echo PHP_EOL . 'Resultado: ' . $GLOBALS['nav_passed'] . ' OK, ' . $GLOBALS['nav_failed'] . ' FAIL' . PHP_EOL;
    exit(1);
}

$loginPage = nav_http($base . '/index.php', $jar);
nav_check('GET /index.php -> 200', $loginPage['status'] === 200, (string) $loginPage['status']);
$csrf = '';
if (preg_match('/name="_csrf"[^>]*value="([a-f0-9]{64})"/', $loginPage['body'], $matches) === 1) {
    $csrf = $matches[1];
}
nav_check('CSRF del login (64 hex)', strlen($csrf) === 64);

$auth = nav_http($base . '/api/auth.php', $jar, [
    'username' => 'admin',
    'password' => 'admin123',
    '_csrf' => $csrf,
]);
nav_check('POST /api/auth.php -> 303', $auth['status'] === 303, (string) $auth['status']);
nav_check('redirect del login a /dashboard.php',
    stripos($auth['headers'], 'Location: /dashboard.php') !== false);

// --- no-store y sin diagnósticos ---------------------------------------------
$clients = nav_http($base . '/api/get_clients.php?recent=1', $jar);
nav_check('api/get_clients.php -> 200', $clients['status'] === 200, (string) $clients['status']);
nav_check('get_clients Cache-Control: no-store',
    nav_header_has($clients, 'Cache-Control', 'no-store'), nav_cache_control($clients));
nav_check('get_clients sin warnings/notices', !nav_has_diagnostics($clients['body']));

$dashboard = nav_http($base . '/dashboard.php', $jar);
nav_check('dashboard.php -> 200', $dashboard['status'] === 200, (string) $dashboard['status']);
nav_check('dashboard Cache-Control: no-store',
    nav_header_has($dashboard, 'Cache-Control', 'no-store'), nav_cache_control($dashboard));
nav_check('dashboard sin warnings/notices', !nav_has_diagnostics($dashboard['body']));

// --- 20 requests rápidos sin 5xx --------------------------------------------
$started = microtime(true);
$serverErrors = 0;
for ($i = 0; $i < 20; $i += 1) {
    $response = nav_http($base . '/dashboard.php', $jar, null, 5);
    if ($response['status'] >= 500 || $response['status'] === 0) {
        $serverErrors += 1;
    }
}
$elapsed = round((microtime(true) - $started) * 1000);
nav_check('20 requests rápidos a dashboard.php sin 5xx', $serverErrors === 0,
    '5xx/timeouts=' . $serverErrors . ' ms=' . $elapsed);

// --- Concurrencia con IA: cobertura estática + límite documentado -------------
$quick = (string) file_get_contents(__DIR__ . '/../api/quick_ticket.php');
$releasePos = strpos($quick, 'session_release(');
$groqPos = strpos($quick, 'groq_suggest(');
nav_check('lock liberado antes de Groq (análisis estático)',
    $releasePos !== false && $groqPos !== false && $releasePos < $groqPos);
echo 'INFO  No se simula una request lenta de IA: con GROQ_FAKE=1 la respuesta es '
    . 'determinística y el contrato no permite agregar sleeps ni endpoints de '
    . 'prueba en producción. La no contención se cubre con el orden estático y '
    . 'el smoke de 20 requests.' . PHP_EOL;

@unlink($jar);

echo PHP_EOL . 'Resultado: ' . $GLOBALS['nav_passed'] . ' OK, ' . $GLOBALS['nav_failed'] . ' FAIL' . PHP_EOL;
exit($GLOBALS['nav_failed'] === 0 ? 0 : 1);
