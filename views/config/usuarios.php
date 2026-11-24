<?php
/**
 * WP-46 · Configuración → Usuarios + panel Sistema (sólo render).
 * Toda salida se escapa con e(). No se muestran hashes ni contraseñas.
 */

declare(strict_types=1);

if (!function_exists('csrf_field')) {
    require_once __DIR__ . '/../../inc/csrf.php';
}

$pageJs[] = 'assets/js/config-usuarios.js';

$data = isset($configData) && is_array($configData) ? $configData : [];
$usuarios = isset($data['usuarios']) && is_array($data['usuarios']) ? $data['usuarios'] : [];
$system = isset($data['system']) && is_array($data['system']) ? $data['system'] : [];
$currentUserId = (int) ($data['current_user_id'] ?? 0);

$badge = static function (string $label, string $kind = ''): string {
    $class = 'config-badge' . ($kind !== '' ? ' ' . e($kind) : '');

    return '<span class="' . $class . '">' . e($label) . '</span>';
};
?>
<section class="config-section users-section" aria-labelledby="usersTitle">
  <div class="users-section-head">
    <div>
      <h2 id="usersTitle">Usuarios</h2>
      <p class="lead">Altas, contraseñas y estado de acceso de los usuarios del sistema.</p>
    </div>
    <?= $badge(count($usuarios) . ' usuarios') ?>
  </div>

  <div class="config-table-wrap">
    <table class="config-table users-table">
      <thead>
        <tr>
          <th scope="col">ID</th>
          <th scope="col">Usuario</th>
          <th scope="col">Rol</th>
          <th scope="col">Estado</th>
          <th scope="col">Acciones</th>
        </tr>
      </thead>
      <tbody>
      <?php if ($usuarios === []): ?>
        <tr><td colspan="5" class="config-empty">No hay usuarios para mostrar.</td></tr>
      <?php else: ?>
        <?php foreach ($usuarios as $row): ?>
          <?php
          $uid = (int) ($row['id'] ?? 0);
          $uname = (string) ($row['username'] ?? '');
          $rol = (string) ($row['rol'] ?? '');
          $activo = (int) ($row['activo'] ?? 0) === 1;
          $isSelf = $uid === $currentUserId;
          $resetFormId = 'reset-form-' . $uid;
          $confirmText = $activo
              ? '¿Desactivar al usuario ' . $uname . '?'
              : '¿Activar al usuario ' . $uname . '?';
          ?>
          <tr>
            <td data-label="ID" class="users-id">#<?= e($uid) ?></td>
            <td data-label="Usuario">
              <strong><?= e($uname) ?></strong>
              <?php if ($isSelf): ?><?= $badge('Vos') ?><?php endif; ?>
            </td>
            <td data-label="Rol">
              <?= $badge($rol === 'admin' ? 'Administrador' : 'Visitante', $rol === 'admin' ? 'role-admin' : 'role-viewer') ?>
            </td>
            <td data-label="Estado">
              <?= $badge($activo ? 'Activo' : 'Inactivo', $activo ? 'on' : 'off') ?>
            </td>
            <td data-label="Acciones" class="cell-actions">
              <div class="actions">
                <button type="button" class="btn ghost btn-compact"
                        data-users-toggle="<?= e($resetFormId) ?>"
                        aria-controls="<?= e($resetFormId) ?>"
                        aria-expanded="false">Resetear clave</button>
                <form method="post" action="configuracion.php?tab=usuarios" class="config-inline-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="user_id" value="<?= e($uid) ?>">
                  <button type="submit" class="btn ghost btn-compact"
                          data-confirm="<?= e($confirmText) ?>"
                          <?php if ($isSelf && $activo): ?>disabled title="No podés desactivar tu propio usuario"<?php endif; ?>>
                    <?= $activo ? 'Desactivar' : 'Activar' ?>
                  </button>
                </form>
              </div>

              <form id="<?= e($resetFormId) ?>"
                    class="users-inline-form"
                    method="post"
                    action="configuracion.php?tab=usuarios"
                    aria-label="Restablecer contraseña de <?= e($uname) ?>"
                    hidden>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset">
                <input type="hidden" name="user_id" value="<?= e($uid) ?>">
                <div class="field">
                  <label for="reset-pass-<?= e($uid) ?>">Nueva contraseña para <?= e($uname) ?></label>
                  <input id="reset-pass-<?= e($uid) ?>" type="password" name="password"
                         minlength="8" required autocomplete="new-password"
                         placeholder="Mínimo 8 caracteres">
                </div>
                <div class="form-actions">
                  <button type="submit" class="btn primary">Guardar contraseña</button>
                  <button type="button" class="btn ghost" data-users-cancel>Cancelar</button>
                </div>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <p class="config-note">No se puede desactivar el propio usuario ni el último administrador activo.</p>
