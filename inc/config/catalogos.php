<?php
/**
 * Configuración → Catálogos (WP-45).
 *
 * Este archivo lo incluye el router ANTES del layout: maneja exclusivamente
 * acciones POST (CSRF, validación, PRG y flash) y define helpers de lectura
 * usados por views/config/catalogos.php. No imprime absolutamente nada.
 *
 * Los nombres de tabla/columna se toman siempre de mapas fijos: nunca se
 * interpolan valores del exterior en SQL.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/csrf.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/catalogos.php';

/** Sub-tabs permitidos dentro de tab=catalogos. Whitelist estricta. */
if (!function_exists('config_catalogos_allowed')) {
    function config_catalogos_allowed(): array
    {
        return ['clientes', 'categorias', 'subtipos', 'proveedores', 'canales', 'prioridades', 'estados'];
    }
}

if (!function_exists('config_catalogos_normalize_cat')) {
    function config_catalogos_normalize_cat(mixed $raw): string
    {
        if (!is_string($raw)) {
            return 'clientes';
        }
        // Whitelist estricta y sensible a mayúsculas: cualquier otro valor
        // (incluidas variantes de caso) cae en el catálogo por defecto.
        $cat = trim($raw);

        return in_array($cat, config_catalogos_allowed(), true) ? $cat : 'clientes';
    }
}

/** Catálogo activo: el POST manda el campo cat; si no, viene por GET. */
if (!function_exists('config_catalogos_current')) {
    function config_catalogos_current(): string
    {
        $isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        $raw = $isPost && isset($_POST['cat']) ? $_POST['cat'] : ($_GET['cat'] ?? 'clientes');

        return config_catalogos_normalize_cat($raw);
    }
}

if (!function_exists('config_catalogos_labels')) {
    function config_catalogos_labels(): array
    {
        return [
            'clientes' => ['Clientes', 'cliente'],
            'categorias' => ['Categorías', 'categoría'],
            'subtipos' => ['Subtipos', 'subtipo'],
            'proveedores' => ['Proveedores', 'proveedor'],
            'canales' => ['Canales', 'canal'],
            'prioridades' => ['Prioridades', 'prioridad'],
            'estados' => ['Estados', 'estado'],
        ];
    }
}

/** Longitudes del contrato DDL (VARCHAR(100) / VARCHAR(50)). */
if (!function_exists('config_catalogos_name_limit')) {
    function config_catalogos_name_limit(string $cat): int
    {
        return in_array($cat, ['canales', 'prioridades', 'estados'], true) ? 50 : 100;
    }
}

/** Columna de tickets usada para contar el uso de cada catálogo. */
if (!function_exists('config_catalogos_usage_column')) {
    function config_catalogos_usage_column(string $cat): ?string
    {
        $map = [
            'clientes' => 'cliente_id',
            'categorias' => 'categoria_id',
            'subtipos' => 'subtipo_id',
            'proveedores' => 'proveedor_id',
            'canales' => 'canal_id',
            'prioridades' => 'prioridad_id',
            'estados' => 'estado_id',
        ];

        return $map[$cat] ?? null;
    }
}

if (!function_exists('config_catalogos_positive_id')) {
    function config_catalogos_positive_id(mixed $raw): int
    {
        if (is_int($raw) && $raw > 0) {
            return $raw;
        }
        if (!is_string($raw) || !ctype_digit(trim($raw))) {
            return 0;
        }
        $id = (int) trim($raw);

        return $id > 0 ? $id : 0;
    }
}

/** Color seguro para value="" y style="background-color: …". */
if (!function_exists('config_catalogos_safe_color')) {
    function config_catalogos_safe_color(mixed $raw): string
    {
        if (is_string($raw) && preg_match('/^#[0-9a-fA-F]{6}$/', trim($raw)) === 1) {
            return strtolower(trim($raw));
        }

        return '#4f7cff';
    }
}

/** Filas del catálogo indicado (ya whitelisteado). */
if (!function_exists('config_catalogos_rows')) {
    function config_catalogos_rows(string $cat): array
    {
        if (!in_array($cat, config_catalogos_allowed(), true)) {
            return [];
        }

        if ($cat === 'subtipos') {
            $sql = 'SELECT s.*, c.nombre AS categoria_nombre FROM subtipos s '
                . 'JOIN categorias c ON c.id = s.categoria_id '
                . 'ORDER BY s.categoria_id ASC, s.nombre ASC';
        } elseif ($cat === 'estados') {
            // v2: el workflow consume los estados en este orden; el ABM debe
            // mostrar exactamente el mismo criterio (WP-70b).
            $sql = 'SELECT * FROM estados ORDER BY orden ASC, nombre ASC';
        } else {
            $sql = 'SELECT * FROM ' . $cat . ' ORDER BY nombre ASC';
        }

        return db()->query($sql)->fetchAll();
    }
}

