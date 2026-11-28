<?php
/**
 * GET /api/ticket_detail.php?id=T0001 — detalle del ticket para el modal ABM.
 * Contrato: docs/contratos.md § 12.3 y § 12.5.
 */

declare(strict_types=1);

require_once __DIR__ . '/../inc/auth.php';
require_once __DIR__ . '/../inc/catalogos.php';
require_once __DIR__ . '/../inc/ticket_workflow.php';

/** Log acotado: nunca se escriben SQL, DSN ni datos del ticket. */
function ticket_detail_log_error(string $context, Throwable $e): void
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

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'GET') {
    json_error('method_not_allowed', 'Método no permitido.', 405);
}

$user = require_login();

$id = isset($_GET['id']) && is_scalar($_GET['id']) ? trim((string) $_GET['id']) : '';
if ($id === '') {
    json_error('validation', 'El identificador del ticket es obligatorio.', 422, [
        'id' => 'Indicá el ticket que querés ver.',
    ]);
}
if (preg_match('/^T[0-9]{4,}$/', $id) !== 1) {
    json_error('validation', 'Identificador de ticket inválido.', 422, [
        'id' => 'El ID debe tener formato T0001.',
    ]);
}

try {
    $ticket = ticket_fetch($id);
    if ($ticket === null) {
        json_error('not_found', 'No existe el ticket solicitado.', 404);
    }

    // Cancelado es borrado lógico (contrato § 15): no revelar su existencia
    // a usuarios no admin. El admin sí puede abrirlo, pero el workflow ya
    // bloquea la edición porque el estado es final y bloquea_edicion.
    if (($ticket['estado'] ?? '') === 'Cancelado'
        && (($user['rol'] ?? '') !== 'admin')) {
        json_error('not_found', 'No existe el ticket solicitado.', 404);
    }

    $comentarios = ticket_comments($id);
    $estado = ticket_workflow_state_of($ticket);

    // Los catálogos activos alimentan los selects; estados no filtra por activo
    // (la tabla no tiene esa columna) y trae también bloquea_edicion.
    $catalogosBase = get_catalogos();

    // Si el ticket conserva un cliente que luego se desactivó, incluirlo en el
    // select para poder editarlo sin cambiarlo por otro.
    $clientes = $catalogosBase['clientes'] ?? [];
    $clienteActualId = (int) ($ticket['cliente_id'] ?? 0);
    if ($clienteActualId > 0) {
        $idsActivos = [];
        foreach ($clientes as $fila) {
            $idsActivos[] = (int) ($fila['id'] ?? 0);
        }
        if (!in_array($clienteActualId, $idsActivos, true)) {
            $actual = ticket_catalog_row('clientes', $clienteActualId, false);
            if (is_array($actual)) {
                $actual['nombre'] = (string) ($actual['nombre'] ?? '') . ' (inactivo)';
                $clientes[] = $actual;
            }
        }
    }

    $simple = static function (array $rows): array {
        $resultado = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $resultado[] = [
                'id' => (int) ($row['id'] ?? 0),
                'nombre' => (string) ($row['nombre'] ?? ''),
            ];
        }

        return $resultado;
    };
    $conColor = static function (array $rows): array {
        $resultado = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $resultado[] = [
                'id' => (int) ($row['id'] ?? 0),
                'nombre' => (string) ($row['nombre'] ?? ''),
                'color_hex' => ($row['color_hex'] ?? null) === null
                    ? null : (string) $row['color_hex'],
            ];
        }

        return $resultado;
    };
    $subtipos = static function (array $rows): array {
        $resultado = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $resultado[] = [
                'id' => (int) ($row['id'] ?? 0),
                'categoria_id' => (int) ($row['categoria_id'] ?? 0),
                'nombre' => (string) ($row['nombre'] ?? ''),
            ];
        }

        return $resultado;
    };
    $estados = static function (array $rows): array {
        $resultado = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $resultado[] = [
                'id' => (int) ($row['id'] ?? 0),
                'nombre' => (string) ($row['nombre'] ?? ''),
                'es_final' => (int) ($row['es_final'] ?? 0),
                'bloquea_edicion' => (int) ($row['bloquea_edicion'] ?? 0),
            ];
        }

        return $resultado;
    };

    $catalogos = [
        'clientes' => $simple($clientes),
        'categorias' => $simple($catalogosBase['categorias'] ?? []),
        'subtipos' => $subtipos($catalogosBase['subtipos'] ?? []),
        'proveedores' => $simple($catalogosBase['proveedores'] ?? []),
        'canales' => $simple($catalogosBase['canales'] ?? []),
        'prioridades' => $conColor($catalogosBase['prioridades'] ?? []),
        'estados' => $estados(get_catalogo('estados', false)),
    ];

    $esAdmin = ($user['rol'] ?? '') === 'admin';
    $bloquea = (int) ($estado['bloquea_edicion'] ?? 0) === 1;
    $esFinal = (int) ($estado['es_final'] ?? 0) === 1;
    $nombreEstado = (string) ($estado['nombre'] ?? '');
    $permisos = [
        'editar' => $esAdmin && !$bloquea,
        'comentar' => !$bloquea,
        'resolver' => !$esFinal && !$bloquea,
        'cerrar' => $esAdmin && $nombreEstado === 'Resuelto',
        'reabrir' => $esAdmin && $nombreEstado === 'Cerrado',
        'cancelar' => $esAdmin && !$esFinal,
    ];
} catch (Throwable $e) {
    ticket_detail_log_error('ticket_detail', $e);
    json_error('server_error', 'No se pudo leer el ticket. Intentá nuevamente.', 500);
}

json_response([
    'ok' => true,
    'ticket' => $ticket,
    'comentarios' => $comentarios,
    'catalogos' => $catalogos,
    'permisos' => $permisos,
]);
