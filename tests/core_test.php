<?php
/**
 * Test CLI de las librerías core (WP-11).
 * Uso: docker compose exec -T web php tests/core_test.php
 * Sale 0 si todo está OK, 1 si hay fallas.
 */

declare(strict_types=1);

require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/helpers.php';
require_once __DIR__ . '/../inc/response.php';
require_once __DIR__ . '/../inc/csrf.php';
require_once __DIR__ . '/../inc/catalogos.php';
require_once __DIR__ . '/../inc/auth.php';

if (!function_exists('core_check')) {
    function core_check(string $label, bool $ok, string $detail = ''): void
    {
        echo ($ok ? 'OK   ' : 'FAIL ') . $label . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
        $GLOBALS['core_passed'] += $ok ? 1 : 0;
        $GLOBALS['core_failed'] += $ok ? 0 : 1;
    }
}

$GLOBALS['core_passed'] = 0;
$GLOBALS['core_failed'] = 0;

// --- Funciones obligatorias -------------------------------------------------
$required = [
    'config', 'db', 'e', 'redirect', 'flash', 'flashes', 'is_api_request',
    'json_response', 'json_error', 'session_start_safe',
    'current_user', 'is_admin', 'require_login', 'require_admin',
    'login_user', 'logout_user',
    'login_throttle_check', 'login_throttle_fail', 'login_throttle_clear',
    'csrf_token', 'csrf_field', 'csrf_verify', 'csrf_require',
    'get_catalogos', 'get_catalogo', 'catalog_id_by_name', 'subtipos_por_categoria',
];
$missing = array_values(array_filter($required, static fn (string $fn): bool => !function_exists($fn)));
core_check('funciones obligatorias (' . count($required) . ')', $missing === [], implode(', ', $missing));

// --- Config -----------------------------------------------------------------
core_check('config() array completo', is_array(config()));
core_check("config('app.name')", config('app.name') === 'tkt Mady', (string) config('app.name'));
core_check("config('db.host')", is_string(config('db.host')) && config('db.host') !== '');
core_check('config() default', config('no.existe', 'valor') === 'valor');
core_check('timezone de negocio', date_default_timezone_get() === 'America/Argentina/Buenos_Aires', date_default_timezone_get());

// --- PDO --------------------------------------------------------------------
try {
    $pdo = db();
    core_check('db() devuelve PDO', $pdo instanceof PDO);
    core_check('PDO ERRMODE_EXCEPTION', $pdo->getAttribute(PDO::ATTR_ERRMODE) === PDO::ERRMODE_EXCEPTION);
    core_check('PDO FETCH_ASSOC', $pdo->getAttribute(PDO::ATTR_DEFAULT_FETCH_MODE) === PDO::FETCH_ASSOC);
    // pdo_mysql devuelve 0 (int) en vez de false para este atributo.
    core_check('PDO EMULATE_PREPARES=false', (bool) $pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES) === false);
    core_check('PDO responde consultas', $pdo->query('SELECT 1')->fetchColumn() == 1);
    try {
        $stmt = $pdo->prepare('SELECT :a, :a');
        $stmt->execute([':a' => 1]);
        core_check('prepared statements nativos', false, 'el driver aceptó parámetros duplicados');
    } catch (PDOException) {
        core_check('prepared statements nativos', true);
    }
} catch (Throwable $ex) {
    core_check('db() devuelve PDO', false, $ex->getMessage());
}

// --- Catálogos --------------------------------------------------------------
// Mínimos: la base local puede tener altas legítimas (p. ej. proveedores).
$expected = ['clientes' => 27, 'categorias' => 10, 'subtipos' => 30, 'proveedores' => 13, 'canales' => 5, 'prioridades' => 3, 'estados' => 7];
foreach ($expected as $name => $count) {
    try {
        $actual = count(get_catalogo($name));
        core_check('catálogo ' . $name . ' >= ' . $count, $actual >= $count, 'obtenido ' . $actual);
    } catch (Throwable $ex) {
        core_check('catálogo ' . $name . ' >= ' . $count, false, $ex->getMessage());
    }
}
try {
    core_check('get_catalogos() 7 claves', count(get_catalogos()) === 7);
    core_check("catalog_id_by_name('categorias','Soporte')", catalog_id_by_name('categorias', 'Soporte') === 3);
    core_check('catalog_id_by_name rechaza tabla no whitelist', catalog_id_by_name('usuarios', 'admin') === null);
    core_check('subtipos_por_categoria(8) = 9', count(subtipos_por_categoria(8)) === 9);
} catch (Throwable $ex) {
    core_check('consultas de catálogos', false, $ex->getMessage());
}

