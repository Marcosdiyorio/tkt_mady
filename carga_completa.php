<?php
/**
 * tkt Mady — Carga completa (WP-41).
 *
 * Alta y edición de tickets con los campos del esquema. Solo admin.
 * Modo crear: sin query string. Modo editar: ?id=T0753.
 */
declare(strict_types=1);

require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/catalogos.php';
require_once __DIR__ . '/inc/tickets.php';
require_once __DIR__ . '/inc/helpers.php';

$user = require_admin();

$pageTitle = 'Carga completa';
$activeNav = 'carga_completa';
$pageCss = ['assets/css/pages/carga-completa.css'];
$pageJs = ['assets/js/client-picker.js', 'assets/js/full-ticket.js'];

// --- Modo --------------------------------------------------------------------
$rawId = isset($_GET['id']) && is_scalar($_GET['id']) ? trim((string) $_GET['id']) : '';
$isEdit = $rawId !== '';
$ticket = null;

if ($isEdit) {
    $ticket = ticket_fetch($rawId);
    if ($ticket === null) {
        http_response_code(404);
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex, nofollow, noarchive">'
            . '<title>Ticket no encontrado · tkt Mady</title></head><body>'
            . '<main><h1>Ticket no encontrado</h1>'
            . '<p>No existe el ticket <b>' . e($rawId) . '</b>.</p>'
            . '<p><a href="dashboard.php">Volver al dashboard</a></p></main>'
            . '</body></html>';
        exit;
    }

    // El alta redirige al ticket recién creado; el aviso viaja como flash.
    if (isset($_GET['creado']) && (string) $_GET['creado'] === '1') {
        flash('ok', 'Ticket ' . $ticket['id'] . ' creado correctamente.');
    }
}

// --- Catálogos y valores por defecto -----------------------------------------
$catalogos = get_catalogos(true);
$clientes = $catalogos['clientes'];
$categorias = $catalogos['categorias'];
$subtipos = $catalogos['subtipos'];
$proveedores = $catalogos['proveedores'];
$canales = $catalogos['canales'];
$prioridades = $catalogos['prioridades'];
$estados = $catalogos['estados'];

$defaultCanal = (int) (catalog_id_by_name('canales', 'Web') ?? 0);
$defaultPrioridad = (int) (catalog_id_by_name('prioridades', 'Normal') ?? 0);
$defaultEstado = (int) (catalog_id_by_name('estados', 'Pendiente') ?? 0);

$hoy = date('Y-m-d');
$ahora = date('H:i');

$fechaValue = $isEdit ? (string) ($ticket['fecha'] ?? $hoy) : $hoy;
$horaValue = $isEdit ? substr((string) ($ticket['hora'] ?? $ahora), 0, 5) : $ahora;
$clienteId = $isEdit ? (int) ($ticket['cliente_id'] ?? 0) : 0;
$categoriaId = $isEdit ? (int) ($ticket['categoria_id'] ?? 0) : 0;
$subtipoId = $isEdit ? (int) ($ticket['subtipo_id'] ?? 0) : 0;
$proveedorId = $isEdit ? (int) ($ticket['proveedor_id'] ?? 0) : 0;
$canalId = $isEdit ? (int) ($ticket['canal_id'] ?? $defaultCanal) : $defaultCanal;
$prioridadId = $isEdit ? (int) ($ticket['prioridad_id'] ?? $defaultPrioridad) : $defaultPrioridad;
$estadoId = $isEdit ? (int) ($ticket['estado_id'] ?? $defaultEstado) : $defaultEstado;
$tituloValue = $isEdit ? (string) ($ticket['titulo'] ?? '') : '';
$detalleValue = $isEdit ? (string) ($ticket['detalle'] ?? '') : '';
$resolucionValue = $isEdit ? (string) ($ticket['fecha_resolucion'] ?? '') : '';

$tieneIa = $isEdit
    && (int) ($ticket['cargado_por_ia'] ?? 0) === 1
    && (($ticket['ia_confianza'] ?? null) !== null || ($ticket['ia_razon'] ?? null) !== null);

// --- Render de opciones (toda salida escapada) --------------------------------
$renderOptions = static function (array $rows, int $selected, string $placeholder): string {
    $html = '<option value="">' . e($placeholder) . '</option>';
    foreach ($rows as $row) {
        $id = (int) ($row['id'] ?? 0);
        $html .= '<option value="' . e($id) . '"' . ($id === $selected ? ' selected' : '') . '>'
            . e((string) ($row['nombre'] ?? '')) . '</option>';
    }
    return $html;
};

