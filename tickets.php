<?php
/**
 * tkt Mady — listado de tickets (WP-72, v3 en WP-83).
 * Contrato: docs/contratos.md § 12.4 y § 13.5 (lista, filtros, tabs y orden).
 *
 * Acceso: cualquier usuario autenticado (admin y viewer). El ABM completes
 * el modal de WP-74; acá solo se deja el contenedor y se carga su JS/CSS.
 */

declare(strict_types=1);

require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/catalogos.php';
require_once __DIR__ . '/inc/ticket_filters.php';

if (!function_exists('tickets_url_params')) {
    /** Parámetros actuales (filtros + tab) para links internos y de export. */
    function tickets_url_params(array $filters, array $overrides = [], bool $withPage = true): string
    {
        $params = [
            'q' => $filters['q'] ?? null,
            'year' => $filters['year'] ?? null,
            'desde' => $filters['desde'] ?? null,
            'hasta' => $filters['hasta'] ?? null,
            'cliente_id' => $filters['cliente_id'] ?? null,
            'categoria_id' => $filters['categoria_id'] ?? null,
            'prioridad_id' => $filters['prioridad_id'] ?? null,
            'estado_id' => $filters['estado_id'] ?? null,
            'tab' => $filters['tab'] ?? 'todos',
        ];
        if ($withPage) {
            $params['page'] = $filters['page'] ?? 1;
        }
        foreach ($overrides as $key => $value) {
            $params[$key] = $value;
        }
        $params = array_filter($params, static fn($v): bool => $v !== null && $v !== '');

        return http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }
}

if (!function_exists('tickets_href')) {
    function tickets_href(array $filters, array $overrides = [], string $base = 'tickets.php'): string
    {
        $query = tickets_url_params($filters, $overrides);
        return $base . ($query !== '' ? '?' . $query : '');
    }
}

if (!function_exists('tickets_fecha')) {
    /** ISO Y-m-d a d/m/Y; con hora agrega HH:MM. Guion si no hay fecha. */
    function tickets_fecha(?string $iso, string $hora = ''): string
    {
        $value = $iso === null ? '' : trim($iso);
        if ($value === '' || preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $value, $m) !== 1) {
            return '—';
        }
        $texto = $m[3] . '/' . $m[2] . '/' . $m[1];
        $hhmm = trim($hora) === '' ? '' : substr(trim($hora), 0, 5);

        return $hhmm === '' ? $texto : $texto . ' ' . $hhmm;
    }
}

if (!function_exists('tickets_pill_style')) {
    /** Pill con color_hex de la DB y texto con contraste suficiente. */
    function tickets_pill_style(?string $hex): string
    {
        $color = $hex === null ? null : strtolower(trim($hex));
        if ($color === null || preg_match('/^#[0-9a-f]{6}$/', $color) !== 1) {
            return '';
        }
        // Pill tintado: el color de la DB se usa como acento, no como fondo
        // sólido, para mantener contraste AA en claro y oscuro.
        return 'background:color-mix(in srgb, ' . $color . ' 16%, var(--card));'
            . 'color:var(--ink);'
            . 'border-color:color-mix(in srgb, ' . $color . ' 45%, var(--line));';
    }
}

$user = require_login();
$isAdmin = (($user['rol'] ?? '') === 'admin');
$filters = ticket_filters_from_request();

// En Tickets, el tab por defecto es Reciente (últimos 30 días). El Dashboard
// y el export siguen usando el default histórico de ticket_filters.
$tabRequested = isset($_GET['tab']) && is_scalar($_GET['tab'])
    ? trim((string) $_GET['tab'])
    : '';
if ($tabRequested === '') {
    $filters['tab'] = 'recientes';
}

// Tabs de la lista. "pendientes" es alias de "abiertos" (contrato § 12.4).
$tabs = [
    'abiertos' => 'Abiertos',
    'resueltos' => 'Resueltos',
    'cerrados' => 'Cerrados',
    'recientes' => 'Reciente',
    'todos' => 'Todos',
];
$activeTab = (string) ($filters['tab'] ?? 'recientes');
if ($activeTab === 'pendientes') {
    $activeTab = 'abiertos';
}
if (!isset($tabs[$activeTab])) {
    $activeTab = 'recientes';
}

