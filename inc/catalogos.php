<?php
/**
 * Lectura de catálogos de la base. Los nombres de tabla admitidos están
 * whitelisteados: nunca se interpola un nombre arbitrario del exterior.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';

if (!function_exists('catalog_whitelist')) {
    function catalog_whitelist(): array
    {
        return ['clientes', 'categorias', 'subtipos', 'proveedores', 'canales', 'prioridades', 'estados'];
    }
}

if (!function_exists('catalog_has_activo')) {
    function catalog_has_activo(string $table): bool
    {
        return in_array($table, ['clientes', 'categorias', 'subtipos', 'proveedores', 'canales'], true);
    }
}

if (!function_exists('get_catalogo')) {
    /**
     * Filas de un catálogo. prioridades/estados no tienen columna activo:
     * en esos casos $activeOnly se ignora.
     */
    function get_catalogo(string $name, bool $activeOnly = true): array
    {
        if (!in_array($name, catalog_whitelist(), true)) {
            return [];
        }

        $sql = 'SELECT * FROM ' . $name;
        if ($activeOnly && catalog_has_activo($name)) {
            $sql .= ' WHERE activo = 1';
        }
        $sql .= $name === 'subtipos'
            ? ' ORDER BY categoria_id ASC, nombre ASC'
            : ' ORDER BY nombre ASC';

        return db()->query($sql)->fetchAll();
    }
}

if (!function_exists('get_catalogos')) {
    /** Los 7 catálogos indexados por nombre de tabla. */
    function get_catalogos(bool $activeOnly = true): array
    {
        $result = [];
        foreach (catalog_whitelist() as $name) {
            $result[$name] = get_catalogo($name, $activeOnly);
        }

        return $result;
    }
}

if (!function_exists('catalogos_clientes_para_filtros')) {
    /**
     * Clientes para los filtros históricos: activos + inactivos que tengan
     * tickets. Los inactivos se marcan con " (inactivo)" para distinguirlos.
     *
     * @return list<array<string,mixed>>
     */
    function catalogos_clientes_para_filtros(): array
    {
        $rows = get_catalogo('clientes', true);
        $inactivos = db()->query(
            'SELECT DISTINCT c.id, c.nombre, c.activo
             FROM clientes c
             JOIN tickets t ON t.cliente_id = c.id
             WHERE c.activo = 0
             ORDER BY c.nombre ASC'
        )->fetchAll();

        foreach ($inactivos as $row) {
            if (!is_array($row)) {
                continue;
            }
            $row['nombre'] = trim((string) ($row['nombre'] ?? '')) . ' (inactivo)';
            $rows[] = $row;
        }

        return $rows;
    }
}

if (!function_exists('catalog_id_by_name')) {
    /** ID por nombre exacto (la collation de la DB es case-insensitive). */
    function catalog_id_by_name(string $table, string $name, bool $activeOnly = true): ?int
    {
        if (!in_array($table, catalog_whitelist(), true)) {
            return null;
        }

        $sql = 'SELECT id FROM ' . $table . ' WHERE nombre = ?';
        if ($activeOnly && catalog_has_activo($table)) {
            $sql .= ' AND activo = 1';
        }
        $sql .= ' LIMIT 1';

        $stmt = db()->prepare($sql);
        $stmt->execute([$name]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }
}

if (!function_exists('subtipos_por_categoria')) {
    function subtipos_por_categoria(int $categoriaId, bool $activeOnly = true): array
    {
        $sql = 'SELECT * FROM subtipos WHERE categoria_id = ?';
        if ($activeOnly) {
            $sql .= ' AND activo = 1';
        }
        $sql .= ' ORDER BY nombre ASC';

        $stmt = db()->prepare($sql);
        $stmt->execute([$categoriaId]);

        return $stmt->fetchAll();
    }
}
