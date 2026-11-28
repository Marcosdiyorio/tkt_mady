<?php
/**
 * tkt Mady — verificación de filtros, orden de lista y update (WP-71b).
 * Uso: docker compose exec -T web php tests/filters_test.php
 *
 * Trabaja sobre tkt_mady (755 tickets, 749 Cerrado, 6 Pendiente, 0 Resuelto,
 * contador 755). Crea tickets de prueba con ticket_create y los lleva a
 * Resuelto, Cerrado y Cancelado con las funciones de inc/ticket_workflow.php.
 * Limpia todo al final: comentarios, historial, tickets, contador y
 * clientes.ultima_vez_usado. No toca los 749 tickets Cerrado existentes.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../inc/ticket_filters.php';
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

$expectException = static function (
    string $class,
    callable $fn,
    string $label
) use ($check): void {
    try {
        $fn();
        $check(false, $label, 'no lanzó ' . $class);
    } catch (Throwable $e) {
        $check($e instanceof $class, $label, get_class($e) . ': ' . $e->getMessage());
    }
};

/** El servicio debe rechazar la edición con alguna excepción de dominio. */
$expectRejection = static function (callable $fn, string $label) use ($check): void {
    try {
        $fn();
        $check(false, $label, 'no lanzó excepción');
    } catch (TicketForbiddenException|TicketConflictException|TicketValidationException $e) {
        $check(true, $label);
    } catch (Throwable $e) {
        $check(false, $label, get_class($e) . ': ' . $e->getMessage());
    }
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

echo 'tkt Mady — test de filtros y orden (WP-71b)' . PHP_EOL;

// Preflight: baseline dinámico. Los tickets reales pueden moverse de estado
// (F-024); el test sólo exige el histórico mínimo y luego restaura los conteos
// exactos que encontró.
$initialTickets = $count('SELECT COUNT(*) FROM tickets');
$initialCounter = $count('SELECT ultimo FROM contador_tickets WHERE id = 1');
$initialStates = [];
foreach (['Pendiente', 'Resuelto', 'Cerrado', 'Cancelado'] as $estadoNombre) {
    $initialStates[$estadoNombre] = $countByState($estadoNombre);
}
if ($initialTickets < 752 || $initialCounter < 752
    || $initialStates['Cerrado'] < 749) {
    fwrite(
        STDERR,
        sprintf(
            "ERROR: baseline inesperado (tickets=%d, contador=%d, cerrados=%d). "
            . "No se creó nada; revisá la base antes de repetir el test.\n",
            $initialTickets,
            $initialCounter,
            $initialStates['Cerrado']
        )
    );
    exit(1);
}

$clientesOriginales = [];
foreach ($pdo->query('SELECT id, ultima_vez_usado FROM clientes')->fetchAll() as $fila) {
    $clientesOriginales[(int) $fila['id']] = (string) $fila['ultima_vez_usado'];
}
$comentariosIniciales = $count('SELECT COUNT(*) FROM ticket_comentarios');
$historialInicial = $count('SELECT COUNT(*) FROM historial_tickets');

const MARKER = 'WP71BFILTROS';
const DETAIL_MARKER = 'DETUNICO71B';

$estadoId = static function (string $nombre) use ($pdo): int {
    $stmt = $pdo->prepare('SELECT id FROM estados WHERE nombre = ? LIMIT 1');
    $stmt->execute([$nombre]);

    return (int) $stmt->fetchColumn();
};
$pendienteId = $estadoId('Pendiente');
$enCursoId = $estadoId('En curso');

$catalogId = static function (string $tabla) use ($pdo): int {
    return (int) $pdo->query('SELECT id FROM ' . $tabla . ' ORDER BY id LIMIT 1')->fetchColumn();
};
$clienteId = $catalogId('clientes');
$categoriaId = $catalogId('categorias');
$subtipoId = (int) $pdo->query(
    'SELECT id FROM subtipos WHERE categoria_id = ' . $categoriaId . ' ORDER BY id LIMIT 1'
)->fetchColumn();

$admin = ['id' => 1, 'username' => 'admin', 'rol' => 'admin'];
$viewer = ['id' => 2, 'username' => 'viewer', 'rol' => 'viewer'];

$input = [
    'cliente_id' => $clienteId,
    'categoria_id' => $categoriaId,
    'subtipo_id' => $subtipoId,
    'proveedor_id' => null,
    'canal_id' => $catalogId('canales'),
    'prioridad_id' => $catalogId('prioridades'),
    'estado_id' => $pendienteId,
    'fecha_resolucion' => null,
];

$day = static fn(int $daysAgo): string => (new DateTimeImmutable('now'))
    ->modify('-' . $daysAgo . ' days')->format('Y-m-d');

$tA = null;
$tB = null;
$tRes = null;
$tClo = null;
$tCan = null;

/** @var list<string> $createdIds */
$createdIds = [];
$makeTicket = static function (
    string $titulo,
    string $detalle,
    int $daysAgo,
    string $hora
) use (&$createdIds, $input, $admin, $day): array {
    $data = $input;
    $data['titulo'] = $titulo;
    $data['detalle'] = $detalle;
    $data['fecha'] = $day($daysAgo);
    $data['hora'] = $hora;
    $ticket = ticket_create($data, $admin, false);
    $createdIds[] = $ticket['id'];

    return $ticket;
};

try {
    $check(ticket_count(['q' => MARKER, 'tab' => 'todos']) === 0, 'preflight: marcador de prueba ausente');

    // 1) Sanitización del request.
    $filtros = ticket_filters_from_request([]);
    $check(
        $filtros['tab'] === 'todos' && $filtros['q'] === null && $filtros['per_page'] === 25,
        'request: defaults tab=todos, q=null, per_page=25'
    );
    foreach (['abiertos', 'resueltos', 'cerrados', 'pendientes', 'recientes'] as $tab) {
        $check(
            ticket_filters_from_request(['tab' => $tab])['tab'] === $tab,
            'request: tab ' . $tab . ' aceptado'
        );
    }
    $check(
        ticket_filters_from_request(['tab' => 'no-existe'])['tab'] === 'todos',
        'request: tab inválido → todos'
    );
    $check(ticket_filters_from_request(['q' => '   '])['q'] === null, 'request: q vacío → null');
    $check(ticket_filters_from_request(['q' => ['x']])['q'] === null, 'request: q no escalar → null');
    $largo = ticket_filters_from_request(['q' => '  ' . str_repeat('á', 120) . '  '])['q'];
    $check(
        is_string($largo)
        && (function_exists('mb_strlen') ? mb_strlen($largo, 'UTF-8') : strlen($largo)) === 100
        && str_starts_with($largo, 'á'),
        'request: q con trim y máximo 100 caracteres'
    );

    // 2) Fragmentos WHERE y orden.
    [$where, $params] = ticket_filters_where(['q' => 'abc', 'tab' => 'resueltos']);
    $check(
        str_contains($where, 't.id LIKE ?') && str_contains($where, 't.titulo LIKE ?')
        && str_contains($where, 't.detalle LIKE ?') && str_contains($where, 'c.nombre LIKE ?')
        && str_contains($where, "e.nombre = 'Resuelto'") && count($params) === 4,
        'where: q con 4 LIKE y tab=resueltos'
    );
    $check(
        str_contains(ticket_filters_where(['tab' => 'abiertos'])[0], 'e.es_final = 0')
        && str_contains(ticket_filters_where(['tab' => 'pendientes'])[0], 'e.es_final = 0'),
        'where: abiertos y pendientes filtran e.es_final = 0'
    );
    $check(
        str_contains(ticket_filters_where(['tab' => 'cerrados'])[0], "e.nombre = 'Cerrado'"),
        'where: cerrados filtra por nombre'
    );
    $check(
        str_contains(ticket_filters_where(['tab' => 'recientes'])[0], 'INTERVAL 30 DAY'),
        'where: recientes conserva el filtro de 30 días'
    );
    $order = ticket_order_sql();
    $check(
        str_contains($order, "WHEN 'Resuelto' THEN 1")
        && str_contains($order, "WHEN 'Cerrado' THEN 2")
        && str_contains($order, "WHEN 'Cancelado' THEN 3")
        && str_ends_with($order, 't.fecha DESC, t.hora DESC, t.id DESC'),
        'orden: CASE de estados y fecha/hora/id DESC'
    );

    // 3) Datos de prueba: dos abiertos, un Resuelto, un Cerrado y un Cancelado.
    $tA = $makeTicket(MARKER . ' Titulo Unico Alfa', MARKER . ' detalle comun', 5, '09:00');
    $tB = $makeTicket(MARKER . ' Titulo Unico Beta', MARKER . ' ' . DETAIL_MARKER . ' detalle comun', 4, '10:00');
    $tRes = $makeTicket(MARKER . ' Titulo Unico Resuelto', MARKER . ' detalle comun', 3, '11:00');
    $tClo = $makeTicket(MARKER . ' Titulo Unico Cerrado', MARKER . ' detalle comun', 2, '12:00');
    $tCan = $makeTicket(MARKER . ' Titulo Unico Cancelado', MARKER . ' detalle comun', 1, '13:00');
    ticket_resolve($tRes['id'], 'Resolución de prueba WP-71b para filtros.', $admin);
    ticket_resolve($tClo['id'], 'Resolución de prueba WP-71b para cierre.', $admin);
    ticket_close_manual($tClo['id'], $admin);
    ticket_cancel($tCan['id'], null, $admin);

    $porMarcador = static fn(string $tab): array => array_column(
        ticket_fetch_all(['q' => MARKER, 'tab' => $tab]),
        'id'
    );
    $esperado = [$tB['id'], $tA['id'], $tRes['id'], $tClo['id'], $tCan['id']];

    // Cancelado es borrado lógico (§ 15): por defecto no aparece en Todos.
    $todos = ticket_fetch_all(['q' => MARKER, 'tab' => 'todos']);
    $check(
        array_column($todos, 'id') === [$tB['id'], $tA['id'], $tRes['id'], $tClo['id']],
        'tab=todos (default): orden abiertos → Resuelto → Cerrado, sin Cancelado'
    );
    $check(
        array_column($todos, 'estado') === ['Pendiente', 'Pendiente', 'Resuelto', 'Cerrado'],
        'tab=todos (default): estados sin Cancelado'
    );
    $adminTodos = ticket_fetch_all(['q' => MARKER, 'tab' => 'todos', 'incluir_cancelados' => true]);
    $check(
        array_column($adminTodos, 'id') === [$tB['id'], $tA['id'], $tRes['id'], $tClo['id'], $tCan['id']],
        'todos admin incluye Cancelado al final'
    );
    $check(ticket_count(['q' => MARKER, 'tab' => 'todos']) === 4, 'count default excluye Cancelado');
    $check(
        ticket_count(['q' => MARKER, 'tab' => 'todos', 'incluir_cancelados' => true]) === 5,
        'count admin incluye Cancelado'
    );
    $check($porMarcador('abiertos') === [$tB['id'], $tA['id']], 'tab=abiertos: solo no finales, fecha DESC');
    $check($porMarcador('pendientes') === $porMarcador('abiertos'), 'tab=pendientes: alias de abiertos');
    $check($porMarcador('resueltos') === [$tRes['id']], 'tab=resueltos: solo Resuelto');
    $check($porMarcador('cerrados') === [$tClo['id']], 'tab=cerrados: solo Cerrado');
    $recientes = ticket_fetch_all(['q' => MARKER, 'tab' => 'recientes']);
    $fechas = array_column($recientes, 'fecha');
    $check(
        count($recientes) === 4 && ($fechas === [] || min($fechas) >= $day(30)),
        'tab=recientes: filtro de fecha heredado y sin Cancelado'
    );

    // 4) Búsqueda libre por ID, título, detalle y cliente.
    $porId = ticket_fetch_all(['q' => $tRes['id'], 'tab' => 'todos']);
    $check(count($porId) === 1 && $porId[0]['id'] === $tRes['id'], 'q: busca por ID');
    $porTitulo = ticket_fetch_all(['q' => 'Titulo Unico Resuelto', 'tab' => 'todos']);
    $check(count($porTitulo) === 1 && $porTitulo[0]['id'] === $tRes['id'], 'q: busca por título');
    $porDetalle = ticket_fetch_all(['q' => DETAIL_MARKER, 'tab' => 'todos']);
    $check(count($porDetalle) === 1 && $porDetalle[0]['id'] === $tB['id'], 'q: busca por detalle');
    $nombreCliente = $tA['cliente'];
    $porCliente = ticket_fetch_all(['q' => $nombreCliente, 'tab' => 'todos']);
    $idsCliente = array_column($porCliente, 'id');
    $conCliente = count(array_filter($porCliente, static fn(array $r): bool => $r['cliente'] === $nombreCliente));
    $check(
        $conCliente >= 1 && in_array($tA['id'], $idsCliente, true),
        'q: busca por nombre de cliente (alias c)'
    );

    // 5) ticket_count coincide con el total sin paginar.
    $casos = [
        ['tab' => 'todos'],
        ['q' => MARKER, 'tab' => 'todos'],
        ['q' => MARKER, 'tab' => 'abiertos'],
        ['q' => MARKER, 'tab' => 'resueltos'],
        ['q' => MARKER, 'tab' => 'cerrados'],
        ['q' => DETAIL_MARKER, 'tab' => 'todos'],
        ['q' => $tA['id'], 'tab' => 'todos'],
        ['q' => $nombreCliente, 'tab' => 'todos'],
        ['cliente_id' => $clienteId, 'tab' => 'todos'],
        ['q' => MARKER, 'year' => (int) date('Y'), 'tab' => 'todos'],
    ];
    foreach ($casos as $i => $caso) {
        $check(
            ticket_count($caso) === count(ticket_fetch_all($caso)),
            'count coincide con fetch_all: caso ' . ($i + 1)
        );
    }

    // 6) Paginación sin duplicados ni pérdidas.
    $pagina = [];
    foreach ([0, 2, 4] as $offset) {
        $filas = ticket_fetch_list(['q' => MARKER, 'tab' => 'todos'], 2, $offset);
        $check(count($filas) === ($offset === 4 ? 0 : 2), 'paginación: offset ' . $offset);
        foreach ($filas as $fila) {
            $pagina[] = $fila['id'];
        }
    }
    $check($pagina === array_slice($esperado, 0, 4), 'paginación: concatena las filas en orden y sin duplicar');
    $check(count(array_unique($pagina)) === count($pagina), 'paginación: IDs únicos');
    $check(ticket_fetch_list(['q' => MARKER, 'tab' => 'todos'], 2, 10) === [], 'paginación: offset fuera de rango');

    // 7) Servicio de edición: bloqueos y transiciones permitidas.
    $tituloCerrado = ticket_fetch($tClo['id'])['titulo'];
    $expectRejection(
        static fn() => ticket_update($tClo['id'], ['titulo' => 'No se debe editar'], $admin),
        'update: Cerrado rechazado'
    );
    $check(ticket_fetch($tClo['id'])['titulo'] === $tituloCerrado, 'update: Cerrado queda intacto');

    $expectRejection(
        static fn() => ticket_update($tRes['id'], ['estado_id' => $pendienteId], $admin),
        'update: Resuelto con cambio de estado rechazado'
    );
    $check(ticket_fetch($tRes['id'])['estado'] === 'Resuelto', 'update: Resuelto conserva su estado');
    $editado = ticket_update($tRes['id'], ['titulo' => 'Resuelto editado por WP-71b'], $admin);
    $check(
        $editado['titulo'] === 'Resuelto editado por WP-71b' && $editado['estado'] === 'Resuelto',
        'update: Resuelto permite editar título'
    );
    $abiertoEditado = ticket_update($tA['id'], ['estado_id' => $enCursoId], $admin);
    $check($abiertoEditado['estado'] === 'En curso', 'update: abierto → otro estado abierto permitido');
    $expectException(
        TicketForbiddenException::class,
        static fn() => ticket_update($tA['id'], ['titulo' => 'Viewer no edita'], $viewer),
        'update: viewer rechazado'
    );

    // 8) La API traduce la excepción de conflicto a 409.
    $apiSource = (string) file_get_contents(dirname(__DIR__) . '/api/update_ticket.php');
    $check(
        preg_match('/catch\s*\(\s*TicketConflictException\b/', $apiSource) === 1
        && str_contains($apiSource, "json_error('conflict'")
        && str_contains($apiSource, '409'),
        'API: TicketConflictException → 409 conflict'
    );
} catch (Throwable $e) {
    $check(false, 'sin excepciones inesperadas', get_class($e) . ': ' . $e->getMessage());
} finally {
    $deleteComment = $pdo->prepare('DELETE FROM ticket_comentarios WHERE ticket_id = ?');
    $deleteHistory = $pdo->prepare('DELETE FROM historial_tickets WHERE ticket_id = ?');
    $deleteTicket = $pdo->prepare('DELETE FROM tickets WHERE id = ?');
    foreach ($createdIds as $idCreado) {
        $deleteComment->execute([$idCreado]);
        $deleteHistory->execute([$idCreado]);
        $deleteTicket->execute([$idCreado]);
    }
    $pdo->prepare('UPDATE contador_tickets SET ultimo = ? WHERE id = 1')->execute([$initialCounter]);
    $restore = $pdo->prepare('UPDATE clientes SET ultima_vez_usado = ? WHERE id = ?');
    foreach ($clientesOriginales as $idCliente => $ultima) {
        $restore->execute([$ultima, $idCliente]);
    }
}

$check($count('SELECT COUNT(*) FROM tickets') === $initialTickets, 'limpieza: tickets intactos');
$check($count('SELECT ultimo FROM contador_tickets WHERE id = 1') === $initialCounter, 'limpieza: contador intacto');
$check($countByState('Cerrado') === $initialStates['Cerrado'], 'limpieza: Cerrado intacto');
$check($countByState('Pendiente') === $initialStates['Pendiente'], 'limpieza: Pendiente intacto');
$check($countByState('Resuelto') === $initialStates['Resuelto'] && $countByState('Cancelado') === $initialStates['Cancelado'], 'limpieza: Resuelto y Cancelado intactos');
$check($count('SELECT COUNT(*) FROM ticket_comentarios') === $comentariosIniciales, 'limpieza: sin comentarios residuales');
$check($count('SELECT COUNT(*) FROM historial_tickets') === $historialInicial, 'limpieza: sin historial residual');
$check(ticket_count(['q' => MARKER, 'tab' => 'todos']) === 0, 'limpieza: sin tickets de prueba');
$clientesTras = [];
foreach ($pdo->query('SELECT id, ultima_vez_usado FROM clientes')->fetchAll() as $fila) {
    $clientesTras[(int) $fila['id']] = (string) $fila['ultima_vez_usado'];
}
$check($clientesTras === $clientesOriginales, 'limpieza: ultima_vez_usado restaurado');

echo sprintf('Resumen: %d/%d verificaciones OK' . PHP_EOL, $passed, $passed + $failed);
exit($failed === 0 ? 0 : 1);
