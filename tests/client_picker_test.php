<?php
/**
 * Test CLI del client picker (WP-21).
 * Uso: docker compose exec -T web php tests/client_picker_test.php
 * Sale 0 si todo está OK, 1 si hay fallas.
 */

declare(strict_types=1);

require_once __DIR__ . '/../inc/auth.php';

$GLOBALS['cp_passed'] = 0;
$GLOBALS['cp_failed'] = 0;

function cp_check(string $label, bool $ok, string $detail = ''): void
{
    echo ($ok ? 'OK   ' : 'FAIL ') . $label
        . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
    $GLOBALS['cp_passed'] += $ok ? 1 : 0;
    $GLOBALS['cp_failed'] += $ok ? 0 : 1;
}

/** @return array{status:int,body:string,error:string} */
function cp_request(string $url, string $cookie = ''): array
{
    $ch = curl_init($url);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_PROXY => '',
    ];
    if ($cookie !== '') {
        $options[CURLOPT_COOKIE] = $cookie;
    }
    curl_setopt_array($ch, $options);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = (string) curl_error($ch);
    curl_close($ch);

    return [
        'status' => $status,
        'body' => is_string($body) ? $body : '',
        'error' => $error,
    ];
}

/** @return array<string,mixed> */
function cp_json(string $body): array
{
    $data = json_decode($body, true);

    return is_array($data) ? $data : [];
}

/** @param array<mixed> $list */
function cp_valid_shape(array $list): bool
{
    foreach ($list as $client) {
        if (!is_array($client)
            || !isset($client['id'], $client['nombre'])
            || !is_int($client['id']) || $client['id'] <= 0
            || !is_string($client['nombre']) || $client['nombre'] === ''
            || !array_key_exists('ultima_vez_usado', $client)
            || !is_string($client['ultima_vez_usado'])
        ) {
            return false;
        }
    }

    return true;
}

// El usuario de prueba debe existir y estar activo en la base de desarrollo.
$stmt = db()->prepare('SELECT id, activo FROM usuarios WHERE id = 1 LIMIT 1');
$stmt->execute();
$testUser = $stmt->fetch();
cp_check('usuario de prueba id=1 activo', is_array($testUser) && (int) $testUser['activo'] === 1);

// Descubrir la base URL: dentro del contenedor web Apache escucha en :80.
$candidates = ['http://127.0.0.1', 'http://localhost'];
$configuredUrl = trim((string) config('app.url', ''));
if ($configuredUrl !== '') {
    $candidates[] = rtrim($configuredUrl, '/');
}
$candidates[] = 'http://127.0.0.1:8090';

$base = '';
foreach ($candidates as $candidate) {
    $probe = cp_request(rtrim($candidate, '/') . '/api/get_clients.php');
    if ($probe['error'] === '' && $probe['status'] > 0) {
        $base = rtrim($candidate, '/');
        break;
    }
}
cp_check('endpoint reachable', $base !== '', 'probados: ' . implode(', ', $candidates));

if ($base === '') {
    echo PHP_EOL . 'Resumen: ' . $GLOBALS['cp_passed'] . ' OK, ' . $GLOBALS['cp_failed'] . ' FAIL' . PHP_EOL;
    exit(1);
}

// Sesión auténtica de servidor, reutilizable como cookie en curl.
session_start_safe();
$_SESSION['user_id'] = 1;
$_SESSION['_last_activity'] = time();
session_write_close();
$sessionId = session_id();
$sessionName = session_name();

// El test corre como root y Apache como www-data: el archivo de sesión debe
// poder leerse desde el request HTTP, si no el guard devuelve 401.
$savePath = (string) session_save_path();
$sessionDir = $savePath !== '' ? $savePath : sys_get_temp_dir();
$sessionFile = rtrim($sessionDir, '/') . '/sess_' . $sessionId;
$sessionReadable = is_file($sessionFile) && @chmod($sessionFile, 0666);
cp_check('sesión compartible con Apache', $sessionReadable, $sessionFile);

$cookie = $sessionName . '=' . $sessionId;
$endpoint = $base . '/api/get_clients.php';

