<?php
/**
 * tkt Mady — verificación HTTP de las APIs de acciones de tickets (WP-73).
 * Uso: docker compose exec -T web php tests/ticket_actions_test.php
 *
 * Crea tickets de prueba sobre tkt_mady (755 tickets, 749 Cerrado, 6 Pendiente,
 * contador 755), exercisea los endpoints con sesión admin y viewer mediante
 * curl, y limpia todo al final: comentarios, historial, tickets, contador y
 * clientes.ultima_vez_usado. No toca los 749 tickets Cerrado existentes.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../inc/auth.php';
require_once __DIR__ . '/../inc/ticket_workflow.php';

$passed = 0;
$failed = 0;

/** @param list<bool> $_ */
function ta_check(string $label, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    echo ($ok ? 'OK   ' : 'FAIL ') . $label
        . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
    $passed += $ok ? 1 : 0;
    $failed += $ok ? 0 : 1;
}

/**
 * @return array{status:int,body:string,data:array<string,mixed>,error:string}
 */
function ta_request(string $url, string $method, ?array $body, string $cookie, ?string $csrfHeader = null): array
{
    $headers = ['Accept: application/json'];
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_PROXY => '',
        CURLOPT_CUSTOMREQUEST => $method,
    ];
    if ($cookie !== '') {
        $options[CURLOPT_COOKIE] = $cookie;
    }
    if ($body !== null) {
        $options[CURLOPT_POSTFIELDS] = json_encode(
            $body,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        $headers[] = 'Content-Type: application/json';
    }
    if ($csrfHeader !== null) {
        $headers[] = 'X-CSRF-Token: ' . $csrfHeader;
    }
    $options[CURLOPT_HTTPHEADER] = $headers;

    $ch = curl_init($url);
    curl_setopt_array($ch, $options);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = (string) curl_error($ch);
    curl_close($ch);

    $text = is_string($raw) ? $raw : '';
    $decoded = json_decode($text, true);

    return [
        'status' => $status,
        'body' => $text,
        'data' => is_array($decoded) ? $decoded : [],
        'error' => $error,
    ];
}

/**
 * Sesión real compartida con Apache (permisos 0666, como en WP-21).
 * Con $newId=true se genera un ID nuevo sin borrar la sesión anterior, para
 * poder tener admin y viewer simultáneos con el mismo token CSRF.
 */
function ta_session(int $userId, bool $newId = false): array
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
    $file = rtrim($dir, '/') . '/sess_' . $id;
    @chmod($file, 0666);

    return [
        'cookie' => session_name() . '=' . $id,
        'csrf' => $token,
        'file' => $file,
        'sid' => $id,
    ];
}

/** POST JSON con token en el cuerpo (o solo con la cabecera, si se pide). */
function ta_post(
    string $base,
    string $path,
    array $payload,
    array $session,
    bool $withCsrf = true,
    bool $headerOnly = false
): array {
    if ($withCsrf) {
        $payload['_csrf'] = $session['csrf'];
    }

    return ta_request(
        $base . $path,
        'POST',
        $payload,
        $session['cookie'],
        $headerOnly ? $session['csrf'] : null
    );
}

function ta_get(string $base, string $path, string $cookie): array
{
    return ta_request($base . $path, 'GET', null, $cookie);
}

