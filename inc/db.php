<?php
/**
 * Conexión PDO singleton a MariaDB/MySQL.
 * Uso: db()->prepare(...)
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

if (!function_exists('db')) {
    function db(): PDO
    {
        static $pdo = null;

        if ($pdo instanceof PDO) {
            return $pdo;
        }

        $cfg = config('db', []);
        if (!is_array($cfg)) {
            throw new RuntimeException('Configuración de base de datos inválida.');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            (string) ($cfg['host'] ?? '127.0.0.1'),
            (string) ($cfg['port'] ?? '3306'),
            (string) ($cfg['name'] ?? 'tkt_mady'),
            (string) ($cfg['charset'] ?? 'utf8mb4')
        );

        try {
            $pdo = new PDO($dsn, (string) ($cfg['user'] ?? ''), (string) ($cfg['pass'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
            ]);
        } catch (PDOException $e) {
            // No se incluye el mensaje original: puede contener datos de conexión.
            throw new RuntimeException('No se pudo conectar a la base de datos (' . $e->getCode() . ').', 0, $e);
        }

        return $pdo;
    }
}
