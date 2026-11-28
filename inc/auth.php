<?php
/**
 * Autenticación, roles y throttle de login.
 * Incluye las librerías que necesita y arranca la sesión de forma segura.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/response.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';

if (!function_exists('current_user')) {
    /** Recarga el usuario desde DB en cada llamada; exige activo=1. */
    function current_user(): ?array
    {
        session_start_safe();

        $id = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
        if ($id <= 0) {
            return null;
        }

        $stmt = db()->prepare('SELECT id, username, rol, activo FROM usuarios WHERE id = ? AND activo = 1 LIMIT 1');
        $stmt->execute([$id]);
        $user = $stmt->fetch();

        if (!is_array($user) || (int) ($user['activo'] ?? 0) !== 1) {
            logout_user();
            return null;
        }

        return $user;
    }
}

if (!function_exists('is_admin')) {
    function is_admin(): bool
    {
        $user = current_user();

        return is_array($user) && ($user['rol'] ?? '') === 'admin';
    }
}

if (!function_exists('require_login')) {
    /** Guard de sesión: 401 JSON en API, redirect a index.php en HTML. */
    function require_login(): array
    {
        $user = current_user();
        if ($user !== null) {
            return $user;
        }

        if (is_api_request()) {
            json_error('unauthorized', 'Iniciá sesión para continuar.', 401);
        }

        flash('error', 'Tu sesión expiró. Ingresá nuevamente.');
        redirect('index.php');
    }
}

if (!function_exists('require_admin')) {
    /** Guard de rol: 403 JSON en API, página 403 en HTML. */
    function require_admin(): array
    {
        $user = require_login();
        if (($user['rol'] ?? '') === 'admin') {
            return $user;
        }

        if (is_api_request()) {
            json_error('forbidden', 'No tenés permisos para realizar esta acción.', 403);
        }

        http_response_code(403);
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex, nofollow, noarchive">'
            . '<title>Acceso denegado — tkt Mady</title></head><body>'
            . '<main><h1>Acceso denegado</h1>'
            . '<p>No tenés permisos para acceder a esta sección.</p>'
            . '<p><a href="dashboard.php">Volver al dashboard</a></p></main>'
            . '</body></html>';
        exit;
    }
}

if (!function_exists('login_user')) {
    /** Fija la sesión del usuario, regenera ID y rota el token CSRF. */
    function login_user(array $user): void
    {
        session_start_safe();

        if (array_key_exists('activo', $user) && (int) $user['activo'] !== 1) {
            throw new InvalidArgumentException('No se puede iniciar sesión con un usuario inactivo.');
        }

        $id = (int) ($user['id'] ?? 0);
        if ($id <= 0) {
            throw new InvalidArgumentException('Usuario inválido para iniciar sesión.');
        }

        if (!headers_sent()) {
            session_regenerate_id(true);
        }
        $_SESSION['user_id'] = $id;
        $_SESSION['_last_activity'] = time();
        unset($_SESSION['_csrf_token']);
        csrf_token();
    }
}

if (!function_exists('logout_user')) {
    /** Cierra y destruye la sesión actual. */
    function logout_user(): void
    {
        session_start_safe();
        $_SESSION = [];

        if (ini_get('session.use_cookies') && !headers_sent()) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}

if (!function_exists('login_throttle_file')) {
    function login_throttle_file(): string
    {
        $dir = dirname(__DIR__) . '/storage';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir . '/login_throttle.json';
    }
}

if (!function_exists('login_throttle_key')) {
    /** Clave opaca usuario+IP: no se persiste el nombre de usuario. */
    function login_throttle_key(string $username, string $ip): string
    {
        return hash('sha256', mb_strtolower(trim($username), 'UTF-8') . '|' . trim($ip));
    }
}

if (!function_exists('login_throttle_recent')) {
    /** Descarta fallos fuera de la ventana de 15 minutos. */
    function login_throttle_recent(mixed $times): array
    {
        if (!is_array($times)) {
            return [];
        }

        $now = time();
        $recent = [];
        foreach ($times as $t) {
            if (is_numeric($t) && (int) $t > $now - 900) {
                $recent[] = (int) $t;
            }
        }

        return $recent;
    }
}

if (!function_exists('login_throttle_check')) {
    /** true = se permite intentar; false = 5 fallos en 15 min (responder 429). */
    function login_throttle_check(string $username, string $ip): bool
    {
        $file = login_throttle_file();
        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            return true; // storage no escribible: no bloquear por fail-open
        }

        $data = [];
        if (flock($fp, LOCK_SH)) {
            $raw = stream_get_contents($fp);
            $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
            if (is_array($decoded)) {
                $data = $decoded;
            }
            flock($fp, LOCK_UN);
        }
        fclose($fp);

        $key = login_throttle_key($username, $ip);
        $times = login_throttle_recent($data[$key]['times'] ?? []);

        return count($times) < 5;
    }
}

if (!function_exists('login_throttle_is_blocked')) {
    /** Alias explícito: true = usuario+IP bloqueado por throttle. */
    function login_throttle_is_blocked(string $username, string $ip): bool
    {
        return !login_throttle_check($username, $ip);
    }
}

if (!function_exists('login_throttle_fail')) {
    /** Registra un fallo para usuario+IP bajo flock exclusivo. */
    function login_throttle_fail(string $username, string $ip): void
    {
        $file = login_throttle_file();
        $fp = @fopen($file, 'c+');
        if ($fp === false || !flock($fp, LOCK_EX)) {
            if ($fp !== false) {
                fclose($fp);
            }
            return;
        }

        $raw = stream_get_contents($fp);
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        $data = is_array($decoded) ? $decoded : [];

        $key = login_throttle_key($username, $ip);
        $times = login_throttle_recent($data[$key]['times'] ?? []);
        $times[] = time();
        $data[$key] = ['times' => $times, 'last' => time()];

        rewind($fp);
        ftruncate($fp, 0);
        fwrite($fp, json_encode($data, JSON_UNESCAPED_SLASHES) ?: '{}');
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

if (!function_exists('login_throttle_clear')) {
    /** Limpia el historial de fallos de usuario+IP tras un login correcto. */
    function login_throttle_clear(string $username, string $ip): void
    {
        $file = login_throttle_file();
        if (!is_file($file)) {
            return;
        }

        $fp = @fopen($file, 'c+');
        if ($fp === false || !flock($fp, LOCK_EX)) {
            if ($fp !== false) {
                fclose($fp);
            }
            return;
        }

        $raw = stream_get_contents($fp);
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        $data = is_array($decoded) ? $decoded : [];
        unset($data[login_throttle_key($username, $ip)]);

        rewind($fp);
        ftruncate($fp, 0);
        fwrite($fp, json_encode($data, JSON_UNESCAPED_SLASHES) ?: '{}');
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

// Arranque seguro de sesión al incluir la librería (contrato WP-11).
session_start_safe();
