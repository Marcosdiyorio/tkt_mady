<?php
/**
 * Modal de filtros del dashboard v3 (WP-82).
 *
 * Estado esperado en el scope (lo aporta dashboard.php):
 * - array  $filters    filtros ya sanitizados del request.
 * - string $periodo    preset activo: 7|30|90|ano|todo|custom.
 * - array  $catalogos  clientes, categorias, prioridades y estados.
 *
 * No imprime nada hasta ser incluido desde el dashboard y no ejecuta acciones.
 */

declare(strict_types=1);

$opcionesPeriodo = [
    '7' => 'Últimos 7 días',
    '30' => 'Últimos 30 días',
    '90' => 'Últimos 90 días',
    'ano' => 'Este año',
    'todo' => 'Todo el histórico',
    'custom' => 'Personalizado',
];
$esCustom = $periodo === 'custom';
$porDefecto = $defaultRange ?? dashboard_default_period();
$desdeValor = (string) ($filters['desde'] ?? '');
$hastaValor = (string) ($filters['hasta'] ?? '');
?>
<div class="modal dash-filter-modal" id="dashboardFilterModal" hidden
     role="dialog" aria-modal="true" aria-labelledby="dashFilterTitle">
  <div class="modal-backdrop" data-dash-filter-close></div>
  <div class="modal-panel dash-filter-panel">
    <div class="modal-head">
      <h2 id="dashFilterTitle">Personalizar el período</h2>
      <button class="icon-btn dash-filter-close" type="button" data-dash-filter-close aria-label="Cerrar filtros">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"></path></svg>
      </button>
    </div>

    <form class="dash-filter-form" id="dashboardFilterForm" method="get" action="dashboard.php">
      <fieldset class="dash-presets">
        <legend>Período</legend>
        <div class="preset-options">
<?php foreach ($opcionesPeriodo as $valor => $texto): ?>
<?php $valor = (string) $valor; ?>
          <label class="preset-option">
            <input type="radio" name="periodo" value="<?= e($valor) ?>"<?= $periodo === $valor ? ' checked' : '' ?>>
            <span><?= e($texto) ?></span>
          </label>
<?php endforeach; ?>
        </div>
      </fieldset>

      <div class="dash-custom-range" id="dashCustomRange"<?= $esCustom ? '' : ' hidden' ?>
           data-default-desde="<?= e((string) $porDefecto['desde']) ?>"
           data-default-hasta="<?= e((string) $porDefecto['hasta']) ?>">
        <div class="field">
          <label for="dashDesde">Desde</label>
          <input type="date" id="dashDesde" name="desde" value="<?= e($desdeValor) ?>"<?= $esCustom ? '' : ' disabled' ?>>
        </div>
        <div class="field">
          <label for="dashHasta">Hasta</label>
          <input type="date" id="dashHasta" name="hasta" value="<?= e($hastaValor) ?>"<?= $esCustom ? '' : ' disabled' ?>>
        </div>
      </div>

      <div class="dash-filter-fields">
        <div class="field">
          <label for="dashCliente">Cliente</label>
          <select id="dashCliente" name="cliente_id">
            <option value="">Todos</option>
<?php foreach ($catalogos['clientes'] as $cliente): ?>
            <option value="<?= (int) $cliente['id'] ?>"<?= (int) ($filters['cliente_id'] ?? 0) === (int) $cliente['id'] ? ' selected' : '' ?>><?= e((string) $cliente['nombre']) ?></option>
<?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="dashCategoria">Categoría</label>
          <select id="dashCategoria" name="categoria_id">
            <option value="">Todas</option>
<?php foreach ($catalogos['categorias'] as $categoria): ?>
            <option value="<?= (int) $categoria['id'] ?>"<?= (int) ($filters['categoria_id'] ?? 0) === (int) $categoria['id'] ? ' selected' : '' ?>><?= e((string) $categoria['nombre']) ?></option>
<?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="dashPrioridad">Prioridad</label>
          <select id="dashPrioridad" name="prioridad_id">
            <option value="">Todas</option>
<?php foreach ($catalogos['prioridades'] as $prioridad): ?>
            <option value="<?= (int) $prioridad['id'] ?>"<?= (int) ($filters['prioridad_id'] ?? 0) === (int) $prioridad['id'] ? ' selected' : '' ?>><?= e((string) $prioridad['nombre']) ?></option>
<?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="dashEstado">Estado</label>
          <select id="dashEstado" name="estado_id">
            <option value="">Todos</option>
<?php foreach ($catalogos['estados'] as $estado): ?>
<?php if ((string) ($estado['nombre'] ?? '') === 'Cancelado') { continue; } ?>
            <option value="<?= (int) $estado['id'] ?>"<?= (int) ($filters['estado_id'] ?? 0) === (int) $estado['id'] ? ' selected' : '' ?>><?= e((string) $estado['nombre']) ?></option>
<?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="dash-filter-actions">
        <a class="btn ghost" href="dashboard.php">Limpiar</a>
        <button class="btn primary" type="submit">Aplicar</button>
      </div>
    </form>
  </div>
</div>
