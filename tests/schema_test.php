<?php
/**
 * tkt Mady — verificación del esquema y los datos semilla (WP-51 / WP-76a v2).
 * Uso: docker compose exec -T web php tests/schema_test.php
 *
 * Solo lectura: information_schema + COUNT(*). No inserta, actualiza ni borra
 * nada; imprimir "api_key" o hashes está fuera de alcance.
 * Contrato: docs/contratos.md § 2, § 12.2 (v2) y § 14.2.1 (apariencia v4).
 *
 * Los conteos de tickets son dinámicos: el dataset histórico del CSV tiene
 * 752 filas y la base local puede tener altas posteriores (755 en el estado
 * de referencia). Se verifican mínimos y coherencia, no números fijos.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    getenv('DB_HOST') ?: 'db',
    getenv('DB_PORT') ?: '3306',
    getenv('DB_NAME') ?: 'tkt_mady'
);

try {
    $pdo = new PDO($dsn, getenv('DB_USER') ?: 'tkt', getenv('DB_PASSWORD') ?: 'tktpass', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5,
    ]);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: no se pudo conectar a la base: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

$st_pass = 0;
$st_fail = 0;

/** Imprime el resultado de una verificación y lleva el conteo. */
function st_check(string $label, bool $ok, string $detail = ''): void
{
    global $st_pass, $st_fail;
    echo ($ok ? 'OK   ' : 'FAIL ') . $label
        . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
    if ($ok) {
        $st_pass++;
    } else {
        $st_fail++;
    }
}

/** @return list<string> */
function st_columns(PDO $pdo, string $table): array
{
    $stmt = $pdo->prepare(
        'SELECT COLUMN_NAME FROM information_schema.COLUMNS '
        . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);
    $columns = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    sort($columns);

    return $columns;
}

/** @return array{DATA_TYPE:string,COLUMN_KEY:string}|null */
function st_column_meta(PDO $pdo, string $table, string $column): ?array
{
    $stmt = $pdo->prepare(
        'SELECT DATA_TYPE, COLUMN_KEY FROM information_schema.COLUMNS '
        . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);
    $row = $stmt->fetch();

    return is_array($row) ? $row : null;
}

/** Consulta de conteo sobre una tabla del contrato (nombre de una whitelist). */
function st_count(PDO $pdo, string $table): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM `' . $table . '`');
    $stmt->execute();

    return (int) $stmt->fetchColumn();
}

/** Verifica que una columna exista con el tipo SQL esperado. */
function st_column_type(PDO $pdo, string $table, string $column, string $expectedType): void
{
    $meta = st_column_meta($pdo, $table, $column);
    st_check(
        $table . '.' . $column . ' ' . strtoupper($expectedType),
        is_array($meta) && strtolower((string) ($meta['DATA_TYPE'] ?? '')) === strtolower($expectedType),
        is_array($meta) ? 'tipo=' . $meta['DATA_TYPE'] : 'columna ausente'
    );
}

// --- 1. Tablas ---------------------------------------------------------------
$expectedTables = [
    'canales', 'categorias', 'clientes', 'config_apariencia', 'config_ia',
    'contador_tickets', 'estados', 'historial_tickets', 'prioridades',
    'proveedores', 'subtipos', 'ticket_comentarios', 'tickets', 'usuarios',
];
$stmt = $pdo->query(
    "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()"
);
$actualTables = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
sort($actualTables);
st_check('14 tablas del contrato v4', $actualTables === $expectedTables,
    'tablas=' . implode(', ', $actualTables));

// --- 2. Columnas clave (conjunto exacto por tabla) ---------------------------
$expectedColumns = [
    'usuarios' => ['id', 'username', 'password_hash', 'rol', 'activo'],
    'config_apariencia' => ['id', 'paleta', 'actualizado_en'],
    'config_ia' => ['id', 'api_key', 'modelo', 'prompt_sistema', 'temperatura'],
    'clientes' => ['id', 'nombre', 'activo', 'ultima_vez_usado'],
    'categorias' => ['id', 'nombre', 'activo'],
    'subtipos' => ['id', 'categoria_id', 'nombre', 'activo'],
    'proveedores' => ['id', 'nombre', 'activo'],
    'canales' => ['id', 'nombre', 'activo'],
    'prioridades' => ['id', 'nombre', 'color_hex'],
    'estados' => ['id', 'nombre', 'orden', 'es_final', 'bloquea_edicion', 'color_hex'],
    'tickets' => [
        'id', 'fecha', 'hora', 'cliente_id', 'categoria_id', 'subtipo_id',
        'proveedor_id', 'canal_id', 'prioridad_id', 'estado_id', 'titulo', 'detalle',
        'fecha_resolucion', 'fecha_cierre_programado', 'fecha_cierre',
        'cargado_por_ia', 'ia_confianza', 'ia_razon', 'creado_por',
    ],
    'ticket_comentarios' => [
        'id', 'ticket_id', 'usuario_id', 'tipo', 'comentario', 'creado_en',
    ],
    'historial_tickets' => [
        'id', 'ticket_id', 'usuario_id', 'campo_modificado', 'valor_anterior',
        'valor_nuevo', 'fecha',
    ],
    'contador_tickets' => ['id', 'ultimo'],
];
foreach ($expectedColumns as $table => $columns) {
    $expected = $columns;
    sort($expected);
    $actual = st_columns($pdo, (string) $table);
    st_check('columnas de ' . $table, $actual === $expected,
        'obtenidas=' . implode(', ', $actual));
}

