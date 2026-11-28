<?php
/**
 * Configuración → Catálogos (WP-45): render.
 *
 * El router ya incluyó inc/config/catalogos.php, que whitelisteó el sub-tab,
 * ejecutó la acción POST (si la hubo) y dejó disponibles los helpers de lectura.
 * Toda salida se escapa con e(). Los formularios de edición se generan acá
 * (nunca con innerHTML en JS) y solo se muestran/ocultan desde config-catalogos.js.
 */

// Acceso directo al view (sin el router): nunca se renderiza ni se permite.
if (!function_exists('config_catalogos_current')) {
    http_response_code(403);
    exit;
}

$cat = config_catalogos_current();
$labels = config_catalogos_labels();
[$sectionLabel, $itemLabel] = $labels[$cat] ?? ['Clientes', 'cliente'];

/* Normal v3 (petróleo). Es el color con el que se crean prioridades/estados
   nuevos: el formulario lo envía y la acción lo guarda en color_hex. */
$defaultColor = '#1F6F5F';

$rows = config_catalogos_rows($cat);
$counts = config_catalogos_ticket_counts($cat);
$categorias = $cat === 'subtipos' ? config_catalogos_rows('categorias') : [];

$hasActivo = catalog_has_activo($cat);
$isSubtipos = $cat === 'subtipos';
$isColor = in_array($cat, ['prioridades', 'estados'], true);
// 3 fijas: Nombre, Tickets y Acciones. En estados, 3 propias: Orden, Final y Bloqueo.
$colSpan = 3 + ($isSubtipos ? 1 : 0) + ($isColor ? 1 : 0) + ($cat === 'estados' ? 3 : 0) + ($hasActivo ? 1 : 0);

$actionUrl = 'configuracion.php?tab=catalogos&cat=' . e($cat);
$pageJs[] = 'assets/js/config-catalogos.js';

/** Campos compartidos por el alta y la edición; $idPrefix evita ids duplicados. */
$renderCatalogFields = static function (array $row, string $idPrefix, bool $isEdit) use (
    $cat, $isSubtipos, $isColor, $categorias, $itemLabel, $defaultColor
): void {
    $nombre = (string) ($row['nombre'] ?? '');
    ?>
    <div class="field">
      <label for="<?= e($idPrefix) ?>-nombre">Nombre <span class="req">*</span></label>
      <input id="<?= e($idPrefix) ?>-nombre" name="nombre" type="text"
             maxlength="<?= e((string) config_catalogos_name_limit($cat)) ?>"
             value="<?= e($nombre) ?>" autocomplete="off" required>
    </div>

    <?php if ($isSubtipos): ?>
      <?php $selected = (int) ($row['categoria_id'] ?? 0); ?>
      <div class="field">
        <label for="<?= e($idPrefix) ?>-categoria">Categoría <span class="req">*</span></label>
        <select id="<?= e($idPrefix) ?>-categoria" name="categoria_id" required>
          <option value="">Seleccioná una categoría</option>
          <?php foreach ($categorias as $categoria): ?>
            <?php
            $categoriaId = (int) $categoria['id'];
            if (!$isEdit && (int) ($categoria['activo'] ?? 0) !== 1) {
                continue;
            }
            $labelCategoria = (string) $categoria['nombre']
                . ((int) ($categoria['activo'] ?? 0) !== 1 ? ' (inactiva)' : '');
            ?>
            <option value="<?= e($categoriaId) ?>"<?= $categoriaId === $selected ? ' selected' : '' ?>>
              <?= e($labelCategoria) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>

    <?php if ($isColor): ?>
      <?php $color = config_catalogos_safe_color($row['color_hex'] ?? $defaultColor); ?>
      <div class="field">
        <label for="<?= e($idPrefix) ?>-color">Color</label>
        <div class="cat-color-field">
          <input id="<?= e($idPrefix) ?>-color" name="color_hex" type="color"
                 value="<?= e($color) ?>" aria-label="Color de <?= e($itemLabel) ?>">
          <span class="cat-color-code"><?= e($color) ?></span>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($cat === 'estados'): ?>
      <?php
      $orden = $isEdit ? (int) ($row['orden'] ?? 50) : '';
      if (is_int($orden) && $orden < 1) {
          $orden = 50;
      }
      $esFinal = (int) ($row['es_final'] ?? 0) === 1;
      $bloqueaEdicion = (int) ($row['bloquea_edicion'] ?? 0) === 1;
      ?>
      <div class="field">
        <label for="<?= e($idPrefix) ?>-orden">Orden <span class="req">*</span></label>
        <input id="<?= e($idPrefix) ?>-orden" name="orden" type="number"
               min="1" max="255" step="1" inputmode="numeric"
               value="<?= e((string) $orden) ?>" required>
      </div>
      <div class="field cat-check-field">
        <label class="cat-check" for="<?= e($idPrefix) ?>-final">
          <input type="hidden" name="es_final" value="0">
          <input id="<?= e($idPrefix) ?>-final" type="checkbox" name="es_final" value="1"<?= $esFinal ? ' checked' : '' ?>>
          <span>Es estado final</span>
        </label>
      </div>
      <div class="field cat-check-field">
        <label class="cat-check" for="<?= e($idPrefix) ?>-bloquea">
          <input type="hidden" name="bloquea_edicion" value="0">
          <input id="<?= e($idPrefix) ?>-bloquea" type="checkbox" name="bloquea_edicion" value="1"<?= $bloqueaEdicion ? ' checked' : '' ?>>
          <span>Bloquea edición</span>
        </label>
      </div>
    <?php endif; ?>
    <?php
};
?>
<nav class="cat-subtabs" aria-label="Catálogos">
<?php foreach ($labels as $key => $label): ?>
  <a href="configuracion.php?tab=catalogos&amp;cat=<?= e($key) ?>"<?= $cat === $key ? ' class="active" aria-current="page"' : '' ?>><?= e($label[0]) ?></a>
