<?php
/**
 * tkt Mady — test del servicio de tickets (WP-30 / WP-76a v2).
 * Uso: docker compose exec -T web php tests/tickets_test.php
 *
 * Trabaja sobre tkt_mady con conteos dinámicos (estado de referencia:
 * 755 tickets, contador 755, 749 Cerrado). Capta el estado inicial, crea
 * tickets en estado abierto, verifica y limpia todo lo creado, restaurando
 * el contador y los catálogos. No modifica los tickets Cerrado ni T0750–T0755.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../inc/tickets.php';
require_once __DIR__ . '/../inc/ticket_filters.php';

$GLOBALS['tt_pass'] = 0;
$GLOBALS['tt_fail'] = 0;

/** @param list<bool> $_ */
function tt_check(string $label, bool $ok, string $detail = ''): void
{
    echo ($ok ? 'OK   ' : 'FAIL ') . $label
        . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
    $GLOBALS['tt_pass'] += $ok ? 1 : 0;
    $GLOBALS['tt_fail'] += $ok ? 0 : 1;
}

$pdo = db();
$count = static fn(string $sql): int => (int) $pdo->query($sql)->fetchColumn();

// Preflight: trabajar sobre una base coherente, sin asumir el 752/752 de v1.
// El dataset histórico tiene 752 filas; la base local puede tener altas (755).
$initialTickets = $count('SELECT COUNT(*) FROM tickets');
$initialCounter = $count('SELECT ultimo FROM contador_tickets WHERE id = 1');
$initialCerrados = $count(
    "SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id WHERE e.nombre = 'Cerrado'"
);
if ($initialTickets < 752 || $initialCounter < $initialTickets || $initialCerrados < 749) {
    fwrite(
        STDERR,
        sprintf(
            "ERROR: estado inicial inesperado (tickets=%d, contador=%d, cerrados=%d). "
            . "Se esperaban al menos 752/752/749. No se creó nada; restaurá la base antes de repetir el test.\n",
            $initialTickets,
            $initialCounter,
            $initialCerrados
        )
    );
    exit(1);
}
$expectedFirstId = 'T' . str_pad((string) ($initialCounter + 1), 4, '0', STR_PAD_LEFT);

$stmt = $pdo->prepare('SELECT ultima_vez_usado FROM clientes WHERE id = 1');
$stmt->execute();
$ultimaOriginal = (string) $stmt->fetchColumn();

$admin = ['id' => 1, 'username' => 'admin', 'rol' => 'admin'];
$viewer = ['id' => 2, 'username' => 'viewer', 'rol' => 'viewer'];

$input = [
    'cliente_id' => 1,
    'categoria_id' => 1,
    'subtipo_id' => 1,
    'proveedor_id' => null,
    'canal_id' => 1,
    'prioridad_id' => 1,
    'estado_id' => 1,
    'titulo' => 'Verificación WP-30 de envío',
    'detalle' => 'Ticket creado por la suite de verificación del servicio de tickets.',
    'fecha' => date('Y-m-d'),
    'hora' => date('H:i'),
    'fecha_resolucion' => null,
    'confianza' => 'Alta',
    'razon' => 'Prueba automatizada',
];

/** @var list<string> $createdIds */
$createdIds = [];

