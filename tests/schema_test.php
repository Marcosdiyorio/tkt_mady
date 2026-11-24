<?php
/**
 * tkt Mady — verificación del esquema y los datos semilla (WP-51).
 * Uso: docker compose exec -T web php tests/schema_test.php
 *
 * Solo lectura: information_schema + COUNT(*). No inserta, actualiza ni borra
 * nada; imprimir "api_key" o hashes está fuera de alcance.
 * Contrato: docs/contratos.md § 2.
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

// --- 1. Tablas ---------------------------------------------------------------
$expectedTables = [
    'canales', 'categorias', 'clientes', 'config_ia', 'contador_tickets', 'estados',
    'historial_tickets', 'prioridades', 'proveedores', 'subtipos', 'tickets', 'usuarios',
];
$stmt = $pdo->query(
    "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()"
);
$actualTables = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
sort($actualTables);
st_check('12 tablas del contrato', $actualTables === $expectedTables,
    'tablas=' . implode(', ', $actualTables));

// --- 2. Columnas clave (conjunto exacto por tabla) ---------------------------
$expectedColumns = [
    'usuarios' => ['id', 'username', 'password_hash', 'rol', 'activo'],
    'config_ia' => ['id', 'api_key', 'modelo', 'prompt_sistema', 'temperatura'],
    'clientes' => ['id', 'nombre', 'activo', 'ultima_vez_usado'],
    'categorias' => ['id', 'nombre', 'activo'],
    'subtipos' => ['id', 'categoria_id', 'nombre', 'activo'],
    'proveedores' => ['id', 'nombre', 'activo'],
    'canales' => ['id', 'nombre', 'activo'],
    'prioridades' => ['id', 'nombre', 'color_hex'],
    'estados' => ['id', 'nombre', 'es_final', 'color_hex'],
    'tickets' => [
        'id', 'fecha', 'hora', 'cliente_id', 'categoria_id', 'subtipo_id',
        'proveedor_id', 'canal_id', 'prioridad_id', 'estado_id', 'titulo', 'detalle',
        'fecha_resolucion', 'cargado_por_ia', 'ia_confianza', 'ia_razon', 'creado_por',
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

// --- 4. Foreign keys (tabla, columna, referencia, acción ON DELETE) ----------
$expectedFks = [
    'historial_tickets.ticket_id>tickets.id:CASCADE',
    'historial_tickets.usuario_id>usuarios.id:SET NULL',
    'subtipos.categoria_id>categorias.id:RESTRICT',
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
st_check('11 foreign keys con su ON DELETE', $actualFks === $expectedFks,
    'obtenidas=' . implode(', ', $actualFks));

// --- 5. Índices --------------------------------------------------------------
$expectedIndexes = [
    'tickets.idx_tickets_fecha' => ['fecha'],
    'tickets.idx_tickets_cliente' => ['cliente_id'],
    'tickets.idx_tickets_categoria' => ['categoria_id'],
    'tickets.idx_tickets_prioridad' => ['prioridad_id'],
    'tickets.idx_tickets_estado' => ['estado_id'],
    'tickets.PRIMARY' => ['id'],
    'subtipos.uq_subtipo_categoria' => ['categoria_id', 'nombre'],
];
$stmt = $pdo->query(
    "SELECT TABLE_NAME, INDEX_NAME, COLUMN_NAME, SEQ_IN_INDEX, NON_UNIQUE "
    . "FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() "
    . "AND ((TABLE_NAME = 'tickets' AND INDEX_NAME IN ("
    . "'PRIMARY','idx_tickets_fecha','idx_tickets_cliente','idx_tickets_categoria',"
    . "'idx_tickets_prioridad','idx_tickets_estado')) "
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

// --- 6. Conteos del contrato -------------------------------------------------
$expectedCounts = [
    'usuarios' => 2,
    'clientes' => 27,
    'categorias' => 10,
    'subtipos' => 30,
    'proveedores' => 13,
    'canales' => 5,
    'prioridades' => 3,
    'estados' => 7,
    'tickets' => 752,
];
foreach ($expectedCounts as $table => $expected) {
    $actual = st_count($pdo, (string) $table);
    st_check((string) $table . ' = ' . $expected, $actual === $expected, 'obtenido=' . $actual);
}

$stmt = $pdo->query(
    "SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id "
    . "WHERE e.nombre = 'Pendiente'"
);
$pendientes = (int) $stmt->fetchColumn();
st_check('tickets pendientes = 3', $pendientes === 3, 'obtenido=' . $pendientes);

$stmt = $pdo->query('SELECT ultimo FROM contador_tickets WHERE id = 1');
$contador = (int) $stmt->fetchColumn();
st_check('contador_tickets.ultimo = 752', $contador === 752, 'obtenido=' . $contador);
st_check('contador_tickets tiene una sola fila', st_count($pdo, 'contador_tickets') === 1);

$stmt = $pdo->query('SELECT COUNT(*) FROM config_ia WHERE id = 1');
st_check('config_ia id=1 existe', (int) $stmt->fetchColumn() === 1);
st_check('config_ia tiene una sola fila', st_count($pdo, 'config_ia') === 1);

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
