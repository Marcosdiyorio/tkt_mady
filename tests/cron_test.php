<?php
/**
 * tkt Mady — verificación del cierre automático y su fallback (WP-75).
 * Uso: docker compose exec -T web php tests/cron_test.php
 *
 * Contrato: docs/contratos.md § 12.7. Trabaja sobre tkt_mady
 * (755 tickets, 749 Cerrado, 6 Pendiente, 0 Resuelto, contador 755), crea
 * tickets temporales y limpia todo al final: comentarios, historial, tickets,
 * contador, clientes.ultima_vez_usado y el lock diario. No toca los 749
 * tickets Cerrado existentes.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../inc/tickets.php';
require_once __DIR__ . '/../inc/ticket_workflow.php';

$passed = 0;
$failed = 0;

/** @param list<bool> $_ */
$check = static function (bool $ok, string $label, string $detail = '') use (&$passed, &$failed): void {
    echo ($ok ? 'OK   ' : 'FAIL ') . $label
        . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
    $passed += $ok ? 1 : 0;
    $failed += $ok ? 0 : 1;
};

$pdo = db();
$count = static fn(string $sql): int => (int) $pdo->query($sql)->fetchColumn();

$countByState = static function (string $nombre) use ($pdo): int {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id WHERE e.nombre = ?'
    );
    $stmt->execute([$nombre]);

    return (int) $stmt->fetchColumn();
};

