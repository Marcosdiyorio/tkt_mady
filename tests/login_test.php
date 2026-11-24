<?php
/**
 * Test CLI de autenticación (WP-20). No requiere servidor web.
 * Verifica contra la DB: usuario válido, password incorrecta, usuario
 * inactivo no permitido, throttle y rotación de sesión/CSRF.
 * Uso: docker compose exec -T web php tests/login_test.php
 */
declare(strict_types=1);

require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/helpers.php';
require_once __DIR__ . '/../inc/response.php';
require_once __DIR__ . '/../inc/csrf.php';
require_once __DIR__ . '/../inc/auth.php';

// Mantener las cabeceras "no enviadas" durante todo el test: logout_user()
// destruye la sesión y las llamadas posteriores necesitan reiniciarla.
ob_start();

if (!function_exists('login_check')) {
    function login_check(string $label, bool $ok, string $detail = ''): void
    {
        echo ($ok ? 'OK   ' : 'FAIL ') . $label
            . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
        $GLOBALS['login_passed'] += $ok ? 1 : 0;
        $GLOBALS['login_failed'] += $ok ? 0 : 1;
    }
}

/** Consulta idéntica a la de api/auth.php: solo usuarios activos. */
if (!function_exists('login_find_active')) {
    function login_find_active(string $username): ?array
    {
        $stmt = db()->prepare(
            'SELECT id, username, rol, activo, password_hash FROM usuarios WHERE username = ? AND activo = 1 LIMIT 1'
        );
        $stmt->execute([$username]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }
}

$GLOBALS['login_passed'] = 0;
$GLOBALS['login_failed'] = 0;

// --- 1. Usuario válido (admin) ----------------------------------------------
$admin = login_find_active('admin');
login_check('usuario activo admin existe', is_array($admin));
login_check('admin / admin123 válida', is_array($admin)
    && password_verify('admin123', (string) ($admin['password_hash'] ?? '')));
login_check('admin rol admin', is_array($admin) && ($admin['rol'] ?? '') === 'admin');
login_check('admin activo=1', is_array($admin) && (int) ($admin['activo'] ?? 0) === 1);

// --- 2. Usuario válido (viewer) ---------------------------------------------
$viewer = login_find_active('viewer');
login_check('usuario activo viewer existe', is_array($viewer));
login_check('viewer / viewer123 válida', is_array($viewer)
    && password_verify('viewer123', (string) ($viewer['password_hash'] ?? '')));
login_check('viewer rol viewer', is_array($viewer) && ($viewer['rol'] ?? '') === 'viewer');

// --- 3. Password incorrecta / usuario inexistente no filtran ----------------
login_check('password incorrecta rechazada', is_array($admin)
    && !password_verify('clave-mala-123', (string) ($admin['password_hash'] ?? '')));
login_check('usuario inexistente no devuelve fila', login_find_active('__login_no_existe__') === null);
login_check('hash no coincide con otro usuario', is_array($viewer)
    && !password_verify('admin123', (string) ($viewer['password_hash'] ?? '')));

// --- 4. Usuario inactivo no permitido (fila temporal, se limpia) ------------
$pdo = db();
$tmpUser = '__login_test_inactive__';
$pdo->prepare('DELETE FROM usuarios WHERE username = ?')->execute([$tmpUser]);
try {
    $hash = password_hash('inactiva123', PASSWORD_BCRYPT, ['cost' => 12]);
    $stmt = $pdo->prepare("INSERT INTO usuarios (username, password_hash, rol, activo) VALUES (?, ?, 'viewer', 0)");
    $stmt->execute([$tmpUser, $hash]);
    $tmpId = (int) $pdo->lastInsertId();

    // La fila existe y la clave es correcta, pero activo=0 la excluye.
    $rawStmt = $pdo->prepare('SELECT id, password_hash, activo FROM usuarios WHERE username = ? LIMIT 1');
    $rawStmt->execute([$tmpUser]);
    $raw = $rawStmt->fetch();
    login_check('fila inactiva creada con clave válida', is_array($raw)
        && (int) ($raw['activo'] ?? -1) === 0
        && password_verify('inactiva123', (string) ($raw['password_hash'] ?? '')));

    login_check('usuario inactivo no se encuentra con activo=1', login_find_active($tmpUser) === null);

    $threw = false;
    try {
        login_user(['id' => $tmpId, 'username' => $tmpUser, 'rol' => 'viewer', 'activo' => 0]);
    } catch (InvalidArgumentException) {
        $threw = true;
    }
    login_check('login_user() rechaza activo=0', $threw);
} catch (Throwable $ex) {
    login_check('usuario inactivo (setup)', false, $ex->getMessage());
} finally {
    $pdo->prepare('DELETE FROM usuarios WHERE username = ?')->execute([$tmpUser]);
}
$checkTmp = $pdo->prepare('SELECT COUNT(*) FROM usuarios WHERE username = ?');
$checkTmp->execute([$tmpUser]);
login_check('fila temporal eliminada', (int) $checkTmp->fetchColumn() === 0);

// --- 5. Throttle: 5 fallos / 15 min por usuario+IP ---------------------------
$throttleFile = login_throttle_file();
$original = is_file($throttleFile) ? file_get_contents($throttleFile) : null;
$fakeUser = '__login_test_user__';
$fakeIp = '127.0.0.250';
try {
    login_throttle_clear($fakeUser, $fakeIp);
    login_check('throttle permite al inicio', login_throttle_check($fakeUser, $fakeIp) === true);
    for ($i = 0; $i < 5; $i++) {
        login_throttle_fail($fakeUser, $fakeIp);
    }
    login_check('throttle bloquea tras 5 fallos', login_throttle_check($fakeUser, $fakeIp) === false);
    login_check('login_throttle_is_blocked()', login_throttle_is_blocked($fakeUser, $fakeIp) === true);
    login_throttle_clear($fakeUser, $fakeIp);
    login_check('throttle clear rehabilita', login_throttle_check($fakeUser, $fakeIp) === true);
} catch (Throwable $ex) {
    login_check('throttle', false, $ex->getMessage());
} finally {
    if ($original === null) {
        if (is_file($throttleFile)) {
            @unlink($throttleFile);
        }
    } else {
        @file_put_contents($throttleFile, $original);
    }
}

// --- 6. Sesión: login_user() / current_user() / logout_user() ---------------
$beforeToken = csrf_token();
login_user(['id' => 1, 'username' => 'admin', 'rol' => 'admin', 'activo' => 1]);
login_check('login_user() fija user_id', (int) ($_SESSION['user_id'] ?? 0) === 1);
login_check('login_user() rota el token CSRF', csrf_token() !== $beforeToken);
$current = current_user();
login_check('current_user() recarga desde DB', is_array($current)
    && ($current['username'] ?? '') === 'admin');
login_check('is_admin() para admin', is_admin() === true);
logout_user();
login_check('logout_user() cierra sesión', current_user() === null);
login_check('is_admin() false tras logout', is_admin() === false);

ob_end_flush();
echo 'Resultado: ' . $GLOBALS['login_passed'] . ' OK, ' . $GLOBALS['login_failed'] . ' FAIL' . PHP_EOL;
exit($GLOBALS['login_failed'] === 0 ? 0 : 1);