$pdo = db();
$count = static fn(string $sql): int => (int) $pdo->query($sql)->fetchColumn();
$countByState = static function (string $nombre) use ($pdo): int {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id WHERE e.nombre = ?'
    );
    $stmt->execute([$nombre]);

    return (int) $stmt->fetchColumn();
};
$commentCount = static function (string $ticketId) use ($pdo): int {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM ticket_comentarios WHERE ticket_id = ?');
    $stmt->execute([$ticketId]);

    return (int) $stmt->fetchColumn();
};
$historyRow = static function (string $ticketId, string $campo) use ($pdo): ?array {
    $stmt = $pdo->prepare(
        'SELECT valor_anterior, valor_nuevo FROM historial_tickets '
        . 'WHERE ticket_id = ? AND campo_modificado = ? ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$ticketId, $campo]);
    $row = $stmt->fetch();

    return is_array($row) ? $row : null;
};
$hasCommentType = static function (string $ticketId, string $tipo) use ($pdo): bool {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM ticket_comentarios WHERE ticket_id = ? AND tipo = ?');
    $stmt->execute([$ticketId, $tipo]);

    return (int) $stmt->fetchColumn() >= 1;
};

// --- Preflight: no trabajar si la base no está en el estado esperado ---------
$initialTickets = $count('SELECT COUNT(*) FROM tickets');
$initialCounter = $count('SELECT ultimo FROM contador_tickets WHERE id = 1');
$initialComments = $count('SELECT COUNT(*) FROM ticket_comentarios');
if ($initialTickets !== 755 || $initialCounter !== 755
    || $countByState('Cerrado') !== 749 || $countByState('Resuelto') !== 0) {
    fwrite(
        STDERR,
        sprintf(
            "ERROR: estado inicial inesperado (tickets=%d, contador=%d, cerrados=%d, resueltos=%d). "
            . "No se creó nada; restaurá la base antes de repetir el test.\n",
            $initialTickets,
            $initialCounter,
            $countByState('Cerrado'),
            $countByState('Resuelto')
        )
    );
    exit(1);
}

$stmt = $pdo->prepare('SELECT ultima_vez_usado FROM clientes WHERE id = 1');
$stmt->execute();
$ultimaOriginal = (string) $stmt->fetchColumn();

// Las sesiones se crean antes de imprimir nada: PHP no permite iniciarlas ni
// regenerar el ID cuando ya hay salida enviada (headers_sent).
$adminSession = ta_session(1);
$viewerSession = ta_session(2, true);

echo 'tkt Mady — test de APIs de tickets (WP-73)' . PHP_EOL;

$estadoId = static function (string $nombre) use ($pdo): int {
    $stmt = $pdo->prepare('SELECT id FROM estados WHERE nombre = ? LIMIT 1');
    $stmt->execute([$nombre]);

    return (int) $stmt->fetchColumn();
};
$pendienteId = $estadoId('Pendiente');

$base = '';
foreach (['http://127.0.0.1', 'http://localhost', rtrim((string) config('app.url', ''), '/'),
    'http://127.0.0.1:8090'] as $candidate) {
    if ($candidate === '') {
        continue;
    }
    $probe = ta_request($candidate . '/api/get_clients.php', 'GET', null, '');
    if ($probe['error'] === '' && $probe['status'] > 0) {
        $base = $candidate;
        break;
    }
}
ta_check('endpoint HTTP alcanzable', $base !== '', 'probados: 127.0.0.1 / localhost / config');

$admin = ['id' => 1, 'username' => 'admin', 'rol' => 'admin'];
$crearTicket = static function () use ($pendienteId, $admin): array {
    return ticket_create([
        'cliente_id' => 1,
        'categoria_id' => 1,
        'subtipo_id' => 1,
        'proveedor_id' => null,
        'canal_id' => 1,
        'prioridad_id' => 1,
        'estado_id' => $pendienteId,
        'titulo' => 'Verificación WP-73 de APIs',
        'detalle' => 'Ticket temporal creado por la suite HTTP de acciones de tickets.',
        'fecha' => date('Y-m-d'),
        'hora' => date('H:i'),
        'fecha_resolucion' => null,
    ], $admin, false);
};

/** @var list<string> $createdIds */
$createdIds = [];

try {
    ta_check('sesiones admin/viewer independientes',
        $adminSession['sid'] !== $viewerSession['sid']
        && $adminSession['csrf'] === $viewerSession['csrf']);
    ta_check('sesiones compartibles con Apache',
        is_file($adminSession['file']) && is_file($viewerSession['file']));

    $ticketA = $crearTicket();
    $createdIds[] = $ticketA['id'];
    $idA = $ticketA['id'];
    $detallePath = '/api/ticket_detail.php?id=' . rawurlencode($idA);

    // 1) DETALLE: forma, catálogos y permisos por rol.
    $detalleAdmin = ta_get($base, $detallePath, $adminSession['cookie']);
    $da = $detalleAdmin['data'];
    ta_check('detalle admin: status 200', $detalleAdmin['status'] === 200, (string) $detalleAdmin['status']);
    ta_check('detalle admin: ok=true', ($da['ok'] ?? null) === true);
    ta_check('detalle admin: ticket id', ($da['ticket']['id'] ?? null) === $idA);
    ta_check('detalle admin: fechas de cierre presentes',
        array_key_exists('fecha_cierre_programado', $da['ticket'] ?? [])
        && array_key_exists('fecha_cierre', $da['ticket'] ?? []));
    ta_check('detalle admin: comentarios es lista', is_array($da['comentarios'] ?? null));

    $catalogos = $da['catalogos'] ?? [];
    ta_check('detalle: 7 catálogos (incluye clientes)',
        array_keys($catalogos) === ['clientes', 'categorias', 'subtipos', 'proveedores', 'canales', 'prioridades', 'estados'],
        implode(',', array_keys($catalogos)));
    ta_check('detalle: categorías/proveedores/canales no vacíos',
        count($catalogos['categorias'] ?? []) > 0
        && count($catalogos['proveedores'] ?? []) > 0
        && count($catalogos['canales'] ?? []) > 0);
    ta_check('detalle: subtipo con categoria_id',
        isset($catalogos['subtipos'][0]['categoria_id'], $catalogos['subtipos'][0]['nombre']));
    ta_check('detalle: prioridad con color_hex', isset($catalogos['prioridades'][0]['color_hex']));
    $listaEstados = $catalogos['estados'] ?? [];
    $estadoCancelado = null;
    foreach ($listaEstados as $filaEstado) {
        if (($filaEstado['nombre'] ?? '') === 'Cancelado') {
            $estadoCancelado = $filaEstado;
        }
    }
    ta_check('detalle: estados sin filtro de activo (7)',
        count($listaEstados) === 7 && is_array($estadoCancelado));
    ta_check('detalle: estados con es_final/bloquea_edicion',
        is_array($estadoCancelado)
        && array_key_exists('es_final', $estadoCancelado)
        && (int) ($estadoCancelado['bloquea_edicion'] ?? 0) === 1);

    $permisosAdminAbierto = $da['permisos'] ?? [];
    ta_check('permisos admin en abierto',
        ($permisosAdminAbierto['editar'] ?? null) === true
        && ($permisosAdminAbierto['comentar'] ?? null) === true
        && ($permisosAdminAbierto['resolver'] ?? null) === true
        && ($permisosAdminAbierto['cerrar'] ?? null) === false
        && ($permisosAdminAbierto['reabrir'] ?? null) === false
        && ($permisosAdminAbierto['cancelar'] ?? null) === true,
        json_encode($permisosAdminAbierto));

    $detalleViewer = ta_get($base, $detallePath, $viewerSession['cookie']);
    $permisosViewer = $detalleViewer['data']['permisos'] ?? [];
    ta_check('detalle viewer: status 200', $detalleViewer['status'] === 200);
    ta_check('permisos viewer en abierto',
        ($permisosViewer['editar'] ?? null) === false
        && ($permisosViewer['comentar'] ?? null) === true
        && ($permisosViewer['resolver'] ?? null) === true
        && ($permisosViewer['cerrar'] ?? null) === false
        && ($permisosViewer['reabrir'] ?? null) === false
        && ($permisosViewer['cancelar'] ?? null) === false,
        json_encode($permisosViewer));

    $detalleAnonimo = ta_get($base, $detallePath, '');
    ta_check('detalle sin sesión → 401', $detalleAnonimo['status'] === 401);
    ta_check('detalle inexistente → 404',
        ta_get($base, '/api/ticket_detail.php?id=T9999', $adminSession['cookie'])['status'] === 404);
    ta_check('detalle sin id → 422',
        ta_get($base, '/api/ticket_detail.php', $adminSession['cookie'])['status'] === 422);
    ta_check('detalle con id inválido → 422',
        ta_get($base, '/api/ticket_detail.php?id=abc', $adminSession['cookie'])['status'] === 422);

    // 2) COMENTARIO: viewer/admin, CSRF en JSON y en cabecera, bloqueos.
    $comentarioUno = ta_post($base, '/api/ticket_comment.php', [
        'ticket_id' => $idA,
        'comentario' => 'Comentario del viewer desde la API.',
    ], $viewerSession);
    ta_check('comentario viewer: status 200', $comentarioUno['status'] === 200,
        (string) $comentarioUno['status'] . ' ' . $comentarioUno['body']);
    ta_check('comentario viewer: ok/tipo/usuario',
        ($comentarioUno['data']['ok'] ?? null) === true
        && ($comentarioUno['data']['comentario']['tipo'] ?? null) === 'comentario'
        && ($comentarioUno['data']['comentario']['usuario'] ?? null) === 'viewer');

    $sinCsrf = ta_post($base, '/api/ticket_comment.php', [
        'ticket_id' => $idA,
        'comentario' => 'Sin token CSRF.',
    ], $adminSession, false);
    ta_check('comentario sin CSRF → 422', $sinCsrf['status'] === 422
        && ($sinCsrf['data']['error']['code'] ?? null) === 'csrf_invalid',
        (string) $sinCsrf['status'] . ' ' . $sinCsrf['body']);

    $conHeader = ta_post($base, '/api/ticket_comment.php', [
        'ticket_id' => $idA,
        'comentario' => 'Comentario con token en la cabecera.',
    ], $adminSession, false, true);
    ta_check('comentario con X-CSRF-Token → 200', $conHeader['status'] === 200,
        (string) $conHeader['status'] . ' ' . $conHeader['body']);

    $sinSesion = ta_request($base . '/api/ticket_comment.php', 'POST', [
        'ticket_id' => $idA,
        'comentario' => 'Sin sesión.',
        '_csrf' => $adminSession['csrf'],
    ], '');
    ta_check('comentario sin sesión → 401', $sinSesion['status'] === 401);

    $comentarioLargo = ta_post($base, '/api/ticket_comment.php', [
        'ticket_id' => $idA,
        'comentario' => str_repeat('x', 2001),
    ], $adminSession);
    ta_check('comentario > 2000 → 422', $comentarioLargo['status'] === 422);

    $detalleConComentarios = ta_get($base, $detallePath, $adminSession['cookie']);
    ta_check('detalle: devuelve los comentarios',
        count($detalleConComentarios['data']['comentarios'] ?? []) === 2,
        'count=' . count($detalleConComentarios['data']['comentarios'] ?? []));

    // 3) RESOLVER: checkbox y comentario obligatorios,viewer permitido.
    $sinComentario = ta_post($base, '/api/ticket_resolve.php', [
        'ticket_id' => $idA,
        'resolver' => true,
    ], $viewerSession);
    ta_check('resolver sin comentario → 422', $sinComentario['status'] === 422);
    $comentarioCorto = ta_post($base, '/api/ticket_resolve.php', [
        'ticket_id' => $idA,
        'comentario' => 'ab',
        'resolver' => true,
    ], $viewerSession);
    ta_check('resolver con comentario corto → 422', $comentarioCorto['status'] === 422);
    $sinCheckbox = ta_post($base, '/api/ticket_resolve.php', [
        'ticket_id' => $idA,
        'comentario' => 'Resolución sin confirmar.',
        'resolver' => false,
    ], $viewerSession);
    ta_check('resolver sin checkbox → 422 y mensaje Marcá Resolver',
        $sinCheckbox['status'] === 422
        && str_contains((string) ($sinCheckbox['data']['error']['message'] ?? ''), 'Marcá Resolver'),
        (string) $sinCheckbox['status'] . ' ' . $sinCheckbox['body']);

    $hoy = ticket_workflow_today();
    $resuelto = ta_post($base, '/api/ticket_resolve.php', [
        'ticket_id' => $idA,
        'comentario' => 'Resolución registrada desde la API del modal.',
        'resolver' => true,
    ], $viewerSession);
    $tr = $resuelto['data']['ticket'] ?? [];
    ta_check('resolver viewer: status 200', $resuelto['status'] === 200,
        (string) $resuelto['status'] . ' ' . $resuelto['body']);
    ta_check('resolver: estado Resuelto', ($tr['estado'] ?? null) === 'Resuelto');
    ta_check('resolver: fecha_resolucion = hoy', ($tr['fecha_resolucion'] ?? null) === $hoy);
    ta_check('resolver: fecha_cierre_programado',
        ($tr['fecha_cierre_programado'] ?? null) === ticket_close_schedule($hoy));
    ta_check('resolver: fecha_cierre en NULL', array_key_exists('fecha_cierre', $tr) && $tr['fecha_cierre'] === null);
    ta_check('resolver: comentario tipo resolucion',
        ($resuelto['data']['comentario']['tipo'] ?? null) === 'resolucion');
    ta_check('resolver: comentario persistido', $hasCommentType($idA, 'resolucion'));
    $historialEstado = $historyRow($idA, 'estado_id');
    ta_check('resolver: historial Pendiente → Resuelto',
        is_array($historialEstado)
        && ($historialEstado['valor_anterior'] ?? null) === 'Pendiente'
        && ($historialEstado['valor_nuevo'] ?? null) === 'Resuelto');
    $historialProgramado = $historyRow($idA, 'fecha_cierre_programado');
    ta_check('resolver: historial de programado',
        is_array($historialProgramado)
        && ($historialProgramado['valor_nuevo'] ?? null) === $tr['fecha_cierre_programado']);

    $detalleResuelto = ta_get($base, $detallePath, $adminSession['cookie']);
    $permisosResuelto = $detalleResuelto['data']['permisos'] ?? [];
    ta_check('permisos en Resuelto: cerrar sí, resolver/cancelar no',
        ($permisosResuelto['cerrar'] ?? null) === true
        && ($permisosResuelto['resolver'] ?? null) === false
        && ($permisosResuelto['cancelar'] ?? null) === false
        && ($permisosResuelto['editar'] ?? null) === true,
        json_encode($permisosResuelto));

    $resolverOtraVez = ta_post($base, '/api/ticket_resolve.php', [
        'ticket_id' => $idA,
        'comentario' => 'Segunda resolución no permitida.',
        'resolver' => true,
    ], $adminSession);
    ta_check('resolver dos veces → 409', $resolverOtraVez['status'] === 409,
        (string) $resolverOtraVez['status'] . ' ' . $resolverOtraVez['body']);

    // 4) CERRAR: solo admin, sin comentario, desde Resuelto.
    $cerrarViewer = ta_post($base, '/api/ticket_close.php', ['ticket_id' => $idA], $viewerSession);
    ta_check('cerrar viewer → 403', $cerrarViewer['status'] === 403,
        (string) $cerrarViewer['status'] . ' ' . $cerrarViewer['body']);
    $comentariosAntesCierre = $commentCount($idA);
    $cerrar = ta_post($base, '/api/ticket_close.php', ['ticket_id' => $idA], $adminSession);
    $tc = $cerrar['data']['ticket'] ?? [];
    ta_check('cerrar admin: status 200', $cerrar['status'] === 200,
        (string) $cerrar['status'] . ' ' . $cerrar['body']);
    ta_check('cerrar: estado Cerrado', ($tc['estado'] ?? null) === 'Cerrado');
    ta_check('cerrar: fecha_cierre = hoy', ($tc['fecha_cierre'] ?? null) === $hoy);
    ta_check('cerrar: programado limpio', ($tc['fecha_cierre_programado'] ?? null) === null);
    ta_check('cerrar: sin comentario nuevo', $commentCount($idA) === $comentariosAntesCierre);
    $historialCierre = $historyRow($idA, 'fecha_cierre');
    ta_check('cerrar: historial de fecha_cierre',
        is_array($historialCierre) && ($historialCierre['valor_nuevo'] ?? null) === $hoy);

    // 5) CERRADO: read-only, salvo reapertura del admin.
    $comentarCerrado = ta_post($base, '/api/ticket_comment.php', [
        'ticket_id' => $idA,
        'comentario' => 'No debería insertarse en cerrado.',
    ], $viewerSession);
    ta_check('Cerrado: comentar → 403', $comentarCerrado['status'] === 403,
        (string) $comentarCerrado['status'] . ' ' . $comentarCerrado['body']);
    $resolverCerrado = ta_post($base, '/api/ticket_resolve.php', [
        'ticket_id' => $idA,
        'comentario' => 'No debería resolverse en cerrado.',
        'resolver' => true,
    ], $adminSession);
    ta_check('Cerrado: resolver → 403', $resolverCerrado['status'] === 403,
        (string) $resolverCerrado['status'] . ' ' . $resolverCerrado['body']);
    $editarCerrado = ta_post($base, '/api/update_ticket.php', [
        'id' => $idA,
        'titulo' => 'No debería editarse en cerrado.',
    ], $adminSession);
    ta_check('Cerrado: editar → 403', $editarCerrado['status'] === 403,
        (string) $editarCerrado['status'] . ' ' . $editarCerrado['body']);

    $detalleCerrado = ta_get($base, $detallePath, $adminSession['cookie']);
    $permisosCerrado = $detalleCerrado['data']['permisos'] ?? [];
    ta_check('permisos en Cerrado: solo reabrir',
        ($permisosCerrado['editar'] ?? null) === false
        && ($permisosCerrado['comentar'] ?? null) === false
        && ($permisosCerrado['resolver'] ?? null) === false
        && ($permisosCerrado['cerrar'] ?? null) === false
        && ($permisosCerrado['reabrir'] ?? null) === true
        && ($permisosCerrado['cancelar'] ?? null) === false,
        json_encode($permisosCerrado));

    // 6) REABRIR: solo admin, comentario obligatorio, limpia fechas.
    $reabrirViewer = ta_post($base, '/api/ticket_reopen.php', [
        'ticket_id' => $idA,
        'comentario' => 'Reapertura de viewer (no permitida).',
    ], $viewerSession);
    ta_check('reabrir viewer → 403', $reabrirViewer['status'] === 403,
        (string) $reabrirViewer['status'] . ' ' . $reabrirViewer['body']);
    $reabrirSinComentario = ta_post($base, '/api/ticket_reopen.php', [
        'ticket_id' => $idA,
    ], $adminSession);
    ta_check('reabrir sin comentario → 422', $reabrirSinComentario['status'] === 422,
        (string) $reabrirSinComentario['status'] . ' ' . $reabrirSinComentario['body']);
    $reabrir = ta_post($base, '/api/ticket_reopen.php', [
        'ticket_id' => $idA,
        'comentario' => 'Reabierto para verificación WP-73.',
    ], $adminSession);
    $tre = $reabrir['data']['ticket'] ?? [];
    ta_check('reabrir admin: status 200', $reabrir['status'] === 200,
        (string) $reabrir['status'] . ' ' . $reabrir['body']);
    ta_check('reabrir: estado En curso', ($tre['estado'] ?? null) === 'En curso');
    $fechasLimpias = true;
    foreach (['fecha_resolucion', 'fecha_cierre', 'fecha_cierre_programado'] as $campoFecha) {
        if (!array_key_exists($campoFecha, $tre) || $tre[$campoFecha] !== null) {
            $fechasLimpias = false;
        }
    }
    ta_check('reabrir: fechas limpias', $fechasLimpias);
    ta_check('reabrir: comentario reapertura', $hasCommentType($idA, 'reapertura'));
    $historialReapertura = $historyRow($idA, 'estado_id');
    ta_check('reabrir: historial Cerrado → En curso',
        is_array($historialReapertura)
        && ($historialReapertura['valor_anterior'] ?? null) === 'Cerrado'
        && ($historialReapertura['valor_nuevo'] ?? null) === 'En curso');

    // 7) CANCELAR: admin, con y sin comentario, sin borrado físico.
    $cancelarViewer = ta_post($base, '/api/ticket_cancel.php', [
        'ticket_id' => $idA,
    ], $viewerSession);
    ta_check('cancelar viewer → 403', $cancelarViewer['status'] === 403,
        (string) $cancelarViewer['status'] . ' ' . $cancelarViewer['body']);
    $comentariosAntesCancelar = $commentCount($idA);
    $cancelar = ta_post($base, '/api/ticket_cancel.php', [
        'ticket_id' => $idA,
        'comentario' => 'Cancelado por duplicado.',
    ], $adminSession);
    ta_check('cancelar con comentario: status 200', $cancelar['status'] === 200,
        (string) $cancelar['status'] . ' ' . $cancelar['body']);
    ta_check('cancelar: estado Cancelado',
        ($cancelar['data']['ticket']['estado'] ?? null) === 'Cancelado');
    ta_check('cancelar: sin borrado físico', is_array(ticket_fetch($idA)));
    ta_check('cancelar: comentario opcional persistido',
        $commentCount($idA) === $comentariosAntesCancelar + 1);

    $ticketB = $crearTicket();
    $createdIds[] = $ticketB['id'];
    $idB = $ticketB['id'];
    $cancelarSinComentario = ta_post($base, '/api/ticket_cancel.php', [
        'ticket_id' => $idB,
    ], $adminSession);
    ta_check('cancelar sin comentario: status 200', $cancelarSinComentario['status'] === 200,
        (string) $cancelarSinComentario['status'] . ' ' . $cancelarSinComentario['body']);
    ta_check('cancelar sin comentario: Cancelado y sin comentario',
        ($cancelarSinComentario['data']['ticket']['estado'] ?? null) === 'Cancelado'
        && $commentCount($idB) === 0);
    $cancelarOtraVez = ta_post($base, '/api/ticket_cancel.php', [
        'ticket_id' => $idB,
    ], $adminSession);
    ta_check('cancelar dos veces → 409', $cancelarOtraVez['status'] === 409,
        (string) $cancelarOtraVez['status'] . ' ' . $cancelarOtraVez['body']);

    // 8) 404 / validaciones comunes.
    ta_check('cerrar inexistente → 404',
        ta_post($base, '/api/ticket_close.php', ['ticket_id' => 'T9999'], $adminSession)['status'] === 404);
    ta_check('comentar con ticket_id inválido → 422',
        ta_post($base, '/api/ticket_comment.php', [
            'ticket_id' => 'no-id',
            'comentario' => 'Texto válido.',
        ], $adminSession)['status'] === 422);
    ta_check('JSON inválido → 400',
        ta_request($base . '/api/ticket_comment.php', 'POST', null, $adminSession['cookie'], null)['status'] === 400);
} catch (Throwable $e) {
    ta_check('sin excepciones inesperadas', false, get_class($e) . ': ' . $e->getMessage());
} finally {
    // Limpieza total de lo creado por el test.
    $deleteComment = $pdo->prepare('DELETE FROM ticket_comentarios WHERE ticket_id = ?');
    $deleteHistory = $pdo->prepare('DELETE FROM historial_tickets WHERE ticket_id = ?');
    $deleteTicket = $pdo->prepare('DELETE FROM tickets WHERE id = ?');
    foreach ($createdIds as $idCreado) {
        $deleteComment->execute([$idCreado]);
        $deleteHistory->execute([$idCreado]);
        $deleteTicket->execute([$idCreado]);
    }
    $pdo->exec('UPDATE contador_tickets SET ultimo = 755 WHERE id = 1');
    $restore = $pdo->prepare('UPDATE clientes SET ultima_vez_usado = ? WHERE id = 1');
    $restore->execute([$ultimaOriginal]);
}

ta_check('limpieza: 755 tickets', $count('SELECT COUNT(*) FROM tickets') === 755);
ta_check('limpieza: contador 755', $count('SELECT ultimo FROM contador_tickets WHERE id = 1') === 755);
ta_check('limpieza: 749 Cerrado intactos', $countByState('Cerrado') === 749);
ta_check('limpieza: 0 Resuelto', $countByState('Resuelto') === 0);
ta_check('limpieza: sin comentarios residuales',
    $count('SELECT COUNT(*) FROM ticket_comentarios') === $initialComments);
$stmt = $pdo->prepare('SELECT ultima_vez_usado FROM clientes WHERE id = 1');
$stmt->execute();
ta_check('limpieza: ultima_vez_usado restaurado', (string) $stmt->fetchColumn() === $ultimaOriginal);

echo sprintf('Resumen: %d/%d verificaciones OK' . PHP_EOL, $passed, $passed + $failed);
exit($failed === 0 ? 0 : 1);
