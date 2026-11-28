<?php
/**
 * Filtros, orden y lectura listada de tickets (contrato § 5.4, § 4.7 y § 12.4).
 * Reutilizable desde dashboard, export, Tickets y cualquier otra pantalla.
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
        $params = $query ?? $_GET;
        $tab = isset($params['tab']) && is_scalar($params['tab']) ? trim((string) $params['tab']) : 'todos';
        $tabs = ['todos', 'abiertos', 'resueltos', 'cerrados', 'pendientes', 'recientes'];
        if (!in_array($tab, $tabs, true)) {
            $tab = 'todos';
        }

        // Texto libre: trim, sin caracteres de control, máximo 100 caracteres.
        $texto = null;
        if (isset($params['q']) && is_scalar($params['q']) && !is_bool($params['q'])) {
            $texto = trim((string) $params['q']);
            $texto = preg_replace('/[\x00-\x1F\x7F]/', '', $texto) ?? '';
            $texto = function_exists('mb_substr')
                ? mb_substr($texto, 0, 100, 'UTF-8')
                : substr($texto, 0, 100);
            $texto = trim($texto);
            if ($texto === '') {
                $texto = null;
            }
        }

        return [
            'q' => $texto,
            'year' => isset($params['year']) ? ticket_filter_int_value($params['year'], 2000, 2100) : null,
            'desde' => isset($params['desde']) ? ticket_valid_date($params['desde']) : null,
            'hasta' => isset($params['hasta']) ? ticket_valid_date($params['hasta']) : null,
            'cliente_id' => isset($params['cliente_id']) ? ticket_filter_int_value($params['cliente_id'], 1, PHP_INT_MAX) : null,
            'categoria_id' => isset($params['categoria_id']) ? ticket_filter_int_value($params['categoria_id'], 1, PHP_INT_MAX) : null,
            'prioridad_id' => isset($params['prioridad_id']) ? ticket_filter_int_value($params['prioridad_id'], 1, PHP_INT_MAX) : null,
            'estado_id' => isset($params['estado_id']) ? ticket_filter_int_value($params['estado_id'], 1, PHP_INT_MAX) : null,
            'tab' => $tab,
            'page' => isset($params['page']) ? (ticket_filter_int_value($params['page'], 1, PHP_INT_MAX) ?? 1) : 1,
            'per_page' => 25,
        ];
    }
}

if (!function_exists('ticket_filters_where')) {
    /**
     * Devuelve [fragmento WHERE (sin la palabra WHERE), parámetros preparados].
     * Alias disponibles: t (tickets), e (estados) y c (clientes, para q).
     * El fragmento requiere el join de clientes con alias c cuando q está activo.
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

        if (!empty($filters['q']) && is_scalar($filters['q'])) {
            $texto = trim((string) $filters['q']);
            $texto = function_exists('mb_substr')
                ? mb_substr($texto, 0, 100, 'UTF-8')
                : substr($texto, 0, 100);
            if ($texto !== '') {
                $like = '%' . $texto . '%';
                $parts[] = '(t.id LIKE ? OR t.titulo LIKE ? OR t.detalle LIKE ? OR c.nombre LIKE ?)';
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }
        }

        $tab = (string) ($filters['tab'] ?? 'todos');
        if ($tab === 'abiertos' || $tab === 'pendientes') {
            $parts[] = 'e.es_final = 0';
        } elseif ($tab === 'resueltos') {
            $parts[] = "e.nombre = 'Resuelto'";
        } elseif ($tab === 'cerrados') {
            $parts[] = "e.nombre = 'Cerrado'";
        } elseif ($tab === 'recientes') {
            $parts[] = 't.fecha >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)';
        }

        // Cancelado es borrado lógico (contrato § 15): se excluye por defecto.
        // La única excepción es el flag interno de Tickets → Todos para admin;
        // nunca viene del request (ticket_filters_from_request no lo acepta).
        $incluirCancelados = !empty($filters['incluir_cancelados']) && $tab === 'todos';
        if (!$incluirCancelados) {
            $parts[] = "e.nombre <> 'Cancelado'";
        }

        return [implode(' AND ', $parts), $params];
    }
}

if (!function_exists('ticket_order_sql')) {
    /** Orden de la lista v2 (contrato § 12.4): abiertos, Resuelto, Cerrado, Cancelado. */
    function ticket_order_sql(): string
    {
        return "CASE e.nombre WHEN 'Resuelto' THEN 1 WHEN 'Cerrado' THEN 2 WHEN 'Cancelado' THEN 3 ELSE 0 END ASC, "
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
        // JOIN de clientes con alias c: necesario para la búsqueda por nombre (q).
        // clientes.id es PK, así que el join no duplica filas.
        $sql = 'SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id '
            . 'JOIN clientes c ON c.id = t.cliente_id WHERE ' . $where;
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