$renderEstadoOptions = static function (array $rows, int $selected): string {
    $html = '<option value="">— Seleccionar —</option>';
    foreach ($rows as $row) {
        $id = (int) ($row['id'] ?? 0);
        $esFinal = (int) ($row['es_final'] ?? 0);
        $html .= '<option value="' . e($id) . '" data-final="' . e($esFinal) . '"'
            . ($id === $selected ? ' selected' : '') . '>'
            . e((string) ($row['nombre'] ?? '')) . '</option>';
    }
    return $html;
};

require __DIR__ . '/inc/layout_header.php';
?>
<div class="toolbar">
  <div class="breadcrumb"><span class="crumb-main">Carga completa</span><span class="crumb-detail"><?= $isEdit ? 'Editar ' . e($ticket['id']) : 'Nuevo ticket' ?></span></div>
</div>

<form id="ticketForm" class="cc-form"
      data-modo="<?= e($isEdit ? 'editar' : 'crear') ?>"
      data-ticket-id="<?= e($isEdit ? $ticket['id'] : '') ?>"
      data-today="<?= e($hoy) ?>"
      data-now="<?= e($ahora) ?>"
      data-default-canal="<?= e($defaultCanal) ?>"
      data-default-prioridad="<?= e($defaultPrioridad) ?>"
      data-default-estado="<?= e($defaultEstado) ?>">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

  <div class="cc-form-error" id="ccFormError" role="alert" hidden></div>

  <section class="form-section" aria-labelledby="ccFechaTitle">
    <h3 id="ccFechaTitle">Fecha y hora</h3>
    <div class="form-grid">
      <div class="field">
        <label for="fecha">Fecha <span class="req">*</span></label>
        <input id="fecha" name="fecha" type="date" value="<?= e($fechaValue) ?>" required aria-describedby="err-fecha">
        <span class="error" id="err-fecha" hidden></span>
      </div>
      <div class="field">
        <label for="hora">Hora <span class="req">*</span></label>
        <input id="hora" name="hora" type="time" value="<?= e($horaValue) ?>" required aria-describedby="err-hora">
        <span class="error" id="err-hora" hidden></span>
      </div>
    </div>
  </section>

  <section class="form-section" aria-labelledby="ccClasificacionTitle">
    <h3 id="ccClasificacionTitle">Cliente y clasificación</h3>
    <div class="form-grid">
      <div class="field">
        <label for="cliente_id">Cliente <span class="req">*</span></label>
        <div class="cp cc-picker" id="cliente-picker">
          <select class="cp-native" aria-label="Cliente">
            <?= $renderOptions($clientes, $clienteId, 'Seleccionar cliente') ?>
          </select>
          <button type="button" class="btn cp-trigger" aria-label="Elegir cliente">
            <span class="cp-value"><?= $isEdit ? e($ticket['cliente'] ?? 'Seleccionar cliente') : 'Seleccionar cliente' ?></span>
            <span class="cp-caret" aria-hidden="true">▾</span>
          </button>
        </div>
        <input type="hidden" id="cliente_id" name="cliente_id" value="<?= e($clienteId ?: '') ?>" aria-describedby="err-cliente_id">
        <span class="error" id="err-cliente_id" hidden></span>
      </div>

      <div class="field">
        <label for="categoria_id">Categoría <span class="req">*</span></label>
        <select id="categoria_id" name="categoria_id" aria-describedby="err-categoria_id">
          <?= $renderOptions($categorias, $categoriaId, '— Seleccionar —') ?>
        </select>
        <span class="error" id="err-categoria_id" hidden></span>
      </div>

      <div class="field">
        <label for="subtipo_id">Subtipo</label>
        <select id="subtipo_id" name="subtipo_id" aria-describedby="err-subtipo_id">
          <option value="">— Opcional —</option>
<?php foreach ($subtipos as $row): ?>
<?php
    $sid = (int) ($row['id'] ?? 0);
    $scat = (int) ($row['categoria_id'] ?? 0);
    $selected = $sid === $subtipoId ? ' selected' : '';
?>
          <option value="<?= e($sid) ?>" data-categoria="<?= e($scat) ?>"<?= $selected ?>><?= e((string) ($row['nombre'] ?? '')) ?></option>
