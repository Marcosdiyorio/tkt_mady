<?php
/**
 * tkt Mady — verificación de la importación de tickets (WP-50 / WP-76a v2).
 * Uso: docker compose exec -T web php tests/import_test.php
 *
 * El CSV histórico tiene 752 filas; la base local puede tener altas (755).
 * Los conteos se verifican con mínimos y se compara contra el estado previo
 * para detectar duplicados. No se tocan T0753–T0755 (altas locales).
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

/** @param list<bool> $results */
function addAtLeast(array &$results, string $name, int $minimum, int $actual): void
{
    $ok = $actual >= $minimum;
    $results[] = $ok;
    printf(
        '[%s] %s: mínimo %d, obtenido %d' . PHP_EOL,
        $ok ? 'OK' : 'FALLO',
        $name,
        $minimum,
        $actual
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

// Estado previo: el importador nunca debe duplicar ni alterar lo ya presente.
$totalAntes = $count('SELECT COUNT(*) FROM tickets');
$ultimoAntes = $count('SELECT ultimo FROM contador_tickets WHERE id = 1');
$cerradosAntes = $count(
    "SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id WHERE e.nombre = 'Cerrado'"
);
$pendientesAntes = $count(
    "SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id WHERE e.nombre = 'Pendiente'"
);

addAtLeast($results, 'tickets importados (CSV)', 752, $totalAntes);
addAtLeast($results, 'tickets pendientes (CSV)', 3, $pendientesAntes);
addCheck($results, 'tickets cerrados (migración >= 749)', true, $cerradosAntes >= 749);
addAtLeast($results, 'contador_tickets.ultimo', 752, $ultimoAntes);
addCheck($results, 'contador coherente con el total', $totalAntes, $ultimoAntes);

$maxId = (string) $pdo->query('SELECT MAX(id) FROM tickets')->fetchColumn();
$nextId = 'T' . str_pad((string)($ultimoAntes + 1), 4, '0', STR_PAD_LEFT);
addCheck($results, 'próximo ID detrás del contador', true, $nextId > $maxId);
addCheck($results, 'T0753–T0755 locales intactos', 3,
    $count("SELECT COUNT(*) FROM tickets WHERE id IN ('T0753','T0754','T0755')"));

addAtLeast($results, 'clientes canónicos', 27, $count('SELECT COUNT(*) FROM clientes'));
addAtLeast($results, 'proveedores', 13, $count('SELECT COUNT(*) FROM proveedores'));
addAtLeast($results, 'subtipos', 30, $count('SELECT COUNT(*) FROM subtipos'));
addAtLeast($results, 'categorías', 10, $count('SELECT COUNT(*) FROM categorias'));

// Coherente con el contrato de mapeo del CSV.
addAtLeast($results, 'tickets con canal Web', 752,
    $count("SELECT COUNT(*) FROM tickets t JOIN canales c ON c.id = t.canal_id WHERE c.nombre = 'Web'"));
addAtLeast($results, 'tickets sin carga por IA', 752,
    $count('SELECT COUNT(*) FROM tickets WHERE cargado_por_ia = 0'));
addAtLeast($results, 'tickets creados por admin', 752,
    $count("SELECT COUNT(*) FROM tickets t JOIN usuarios u ON u.id = t.creado_por WHERE u.username = 'admin'"));
addAtLeast($results, 'tickets sin proveedor (canal vacío)', 570,
    $count('SELECT COUNT(*) FROM tickets WHERE proveedor_id IS NULL'));

// Idempotencia: dos corridas sobre una base ya importada no deben duplicar.
$csv = __DIR__ . '/../tickets_final.csv';
[$firstCode, $firstOut] = runImporter(['--file=' . $csv]);
[$secondCode, $secondOut] = runImporter(['--file=' . $csv]);
addCheck($results, 'primera corrida del importador (código)', 0, $firstCode);
addCheck($results, 'segunda corrida del importador (código)', 0, $secondCode);

preg_match('/Filas leídas:\s*(\d+)/i', $firstOut, $filasMatch);
$filasCsv = (int) ($filasMatch[1] ?? 752);
addCheck($results, 'filas leídas del CSV', true, preg_match('/Filas leídas:\s*752\b/i', $firstOut) === 1);
addCheck($results, 'primera corrida: sin inserciones',
    true, preg_match('/insertados:\s*0\b/i', $firstOut) === 1);
addCheck($results, 'segunda corrida: sin inserciones',
    true, preg_match('/insertados:\s*0\b/i', $secondOut) === 1);
addCheck($results, 'primera corrida: omite las filas ya existentes',
    true, preg_match('/omitidos[^\n]*:\s*' . $filasCsv . '\b/i', $firstOut) === 1);
addCheck($results, 'segunda corrida: omite las filas ya existentes',
    true, preg_match('/omitidos[^\n]*:\s*' . $filasCsv . '\b/i', $secondOut) === 1);
addCheck($results, 'tickets tras dos corridas (sin duplicados)', $totalAntes,
    $count('SELECT COUNT(*) FROM tickets'));
addCheck($results, 'contador tras dos corridas', $ultimoAntes,
    $count('SELECT ultimo FROM contador_tickets WHERE id = 1'));
addCheck($results, 'Cerrado tras dos corridas (sin cambios)', $cerradosAntes,
    $count("SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id WHERE e.nombre = 'Cerrado'"));

// Flag v2: el SQL histórico de deploy mapea Resuelto a Cerrado (sólo simulación).
[$flagCode, $flagOut] = runImporter([
    '--file=' . $csv, '--resueltos-a-cerrados', '--dry-run',
]);
addCheck($results, 'dry-run con --resueltos-a-cerrados (código)', 0, $flagCode);
addCheck($results, 'flag --resueltos-a-cerrados activo',
    true, preg_match('/--resueltos-a-cerrados:\s*activo\b/i', $flagOut) === 1);
addCheck($results, 'dry-run no inserta', true, preg_match('/insertados:\s*0\b/i', $flagOut) === 1);

// SQL para phpMyAdmin: se genera si no existe y debe traer un INSERT por fila del CSV.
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