// --- 3. Tipos y llaves primarias clave ---------------------------------------
$ticketId = st_column_meta($pdo, 'tickets', 'id');
st_check('tickets.id VARCHAR PRIMARY KEY',
    is_array($ticketId)
    && strtolower((string) ($ticketId['DATA_TYPE'] ?? '')) === 'varchar'
    && ($ticketId['COLUMN_KEY'] ?? '') === 'PRI');
$contadorUltimo = st_column_meta($pdo, 'contador_tickets', 'ultimo');
st_check('contador_tickets.ultimo INT',
    is_array($contadorUltimo)
    && strtolower((string) ($contadorUltimo['DATA_TYPE'] ?? '')) === 'int');
$configIaId = st_column_meta($pdo, 'config_ia', 'id');
st_check('config_ia.id TINYINT PRIMARY KEY',
    is_array($configIaId)
    && strtolower((string) ($configIaId['DATA_TYPE'] ?? '')) === 'tinyint'
    && ($configIaId['COLUMN_KEY'] ?? '') === 'PRI');

// Columnas nuevas de v2 (contrato § 12.2).
st_column_type($pdo, 'estados', 'orden', 'tinyint');
st_column_type($pdo, 'estados', 'bloquea_edicion', 'tinyint');
st_column_type($pdo, 'tickets', 'fecha_cierre_programado', 'date');
st_column_type($pdo, 'tickets', 'fecha_cierre', 'date');
st_column_type($pdo, 'ticket_comentarios', 'tipo', 'enum');
$comentarioId = st_column_meta($pdo, 'ticket_comentarios', 'id');
st_check('ticket_comentarios.id INT PRIMARY KEY',
    is_array($comentarioId)
    && strtolower((string) ($comentarioId['DATA_TYPE'] ?? '')) === 'int'
    && ($comentarioId['COLUMN_KEY'] ?? '') === 'PRI');

// --- 4. Foreign keys (tabla, columna, referencia, acción ON DELETE) ----------
$expectedFks = [
    'historial_tickets.ticket_id>tickets.id:CASCADE',
    'historial_tickets.usuario_id>usuarios.id:SET NULL',
    'subtipos.categoria_id>categorias.id:RESTRICT',
    'ticket_comentarios.ticket_id>tickets.id:CASCADE',
    'ticket_comentarios.usuario_id>usuarios.id:SET NULL',
    'tickets.canal_id>canales.id:RESTRICT',
    'tickets.categoria_id>categorias.id:RESTRICT',
    'tickets.cliente_id>clientes.id:RESTRICT',
    'tickets.creado_por>usuarios.id:SET NULL',
    'tickets.estado_id>estados.id:RESTRICT',
    'tickets.prioridad_id>prioridades.id:RESTRICT',
    'tickets.proveedor_id>proveedores.id:SET NULL',
    'tickets.subtipo_id>subtipos.id:SET NULL',
];
$stmt = $pdo->query(
    'SELECT kcu.TABLE_NAME, kcu.COLUMN_NAME, kcu.REFERENCED_TABLE_NAME, '
    . 'kcu.REFERENCED_COLUMN_NAME, rc.DELETE_RULE '
    . 'FROM information_schema.REFERENTIAL_CONSTRAINTS rc '
    . 'JOIN information_schema.KEY_COLUMN_USAGE kcu '
    . 'ON kcu.CONSTRAINT_SCHEMA = rc.CONSTRAINT_SCHEMA '
    . 'AND kcu.CONSTRAINT_NAME = rc.CONSTRAINT_NAME '
    . 'WHERE rc.CONSTRAINT_SCHEMA = DATABASE()'
);
$actualFks = [];
foreach ($stmt->fetchAll() as $row) {
    $actualFks[] = sprintf(
        '%s.%s>%s.%s:%s',
        $row['TABLE_NAME'],
        $row['COLUMN_NAME'],
        $row['REFERENCED_TABLE_NAME'],
        $row['REFERENCED_COLUMN_NAME'],
        $row['DELETE_RULE']
    );
}
sort($actualFks);
st_check('13 foreign keys con su ON DELETE', $actualFks === $expectedFks,
    'obtenidas=' . implode(', ', $actualFks));

