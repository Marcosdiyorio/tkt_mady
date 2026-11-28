<?php
/**
 * tkt Mady — verificación de la migración v2 (WP-70).
 *
 * Uso: docker compose exec -T web php tests/migration_test.php
 * Contrato: docs/contratos.md § 12.2 y § 12.8. No modifica la base: solo lee,
 * ejecuta la migración de datos en --dry-run y emite un SQL a /tmp/opencode.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$passed = 0;
$failed = 0;

$check = static function (bool $ok, string $label) use (&$passed, &$failed): void {
    if ($ok) {
        $passed++;
        echo 'OK   ' . $label . PHP_EOL;
    } else {
        $failed++;
        echo 'FAIL ' . $label . PHP_EOL;
    }
};

try {
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        getenv('DB_HOST') ?: 'db',
        getenv('DB_PORT') ?: '3306',
        getenv('DB_NAME') ?: 'tkt_mady'
    );
    $pdo = new PDO($dsn, getenv('DB_USER') ?: 'tkt', getenv('DB_PASSWORD') ?: 'tktpass', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ]);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: no se pudo conectar a la base: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

/** Helpers de metadata (information_schema, sin datos de clientes). */
$exists = static function (string $sql, array $params) use ($pdo): bool {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn() > 0;
};
$columnExists = static function (string $table, string $column) use ($exists): bool {
    return $exists(
        'SELECT COUNT(*) FROM information_schema.COLUMNS '
        . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        [$table, $column]
    );
};
$tableExists = static function (string $table) use ($exists): bool {
    return $exists(
        'SELECT COUNT(*) FROM information_schema.TABLES '
        . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
        [$table]
    );
};
$indexExists = static function (string $table, string $index) use ($exists): bool {
    return $exists(
        'SELECT COUNT(*) FROM information_schema.STATISTICS '
        . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
        [$table, $index]
    );
};

echo 'tkt Mady — test de migración v2' . PHP_EOL;

// 1. Esquema nuevo.
$check($columnExists('estados', 'orden'), 'estados.orden existe');
$check($columnExists('estados', 'bloquea_edicion'), 'estados.bloquea_edicion existe');
$check($columnExists('tickets', 'fecha_cierre_programado'), 'tickets.fecha_cierre_programado existe');
$check($columnExists('tickets', 'fecha_cierre'), 'tickets.fecha_cierre existe');
$check($indexExists('tickets', 'idx_tickets_cierre'), 'índice idx_tickets_cierre existe');
$check($tableExists('ticket_comentarios'), 'tabla ticket_comentarios existe');
$check($columnExists('ticket_comentarios', 'tipo'), 'ticket_comentarios.tipo existe');
$check($columnExists('ticket_comentarios', 'comentario'), 'ticket_comentarios.comentario existe');
$check(
    $indexExists('ticket_comentarios', 'idx_comentarios_ticket'),
    'índice idx_comentarios_ticket existe'
);
$tipoCol = $pdo->query("SHOW COLUMNS FROM ticket_comentarios LIKE 'tipo'")->fetch();
$tipoDef = is_array($tipoCol) ? (string)$tipoCol['Type'] : '';
$check(
    str_contains($tipoDef, 'comentario') && str_contains($tipoDef, 'resolucion')
    && str_contains($tipoDef, 'cierre_automatico') && str_contains($tipoDef, 'reapertura'),
    'ticket_comentarios.tipo enum con los 4 valores del contrato'
);

// 2. Catálogo de estados: orden, bloqueo y es_final.
$expectedStates = [
    'Pendiente' => [10, 0, 0],
    'Planificado' => [20, 0, 0],
    'En curso' => [30, 0, 0],
    'En espera' => [40, 0, 0],
    'Resuelto' => [50, 0, 1],
    'Cerrado' => [60, 1, 1],
    'Cancelado' => [70, 1, 1],
];
$stmt = $pdo->query('SELECT nombre, orden, bloquea_edicion, es_final FROM estados');
$states = [];
foreach ($stmt->fetchAll() as $row) {
    $states[(string)$row['nombre']] = [
        (int)$row['orden'],
        (int)$row['bloquea_edicion'],
        (int)$row['es_final'],
    ];
}
foreach ($expectedStates as $nombre => $expected) {
    $actual = $states[$nombre] ?? null;
    $check(
        $actual === $expected,
        sprintf(
            'estado %s: orden=%d bloquea_edicion=%d es_final=%d',
            $nombre,
            $expected[0],
            $expected[1],
            $expected[2]
        )
    );
}

// 3. Conteos posteriores a la migración.
$row = $pdo->query(
    'SELECT SUM(e.nombre = "Resuelto") AS resueltos, '
    . 'SUM(e.nombre = "Cerrado") AS cerrados, '
    . 'SUM(e.nombre = "Pendiente") AS pendientes, '
    . 'COUNT(*) AS total '
    . 'FROM tickets t JOIN estados e ON e.id = t.estado_id'
)->fetch();
$check((int)$row['resueltos'] === 0, 'Resuelto = 0');
$check((int)$row['cerrados'] === 749, 'Cerrado = 749');
$check((int)$row['pendientes'] === 6, 'Pendiente = 6');
$check((int)$row['total'] === 755, 'total tickets = 755');
$ultimo = (int)$pdo->query('SELECT ultimo FROM contador_tickets WHERE id = 1')->fetchColumn();
$check($ultimo === 755, 'contador_tickets.ultimo = 755');

