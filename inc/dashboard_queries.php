<?php
/**
 * Consultas agregadas del dashboard (WP-42).
 *
 * Todas las funciones respetan los filtros del request (incluido el tab)
 * salvo las pendientes globales, que son independientes de cualquier filtro.
 * No hay consultas por fila (sin N+1): cada dato se obtiene con una consulta
 * agregada y todos los parámetros van preparados.
 *
 * Contrato: docs/contratos.md § 5.4.
 */

declare(strict_types=1);

require_once __DIR__ . '/ticket_filters.php';

if (!function_exists('dashboard_safe_hex')) {
    /** Valida un color_hex de la DB; devuelve #rrggbb o null si no es válido. */
    function dashboard_safe_hex(?string $hex): ?string
    {
        if ($hex === null) {
            return null;
        }
        $value = strtolower(trim($hex));
        if (preg_match('/^#[0-9a-f]{6}$/', $value) === 1) {
            return $value;
        }
        if (preg_match('/^#[0-9a-f]{3}$/', $value) === 1) {
            return '#' . $value[1] . $value[1] . $value[2] . $value[2] . $value[3] . $value[3];
        }

        return null;
    }
}

if (!function_exists('dashboard_year_options')) {
    /** Años con tickets, de más reciente a más antiguo (para el selector). */
    function dashboard_year_options(): array
    {
        $rows = db()->query(
            'SELECT DISTINCT YEAR(t.fecha) AS anio FROM tickets t '
            . 'JOIN estados e ON e.id = t.estado_id '
            . "WHERE e.nombre <> 'Cancelado' ORDER BY anio DESC"
        )->fetchAll(PDO::FETCH_COLUMN);

        return array_values(array_map('intval', $rows));
    }
}

if (!function_exists('dashboard_pending_ids')) {
    /** Hasta $limit IDs de tickets pendientes globales, en orden de atención. */
    function dashboard_pending_ids(int $limit = 3): array
    {
        $limit = max(1, min($limit, 10));
        $sql = 'SELECT t.id FROM tickets t '
            . 'JOIN estados e ON e.id = t.estado_id '
            . 'JOIN prioridades p ON p.id = t.prioridad_id '
            . 'WHERE e.es_final = 0 '
            . 'ORDER BY ' . ticket_order_sql()
            . ' LIMIT ' . $limit;

        return array_values(array_map('strval', db()->query($sql)->fetchAll(PDO::FETCH_COLUMN)));
    }
}

