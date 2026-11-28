<?php
/**
 * tkt Mady — migración de datos v2: tickets Resuelto → Cerrado.
 *
 * Uso:
 *   php sql/migrations/2026_11_28_resueltos_a_cerrados.php [--dry-run]
 *
 * Contrato: docs/contratos.md § 12.8. Solo CLI; por web responde 404.
 * Para cada ticket Resuelto:
 *   - fecha_cierre = tercer día hábil después de fecha_resolucion
 *     (saltando sábados y domingos; sin feriados en v1);
 *   - fecha_cierre_programado = NULL;
 *   - historial: Resuelto → Cerrado, usuario_id = NULL.
 * Sin comentarios masivos. Idempotente: una segunda corrida no cambia nada.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../../inc/db.php';

function fatal(string $message, int $code = 2): never
{
    fwrite(STDERR, 'ERROR: ' . $message . PHP_EOL);
    exit($code);
}

/** @return array{dry-run: bool} */
function parseArgs(array $argv): array
{
    $opts = ['dry-run' => false];
    for ($i = 1, $n = count($argv); $i < $n; $i++) {
        $arg = $argv[$i];
        if ($arg === '--dry-run') {
            $opts['dry-run'] = true;
            continue;
        }
        if ($arg === '--help' || $arg === '-h') {
            echo 'Uso: php sql/migrations/2026_11_28_resueltos_a_cerrados.php [--dry-run]' . PHP_EOL;
            exit(0);
        }
        fatal('flag desconocido: ' . $arg);
    }
    return $opts;
}

/**
 * Tercer día hábil posterior a la resolución (día 1 = siguiente día hábil).
 * Regla idéntica a la del importer y a inc/ticket_workflow.php (WP-71).
 */
function fechaCierreHabil(string $fechaResolucion): string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaResolucion);
    $issues = DateTimeImmutable::getLastErrors();
    if ($d === false || ($issues !== false
        && ($issues['warning_count'] > 0 || $issues['error_count'] > 0))) {
        throw new InvalidArgumentException('fecha_resolucion inválida');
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

function estadoId(PDO $pdo, string $nombre): int
{
    $stmt = $pdo->prepare('SELECT id FROM estados WHERE nombre = ? LIMIT 1');
    $stmt->execute([$nombre]);
    $id = $stmt->fetchColumn();
    if ($id === false) {
        fatal('no existe el estado: ' . $nombre);
    }
    return (int)$id;
}

function main(array $argv): int
{
    $opts = parseArgs($argv);
    $pdo = db();
    $resueltoId = estadoId($pdo, 'Resuelto');
    $cerradoId = estadoId($pdo, 'Cerrado');

    $select = $pdo->prepare(
        'SELECT id, fecha_resolucion FROM tickets WHERE estado_id = ? ORDER BY id'
    );
    $select->execute([$resueltoId]);
    $rows = $select->fetchAll(PDO::FETCH_ASSOC);

    $update = $pdo->prepare(
        'UPDATE tickets SET estado_id = ?, fecha_cierre = ?, fecha_cierre_programado = NULL '
        . 'WHERE id = ? AND estado_id = ?'
    );
    $history = $pdo->prepare(
        'INSERT INTO historial_tickets '
        . '(ticket_id, usuario_id, campo_modificado, valor_anterior, valor_nuevo) '
        . 'VALUES (?, NULL, ?, ?, ?)'
    );

    $read = count($rows);
    $toClose = 0;
    $closed = 0;
    $skipped = 0;
    $errors = 0;
    $samples = [];
    $errorSamples = [];

    $pdo->beginTransaction();
    try {
        foreach ($rows as $row) {
            $id = (string)$row['id'];
            $fechaResolucion = $row['fecha_resolucion'];
            if ($fechaResolucion === null || $fechaResolucion === '') {
                $errors++;
                $skipped++;
                if (count($errorSamples) < 5) {
                    $errorSamples[] = $id . ': fecha_resolucion NULL';
                }
                continue;
            }
            try {
                $fechaCierre = fechaCierreHabil((string)$fechaResolucion);
            } catch (Throwable $e) {
                $errors++;
                $skipped++;
                if (count($errorSamples) < 5) {
                    $errorSamples[] = $id . ': ' . $e->getMessage();
                }
                continue;
            }

            $toClose++;
            if (count($samples) < 5) {
                $samples[] = sprintf('%s: %s → %s', $id, $fechaResolucion, $fechaCierre);
            }
            if ($opts['dry-run']) {
                continue;
            }

            $update->execute([$cerradoId, $fechaCierre, $id, $resueltoId]);
            if ($update->rowCount() !== 1) {
                $skipped++;
                continue;
            }
            $history->execute([$id, 'estado_id', 'Resuelto', 'Cerrado']);
            $closed++;
        }
        if ($opts['dry-run']) {
            $pdo->rollBack();
        } else {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        fatal('error durante la migración (sin cambios persistidos): ' . $e->getMessage(), 1);
    }

    echo 'tkt Mady — migración Resuelto → Cerrado' . PHP_EOL;
    echo 'Modo: ' . ($opts['dry-run'] ? 'simulación (dry-run, sin cambios)' : 'ejecución real') . PHP_EOL;
    echo 'Leídos: ' . $read . PHP_EOL;
    echo 'Tickets a cerrar: ' . $toClose . PHP_EOL;
    echo 'Cerrados: ' . $closed . PHP_EOL;
    echo 'Omitidos: ' . $skipped . PHP_EOL;
    echo 'Errores: ' . $errors . PHP_EOL;
    if ($samples !== []) {
        echo 'Ejemplos (fecha_resolución → fecha_cierre):' . PHP_EOL;
        foreach ($samples as $sample) {
            echo '  - ' . $sample . PHP_EOL;
        }
    }
    if ($errorSamples !== []) {
        echo 'Errores (sin cerrar):' . PHP_EOL;
        foreach ($errorSamples as $sample) {
            echo '  - ' . $sample . PHP_EOL;
        }
    }

    return $errors > 0 ? 1 : 0;
}

exit(main($argv));
