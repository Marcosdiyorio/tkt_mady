<?php
/**
 * tkt Mady — importador CLI de tickets_final.csv.
 *
 * Uso:
 *   php sql/import_csv.php [--file=/ruta/tickets_final.csv] [--dry-run] [--emit-sql=/ruta/salida.sql]
 *                         [--resueltos-a-cerrados]
 *
 * Contrato: docs/contratos.md § 2.4, § 8 y § 12.8. Solo CLI; por web responde 404.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** @var list<string> */
const EXPECTED_HEADERS = [
    'id', 'fecha', 'hora', 'fuente', 'cliente', 'categoria', 'subtipo',
    'canal', 'prioridad', 'estado', 'fecha_resolucion', 'titulo', 'detalle',
    'confianza',
];

/** @var array<string, string> */
const CLIENT_ALIASES = [
    // Sin alias por defecto: el repo es genérico. En el entorno privado se
    // agregan las variantes del CSV real (no se versionan).
];

/** @var array<string, list<string>> Columnas emitidas en el SQL de los catálogos. */
const CATALOG_COLUMNS = [
    'clientes' => ['id', 'nombre', 'activo'],
    'categorias' => ['id', 'nombre', 'activo'],
    'subtipos' => ['id', 'categoria_id', 'nombre', 'activo'],
    'proveedores' => ['id', 'nombre', 'activo'],
    'canales' => ['id', 'nombre', 'activo'],
    'prioridades' => ['id', 'nombre', 'color_hex'],
    'estados' => ['id', 'nombre', 'es_final', 'color_hex'],
];

/** @var list<string> */
const TICKET_COLUMNS = [
    'id', 'fecha', 'hora', 'cliente_id', 'categoria_id', 'subtipo_id',
    'proveedor_id', 'canal_id', 'prioridad_id', 'estado_id', 'titulo',
    'detalle', 'fecha_resolucion', 'fecha_cierre_programado', 'fecha_cierre',
    'cargado_por_ia', 'ia_confianza', 'ia_razon', 'creado_por',
];

/** @var list<string> */
const NUMERIC_COLUMNS = [
    'cliente_id', 'categoria_id', 'subtipo_id', 'proveedor_id', 'canal_id',
    'prioridad_id', 'estado_id', 'cargado_por_ia', 'creado_por',
];

function fatal(string $message, int $code = 2): never
{
    fwrite(STDERR, 'ERROR: ' . $message . PHP_EOL);
    exit($code);
}

/** @return array{file: string, dry-run: bool, emit-sql: string|null, resueltos-a-cerrados: bool} */
function parseArgs(array $argv): array
{
    $opts = [
        'file' => __DIR__ . '/../tickets_final.csv',
        'dry-run' => false,
        'emit-sql' => null,
        'resueltos-a-cerrados' => false,
    ];

    for ($i = 1, $n = count($argv); $i < $n; $i++) {
        $arg = $argv[$i];
        if ($arg === '--dry-run') {
            $opts['dry-run'] = true;
            continue;
        }
        if ($arg === '--resueltos-a-cerrados') {
            $opts['resueltos-a-cerrados'] = true;
            continue;
        }
        if ($arg === '--help' || $arg === '-h') {
            echo 'Uso: php sql/import_csv.php [--file=/ruta/tickets_final.csv] '
                . '[--dry-run] [--emit-sql=/ruta/salida.sql] [--resueltos-a-cerrados]' . PHP_EOL;
            exit(0);
        }
        if (!str_starts_with($arg, '--')) {
            fatal('argumento desconocido: ' . $arg);
        }
        $eq = strpos($arg, '=');
        if ($eq === false) {
            fatal('el argumento requiere un valor: ' . $arg);
        }
        $name = substr($arg, 2, $eq - 2);
        $value = substr($arg, $eq + 1);
        if ($value === '') {
            fatal('valor vacío en: ' . $arg);
        }
        if ($name === 'file') {
            $opts['file'] = $value;
        } elseif ($name === 'emit-sql') {
            $opts['emit-sql'] = $value;
        } else {
            fatal('flag desconocido: --' . $name);
        }
    }

    return $opts;
}

function connectDb(): PDO
{
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        getenv('DB_HOST') ?: 'db',
        getenv('DB_PORT') ?: '3306',
        getenv('DB_NAME') ?: 'tkt_mady'
    );
    return new PDO($dsn, getenv('DB_USER') ?: 'tkt', getenv('DB_PASSWORD') ?: 'tktpass', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5,
    ]);
}

