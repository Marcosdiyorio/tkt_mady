<?php
/**
 * tkt Mady — verificación de la importación de tickets.
 * Uso: docker compose exec -T web php tests/import_test.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** @return array{0: int, 1: string} */
function runImporter(array $args): array
{
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../sql/import_csv.php');
    foreach ($args as $arg) {
        $cmd .= ' ' . escapeshellarg($arg);
    }
    $lines = [];
    $code = 1;
    exec($cmd . ' 2>&1', $lines, $code);
    return [$code, implode("\n", $lines)];
}

/** @param list<bool> $results */
function addCheck(array &$results, string $name, mixed $expected, mixed $actual): void
{
    $ok = $expected === $actual;
    $results[] = $ok;
    printf(
        '[%s] %s: esperado %s, obtenido %s' . PHP_EOL,
        $ok ? 'OK' : 'FALLO',
        $name,
        is_bool($expected) ? ($expected ? 'true' : 'false') : (string)$expected,
        is_bool($actual) ? ($actual ? 'true' : 'false') : (string)$actual
    );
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
        PDO::ATTR_TIMEOUT => 5,
    ]);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: no se pudo conectar a la base: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

$results = [];
$count = static fn(string $sql): int => (int)$pdo->query($sql)->fetchColumn();

addCheck($results, 'tickets importados', 752, $count('SELECT COUNT(*) FROM tickets'));
addCheck(
    $results,
    'tickets pendientes',
    3,
    $count("SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id WHERE e.nombre = 'Pendiente'")
);
$ultimo = $count('SELECT ultimo FROM contador_tickets WHERE id = 1');
addCheck($results, 'contador_tickets.ultimo', 752, $ultimo);
addCheck(
    $results,
    'próximo ID',
    'T0753',
    'T' . str_pad((string)($ultimo + 1), 4, '0', STR_PAD_LEFT)
);
addCheck($results, 'T0753 no existe aún', 0, $count("SELECT COUNT(*) FROM tickets WHERE id = 'T0753'"));
addCheck($results, 'clientes canónicos', 27, $count('SELECT COUNT(*) FROM clientes'));
addCheck($results, 'proveedores', 13, $count('SELECT COUNT(*) FROM proveedores'));
addCheck($results, 'subtipos', 30, $count('SELECT COUNT(*) FROM subtipos'));
addCheck($results, 'categorías', 10, $count('SELECT COUNT(*) FROM categorias'));

// Coherent con el contrato de mapeo del CSV.
addCheck(
    $results,
    'tickets con canal Web',
    752,
    $count("SELECT COUNT(*) FROM tickets t JOIN canales c ON c.id = t.canal_id WHERE c.nombre = 'Web'")
);
addCheck($results, 'tickets sin carga por IA', 0, $count('SELECT COUNT(*) FROM tickets WHERE cargado_por_ia = 1'));
addCheck(
    $results,
    'tickets creados por admin',
    752,
    $count("SELECT COUNT(*) FROM tickets t JOIN usuarios u ON u.id = t.creado_por WHERE u.username = 'admin'")
);
addCheck($results, 'tickets sin proveedor (canal vacío)', 570, $count('SELECT COUNT(*) FROM tickets WHERE proveedor_id IS NULL'));

// Idempotencia: dos corridas sobre una base ya importada no deben duplicar.
$csv = __DIR__ . '/../tickets_final.csv';
[$firstCode, $firstOut] = runImporter(['--file=' . $csv]);
[$secondCode, $secondOut] = runImporter(['--file=' . $csv]);
addCheck($results, 'primera corrida del importador (código)', 0, $firstCode);
addCheck($results, 'segunda corrida del importador (código)', 0, $secondCode);
addCheck(
    $results,
    'primera corrida: sin inserciones',
    true,
    preg_match('/insertados:\s*0\b/i', $firstOut) === 1
);
addCheck(
    $results,
    'segunda corrida: sin inserciones',
    true,
    preg_match('/insertados:\s*0\b/i', $secondOut) === 1
);
addCheck(
    $results,
    'segunda corrida: 752 omitidas',
    true,
    preg_match('/omitidos[^\n]*:\s*752\b/i', $secondOut) === 1
);
addCheck($results, 'tickets tras dos corridas', 752, $count('SELECT COUNT(*) FROM tickets'));
addCheck($results, 'contador tras dos corridas', 752, $count('SELECT ultimo FROM contador_tickets WHERE id = 1'));

// SQL para phpMyAdmin: se genera si no existe y debe traer 752 inserts de tickets.
$sqlPath = __DIR__ . '/../storage/tickets_import.sql';
if (!is_file($sqlPath)) {
    [$sqlCode] = runImporter(['--file=' . $csv, '--emit-sql=' . $sqlPath]);
    addCheck($results, 'generación del SQL de import', 0, $sqlCode);
}
addCheck($results, 'storage/tickets_import.sql existe', true, is_file($sqlPath));
if (is_file($sqlPath)) {
    $sql = (string)file_get_contents($sqlPath);
    $inserts = preg_match_all('/^INSERT IGNORE INTO `tickets`/m', $sql);
    addCheck($results, 'inserts de tickets en el SQL', 752, $inserts);
    addCheck($results, 'SET NAMES utf8mb4 en el SQL', true, str_contains($sql, 'SET NAMES utf8mb4;'));
    addCheck($results, 'transacción en el SQL', true, str_contains($sql, 'START TRANSACTION;'));
    addCheck($results, 'COMMIT en el SQL', true, str_contains($sql, 'COMMIT;'));
    addCheck($results, 'sin API key en el SQL', false, stripos($sql, 'api_key') !== false);
}

$failures = 0;
foreach ($results as $ok) {
    if (!$ok) {
        $failures++;
    }
}
echo 'Resumen: ' . (count($results) - $failures) . '/' . count($results) . ' verificaciones OK' . PHP_EOL;
exit($failures === 0 ? 0 : 1);