// Cancelado es borrado lógico: solo el admin en Todos lo incluye (§ 15).
if ($isAdmin && $activeTab === 'todos') {
    $filters['incluir_cancelados'] = true;
} else {
    unset($filters['incluir_cancelados']);
}

$perPage = 25;
$total = ticket_count($filters);
// Pendientes (abiertos) con los filtros actuales, sin atarse al tab elegido:
// así “Cerrados” no muestra siempre 0 y el número sigue cambiando por filtro.
$openFilters = $filters;
unset($openFilters['incluir_cancelados']);
$openFilters['tab'] = 'abiertos';
$openFilters['page'] = 1;
$openCount = ticket_count($openFilters);
$openLabel = $openCount === 1
    ? '1 pendiente (abierto)'
    : number_format($openCount, 0, ',', '.') . ' pendientes (abiertos)';
$activeFilterKeys = ['q', 'year', 'desde', 'hasta', 'cliente_id', 'categoria_id', 'prioridad_id', 'estado_id'];
$hasActiveFilters = false;
foreach ($activeFilterKeys as $filterKey) {
    if (($filters[$filterKey] ?? null) !== null && $filters[$filterKey] !== '') {
        $hasActiveFilters = true;
        break;
    }
}
$pageCount = max(1, (int) ceil($total / $perPage));
$page = max(1, min((int) ($filters['page'] ?? 1), $pageCount));
$offset = ($page - 1) * $perPage;
$tickets = ticket_fetch_list($filters, $perPage, $offset);
$desde = $total > 0 ? $offset + 1 : 0;
$hasta = min($total, $offset + count($tickets));

$anios = array_values(array_map(
    'intval',
    db()->query(
        'SELECT DISTINCT YEAR(t.fecha) AS anio FROM tickets t '
        . 'JOIN estados e ON e.id = t.estado_id '
        . "WHERE e.nombre <> 'Cancelado' ORDER BY anio DESC"
    )->fetchAll(PDO::FETCH_COLUMN)
));
$clientes = catalogos_clientes_para_filtros();
$categorias = get_catalogo('categorias', true);
$prioridades = get_catalogo('prioridades', true);
// Cancelado no se ofrece como filtro de Estado (ni admin ni viewer, § 15).
$estados = array_values(array_filter(
    get_catalogo('estados', true),
    static fn(array $estado): bool => ($estado['nombre'] ?? '') !== 'Cancelado'
));

$exportQuery = tickets_url_params($filters, [], false);
$exportUrl = 'export.php' . ($exportQuery !== '' ? '?' . $exportQuery : '');

$pageTitle = 'Tickets';
$activeNav = 'tickets';
$pageCss = ['assets/css/pages/tickets.css', 'assets/css/pages/ticket-modal.css'];
$pageJs = ['assets/js/tickets-list.js', 'assets/js/ticket-modal.js'];

require __DIR__ . '/inc/layout_header.php';
?>
<div class="tickets-page">

  <div class="tickets-toolbar">
    <nav class="tickets-tabs seg" aria-label="Vista de tickets">
<?php foreach ($tabs as $key => $label): ?>
      <a class="<?= $activeTab === $key ? 'active' : '' ?>"<?= $activeTab === $key ? ' aria-current="page"' : '' ?>
         href="<?= e(tickets_href($filters, ['tab' => $key, 'page' => 1])) ?>"><?= e($label) ?></a>
