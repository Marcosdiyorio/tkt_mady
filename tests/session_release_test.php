<?php
/**
 * Test CLI de liberación del lock de sesión (WP-93, contrato § 14.5).
 * Verifica session_release() en memoria y, estáticamente, el orden en que se
 * llama respecto de Groq y del cierre automático.
 * Uso: docker compose exec -T web php tests/session_release_test.php
 */
declare(strict_types=1);

require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/helpers.php';

// Las comprobaciones de sesión se hacen antes de imprimir para no disparar
// headers_sent() en CLI.
ob_start();

$GLOBALS['sr_passed'] = 0;
$GLOBALS['sr_failed'] = 0;

if (!function_exists('sr_check')) {
    function sr_check(string $label, bool $ok, string $detail = ''): void
    {
        echo ($ok ? 'OK   ' : 'FAIL ') . $label
            . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
        $GLOBALS['sr_passed'] += $ok ? 1 : 0;
        $GLOBALS['sr_failed'] += $ok ? 0 : 1;
    }
}

if (!function_exists('sr_source')) {
    function sr_source(string $relative): string
    {
        $path = __DIR__ . '/../' . $relative;

        return is_file($path) ? (string) file_get_contents($path) : '';
    }
}

if (!function_exists('sr_order')) {
    /** True si $first aparece antes que $second dentro de $source. */
    function sr_order(string $source, string $first, string $second): bool
    {
        $a = strpos($source, $first);
        $b = strpos($source, $second);

        return $a !== false && $b !== false && $a < $b;
    }
}

// --- 1. Comportamiento en memoria --------------------------------------------
session_start_safe();
$_SESSION['sr_probe'] = 'conservado-en-memoria';
sr_check('sesión activa antes de liberar', session_status() === PHP_SESSION_ACTIVE);

session_release();
sr_check('session_release() deja session_status() != PHP_SESSION_ACTIVE',
    session_status() !== PHP_SESSION_ACTIVE);
sr_check('session_release() conserva $_SESSION en memoria',
    ($_SESSION['sr_probe'] ?? null) === 'conservado-en-memoria');

$warnings = [];
set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
    $warnings[] = $message;

    return true;
});
session_release(); // segunda llamada: sin sesión activa
restore_error_handler();
sr_check('session_release() es idempotente sin warnings', $warnings === [], implode(' | ', $warnings));

sr_check('session_release() sin sesión activa no lanza excepción',
    session_status() !== PHP_SESSION_ACTIVE);

// --- 2. Headers no-store definidos una sola vez ------------------------------
$helpers = sr_source('inc/helpers.php');
sr_check('inc/helpers.php define session_release()', strpos($helpers, 'function session_release(') !== false);
sr_check('inc/helpers.php define send_no_store_headers()', strpos($helpers, 'function send_no_store_headers(') !== false);
sr_check('inc/helpers.php emite no-store', strpos($helpers, 'no-store') !== false);
sr_check('session_start_safe() usa flag estático',
    strpos($helpers, 'static $sent') !== false && strpos($helpers, 'send_no_store_headers();') !== false);

// --- 3. Orden estático en los endpoints --------------------------------------
$quick = sr_source('api/quick_ticket.php');
sr_check('api/quick_ticket.php existe', $quick !== '');
sr_check('quick_ticket: session_release() antes de groq_suggest(',
    sr_order($quick, 'session_release(', 'groq_suggest('));
sr_check('quick_ticket: session_release() después de registrar el rate limit',
    sr_order($quick, "_SESSION['_groq_calls']", 'session_release('));

$auth = sr_source('api/auth.php');
sr_check('api/auth.php existe', $auth !== '');
sr_check('auth: session_release() antes de ticket_auto_close_if_needed(',
    sr_order($auth, 'session_release(', 'ticket_auto_close_if_needed('));
sr_check('auth: session_release() después de login_user()',
    sr_order($auth, 'login_user(', 'session_release('));
sr_check('auth: session_release() después de login_throttle_clear()',
    sr_order($auth, 'login_throttle_clear(', 'session_release('));

$response = sr_source('inc/response.php');
sr_check('inc/response.php llama session_release()', strpos($response, 'session_release(') !== false);
sr_check('inc/response.php emite no-store', strpos($response, 'no-store') !== false);

$clients = sr_source('api/get_clients.php');
sr_check('get_clients: session_release() después de require_login()',
    sr_order($clients, 'require_login(', 'session_release('));

ob_end_flush();
echo PHP_EOL . 'Resultado: ' . $GLOBALS['sr_passed'] . ' OK, ' . $GLOBALS['sr_failed'] . ' FAIL' . PHP_EOL;
exit($GLOBALS['sr_failed'] === 0 ? 0 : 1);