// 4. Fechas de cierre de los ejemplos del contrato.
$stmt = $pdo->query(
    'SELECT id, fecha_cierre, fecha_cierre_programado FROM tickets WHERE id IN ("T0001", "T0002")'
);
$samples = [];
foreach ($stmt->fetchAll() as $sample) {
    $samples[(string)$sample['id']] = $sample;
}
$check(
    isset($samples['T0001']) && $samples['T0001']['fecha_cierre'] === '2022-01-19',
    'T0001 fecha_cierre = 2022-01-19'
);
$check(
    isset($samples['T0002']) && $samples['T0002']['fecha_cierre'] === '2022-01-20',
    'T0002 fecha_cierre = 2022-01-20'
);
$programados = 0;
foreach ($samples as $sample) {
    if ($sample['fecha_cierre_programado'] === null) {
        $programados++;
    }
}
$check($programados === 2, 'T0001/T0002 fecha_cierre_programado = NULL');

// 5. Comentarios e historial.
$comentarios = (int)$pdo->query('SELECT COUNT(*) FROM ticket_comentarios')->fetchColumn();
$check($comentarios === 0, 'ticket_comentarios vacía');
$historial = (int)$pdo->query(
    'SELECT COUNT(*) FROM historial_tickets '
    . 'WHERE campo_modificado = "estado_id" AND valor_anterior = "Resuelto" '
    . 'AND valor_nuevo = "Cerrado" AND usuario_id IS NULL'
)->fetchColumn();
$check($historial >= 749, 'historial Resuelto→Cerrado sin usuario >= 749 (' . $historial . ')');

// 6. Idempotencia de la migración de datos (solo --dry-run, sin cambios).
$cmd = escapeshellarg(PHP_BINARY) . ' '
    . escapeshellarg($root . '/sql/migrations/2026_11_28_resueltos_a_cerrados.php') . ' --dry-run 2>&1';
$out = [];
$code = 0;
exec($cmd, $out, $code);
$output = implode("\n", $out);
$check($code === 0, 'migración --dry-run termina con exit 0');
$check(str_contains($output, 'Tickets a cerrar: 0'), 'idempotencia: 0 tickets a cerrar');
if ($code !== 0 || !str_contains($output, 'Tickets a cerrar: 0')) {
    echo 'Salida del dry-run:' . PHP_EOL . $output . PHP_EOL;
}

// 7. Flag del importador: SQL de deploy con Resuelto → Cerrado.
$sqlPath = '/tmp/opencode/tkt-import-v2.sql';
if (!is_dir(dirname($sqlPath))) {
    @mkdir(dirname($sqlPath), 0777, true);
}
if (is_file($sqlPath)) {
    @unlink($sqlPath);
}
$cmd = escapeshellarg(PHP_BINARY) . ' '
    . escapeshellarg($root . '/sql/import_csv.php')
    . ' --emit-sql=' . escapeshellarg($sqlPath) . ' --resueltos-a-cerrados 2>&1';
$out = [];
$code = 0;
exec($cmd, $out, $code);
$output = implode("\n", $out);
$check($code === 0, 'importer con --resueltos-a-cerrados termina con exit 0');
$check(is_file($sqlPath), 'SQL emitido en ' . $sqlPath);
$sql = is_file($sqlPath) ? (string)file_get_contents($sqlPath) : '';
$check(substr_count($sql, 'INSERT IGNORE INTO `tickets`') === 752, 'SQL con 752 inserts de tickets');
$check(
    str_contains($sql, '`fecha_cierre_programado`') && str_contains($sql, '`fecha_cierre`'),
    'SQL incluye las columnas de cierre'
);
$t0001Line = '';
$t0002Line = '';
foreach (explode("\n", $sql) as $line) {
    if (!str_contains($line, 'INSERT IGNORE INTO `tickets`')) {
        continue;
    }
    if (str_contains($line, "'T0001'")) {
        $t0001Line = $line;
    } elseif (str_contains($line, "'T0002'")) {
        $t0002Line = $line;
    }
}
$check(str_contains($t0001Line, "'2022-01-19'"), 'SQL T0001 fecha_cierre 2022-01-19');
$check(str_contains($t0002Line, "'2022-01-20'"), 'SQL T0002 fecha_cierre 2022-01-20');
if ($code !== 0) {
    echo 'Salida del importer:' . PHP_EOL . $output . PHP_EOL;
}

echo PHP_EOL . sprintf('Resultado: %d OK, %d FAIL', $passed, $failed) . PHP_EOL;
exit($failed === 0 ? 0 : 1);
