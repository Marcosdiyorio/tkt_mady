<?php
/**
 * Dashboard v3 (WP-82).
 *
 * Una sola lectura de la operación: abiertos ahora, KPIs del período, pulso
 * diario, estado/prioridad, clientes/categorías, actividad reciente e
 * histórico anual. Los filtros viven en un modal abierto desde la barra de
 * período al pie. Sin banners, tabla ni export (contrato § 13.4).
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

if (!function_exists('dashboard_color')) {
    /** Color de la DB ya validado, con fallback fijo para CSS (nunca HTML crudo). */
    function dashboard_color(?string $hex, string $fallback = 'var(--brand)'): string
    {
        return dashboard_safe_hex($hex) ?? $fallback;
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

if (!function_exists('dashboard_rel_time')) {
    /** Tiempo relativo acotado; fechas viejas se muestran en formato de negocio. */
    function dashboard_rel_time(string $iso): string
    {
        $ts = strtotime($iso);
        if ($ts === false) {
            return '';
        }
        $diff = max(0, time() - $ts);
        if ($diff < 60) {
            return 'hace un momento';
        }
        if ($diff < 3600) {
            return 'hace ' . intdiv($diff, 60) . ' min';
        }
        if ($diff < 86400) {
            return 'hace ' . intdiv($diff, 3600) . ' h';
        }
        $dias = intdiv($diff, 86400);
        if ($dias < 7) {
            return 'hace ' . $dias . ($dias === 1 ? ' día' : ' días');
        }

        return date('d/m/Y H:i', $ts);
    }
}

if (!function_exists('dashboard_activity_label')) {
    function dashboard_activity_label(string $tipo): string
    {
        return match ($tipo) {
            'comentario' => 'Comentario',
            'resolucion' => 'Resolución',
            'cierre_automatico' => 'Cierre automático',
            'reapertura' => 'Reapertura',
            default => ucfirst($tipo),
        };
    }
}

if (!function_exists('dashboard_pulse_svg')) {
    /**
     * Gráfico SVG de dos series generado en PHP, sin librerías.
     * El caller garantiza puntos no vacíos y max > 0 (si no, muestra vacío).
     */
    function dashboard_pulse_svg(array $daily, string $descripcion): string
    {
        $puntos = array_values($daily['days'] ?? []);
        $n = count($puntos);
        $max = max(1, (int) ($daily['max'] ?? 0));
        $ancho = 1000;
        $alto = 250;
        $izq = 46;
        $der = 14;
        $arriba = 16;
        $abajo = 34;
        $w = $ancho - $izq - $der;
        $h = $alto - $arriba - $abajo;
        $baseY = $arriba + $h;
        $fmt = static fn(float $v): string => number_format($v, 2, '.', '');
        $x = static fn(int $i): float => $n <= 1 ? $izq + $w / 2 : $izq + ($i * $w / ($n - 1));
        $y = static fn(int $v): float => $arriba + $h - ($v / $max * $h);

        $creados = [];
        $finalizados = [];
        foreach ($puntos as $i => $punto) {
            $px = $x($i);
            $creados[] = [$px, $y((int) ($punto['creados'] ?? 0))];
            $finalizados[] = [$px, $y((int) ($punto['finalizados'] ?? 0))];
        }
        $linea = static fn(array $xy): string => implode(' ', array_map(
            static fn(array $p): string => $fmt((float) $p[0]) . ',' . $fmt((float) $p[1]),
            $xy
        ));

        $area = 'M ' . $fmt($creados[0][0]) . ' ' . $fmt($baseY)
            . ' L ' . implode(' L ', array_map(
                static fn(array $p): string => $fmt((float) $p[0]) . ' ' . $fmt((float) $p[1]),
                $creados
            ))
            . ' L ' . $fmt($creados[$n - 1][0]) . ' ' . $fmt($baseY) . ' Z';

        $svg = '<svg class="chart-svg pulse-svg" viewBox="0 0 ' . $ancho . ' ' . $alto . '" '
            . 'role="img" aria-label="' . e($descripcion) . '">';
        $svg .= '<title>' . e($descripcion) . '</title>';

        foreach ([0.0, 0.25, 0.5, 0.75, 1.0] as $fraccion) {
            $gy = $arriba + $h * (1.0 - $fraccion);
            $valor = dashboard_num((int) round($max * $fraccion));
            $svg .= '<line class="grid-line" x1="' . $izq . '" y1="' . $fmt($gy)
                . '" x2="' . ($ancho - $der) . '" y2="' . $fmt($gy) . '"></line>';
            $svg .= '<text class="axis-label" x="' . ($izq - 8) . '" y="' . $fmt($gy + 3)
                . '" text-anchor="end">' . e($valor) . '</text>';
        }

        $svg .= '<path class="series-area" d="' . e($area) . '"></path>';
        $svg .= '<polyline class="series-line" points="' . e($linea($creados)) . '"></polyline>';
        $svg .= '<polyline class="series-line second" points="' . e($linea($finalizados)) . '"></polyline>';
        $svg .= '<circle class="dot" cx="' . $fmt($creados[$n - 1][0]) . '" cy="'
            . $fmt($creados[$n - 1][1]) . '" r="3"></circle>';
        $svg .= '<circle class="dot second" cx="' . $fmt($finalizados[$n - 1][0]) . '" cy="'
            . $fmt($finalizados[$n - 1][1]) . '" r="3"></circle>';

        $paso = max(1, (int) ceil($n / 7));
        $etiquetas = [];
        for ($i = 0; $i < $n; $i += $paso) {
            $etiquetas[] = $i;
        }
        if ($etiquetas === [] || $etiquetas[count($etiquetas) - 1] !== $n - 1) {
            $etiquetas[] = $n - 1;
        }
        foreach ($etiquetas as $i) {
            $anclaje = $i === 0 ? 'start' : ($i === $n - 1 ? 'end' : 'middle');
            $svg .= '<text class="axis-label" x="' . $fmt($x($i)) . '" y="' . ($alto - 10)
                . '" text-anchor="' . $anclaje . '">' . e((string) ($puntos[$i]['label'] ?? '')) . '</text>';
        }
        $svg .= '</svg>';

        return $svg;
    }
}

$user = require_login();

// El dashboard no usa q ni tabs: los descartamos aunque vengan en la URL.
$filters = ticket_filters_from_request();
unset($filters['q'], $filters['tab'], $filters['page'], $filters['per_page']);

// Preset del modal. Los presets de días fijan un rango explícito; "ano" usa
// year y "todo" necesita rango amplio para no caer en el default de 30 días.
$periodoParam = isset($_GET['periodo']) && is_scalar($_GET['periodo'])
    ? trim((string) $_GET['periodo']) : '';
$presets = ['7', '30', '90', 'ano', 'todo', 'custom'];
$periodoParam = in_array($periodoParam, $presets, true) ? $periodoParam : '';
$hoy = date('Y-m-d');

if (in_array($periodoParam, ['7', '30', '90'], true)) {
    $dias = (int) $periodoParam;
    $filters['desde'] = date('Y-m-d', strtotime('-' . ($dias - 1) . ' days'));
    $filters['hasta'] = $hoy;
    $filters['year'] = null;
    $periodo = $periodoParam;
} elseif ($periodoParam === 'ano') {
    $filters['year'] = (int) date('Y');
    $filters['desde'] = null;
    $filters['hasta'] = null;
    $periodo = 'ano';
} elseif ($periodoParam === 'todo') {
    $filters['desde'] = '2000-01-01';
    $filters['hasta'] = $hoy;
    $filters['year'] = null;
    $periodo = 'todo';
} elseif ($periodoParam === 'custom') {
    $periodo = 'custom';
} elseif (!empty($filters['desde']) || !empty($filters['hasta'])) {
    $periodo = 'custom';
} elseif (!empty($filters['year'])) {
    $periodo = (int) $filters['year'] === (int) date('Y') ? 'ano' : 'custom';
} else {
    $periodo = '30';
}

$range = dashboard_period_range($filters);
$defaultRange = dashboard_default_period();
$periodoCambio = $range['desde'] !== $defaultRange['desde'] || $range['hasta'] !== $defaultRange['hasta'];
$catalogos = [];
$catalogos['clientes'] = get_catalogo('clientes', true);
$catalogos['categorias'] = get_catalogo('categorias', true);
$catalogos['prioridades'] = get_catalogo('prioridades', true);
$catalogos['estados'] = get_catalogo('estados', true);

$extraActivos = 0;
foreach (['cliente_id', 'categoria_id', 'prioridad_id', 'estado_id'] as $clave) {
    $extraActivos += !empty($filters[$clave]) ? 1 : 0;
}
$filtrosActivos = $periodoCambio || $extraActivos > 0;

$etiquetasPeriodo = [
    '7' => 'Últimos 7 días',
    '30' => 'Últimos 30 días',
    '90' => 'Últimos 90 días',
    'ano' => 'Este año',
    'todo' => 'Todo el histórico',
];
$periodoLabel = $etiquetasPeriodo[$periodo] ?? (string) $range['label'];

$openNow = dashboard_open_now();
$stats = dashboard_period_stats($filters);
$daily = dashboard_daily($filters);
$status = dashboard_status($filters);
$priorities = dashboard_priorities($filters);
$categories = dashboard_categories($filters);
$clients = dashboard_clients($filters);
$years = dashboard_years();
$activity = dashboard_recent_activity(6);

// Donut de prioridad con paradas acumuladas exactas y colores de la DB.
$stops = [];
$acumulado = 0;
$totalPrioridades = (int) $priorities['total'];
foreach ($priorities['items'] as $item) {
    $inicio = $totalPrioridades > 0 ? ($acumulado / $totalPrioridades) * 100 : 0.0;
    $acumulado += (int) $item['total'];
    $fin = $totalPrioridades > 0 ? ($acumulado / $totalPrioridades) * 100 : 0.0;
    $color = dashboard_color($item['color'] ?? null, 'var(--series-1)');
    $stops[] = $color . ' ' . number_format($inicio, 2, '.', '') . '% '
        . number_format($fin, 2, '.', '') . '%';
}
$gradiente = $stops === []
    ? 'conic-gradient(var(--soft) 0 100%)'
    : 'conic-gradient(' . implode(', ', $stops) . ')';

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
$pageCss = [
    'assets/css/pages/dashboard.css',
    'assets/css/pages/dashboard-filters.css',
];
$pageJs = ['assets/js/dashboard.js'];

require __DIR__ . '/inc/layout_header.php';
?>
<div class="dashboard-page">

  <header class="dash-hero">
    <div class="dash-hero-copy">
      <h1>Pulso de la operación</h1>
      <p class="dash-hero-sub">Lo que pasó <?= e(mb_strtolower($periodoLabel, 'UTF-8')) ?> en el taller.</p>
    </div>
    <span class="period-chip"><?= e($periodoLabel) ?></span>
  </header>

  <section class="grid kpi-grid" aria-label="Indicadores principales">
    <article class="card kpi-open">
      <div class="kpi-open-head">
        <h2>Abiertos ahora</h2>
        <span class="scope-tag">Global</span>
      </div>
      <div class="kpi-open-value"><?= dashboard_num((int) $openNow['total']) ?></div>
      <div class="breakdown">
<?php foreach ($openNow['by_estado'] as $estado): ?>
<?php if ((int) $estado['total'] <= 0) { continue; } ?>
        <span class="breakdown-item">
          <i style="background:<?= e(dashboard_color($estado['color_hex'], 'var(--series-1)')) ?>"></i>
          <?= dashboard_num((int) $estado['total']) ?> <?= e((string) $estado['nombre']) ?>
        </span>
<?php endforeach; ?>
<?php if ((int) $openNow['total'] === 0): ?>
        <span class="breakdown-item muted">Nada abierto en este momento</span>
<?php endif; ?>
      </div>
      <p class="oldest">
<?php if ($openNow['oldest_days'] === null): ?>
        Sin tickets abiertos
<?php else: ?>
        El más antiguo lleva <?= dashboard_num((int) $openNow['oldest_days']) ?> días
<?php endif; ?>
      </p>
      <a class="quiet-link" href="tickets.php?tab=abiertos">Ver tickets</a>
    </article>

    <article class="card kpi kpi-small">
      <div class="label">Creados</div>
      <div class="value"><?= dashboard_num((int) $stats['creados']) ?></div>
      <div class="sub"><?= e(dashboard_dec($stats['promedio_diario'])) ?>/día</div>
    </article>

    <article class="card kpi kpi-small">
      <div class="label">Cerrados y resueltos</div>
      <div class="value value-ok"><?= dashboard_num((int) $stats['finalizados']) ?></div>
      <div class="sub"><?= e(dashboard_dec($stats['finalizados_pct'])) ?>% de lo creado</div>
      <div class="breakdown compact">
        <span class="breakdown-item"><i class="dot-ok"></i><?= dashboard_num((int) $stats['cerrados']) ?> cerrados</span>
        <span class="breakdown-item"><i class="dot-accent"></i><?= dashboard_num((int) $stats['resueltos']) ?> resueltos</span>
      </div>
    </article>

    <article class="card kpi kpi-small">
      <div class="label">Tiempo de resolución</div>
      <div class="value">
        <?= e(dashboard_dec($stats['tiempo_mediana'] ?? $stats['tiempo_medio'])) ?> <small>días</small>
      </div>
      <div class="sub">
        mediana<?= $stats['tiempo_mediana'] === null ? ' no disponible' : '' ?>
        <span class="sub-sep">media <?= e(dashboard_dec($stats['tiempo_medio'])) ?> · <?= dashboard_num((int) $stats['tiempo_n']) ?> tickets</span>
      </div>
    </article>
  </section>

  <section class="grid pulse-grid" aria-label="Pulso y distribución del período">
    <article class="card pulse">
      <div class="card-head">
        <h3>Pulso diario</h3>
        <div class="chart-keys" aria-hidden="true">
          <span><i class="key-created"></i>Creados</span>
          <span><i class="key-finalized"></i>Finalizados</span>
        </div>
      </div>
<?php if ((int) $daily['max'] <= 0 || $daily['days'] === []): ?>
      <div class="chart-empty">No hay movimientos en el período.</div>
<?php else: ?>
      <?= dashboard_pulse_svg($daily, 'Tickets creados y finalizados por ' . ($daily['bucket'] === 'day' ? 'día' : 'mes') . ' en el período') ?>
<?php endif; ?>
    </article>

    <article class="card now-card">
      <div class="card-head"><h3>Ahora</h3></div>
<?php if ($status === []): ?>
      <p class="muted">Sin tickets creados en el período.</p>
<?php else: ?>
      <div class="mini-label">Estados</div>
      <div class="status-bar" role="img" aria-label="Distribución de tickets por estado">
<?php foreach ($status as $item): ?>
<?php if ((int) $item['total'] <= 0) { continue; } ?>
        <i style="width:<?= e(number_format((float) $item['pct'], 2, '.', '')) ?>%;background:<?= e(dashboard_color($item['color_hex'], 'var(--series-1)')) ?>" title="<?= e((string) $item['nombre'] . ': ' . (int) $item['total']) ?>"></i>
<?php endforeach; ?>
      </div>
      <ul class="status-list">
<?php foreach ($status as $item): ?>
<?php if ((int) $item['total'] <= 0) { continue; } ?>
        <li><i style="background:<?= e(dashboard_color($item['color_hex'], 'var(--series-1)')) ?>"></i><span><?= e((string) $item['nombre']) ?></span><b><?= dashboard_num((int) $item['total']) ?></b></li>
<?php endforeach; ?>
      </ul>
<?php endif; ?>

      <div class="now-divider"></div>
      <div class="mini-label">Prioridad</div>
      <div class="donut-wrap compact-donut">
        <div class="donut" role="img" aria-label="Distribución por prioridad" style="background:<?= e($gradiente) ?>">
          <div class="donut-center"><div><b><?= dashboard_num($totalPrioridades) ?></b><small>total</small></div></div>
        </div>
        <div class="legend">
<?php if ($priorities['items'] === []): ?>
          <div class="muted">Sin datos</div>
<?php endif; ?>
<?php foreach ($priorities['items'] as $item): ?>
          <div><i style="background:<?= e(dashboard_color($item['color'] ?? null, 'var(--series-1)')) ?>"></i><?= e((string) $item['label']) ?> <b><?= dashboard_num((int) $item['total']) ?></b></div>
<?php endforeach; ?>
        </div>
      </div>
    </article>
  </section>

  <section class="grid detail-grid" aria-label="Detalle del período">
    <article class="card detail-card">
      <div class="card-head"><h3>Top clientes</h3></div>
      <div class="hbars">
<?php if ($clients['items'] === []): ?>
        <p class="muted">Sin datos en el período.</p>
<?php endif; ?>
<?php foreach ($clients['items'] as $item): ?>
        <div class="hbar" title="<?= e((string) $item['label']) ?>">
          <span><?= e((string) $item['label']) ?></span>
          <div class="track"><div class="fill" style="width:<?= e(number_format((float) $item['pct'], 1, '.', '')) ?>%"></div></div>
          <span><?= dashboard_num((int) $item['total']) ?></span>
        </div>
<?php endforeach; ?>
      </div>
    </article>

    <article class="card detail-card categories-card">
      <div class="card-head"><h3>Top categorías</h3></div>
      <div class="hbars">
<?php if ($categories['items'] === []): ?>
        <p class="muted">Sin datos en el período.</p>
<?php endif; ?>
<?php foreach ($categories['items'] as $item): ?>
        <div class="hbar" title="<?= e((string) $item['label']) ?>">
          <span><?= e((string) $item['label']) ?></span>
          <div class="track"><div class="fill" style="width:<?= e(number_format((float) $item['pct'], 1, '.', '')) ?>%"></div></div>
          <span><?= dashboard_num((int) $item['total']) ?></span>
        </div>
<?php endforeach; ?>
      </div>
    </article>

    <article class="card detail-card activity-card">
      <div class="card-head"><h3>Movimientos recientes</h3></div>
      <div class="activity-list">
<?php if ($activity === []): ?>
        <p class="muted">Todavía no hay movimientos registrados.</p>
<?php endif; ?>
<?php foreach ($activity as $evento): ?>
        <div class="activity-item">
          <span class="activity-type"><?= e(dashboard_activity_label((string) $evento['tipo'])) ?></span>
          <div class="activity-line">
            <a class="ticket-id" href="tickets.php?q=<?= e(rawurlencode((string) $evento['ticket_id'])) ?>"><?= e((string) $evento['ticket_id']) ?></a>
            <span class="activity-user"><?= e((string) ($evento['usuario'] ?? 'Sistema')) ?></span>
            <time><?= e(dashboard_rel_time((string) $evento['creado_en'])) ?></time>
          </div>
          <p><?= e(mb_substr((string) $evento['comentario'], 0, 110, 'UTF-8')) ?></p>
        </div>
<?php endforeach; ?>
      </div>
    </article>
  </section>

  <section class="card history-card" aria-label="Histórico por año">
    <div class="card-head">
      <h3>Histórico por año</h3>
      <span class="muted">Sin filtros de período</span>
    </div>
<?php if ($years === []): ?>
    <p class="muted">Sin datos.</p>
<?php else: ?>
<?php foreach ($years as $anio): ?>
<?php
    $delta = $anio['delta'] ?? null;
    $deltaCls = $delta === null ? '' : ($delta > 0 ? 'up' : ($delta < 0 ? 'down' : ''));
    $deltaTxt = $delta === null || abs((float) $delta) < 0.05
        ? dashboard_num((int) $anio['total'])
        : dashboard_num((int) $anio['total']) . ' (' . ($delta > 0 ? '+' : '') . dashboard_dec((float) $delta) . '%)';
?>
    <div class="year-row">
      <b><?= (int) $anio['anio'] ?></b>
      <div class="track"><div class="fill" style="width:<?= e(number_format((float) $anio['pct'], 1, '.', '')) ?>%"></div></div>
      <span class="delta <?= e($deltaCls) ?>"><?= e($deltaTxt) ?></span>
    </div>
<?php endforeach; ?>
<?php endif; ?>
  </section>

  <footer class="period-bar">
    <div class="period-bar-copy">
      <span>Período:</span> <b><?= e($periodoLabel) ?></b>
      <span class="period-dates"><?= e(dashboard_fecha((string) $range['desde'])) ?> al <?= e(dashboard_fecha((string) $range['hasta'])) ?></span>
    </div>
    <button type="button" class="btn<?= $filtrosActivos ? ' filter-active' : '' ?>" id="dashFilterOpen"
            aria-haspopup="dialog" aria-controls="dashboardFilterModal">Personalizar</button>
  </footer>

</div>

<?php require __DIR__ . '/views/partials/dashboard-filters.php'; ?>
<?php require __DIR__ . '/inc/layout_footer.php'; ?>