try {
    // 1) Alta válida como admin (modo rápido por defecto).
    $ticket = ticket_create($input, $admin, false);
    $createdIds[] = $ticket['id'];
    tt_check('alta: ID ' . $expectedFirstId, $ticket['id'] === $expectedFirstId, (string) $ticket['id']);
    tt_check('alta: cargado_por_ia=1', (int) $ticket['cargado_por_ia'] === 1);
    tt_check('alta: estado Pendiente', $ticket['estado'] === 'Pendiente' && (int) $ticket['es_final'] === 0);
    tt_check('alta: nombres resueltos', $ticket['cliente'] === 'Empresa 01' && $ticket['categoria'] === 'Logística'
        && $ticket['canal'] === 'Web' && $ticket['prioridad'] === 'Normal');
    // v2: ticket_fetch() devuelve 29 claves, incluidas las dos fechas de cierre.
    tt_check('alta: columnas del contrato (29)', count($ticket) === 29
        && array_key_exists('estado_color', $ticket)
        && array_key_exists('fecha_cierre_programado', $ticket)
        && array_key_exists('fecha_cierre', $ticket),
        'claves=' . count($ticket));
    tt_check('alta: fechas de cierre iniciales vacías',
        $ticket['fecha_cierre_programado'] === null && $ticket['fecha_cierre'] === null);
    tt_check('alta: hora normalizada', preg_match('/^[0-2][0-9]:[0-5][0-9]:00$/', (string) $ticket['hora']) === 1);

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM historial_tickets WHERE ticket_id = ? AND campo_modificado = 'creado'");
    $stmt->execute([$ticket['id']]);
    tt_check('alta: historial creado', (int) $stmt->fetchColumn() === 1);

    $stmt = $pdo->prepare('SELECT ultima_vez_usado FROM clientes WHERE id = 1');
    $stmt->execute();
    $ultimaDespues = (string) $stmt->fetchColumn();
    tt_check('alta: ultima_vez_usado actualizado', $ultimaDespues !== $ultimaOriginal,
        $ultimaOriginal . ' -> ' . $ultimaDespues);
    tt_check('alta: contador avanzó a ' . ($initialCounter + 1),
        $count('SELECT ultimo FROM contador_tickets WHERE id = 1') === $initialCounter + 1);

    // 2) Validaciones: ninguna debe consumir ID ni escribir en la base.
    $invalidCases = [
        'subtipo de otra categoría' => array_merge($input, ['subtipo_id' => 2]),
        'cliente inexistente' => array_merge($input, ['cliente_id' => 999999]),
        'título vacío' => array_merge($input, ['titulo' => '   ']),
        'fecha inválida' => array_merge($input, ['fecha' => '23/11/2026']),
    ];
    foreach ($invalidCases as $label => $badInput) {
        try {
            ticket_create($badInput, $admin, false);
            tt_check('validación: ' . $label, false, 'no lanzó TicketValidationException');
        } catch (TicketValidationException $e) {
            tt_check('validación: ' . $label, $e->fields !== [], 'fields vacío');
        } catch (Throwable $e) {
            tt_check('validación: ' . $label, false, get_class($e));
        }
    }
    tt_check('validación: sin IDs consumidos',
        $count('SELECT ultimo FROM contador_tickets WHERE id = 1') === $initialCounter + 1);

    // 3) Edición de título como admin y rechazo como viewer.
    $nuevoTitulo = 'Verificación WP-30 con título editado';
    $updated = ticket_update($ticket['id'], ['titulo' => $nuevoTitulo], $admin);
    tt_check('update: título modificado', $updated['titulo'] === $nuevoTitulo, (string) $updated['titulo']);
    tt_check('update: creado_por intacto', (int) $updated['creado_por'] === 1);

    $stmt = $pdo->prepare(
        "SELECT valor_anterior, valor_nuevo FROM historial_tickets "
        . "WHERE ticket_id = ? AND campo_modificado = 'titulo'"
    );
    $stmt->execute([$ticket['id']]);
    $history = $stmt->fetch();
    tt_check('update: historial del campo', is_array($history)
        && ($history['valor_anterior'] ?? null) === $input['titulo']
        && ($history['valor_nuevo'] ?? null) === $nuevoTitulo);

    try {
        ticket_update($ticket['id'], ['titulo' => 'Cambio no permitido'], $viewer);
        tt_check('update: viewer rechazado', false, 'no lanzó TicketForbiddenException');
    } catch (TicketForbiddenException $e) {
        tt_check('update: viewer rechazado', true);
    } catch (Throwable $e) {
        tt_check('update: viewer rechazado', false, get_class($e));
    }

    // 4) Filtros y orden (tabs v2: "pendientes" sigue siendo alias de "abiertos").
    $pendientes = ticket_fetch_list(ticket_filters_from_request(['tab' => 'abiertos']), 25, 0);
    tt_check('filtro: tab abiertos incluye el ticket',
        in_array($ticket['id'], array_column($pendientes, 'id'), true));

    $alias = ticket_fetch_list(ticket_filters_from_request(['tab' => 'pendientes']), 25, 0);
    tt_check('filtro: alias pendientes equivale a abiertos',
        count($alias) === count($pendientes));

    $todos = ticket_fetch_list(ticket_filters_from_request(['tab' => 'todos']), 25, 0);
    tt_check('filtro: tab todos incluye el ticket',
        in_array($ticket['id'], array_column($todos, 'id'), true));

    $recientes = ticket_fetch_list(ticket_filters_from_request(['tab' => 'recientes']), 25, 0);
    tt_check('filtro: tab recientes incluye el ticket',
        in_array($ticket['id'], array_column($recientes, 'id'), true));

    $porCatalogo = ticket_fetch_list(ticket_filters_from_request([
        'cliente_id' => 1,
        'categoria_id' => 1,
        'year' => (int) date('Y'),
    ]), 25, 0);
    tt_check('filtro: cliente + categoría + año',
        in_array($ticket['id'], array_column($porCatalogo, 'id'), true));

    $filtrosValidos = ticket_filters_from_request([
        'year' => 2026, 'desde' => '2020-01-01', 'hasta' => '2030-12-31',
        'cliente_id' => 1, 'categoria_id' => 1, 'prioridad_id' => 1, 'estado_id' => 1,
        'tab' => 'todos', 'page' => 2,
    ]);
    tt_check('filtro: sanitización de request', $filtrosValidos['page'] === 2
        && $filtrosValidos['per_page'] === 25 && $filtrosValidos['year'] === 2026
        && $filtrosValidos['estado_id'] === 1);
    $filtrosMalos = ticket_filters_from_request([
        'year' => 1999, 'desde' => 'no-fecha', 'cliente_id' => -3,
        'tab' => 'otro', 'page' => 0,
    ]);
    tt_check('filtro: valores inválidos descartados', $filtrosMalos['year'] === null
        && $filtrosMalos['desde'] === null && $filtrosMalos['cliente_id'] === null
        && $filtrosMalos['tab'] === 'todos' && $filtrosMalos['page'] === 1);

    $todosLosTickets = ticket_fetch_all(ticket_filters_from_request(['tab' => 'todos']));
    $vioFinal = false;
    $ordenOk = true;
    foreach ($todosLosTickets as $fila) {
        if ((int) $fila['es_final'] === 1) {
            $vioFinal = true;
        } elseif ($vioFinal) {
            $ordenOk = false;
            break;
        }
    }
    tt_check('orden: pendientes primero', $ordenOk);
    tt_check('count: coincide con fetch_all', ticket_count(['tab' => 'todos']) === count($todosLosTickets));

    // 5) Concurrencia: varias altas en paralelo deben producir IDs únicos.
    $incPath = __DIR__ . '/../inc/tickets.php';
    $workerCode = 'require ' . var_export($incPath, true) . ';'
        . '$u=' . var_export($admin, true) . ';'
        . '$in=' . var_export($input, true) . ';'
        . 'try{$t=ticket_create($in,$u,false);echo $t["id"];}'
        . 'catch(Throwable $e){fwrite(STDERR,get_class($e));exit(1);}';
    $command = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($workerCode);

    $procesos = [];
    for ($i = 0; $i < 6; $i++) {
        $pipes = [];
        $resource = proc_open($command, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);
        if (!is_resource($resource)) {
            tt_check('concurrencia: lanzar proceso ' . ($i + 1), false, 'proc_open falló');
            continue;
        }
        $procesos[] = [$resource, $pipes];
    }

    $idsParallelos = [];
    foreach ($procesos as [$resource, $pipes]) {
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[0]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($resource);
        $id = trim(is_string($stdout) ? $stdout : '');
        if ($exitCode !== 0 || preg_match('/^T[0-9]{4,}$/', $id) !== 1) {
            tt_check('concurrencia: proceso correcto', false,
                'exit=' . $exitCode . ' err=' . trim(is_string($stderr) ? $stderr : ''));
            continue;
        }
        $idsParallelos[] = $id;
    }

    tt_check('concurrencia: al menos 5 altas OK', count($idsParallelos) >= 5,
        'obtenidas=' . count($idsParallelos));
    tt_check('concurrencia: IDs únicos', count(array_unique($idsParallelos)) === count($idsParallelos));
    $esperado = $initialCounter + 1 + count($idsParallelos);
    $contadorFinal = $count('SELECT ultimo FROM contador_tickets WHERE id = 1');
    tt_check('concurrencia: contador avanzado', $contadorFinal === $esperado,
        'esperado=' . $esperado . ' obtenido=' . $contadorFinal);

    foreach ($idsParallelos as $idParalelo) {
        $createdIds[] = $idParalelo;
        $encontrado = ticket_fetch($idParalelo);
        tt_check('concurrencia: ticket legible ' . $idParalelo, is_array($encontrado));
    }
} catch (Throwable $e) {
    tt_check('sin excepciones inesperadas', false, get_class($e) . ': ' . $e->getMessage());
} finally {
    // 6) Limpieza total de lo creado por el test; no se tocan los tickets
    //    históricos ni los locales T0750–T0755.
    foreach ($createdIds as $idCreado) {
        $stmt = $pdo->prepare('DELETE FROM ticket_comentarios WHERE ticket_id = ?');
        $stmt->execute([$idCreado]);
        $stmt = $pdo->prepare('DELETE FROM historial_tickets WHERE ticket_id = ?');
        $stmt->execute([$idCreado]);
        $stmt = $pdo->prepare('DELETE FROM tickets WHERE id = ?');
        $stmt->execute([$idCreado]);
    }
    $stmt = $pdo->prepare('UPDATE contador_tickets SET ultimo = ? WHERE id = 1');
    $stmt->execute([$initialCounter]);
    $stmt = $pdo->prepare('UPDATE clientes SET ultima_vez_usado = ? WHERE id = 1');
    $stmt->execute([$ultimaOriginal]);
}

