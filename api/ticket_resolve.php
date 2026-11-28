<?php
/**
 * POST /api/ticket_resolve.php — resuelve un ticket abierto.
 * Admin y viewer; exige comentario (3–2000) y confirmación resolver=true.
 * Contrato: docs/contratos.md § 12.3 y § 12.5.
 */

declare(strict_types=1);

require_once __DIR__ . '/../inc/auth.php';
require_once __DIR__ . '/../inc/ticket_workflow.php';

/** Log acotado: nunca se escriben SQL, DSN ni datos del ticket. */
function ticket_resolve_log_error(string $context, Throwable $e): void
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

$ticketId = isset($input['ticket_id']) && is_scalar($input['ticket_id'])
    ? trim((string) $input['ticket_id']) : '';
if ($ticketId === '' || preg_match('/^T[0-9]{4,}$/', $ticketId) !== 1) {
    json_error('validation', 'Identificador de ticket inválido.', 422, [
        'ticket_id' => 'El ID debe tener formato T0001.',
    ]);
}
if (ticket_fetch($ticketId) === null) {
    json_error('not_found', 'No existe el ticket solicitado.', 404);
}

if (($input['resolver'] ?? null) !== true) {
    json_error('validation', 'Marcá Resolver para confirmar la resolución.', 422, [
        'resolver' => 'Marcá Resolver.',
    ]);
}

$comentario = $input['comentario'] ?? null;
if (!is_string($comentario)) {
    json_error('validation', 'Ingresá un comentario de resolución.', 422, [
        'comentario' => 'El comentario es obligatorio.',
    ]);
}

try {
    $resultado = ticket_resolve($ticketId, $comentario, $user);
} catch (TicketValidationException $e) {
    json_error('validation', $e->getMessage(), 422, $e->fields);
} catch (TicketForbiddenException $e) {
    json_error('forbidden', $e->getMessage(), 403);
} catch (TicketConflictException $e) {
    json_error('conflict', $e->getMessage(), 409);
} catch (Throwable $e) {
    ticket_resolve_log_error('ticket_resolve', $e);
    json_error('server_error', 'No se pudo resolver el ticket. Intentá nuevamente.', 500);
}

json_response([
    'ok' => true,
    'ticket' => $resultado['ticket'],
    'comentario' => $resultado['comentario'],
]);
