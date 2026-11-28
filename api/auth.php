<?php
/**
 * POST /api/auth.php — login público (contrato § 3 y § 4.1).
 * Acepta application/json o application/x-www-form-urlencoded.
 * Campos: username, password, _csrf.
 */
declare(strict_types=1);

require_once __DIR__ . '/../inc/auth.php';
require_once __DIR__ . '/../inc/ticket_workflow.php';

/** Redirect 303 (el helper global redirect() usa 302). */
$redirect303 = static function (string $url): never {
    $url = str_replace(["\r", "\n"], '', $url);
    if (!headers_sent()) {
        header('Location: ' . $url, true, 303);
    }
    exit;
};

// --- Entrada: JSON o form ----------------------------------------------------
$contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
$isJson = str_contains($contentType, 'application/json');

if ($isJson) {
    $raw = file_get_contents('php://input');
    $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
    $input = is_array($decoded) ? $decoded : [];
    // csrf_require() lee $_POST o la cabecera X-CSRF-Token; exponemos el
    // token del cuerpo JSON para que la verificación funcione igual.
    if (isset($input['_csrf']) && is_string($input['_csrf'])) {
        $_POST['_csrf'] = $input['_csrf'];
    }
} else {
    $input = $_POST;
}

// Todo POST exige CSRF (en contexto API la librería responde 422).
csrf_require();

$username = isset($input['username']) && is_string($input['username'])
    ? trim($input['username']) : '';
$password = isset($input['password']) && is_string($input['password'])
    ? $input['password'] : '';
// REMOTE_ADDR no se toma de cabeceras proxy: evita evadir el throttle.
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');

$genericMessage = 'Usuario o contraseña incorrectos';

// --- Throttle: 5 fallos por usuario+IP en 15 min -----------------------------
if (!login_throttle_check($username, $ip)) {
    $message = 'Demasiados intentos fallidos. Esperá 15 minutos e intentá de nuevo.';
    if ($isJson) {
        json_error('rate_limit', $message, 429);
    }
    flash('error', $message);
    $redirect303('/index.php?error=throttle');
}

// --- Credenciales ------------------------------------------------------------
// El mensaje es idéntico para usuario inexistente, inactivo o clave errónea:
// no se revela si el usuario existe. activo=1 se filtra en la consulta.
$user = null;
if ($username !== '' && $password !== '') {
    try {
        $stmt = db()->prepare(
            'SELECT id, username, rol, activo, password_hash FROM usuarios WHERE username = ? AND activo = 1 LIMIT 1'
        );
        $stmt->execute([$username]);
        $candidate = $stmt->fetch();
        if (is_array($candidate)
            && password_verify($password, (string) ($candidate['password_hash'] ?? ''))) {
            $user = $candidate;
        }
    } catch (Throwable) {
        // Un error de DB se trata como credenciales inválidas, sin detalle.
        $user = null;
    }
}

if ($user === null) {
    login_throttle_fail($username, $ip);
    if ($isJson) {
        json_error('invalid_credentials', $genericMessage, 401);
    }
    flash('error', $genericMessage);
    $redirect303('/index.php?error=1');
}

// --- Éxito -------------------------------------------------------------------
login_user($user);          // regenera ID de sesión y rota el token CSRF
login_throttle_clear($username, $ip);

// La sesión ya tiene todo lo necesario. El cierre automático puede tardar y no
// escribe en $_SESSION: se libera el lock antes de ejecutarlo.
session_release();

// Fallback de cierre automático (contrato § 12.7): una corrida por día con lock.
// Es best-effort: nunca agrega salida ni rompe un login que ya fue exitoso.
try {
    ticket_auto_close_if_needed();
} catch (Throwable $e) {
    if (function_exists('ticket_workflow_log')) {
        ticket_workflow_log('api/auth.php fallback error: ' . get_class($e));
    }
}

if ($isJson) {
    json_response([
        'ok' => true,
        'user' => [
            'id' => (int) $user['id'],
            'username' => (string) $user['username'],
            'rol' => (string) $user['rol'],
        ],
    ], 200);
}

$redirect303('/dashboard.php');