if (!function_exists('dashboard_stats')) {
    /**
     * KPIs filtrados + comparación con el año anterior.
     *
     * Claves: total, resueltos, cerrados, finalizados, finalizados_pct,
     * resueltos_pct, pendientes_globales, tiempo_medio, tiempo_mediana,
     * tiempo_n, anio_actual, anio_anterior, total_anterior, delta_abs, delta_pct.
     *
     * Finalizados = Resuelto + Cerrado (contrato § 12.4). "resueltos" y
     * "cerrados" son los desgloses exclusivos para la sublinea del KPI.
     *
     * La comparación usa el año del filtro (o, si no hay filtro de año, el último
     * año con datos) contra el año inmediatamente anterior, conservando el resto
     * de filtros. desde/hasta se descartan en la comparación porque acotarían
     * artificialmente el año anterior. Cuando no hay filtro de año, la variación
     * se calcula entre los totales anuales (no contra el total acumulado).
     */
    function dashboard_stats(array $filters): array
    {
        [$where, $params] = ticket_filters_where($filters);

        $sql = 'SELECT COUNT(*) AS total, '
            . "SUM(CASE WHEN e.nombre = 'Resuelto' THEN 1 ELSE 0 END) AS resueltos, "
            . "SUM(CASE WHEN e.nombre = 'Cerrado' THEN 1 ELSE 0 END) AS cerrados "
            . 'FROM tickets t JOIN estados e ON e.id = t.estado_id WHERE ' . $where;
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        $total = (int) ($row['total'] ?? 0);
        $resueltos = (int) ($row['resueltos'] ?? 0);
        $cerrados = (int) ($row['cerrados'] ?? 0);
        $finalizados = $resueltos + $cerrados;

        // Pendientes globales: NO dependen de los filtros.
        $pendientes = (int) db()->query(
            'SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id WHERE e.es_final = 0'
        )->fetchColumn();

        // Tiempos de resolución en días hábiles (sin sábados, domingos ni feriados).
        $sqlTiempos = 'SELECT t.fecha, t.fecha_resolucion '
            . 'FROM tickets t JOIN estados e ON e.id = t.estado_id WHERE ' . $where
            . ' AND e.es_final = 1 AND t.fecha_resolucion IS NOT NULL';
        $stmt = db()->prepare($sqlTiempos);
        $stmt->execute($params);
        $dias = [];
        foreach ($stmt->fetchAll() as $fila) {
            $valor = ticket_business_days_between(
                (string) ($fila['fecha'] ?? ''),
                (string) ($fila['fecha_resolucion'] ?? '')
            );
            if ($valor !== null) {
                $dias[] = $valor;
            }
        }
        sort($dias);
        $tiempoN = count($dias);
        $medio = $tiempoN > 0 ? array_sum($dias) / $tiempoN : null;
        $mediana = null;
        if ($tiempoN > 0) {
            $mitad = intdiv($tiempoN, 2);
            $mediana = $tiempoN % 2 === 1
                ? (float) $dias[$mitad]
                : ($dias[$mitad - 1] + $dias[$mitad]) / 2;
        }

        // Comparación anual.
        $anioFiltro = !empty($filters['year']) ? (int) $filters['year'] : null;
        $anio = $anioFiltro;
        if ($anio === null) {
            $maxAnio = db()->query(
                'SELECT MAX(YEAR(t.fecha)) FROM tickets t '
                . 'JOIN estados e ON e.id = t.estado_id '
                . "WHERE e.nombre <> 'Cancelado'"
            )->fetchColumn();
            $anio = $maxAnio === false || $maxAnio === null ? null : (int) $maxAnio;
        }
        $anioAnterior = $anio === null ? null : $anio - 1;
        $totalAnioActual = $anioFiltro === null ? null : $total;
        $totalAnterior = null;
        $deltaAbs = null;
        $deltaPct = null;
        if ($anioAnterior !== null) {
            $prev = $filters;
            $prev['year'] = $anioAnterior;
            $prev['desde'] = null;
            $prev['hasta'] = null;
            [$prevWhere, $prevParams] = ticket_filters_where($prev);
            $stmt = db()->prepare(
                'SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id WHERE ' . $prevWhere
            );
            $stmt->execute($prevParams);
            $totalAnterior = (int) $stmt->fetchColumn();

            $base = $total;
            if ($anioFiltro === null) {
                $actual = $filters;
                $actual['year'] = $anio;
                $actual['desde'] = null;
                $actual['hasta'] = null;
                [$actualWhere, $actualParams] = ticket_filters_where($actual);
                $stmt = db()->prepare(
                    'SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id WHERE ' . $actualWhere
                );
                $stmt->execute($actualParams);
                $totalAnioActual = (int) $stmt->fetchColumn();
                $base = $totalAnioActual;
            }
            $deltaAbs = $base - $totalAnterior;
            $deltaPct = $totalAnterior > 0 ? ($deltaAbs / $totalAnterior) * 100 : null;
        }

        return [
            'total' => $total,
            'resueltos' => $resueltos,
            'cerrados' => $cerrados,
            'finalizados' => $finalizados,
            'finalizados_pct' => $total > 0 ? ($finalizados / $total) * 100 : 0.0,
            'resueltos_pct' => $total > 0 ? ($resueltos / $total) * 100 : 0.0,
            'pendientes_globales' => $pendientes,
            'tiempo_medio' => $medio,
            'tiempo_mediana' => $mediana,
            'tiempo_n' => $tiempoN,
            'anio_actual' => $anio,
            'anio_anterior' => $anioAnterior,
            'total_anio_actual' => $totalAnioActual,
            'total_anterior' => $totalAnterior,
            'delta_abs' => $deltaAbs,
            'delta_pct' => $deltaPct,
            'comparacion_anual' => $anioFiltro === null,
        ];
    }
}

