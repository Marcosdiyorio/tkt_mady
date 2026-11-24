<?php
/**
 * Health check del entorno Docker. No forma parte de la app.
 * Uso: docker compose exec -T web php tests/health.php
 */

declare(strict_types=1);

$checks = [];
$checks['php_version'] = PHP_VERSION;
$checks['extensions'] = [];
foreach (['pdo_mysql', 'curl', 'mbstring', 'zip', 'json', 'session'] as $ext) {
    $checks['extensions'][$ext] = extension_loaded($ext);
}

$checks['db'] = false;
$checks['db_version'] = null;
$checks['db_error'] = null;

try {
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        getenv('DB_HOST') ?: 'db',
        getenv('DB_PORT') ?: '3306',
        getenv('DB_NAME') ?: 'tkt_mady'
    );
    $pdo = new PDO($dsn, getenv('DB_USER') ?: 'tkt', getenv('DB_PASSWORD') ?: 'tktpass', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    $checks['db'] = true;
    $checks['db_version'] = $pdo->query('SELECT VERSION()')->fetchColumn();
} catch (Throwable $e) {
    $checks['db_error'] = $e->getMessage();
}

$checks['storage_writable'] = is_writable(__DIR__ . '/../storage');

echo json_encode($checks, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;

$ok = $checks['db'] && $checks['storage_writable']
    && !in_array(false, $checks['extensions'], true);

exit($ok ? 0 : 1);