</section>

<section class="config-section" aria-labelledby="usersFormsTitle">
  <h2 id="usersFormsTitle">Altas y contraseñas</h2>
  <p class="lead">Crear usuarios o actualizar tu propia contraseña.</p>

  <div class="users-form-tabs" role="group" aria-label="Formularios de usuarios">
    <button type="button" class="btn primary" data-users-show="form-create" aria-pressed="true">Nuevo usuario</button>
    <button type="button" class="btn ghost" data-users-show="form-own" aria-pressed="false">Cambiar mi contraseña</button>
  </div>

  <div class="users-panel is-active" id="form-create" data-users-panel>
    <form method="post" action="configuracion.php?tab=usuarios" class="users-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="users-form-grid">
        <div class="field">
          <label for="create-username">Nombre de usuario</label>
          <input id="create-username" type="text" name="username"
                 minlength="3" maxlength="50" required autocomplete="off"
                 placeholder="Entre 3 y 50 caracteres">
        </div>
        <div class="field">
          <label for="create-rol">Rol</label>
          <select id="create-rol" name="rol" required>
            <option value="viewer">Visitante</option>
            <option value="admin">Administrador</option>
          </select>
        </div>
        <div class="field">
          <label for="create-password">Contraseña</label>
          <input id="create-password" type="password" name="password"
                 minlength="8" required autocomplete="new-password"
                 placeholder="Mínimo 8 caracteres">
        </div>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn primary">Crear usuario</button>
      </div>
    </form>
  </div>

  <div class="users-panel" id="form-own" data-users-panel hidden>
    <form method="post" action="configuracion.php?tab=usuarios" class="users-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="change_own">
      <div class="users-form-grid">
        <div class="field">
          <label for="own-current">Contraseña actual</label>
          <input id="own-current" type="password" name="current_password"
                 required autocomplete="current-password">
        </div>
        <div class="field">
          <label for="own-new">Nueva contraseña</label>
          <input id="own-new" type="password" name="new_password"
                 minlength="8" required autocomplete="new-password"
                 placeholder="Mínimo 8 caracteres">
        </div>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn primary">Cambiar mi contraseña</button>
      </div>
    </form>
  </div>
</section>

<section class="config-section system-section" aria-labelledby="systemTitle">
  <h2 id="systemTitle">Sistema</h2>
  <p class="lead">Información del entorno. Esta sección es de sólo lectura.</p>
  <dl class="system-grid">
    <dt>Versión de PHP</dt>
    <dd><?= e($system['php_version'] ?? 'No disponible') ?></dd>

    <dt>Versión de MariaDB</dt>
    <dd><?= e($system['db_version'] ?? 'No disponible') ?></dd>

    <?php foreach (($system['extensions'] ?? []) as $extensionName => $available): ?>
      <dt>Extensión <?= e($extensionName) ?></dt>
      <dd><?= $badge($available ? 'Disponible' : 'Faltante', $available ? 'on' : 'off') ?></dd>
    <?php endforeach; ?>

    <dt>Storage escribible</dt>
    <dd><?= $badge(!empty($system['storage_writable']) ? 'Sí' : 'No', !empty($system['storage_writable']) ? 'on' : 'off') ?></dd>

    <dt>Formato de exportación</dt>
    <dd><?= e($system['export_format'] ?? 'No disponible') ?></dd>

    <dt>Caché de modelos</dt>
    <dd>
      <?php if (!empty($system['models_cache_exists'])): ?>
        <?= $badge('Archivo presente', 'on') ?>
        <?php if (!empty($system['models_cache_fetched_at'])): ?>
          <span class="system-sub">Actualizado: <?= e($system['models_cache_fetched_at']) ?></span>
        <?php else: ?>
          <span class="system-sub">Sin fecha de actualización</span>
        <?php endif; ?>
      <?php else: ?>
        <?= $badge('Sin caché', 'off') ?>
        <span class="system-sub">Todavía no se consultaron modelos.</span>
      <?php endif; ?>
    </dd>

    <dt>Zona horaria</dt>
    <dd><?= e($system['timezone'] ?? 'No disponible') ?></dd>

    <dt>Entorno</dt>
    <dd><?= e($system['env'] ?? 'No disponible') ?></dd>
  </dl>
</section>