// --- 5. Índices --------------------------------------------------------------
$expectedIndexes = [
    'tickets.idx_tickets_fecha' => ['fecha'],
    'tickets.idx_tickets_cliente' => ['cliente_id'],
    'tickets.idx_tickets_categoria' => ['categoria_id'],
    'tickets.idx_tickets_prioridad' => ['prioridad_id'],
    'tickets.idx_tickets_estado' => ['estado_id'],
    'tickets.idx_tickets_cierre' => ['estado_id', 'fecha_cierre_programado'],
    'tickets.PRIMARY' => ['id'],
    'ticket_comentarios.idx_comentarios_ticket' => ['ticket_id', 'creado_en'],
    'ticket_comentarios.PRIMARY' => ['id'],
    'subtipos.uq_subtipo_categoria' => ['categoria_id', 'nombre'],
];
$stmt = $pdo->query(
    "SELECT TABLE_NAME, INDEX_NAME, COLUMN_NAME, SEQ_IN_INDEX, NON_UNIQUE "
    . "FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() "
    . "AND ((TABLE_NAME = 'tickets' AND INDEX_NAME IN ("
    . "'PRIMARY','idx_tickets_fecha','idx_tickets_cliente','idx_tickets_categoria',"
    . "'idx_tickets_prioridad','idx_tickets_estado','idx_tickets_cierre')) "
    . "OR (TABLE_NAME = 'ticket_comentarios' AND INDEX_NAME IN "
    . "('PRIMARY','idx_comentarios_ticket')) "
    . "OR (TABLE_NAME = 'subtipos' AND INDEX_NAME = 'uq_subtipo_categoria')) "
    . "ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX"
);
$indexes = [];
foreach ($stmt->fetchAll() as $row) {
    $key = $row['TABLE_NAME'] . '.' . $row['INDEX_NAME'];
    $indexes[$key]['columns'][] = (string) $row['COLUMN_NAME'];
    $indexes[$key]['unique'] = (int) $row['NON_UNIQUE'] === 0;
}
foreach ($expectedIndexes as $key => $columns) {
    $actual = $indexes[$key]['columns'] ?? [];
    st_check('índice ' . $key, $actual === $columns,
        'columnas=' . implode(',', $actual));
}
st_check('tickets.PRIMARY es UNIQUE', ($indexes['tickets.PRIMARY']['unique'] ?? false) === true);
st_check('uq_subtipo_categoria es UNIQUE',
    ($indexes['subtipos.uq_subtipo_categoria']['unique'] ?? false) === true);

// --- 6. Conteos del contrato (dinámicos: CSV 752 + altas locales) ------------
$expectedCounts = [
    'usuarios' => 2,
    'clientes' => 27,
    'categorias' => 10,
    'subtipos' => 30,
    'proveedores' => 13,
    'canales' => 5,
    'prioridades' => 3,
    'estados' => 7,
];
foreach ($expectedCounts as $table => $expected) {
    $actual = st_count($pdo, (string) $table);
    st_check((string) $table . ' >= ' . $expected, $actual >= $expected, 'obtenido=' . $actual);
}

$totalTickets = st_count($pdo, 'tickets');
st_check('tickets >= 752 del CSV', $totalTickets >= 752, 'obtenido=' . $totalTickets);

$conteosEstado = [];
foreach ($pdo->query(
    'SELECT e.nombre, COUNT(*) AS n FROM tickets t JOIN estados e ON e.id = t.estado_id '
    . 'GROUP BY e.nombre'
) as $row) {
    $conteosEstado[(string) $row['nombre']] = (int) $row['n'];
}
$cerrados = (int) ($conteosEstado['Cerrado'] ?? 0);
st_check('tickets Cerrado >= 749 de la migración', $cerrados >= 749, 'obtenido=' . $cerrados);
// Los tickets pueden moverse de estado por uso real (F-024): no se fijan
// Pendiente/Resuelto exactos. El baseline histórico queda cubierto por
// Cerrado >= 749 y total >= 752; la suma por estado se valida abajo.
st_check('conteos por estado cuadran con el total',
    array_sum($conteosEstado) === $totalTickets,
    'suma=' . array_sum($conteosEstado) . ' total=' . $totalTickets);

// Fechas de cierre de la migración (contrato § 12.8).
$conCierre = (int) $pdo->query(
    "SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id "
    . "WHERE e.nombre = 'Cerrado' AND t.fecha_cierre IS NOT NULL"
)->fetchColumn();
st_check('todo Cerrado tiene fecha_cierre', $conCierre === $cerrados,
    'con fecha=' . $conCierre . ' cerrados=' . $cerrados);