function parseDate(string $value, string $field): string
{
    $dt = DateTimeImmutable::createFromFormat(
        '!d/m/Y',
        $value,
        new DateTimeZone('America/Argentina/Buenos_Aires')
    );
    $issues = DateTimeImmutable::getLastErrors();
    if ($dt === false || ($issues !== false
        && ($issues['warning_count'] > 0 || $issues['error_count'] > 0))) {
        throw new RuntimeException($field . ' inválida');
    }
    return $dt->format('Y-m-d');
}

function parseTime(string $value): string
{
    $dt = DateTimeImmutable::createFromFormat('!H:i', $value);
    $issues = DateTimeImmutable::getLastErrors();
    if ($dt === false || ($issues !== false
        && ($issues['warning_count'] > 0 || $issues['error_count'] > 0))) {
        throw new RuntimeException('hora inválida');
    }
    return $dt->format('H:i:00');
}

function normalizeConfidence(string $value): string
{
    $lower = mb_strtolower(trim($value), 'UTF-8');
    foreach (['alta' => 'Alta', 'media' => 'Media', 'baja' => 'Baja'] as $prefix => $label) {
        if (str_starts_with($lower, $prefix)) {
            return $label;
        }
    }
    throw new RuntimeException('confianza no reconocida');
}

/**
 * Tercer día hábil posterior a la resolución (contrato § 12.8).
 * Misma regla que la migración de datos y que inc/ticket_workflow.php (WP-71):
 * se saltan sábados y domingos; sin feriados en v1.
 */
function fechaCierreHabil(string $fechaResolucion): string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaResolucion);
    $issues = DateTimeImmutable::getLastErrors();
    if ($d === false || ($issues !== false
        && ($issues['warning_count'] > 0 || $issues['error_count'] > 0))) {
        throw new RuntimeException('fecha_resolucion inválida');
    }
    $n = 0;
    while ($n < 3) {
        $d = $d->modify('+1 day');
        if ((int)$d->format('N') >= 6) {
            continue;
        }
        $n++;
    }
    return $d->format('Y-m-d');
}

/** Resuelve (y crea cuando falta) los IDs de catálogo sin duplicar. */
final class CatalogCache
{
    public int $created = 0;

    /** @var array<string, int> */
    private array $ids = [];

    /** @var array<string, array<int, array<string, mixed>>> */
    private array $rows = [];

    public function __construct(private PDO $pdo)
    {
    }

    public function resolve(string $table, string $name, ?int $categoriaId = null): int
    {
        if (!isset(CATALOG_COLUMNS[$table])) {
            throw new RuntimeException('catálogo desconocido: ' . $table);
        }
        $key = $table . '|' . ($categoriaId ?? '-') . '|' . mb_strtolower($name, 'UTF-8');
        if (isset($this->ids[$key])) {
            return $this->ids[$key];
        }

        $columns = CATALOG_COLUMNS[$table];
        $where = $table === 'subtipos' ? 'categoria_id = ? AND nombre = ?' : 'nombre = ?';
        $params = $table === 'subtipos' ? [$categoriaId, $name] : [$name];
        $select = $this->pdo->prepare(
            'SELECT ' . implode(', ', $columns) . ' FROM `' . $table . '` WHERE ' . $where . ' LIMIT 1'
        );

        $select->execute($params);
        $row = $select->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            // Prioridades y estados tienen semántica propia (color/es_final): no se inventan.
            if ($table === 'prioridades' || $table === 'estados') {
                throw new RuntimeException('catálogo faltante: ' . $table);
            }
            if ($table === 'subtipos') {
                $insert = $this->pdo->prepare(
                    'INSERT IGNORE INTO subtipos (categoria_id, nombre, activo) VALUES (?, ?, 1)'
                );
                $insert->execute([$categoriaId, $name]);
            } else {
                $insert = $this->pdo->prepare(
                    'INSERT IGNORE INTO `' . $table . '` (nombre, activo) VALUES (?, 1)'
                );
                $insert->execute([$name]);
            }
            if ($insert->rowCount() === 1) {
                $this->created++;
            }
            $select->execute($params);
            $row = $select->fetch(PDO::FETCH_ASSOC);
            if ($row === false) {
                throw new RuntimeException('no se pudo resolver el catálogo: ' . $table);
            }
        }