if (!function_exists('dashboard_monthly')) {
    /**
     * Evolución mensual (12 columnas) apilada por categoría: top 5 + Otros.
     * El porcentaje de cada segmento es relativo al máximo mensual, de modo
     * que las barras son proporcionales entre sí.
     */
    function dashboard_monthly(array $filters): array
    {
        [$where, $params] = ticket_filters_where($filters);
        $base = ' FROM tickets t JOIN estados e ON e.id = t.estado_id '
            . 'JOIN categorias c ON c.id = t.categoria_id WHERE ' . $where;

        $stmt = db()->prepare('SELECT c.id, c.nombre, COUNT(*) AS total' . $base
            . ' GROUP BY c.id, c.nombre ORDER BY total DESC, c.nombre ASC LIMIT 5');
        $stmt->execute($params);
        $top = $stmt->fetchAll();

        $series = [];
        $indexById = [];
        foreach ($top as $i => $fila) {
            $indexById[(int) $fila['id']] = $i;
            $series[] = [
                'label' => (string) $fila['nombre'],
                'css' => 'series-' . ($i + 1),
                'color' => 'var(--series-' . ($i + 1) . ')',
                'total' => (int) $fila['total'],
            ];
        }
        $otrosIndex = count($series);
        $series[] = [
            'label' => 'Otros',
            'css' => 'series-other',
            'color' => 'var(--series-other)',
            'total' => 0,
        ];

        $stmt = db()->prepare('SELECT MONTH(t.fecha) AS mes, t.categoria_id, COUNT(*) AS total'
            . $base . ' GROUP BY mes, t.categoria_id');
        $stmt->execute($params);
        $counts = array_fill(1, 12, array_fill(0, count($series), 0));
        $totales = array_fill(1, 12, 0);
        foreach ($stmt->fetchAll() as $fila) {
            $mes = (int) $fila['mes'];
            if ($mes < 1 || $mes > 12) {
                continue;
            }
            $idx = $indexById[(int) $fila['categoria_id']] ?? $otrosIndex;
            $cantidad = (int) $fila['total'];
            $counts[$mes][$idx] += $cantidad;
            $totales[$mes] += $cantidad;
            if ($idx === $otrosIndex) {
                $series[$otrosIndex]['total'] += $cantidad;
            }
        }

        $max = max($totales);
        $etiquetas = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
        $meses = [];
        for ($mes = 1; $mes <= 12; $mes++) {
            $partes = [];
            foreach ($series as $idx => $serie) {
                $cantidad = $counts[$mes][$idx];
                $partes[] = [
                    'count' => $cantidad,
                    'pct' => $max > 0 ? ($cantidad / $max) * 100 : 0.0,
                    'css' => $serie['css'],
                    'label' => $serie['label'],
                ];
            }
            $meses[] = [
                'num' => $mes,
                'label' => $etiquetas[$mes - 1],
                'total' => $totales[$mes],
                'parts' => $partes,
            ];
        }

        return ['months' => $meses, 'series' => $series, 'max' => $max];
    }
}

if (!function_exists('dashboard_years')) {
    /** Histórico de los últimos 4 años con datos (sin filtros), con delta anual. */
    function dashboard_years(): array
    {
        $todos = [];
        $sql = 'SELECT YEAR(t.fecha) AS anio, COUNT(*) AS total FROM tickets t '
            . 'JOIN estados e ON e.id = t.estado_id '
            . "WHERE e.nombre <> 'Cancelado' GROUP BY YEAR(t.fecha) ORDER BY anio";
        foreach (db()->query($sql)->fetchAll() as $fila) {
            $todos[(int) $fila['anio']] = (int) $fila['total'];
        }
        if ($todos === []) {
            return [];
        }

        $primero = (int) array_key_first($todos);
        $ultimo = (int) array_key_last($todos);
        $anios = [];
        for ($anio = $primero; $anio <= $ultimo; $anio++) {
            $anios[] = ['anio' => $anio, 'total' => $todos[$anio] ?? 0];
        }
        $max = max(array_column($anios, 'total'));

        foreach ($anios as &$fila) {
            $anio = (int) $fila['anio'];
            $anterior = $todos[$anio - 1] ?? 0;
            $fila['pct'] = $max > 0 ? ($fila['total'] / $max) * 100 : 0.0;
            $fila['delta'] = $anterior > 0 ? (($fila['total'] - $anterior) / $anterior) * 100 : null;
        }
        unset($fila);

        return $anios;
    }
}

