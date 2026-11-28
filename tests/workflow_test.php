<?php
/**
 * tkt Mady — verificación del workflow de tickets (WP-71).
 * Uso: docker compose exec -T web php tests/workflow_test.php
 *
 * Trabaja sobre tkt_mady (755 tickets, 749 Cerrado, 6 Pendiente, 0 Resuelto,
 * contador 755). Crea tickets de prueba y limpia todo al final: comentarios,
 * historial, tickets, contador y clientes.ultima_vez_usado. No toca los 749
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

/** Ejecuta $fn y verifica que lance la excepción esperada (y el mensaje, si se pide). */
$expectException = static function (
    string $class,
    callable $fn,
    string $label,
    ?string $messageContains = null
) use ($check): void {
    try {
        $fn();
        $check(false, $label, 'no lanzó ' . $class);
    } catch (Throwable $e) {
        $ok = $e instanceof $class
            && ($messageContains === null || str_contains($e->getMessage(), $messageContains));
        $check($ok, $label, get_class($e) . ': ' . $e->getMessage());
    }
};

$pdo = db();
$count = static fn(string $sql): int => (int) $pdo->query($sql)->fetchColumn();

$estadoId = static function (string $nombre) use ($pdo): int {
    $stmt = $pdo->prepare('SELECT id FROM estados WHERE nombre = ? LIMIT 1');
    $stmt->execute([$nombre]);

    return (int) $stmt->fetchColumn();
};

$historyRow = static function (string $ticketId, string $campo) use ($pdo): ?array {
    $stmt = $pdo->prepare(
        'SELECT valor_anterior, valor_nuevo FROM historial_tickets '
        . 'WHERE ticket_id = ? AND campo_modificado = ? ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$ticketId, $campo]);
    $row = $stmt->fetch();

    return is_array($row) ? $row : null;
};

$countByState = static function (string $nombre) use ($pdo): int {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id WHERE e.nombre = ?'
    );
    $stmt->execute([$nombre]);

    return (int) $stmt->fetchColumn();
};

echo 'tkt Mady — test de workflow (WP-71)' . PHP_EOL;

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

$pendienteId = $estadoId('Pendiente');
$enCursoId = $estadoId('En curso');
$resueltoId = $estadoId('Resuelto');
$cerradoId = $estadoId('Cerrado');
$canceladoId = $estadoId('Cancelado');

$admin = ['id' => 1, 'username' => 'admin', 'rol' => 'admin'];
$viewer = ['id' => 2, 'username' => 'viewer', 'rol' => 'viewer'];

$input = [
    'cliente_id' => 1,
    'categoria_id' => 1,
    'subtipo_id' => 1,
    'proveedor_id' => null,
    'canal_id' => 1,
    'prioridad_id' => 1,
    'estado_id' => $pendienteId,
    'titulo' => 'Verificación WP-71 de workflow',
    'detalle' => 'Ticket temporal creado por la suite de verificación del workflow.',
    'fecha' => date('Y-m-d'),
    'hora' => date('H:i'),
    'fecha_resolucion' => null,
];

/** @var list<string> $createdIds */
$createdIds = [];
$nuevoTicket = static function () use (&$createdIds, $input, $admin): array {
    $ticket = ticket_create($input, $admin, false);
    $createdIds[] = $ticket['id'];

    return $ticket;
};

/** Deja un ticket de prueba en Resuelto con una fecha de cierre ya vencida. */
$vencido = static function (string $id) use ($pdo, $resueltoId): void {
    $stmt = $pdo->prepare(
        'UPDATE tickets SET estado_id = ?, fecha_resolucion = ?, '
        . 'fecha_cierre_programado = ?, fecha_cierre = NULL WHERE id = ?'
    );
    $stmt->execute([$resueltoId, '2026-01-05', '2026-01-08', $id]);
};

