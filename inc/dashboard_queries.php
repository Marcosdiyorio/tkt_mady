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
        $rows = db()->query('SELECT DISTINCT YEAR(fecha) AS anio FROM tickets ORDER BY anio DESC')
            ->fetchAll(PDO::FETCH_COLUMN);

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

        // Tiempos de resolución de los tickets finales con fecha de resolución.
        $sqlTiempos = 'SELECT DATEDIFF(t.fecha_resolucion, t.fecha) AS dias '
            . 'FROM tickets t JOIN estados e ON e.id = t.estado_id WHERE ' . $where
            . ' AND e.es_final = 1 AND t.fecha_resolucion IS NOT NULL ORDER BY dias ASC';
        $stmt = db()->prepare($sqlTiempos);
        $stmt->execute($params);
        $dias = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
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
            $maxAnio = db()->query('SELECT MAX(YEAR(fecha)) FROM tickets')->fetchColumn();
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
        $filas = db()->query(
            'SELECT YEAR(fecha) AS anio, COUNT(*) AS total FROM tickets GROUP BY YEAR(fecha) ORDER BY anio DESC LIMIT 4'
        )->fetchAll();
        if ($filas === []) {
            return [];
        }

        $todos = [];
        foreach (db()->query('SELECT YEAR(fecha) AS anio, COUNT(*) AS total FROM tickets GROUP BY YEAR(fecha) ORDER BY anio')->fetchAll() as $fila) {
            $todos[(int) $fila['anio']] = (int) $fila['total'];
        }

        $ultimo = (int) $filas[0]['anio'];
        $primero = $ultimo - 3;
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