tt_check('limpieza: tickets intactos', $count('SELECT COUNT(*) FROM tickets') === $initialTickets,
    'inicial=' . $initialTickets . ' actual=' . $count('SELECT COUNT(*) FROM tickets'));
tt_check('limpieza: contador restaurado',
    $count('SELECT ultimo FROM contador_tickets WHERE id = 1') === $initialCounter);
$cerradosFinales = $count(
    "SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id WHERE e.nombre = 'Cerrado'"
);
tt_check('limpieza: tickets Cerrado intactos', $cerradosFinales === $initialCerrados,
    'inicial=' . $initialCerrados . ' actual=' . $cerradosFinales);
$stmt = $pdo->prepare('SELECT ultima_vez_usado FROM clientes WHERE id = 1');
$stmt->execute();
tt_check('limpieza: ultima_vez_usado restaurado', (string) $stmt->fetchColumn() === $ultimaOriginal);
$marcador = 0;
foreach ($createdIds as $idCreado) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM tickets WHERE id = ?');
    $stmt->execute([$idCreado]);
    $marcador += (int) $stmt->fetchColumn();
}
tt_check('limpieza: sin tickets residuales', $marcador === 0);

echo sprintf(
    'Resumen: %d/%d verificaciones OK' . PHP_EOL,
    $GLOBALS['tt_pass'],
    $GLOBALS['tt_pass'] + $GLOBALS['tt_fail']
);
exit($GLOBALS['tt_fail'] === 0 ? 0 : 1);