if (!function_exists('dashboard_priorities')) {
    /** Conteo por prioridad con el color_hex guardado en la DB. */
    function dashboard_priorities(array $filters): array
    {
        [$where, $params] = ticket_filters_where($filters);
        $stmt = db()->prepare(
            'SELECT p.nombre, p.color_hex, COUNT(*) AS total FROM tickets t '
            . 'JOIN estados e ON e.id = t.estado_id '
            . 'JOIN prioridades p ON p.id = t.prioridad_id WHERE ' . $where
            . ' GROUP BY p.id, p.nombre, p.color_hex ORDER BY total DESC, p.nombre ASC'
        );
        $stmt->execute($params);
        $filas = $stmt->fetchAll();

        $total = 0;
        foreach ($filas as $fila) {
            $total += (int) $fila['total'];
        }
        $items = [];
        foreach ($filas as $fila) {
            $cantidad = (int) $fila['total'];
            $items[] = [
                'label' => (string) $fila['nombre'],
                'total' => $cantidad,
                'pct' => $total > 0 ? ($cantidad / $total) * 100 : 0.0,
                'color' => dashboard_safe_hex($fila['color_hex'] !== null ? (string) $fila['color_hex'] : null),
            ];
        }

        return ['total' => $total, 'items' => $items];
    }
}

if (!function_exists('dashboard_categories')) {
    /** Top 6 de categorías del conjunto filtrado. */
    function dashboard_categories(array $filters): array
    {
        [$where, $params] = ticket_filters_where($filters);
        $stmt = db()->prepare(
            'SELECT c.nombre, COUNT(*) AS total FROM tickets t '
            . 'JOIN estados e ON e.id = t.estado_id '
            . 'JOIN categorias c ON c.id = t.categoria_id WHERE ' . $where
            . ' GROUP BY c.id, c.nombre ORDER BY total DESC, c.nombre ASC LIMIT 6'
        );
        $stmt->execute($params);

        return dashboard_hbar_rows($stmt->fetchAll(), 1);
    }
}

if (!function_exists('dashboard_clients')) {
    /** Top 6 de clientes del conjunto filtrado. */
    function dashboard_clients(array $filters): array
    {
        [$where, $params] = ticket_filters_where($filters);
        $stmt = db()->prepare(
            'SELECT c.nombre, COUNT(*) AS total FROM tickets t '
            . 'JOIN estados e ON e.id = t.estado_id '
            . 'JOIN clientes c ON c.id = t.cliente_id WHERE ' . $where
            . ' GROUP BY c.id, c.nombre ORDER BY total DESC, c.nombre ASC LIMIT 6'
        );
        $stmt->execute($params);

        return dashboard_hbar_rows($stmt->fetchAll(), 1);
    }
}

if (!function_exists('dashboard_hbar_rows')) {
    /**
     * Normaliza filas [nombre,total] para barras horizontales: el ancho es
     * relativo al máximo del propio conjunto.
     */
    function dashboard_hbar_rows(array $rows, int $seriesBase = 1): array
    {
        $items = [];
        $max = 0;
        foreach ($rows as $fila) {
            $total = (int) ($fila['total'] ?? 0);
            $items[] = ['label' => (string) ($fila['nombre'] ?? ''), 'total' => $total];
            $max = max($max, $total);
        }
        foreach ($items as &$item) {
            $item['pct'] = $max > 0 ? ($item['total'] / $max) * 100 : 0.0;
            $item['css'] = 'series-' . min(5, max(1, $seriesBase));
        }
        unset($item);

        return ['items' => $items, 'max' => $max];
    }
}

/* ------------------------------------------------------------------------- *
 * Dashboard v3 (WP-82a — contrato § 13.4 y brief § 4.1).
 *
 * Las funciones nuevas trabajan sobre un "período" que se deriva de los
 * filtros: desde/hasta explícitos, año, o —si no hay rango— los últimos 30
 * días. Los tickets "creados" se cuentan por t.fecha con
 * ticket_filters_where(); los "finalizados" se cuentan por su fecha de
 * resolución efectiva (fecha_cierre para Cerrado, fecha_resolucion para
 * Resuelto) aplicando los mismos filtros de cliente/categoría/prioridad/estado
 * pero **sin** el filtro de fecha de creación (ni el tab "recientes").
 * Todas las consultas son agregadas y con parámetros preparados: sin N+1.
 * ------------------------------------------------------------------------- */

if (!function_exists('dashboard_default_period')) {
    /** Período por defecto del dashboard v3: últimos 30 días (inclusivos). */
    function dashboard_default_period(): array
    {
        $hoy = new DateTimeImmutable('today');

        return [
            'preset' => '30d',
            'label' => 'Últimos 30 días',
            'desde' => $hoy->modify('-29 days')->format('Y-m-d'),
            'hasta' => $hoy->format('Y-m-d'),
            'days' => 30,
        ];
    }
}