$historyRow = static function (string $ticketId, string $campo) use ($pdo): ?array {
    $stmt = $pdo->prepare(
        'SELECT valor_anterior, valor_nuevo, usuario_id FROM historial_tickets '
        . 'WHERE ticket_id = ? AND campo_modificado = ? ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$ticketId, $campo]);
    $row = $stmt->fetch();

    return is_array($row) ? $row : null;
};

echo 'tkt Mady — test de cron y cierre automático (WP-75)' . PHP_EOL;

// Preflight: no trabajar si la base no está en el estado esperado.
$initialTickets = $count('SELECT COUNT(*) FROM tickets');
$initialCounter = $count('SELECT ultimo FROM contador_tickets WHERE id = 1');
if ($initialTickets !== 755 || $initialCounter !== 755
    || $countByState('Cerrado') !== 749 || $countByState('Resuelto') !== 0) {
    fwrite(
        STDERR,
        sprintf(
            "ERROR: estado inicial inesperado (tickets=%d, contador=%d, cerrados=%d, resueltos=%d). "
            . "No se creó nada; restaurá la base antes de repetir el test.\n",
            $initialTickets,
            $initialCounter,
            $countByState('Cerrado'),
            $countByState('Resuelto')
        )
    );
    exit(1);
}

$stmt = $pdo->prepare('SELECT ultima_vez_usado FROM clientes WHERE id = 1');
$stmt->execute();
$ultimaOriginal = (string) $stmt->fetchColumn();
$comentariosIniciales = $count('SELECT COUNT(*) FROM ticket_comentarios');
$historialInicial = $count('SELECT COUNT(*) FROM historial_tickets');

$pendienteId = (int) $pdo->query("SELECT id FROM estados WHERE nombre = 'Pendiente' LIMIT 1")->fetchColumn();
$admin = ['id' => 1, 'username' => 'admin', 'rol' => 'admin'];

$input = [
    'cliente_id' => 1,
    'categoria_id' => 1,
    'subtipo_id' => 1,
    'proveedor_id' => null,
    'canal_id' => 1,
    'prioridad_id' => 1,
    'estado_id' => $pendienteId,
    'titulo' => 'Verificación WP-75 de cierre automático',
    'detalle' => 'Ticket temporal creado por la suite de verificación del cron.',
    'fecha' => date('Y-m-d'),
    'hora' => date('H:i'),
    'fecha_resolucion' => null,
];

$programadaVencida = '2026-01-08';
$resolucionVencida = '2026-01-05';

/** @var list<string> $createdIds */
$createdIds = [];

/** Crea, resuelve y fuerza una fecha de cierre ya vencida por SQL directo. */
$nuevoVencido = static function () use (&$createdIds, $input, $admin, $pdo, $programadaVencida, $resolucionVencida): string {
    $ticket = ticket_create($input, $admin, false);
    $id = (string) $ticket['id'];
    $createdIds[] = $id;

    ticket_resolve($id, 'Resolución de prueba para el cierre automático.', $admin);
    $stmt = $pdo->prepare(
        'UPDATE tickets SET fecha_resolucion = ?, fecha_cierre_programado = ?, '
        . 'fecha_cierre = NULL WHERE id = ?'
    );
    $stmt->execute([$resolucionVencida, $programadaVencida, $id]);

    return $id;
};

$lockPath = dirname(__DIR__) . '/storage/auto_close.lock';
$lockExisted = is_file($lockPath);
$lockOriginal = $lockExisted ? (string) file_get_contents($lockPath) : null;

try {
    // 1) Dry-run: detecta el vencido pero no escribe.
    $idAuto = $nuevoVencido();
    $dryRun = ticket_auto_close_due(true);
    $check($dryRun['dry_run'] === true, 'dry-run: modo informado');
    $check($dryRun['errores'] === 0, 'dry-run: sin errores');
    $check($dryRun['cerrados'] === 0, 'dry-run: no cierra tickets');
    $check(
        $dryRun['encontrados'] >= 1 && in_array($idAuto, $dryRun['ids'], true),
        'dry-run: detecta el ticket vencido'
    );
    $check(ticket_fetch($idAuto)['estado'] === 'Resuelto', 'dry-run: ticket sigue Resuelto');

    // 2) Corrida real: estado, fecha, comentario del sistema e historial.
    $due = ticket_auto_close_due(false);
    $check($due['errores'] === 0, 'auto-close real: sin errores');
    $check($due['cerrados'] >= 1 && in_array($idAuto, $due['ids'], true), 'auto-close real: cierra el vencido');

    $cerrado = ticket_fetch($idAuto);
    $check(is_array($cerrado) && $cerrado['estado'] === 'Cerrado', 'auto-close: estado Cerrado');
    $check(
        is_array($cerrado) && $cerrado['fecha_cierre'] === $programadaVencida,
        'auto-close: fecha_cierre = fecha programada'
    );

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM ticket_comentarios '
        . 'WHERE ticket_id = ? AND tipo = ? AND usuario_id IS NULL'
    );
    $stmt->execute([$idAuto, 'cierre_automatico']);
    $check((int) $stmt->fetchColumn() === 1, 'auto-close: comentario cierre_automatico con usuario NULL');
    $comentarios = ticket_comments($idAuto);
    $encontradoAuto = false;
    foreach ($comentarios as $comentario) {
        if ($comentario['tipo'] === 'cierre_automatico' && $comentario['usuario'] === 'Sistema') {
            $encontradoAuto = true;
        }
    }
    $check($encontradoAuto, 'auto-close: comentario visible como Sistema');

    $historialFecha = $historyRow($idAuto, 'fecha_cierre');
    $check(
        is_array($historialFecha)
        && $historialFecha['valor_nuevo'] === $programadaVencida
        && $historialFecha['usuario_id'] === null,
        'auto-close: historial de fecha_cierre sin usuario'
    );
    $historialEstado = $historyRow($idAuto, 'estado_id');
    $check(
        is_array($historialEstado)
        && $historialEstado['valor_anterior'] === 'Resuelto'
        && $historialEstado['valor_nuevo'] === 'Cerrado',
        'auto-close: historial de estado Resuelto → Cerrado'
    );

    // 3) Idempotencia: una segunda corrida no encuentra nada.
    $segunda = ticket_auto_close_due(false);
    $check($segunda['encontrados'] === 0 && $segunda['cerrados'] === 0, 'auto-close: segunda corrida 0');

    // 4) Fallback al login con lock diario.
    if ($lockExisted) {
        @unlink($lockPath);
    }
    $idFallback = $nuevoVencido();
    $primera = ticket_auto_close_if_needed();
    $check($primera >= 1, 'fallback login: ejecuta el cierre diario');
    $check(ticket_fetch($idFallback)['estado'] === 'Cerrado', 'fallback login: ticket cerrado');
    $check(ticket_auto_close_if_needed() === 0, 'fallback login: lock diario respetado (segunda llamada 0)');
    $check(is_file($lockPath) && trim((string) file_get_contents($lockPath)) === ticket_workflow_today(),
        'fallback login: lock con la fecha de hoy');
} catch (Throwable $e) {
    $check(false, 'sin excepciones inesperadas', get_class($e) . ': ' . $e->getMessage());
} finally {
    // Limpieza total de lo creado por el test y restauración del lock.
    $deleteComment = $pdo->prepare('DELETE FROM ticket_comentarios WHERE ticket_id = ?');
    $deleteHistory = $pdo->prepare('DELETE FROM historial_tickets WHERE ticket_id = ?');
    $deleteTicket = $pdo->prepare('DELETE FROM tickets WHERE id = ?');
    foreach ($createdIds as $idCreado) {
        $deleteComment->execute([$idCreado]);
        $deleteHistory->execute([$idCreado]);
        $deleteTicket->execute([$idCreado]);
    }
    $pdo->exec('UPDATE contador_tickets SET ultimo = 755 WHERE id = 1');
    $restore = $pdo->prepare('UPDATE clientes SET ultima_vez_usado = ? WHERE id = 1');
    $restore->execute([$ultimaOriginal]);

    if ($lockExisted && $lockOriginal !== null) {
        @file_put_contents($lockPath, $lockOriginal);
    } elseif (is_file($lockPath)) {
        @unlink($lockPath);
    }
}

$check($count('SELECT COUNT(*) FROM tickets') === 755, 'limpieza: 755 tickets');
$check($count('SELECT ultimo FROM contador_tickets WHERE id = 1') === 755, 'limpieza: contador 755');
$check($countByState('Cerrado') === 749, 'limpieza: 749 Cerrado intactos');
$check($countByState('Resuelto') === 0, 'limpieza: 0 Resuelto');
$check(
    $count('SELECT COUNT(*) FROM ticket_comentarios') === $comentariosIniciales,
    'limpieza: sin comentarios residuales'
);
$check(
    $count('SELECT COUNT(*) FROM historial_tickets') === $historialInicial,
    'limpieza: sin historial residual'
);
$stmt = $pdo->prepare('SELECT ultima_vez_usado FROM clientes WHERE id = 1');
$stmt->execute();
$check((string) $stmt->fetchColumn() === $ultimaOriginal, 'limpieza: ultima_vez_usado restaurado');

echo sprintf('Resumen: %d/%d verificaciones OK' . PHP_EOL, $passed, $passed + $failed);
exit($failed === 0 ? 0 : 1);
