<?php
/**
 * Helpers globales: escape HTML, redirect, mensajes flash, detección de API
 * y arranque seguro de sesión.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

if (!function_exists('e')) {
    /** Escape de salida HTML. */
    function e(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '';
        }
        if (is_array($value) || is_object($value)) {
            return '';
        }

        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('redirect')) {
    /** Redirige y termina el request. */
    function redirect(string $url): never
    {
        $url = str_replace(["\r", "\n"], '', $url);
        if (!headers_sent()) {
            header('Location: ' . $url, true, 302);
        }
        exit;
    }
}

if (!function_exists('flash')) {
    /** Acumula un mensaje para la próxima página (formato: ['type'=>..,'message'=>..]). */
    function flash(string $type, string $message): void
    {
        session_start_safe();
        if (!isset($_SESSION['_flashes']) || !is_array($_SESSION['_flashes'])) {
            $_SESSION['_flashes'] = [];
        }
        $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message];
    }
}

if (!function_exists('flashes')) {
    /** Devuelve y consume los mensajes pendientes. */
    function flashes(): array
    {
        session_start_safe();
        $items = $_SESSION['_flashes'] ?? [];
        unset($_SESSION['_flashes']);

        return is_array($items) ? array_values($items) : [];
    }
}

if (!function_exists('is_api_request')) {
    /** True si el request apunta a /api/, pide JSON o es XHR. */
    function is_api_request(): bool
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) ? $path : $uri;
        if (str_starts_with($path, '/api/')) {
            return true;
        }

        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        if (str_contains($accept, 'application/json')) {
            return true;
        }

        return isset($_SERVER['HTTP_X_REQUESTED_WITH'])
            && trim((string) $_SERVER['HTTP_X_REQUESTED_WITH']) !== '';
    }
}

if (!function_exists('session_start_safe')) {
    /** Inicia la sesión con cookieHttpOnly/SameSite/Secure y timeout de 2h. */
    function session_start_safe(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $secure = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;

        $lifetime = max(60, (int) config('app.session_lifetime', 7200));

        session_name((string) config('app.session_name', 'TKTMADY_SESS'));
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_cookies', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');
        ini_set('session.cookie_secure', $secure ? '1' : '0');
        ini_set('session.gc_maxlifetime', (string) $lifetime);

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        // Timeout por inactividad: se renueva en cada request dentro de la ventana.
        $now = time();
        $last = isset($_SESSION['_last_activity']) ? (int) $_SESSION['_last_activity'] : 0;
        if ($last > 0 && ($now - $last) > $lifetime) {
            $_SESSION = [];
            if (!headers_sent()) {
                session_regenerate_id(true);
            }
        }
        $_SESSION['_last_activity'] = $now;
    }
}