if (!function_exists('dashboard_period_range')) {
    /**
     * Rango efectivo del dashboard.
     *
     * Prioridad: desde/hasta explícitos > year > últimos 30 días.
     * Devuelve desde, hasta (Y-m-d), days (inclusivo, mínimo 1), preset
     * ('custom'|'year'|'30d'), label y default (true cuando se aplicó el
     * período por defecto).
     */
    function dashboard_period_range(array $filters): array
    {
        $hoy = (new DateTimeImmutable('today'))->format('Y-m-d');
        $desdeRaw = ticket_valid_date($filters['desde'] ?? null);
        $hastaRaw = ticket_valid_date($filters['hasta'] ?? null);
        $year = null;
        if (isset($filters['year']) && is_scalar($filters['year']) && !is_bool($filters['year'])) {
            $candidate = (int) $filters['year'];
            if ($candidate >= 2000 && $candidate <= 2100) {
                $year = $candidate;
            }
        }

        if ($desdeRaw !== null || $hastaRaw !== null) {
            $desde = $desdeRaw ?? $hastaRaw;
            $hasta = $hastaRaw ?? $hoy;
            if ($hasta < $desde) {
                [$desde, $hasta] = [$hasta, $desde];
            }
            $preset = 'custom';
            $label = $desde . ' al ' . $hasta;
        } elseif ($year !== null) {
            $desde = sprintf('%04d-01-01', $year);
            $hasta = sprintf('%04d-12-31', $year);
            if ($hasta > $hoy) {
                $hasta = $hoy;
            }
            if ($hasta < $desde) {
                $hasta = $desde;
            }
            $preset = 'year';
            $label = (int) date('Y') === $year ? 'Este año' : 'Año ' . $year;
        } else {
            $default = dashboard_default_period();
            $desde = (string) $default['desde'];
            $hasta = (string) $default['hasta'];
            $preset = '30d';
            $label = (string) $default['label'];
        }

        $inicio = DateTimeImmutable::createFromFormat('!Y-m-d', $desde);
        $fin = DateTimeImmutable::createFromFormat('!Y-m-d', $hasta);
        if (!$inicio instanceof DateTimeImmutable || !$fin instanceof DateTimeImmutable) {
            $default = dashboard_default_period();
            $desde = (string) $default['desde'];
            $hasta = (string) $default['hasta'];
            $inicio = DateTimeImmutable::createFromFormat('!Y-m-d', $desde);
            $fin = DateTimeImmutable::createFromFormat('!Y-m-d', $hasta);
            $preset = '30d';
            $label = (string) $default['label'];
        }
        $days = max(1, (int) $inicio->diff($fin)->format('%a') + 1);

        return [
            'desde' => $desde,
            'hasta' => $hasta,
            'days' => $days,
            'preset' => $preset,
            'label' => $label,
            'default' => $preset === '30d',
        ];
    }
}

if (!function_exists('dashboard_creation_filters')) {
    /**
     * Filtros para la serie de "creados": el período se aplica sobre t.fecha.
     * Se ignoran year (ya cubierto por el rango) y tab (el dashboard v3 no
     * usa tabs; "recientes" volvería a filtrar por fecha de creación).
     */
    function dashboard_creation_filters(array $filters, array $range): array
    {
        $result = $filters;
        unset($result['year'], $result['tab']);
        $result['desde'] = (string) ($range['desde'] ?? '');
        $result['hasta'] = (string) ($range['hasta'] ?? '');

        return $result;
    }
}

if (!function_exists('dashboard_resolution_date_sql')) {
    /**
     * Fecha de resolución efectiva: fecha_cierre para Cerrado (con fallback a
     * fecha_resolucion) y fecha_resolucion para el resto (Resuelto).
     */
    function dashboard_resolution_date_sql(): string
    {
        return "CASE WHEN e.nombre = 'Cerrado' THEN COALESCE(t.fecha_cierre, t.fecha_resolucion) "
            . 'ELSE t.fecha_resolucion END';
    }
}

if (!function_exists('dashboard_finalized_where')) {
    /**
     * WHERE para finalizados del período, sin filtro de fecha de creación.
     * Devuelve [fragmento WHERE, parámetros]. Requiere los joins de estados
     * (e) y clientes (c) que usa ticket_filters_where para q.
     */
    function dashboard_finalized_where(array $filters, array $range): array
    {
        $result = $filters;
        unset($result['year'], $result['desde'], $result['hasta'], $result['tab']);
        [$where, $params] = ticket_filters_where($result);
        $where .= " AND e.nombre IN ('Resuelto', 'Cerrado')"
            . ' AND ' . dashboard_resolution_date_sql() . ' BETWEEN ? AND ?';
        $params[] = (string) ($range['desde'] ?? '');
        $params[] = (string) ($range['hasta'] ?? '');

        return [$where, $params];
    }
}