// --- ?recent=1 --------------------------------------------------------------
$recentResponse = cp_request($endpoint . '?recent=1', $cookie);
$recentData = cp_json($recentResponse['body']);
$recentList = isset($recentData['clientes']) && is_array($recentData['clientes'])
    ? $recentData['clientes'] : [];
cp_check('recent=1 status 200', $recentResponse['status'] === 200, (string) $recentResponse['status']);
cp_check('recent=1 ok=true', ($recentData['ok'] ?? null) === true);
cp_check('recent=1 devuelve 8 clientes', count($recentList) === 8, 'count=' . count($recentList));
cp_check('recent=1 forma de respuesta', cp_valid_shape($recentList));

$ordered = true;
$previous = null;
foreach ($recentList as $client) {
    $current = (string) ($client['ultima_vez_usado'] ?? '');
    if ($previous !== null && strcmp($current, $previous) > 0) {
        $ordered = false;
    }
    $previous = $current;
}
cp_check('recent=1 ordenado por ultima_vez_usado DESC', $ordered);

// --- ?q=Empresa 01 ----------------------------------------------------------
$searchResponse = cp_request($endpoint . '?q=Empresa%2001', $cookie);
$searchData = cp_json($searchResponse['body']);
$searchList = isset($searchData['clientes']) && is_array($searchData['clientes'])
    ? $searchData['clientes'] : [];
cp_check('q=Empresa 01 status 200', $searchResponse['status'] === 200, (string) $searchResponse['status']);
cp_check('q=Empresa 01 ok=true', ($searchData['ok'] ?? null) === true);
cp_check('q=Empresa 01 forma de respuesta', cp_valid_shape($searchList));

$foundEmpresa01 = false;
$allMatch = true;
foreach ($searchList as $client) {
    $name = (string) ($client['nombre'] ?? '');
    if (stripos($name, 'Empresa 01') === false) {
        $allMatch = false;
    }
    if ($name === 'Empresa 01') {
        $foundEmpresa01 = true;
    }
}
cp_check('q=Empresa 01 devuelve Empresa 01', $foundEmpresa01);
cp_check('q=Empresa 01 filtra por nombre', $allMatch);
cp_check('q=Empresa 01 respeta limite 50', count($searchList) <= 50, 'count=' . count($searchList));

// --- sin sesión -------------------------------------------------------------
$anonymousResponse = cp_request($endpoint . '?recent=1');
$anonymousData = cp_json($anonymousResponse['body']);
cp_check('sin sesión da 401', $anonymousResponse['status'] === 401, (string) $anonymousResponse['status']);
cp_check('401 con ok=false', ($anonymousData['ok'] ?? null) === false);
cp_check('401 error.code unauthorized', ($anonymousData['error']['code'] ?? null) === 'unauthorized');

// --- sin parámetros ---------------------------------------------------------
$allResponse = cp_request($endpoint, $cookie);
$allData = cp_json($allResponse['body']);
$allList = isset($allData['clientes']) && is_array($allData['clientes'])
    ? $allData['clientes'] : [];
cp_check('sin parámetros status 200', $allResponse['status'] === 200, (string) $allResponse['status']);
cp_check('sin parámetros 1..500 clientes', count($allList) >= 1 && count($allList) <= 500, 'count=' . count($allList));
cp_check('sin parámetros forma de respuesta', cp_valid_shape($allList));

$expectedNames = db()->query(
    'SELECT nombre FROM clientes WHERE activo = 1 ORDER BY nombre ASC LIMIT 500'
)->fetchAll(PDO::FETCH_COLUMN);
$actualNames = array_map(static function (array $client): string {
    return (string) $client['nombre'];
}, $allList);
cp_check('sin parámetros orden alfabético', $actualNames === $expectedNames);

// --- texto de búsqueda muy largo -------------------------------------------
$longQuery = str_repeat('a', 150);
$longResponse = cp_request($endpoint . '?q=' . rawurlencode($longQuery), $cookie);
$longData = cp_json($longResponse['body']);
cp_check('q de 150 chars no provoca error', $longResponse['status'] === 200 && ($longData['ok'] ?? null) === true);

echo PHP_EOL . 'Resumen: ' . $GLOBALS['cp_passed'] . ' OK, ' . $GLOBALS['cp_failed'] . ' FAIL' . PHP_EOL;
exit($GLOBALS['cp_failed'] === 0 ? 0 : 1);