$conProgramadoEnCerrados = (int) $pdo->query(
    "SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id "
    . "WHERE e.nombre = 'Cerrado' AND t.fecha_cierre_programado IS NOT NULL"
)->fetchColumn();
st_check('Cerrado sin fecha_cierre_programado', $conProgramadoEnCerrados === 0,
    'obtenido=' . $conProgramadoEnCerrados);

// Semilla de estados v2 (contrato § 12.2).
$expectedEstados = [
    'Pendiente' => [10, 0, 0],
    'Planificado' => [20, 0, 0],
    'En curso' => [30, 0, 0],
    'En espera' => [40, 0, 0],
    'Resuelto' => [50, 1, 0],
    'Cerrado' => [60, 1, 1],
    'Cancelado' => [70, 1, 1],
];
$actualEstados = [];
foreach ($pdo->query('SELECT nombre, orden, es_final, bloquea_edicion FROM estados') as $row) {
    $actualEstados[(string) $row['nombre']] = [
        (int) $row['orden'],
        (int) $row['es_final'],
        (int) $row['bloquea_edicion'],
    ];
}
ksort($expectedEstados);
ksort($actualEstados);
st_check('semilla de estados (orden/es_final/bloquea_edicion)',
    $actualEstados === $expectedEstados,
    'obtenido=' . json_encode($actualEstados, JSON_UNESCAPED_UNICODE));

$contador = (int) $pdo->query('SELECT ultimo FROM contador_tickets WHERE id = 1')->fetchColumn();
st_check('contador_tickets.ultimo >= 752', $contador >= 752, 'obtenido=' . $contador);
st_check('contador_tickets coherente con los tickets', $contador >= $totalTickets,
    'contador=' . $contador . ' tickets=' . $totalTickets);
st_check('contador_tickets tiene una sola fila', st_count($pdo, 'contador_tickets') === 1);

$stmt = $pdo->query('SELECT COUNT(*) FROM config_ia WHERE id = 1');
st_check('config_ia id=1 existe', (int) $stmt->fetchColumn() === 1);
st_check('config_ia tiene una sola fila', st_count($pdo, 'config_ia') === 1);

// Apariencia global v4 (contrato § 14.2.1): una sola fila y valor en whitelist.
$aparienciaId = st_column_meta($pdo, 'config_apariencia', 'id');
st_check('config_apariencia.id TINYINT PRIMARY KEY',
    is_array($aparienciaId)
    && strtolower((string) ($aparienciaId['DATA_TYPE'] ?? '')) === 'tinyint'
    && ($aparienciaId['COLUMN_KEY'] ?? '') === 'PRI');
st_column_type($pdo, 'config_apariencia', 'paleta', 'varchar');
st_check('config_apariencia tiene una sola fila', st_count($pdo, 'config_apariencia') === 1);
$paletaGuardada = (string) $pdo->query(
    'SELECT paleta FROM config_apariencia WHERE id = 1'
)->fetchColumn();
st_check('config_apariencia id=1 con paleta válida',
    in_array($paletaGuardada, ['verde', 'azul', 'sepia', 'mady'], true),
    'paleta=' . $paletaGuardada);

// La tabla de comentarios puede tener filas de los tests de workflow: sólo se
// verifica que sea consultable y que sus tipos estén dentro del contrato.
$tiposComentario = [];
foreach ($pdo->query('SELECT DISTINCT tipo FROM ticket_comentarios') as $row) {
    $tiposComentario[] = (string) $row['tipo'];
}
$tiposValidos = ['comentario', 'resolucion', 'cierre_automatico', 'reapertura'];
st_check('tipos de ticket_comentarios válidos',
    array_diff($tiposComentario, $tiposValidos) === [],
    'tipos=' . implode(', ', $tiposComentario));

// --- 7. Usuarios semilla (sin imprimir hashes) -------------------------------
$stmt = $pdo->query("SELECT username, rol, activo FROM usuarios WHERE username IN ('admin','viewer')");
$seedUsers = [];
foreach ($stmt->fetchAll() as $row) {
    $seedUsers[(string) $row['username']] = [
        'rol' => (string) $row['rol'],
        'activo' => (int) $row['activo'],
    ];
}
st_check('admin es admin activo',
    ($seedUsers['admin']['rol'] ?? '') === 'admin'
    && ($seedUsers['admin']['activo'] ?? 0) === 1);
st_check('viewer es viewer activo',
    ($seedUsers['viewer']['rol'] ?? '') === 'viewer'
    && ($seedUsers['viewer']['activo'] ?? 0) === 1);

$total = $st_pass + $st_fail;
printf('Resumen: %d/%d verificaciones OK' . PHP_EOL, $st_pass, $total);
exit($st_fail === 0 ? 0 : 1);
