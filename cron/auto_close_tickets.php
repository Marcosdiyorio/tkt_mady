<?php
/**
 * tkt Mady — cron de cierre automático de tickets vencidos (WP-75).
 *
 * Uso:
 *   php cron/auto_close_tickets.php [--dry-run]
 *
 * Contrato: docs/contratos.md § 12.7. Solo CLI; por web responde 404.
 * La lógica de negocio vive en inc/ticket_workflow.php: acá solo se parametriza,
 * se reportan conteos y se toma el mismo lock del fallback al login para no
 * ejecutar dos cierres en simultáneo.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/ticket_workflow.php';

$dryRun = in_array('--dry-run', array_slice($argv, 1), true);

echo 'tkt Mady — cierre automático de tickets' . PHP_EOL;
echo 'Modo: ' . ($dryRun ? 'dry-run (sin escribir)' : 'real') . PHP_EOL;

// Lock compartido con ticket_auto_close_if_needed() (fallback al login).
// Se usa LOCK_NB: si el login ya está cerrando, esta corrida se omite sin error.
$lockPath = dirname(__DIR__) . '/storage/auto_close.lock';
$directorio = dirname($lockPath);
if (!is_dir($directorio)) {
    @mkdir($directorio, 0775, true);
}
$handle = @fopen($lockPath, 'c+');
if (!is_resource($handle)) {
    fwrite(STDERR, 'ERROR: no se pudo abrir el archivo de bloqueo.' . PHP_EOL);
    exit(1);
}

if (!flock($handle, LOCK_EX | LOCK_NB)) {
    echo 'Otro proceso está ejecutando el cierre automático; se omite esta corrida.' . PHP_EOL;
    @fclose($handle);
    exit(0);
}

$codigo = 0;
try {
    $resultado = ticket_auto_close_due($dryRun);

    $encontrados = (int) ($resultado['encontrados'] ?? 0);
    $cerrados = (int) ($resultado['cerrados'] ?? 0);
    $errores = (int) ($resultado['errores'] ?? 0);
    $ids = $resultado['ids'] ?? [];
    if (!is_array($ids)) {
        $ids = [];
    }
    // En dry-run no hay escrituras: "omitidos" solo tiene sentido en modo real.
    $omitidos = $dryRun ? 0 : max(0, $encontrados - $cerrados - $errores);

    echo 'Encontrados: ' . $encontrados . PHP_EOL;
    echo 'Cerrados: ' . $cerrados . PHP_EOL;
    echo 'Omitidos: ' . $omitidos . PHP_EOL;
    echo 'Errores: ' . $errores . PHP_EOL;
    echo 'IDs: ' . ($ids === [] ? '-' : implode(', ', array_map('strval', $ids))) . PHP_EOL;
    echo 'Resultado: ' . ($errores === 0 ? 'OK (sin errores)' : 'CON ERRORES') . PHP_EOL;

    $codigo = $errores === 0 ? 0 : 1;
} catch (Throwable $e) {
    // No se imprime el mensaje original: puede contener detalle de SQL.
    fwrite(STDERR, 'ERROR: no se pudo completar el cierre automático (' . get_class($e) . ').' . PHP_EOL);
    $codigo = 1;
} finally {
    @flock($handle, LOCK_UN);
    @fclose($handle);
}

exit($codigo);
