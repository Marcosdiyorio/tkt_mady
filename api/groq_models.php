<?php
/**
 * POST /api/groq_models.php — consulta de modelos de Groq (contrato § 4.4).
 * Solo admin + CSRF. La api_key recibida se usa en la consulta y no se guarda.
 */

declare(strict_types=1);

require_once __DIR__ . '/../inc/auth.php';
require_once __DIR__ . '/../inc/groq.php';

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    json_error('method_not_allowed', 'Método no permitido.', 405);
}

require_admin();

$raw = file_get_contents('php://input');
$input = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : [];
if (!is_array($input)) {
    json_error('invalid_json', 'El cuerpo de la solicitud debe ser JSON válido.', 400);
}

// La librería CSRF ya acepta X-CSRF-Token; también permitimos _csrf en el JSON.
if (isset($input['_csrf']) && is_string($input['_csrf']) && !isset($_POST['_csrf'])) {
    $_POST['_csrf'] = $input['_csrf'];
}
csrf_require();

$apiKey = isset($input['api_key']) && is_string($input['api_key'])
    ? trim($input['api_key'])
    : null;
if ($apiKey === '') {
    $apiKey = null;
}

try {
    $resultado = groq_models_fetch($apiKey, true);
} catch (GroqException $e) {
    json_error($e->errorCode, groq_error_message($e), $e->httpStatus);
} catch (Throwable $e) {
    groq_log(['error' => 'server_error_models']);
    json_error('server_error', 'No se pudieron consultar los modelos. Intentá nuevamente.', 500);
}

json_response(array_merge(['ok' => true], $resultado));
