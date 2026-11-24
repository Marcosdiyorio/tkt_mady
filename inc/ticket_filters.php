<?php
/**
 * Filtros, orden y lectura listada de tickets (contrato § 5.4 / § 4.7).
 * Reutilizable desde dashboard, export y cualquier otra pantalla.
 */

declare(strict_types=1);

require_once __DIR__ . '/tickets.php';

if (!function_exists('ticket_filter_int_value')) {
    /** Entero dentro de [min,max]; null si no es válido. */
    function ticket_filter_int_value(mixed $value, int $min, int $max): ?int
    {
        if (!is_scalar($value) || is_bool($value)) {
            return null;
        }
        $text = trim((string) $value);
        if ($text === '' || preg_match('/^-?[0-9]+$/', $text) !== 1) {
            return null;
        }
        $int = (int) $text;

        return $int >= $min && $int <= $max ? $int : null;
    }
}

if (!function_exists('ticket_filters_from_request')) {
    /**
     * Sanitiza los filtros del request. $query=null usa $_GET.
     * per_page es fijo (25) según contrato.
     */
    function ticket_filters_from_request(?array $query = null): array
    {
        $q = $query ?? $_GET;
        $tab = isset($q['tab']) && is_scalar($q['tab']) ? trim((string) $q['tab']) : 'todos';
        if (!in_array($tab, ['todos', 'pendientes', 'recientes'], true)) {
            $tab = 'todos';
        }

        return [
            'year' => isset($q['year']) ? ticket_filter_int_value($q['year'], 2000, 2100) : null,
            'desde' => isset($q['desde']) ? ticket_valid_date($q['desde']) : null,
            'hasta' => isset($q['hasta']) ? ticket_valid_date($q['hasta']) : null,
            'cliente_id' => isset($q['cliente_id']) ? ticket_filter_int_value($q['cliente_id'], 1, PHP_INT_MAX) : null,
            'categoria_id' => isset($q['categoria_id']) ? ticket_filter_int_value($q['categoria_id'], 1, PHP_INT_MAX) : null,
            'prioridad_id' => isset($q['prioridad_id']) ? ticket_filter_int_value($q['prioridad_id'], 1, PHP_INT_MAX) : null,
            'estado_id' => isset($q['estado_id']) ? ticket_filter_int_value($q['estado_id'], 1, PHP_INT_MAX) : null,
            'tab' => $tab,
            'page' => isset($q['page']) ? (ticket_filter_int_value($q['page'], 1, PHP_INT_MAX) ?? 1) : 1,
            'per_page' => 25,
        ];
    }
}

if (!function_exists('ticket_filters_where')) {
    /**
     * Devuelve [fragmento WHERE (sin la palabra WHERE), parámetros preparados].
     * Alias disponibles: t (tickets), e (estados).
     */
    function ticket_filters_where(array $filters): array
    {
        $parts = ['1=1'];
        $params = [];

        if (!empty($filters['year'])) {
            $parts[] = 'YEAR(t.fecha) = ?';
            $params[] = (int) $filters['year'];
        }
        if (!empty($filters['desde'])) {
            $parts[] = 't.fecha >= ?';
            $params[] = (string) $filters['desde'];
        }
        if (!empty($filters['hasta'])) {
            $parts[] = 't.fecha <= ?';
            $params[] = (string) $filters['hasta'];
        }
        foreach (['cliente_id', 'categoria_id', 'prioridad_id', 'estado_id'] as $key) {
            if (!empty($filters[$key])) {
                $parts[] = 't.' . $key . ' = ?';
                $params[] = (int) $filters[$key];
            }
        }

        $tab = (string) ($filters['tab'] ?? 'todos');
        if ($tab === 'pendientes') {
            $parts[] = 'e.es_final = 0';
        } elseif ($tab === 'recientes') {
            $parts[] = 't.fecha >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)';
        }

        return [implode(' AND ', $parts), $params];
    }
}

if (!function_exists('ticket_order_sql')) {
    /** Pendientes primero, prioridad Alta/Media/Normal, fecha/hora/ID desc. */
    function ticket_order_sql(): string
    {
        return "e.es_final ASC, CASE p.nombre WHEN 'Alta' THEN 1 WHEN 'Media' THEN 2 ELSE 3 END, "
            . 't.fecha DESC, t.hora DESC, t.id DESC';
    }
}

if (!function_exists('ticket_base_select')) {
    /** SELECT + joins base; las mismas columnas que ticket_fetch(). */
    function ticket_base_select(): string
    {
        return ticket_select_sql();
    }
}

if (!function_exists('ticket_fetch_list')) {
    /** Lista paginada. LIMIT/OFFSET son enteros validados (no vienen del request). */
    function ticket_fetch_list(array $filters, int $limit = 25, int $offset = 0): array
    {
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);
        [$where, $params] = ticket_filters_where($filters);

        $sql = ticket_base_select() . ' WHERE ' . $where
            . ' ORDER BY ' . ticket_order_sql()
            . ' LIMIT ' . $limit . ' OFFSET ' . $offset;

        $stmt = db()->prepare($sql);
        $stmt->execute($params);

        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = ticket_normalize_row($row);
        }

        return $rows;
    }
}

if (!function_exists('ticket_count')) {
    /** Cantidad de tickets que matchean los filtros, sin paginación. */
    function ticket_count(array $filters): int
    {
        [$where, $params] = ticket_filters_where($filters);
        $sql = 'SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id WHERE ' . $where;
        $stmt = db()->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }
}

if (!function_exists('ticket_fetch_all')) {
    /** Todos los tickets que matchean los filtros (export, sin límite). */
    function ticket_fetch_all(array $filters): array
    {
        [$where, $params] = ticket_filters_where($filters);
        $sql = ticket_base_select() . ' WHERE ' . $where . ' ORDER BY ' . ticket_order_sql();

        $stmt = db()->prepare($sql);
        $stmt->execute($params);

        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = ticket_normalize_row($row);
        }

        return $rows;
    }
}