<?php endforeach; ?>
</nav>

<section class="config-section cat-create">
  <h2>Agregar <?= e($itemLabel) ?></h2>
  <p class="lead">Completá los datos y guardá para sumar un registro al catálogo.</p>
  <form class="cat-form" method="post" action="<?= e($actionUrl) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="cat" value="<?= e($cat) ?>">
    <input type="hidden" name="op" value="create">
    <?php $renderCatalogFields([], 'new', false); ?>
    <div class="cat-form-actions">
      <button class="btn primary" type="submit">Agregar <?= e($itemLabel) ?></button>
    </div>
  </form>
</section>

<section class="config-section cat-list">
  <div class="card-head">
    <h2><?= e($sectionLabel) ?></h2>
    <span class="muted"><?= e(count($rows)) ?> registro(s)</span>
  </div>

  <div class="config-table-wrap">
    <table class="config-table cat-table">
      <thead>
        <tr>
          <th>Nombre</th>
          <?php if ($isSubtipos): ?><th>Categoría</th><?php endif; ?>
          <?php if ($isColor): ?><th>Color</th><?php endif; ?>
          <?php if ($cat === 'estados'): ?><th>Orden</th><th>Final</th><th>Bloqueo</th><?php endif; ?>
          <?php if ($hasActivo): ?><th>Estado</th><?php endif; ?>
          <th>Tickets</th>
          <th>Acciones</th>
        </tr>
      </thead>
      <tbody>
      <?php if ($rows === []): ?>
        <tr class="cat-empty-row">
          <td colspan="<?= e($colSpan) ?>">No hay registros. Usá el formulario de alta para crear el primero.</td>
        </tr>
      <?php endif; ?>

      <?php foreach ($rows as $row): ?>
        <?php
        $id = (int) $row['id'];
        $nombre = (string) $row['nombre'];
        $used = $counts[$id] ?? 0;
        $activo = (int) ($row['activo'] ?? 0) === 1;
        $editTarget = 'cat-edit-' . $id;
        $confirm = '¿Desactivar «' . $nombre . '»?'
            . ($used > 0
                ? ' Tiene ' . $used . ' ticket(es) asociados; los tickets se conservan.'
                : ' Podrás activarlo de nuevo cuando quieras.');
        ?>
        <tr>
          <td data-label="Nombre"><strong><?= e($nombre) ?></strong></td>

          <?php if ($isSubtipos): ?>
            <td data-label="Categoría"><?= e((string) ($row['categoria_nombre'] ?? '')) ?></td>
          <?php endif; ?>

          <?php if ($isColor): ?>
            <?php $color = config_catalogos_safe_color($row['color_hex'] ?? $defaultColor); ?>
            <td data-label="Color">
              <span class="cat-color-dot" style="background-color: <?= e($color) ?>"></span>
              <span class="cat-color-code"><?= e($color) ?></span>
            </td>
          <?php endif; ?>

          <?php if ($cat === 'estados'): ?>
            <td data-label="Orden"><span class="cat-usage"><?= e((string) (int) ($row['orden'] ?? 0)) ?></span></td>
            <?php $esFinal = (int) ($row['es_final'] ?? 0) === 1; ?>
            <td data-label="Final"><span class="config-badge <?= $esFinal ? 'on' : 'off' ?>"><?= $esFinal ? 'Sí' : 'No' ?></span></td>
            <?php $bloqueaEdicion = (int) ($row['bloquea_edicion'] ?? 0) === 1; ?>
            <td data-label="Bloqueo"><span class="config-badge <?= $bloqueaEdicion ? 'on' : 'off' ?>"><?= $bloqueaEdicion ? 'Sí' : 'No' ?></span></td>
          <?php endif; ?>

          <?php if ($hasActivo): ?>
            <td data-label="Estado">
              <span class="config-badge <?= $activo ? 'on' : 'off' ?>"><?= $activo ? 'Activo' : 'Inactivo' ?></span>
            </td>
          <?php endif; ?>

          <td data-label="Tickets"><span class="cat-usage"><?= e($used) ?></span></td>

          <td data-label="Acciones">
            <div class="actions">
              <button type="button" class="btn" data-edit-toggle="<?= e($editTarget) ?>"
                      aria-controls="<?= e($editTarget) ?>" aria-expanded="false">Editar</button>

              <?php if ($hasActivo): ?>
                <form class="config-inline-form cat-inline" method="post" action="<?= e($actionUrl) ?>"<?= $activo ? ' data-confirm="' . e($confirm) . '"' : '' ?>>
                  <?= csrf_field() ?>
                  <input type="hidden" name="cat" value="<?= e($cat) ?>">
                  <input type="hidden" name="op" value="<?= $activo ? 'deactivate' : 'activate' ?>">
                  <input type="hidden" name="id" value="<?= e($id) ?>">
                  <button class="btn" type="submit"><?= $activo ? 'Desactivar' : 'Activar' ?></button>
                </form>
              <?php endif; ?>

              <button type="button" class="btn" disabled
                      title="Los catálogos no se eliminan físicamente; se desactivan."
                      aria-label="Eliminar no disponible: no hay borrado físico">Eliminar</button>
            </div>
          </td>
        </tr>

        <tr class="cat-edit-row" id="<?= e($editTarget) ?>" hidden>
          <td colspan="<?= e($colSpan) ?>">
            <form class="cat-form cat-form-edit" method="post" action="<?= e($actionUrl) ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="cat" value="<?= e($cat) ?>">
              <input type="hidden" name="op" value="edit">
              <input type="hidden" name="id" value="<?= e($id) ?>">
              <?php $renderCatalogFields($row, 'edit-' . $id, true); ?>
              <div class="cat-form-actions">
                <button class="btn" type="button" data-edit-close>Cancelar</button>
                <button class="btn primary" type="submit">Guardar cambios</button>
              </div>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <p class="config-note cat-note">
    La columna <b>Tickets</b> indica cuántos tickets usan cada fila.
    <?php if ($hasActivo): ?>
      No hay borrado físico: las filas usadas solo se desactivan y pueden activarse de nuevo.
    <?php else: ?>
      Prioridades y estados no se eliminan: si hay tickets que los usan, la fila se conserva.
    <?php endif; ?>
  </p>
</section>
