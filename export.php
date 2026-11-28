<?php
/**
 * tkt Mady — exportación de tickets (WP-43b / WP-72).
 * Contrato: docs/contratos.md § 4.7, § 7 y § 12.4.
 * v2 agrega "Cierre programado" y "Fecha cierre" (19 columnas).
 *
 * GET /export.php
 *   Filtros idénticos a tickets.php + `tab`, procesados por
 *   ticket_filters_from_request($_GET). `formato=xlsx` (default) o `csv`.
 *   Sin paginación: se usan todas las filas de ticket_fetch_all().
 *
 * La respuesta es siempre un archivo adjunto (nunca HTML). Si no hay
 * ZipArchive se cae a CSV con BOM, sin exponer el motivo al navegador.
 */

declare(strict_types=1);

require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/ticket_filters.php';
require_once __DIR__ . '/inc/xlsx.php';

/** Fecha ISO (Y-m-d) a dd/mm/yyyy; vacío si es nula. */
if (!function_exists('export_format_date')) {
    function export_format_date(mixed $value): string
    {
        if ($value === null || !is_scalar($value)) {
            return '';
        }
        $text = trim((string) $value);
        if ($text === '') {
            return '';
        }
        if (preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $text, $m) === 1) {
            return $m[3] . '/' . $m[2] . '/' . $m[1];
        }

        return $text;
    }
}

/** Hora HH:MM:SS (o HH:MM) a HH:MM; vacío si es nula o inválida. */
if (!function_exists('export_format_time')) {
    function export_format_time(mixed $value): string
    {
        if ($value === null || !is_scalar($value)) {
            return '';
        }
        $text = trim((string) $value);
        if (preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]/', $text, $m) === 1) {
            return $m[1] . ':' . substr($text, 3, 2);
        }

        return '';
    }
}

/** Valor nulo => celda vacía; el resto se deja como texto. */
if (!function_exists('export_text')) {
    function export_text(mixed $value): string
    {
        if ($value === null || !is_scalar($value) || is_bool($value)) {
            return '';
        }

        return (string) $value;
    }
}

/**
 * Proyecta una fila de ticket_fetch_all() a las 19 columnas vigentes:
 * las 17 de § 4.7 más "Cierre programado" y "Fecha cierre" de § 12.4.
 */
if (!function_exists('export_ticket_row')) {
    function export_ticket_row(array $ticket): array
    {
        return [
            export_text($ticket['id'] ?? null),
            export_format_date($ticket['fecha'] ?? null),
            export_format_time($ticket['hora'] ?? null),
            export_text($ticket['cliente'] ?? null),
            export_text($ticket['categoria'] ?? null),
            export_text($ticket['subtipo'] ?? null),
            export_text($ticket['proveedor'] ?? null),
            export_text($ticket['canal'] ?? null),
            export_text($ticket['prioridad'] ?? null),
            export_text($ticket['estado'] ?? null),
            export_text($ticket['titulo'] ?? null),
            export_text($ticket['detalle'] ?? null),
            export_format_date($ticket['fecha_resolucion'] ?? null),
            export_format_date($ticket['fecha_cierre_programado'] ?? null),
            export_format_date($ticket['fecha_cierre'] ?? null),
            ((int) ($ticket['cargado_por_ia'] ?? 0)) > 0 ? 'Sí' : 'No',
            export_text($ticket['ia_confianza'] ?? null),
            export_text($ticket['ia_razon'] ?? null),
            export_text($ticket['creado_por'] ?? null),
        ];
    }
}

/**
 * Antiyección CSV: un valor que empieza con =, +, - o @ se prefija con
 * apóstrofo para que una hoja de cálculo no lo interprete como fórmula.
 * Se normalizan además los saltos de línea a LF (luego se convierten a CRLF).
 */
if (!function_exists('export_csv_cell')) {
    function export_csv_cell(mixed $value): string
    {
        $text = export_text($value);
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        if ($text !== '' && str_contains('=+-@', $text[0])) {
            $text = "'" . $text;
        }

        return $text;
    }
}

/** Descarga CSV UTF-8 con BOM, separador ';' y CRLF, usando fputcsv. */
if (!function_exists('export_csv_download')) {
    function export_csv_download(string $filename, array $headers, array $rows): void
    {
        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
            http_response_code(500);
            header('Content-Type: text/plain; charset=UTF-8');
            header('X-Content-Type-Options: nosniff');
            echo 'No se pudo generar la exportación.';
            exit;
        }

        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, array_map('export_csv_cell', $headers), ';', '"', '\\');
        foreach ($rows as $row) {
            fputcsv($stream, array_map('export_csv_cell', $row), ';', '"', '\\');
        }
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        // fputcsv termina con LF en PHP 8.x: se normaliza todo a CRLF,
        // incluidos los saltos dentro de celdas entrecomilladas.
        $csv = str_replace(["\r\n", "\r"], "\n", $csv);
        $csv = str_replace("\n", "\r\n", $csv);

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $name = str_replace(['\\', '/', "\r", "\n", '"'], '_', $filename);
        $name = basename($name);
        if ($name === '' || $name === '.' || $name === '..') {
            $name = 'tkt-mady.csv';
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . strlen($csv));
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('X-Content-Type-Options: nosniff');
        echo $csv;
    }
}

// --- Request -----------------------------------------------------------------
$user = require_login();
$filters = ticket_filters_from_request($_GET);

$format = 'xlsx';
if (isset($_GET['formato']) && is_scalar($_GET['formato'])) {
    if (strtolower(trim((string) $_GET['formato'])) === 'csv') {
        $format = 'csv';
    }
}
if ($format === 'xlsx' && !class_exists('ZipArchive')) {
    $format = 'csv';
}

$headers = [
    'ID',
    'Fecha',
    'Hora',
    'Cliente',
    'Categoría',
    'Subtipo',
    'Proveedor',
    'Canal',
    'Prioridad',
    'Estado',
    'Título',
    'Detalle',
    'Fecha resolución',
    'Cierre programado',
    'Fecha cierre',
    'Cargado por IA',
    'Confianza IA',
    'Razón IA',
    'Creado por',
];

try {
    $tickets = ticket_fetch_all($filters);
} catch (Throwable) {
    // No se exponen errores de DB, DSN ni credenciales.
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    echo 'No se pudo generar la exportación.';
    exit;
}

$userNames = [];
try {
    foreach (db()->query('SELECT id, username FROM usuarios') as $u) {
        $userNames[(int) ($u['id'] ?? 0)] = (string) ($u['username'] ?? '');
    }
} catch (Throwable) {
    $userNames = [];
}

$creatorIndex = array_search('Creado por', $headers, true);
if ($creatorIndex === false) {
    $creatorIndex = count($headers) - 1;
}
$rows = [];
foreach ($tickets as $ticket) {
    $row = export_ticket_row($ticket);
    $creatorId = (int) ($ticket['creado_por'] ?? 0);
    $row[$creatorIndex] = $creatorId > 0
        ? ($userNames[$creatorId] ?? (string) $creatorId)
        : '';
    $rows[] = $row;
}

$stamp = (new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires')))
    ->format('Y-m-d_Hi');

if ($format === 'xlsx' && xlsx_download('tkt-mady_' . $stamp . '.xlsx', $headers, $rows, 'Tickets')) {
    exit;
}

// Formato CSV elegido o fallback cuando no hay ZipArchive / falla el XLSX.
export_csv_download('tkt-mady_' . $stamp . '.csv', $headers, $rows);
exit;