        $id = (int)$row['id'];
        $this->ids[$key] = $id;
        $this->rows[$table][$id] = $row;
        return $id;
    }

    /** @return array<string, array<int, array<string, mixed>>> */
    public function rowsForSql(): array
    {
        return $this->rows;
    }
}

/** @param array<string, string> $row
 *  @return array<string, mixed>
 */
function buildTicketRow(
    array $row,
    CatalogCache $catalogs,
    int $webId,
    int $creadoPor,
    bool $resueltosACerrados
): array
{
    $id = $row['id'];
    if (!preg_match('/^T\d{4,}$/', $id)) {
        throw new RuntimeException('ID de ticket inválido');
    }

    $fecha = parseDate($row['fecha'], 'fecha');
    $hora = parseTime($row['hora']);
    $fechaResolucion = $row['fecha_resolucion'] === ''
        ? null
        : parseDate($row['fecha_resolucion'], 'fecha_resolucion');

    $cliente = $row['cliente'];
    $aliasKey = mb_strtolower($cliente, 'UTF-8');
    if (isset(CLIENT_ALIASES[$aliasKey])) {
        $cliente = CLIENT_ALIASES[$aliasKey];
    }

    $clienteId = $catalogs->resolve('clientes', $cliente);
    $categoriaId = $catalogs->resolve('categorias', $row['categoria']);
    $subtipoId = $row['subtipo'] === ''
        ? null
        : $catalogs->resolve('subtipos', $row['subtipo'], $categoriaId);
    $proveedorId = $row['canal'] === ''
        ? null
        : $catalogs->resolve('proveedores', $row['canal']);
    $prioridadId = $catalogs->resolve('prioridades', $row['prioridad']);
    // Flag v2: el estado "Resuelto" del CSV se importa como "Cerrado".
    $mapearACerrado = $resueltosACerrados && $row['estado'] === 'Resuelto';
    $estadoId = $catalogs->resolve('estados', $mapearACerrado ? 'Cerrado' : $row['estado']);
    $fechaCierre = null;
    if ($mapearACerrado && $fechaResolucion !== null) {
        $fechaCierre = fechaCierreHabil($fechaResolucion);
    }
    $confianza = normalizeConfidence($row['confianza']);

    $titulo = $row['titulo'];
    if (mb_strlen($titulo, 'UTF-8') > 150) {
        throw new RuntimeException('título demasiado largo');
    }

    return [
        'id' => $id,
        'fecha' => $fecha,
        'hora' => $hora,
        'cliente_id' => $clienteId,
        'categoria_id' => $categoriaId,
        'subtipo_id' => $subtipoId,
        'proveedor_id' => $proveedorId,
        'canal_id' => $webId,
        'prioridad_id' => $prioridadId,
        'estado_id' => $estadoId,
        'titulo' => $titulo,
        'detalle' => $row['detalle'] === '' ? null : $row['detalle'],
        'fecha_resolucion' => $fechaResolucion,
        'fecha_cierre_programado' => null,
        'fecha_cierre' => $fechaCierre,
        'cargado_por_ia' => 0,
        'ia_confianza' => $confianza,
        'ia_razon' => mb_substr($row['confianza'], 0, 255, 'UTF-8'),
        'creado_por' => $creadoPor,
    ];
}

function sqlText(?string $value): string
{
    if ($value === null) {
        return 'NULL';
    }
    $escaped = str_replace(['\\', "'", "\r", "\n"], ['\\\\', "''", '\\r', '\\n'], $value);
    return "'" . $escaped . "'";
}

/** @param array<string, mixed> $ticket */
function ticketSqlValue(string $column, mixed $value): string
{
    if ($value === null) {
        return 'NULL';
    }
    if (in_array($column, NUMERIC_COLUMNS, true)) {
        return (string)(int)$value;
    }
    return sqlText((string)$value);
}

/**
 * @param array<string, array<int, array<string, mixed>>> $catalogRows
 * @param list<array<string, mixed>> $tickets
 */
