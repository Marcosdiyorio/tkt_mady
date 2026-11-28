<?php
/**
 * tkt Mady — verificación de Cancelado como borrado lógico (WP-96, § 15).
 * Uso: docker compose exec -T web php tests/cancelado_logico_test.php
 *
 * Solo lectura sobre la DB: no crea, edita ni borra tickets. Busca un ticket
 * Cancelado existente; si no hay, imprime SKIP y termina con éxito.
 * Las sesiones HTTP se comparten con Apache con el mismo patrón de
 * tests/ticket_actions_test.php (archivos de sesión chmod 0666). Se crean
 * antes de cualquier echo para evitar warnings de PHP (F-016).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../inc/auth.php';
require_once __DIR__ . '/../inc/ticket_filters.php';
require_once __DIR__ . '/../inc/dashboard_queries.php';

$clPass = 0;
$clFail = 0;

function cl_check(string $label, bool $ok, string $detail = ''): void
{
    global $clPass, $clFail;
    echo ($ok ? 'OK   ' : 'FAIL ') . $label
        . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
    $clPass += $ok ? 1 : 0;
    $clFail += $ok ? 0 : 1;
}

/**
 * @return array{status:int,body:string,error:string}
 */
function cl_request(string $url, string $cookie = ''): array
{
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_PROXY => '',
        CURLOPT_FOLLOWLOCATION => false,
    ];
    if ($cookie !== '') {
        $options[CURLOPT_COOKIE] = $cookie;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, $options);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = (string) curl_error($ch);
    curl_close($ch);

    return ['status' => $status, 'body' => is_string($raw) ? $raw : '', 'error' => $error];
}

/** Sesión real compartida con Apache; $newId crea una segunda sesión independiente. */
function cl_session(int $userId, bool $newId = false): array
{
    session_start_safe();
    if ($newId) {
        session_regenerate_id(false);
    }
    $_SESSION['user_id'] = $userId;
    $_SESSION['_last_activity'] = time();
    $token = csrf_token();
    $id = session_id();
    session_write_close();

    $savePath = (string) session_save_path();
    $dir = $savePath !== '' ? $savePath : sys_get_temp_dir();
    @chmod(rtrim($dir, '/') . '/sess_' . $id, 0666);

    return ['cookie' => session_name() . '=' . $id, 'csrf' => $token, 'sid' => $id];
}

$pdo = db();
$snapshot = static function (PDO $pdo): array {
    return [
        'tickets' => (int) $pdo->query('SELECT COUNT(*) FROM tickets')->fetchColumn(),
        'comentarios' => (int) $pdo->query('SELECT COUNT(*) FROM ticket_comentarios')->fetchColumn(),
        'historial' => (int) $pdo->query('SELECT COUNT(*) FROM historial_tickets')->fetchColumn(),
        'contador' => (int) $pdo->query('SELECT ultimo FROM contador_tickets WHERE id = 1')->fetchColumn(),
    ];
};
$antes = $snapshot($pdo);

$cancelado = $pdo->query(
    'SELECT t.id FROM tickets t JOIN estados e ON e.id = t.estado_id '
    . "WHERE e.nombre = 'Cancelado' ORDER BY t.id LIMIT 1"
)->fetchColumn();
if ($cancelado === false || $cancelado === null || (string) $cancelado === '') {
    echo 'SKIP: sin Cancelado' . PHP_EOL;
    exit(0);
}
$id = (string) $cancelado;

// Preparación HTTP (sin salida): sesiones y base URL antes de cualquier echo.
$adminId = (int) $pdo->query(
    "SELECT id FROM usuarios WHERE rol = 'admin' AND activo = 1 ORDER BY id LIMIT 1"
)->fetchColumn();
$viewerId = (int) $pdo->query(
    "SELECT id FROM usuarios WHERE rol = 'viewer' AND activo = 1 ORDER BY id LIMIT 1"
)->fetchColumn();
$admin = $adminId > 0 ? cl_session($adminId) : null;
$viewer = $viewerId > 0 ? cl_session($viewerId, true) : null;

$candidates = ['http://127.0.0.1', 'http://localhost'];
$configuredUrl = trim((string) config('app.url', ''));
if ($configuredUrl !== '') {
    $candidates[] = rtrim($configuredUrl, '/');
}
$candidates[] = 'http://127.0.0.1:8090';
$base = '';
foreach ($candidates as $candidate) {
    $probe = cl_request(rtrim($candidate, '/') . '/index.php');
    if ($probe['error'] === '' && $probe['status'] === 200) {
        $base = rtrim($candidate, '/');
        break;
    }
}

echo 'tkt Mady — test de Cancelado como borrado lógico (WP-96)' . PHP_EOL;
echo 'Ticket Cancelado: ' . $id . PHP_EOL;