<?php endforeach; ?>
    </nav>
    <div class="tickets-toolbar-actions">
      <button type="button" class="btn<?= $hasActiveFilters ? ' is-active' : '' ?>" id="ticketsFiltersOpen"
              aria-haspopup="dialog" aria-controls="ticketsFiltersModal">Personalizar</button>
      <a class="btn primary" id="ticketsExport" href="<?= e($exportUrl) ?>">Exportar</a>
    </div>
  </div>

  <div class="modal" id="ticketsFiltersModal" hidden>
    <div class="modal-backdrop" data-filters-close></div>
    <div class="modal-panel tickets-filters-panel" role="dialog" aria-modal="true" aria-labelledby="ticketsFiltersTitle">
      <div class="modal-head">
        <h2 id="ticketsFiltersTitle">Personalizar filtros</h2>
        <button type="button" class="icon-btn" data-filters-close aria-label="Cerrar filtros">×</button>
      </div>
      <form class="filters tickets-filters-form" id="ticketsFilters" method="get" action="tickets.php">
        <input type="hidden" name="tab" value="<?= e($activeTab) ?>">
        <div class="field tickets-search">
          <label for="tq">Buscar</label>
          <input type="search" id="tq" name="q" value="<?= e($filters['q'] ?? '') ?>"
                 maxlength="100" placeholder="ID, título, detalle o cliente" autocomplete="off">
        </div>
        <div class="field year">
          <label for="tYear">Año</label>
          <select id="tYear" name="year">
            <option value="">Todos</option>
<?php foreach ($anios as $anio): ?>
            <option value="<?= (int) $anio ?>"<?= $filters['year'] === $anio ? ' selected' : '' ?>><?= (int) $anio ?></option>
<?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="tDesde">Desde</label>
          <input type="date" id="tDesde" name="desde" value="<?= e($filters['desde'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="tHasta">Hasta</label>
          <input type="date" id="tHasta" name="hasta" value="<?= e($filters['hasta'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="tCliente">Cliente</label>
          <select id="tCliente" name="cliente_id">
            <option value="">Todos</option>
<?php foreach ($clientes as $cliente): ?>
            <option value="<?= (int) $cliente['id'] ?>"<?= $filters['cliente_id'] === (int) $cliente['id'] ? ' selected' : '' ?>><?= e($cliente['nombre']) ?></option>
<?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="tCategoria">Categoría</label>
          <select id="tCategoria" name="categoria_id">
            <option value="">Todas</option>
<?php foreach ($categorias as $categoria): ?>
            <option value="<?= (int) $categoria['id'] ?>"<?= $filters['categoria_id'] === (int) $categoria['id'] ? ' selected' : '' ?>><?= e($categoria['nombre']) ?></option>
<?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="tPrioridad">Prioridad</label>
          <select id="tPrioridad" name="prioridad_id">
            <option value="">Todas</option>
<?php foreach ($prioridades as $prioridad): ?>
            <option value="<?= (int) $prioridad['id'] ?>"<?= $filters['prioridad_id'] === (int) $prioridad['id'] ? ' selected' : '' ?>><?= e($prioridad['nombre']) ?></option>
<?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="tEstado">Estado</label>
          <select id="tEstado" name="estado_id">
            <option value="">Todos</option>
<?php foreach ($estados as $estado): ?>
            <option value="<?= (int) $estado['id'] ?>"<?= $filters['estado_id'] === (int) $estado['id'] ? ' selected' : '' ?>><?= e($estado['nombre']) ?></option>
<?php endforeach; ?>
          </select>
        </div>
        <div class="actions tickets-filters-actions">
          <a class="btn" id="ticketsClear" href="tickets.php">Limpiar</a>
          <button class="btn primary" type="submit">Aplicar filtros</button>
        </div>
      </form>
    </div>
  </div>

<?php if ($isAdmin && $activeTab === 'todos'): ?>
  <p class="muted tickets-cancelados-note">Los tickets cancelados son borrado lógico: solo se muestran acá para el admin y no se cuentan en el dashboard ni en el export.</p>
<?php endif; ?>

  <div class="card tickets-card">
    <div class="card-head">
      <h3>
        Tickets <span class="muted">· <?= number_format($total, 0, ',', '.') ?></span>
<?php if (!$hasActiveFilters): ?>
        <span class="tickets-open-badge" title="Tickets abiertos con los filtros actuales"><?= e($openLabel) ?></span>
