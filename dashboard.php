<?php
/**
 * Dashboard de tkt Mady (WP-42).
 * Filtros, KPIs, gráficos CSS puros y tabla paginada de tickets.
 * Contrato: docs/contratos.md § 5.4.
 */

declare(strict_types=1);

require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/catalogos.php';
require_once __DIR__ . '/inc/ticket_filters.php';
require_once __DIR__ . '/inc/dashboard_queries.php';

if (!function_exists('dashboard_num')) {
    function dashboard_num(int $valor): string
    {
        return number_format($valor, 0, ',', '.');
    }
}

if (!function_exists('dashboard_dec')) {
    function dashboard_dec(?float $valor, int $decimales = 1): string
    {
        return $valor === null ? '—' : number_format($valor, $decimales, ',', '.');
    }
}

if (!function_exists('dashboard_slug')) {
    function dashboard_slug(string $texto): string
    {
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $texto) ?? ''));
        return trim($slug, '-');
    }
}

if (!function_exists('dashboard_pill_style')) {
    /** Pill con color_hex de la DB y texto con contraste suficiente. */
    function dashboard_pill_style(?string $hex): string
    {
        $color = dashboard_safe_hex($hex);
        if ($color === null) {
            return '';
        }
        $r = hexdec(substr($color, 1, 2));
        $g = hexdec(substr($color, 3, 2));
        $b = hexdec(substr($color, 5, 2));
        $luminancia = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
        $texto = $luminancia > 0.62 ? '#1f2937' : '#ffffff';

        return 'background:' . $color . ';color:' . $texto . ';border-color:' . $color;
    }
}

if (!function_exists('dashboard_fecha')) {
    /** Fecha ISO (Y-m-d) a formato de negocio d/m/Y. */
    function dashboard_fecha(string $iso): string
    {
        if (preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $iso, $m) !== 1) {
            return $iso;
        }
        return $m[3] . '/' . $m[2] . '/' . $m[1];
    }
}