<?php endforeach; ?>
        </select>
        <span class="error" id="err-subtipo_id" hidden></span>
      </div>

      <div class="field">
        <label for="proveedor_id">Proveedor</label>
        <select id="proveedor_id" name="proveedor_id" aria-describedby="err-proveedor_id">
          <?= $renderOptions($proveedores, $proveedorId, '— Ninguno —') ?>
        </select>
        <span class="error" id="err-proveedor_id" hidden></span>
      </div>

      <div class="field">
        <label for="canal_id">Canal <span class="req">*</span></label>
        <select id="canal_id" name="canal_id" aria-describedby="err-canal_id">
          <?= $renderOptions($canales, $canalId, '— Seleccionar —') ?>
        </select>
        <span class="error" id="err-canal_id" hidden></span>
      </div>

      <div class="field">
        <label for="prioridad_id">Prioridad <span class="req">*</span></label>
        <select id="prioridad_id" name="prioridad_id" aria-describedby="err-prioridad_id">
          <?= $renderOptions($prioridades, $prioridadId, '— Seleccionar —') ?>
        </select>
        <span class="error" id="err-prioridad_id" hidden></span>
      </div>

      <div class="field">
        <label for="estado_id">Estado <span class="req">*</span></label>
        <select id="estado_id" name="estado_id" aria-describedby="err-estado_id">
          <?= $renderEstadoOptions($estados, $estadoId) ?>
        </select>
        <span class="error" id="err-estado_id" hidden></span>
      </div>
    </div>
  </section>

  <section class="form-section" aria-labelledby="ccDetalleTitle">
    <h3 id="ccDetalleTitle">Detalle</h3>
    <div class="form-grid">
      <div class="field full">
        <label for="titulo">Título <span class="req">*</span></label>
        <input id="titulo" name="titulo" type="text" maxlength="150" value="<?= e($tituloValue) ?>"
               placeholder="Ej: Entregar tóner — Cliente" required aria-describedby="err-titulo">
        <span class="error" id="err-titulo" hidden></span>
      </div>
      <div class="field full">
        <label for="detalle">Detalle</label>
        <textarea id="detalle" name="detalle" rows="5" placeholder="Lo que pidió o reportó el cliente…" aria-describedby="err-detalle"><?= e($detalleValue) ?></textarea>
        <span class="error" id="err-detalle" hidden></span>
      </div>
    </div>
  </section>

  <section class="form-section" aria-labelledby="ccResolucionTitle">
    <h3 id="ccResolucionTitle">Resolución</h3>
    <div class="form-grid">
      <div class="field">
        <label for="fecha_resolucion">Fecha de resolución</label>
        <input id="fecha_resolucion" name="fecha_resolucion" type="date" value="<?= e($resolucionValue) ?>"
               aria-describedby="err-fecha_resolucion help-resolucion">
        <span class="help" id="help-resolucion">Si el estado es final y queda vacía, se completa con hoy al guardar.</span>
        <span class="error" id="err-fecha_resolucion" hidden></span>
      </div>
    </div>
  </section>

<?php if ($tieneIa): ?>
  <section class="form-section cc-ai" aria-labelledby="ccIaTitle">
    <h3 id="ccIaTitle">Información de IA <span class="hint">Solo lectura</span></h3>
    <div class="form-grid">
<?php if (($ticket['ia_confianza'] ?? null) !== null): ?>
      <div class="field">
        <label>Confianza</label>
        <input type="text" value="<?= e($ticket['ia_confianza']) ?>" readonly tabindex="-1">
      </div>
<?php endif; ?>
<?php if (($ticket['ia_razon'] ?? null) !== null): ?>
      <div class="field full">
        <label>Razón</label>
        <textarea rows="3" readonly tabindex="-1"><?= e($ticket['ia_razon']) ?></textarea>
      </div>
<?php endif; ?>
    </div>
  </section>
<?php endif; ?>

  <div class="form-actions cc-actions">
    <a class="btn ghost" href="dashboard.php">Cancelar</a>
    <button type="submit" class="btn" data-accion="nuevo">Guardar y nuevo</button>
    <button type="submit" class="btn primary" data-accion="guardar">Guardar ticket</button>
  </div>
</form>

<?php
require __DIR__ . '/inc/layout_footer.php';
