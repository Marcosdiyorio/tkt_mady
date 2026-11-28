<?php
/**
 * POST /api/quick_ticket.php — sugerencia de carga rápida (contrato § 4.3).
 * Requiere sesión y CSRF. No acepta modelo ni key desde el cliente.
 */

declare(strict_types=1);

require_once __DIR__ . '/../inc/auth.php';
require_once __DIR__ . '/../inc/groq.php';

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    json_error('method_not_allowed', 'Método no permitido.', 405);
}

require_login();

$raw = file_get_contents('php://input');
$input = json_decode(is_string($raw) ? $raw : '', true);
if (!is_array($input)) {
    json_error('invalid_json', 'El cuerpo de la solicitud debe ser JSON válido.', 400);
}

// La librería CSRF ya acepta X-CSRF-Token; también permitimos _csrf en el JSON.
if (isset($input['_csrf']) && is_string($input['_csrf']) && !isset($_POST['_csrf'])) {
    $_POST['_csrf'] = $input['_csrf'];
}
csrf_require();

$errors = [];

$clienteId = $input['cliente_id'] ?? null;
if (is_int($clienteId)) {
    $clienteId = $clienteId > 0 ? $clienteId : null;
} elseif (is_string($clienteId) && preg_match('/^[1-9][0-9]*$/', trim($clienteId)) === 1) {
    $clienteId = (int) trim($clienteId);
} else {
    $clienteId = null;
}
if ($clienteId === null) {
    $errors['cliente_id'] = 'Seleccioná un cliente válido.';
}

$texto = isset($input['texto']) && is_scalar($input['texto']) ? trim((string) $input['texto']) : '';
$longitud = function_exists('mb_strlen') ? mb_strlen($texto, 'UTF-8') : strlen($texto);
$maxTexto = (int) config('groq.max_text_chars', 5000);
if ($longitud < 10 || $longitud > $maxTexto) {
    $errors['texto'] = 'El texto debe tener entre 10 y ' . $maxTexto . ' caracteres.';
}

if ($errors !== []) {
    json_error('validation', 'Revisá los campos marcados.', 422, $errors);
}

// Rate limit de la app: 10 procesamientos por minuto y sesión.
$ahora = time();
$llamadas = $_SESSION['_groq_calls'] ?? [];
$recientes = [];
if (is_array($llamadas)) {
    foreach ($llamadas as $timestamp) {
        if (is_numeric($timestamp) && (int) $timestamp > $ahora - 60) {
            $recientes[] = (int) $timestamp;
        }
    }
}
if (count($recientes) >= 10) {
    json_error('rate_limit', 'Demasiados procesamientos en un minuto. Esperá un momento e intentá de nuevo.', 429);
}
$recientes[] = $ahora;
$_SESSION['_groq_calls'] = $recientes;

// El rate limit ya quedó registrado. Groq puede tardar hasta 25 s: liberar el
// lock de sesión antes de la llamada permite que otras pestañas naveguen.
session_release();

try {
    $resultado = groq_suggest($clienteId, $texto, (bool) config('groq.fake', false));
} catch (GroqException $e) {
    json_error($e->errorCode, groq_error_message($e), $e->httpStatus);
} catch (Throwable $e) {
    groq_log(['error' => 'server_error']);
    json_error('server_error', 'No se pudo generar la sugerencia. Intentá nuevamente.', 500);
}

json_response([
    'ok' => true,
    'sugerencia' => $resultado['sugerencia'],
    'meta' => $resultado['meta'],
]);
