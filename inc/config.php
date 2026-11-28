<?php
/**
 * Configuración central de tkt Mady.
 *
 * Carga inc/config.local.php si existe; si no, inc/config.example.php.
 * Expone config(clave.en.puntos, valorPorDefecto) y aplica los ajustes
 * globales de timezone y manejo de errores una única vez por request.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex');
}

if (!function_exists('config')) {
    function config(?string $key = null, mixed $default = null): mixed
    {
        static $settings = null;

        if ($settings === null) {
            $local = __DIR__ . '/config.local.php';
            $file = is_file($local) ? $local : __DIR__ . '/config.example.php';

            if (!is_file($file)) {
                throw new RuntimeException('No se encontró el archivo de configuración de tkt Mady.');
            }

            $loaded = require $file;
            if (!is_array($loaded)) {
                throw new RuntimeException('La configuración de tkt Mady debe devolver un array.');
            }
            $settings = $loaded;

            // Zona horaria de negocio (contrato: America/Argentina/Buenos_Aires).
            $timezone = (string) ($settings['app']['timezone'] ?? 'America/Argentina/Buenos_Aires');
            if ($timezone !== '' && function_exists('date_default_timezone_set')) {
                date_default_timezone_set($timezone);
            }

            // En producción no se muestra el detalle de los errores al usuario.
            $debug = filter_var($settings['app']['debug'] ?? false, FILTER_VALIDATE_BOOL);
            error_reporting($debug ? E_ALL : (E_ALL & ~E_DEPRECATED & ~E_STRICT));
            ini_set('display_errors', $debug ? '1' : '0');
            ini_set('display_startup_errors', $debug ? '1' : '0');
            ini_set('log_errors', '1');
        }

        if ($key === null) {
            return $settings;
        }

        $value = $settings;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }
}