function emitSql(string $path, array $catalogRows, array $tickets, int $ultimo): void
{
    $lines = [
        '-- tkt Mady — import de tickets históricos (generado por sql/import_csv.php).',
        '-- Idempotente: se puede ejecutar más de una vez desde phpMyAdmin.',
        'SET NAMES utf8mb4;',
        'START TRANSACTION;',
        '',
    ];

    foreach ($catalogRows as $table => $rows) {
        $columns = CATALOG_COLUMNS[$table];
        ksort($rows);
        foreach (array_chunk($rows, 50) as $chunk) {
            $values = [];
            foreach ($chunk as $row) {
                $parts = [];
                foreach ($columns as $column) {
                    $value = $row[$column] ?? null;
                    $parts[] = in_array($column, ['id', 'categoria_id', 'activo', 'es_final'], true)
                        ? (string)(int)$value
                        : sqlText($value === null ? null : (string)$value);
                }
                $values[] = '(' . implode(', ', $parts) . ')';
            }
            $lines[] = 'INSERT IGNORE INTO `' . $table . '` (`' . implode('`, `', $columns)
                . '`) VALUES ' . implode(', ', $values) . ';';
        }
    }

    $lines[] = '';
    $columnList = '`' . implode('`, `', TICKET_COLUMNS) . '`';
    foreach ($tickets as $ticket) {
        $values = [];
        foreach (TICKET_COLUMNS as $column) {
            $values[] = ticketSqlValue($column, $ticket[$column] ?? null);
        }
        $lines[] = 'INSERT IGNORE INTO `tickets` (' . $columnList . ') VALUES ('
            . implode(', ', $values) . ');';
    }

    $lines[] = '';
    $lines[] = 'UPDATE clientes c';
    $lines[] = 'INNER JOIN (';
    $lines[] = "    SELECT cliente_id, MAX(CONCAT(fecha, ' ', hora)) AS ultimo";
    $lines[] = '    FROM tickets GROUP BY cliente_id';
    $lines[] = ') t ON t.cliente_id = c.id';
    $lines[] = 'SET c.ultima_vez_usado = t.ultimo;';
    $lines[] = '';
    $lines[] = 'UPDATE contador_tickets SET ultimo = GREATEST(ultimo, ' . (int)$ultimo . ') WHERE id = 1;';
    $lines[] = 'COMMIT;';
    $sql = implode("\n", $lines) . "\n";

    $dir = dirname($path);
    if (!is_dir($dir)) {
        fatal('el directorio de salida no existe: ' . $dir);
    }
    if (@file_put_contents($path, $sql, LOCK_EX) === false) {
        fatal('no se pudo escribir el SQL: ' . $path);
    }
}