if (!function_exists('dashboard_open_now')) {
    /**
     * Abiertos ahora: total global de tickets en estados no finales, desglose
     * por estado (orden de estados.orden) y antigüedad del más viejo en días hábiles.
     *
     * Claves: total, by_estado[id,nombre,color_hex,total], oldest_days.
     */
    function dashboard_open_now(): array
    {
        $stmt = db()->query(
            'SELECT e.id, e.nombre, e.color_hex, COUNT(t.id) AS total '
            . 'FROM estados e LEFT JOIN tickets t ON t.estado_id = e.id '
            . 'WHERE e.es_final = 0 GROUP BY e.id, e.nombre, e.color_hex, e.orden '
            . 'ORDER BY e.orden ASC, e.nombre ASC'
        );
        $byEstado = [];
        $total = 0;
        foreach ($stmt->fetchAll() as $fila) {
            $cantidad = (int) ($fila['total'] ?? 0);
            $total += $cantidad;
            $byEstado[] = [
                'id' => (int) ($fila['id'] ?? 0),
                'nombre' => (string) ($fila['nombre'] ?? ''),
                'color_hex' => dashboard_safe_hex($fila['color_hex'] !== null ? (string) $fila['color_hex'] : null),
                'total' => $cantidad,
            ];
        }

        $oldest = db()->query(
            'SELECT MIN(t.fecha) FROM tickets t '
            . 'JOIN estados e ON e.id = t.estado_id WHERE e.es_final = 0'
        )->fetchColumn();
        $oldestDays = null;
        if (is_string($oldest) && $oldest !== '') {
            $hoy = (new DateTimeImmutable('today'))->format('Y-m-d');
            $oldestDays = ticket_business_days_between($oldest, $hoy);
        }

        return ['total' => $total, 'by_estado' => $byEstado, 'oldest_days' => $oldestDays];
    }
}

if (!function_exists('dashboard_period_stats')) {
    /**
     * KPIs del período filtrado.
     *
     * Claves: creados, finalizados, resueltos, cerrados, finalizados_pct,
     * tiempo_medio, tiempo_mediana, tiempo_n, dias, dias_habiles, promedio_diario.
     * dias es el calendario del período; dias_habiles y promedio_diario usan
     * días hábiles (sin sáb/dom/feriados); el porcentaje se expresa 0–100,
     * igual que dashboard_stats().
     */
    function dashboard_period_stats(array $filters): array
    {
        $range = dashboard_period_range($filters);
        $dias = (int) $range['days'];
        // Divisor del promedio: días hábiles del período (sin sáb/dom/feriados).
        $diasHabiles = max(1, ticket_business_days_inclusive(
            (string) $range['desde'],
            (string) $range['hasta']
        ));

        [$where, $params] = ticket_filters_where(dashboard_creation_filters($filters, $range));
        $stmt = db()->prepare(
            'SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id '
            . 'JOIN clientes c ON c.id = t.cliente_id WHERE ' . $where
        );
        $stmt->execute($params);
        $creados = (int) $stmt->fetchColumn();

        [$finalWhere, $finalParams] = dashboard_finalized_where($filters, $range);
        $base = ' FROM tickets t JOIN estados e ON e.id = t.estado_id '
            . 'JOIN clientes c ON c.id = t.cliente_id WHERE ' . $finalWhere;
        $stmt = db()->prepare(
            'SELECT SUM(CASE WHEN e.nombre = \'Resuelto\' THEN 1 ELSE 0 END) AS resueltos, '
            . "SUM(CASE WHEN e.nombre = 'Cerrado' THEN 1 ELSE 0 END) AS cerrados" . $base
        );
        $stmt->execute($finalParams);
        $fila = $stmt->fetch();
        $resueltos = (int) ($fila['resueltos'] ?? 0);
        $cerrados = (int) ($fila['cerrados'] ?? 0);
        $finalizados = $resueltos + $cerrados;

        // Días hábiles de resolución de los finalizados del período
        // (una sola consulta; sin sábados, domingos ni feriados).
        $stmt = db()->prepare(
            'SELECT t.fecha, t.fecha_resolucion' . $base
            . ' AND t.fecha_resolucion IS NOT NULL'
        );
        $stmt->execute($finalParams);
        $diasResolucion = [];
        foreach ($stmt->fetchAll() as $fila) {
            $valor = ticket_business_days_between(
                (string) ($fila['fecha'] ?? ''),
                (string) ($fila['fecha_resolucion'] ?? '')
            );
            if ($valor !== null) {
                $diasResolucion[] = $valor;
            }
        }
        sort($diasResolucion);
        $tiempoN = count($diasResolucion);
        $medio = $tiempoN > 0 ? (float) (array_sum($diasResolucion) / $tiempoN) : null;
        $mediana = null;
        if ($tiempoN > 0) {
            $mitad = intdiv($tiempoN, 2);
            $mediana = $tiempoN % 2 === 1
                ? (float) $diasResolucion[$mitad]
                : (float) (($diasResolucion[$mitad - 1] + $diasResolucion[$mitad]) / 2);
        }

        return [
            'creados' => $creados,
            'finalizados' => $finalizados,
            'resueltos' => $resueltos,
            'cerrados' => $cerrados,
            'finalizados_pct' => $creados > 0 ? ($finalizados / $creados) * 100 : 0.0,
            'tiempo_medio' => $medio,
            'tiempo_mediana' => $mediana,
            'tiempo_n' => $tiempoN,
            'dias' => $dias,
            'dias_habiles' => $diasHabiles,
            'promedio_diario' => (float) ($creados / $diasHabiles),
        ];
    }
}

