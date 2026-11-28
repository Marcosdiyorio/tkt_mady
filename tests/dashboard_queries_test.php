<?php
/**
 * tkt Mady — test de solo lectura del backend del dashboard v3 (WP-82a).
 * Uso: docker compose exec -T web php tests/dashboard_queries_test.php
 *
 * Verifica las formas y tipos de dashboard_open_now(), dashboard_period_stats(),
 * dashboard_daily(), dashboard_status() y dashboard_recent_activity() con dos
 * períodos (últimos 30 días y todo el histórico). No escribe en la DB: al final
 * compara los conteos de tickets, comentarios e historial tomados al inicio.
 * No depende de valores exactos de tickets (los datos locales pueden variar).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../inc/dashboard_queries.php';

$GLOBALS['dq_pass'] = 0;
$GLOBALS['dq_fail'] = 0;

/** @param list<bool> $_ */
function dq_check(string $label, bool $ok, string $detail = ''): void
{
    echo ($ok ? 'OK   ' : 'FAIL ') . $label
        . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
    $GLOBALS['dq_pass'] += $ok ? 1 : 0;
    $GLOBALS['dq_fail'] += $ok ? 0 : 1;
}

/** Compara dos listas de claves sin importar el orden. */
function dq_same_keys(array $actual, array $expected): bool
{
    $a = array_keys($actual);
    $e = $expected;
    sort($a);
    sort($e);

    return $a === $e;
}

$pdo = db();
$snapshot = static function (PDO $pdo): array {
    return [
        'tickets' => (int) $pdo->query('SELECT COUNT(*) FROM tickets')->fetchColumn(),
        'comentarios' => (int) $pdo->query('SELECT COUNT(*) FROM ticket_comentarios')->fetchColumn(),
        'historial' => (int) $pdo->query('SELECT COUNT(*) FROM historial_tickets')->fetchColumn(),
    ];
};
$antes = $snapshot($pdo);

$default = dashboard_default_period();
dq_check('dashboard_default_period: claves', dq_same_keys($default, ['preset', 'label', 'desde', 'hasta', 'days']));
dq_check('dashboard_default_period: 30 días inclusivos', (int) $default['days'] === 30
    && (string) $default['desde'] === date('Y-m-d', strtotime('-29 days')), (string) $default['desde']);

$baseFilters = [
    'year' => null,
    'cliente_id' => null,
    'categoria_id' => null,
    'prioridad_id' => null,
    'estado_id' => null,
    'tab' => 'todos',
];
$sets = [
    'últimos 30 días' => array_merge($baseFilters, [
        'desde' => (string) $default['desde'],
        'hasta' => (string) $default['hasta'],
    ]),
    'todo el histórico' => array_merge($baseFilters, [
        'desde' => '2000-01-01',
        'hasta' => date('Y-m-d'),
    ]),
];

$expectedStatsKeys = [
    'creados', 'finalizados', 'resueltos', 'cerrados', 'finalizados_pct',
    'tiempo_medio', 'tiempo_mediana', 'tiempo_n', 'dias', 'dias_habiles', 'promedio_diario',
];
$expectedDayKeys = ['key', 'label', 'creados', 'finalizados'];
$expectedEstadoKeys = ['id', 'nombre', 'color_hex', 'total', 'pct'];