/** Cantidad de tickets por fila: una sola consulta COUNT agrupada. */
if (!function_exists('config_catalogos_ticket_counts')) {
    function config_catalogos_ticket_counts(string $cat): array
    {
        $column = config_catalogos_usage_column($cat);
        if ($column === null) {
            return [];
        }

        $rows = db()->query(
            'SELECT ' . $column . ' AS ref_id, COUNT(*) AS total FROM tickets GROUP BY ' . $column
        )->fetchAll();

        $counts = [];
        foreach ($rows as $row) {
            if ($row['ref_id'] !== null) {
                $counts[(int) $row['ref_id']] = (int) $row['total'];
            }
        }

        return $counts;
    }
}

/** Post/Redirect/Get con código 303. */
if (!function_exists('config_catalogos_prg')) {
    function config_catalogos_prg(string $cat): never
    {
        $url = 'configuracion.php?tab=catalogos&cat=' . rawurlencode($cat);
        if (!headers_sent()) {
            header('Location: ' . $url, true, 303);
        }
        exit;
    }
}

// ---------------------------------------------------------------------------
// Acciones POST
// ---------------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // El router ya hizo require_admin(); se repite para el caso de inclusion
    // directa del archivo. En el flujo normal no produce ninguna salida.
    require_admin();
    csrf_require();

    $cat = config_catalogos_current();
    $table = $cat; // valor de la whitelist: seguro en SQL
    $op = isset($_POST['op']) && is_string($_POST['op']) ? strtolower(trim($_POST['op'])) : '';

    $fail = static function (string $message) use ($cat): never {
        flash('error', $message);
        config_catalogos_prg($cat);
    };
    $done = static function (string $message) use ($cat): never {
        flash('ok', $message);
        config_catalogos_prg($cat);
    };

    if (!in_array($op, ['create', 'edit', 'activate', 'deactivate'], true)) {
        $fail('Acción no reconocida.');
    }

    $hasActivo = catalog_has_activo($cat);
    if (in_array($op, ['activate', 'deactivate'], true) && !$hasActivo) {
        $fail('Este catálogo no se activa ni se desactiva.');
    }

    $id = 0;
    if ($op !== 'create') {
        $id = config_catalogos_positive_id($_POST['id'] ?? null);
        if ($id <= 0) {
            $fail('El registro elegido no es válido.');
        }
    }

    $nombre = '';
    if ($op === 'create' || $op === 'edit') {
        $rawNombre = $_POST['nombre'] ?? '';
        if (!is_string($rawNombre)) {
            $fail('Ingresá un nombre válido.');
        }
        $nombre = trim((string) preg_replace('/\s+/u', ' ', $rawNombre));
        if ($nombre === '') {
            $fail('El nombre no puede estar vacío.');
        }
        $limite = config_catalogos_name_limit($cat);
        if (mb_strlen($nombre, 'UTF-8') > $limite) {
            $fail('El nombre es demasiado largo (máximo ' . $limite . ' caracteres).');
        }
    }

    $categoriaId = 0;
    if ($cat === 'subtipos' && ($op === 'create' || $op === 'edit')) {
        $categoriaId = config_catalogos_positive_id($_POST['categoria_id'] ?? null);
        if ($categoriaId <= 0) {
            $fail('Elegí una categoría válida para el subtipo.');
        }
        $stmt = db()->prepare('SELECT id FROM categorias WHERE id = ? LIMIT 1');
        $stmt->execute([$categoriaId]);
        if ($stmt->fetchColumn() === false) {
            $fail('La categoría elegida no existe.');
        }
    }

    $color = null;
    if (in_array($cat, ['prioridades', 'estados'], true) && ($op === 'create' || $op === 'edit')) {
        $rawColor = isset($_POST['color_hex']) && is_string($_POST['color_hex'])
            ? strtolower(trim($_POST['color_hex'])) : '';
        if ($rawColor !== '' && preg_match('/^#[0-9a-f]{6}$/', $rawColor) !== 1) {
            $fail('El color debe tener el formato #RRGGBB.');
        }
        if ($rawColor !== '') {
            $color = $rawColor;
        }
    }

    $esFinal = 0;
    $orden = 0;
    $bloqueaEdicion = 0;
    if ($cat === 'estados' && ($op === 'create' || $op === 'edit')) {
        // El form envía un hidden es_final=0 antes del checkbox es_final=1:
        // vale "1" solo si el checkbox quedó tildado.
        $rawFinal = $_POST['es_final'] ?? null;
        $esFinal = (is_string($rawFinal) || is_int($rawFinal)) && (string) $rawFinal === '1' ? 1 : 0;

        // orden: entero obligatorio entre 1 y 255 (estados.orden es TINYINT).
        $rawOrden = $_POST['orden'] ?? null;
        if ((!is_string($rawOrden) && !is_int($rawOrden))
            || !ctype_digit(trim((string) $rawOrden))) {
            $fail('Ingresá un orden válido (entre 1 y 255).');
        }
        $orden = (int) trim((string) $rawOrden);
        if ($orden < 1 || $orden > 255) {
            $fail('El orden debe estar entre 1 y 255.');
        }

        // Mismo patrón que es_final: hidden 0 + checkbox 1.
        $rawBloquea = $_POST['bloquea_edicion'] ?? null;
        $bloqueaEdicion = (is_string($rawBloquea) || is_int($rawBloquea))
            && (string) $rawBloquea === '1' ? 1 : 0;
    }

    try {
        if ($op !== 'create') {
            $stmt = db()->prepare('SELECT id FROM ' . $table . ' WHERE id = ? LIMIT 1');
            $stmt->execute([$id]);
            if ($stmt->fetchColumn() === false) {
                $fail('El registro ya no existe.');
            }
        }

        if ($op === 'create' || $op === 'edit') {
            $dupSql = 'SELECT id FROM ' . $table . ' WHERE nombre = ?';
            $params = [$nombre];
            if ($cat === 'subtipos') {
                $dupSql .= ' AND categoria_id = ?';
                $params[] = $categoriaId;
            }
            if ($op === 'edit') {
                $dupSql .= ' AND id <> ?';
                $params[] = $id;
            }
            $dupSql .= ' LIMIT 1';
            $stmt = db()->prepare($dupSql);
            $stmt->execute($params);
            if ($stmt->fetchColumn() !== false) {
                $fail('Ya existe un registro con ese nombre'
                    . ($cat === 'subtipos' ? ' en la categoría elegida' : '') . '.');
            }
        }

        if ($op === 'create') {
            if ($cat === 'subtipos') {
                $stmt = db()->prepare('INSERT INTO subtipos (categoria_id, nombre, activo) VALUES (?, ?, 1)');
                $stmt->execute([$categoriaId, $nombre]);
            } elseif ($hasActivo) {
                $stmt = db()->prepare('INSERT INTO ' . $table . ' (nombre, activo) VALUES (?, 1)');
                $stmt->execute([$nombre]);
            } elseif ($cat === 'estados') {
                $stmt = db()->prepare(
                    'INSERT INTO estados (nombre, orden, es_final, bloquea_edicion, color_hex) '
                    . 'VALUES (?, ?, ?, ?, ?)'
                );
                $stmt->execute([$nombre, $orden, $esFinal, $bloqueaEdicion, $color]);
            } else {
                $stmt = db()->prepare('INSERT INTO prioridades (nombre, color_hex) VALUES (?, ?)');
                $stmt->execute([$nombre, $color]);
            }
        } elseif ($op === 'edit') {
            if ($cat === 'subtipos') {
                $stmt = db()->prepare('UPDATE subtipos SET nombre = ?, categoria_id = ? WHERE id = ?');
                $stmt->execute([$nombre, $categoriaId, $id]);
            } elseif ($hasActivo) {
                $stmt = db()->prepare('UPDATE ' . $table . ' SET nombre = ? WHERE id = ?');
                $stmt->execute([$nombre, $id]);
            } elseif ($cat === 'estados') {
                $stmt = db()->prepare(
                    'UPDATE estados SET nombre = ?, orden = ?, color_hex = ?, es_final = ?, '
                    . 'bloquea_edicion = ? WHERE id = ?'
                );
                $stmt->execute([$nombre, $orden, $color, $esFinal, $bloqueaEdicion, $id]);
            } else {
                $stmt = db()->prepare('UPDATE prioridades SET nombre = ?, color_hex = ? WHERE id = ?');
                $stmt->execute([$nombre, $color, $id]);
            }
        } else {
            // activate / deactivate: soft delete, nunca borrado físico.
            $activo = $op === 'activate' ? 1 : 0;
            $stmt = db()->prepare('UPDATE ' . $table . ' SET activo = ? WHERE id = ?');
            $stmt->execute([$activo, $id]);
        }
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            $fail('Ya existe un registro con ese nombre.');
        }
        $fail('No se pudo guardar el cambio. Intentá de nuevo.');
    } catch (Throwable $e) {
        $fail('No se pudo guardar el cambio. Intentá de nuevo.');
    }

    $labels = config_catalogos_labels();
    $singular = $labels[$cat][1] ?? 'registro';
    $verbs = [
        'create' => 'agregado',
        'edit' => 'actualizado',
        'activate' => 'activado',
        'deactivate' => 'desactivado',
    ];
    $done(ucfirst($singular) . ' ' . ($verbs[$op] ?? 'guardado') . ' correctamente.');
}
