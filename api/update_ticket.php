<?php
/**
 * POST /api/update_ticket.php — edición de tickets (contrato § 4.6).
 * Solo admin + CSRF. No permite cambiar id ni creado_por.
 */

declare(strict_types=1);

require_once __DIR__ . '/../inc/auth.php';
require_once __DIR__ . '/../inc/tickets.php';

/** Log acotado: nunca se escriben SQL, credenciales ni datos del ticket. */
function update_ticket_log_error(string $context, Throwable $e): void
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

$user = require_admin();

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

$id = isset($input['id']) && is_scalar($input['id']) ? trim((string) $input['id']) : '';
if ($id === '' || preg_match('/^T[0-9]{4,}$/', $id) !== 1) {
    json_error('validation', 'Identificador de ticket inválido.', 422, [
        'id' => 'El ID debe tener formato T0001.',
    ]);
}

if (ticket_fetch($id) === null) {
    json_error('not_found', 'No existe el ticket solicitado.', 404);
}

try {
    $ticket = ticket_update($id, $input, $user);
} catch (TicketValidationException $e) {
    json_error('validation', $e->getMessage(), 422, $e->fields);
} catch (TicketForbiddenException $e) {
    json_error('forbidden', 'No tenés permisos para realizar esta acción.', 403);
} catch (TicketConflictException $e) {
    json_error('conflict', $e->getMessage(), 409);
} catch (Throwable $e) {
    update_ticket_log_error('update_ticket', $e);
    json_error('server_error', 'No se pudo actualizar el ticket. Intentá nuevamente.', 500);
}

json_response(['ok' => true, 'ticket' => $ticket]);