// --- Escape HTML ------------------------------------------------------------
core_check('e() escapa HTML', e('<b title="x">\' &') === '&lt;b title=&quot;x&quot;&gt;&#039; &amp;', e('<b title="x">\' &'));
core_check('e(null) = cadena vacía', e(null) === '');

// --- CSRF y sesión ----------------------------------------------------------
core_check('sesión activa', session_status() === PHP_SESSION_ACTIVE);
$token = csrf_token();
core_check('csrf_token() 64 hex', preg_match('/^[0-9a-f]{64}$/', $token) === 1);
core_check('csrf_verify(token) true', csrf_verify($token) === true);
core_check('csrf_verify(invalido) false', csrf_verify('token-invalido') === false);
$field = csrf_field();
core_check('csrf_field() campo _csrf', str_contains($field, 'name="_csrf"') && str_contains($field, 'value="' . $token . '"'));

// --- Flash ------------------------------------------------------------------
flash('exito', 'Mensaje de prueba');
$flashes = flashes();
core_check('flash/flashes', count($flashes) === 1 && $flashes[0]['type'] === 'exito' && $flashes[0]['message'] === 'Mensaje de prueba');
core_check('flashes() consume', flashes() === []);

// --- is_api_request ---------------------------------------------------------
$savedServer = $_SERVER;
$_SERVER['REQUEST_URI'] = '/api/get_clients.php?q=1';
unset($_SERVER['HTTP_ACCEPT'], $_SERVER['HTTP_X_REQUESTED_WITH']);
core_check('is_api_request() /api/', is_api_request() === true);
$_SERVER['REQUEST_URI'] = '/dashboard.php';
core_check('is_api_request() HTML', is_api_request() === false);
$_SERVER['HTTP_ACCEPT'] = 'application/json, text/plain';
core_check('is_api_request() Accept JSON', is_api_request() === true);
$_SERVER = $savedServer;

// --- Usuario sin sesión -----------------------------------------------------
unset($_SESSION['user_id']);
core_check('current_user() sin login', current_user() === null);
core_check('is_admin() sin login', is_admin() === false);

// --- Guards (en subprocesos: terminan el request) ---------------------------
if (!function_exists('core_run_php')) {
    function core_run_php(string $code): string
    {
        $cmd = PHP_BINARY . ' -r ' . escapeshellarg($code) . ' 2>&1';
        $lines = [];
        $status = 0;
        exec($cmd, $lines, $status);

        return implode("\n", $lines);
    }
}
$authPath = var_export(__DIR__ . '/../inc/auth.php', true);
$out = core_run_php('$_SERVER["REQUEST_URI"]="/api/x.php"; require ' . $authPath . '; require_login();');
core_check('require_login() API 401', str_contains($out, '"code":"unauthorized"'), $out);
$out = core_run_php('$_SERVER["REQUEST_URI"]="/api/x.php"; require ' . $authPath
    . '; login_user(["id"=>2,"username"=>"viewer","rol"=>"viewer","activo"=>1]); require_admin();');
core_check('require_admin() API 403', str_contains($out, '"code":"forbidden"'), $out);
$out = core_run_php('require ' . $authPath
    . '; login_user(["id"=>1,"username"=>"admin","rol"=>"admin","activo"=>1]); echo current_user()["username"];');
core_check('login_user recarga usuario desde DB', $out === 'admin', $out);

// --- Throttle (clave descartable, se restaura el archivo) -------------------
$throttleFile = login_throttle_file();
$original = is_file($throttleFile) ? file_get_contents($throttleFile) : null;
$fakeUser = '__core_test__';
$fakeIp = '127.0.0.255';
try {
    login_throttle_clear($fakeUser, $fakeIp);
    core_check('throttle permite al inicio', login_throttle_check($fakeUser, $fakeIp) === true);
    for ($i = 0; $i < 5; $i++) {
        login_throttle_fail($fakeUser, $fakeIp);
    }
    core_check('throttle bloquea tras 5 fallos', login_throttle_check($fakeUser, $fakeIp) === false);
    core_check('login_throttle_is_blocked()', login_throttle_is_blocked($fakeUser, $fakeIp) === true);
    login_throttle_clear($fakeUser, $fakeIp);
    core_check('throttle clear rehabilita', login_throttle_check($fakeUser, $fakeIp) === true);
} catch (Throwable $ex) {
    core_check('throttle', false, $ex->getMessage());
} finally {
    if ($original === null) {
        if (is_file($throttleFile)) {
            @unlink($throttleFile);
        }
    } else {
        @file_put_contents($throttleFile, $original);
    }
}

echo 'Resultado: ' . $GLOBALS['core_passed'] . ' OK, ' . $GLOBALS['core_failed'] . ' FAIL' . PHP_EOL;
exit($GLOBALS['core_failed'] === 0 ? 0 : 1);