if (!function_exists('dashboard_daily')) {
    /**
     * Pulso diario: creados vs finalizados. Hasta 120 días un punto por día
     * (clave Y-m-d, etiqueta dd/mm); más de 120 días, un punto por mes
     * (clave YYYY-MM, etiqueta Mmm). Se incluyen los días/meses sin datos.
     *
     * Claves: bucket, days[key,label,creados,finalizados], max.
     */
    function dashboard_daily(array $filters): array
    {
        $range = dashboard_period_range($filters);
        $bucket = (int) $range['days'] <= 120 ? 'day' : 'month';
        $creadosExpr = $bucket === 'day' ? 'DATE(t.fecha)' : "DATE_FORMAT(t.fecha, '%Y-%m')";
        $resExpr = dashboard_resolution_date_sql();
        $finalizadosExpr = $bucket === 'day'
            ? 'DATE(' . $resExpr . ')'
            : "DATE_FORMAT(" . $resExpr . ", '%Y-%m')";

        $joins = ' FROM tickets t JOIN estados e ON e.id = t.estado_id '
            . 'JOIN clientes c ON c.id = t.cliente_id ';

        [$where, $params] = ticket_filters_where(dashboard_creation_filters($filters, $range));
        $stmt = db()->prepare('SELECT ' . $creadosExpr . ' AS clave, COUNT(*) AS total'
            . $joins . 'WHERE ' . $where . ' GROUP BY clave');
        $stmt->execute($params);
        $creadosPorClave = [];
        foreach ($stmt->fetchAll() as $fila) {
            $creadosPorClave[(string) $fila['clave']] = (int) $fila['total'];
        }

        [$finalWhere, $finalParams] = dashboard_finalized_where($filters, $range);
        $stmt = db()->prepare('SELECT ' . $finalizadosExpr . ' AS clave, COUNT(*) AS total'
            . $joins . 'WHERE ' . $finalWhere . ' GROUP BY clave');
        $stmt->execute($finalParams);
        $finalizadosPorClave = [];
        foreach ($stmt->fetchAll() as $fila) {
            $finalizadosPorClave[(string) $fila['clave']] = (int) $fila['total'];
        }

        $meses = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
        $inicio = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $range['desde']);
        $fin = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $range['hasta']);
        $puntos = [];
        $max = 0;

        if ($bucket === 'day') {
            for ($cursor = $inicio; $cursor !== false && $cursor <= $fin; $cursor = $cursor->modify('+1 day')) {
                $clave = $cursor->format('Y-m-d');
                $creados = (int) ($creadosPorClave[$clave] ?? 0);
                $finalizados = (int) ($finalizadosPorClave[$clave] ?? 0);
                $max = max($max, $creados, $finalizados);
                $puntos[] = [
                    'key' => $clave,
                    'label' => $cursor->format('d/m'),
                    'creados' => $creados,
                    'finalizados' => $finalizados,
                ];
            }
        } else {
            $primerMes = DateTimeImmutable::createFromFormat('!Y-m-d', substr((string) $range['desde'], 0, 7) . '-01');
            $ultimoMes = DateTimeImmutable::createFromFormat('!Y-m-d', substr((string) $range['hasta'], 0, 7) . '-01');
            for ($cursor = $primerMes; $cursor !== false && $cursor <= $ultimoMes; $cursor = $cursor->modify('+1 month')) {
                $clave = $cursor->format('Y-m');
                $creados = (int) ($creadosPorClave[$clave] ?? 0);
                $finalizados = (int) ($finalizadosPorClave[$clave] ?? 0);
                $max = max($max, $creados, $finalizados);
                $puntos[] = [
                    'key' => $clave,
                    'label' => $meses[(int) $cursor->format('n') - 1],
                    'creados' => $creados,
                    'finalizados' => $finalizados,
                ];
            }
        }

        return ['bucket' => $bucket, 'days' => $puntos, 'max' => $max];
    }
}