try {
    // 1) Días hábiles y regla de tres días.
    $check(
        ticket_business_days_add(new DateTimeImmutable('2026-11-23'), 3) === '2026-11-26',
        'días hábiles: lunes → jueves'
    );
    $check(
        ticket_business_days_add(new DateTimeImmutable('2026-11-27'), 3) === '2026-12-02',
        'días hábiles: viernes → miércoles'
    );
    $check(
        ticket_business_days_add(new DateTimeImmutable('2026-11-28'), 3) === '2026-12-02',
        'días hábiles: sábado → miércoles'
    );
    $check(ticket_close_schedule('2026-11-23') === '2026-11-26', 'cierre programado: 3 días hábiles');
    $check(ticket_close_schedule('fecha-invalida') === null, 'cierre programado: fecha inválida → null');

    // 2) Resolver: comentario obligatorio, estado y fechas, comentario e historial.
    $t1 = $nuevoTicket();
    $expectException(
        TicketValidationException::class,
        static fn() => ticket_resolve($t1['id'], '', $admin),
        'resolver sin comentario → validación'
    );
    $expectException(
        TicketValidationException::class,
        static fn() => ticket_resolve($t1['id'], 'ab', $admin),
        'resolver con comentario corto → validación'
    );
    $resuelto = ticket_resolve($t1['id'], 'Ticket resuelto por la suite WP-71.', $admin);
    $check($resuelto['ticket']['estado'] === 'Resuelto', 'resolver: estado Resuelto');
    $check(
        $resuelto['ticket']['fecha_resolucion'] === ticket_workflow_today(),
        'resolver: fecha_resolucion = hoy'
    );
    $check(
        $resuelto['ticket']['fecha_cierre_programado'] === ticket_close_schedule(ticket_workflow_today()),
        'resolver: fecha_cierre_programado de 3 días hábiles'
    );
    $check($resuelto['ticket']['fecha_cierre'] === null, 'resolver: fecha_cierre en NULL');
    $check(
        $resuelto['comentario']['tipo'] === 'resolucion'
        && $resuelto['comentario']['usuario'] === 'admin',
        'resolver: comentario tipo resolucion del usuario'
    );
    $comentarios = ticket_comments($t1['id']);
    $check(count($comentarios) === 1 && $comentarios[0]['tipo'] === 'resolucion', 'comentarios: resolucion');
    $historialEstado = $historyRow($t1['id'], 'estado_id');
    $check(
        is_array($historialEstado)
        && $historialEstado['valor_anterior'] === 'Pendiente'
        && $historialEstado['valor_nuevo'] === 'Resuelto',
        'historial: estado Pendiente → Resuelto'
    );
    $historialFecha = $historyRow($t1['id'], 'fecha_cierre_programado');
    $check(
        is_array($historialFecha) && $historialFecha['valor_nuevo'] === $resuelto['ticket']['fecha_cierre_programado'],
        'historial: fecha_cierre_programado'
    );

    // 3) Resuelto: se editan campos, pero no se cambia el estado ni se resuelve dos veces.
    $programadoAntes = $resuelto['ticket']['fecha_cierre_programado'];
    $editado = ticket_update($t1['id'], ['titulo' => 'Resuelto con título editado'], $admin);
    $check(
        $editado['titulo'] === 'Resuelto con título editado' && $editado['estado'] === 'Resuelto',
        'Resuelto: editar campos permitido'
    );
    $check(
        $editado['fecha_cierre_programado'] === $programadoAntes && $editado['fecha_cierre'] === null,
        'update: no toca fechas de cierre'
    );
    $expectException(
        TicketValidationException::class,
        static fn() => ticket_update($t1['id'], ['estado_id' => $pendienteId], $admin),
        'Resuelto: cambiar estado → validación',
        'Usá la acción correspondiente'
    );
    $expectException(
        TicketConflictException::class,
        static fn() => ticket_resolve($t1['id'], 'Segunda resolución.', $admin),
        'resolver dos veces → conflicto'
    );

    // 4) Abierto: update no puede pasar a un estado final.
    $t2 = $nuevoTicket();
    $expectException(
        TicketValidationException::class,
        static fn() => ticket_update($t2['id'], ['estado_id' => $resueltoId], $admin),
        'abierto → Resuelto por update → validación',
        'Usá la acción correspondiente'
    );
    $expectException(
        TicketValidationException::class,
        static fn() => ticket_update($t2['id'], ['estado_id' => $cerradoId], $admin),
        'abierto → Cerrado por update → validación'
    );
    $expectException(
        TicketValidationException::class,
        static fn() => ticket_update($t2['id'], ['estado_id' => $canceladoId], $admin),
        'abierto → Cancelado por update → validación'
    );
    $abiertoEditado = ticket_update($t2['id'], ['estado_id' => $enCursoId], $admin);
    $check($abiertoEditado['estado'] === 'En curso', 'abierto → otro estado abierto permitido');

    // 5) Cierre manual: sin comentario, fechas y bloqueo posterior.
    $t3 = $nuevoTicket();
    ticket_resolve($t3['id'], 'Resolución para cierre manual.', $admin);
    $comentariosAntesCierre = count(ticket_comments($t3['id']));
    $cerrado = ticket_close_manual($t3['id'], $admin);
    $check($cerrado['ticket']['estado'] === 'Cerrado', 'cierre manual: estado Cerrado');
    $check($cerrado['ticket']['fecha_cierre'] === ticket_workflow_today(), 'cierre manual: fecha_cierre = hoy');
    $check($cerrado['ticket']['fecha_cierre_programado'] === null, 'cierre manual: programado limpio');
    $check(
        count(ticket_comments($t3['id'])) === $comentariosAntesCierre,
        'cierre manual: sin comentario nuevo'
    );
    $historialCierre = $historyRow($t3['id'], 'fecha_cierre');
    $check(
        is_array($historialCierre) && $historialCierre['valor_nuevo'] === ticket_workflow_today(),
        'historial: fecha_cierre del cierre manual'
    );
    $expectException(
        TicketForbiddenException::class,
        static fn() => ticket_update($t3['id'], ['titulo' => 'No editable'], $admin),
        'Cerrado: ticket_update prohibido'
    );
    $expectException(
        TicketForbiddenException::class,
        static fn() => ticket_add_comment($t3['id'], 'No debería insertarse.', $admin),
        'Cerrado: ticket_add_comment prohibido'
    );
    $expectException(
        TicketForbiddenException::class,
        static fn() => ticket_close_manual($t3['id'], $viewer),
        'cierre manual: viewer prohibido'
    );
    $expectException(
        TicketConflictException::class,
        static fn() => ticket_close_manual($t3['id'], $admin),
        'cierre manual: solo desde Resuelto'
    );

    // 6) Reabrir: solo admin, desde Cerrado, con comentario obligatorio.
    $expectException(
        TicketValidationException::class,
        static fn() => ticket_reopen($t3['id'], '', $admin),
        'reabrir sin comentario → validación'
    );
    $expectException(
        TicketForbiddenException::class,
        static fn() => ticket_reopen($t3['id'], 'Comentario de reapertura.', $viewer),
        'reabrir: viewer prohibido'
    );
    $reabierto = ticket_reopen($t3['id'], 'Reapertura por verificación WP-71.', $admin);
    $check($reabierto['ticket']['estado'] === 'En curso', 'reabrir: estado En curso');
    $check(
        $reabierto['ticket']['fecha_resolucion'] === null
        && $reabierto['ticket']['fecha_cierre'] === null
        && $reabierto['ticket']['fecha_cierre_programado'] === null,
        'reabrir: fechas limpias'
    );
    $check($reabierto['comentario']['tipo'] === 'reapertura', 'reabrir: comentario tipo reapertura');
    $historialReapertura = $historyRow($t3['id'], 'estado_id');
    $check(
        is_array($historialReapertura)
        && $historialReapertura['valor_anterior'] === 'Cerrado'
        && $historialReapertura['valor_nuevo'] === 'En curso',
        'historial: estado Cerrado → En curso'
    );
    $expectException(
        TicketConflictException::class,
        static fn() => ticket_reopen($t3['id'], 'Otra reapertura.', $admin),
        'reabrir: solo desde Cerrado'
    );

    // 7) Cancelar: opcional sin comentario, con comentario y sin borrado.
    $t4 = $nuevoTicket();
    $expectException(
        TicketForbiddenException::class,
        static fn() => ticket_cancel($t4['id'], null, $viewer),
        'cancelar: viewer prohibido'
    );
    $cancelado = ticket_cancel($t4['id'], null, $admin);
    $check($cancelado['ticket']['estado'] === 'Cancelado', 'cancelar: estado Cancelado');
    $check($cancelado['comentario'] === null, 'cancelar: comentario opcional');
    $check(ticket_fetch($t4['id']) !== null, 'cancelar: sin borrado físico');
    $t5 = $nuevoTicket();
    $canceladoConComentario = ticket_cancel($t5['id'], 'Cancelado por duplicado.', $admin);
    $check(
        $canceladoConComentario['ticket']['estado'] === 'Cancelado'
        && $canceladoConComentario['comentario']['tipo'] === 'comentario',
        'cancelar: comentario tipo comentario'
    );
    $expectException(
        TicketConflictException::class,
        static fn() => ticket_cancel($t5['id'], null, $admin),
        'cancelar: solo desde abierto'
    );

    // 8) Comentarios de viewer y longitud.
    $t6Comentarios = $nuevoTicket();
    $comentarioViewer = ticket_add_comment($t6Comentarios['id'], 'Comentario del viewer.', $viewer);
    $check(
        $comentarioViewer['tipo'] === 'comentario' && $comentarioViewer['usuario'] === 'viewer',
        'comentario: viewer y join de usuarios'
    );
    $expectException(
        TicketValidationException::class,
        static fn() => ticket_add_comment($t6Comentarios['id'], str_repeat('x', 2001), $admin),
        'comentario: más de 2000 caracteres → validación'
    );

    // 9) Cierre automático: dry-run, cierre real e idempotencia.
    $t7 = $nuevoTicket();
    $vencido($t7['id']);
    $dryRun = ticket_auto_close_due(true);
    $check(
        $dryRun['dry_run'] === true && $dryRun['cerrados'] === 0
        && in_array($t7['id'], $dryRun['ids'], true),
        'auto-close: dry-run detecta sin cerrar'
    );
    $check(ticket_fetch($t7['id'])['estado'] === 'Resuelto', 'auto-close: dry-run no modifica el ticket');
    $due = ticket_auto_close_due(false);
    $check($due['cerrados'] >= 1 && in_array($t7['id'], $due['ids'], true), 'auto-close: cierra el vencido');
    $cerradoAuto = ticket_fetch($t7['id']);
    $check(
        $cerradoAuto['estado'] === 'Cerrado' && $cerradoAuto['fecha_cierre'] === '2026-01-08',
        'auto-close: estado Cerrado y fecha_cierre programada'
    );
    $comentariosAuto = ticket_comments($t7['id']);
    $encontradoAuto = false;
    foreach ($comentariosAuto as $comentario) {
        if ($comentario['tipo'] === 'cierre_automatico' && $comentario['usuario'] === 'Sistema') {
            $encontradoAuto = true;
        }
    }
    $check($encontradoAuto, 'auto-close: comentario cierre_automatico de Sistema');
    $historialAuto = $historyRow($t7['id'], 'fecha_cierre');
    $check(
        is_array($historialAuto) && $historialAuto['valor_nuevo'] === '2026-01-08',
        'auto-close: historial de fecha_cierre'
    );
    $segundaCorrida = ticket_auto_close_due(false);
    $check(
        $segundaCorrida['encontrados'] === 0 && $segundaCorrida['cerrados'] === 0,
        'auto-close: segunda corrida sin cambios'
    );

    // 10) Fallback al login con lock diario.
    $lockPath = dirname(__DIR__) . '/storage/auto_close.lock';
    $lockExisted = is_file($lockPath);
    $lockOriginal = $lockExisted ? (string) file_get_contents($lockPath) : null;
    if ($lockExisted) {
        @unlink($lockPath);
    }
    try {
        $t8 = $nuevoTicket();
        $vencido($t8['id']);
        $primera = ticket_auto_close_if_needed();
        $check($primera >= 1, 'fallback login: ejecuta el cierre diario');
        $check(ticket_fetch($t8['id'])['estado'] === 'Cerrado', 'fallback login: ticket cerrado');
        $check(ticket_auto_close_if_needed() === 0, 'fallback login: lock diario respetado');
    } finally {
        if ($lockExisted && $lockOriginal !== null) {
            @file_put_contents($lockPath, $lockOriginal);
        } elseif (is_file($lockPath)) {
            @unlink($lockPath);
        }
    }
} catch (Throwable $e) {
    $check(false, 'sin excepciones inesperadas', get_class($e) . ': ' . $e->getMessage());
} finally {
    // Limpieza total de lo creado por el test.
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
}

$check($count('SELECT COUNT(*) FROM tickets') === 755, 'limpieza: 755 tickets');
$check($count('SELECT ultimo FROM contador_tickets WHERE id = 1') === 755, 'limpieza: contador 755');
$check($countByState('Cerrado') === 749, 'limpieza: 749 Cerrado intactos');
$check($countByState('Resuelto') === 0, 'limpieza: 0 Resuelto');
$check(
    $count('SELECT COUNT(*) FROM ticket_comentarios') === $comentariosIniciales,
    'limpieza: sin comentarios residuales'
);
$stmt = $pdo->prepare('SELECT ultima_vez_usado FROM clientes WHERE id = 1');
$stmt->execute();
$check((string) $stmt->fetchColumn() === $ultimaOriginal, 'limpieza: ultima_vez_usado restaurado');

echo sprintf('Resumen: %d/%d verificaciones OK' . PHP_EOL, $passed, $passed + $failed);
exit($failed === 0 ? 0 : 1);