foreach ($sets as $nombre => $filters) {
    $prefix = $nombre . ': ';

    // --- Abiertos ahora (global) ---
    $open = dashboard_open_now();
    dq_check($prefix . 'open_now: claves', dq_same_keys($open, ['total', 'by_estado', 'oldest_days']));
    dq_check($prefix . 'open_now: total entero', is_int($open['total'] ?? null));
    dq_check($prefix . 'open_now: by_estado es lista', is_array($open['by_estado'] ?? null));
    dq_check($prefix . 'open_now: oldest_days nulo o entero', $open['oldest_days'] === null
        || is_int($open['oldest_days']), var_export($open['oldest_days'] ?? null, true));
    $sumaEstados = 0;
    $estadosValidos = true;
    foreach ($open['by_estado'] as $fila) {
        $sumaEstados += (int) ($fila['total'] ?? 0);
        $estadosValidos = $estadosValidos && dq_same_keys($fila, ['id', 'nombre', 'color_hex', 'total'])
            && is_int($fila['id'] ?? null) && is_string($fila['nombre'] ?? null)
            && ($fila['color_hex'] === null || is_string($fila['color_hex']))
            && is_int($fila['total'] ?? null);
    }
    dq_check($prefix . 'open_now: filas con formas correctas', $estadosValidos);
    dq_check($prefix . 'open_now: desglose suma total', $sumaEstados === $open['total'],
        'desglose=' . $sumaEstados . ' total=' . $open['total']);
    $openDb = (int) $pdo->query(
        'SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id WHERE e.es_final = 0'
    )->fetchColumn();
    dq_check($prefix . 'open_now: total = abiertos en DB', $open['total'] === $openDb,
        'funcion=' . $open['total'] . ' db=' . $openDb);

    // --- KPIs del período ---
    $stats = dashboard_period_stats($filters);
    dq_check($prefix . 'period_stats: claves', dq_same_keys($stats, $expectedStatsKeys));
    $enteros = ['creados', 'finalizados', 'resueltos', 'cerrados', 'tiempo_n', 'dias', 'dias_habiles'];
    $tiposOk = true;
    foreach ($enteros as $clave) {
        $tiposOk = $tiposOk && is_int($stats[$clave] ?? null);
    }
    $tiposOk = $tiposOk && is_float($stats['finalizados_pct'] ?? null)
        && is_float($stats['promedio_diario'] ?? null)
        && ($stats['tiempo_medio'] === null || is_float($stats['tiempo_medio']))
        && ($stats['tiempo_mediana'] === null || is_float($stats['tiempo_mediana']));
    dq_check($prefix . 'period_stats: tipos', $tiposOk, json_encode($stats));
    dq_check($prefix . 'period_stats: finalizados = resueltos + cerrados',
        $stats['finalizados'] === $stats['resueltos'] + $stats['cerrados']);
    dq_check($prefix . 'period_stats: dias >= 1', $stats['dias'] >= 1);
    dq_check($prefix . 'period_stats: dias_habiles >= 1', $stats['dias_habiles'] >= 1);
    dq_check($prefix . 'period_stats: tiempo_n <= finalizados', $stats['tiempo_n'] <= $stats['finalizados']);
    dq_check($prefix . 'period_stats: promedio_diario = creados / dias_habiles',
        abs($stats['promedio_diario'] - ($stats['creados'] / max($stats['dias_habiles'], 1))) < 0.000001);
    dq_check($prefix . 'period_stats: pct 0–100', $stats['finalizados_pct'] >= 0.0
        && $stats['finalizados_pct'] <= 100.0);

    // --- Pulso diario ---
    $daily = dashboard_daily($filters);
    dq_check($prefix . 'daily: claves', dq_same_keys($daily, ['bucket', 'days', 'max']));
    dq_check($prefix . 'daily: bucket válido', in_array($daily['bucket'] ?? null, ['day', 'month'], true));
    dq_check($prefix . 'daily: days no vacío', is_array($daily['days'] ?? null) && $daily['days'] !== []);
    dq_check($prefix . 'daily: max entero >= 0', is_int($daily['max'] ?? null) && $daily['max'] >= 0);
    $puntosValidos = true;
    $maximo = 0;
    $clavesVistas = [];
    foreach ($daily['days'] as $punto) {
        $puntosValidos = $puntosValidos && dq_same_keys($punto, $expectedDayKeys)
            && is_string($punto['key'] ?? null) && ($punto['key'] ?? '') !== ''
            && is_string($punto['label'] ?? null) && ($punto['label'] ?? '') !== ''
            && is_int($punto['creados'] ?? null) && is_int($punto['finalizados'] ?? null);
        $maximo = max($maximo, (int) ($punto['creados'] ?? 0), (int) ($punto['finalizados'] ?? 0));
        $clavesVistas[(string) ($punto['key'] ?? '')] = true;
    }
    dq_check($prefix . 'daily: puntos con formas correctas', $puntosValidos);
    dq_check($prefix . 'daily: claves únicas', count($clavesVistas) === count($daily['days']));
    dq_check($prefix . 'daily: max >= todos los puntos', $daily['max'] >= $maximo);
    if ($daily['bucket'] === 'day') {
        dq_check($prefix . 'daily: un punto por día', count($daily['days']) === $stats['dias'],
            'puntos=' . count($daily['days']) . ' dias=' . $stats['dias']);
    }
    $sumaCreados = array_sum(array_column($daily['days'], 'creados'));
    $sumaFinalizados = array_sum(array_column($daily['days'], 'finalizados'));
    dq_check($prefix . 'daily: creados coincide con KPI', $sumaCreados === $stats['creados'],
        'serie=' . $sumaCreados . ' kpi=' . $stats['creados']);
    dq_check($prefix . 'daily: finalizados coincide con KPI', $sumaFinalizados === $stats['finalizados'],
        'serie=' . $sumaFinalizados . ' kpi=' . $stats['finalizados']);

    // --- Estados del período ---
    $status = dashboard_status($filters);
    $sumaStatus = 0;
    $statusValido = is_array($status);
    $pctStatus = 0.0;
    foreach ($status as $fila) {
        $sumaStatus += (int) ($fila['total'] ?? 0);
        $pctStatus += (float) ($fila['pct'] ?? 0);
        $statusValido = $statusValido && dq_same_keys($fila, $expectedEstadoKeys)
            && is_int($fila['id'] ?? null) && is_string($fila['nombre'] ?? null)
            && ($fila['color_hex'] === null || is_string($fila['color_hex']))
            && is_int($fila['total'] ?? null) && is_float($fila['pct'] ?? null);
    }
    dq_check($prefix . 'status: filas con formas correctas', $statusValido);
    dq_check($prefix . 'status: suma = creados del período', $sumaStatus === $stats['creados'],
        'suma=' . $sumaStatus . ' creados=' . $stats['creados']);
    dq_check($prefix . 'status: porcentajes suman 100', $status === []
        || abs($pctStatus - 100.0) < 0.001, number_format($pctStatus, 4, '.', ''));
}