if (!function_exists('dashboard_status')) {
    /**
     * Tickets creados en el período agrupados por estado actual.
     * Claves por fila: id, nombre, color_hex, total, pct (0–100 sobre el
     * total creado del período). Orden por estados.orden.
     */
    function dashboard_status(array $filters): array
    {
        $range = dashboard_period_range($filters);
        [$where, $params] = ticket_filters_where(dashboard_creation_filters($filters, $range));
        $stmt = db()->prepare(
            'SELECT e.id, e.nombre, e.color_hex, COUNT(*) AS total FROM tickets t '
            . 'JOIN estados e ON e.id = t.estado_id '
            . 'JOIN clientes c ON c.id = t.cliente_id WHERE ' . $where
            . ' GROUP BY e.id, e.nombre, e.color_hex, e.orden ORDER BY e.orden ASC, e.nombre ASC'
        );
        $stmt->execute($params);
        $filas = $stmt->fetchAll();

        $total = 0;
        foreach ($filas as $fila) {
            $total += (int) ($fila['total'] ?? 0);
        }
        $items = [];
        foreach ($filas as $fila) {
            $cantidad = (int) ($fila['total'] ?? 0);
            $items[] = [
                'id' => (int) ($fila['id'] ?? 0),
                'nombre' => (string) ($fila['nombre'] ?? ''),
                'color_hex' => dashboard_safe_hex($fila['color_hex'] !== null ? (string) $fila['color_hex'] : null),
                'total' => $cantidad,
                'pct' => $total > 0 ? ($cantidad / $total) * 100 : 0.0,
            ];
        }

        return $items;
    }
}

if (!function_exists('dashboard_recent_activity')) {
    /**
     * Últimos comentarios/eventos de ticket_comentarios (1–20).
     * Claves: id, ticket_id, titulo, usuario, tipo, comentario, creado_en.
     * usuario = username o 'Sistema' cuando no hay usuario (ej. cierre auto).
     */
    function dashboard_recent_activity(int $limit = 6): array
    {
        $limit = max(1, min($limit, 20));
        $stmt = db()->prepare(
            'SELECT tc.id, tc.ticket_id, t.titulo, COALESCE(u.username, \'Sistema\') AS usuario, '
            . 'tc.tipo, tc.comentario, tc.creado_en FROM ticket_comentarios tc '
            . 'JOIN tickets t ON t.id = tc.ticket_id '
            . 'JOIN estados e ON e.id = t.estado_id '
            . 'LEFT JOIN usuarios u ON u.id = tc.usuario_id '
            . "WHERE e.nombre <> 'Cancelado' "
            . 'ORDER BY tc.creado_en DESC, tc.id DESC LIMIT ?'
        );
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();

        $items = [];
        foreach ($stmt->fetchAll() as $fila) {
            $items[] = [
                'id' => (int) ($fila['id'] ?? 0),
                'ticket_id' => (string) ($fila['ticket_id'] ?? ''),
                'titulo' => (string) ($fila['titulo'] ?? ''),
                'usuario' => ($fila['usuario'] ?? null) === null ? null : (string) $fila['usuario'],
                'tipo' => (string) ($fila['tipo'] ?? ''),
                'comentario' => (string) ($fila['comentario'] ?? ''),
                'creado_en' => (string) ($fila['creado_en'] ?? ''),
            ];
        }

        return $items;
    }
}
