<?php
/**
 * WP-46 · Configuración → Usuarios (acciones).
 *
 * Se incluye desde configuracion.php ANTES del layout: maneja los POST con
 * CSRF y PRG y no imprime absolutamente nada. La vista consume $configData.
 * El guard de rol ya lo hace el router; se repite para defensa en profundidad.
 */

declare(strict_types=1);

$user = require_admin();
$currentUserId = (int) ($user['id'] ?? 0);
$usersRedirect = 'configuracion.php?tab=usuarios';

/**
 * Datos para la vista: listado de usuarios (nunca hashes) y panel Sistema.
 * Los errores de lectura no rompen la página: se muestran como "No disponible".
 */
$buildConfigData = static function (int $viewerId): array {
    $usuarios = [];
    try {
        $stmt = db()->prepare('SELECT id, username, rol, activo FROM usuarios ORDER BY rol ASC, username ASC');
        $stmt->execute();
        $rows = $stmt->fetchAll();
        if (is_array($rows)) {
            $usuarios = $rows;
        }
    } catch (Throwable $e) {
        $usuarios = [];
    }

    $dbVersion = 'No disponible';
    try {
        $version = db()->query('SELECT VERSION()')->fetchColumn();
        if (is_string($version) && $version !== '') {
            $dbVersion = $version;
        }
    } catch (Throwable $e) {
        // Panel de sólo lectura: no exponemos el motivo de la falla.
    }

    $extensions = [];
    foreach (['pdo_mysql', 'curl', 'mbstring', 'zip'] as $extension) {
        $extensions[$extension] = extension_loaded($extension);
    }

    $storageDir = dirname(__DIR__, 2) . '/storage';
    $cacheFile = $storageDir . '/cache/groq_models.json';
    $cacheExists = false;
    $cacheFetchedAt = null;
    if (is_file($cacheFile) && is_readable($cacheFile)) {
        $raw = @file_get_contents($cacheFile);
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $cacheExists = true;
                $fetchedAt = $decoded['fetched_at'] ?? null;
                $cacheFetchedAt = is_string($fetchedAt) && $fetchedAt !== '' ? $fetchedAt : null;
            }
        }
    }

    return [
        'usuarios' => $usuarios,
        'current_user_id' => $viewerId,
        'system' => [
            'php_version' => PHP_VERSION,
            'db_version' => $dbVersion,
            'extensions' => $extensions,
            'storage_writable' => is_writable($storageDir),
            'export_format' => class_exists('ZipArchive') ? 'XLSX (.xlsx)' : 'CSV (.csv)',
            'models_cache_exists' => $cacheExists,
            'models_cache_fetched_at' => $cacheFetchedAt,
            'timezone' => date_default_timezone_get(),
            'env' => (string) config('app.env', 'desconocido'),
        ],
    ];
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_require();

    $action = isset($_POST['action']) && is_string($_POST['action']) ? trim($_POST['action']) : '';

    try {
        switch ($action) {
            case 'create':
                $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
                $rol = isset($_POST['rol']) && is_string($_POST['rol']) ? trim($_POST['rol']) : '';
                $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
                $usernameLength = mb_strlen($username, 'UTF-8');

                if ($usernameLength < 3 || $usernameLength > 50) {
                    flash('error', 'El nombre de usuario debe tener entre 3 y 50 caracteres.');
                    break;
                }
                if (!in_array($rol, ['admin', 'viewer'], true)) {
                    flash('error', 'Seleccioná un rol válido.');
                    break;
                }
                if (strlen($password) < 8) {
                    flash('error', 'La contraseña debe tener al menos 8 caracteres.');
                    break;
                }

                $check = db()->prepare('SELECT COUNT(*) FROM usuarios WHERE username = ?');
                $check->execute([$username]);
                if ((int) $check->fetchColumn() > 0) {
                    flash('error', 'Ese nombre de usuario ya está en uso.');
                    break;
                }

                $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                if (!is_string($hash)) {
                    flash('error', 'No se pudo generar la contraseña. Intentá nuevamente.');
                    break;
                }

                $insert = db()->prepare('INSERT INTO usuarios (username, password_hash, rol, activo) VALUES (?, ?, ?, 1)');
                $insert->execute([$username, $hash, $rol]);
                flash('ok', 'Usuario «' . $username . '» creado correctamente.');
                break;

            case 'reset':
                $userId = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
                $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

                if ($userId <= 0) {
                    flash('error', 'Usuario inválido.');
                    break;
                }
                if (strlen($password) < 8) {
                    flash('error', 'La contraseña debe tener al menos 8 caracteres.');
                    break;
                }

                $find = db()->prepare('SELECT id, username FROM usuarios WHERE id = ? LIMIT 1');
                $find->execute([$userId]);
                $target = $find->fetch();
                if (!is_array($target)) {
                    flash('error', 'No se encontró el usuario.');
                    break;
                }

                $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                if (!is_string($hash)) {
                    flash('error', 'No se pudo generar la contraseña. Intentá nuevamente.');
                    break;
                }

                $update = db()->prepare('UPDATE usuarios SET password_hash = ? WHERE id = ?');
                $update->execute([$hash, $userId]);
                flash('ok', 'Contraseña de «' . (string) $target['username'] . '» actualizada.');
                break;

            case 'toggle':
                $userId = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
                if ($userId <= 0) {
                    flash('error', 'Usuario inválido.');
                    break;
                }

                $find = db()->prepare('SELECT id, username, rol, activo FROM usuarios WHERE id = ? LIMIT 1');
                $find->execute([$userId]);
                $target = $find->fetch();
                if (!is_array($target)) {
                    flash('error', 'No se encontró el usuario.');
                    break;
                }

                $newActivo = (int) ($target['activo'] ?? 0) === 1 ? 0 : 1;
                $targetName = (string) ($target['username'] ?? '');

                if ($newActivo === 0) {
                    if ($userId === $currentUserId) {
                        flash('error', 'No podés desactivar tu propio usuario.');
                        break;
                    }
                    if (($target['rol'] ?? '') === 'admin') {
                        $count = db()->query("SELECT COUNT(*) FROM usuarios WHERE rol = 'admin' AND activo = 1");
                        if ((int) $count->fetchColumn() <= 1) {
                            flash('error', 'No se puede desactivar el último administrador activo.');
                            break;
                        }
                    }
                }

                $update = db()->prepare('UPDATE usuarios SET activo = ? WHERE id = ?');
                $update->execute([$newActivo, $userId]);
                flash('ok', $newActivo === 1
                    ? 'Usuario «' . $targetName . '» activado.'
                    : 'Usuario «' . $targetName . '» desactivado.');
                break;

            case 'change_own':
                $currentPassword = isset($_POST['current_password']) && is_string($_POST['current_password'])
                    ? $_POST['current_password'] : '';
                $newPassword = isset($_POST['new_password']) && is_string($_POST['new_password'])
                    ? $_POST['new_password'] : '';

                if ($currentPassword === '' || $newPassword === '') {
                    flash('error', 'Completá tu contraseña actual y la nueva.');
                    break;
                }
                if (strlen($newPassword) < 8) {
                    flash('error', 'La nueva contraseña debe tener al menos 8 caracteres.');
                    break;
                }

                $find = db()->prepare('SELECT password_hash FROM usuarios WHERE id = ? LIMIT 1');
                $find->execute([$currentUserId]);
                $storedHash = $find->fetchColumn();
                if (!is_string($storedHash) || !password_verify($currentPassword, $storedHash)) {
                    flash('error', 'La contraseña actual es incorrecta.');
                    break;
                }

                $hash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
                if (!is_string($hash)) {
                    flash('error', 'No se pudo generar la contraseña. Intentá nuevamente.');
                    break;
                }

                $update = db()->prepare('UPDATE usuarios SET password_hash = ? WHERE id = ?');
                $update->execute([$hash, $currentUserId]);
                flash('ok', 'Tu contraseña se cambió correctamente.');
                break;

            default:
                flash('error', 'Acción no reconocida.');
                break;
        }
    } catch (Throwable $e) {
        flash('error', 'No se pudo completar la operación. Intentá nuevamente.');
    }

    redirect($usersRedirect);
}

$configData = $buildConfigData($currentUserId);
