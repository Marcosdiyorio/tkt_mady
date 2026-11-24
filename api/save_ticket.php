<?php
/**
 * POST /api/save_ticket.php — alta de tickets (contrato § 4.5).
 * modo=rapido (default): cualquier usuario logueado, cargado_por_ia=1.
 * modo=completo: solo admin, cargado_por_ia=0.
 */

declare(strict_types=1);

require_once __DIR__ . '/../inc/auth.php';
require_once __DIR__ . '/../inc/tickets.php';

/** Log acotado: nunca se escriben SQL, credenciales ni datos del ticket. */
function save_ticket_log_error(string $context, Throwable $e): void
{
    $dir = dirname(__DIR__) . '/storage/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $line = sprintf(
        "[%s] %s error=%s\n",
        date('Y-m-d H:i:s'),
        $context,
        get_class($e)
    );
    @file_put_contents($dir . '/app.log', $line, FILE_APPEND | LOCK_EX);
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    json_error('method_not_allowed', 'Método no permitido.', 405);
}

$user = require_login();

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

$modo = isset($input['modo']) && is_scalar($input['modo']) ? trim((string) $input['modo']) : 'rapido';
if ($modo === '') {
    $modo = 'rapido';
}
if (!in_array($modo, ['rapido', 'completo'], true)) {
    json_error('validation', 'El modo debe ser "rapido" o "completo".', 422, [
        'modo' => 'Modo no reconocido.',
    ]);
}

if ($modo === 'completo') {
    require_admin();
}

try {
    $ticket = ticket_create($input, $user, $modo === 'completo');
} catch (TicketValidationException $e) {
    json_error('validation', $e->getMessage(), 422, $e->fields);
} catch (TicketForbiddenException $e) {
    json_error('forbidden', 'No tenés permisos para realizar esta acción.', 403);
} catch (Throwable $e) {
    save_ticket_log_error('save_ticket', $e);
    json_error('server_error', 'No se pudo guardar el ticket. Intentá nuevamente.', 500);
}

json_response(['ok' => true, 'ticket' => $ticket]);