function main(array $argv): int
{
    $opts = parseArgs($argv);
    $pdo = connectDb();
    $catalogs = new CatalogCache($pdo);

    $file = $opts['file'];
    $handle = @fopen($file, 'rb');
    if ($handle === false) {
        fatal('no se puede abrir el CSV: ' . $file);
    }

    $headers = fgetcsv($handle, 0, ',', '"', '\\');
    if ($headers === false) {
        fclose($handle);
        fatal('el CSV está vacío');
    }
    // UTF-8 con BOM: el BOM queda pegado al primer encabezado.
    $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$headers[0]);
    $headers = array_map(static fn($h): string => trim((string)$h), $headers);
    if ($headers !== EXPECTED_HEADERS) {
        fclose($handle);
        fatal('los encabezados del CSV no coinciden con el contrato');
    }

    $read = 0;
    $inserted = 0;
    $skipped = 0;
    $errors = 0;
    $errorSamples = [];
    $tickets = [];

    $pdo->beginTransaction();
    try {
        $webId = $catalogs->resolve('canales', 'Web');
        $userStmt = $pdo->prepare('SELECT id FROM usuarios WHERE username = ? LIMIT 1');
        $userStmt->execute(['admin']);
        $creadoPor = $userStmt->fetchColumn();
        if ($creadoPor === false) {
            throw new RuntimeException('no existe el usuario admin');
        }
        $creadoPor = (int)$creadoPor;

        $exists = $pdo->prepare('SELECT 1 FROM tickets WHERE id = ? LIMIT 1');
        $insert = $pdo->prepare(
            'INSERT IGNORE INTO tickets (' . implode(', ', TICKET_COLUMNS) . ') VALUES ('
            . implode(', ', array_fill(0, count(TICKET_COLUMNS), '?')) . ')'
        );

        $line = 1;
        while (($raw = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $line++;
            if (count($raw) === 1 && trim((string)$raw[0]) === '') {
                continue;
            }
            $read++;
            if (count($raw) !== count(EXPECTED_HEADERS)) {
                $errors++;
                if (count($errorSamples) < 5) {
                    $errorSamples[] = 'fila ' . $line . ': cantidad de columnas inválida';
                }
                continue;
            }

            $row = [];
            foreach (EXPECTED_HEADERS as $index => $name) {
                $row[$name] = trim((string)$raw[$index]);
            }

            try {
                $ticket = buildTicketRow(
                    $row,
                    $catalogs,
                    $webId,
                    $creadoPor,
                    $opts['resueltos-a-cerrados']
                );
            } catch (Throwable $e) {
                $errors++;
                if (count($errorSamples) < 5) {
                    $errorSamples[] = 'fila ' . $line . ': ' . $e->getMessage();
                }
                continue;
            }

            // El SQL emitido debe incluir todas las filas del CSV aunque ya
            // existan localmente: INSERT IGNORE las hace inofensivas en destino.
            $tickets[] = $ticket;

            $exists->execute([$ticket['id']]);
            if ($exists->fetchColumn() !== false) {
                $skipped++;
                continue;
            }

            if ($opts['dry-run']) {
                $inserted++;
                continue;
            }
            $insert->execute(array_values($ticket));
            if ($insert->rowCount() === 1) {
                $inserted++;
            } else {
                $skipped++;
            }
        }
        fclose($handle);

        if (!$opts['dry-run']) {
            $pdo->exec(
                'UPDATE clientes c INNER JOIN ('
                . "SELECT cliente_id, MAX(CONCAT(fecha, ' ', hora)) AS ultimo FROM tickets GROUP BY cliente_id"
                . ') t ON t.cliente_id = c.id SET c.ultima_vez_usado = t.ultimo'
            );
            $pdo->exec(
                'UPDATE contador_tickets SET ultimo = GREATEST(ultimo, ('
                . 'SELECT COALESCE(MAX(CAST(SUBSTRING(id, 2) AS UNSIGNED)), 0) FROM tickets'
                . ')) WHERE id = 1'
            );
            $pdo->commit();
        } else {
            // La simulación resuelve catálogos con IDs reales pero no persiste nada.
            $pdo->rollBack();
        }
    } catch (Throwable $e) {
        if (is_resource($handle)) {
            fclose($handle);
        }
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        fatal('error durante la importación (sin cambios persistidos): ' . $e->getMessage(), 1);
    }

    $ultimo = (int)$pdo->query('SELECT ultimo FROM contador_tickets WHERE id = 1')->fetchColumn();
    foreach ($tickets as $ticket) {
        $ultimo = max($ultimo, (int)substr((string)$ticket['id'], 1));
    }

    echo 'tkt Mady — importador de tickets' . PHP_EOL;
    echo 'Archivo: ' . basename($file) . PHP_EOL;
    echo 'Modo: ' . ($opts['dry-run'] ? 'simulación (dry-run, sin cambios)' : 'importación real') . PHP_EOL;
    echo '--resueltos-a-cerrados: ' . ($opts['resueltos-a-cerrados'] ? 'activo' : 'inactivo') . PHP_EOL;
    echo 'Filas leídas: ' . $read . PHP_EOL;
    echo 'Tickets insertados: ' . $inserted . PHP_EOL;
    echo 'Tickets omitidos (ya existentes): ' . $skipped . PHP_EOL;
    echo 'Errores de fila: ' . $errors . PHP_EOL;
    echo 'Catálogos creados' . ($opts['dry-run'] ? ' (simulados)' : '') . ': ' . $catalogs->created . PHP_EOL;
    echo 'Próximo ID: T' . str_pad((string)($ultimo + 1), 4, '0', STR_PAD_LEFT) . PHP_EOL;
    if ($errorSamples !== []) {
        echo 'Ejemplos de error (sin datos de filas):' . PHP_EOL;
        foreach ($errorSamples as $sample) {
            echo '  - ' . $sample . PHP_EOL;
        }
    }
    if ($opts['emit-sql'] !== null) {
        emitSql($opts['emit-sql'], $catalogs->rowsForSql(), $tickets, $ultimo);
        echo 'SQL emitido: ' . $opts['emit-sql'] . PHP_EOL;
    }

    return $errors > 0 ? 1 : 0;
}

exit(main($argv));