// --- Cancelado como borrado lógico (WP-96 / contrato § 15) ---
$historico = array_merge($baseFilters, [
    'desde' => '2000-01-01',
    'hasta' => date('Y-m-d'),
]);
$statusHistorico = dashboard_status($historico);
$canceladoEnStatus = false;
foreach ($statusHistorico as $fila) {
    if (($fila['nombre'] ?? '') === 'Cancelado') {
        $canceladoEnStatus = true;
        break;
    }
}
dq_check('status: sin Cancelado en ningún período', !$canceladoEnStatus);

$openEstado = dashboard_open_now()['by_estado'] ?? [];
$canceladoEnAbiertos = false;
foreach ($openEstado as $fila) {
    if (($fila['nombre'] ?? '') === 'Cancelado') {
        $canceladoEnAbiertos = true;
        break;
    }
}
dq_check('open_now: by_estado sin Cancelado', !$canceladoEnAbiertos);

$sumaAnios = array_sum(array_column(dashboard_years(), 'total'));
$noCanceladosDb = (int) $pdo->query(
    'SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id '
    . "WHERE e.nombre <> 'Cancelado'"
)->fetchColumn();
dq_check('years: suma = tickets no cancelados en DB', $sumaAnios === $noCanceladosDb,
    'suma=' . $sumaAnios . ' db=' . $noCanceladosDb);

$idsCancelados = array_map('strval', $pdo->query(
    'SELECT t.id FROM tickets t JOIN estados e ON e.id = t.estado_id '
    . "WHERE e.nombre = 'Cancelado'"
)->fetchAll(PDO::FETCH_COLUMN));
$activityIds = array_column(dashboard_recent_activity(20), 'ticket_id');
$canceladoEnActividad = array_intersect($activityIds, $idsCancelados) !== [];
dq_check('recent_activity: sin IDs cancelados', !$canceladoEnActividad,
    'ids cancelados=' . implode(',', $idsCancelados));

// --- Movimientos recientes (sin filtros) ---
$activityKeys = ['id', 'ticket_id', 'titulo', 'usuario', 'tipo', 'comentario', 'creado_en'];
foreach ([['por defecto', 6, 6], ['máximo', 20, 20], ['clamp alto', 25, 20], ['clamp bajo', 0, 1]] as $caso) {
    [$etiqueta, $pedido, $tope] = $caso;
    $filas = dashboard_recent_activity($pedido);
    $validas = is_array($filas) && count($filas) <= $tope;
    foreach ($filas as $fila) {
        $validas = $validas && dq_same_keys($fila, $activityKeys)
            && is_int($fila['id'] ?? null) && is_string($fila['ticket_id'] ?? null)
            && is_string($fila['titulo'] ?? null) && is_string($fila['usuario'] ?? null)
            && is_string($fila['tipo'] ?? null) && is_string($fila['comentario'] ?? null)
            && is_string($fila['creado_en'] ?? null);
    }
    dq_check('recent_activity: ' . $etiqueta . ' (límite ' . $tope . ')', $validas,
        'filas=' . count($filas));
}

$despues = $snapshot($pdo);
dq_check('solo lectura: sin cambios en tickets/comentarios/historial', $antes === $despues,
    json_encode(['antes' => $antes, 'despues' => $despues]));

echo sprintf(
    'Resumen: %d/%d verificaciones OK' . PHP_EOL,
    $GLOBALS['dq_pass'],
    $GLOBALS['dq_pass'] + $GLOBALS['dq_fail']
);
exit($GLOBALS['dq_fail'] === 0 ? 0 : 1);