<?php endif; ?>
      </h3>
      <p class="muted table-summary">Mostrando <?= number_format($desde, 0, ',', '.') ?>–<?= number_format($hasta, 0, ',', '.') ?> de <?= number_format($total, 0, ',', '.') ?></p>
    </div>

<?php if ($tickets === []): ?>
    <div class="empty-state tickets-empty">
      <div class="illustration" aria-hidden="true">⌕</div>
      <h3>No hay tickets</h3>
      <p>No encontramos tickets con los filtros seleccionados. Probá con otra búsqueda o limpiá los filtros.</p>
      <a class="btn" href="tickets.php">Limpiar filtros</a>
    </div>
<?php else: ?>
    <div class="table-wrap">
      <table class="tickets-table" id="ticketTable">
        <thead>
          <tr>
            <th>ID</th>
            <th>Fecha/hora</th>
            <th>Cliente</th>
            <th>Categoría</th>
            <th>Prioridad</th>
            <th>Estado</th>
            <th>Título</th>
            <th>Fecha resolución</th>
            <th>Cierre programado</th>
            <th>Fecha cierre</th>
          </tr>
        </thead>
        <tbody>
<?php foreach ($tickets as $ticket): ?>
          <tr class="ticket-row<?= (int) $ticket['es_final'] === 0 ? ' is-pending' : '' ?>"
              data-ticket-id="<?= e($ticket['id']) ?>" tabindex="0"
              aria-label="Ver ticket <?= e($ticket['id']) ?>">
            <td data-label="ID"><b><?= e($ticket['id']) ?></b></td>
            <td data-label="Fecha/hora"><?= e(tickets_fecha($ticket['fecha'], $ticket['hora'])) ?></td>
            <td data-label="Cliente"><?= e($ticket['cliente']) ?></td>
            <td data-label="Categoría"><?= e($ticket['categoria']) ?></td>
            <td data-label="Prioridad"><span class="pill" style="<?= e(tickets_pill_style($ticket['prioridad_color'])) ?>"><?= e($ticket['prioridad']) ?></span></td>
            <td data-label="Estado"><span class="pill" style="<?= e(tickets_pill_style($ticket['estado_color'])) ?>"><?= e($ticket['estado']) ?></span></td>
            <td data-label="Título" class="tickets-title"><?= e($ticket['titulo']) ?></td>
            <td data-label="Fecha resolución"><?= e(tickets_fecha($ticket['fecha_resolucion'])) ?></td>
            <td data-label="Cierre programado"><?= e(tickets_fecha($ticket['fecha_cierre_programado'])) ?></td>
            <td data-label="Fecha cierre"><?= e(tickets_fecha($ticket['fecha_cierre'])) ?></td>
          </tr>
<?php endforeach; ?>
        </tbody>
      </table>
    </div>
<?php endif; ?>

<?php if ($pageCount > 1): ?>
    <nav class="pager tickets-pager" aria-label="Paginación de tickets">
<?php if ($page > 1): ?>
      <a class="btn" href="<?= e(tickets_href($filters, ['page' => $page - 1])) ?>">← Anterior</a>
<?php else: ?>
      <span class="btn disabled" aria-disabled="true">← Anterior</span>
<?php endif; ?>
      <span class="pager-info">Página <?= number_format($page, 0, ',', '.') ?> de <?= number_format($pageCount, 0, ',', '.') ?></span>
<?php if ($page < $pageCount): ?>
      <a class="btn" href="<?= e(tickets_href($filters, ['page' => $page + 1])) ?>">Siguiente →</a>
<?php else: ?>
      <span class="btn disabled" aria-disabled="true">Siguiente →</span>
<?php endif; ?>
    </nav>
<?php endif; ?>
  </div>

  <p class="footer-note">tkt Mady · tickets</p>

  <!-- Shell del modal ABM: lo completa assets/js/ticket-modal.js (WP-74). -->
  <div id="ticketModal" class="modal" hidden></div>
</div>
<?php require __DIR__ . '/inc/layout_footer.php'; ?>