if (!function_exists('dashboard_url_params')) {
    /** Parámetros actuales (filtros + tab) para links internos y de export. */
    function dashboard_url_params(array $filters, array $overrides = [], bool $withPage = true): string
    {
        $params = [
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

if (!function_exists('dashboard_href')) {
    function dashboard_href(array $filters, array $overrides = [], string $base = 'dashboard.php'): string
    {
        $query = dashboard_url_params($filters, $overrides);
        return $base . ($query !== '' ? '?' . $query : '');
    }
}

$user = require_login();
$filters = ticket_filters_from_request();

$stats = dashboard_stats($filters);
$monthly = dashboard_monthly($filters);
$years = dashboard_years();
$priorities = dashboard_priorities($filters);
$categories = dashboard_categories($filters);
$clients = dashboard_clients($filters);
$pendingIds = dashboard_pending_ids(3);

$anios = dashboard_year_options();
$clientes = get_catalogo('clientes', true);
$categorias = get_catalogo('categorias', true);
$prioridades = get_catalogo('prioridades', true);
$estados = get_catalogo('estados', true);

$perPage = (int) ($filters['per_page'] ?? 25);
$total = ticket_count($filters);
$pageCount = max(1, (int) ceil($total / $perPage));
$page = max(1, min((int) ($filters['page'] ?? 1), $pageCount));
$offset = ($page - 1) * $perPage;
$tickets = ticket_fetch_list($filters, $perPage, $offset);
$desde = $total > 0 ? $offset + 1 : 0;
$hasta = min($total, $offset + count($tickets));

$tabLabels = ['todos' => 'Todos', 'pendientes' => 'Pendientes', 'recientes' => 'Recientes'];

// Gradiente del donut en porcentajes acumulados exactos (colores desde la DB).
$gradientStops = [];
$acumulado = 0;
$totalPrioridades = (int) $priorities['total'];
foreach ($priorities['items'] as $item) {
    $inicio = $totalPrioridades > 0 ? ($acumulado / $totalPrioridades) * 100 : 0.0;
    $acumulado += (int) $item['total'];
    $fin = $totalPrioridades > 0 ? ($acumulado / $totalPrioridades) * 100 : 0.0;
    $color = $item['color'] ?? 'var(--brand)';
    $gradientStops[] = $color . ' ' . number_format($inicio, 2, '.', '') . '% '
        . number_format($fin, 2, '.', '') . '%';
}
$gradient = $gradientStops === []
    ? 'conic-gradient(var(--brand) 0 100%)'
    : 'conic-gradient(' . implode(', ', $gradientStops) . ')';

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
$pageCss = ['assets/css/pages/dashboard.css'];
$pageJs = ['assets/js/dashboard.js'];

require __DIR__ . '/inc/layout_header.php';
?>
<div class="dashboard-page">

<?php if ($stats['pendientes_globales'] > 0): ?>
  <div class="pending-banner" role="status">
    <div class="pb-icon" aria-hidden="true">⚠</div>
    <div class="pb-text">
      <b><?= (int) $stats['pendientes_globales'] ?> pendientes de resolución</b>
      <span><?= e(implode(' · ', $pendingIds)) ?> — requieren atención</span>
    </div>
    <a class="btn" href="dashboard.php?tab=pendientes">Ver pendientes →</a>
  </div>
<?php endif; ?>

  <form class="filters" id="dashboardFilters" method="get" action="dashboard.php">
    <input type="hidden" name="tab" id="dashboardTab" value="<?= e($filters['tab']) ?>">
    <div class="field year">
      <label for="fYear">Año</label>
      <select id="fYear" name="year">
        <option value="">Todos</option>
<?php foreach ($anios as $anio): ?>
        <option value="<?= (int) $anio ?>"<?= $filters['year'] === $anio ? ' selected' : '' ?>><?= (int) $anio ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="fDesde">Desde</label>
      <input type="date" id="fDesde" name="desde" value="<?= e($filters['desde'] ?? '') ?>">
    </div>
    <div class="field">
      <label for="fHasta">Hasta</label>
      <input type="date" id="fHasta" name="hasta" value="<?= e($filters['hasta'] ?? '') ?>">
    </div>
    <div class="field">
      <label for="fCliente">Cliente</label>
      <select id="fCliente" name="cliente_id">
        <option value="">Todos</option>
<?php foreach ($clientes as $cliente): ?>
        <option value="<?= (int) $cliente['id'] ?>"<?= $filters['cliente_id'] === (int) $cliente['id'] ? ' selected' : '' ?>><?= e($cliente['nombre']) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="fCategoria">Categoría</label>
      <select id="fCategoria" name="categoria_id">
        <option value="">Todas</option>
<?php foreach ($categorias as $categoria): ?>
        <option value="<?= (int) $categoria['id'] ?>"<?= $filters['categoria_id'] === (int) $categoria['id'] ? ' selected' : '' ?>><?= e($categoria['nombre']) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="fPrioridad">Prioridad</label>
      <select id="fPrioridad" name="prioridad_id">
        <option value="">Todas</option>
<?php foreach ($prioridades as $prioridad): ?>
        <option value="<?= (int) $prioridad['id'] ?>"<?= $filters['prioridad_id'] === (int) $prioridad['id'] ? ' selected' : '' ?>><?= e($prioridad['nombre']) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="fEstado">Estado</label>
      <select id="fEstado" name="estado_id">
        <option value="">Todos</option>
<?php foreach ($estados as $estado): ?>
        <option value="<?= (int) $estado['id'] ?>"<?= $filters['estado_id'] === (int) $estado['id'] ? ' selected' : '' ?>><?= e($estado['nombre']) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <div class="actions">
      <a class="btn" id="dashboardClear" href="dashboard.php">Limpiar</a>
      <button class="btn primary" type="submit">Aplicar filtros</button>
      <a class="btn" id="dashboardExport" href="<?= e('export.php?' . dashboard_url_params($filters, [], false)) ?>">Exportar Excel</a>
    </div>
  </form>

  <div class="grid kpis">
    <div class="card kpi pending">
      <div class="label">Pendientes</div>
      <div class="value"><?= dashboard_num((int) $stats['pendientes_globales']) ?></div>
      <div class="sub">En todo el sistema</div>
    </div>
    <div class="card kpi">
      <div class="label">Total filtrado<?= !empty($filters['year']) ? ' · ' . (int) $filters['year'] : '' ?></div>
      <div class="value"><?= dashboard_num((int) $stats['total']) ?></div>
      <div class="sub">
<?php if ($stats['total_anterior'] === null): ?>
        Sin comparación anual disponible
<?php elseif ($stats['total_anterior'] === 0): ?>
        Sin datos en <?= (int) $stats['anio_anterior'] ?>
<?php elseif ($stats['comparacion_anual']): ?>
        <?= (int) $stats['anio_actual'] ?>: <?= dashboard_num((int) $stats['total_anio_actual']) ?> vs. <?= dashboard_num((int) $stats['total_anterior']) ?> en <?= (int) $stats['anio_anterior'] ?>
        <?= $stats['delta_pct'] === null ? '' : '(' . ($stats['delta_pct'] >= 0 ? '+' : '') . dashboard_dec($stats['delta_pct']) . '%)' ?>
<?php else: ?>
        vs. <?= dashboard_num((int) $stats['total_anterior']) ?> en <?= (int) $stats['anio_anterior'] ?>
        <?= $stats['delta_pct'] === null ? '' : '(' . ($stats['delta_pct'] >= 0 ? '+' : '') . dashboard_dec($stats['delta_pct']) . '%)' ?>
<?php endif; ?>
      </div>
    </div>
    <div class="card kpi">
      <div class="label">Resueltos</div>
      <div class="value kpi-ok"><?= dashboard_num((int) $stats['resueltos']) ?></div>
      <div class="sub"><?= dashboard_dec($stats['resueltos_pct']) . '% del total filtrado' ?></div>
    </div>
    <div class="card kpi">
      <div class="label">Tiempo medio de resolución</div>
      <div class="value"><?= dashboard_dec($stats['tiempo_medio']) ?> <small>días</small></div>
      <div class="sub">Mediana <?= dashboard_dec($stats['tiempo_mediana']) ?> días · <?= dashboard_num((int) $stats['tiempo_n']) ?> con fecha</div>
    </div>
  </div>

  <div class="grid row2">
    <div class="card">
      <div class="card-head">
        <h3>Evolución mensual</h3>
        <span class="muted">Barras apiladas por categoría</span>
      </div>
      <div class="chart" role="img" aria-label="Tickets por mes, apilados por categoría">
<?php foreach ($monthly['months'] as $mes): ?>
        <div class="col" title="<?= e($mes['label'] . ': ' . $mes['total'] . ' tickets') ?>">
          <b><?= (int) $mes['total'] ?></b>
          <div class="bar-slot">
            <div class="bar stack" aria-hidden="true">
<?php foreach ($mes['parts'] as $parte): ?>
<?php if ($parte['count'] <= 0) { continue; } ?>
              <i class="<?= e($parte['css']) ?>" style="height:<?= e(number_format($parte['pct'], 2, '.', '')) ?>%" title="<?= e($parte['label'] . ': ' . $parte['count']) ?>"></i>
<?php endforeach; ?>
            </div>
          </div>
          <span><?= e($mes['label']) ?></span>
        </div>
<?php endforeach; ?>
      </div>
      <div class="legend chart-legend" aria-label="Categorías">
<?php foreach ($monthly['series'] as $serie): ?>
        <div><i class="<?= e($serie['css']) ?>"></i><?= e($serie['label']) ?></div>
<?php endforeach; ?>
      </div>
    </div>

    <div class="card">
      <h3>Histórico por año</h3>
<?php if ($years === []): ?>
      <p class="muted">Sin datos.</p>
<?php else: ?>
<?php foreach ($years as $anio): ?>
<?php
    $deltaCls = $anio['delta'] === null ? '' : ($anio['delta'] > 0 ? 'up' : ($anio['delta'] < 0 ? 'down' : ''));
    $deltaTxt = dashboard_num((int) $anio['total'])
        . ($anio['delta'] === null || abs($anio['delta']) < 0.05
            ? ''
            : ($anio['delta'] > 0 ? ' ▲' : ' ▼'));
?>
      <div class="year-row">
        <b><?= (int) $anio['anio'] ?></b>
        <div class="track"><div class="fill" style="width:<?= e(number_format($anio['pct'], 1, '.', '')) ?>%"></div></div>
        <span class="delta <?= e($deltaCls) ?>"><?= e($deltaTxt) ?></span>
      </div>
<?php endforeach; ?>
<?php endif; ?>
    </div>
  </div>

  <div class="grid row3">
    <div class="card">
      <h3>Por prioridad</h3>
      <div class="donut-wrap">
        <div class="donut" role="img" aria-label="Distribución por prioridad" style="background:<?= e($gradient) ?>">
          <div class="donut-center"><div><b><?= dashboard_num((int) $priorities['total']) ?></b><small>total</small></div></div>
        </div>
        <div class="legend">
<?php foreach ($priorities['items'] as $item): ?>
          <div><i style="background:<?= e($item['color'] ?? 'var(--brand)') ?>"></i><?= e($item['label']) ?> · <?= dashboard_num((int) $item['total']) ?> (<?= dashboard_dec($item['pct']) ?>%)</div>
<?php endforeach; ?>
        </div>
      </div>
    </div>

    <div class="card">
      <h3>Por categoría</h3>
      <div class="hbars">
<?php foreach ($categories['items'] as $item): ?>
        <div class="hbar"><span title="<?= e($item['label']) ?>"><?= e($item['label']) ?></span><div class="track"><div class="fill" style="width:<?= e(number_format($item['pct'], 1, '.', '')) ?>%"></div></div><span><?= dashboard_num((int) $item['total']) ?></span></div>
<?php endforeach; ?>
      </div>
    </div>

    <div class="card">
      <h3>Top clientes</h3>
      <div class="hbars">
<?php foreach ($clients['items'] as $item): ?>
        <div class="hbar"><span title="<?= e($item['label']) ?>"><?= e($item['label']) ?></span><div class="track"><div class="fill" style="width:<?= e(number_format($item['pct'], 1, '.', '')) ?>%"></div></div><span><?= dashboard_num((int) $item['total']) ?></span></div>
<?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-head">
      <h3>Tickets <span class="muted">· <?= dashboard_num($total) ?></span></h3>
      <nav class="seg" aria-label="Vista de tickets">
<?php foreach ($tabLabels as $key => $label): ?>
        <a class="<?= $filters['tab'] === $key ? 'active' : '' ?>"<?= $filters['tab'] === $key ? ' aria-current="page"' : '' ?> href="<?= e(dashboard_href($filters, ['tab' => $key, 'page' => 1])) ?>"><?= e($label) ?><?= $key === 'pendientes' ? ' <span class="badge">' . (int) $stats['pendientes_globales'] . '</span>' : '' ?></a>
<?php endforeach; ?>
      </nav>
    </div>
    <p class="muted table-summary">Mostrando <?= dashboard_num($desde) ?>–<?= dashboard_num($hasta) ?> de <?= dashboard_num($total) ?></p>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>ID</th><th>Fecha</th><th>Cliente</th><th>Categoría</th>
            <th>Prioridad</th><th>Estado</th><th>Título</th>
          </tr>
        </thead>
        <tbody>
<?php if ($tickets === []): ?>
          <tr class="empty-row"><td colspan="7">No hay tickets para los filtros seleccionados.</td></tr>
<?php else: ?>
<?php foreach ($tickets as $ticket): ?>
          <tr<?= (int) $ticket['es_final'] === 0 ? ' class="is-pending"' : '' ?>>
            <td data-label="ID"><b><?= e($ticket['id']) ?></b></td>
            <td data-label="Fecha"><?= e(dashboard_fecha($ticket['fecha'])) ?></td>
            <td data-label="Cliente"><?= e($ticket['cliente']) ?></td>
            <td data-label="Categoría"><?= e($ticket['categoria']) ?></td>
            <td data-label="Prioridad"><span class="pill <?= e(dashboard_slug($ticket['prioridad'])) ?>" style="<?= e(dashboard_pill_style($ticket['prioridad_color'])) ?>"><?= e($ticket['prioridad']) ?></span></td>
            <td data-label="Estado"><span class="pill <?= e(dashboard_slug($ticket['estado'])) ?>" style="<?= e(dashboard_pill_style($ticket['estado_color'])) ?>"><?= e($ticket['estado']) ?></span></td>
            <td data-label="Título"><?= e($ticket['titulo']) ?></td>
          </tr>
<?php endforeach; ?>
<?php endif; ?>
        </tbody>
      </table>
    </div>
<?php if ($pageCount > 1): ?>
    <nav class="pager" aria-label="Paginación de tickets">
<?php if ($page > 1): ?>
      <a class="btn" href="<?= e(dashboard_href($filters, ['page' => $page - 1])) ?>">← Anterior</a>
<?php else: ?>
      <span class="btn disabled" aria-disabled="true">← Anterior</span>
<?php endif; ?>
      <span class="pager-info">Página <?= dashboard_num($page) ?> de <?= dashboard_num($pageCount) ?></span>
<?php if ($page < $pageCount): ?>
      <a class="btn" href="<?= e(dashboard_href($filters, ['page' => $page + 1])) ?>">Siguiente →</a>
<?php else: ?>
      <span class="btn disabled" aria-disabled="true">Siguiente →</span>
<?php endif; ?>
    </nav>
<?php endif; ?>
  </div>

  <p class="footer-note">tkt Mady · dashboard</p>
</div>
<?php require __DIR__ . '/inc/layout_footer.php'; ?>