// --- 1. Consultas directas (sin escribir) -----------------------------------
$ticket = ticket_fetch($id);
cl_check('ticket_fetch conserva el registro en DB', is_array($ticket)
    && ($ticket['id'] ?? null) === $id && ($ticket['estado'] ?? '') === 'Cancelado');

$enTodos = array_column(ticket_fetch_all(['tab' => 'todos']), 'id');
cl_check('ticket_fetch_all tab=todos no incluye el Cancelado', !in_array($id, $enTodos, true));

$enTodosAdmin = array_column(
    ticket_fetch_all(['tab' => 'todos', 'incluir_cancelados' => true]),
    'id'
);
cl_check('ticket_fetch_all con incluir_cancelados sí lo incluye', in_array($id, $enTodosAdmin, true));

$countDefault = ticket_count(['tab' => 'todos']);
$countAdmin = ticket_count(['tab' => 'todos', 'incluir_cancelados' => true]);
cl_check('ticket_count admin = default + 1', $countAdmin === $countDefault + 1,
    'default=' . $countDefault . ' admin=' . $countAdmin);
cl_check('ticket_count con q=ID default excluye el Cancelado', ticket_count(['q' => $id, 'tab' => 'todos']) === 0);
cl_check('ticket_count con q=ID e incluir_cancelados lo cuenta',
    ticket_count(['q' => $id, 'tab' => 'todos', 'incluir_cancelados' => true]) >= 1);

$estados = array_column(dashboard_status([
    'tab' => 'todos',
    'desde' => '2000-01-01',
    'hasta' => date('Y-m-d'),
]), 'nombre');
cl_check('dashboard_status sin Cancelado', !in_array('Cancelado', $estados, true));

$actividad = array_column(dashboard_recent_activity(20), 'ticket_id');
cl_check('dashboard_recent_activity sin el ID cancelado', !in_array($id, $actividad, true));

// --- 2. HTTP: admin y viewer -------------------------------------------------
cl_check('servidor web alcanzable', $base !== '', 'probados: ' . implode(', ', $candidates));
cl_check('sesiones admin y viewer disponibles', $admin !== null && $viewer !== null);

if ($base !== '' && $admin !== null && $viewer !== null) {
    $filaEsperada = 'data-ticket-id="' . $id . '"';

    $adminTodos = cl_request(
        $base . '/tickets.php?tab=todos&q=' . rawurlencode($id),
        $admin['cookie']
    );
    cl_check('HTTP admin tickets.php?tab=todos ve la fila',
        $adminTodos['status'] === 200 && str_contains($adminTodos['body'], $filaEsperada),
        'status=' . $adminTodos['status']);
    cl_check('HTTP admin Todos muestra la nota informativa',
        str_contains($adminTodos['body'], 'tickets-cancelados-note'));

    $adminAbiertos = cl_request(
        $base . '/tickets.php?tab=abiertos&q=' . rawurlencode($id),
        $admin['cookie']
    );
    cl_check('HTTP admin tickets.php?tab=abiertos NO ve la fila',
        $adminAbiertos['status'] === 200 && !str_contains($adminAbiertos['body'], $filaEsperada),
        'status=' . $adminAbiertos['status']);

    $viewerTodos = cl_request(
        $base . '/tickets.php?tab=todos&q=' . rawurlencode($id),
        $viewer['cookie']
    );
    cl_check('HTTP viewer tickets.php?tab=todos NO ve la fila',
        $viewerTodos['status'] === 200 && !str_contains($viewerTodos['body'], $filaEsperada),
        'status=' . $viewerTodos['status']);

    $detalleAdmin = cl_request(
        $base . '/api/ticket_detail.php?id=' . rawurlencode($id),
        $admin['cookie']
    );
    cl_check('HTTP api/ticket_detail admin 200',
        $detalleAdmin['status'] === 200 && str_contains($detalleAdmin['body'], '"ok":true'),
        'status=' . $detalleAdmin['status'] . ' body=' . substr($detalleAdmin['body'], 0, 120));

    $detalleViewer = cl_request(
        $base . '/api/ticket_detail.php?id=' . rawurlencode($id),
        $viewer['cookie']
    );
    cl_check('HTTP api/ticket_detail viewer 404 not_found',
        $detalleViewer['status'] === 404 && str_contains($detalleViewer['body'], 'not_found'),
        'status=' . $detalleViewer['status'] . ' body=' . substr($detalleViewer['body'], 0, 120));
}

$despues = $snapshot($pdo);
cl_check('solo lectura: sin cambios en DB', $antes === $despues,
    json_encode(['antes' => $antes, 'despues' => $despues]));

echo sprintf('Resumen: %d/%d verificaciones OK' . PHP_EOL, $clPass, $clPass + $clFail);
exit($clFail === 0 ? 0 : 1);
