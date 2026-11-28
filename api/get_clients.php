<?php
/**
 * GET /api/get_clients.php
 *
 * Devuelve clientes activos para el client picker (contrato § 4.2).
 *   ?recent=1  -> últimos 8 por ultima_vez_usado
 *   ?q=texto   -> búsqueda por nombre (máx. 100 caracteres)
 *   sin params -> todos los activos, alfabéticos (máx. 500)
 */

declare(strict_types=1);

require_once __DIR__ . '/../inc/auth.php';

require_login();

// Solo lectura: no se vuelve a escribir en $_SESSION, así que se libera el lock
// antes de la consulta para no bloquear otras pestañas del mismo usuario.
session_release();

$recent = isset($_GET['recent']) && is_scalar($_GET['recent'])
    && (string) $_GET['recent'] === '1';

$query = isset($_GET['q']) && is_scalar($_GET['q'])
    ? trim((string) $_GET['q'])
    : '';

$where = 'activo = 1';
$params = [];
$order = 'nombre ASC';
$limit = 500;

if ($recent) {
    $order = 'ultima_vez_usado DESC, nombre ASC';
    $limit = 8;
} elseif ($query !== '') {
    // El contrato limita el texto de búsqueda a 100 caracteres.
    $query = function_exists('mb_substr')
        ? mb_substr($query, 0, 100, 'UTF-8')
        : substr($query, 0, 100);
    $where .= ' AND nombre LIKE ?';
    $params[] = '%' . $query . '%';
    $limit = 50;
}

$sql = 'SELECT id, nombre, ultima_vez_usado FROM clientes WHERE ' . $where
    . ' ORDER BY ' . $order . ' LIMIT ' . $limit;

$stmt = db()->prepare($sql);
$stmt->execute($params);

$clientes = [];
foreach ($stmt->fetchAll() as $row) {
    $clientes[] = [
        'id' => (int) $row['id'],
        'nombre' => (string) $row['nombre'],
        'ultima_vez_usado' => (string) $row['ultima_vez_usado'],
    ];
}

json_response(['ok' => true, 'clientes' => $clientes]);
