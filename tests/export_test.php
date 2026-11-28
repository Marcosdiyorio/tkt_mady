<?php
/**
 * tkt Mady — test end-to-end de la exportación (WP-43b / WP-76a v2).
 * Uso: docker compose exec -T web php tests/export_test.php
 *
 * Hace login real de admin por HTTP (curl + cookie jar) y descarga los
 * archivos desde export.php. Verifica XLSX (ZIP, 6 partes OOXML) y CSV
 * (BOM, ';', CRLF, fechas dd/mm/yyyy) con 19 columnas y el total dinámico
 * de la base local (755 en el estado de referencia). El filtro usa los tabs
 * v2: year=2026&tab=abiertos, con conteo/IDs leídos de la DB.
 * Sale 0 si todo pasa, 1 si hay fallas. Limpia sus temporales.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/db.php';

$et_pass = 0;
$et_fail = 0;
$et_tmp = [];

/** Imprime el resultado de una verificación y lleva el conteo. */
function et_check(string $label, bool $ok, string $detail = ''): void
{
    global $et_pass, $et_fail;
    echo ($ok ? 'OK   ' : 'FAIL ') . $label
        . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
    if ($ok) {
        $et_pass++;
    } else {
        $et_fail++;
    }
}

/** Crea un archivo temporal y lo registra para limpiar al final. */
function et_temp(string $prefix): string
{
    global $et_tmp;
    $path = @tempnam(sys_get_temp_dir(), $prefix);
    if ($path === false) {
        $path = sys_get_temp_dir() . '/' . $prefix . bin2hex(random_bytes(6));
    }
    $et_tmp[] = $path;

    return $path;
}

function et_cleanup(): void
{
    global $et_tmp;
    foreach ($et_tmp as $path) {
        @unlink($path);
    }
    $et_tmp = [];
}
register_shutdown_function('et_cleanup');

/**
 * Request HTTP con cabeceras y cuerpo separados.
 *
 * @param array<string,string> $post
 * @return array{status:int,headers:string,body:string,error:string}
 */
function et_request(string $url, ?string $cookieJar = null, array $post = []): array
{
    $ch = curl_init($url);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_PROXY => '',
    ];
    if ($cookieJar !== null) {
        $options[CURLOPT_COOKIEJAR] = $cookieJar;
        $options[CURLOPT_COOKIEFILE] = $cookieJar;
    }
    if ($post !== []) {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = http_build_query($post, '', '&', PHP_QUERY_RFC3986);
    }
    curl_setopt_array($ch, $options);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = (string) curl_error($ch);
    curl_close($ch);

    $raw = is_string($raw) ? $raw : '';
    $pos = strpos($raw, "\r\n\r\n");
    if ($pos === false) {
        return ['status' => $status, 'headers' => $raw, 'body' => '', 'error' => $error];
    }

    return [
        'status' => $status,
        'headers' => substr($raw, 0, $pos),
        'body' => substr($raw, $pos + 4),
        'error' => $error,
    ];
}

/** Devuelve el valor de una cabecera (comparación insensible a mayúsculas). */
function et_header(string $block, string $name): string
{
    foreach (preg_split('/\R/', $block) ?: [] as $line) {
        if (stripos($line, $name . ':') === 0) {
            return trim(substr($line, strlen($name) + 1));
        }
    }

    return '';
}

/** Parsea un cuerpo CSV con BOM y separador ';'. */
function et_csv_rows(string $body): array
{
    if (str_starts_with($body, "\xEF\xBB\xBF")) {
        $body = substr($body, 3);
    }
    $stream = fopen('php://temp', 'w+');
    if ($stream === false) {
        return [];
    }
    fwrite($stream, $body);
    rewind($stream);
    $rows = [];
    while (($row = fgetcsv($stream, 0, ';', '"', '\\')) !== false) {
        $rows[] = $row;
    }
    fclose($stream);

    return $rows;
}

/** Abre un XLSX ya escrito en disco; devuelve null si no es ZIP válido. */
function et_open_xlsx(string $path): ?ZipArchive
{
    $zip = new ZipArchive();

    return $zip->open($path) === true ? $zip : null;
}

/** Filas de la hoja como arrays de texto (incluye la fila de encabezado). */
function et_sheet_rows(DOMXPath $xpath): array
{
    $rows = [];
    $nodeRows = $xpath->query('//m:sheetData/m:row');
    if ($nodeRows === false) {
        return [];
    }
    foreach ($nodeRows as $nodeRow) {
        $cells = [];
        $nodeCells = $xpath->query('./m:c', $nodeRow);
        if ($nodeCells !== false) {
            foreach ($nodeCells as $nodeCell) {
                $texts = $xpath->query('./m:is/m:t', $nodeCell);
                $cells[] = $texts !== false && $texts->length > 0
                    ? (string) $texts->item(0)->textContent
                    : '';
            }
        }
        $rows[] = $cells;
    }

    return $rows;
}

/** Parsea sheet1.xml con DOM; devuelve null si el XML no es válido. */
function et_sheet_xpath(string $sheetXml): ?DOMXPath
{
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $loaded = $doc->loadXML($sheetXml);
    libxml_clear_errors();
    libxml_use_internal_errors(false);
    if (!$loaded) {
        return null;
    }
    $xpath = new DOMXPath($doc);
    $xpath->registerNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

    return $xpath;
}

$expectedHeaders = [
    'ID', 'Fecha', 'Hora', 'Cliente', 'Categoría', 'Subtipo', 'Proveedor', 'Canal',
    'Prioridad', 'Estado', 'Título', 'Detalle', 'Fecha resolución',
    'Cierre programado', 'Fecha cierre',
    'Cargado por IA', 'Confianza IA', 'Razón IA', 'Creado por',
];
$expectedParts = [
    '[Content_Types].xml',
    '_rels/.rels',
    'xl/workbook.xml',
    'xl/_rels/workbook.xml.rels',
    'xl/styles.xml',
    'xl/worksheets/sheet1.xml',
];

// Conteos dinámicos: Cancelado es borrado lógico (§ 15) y nunca se exporta.
$expectedTotal = (int) db()->query(
    'SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id = t.estado_id '
    . "WHERE e.nombre <> 'Cancelado'"
)->fetchColumn();
$canceladosIds = array_map('strval', db()->query(
    'SELECT t.id FROM tickets t JOIN estados e ON e.id = t.estado_id '
    . "WHERE e.nombre = 'Cancelado'"
)->fetchAll(PDO::FETCH_COLUMN));
$expectedAbiertosIds = array_map('strval', db()->query(
    "SELECT t.id FROM tickets t JOIN estados e ON e.id = t.estado_id "
    . "WHERE e.es_final = 0 AND YEAR(t.fecha) = 2026 ORDER BY t.id"
)->fetchAll(PDO::FETCH_COLUMN));
sort($expectedAbiertosIds);
et_check('base con tickets para exportar', $expectedTotal >= 752, 'total=' . $expectedTotal);

// --- Descubrir la base URL (dentro del contenedor Apache escucha en :80) -----
$candidates = ['http://127.0.0.1', 'http://localhost'];
$configuredUrl = trim((string) config('app.url', ''));
if ($configuredUrl !== '') {
    $candidates[] = rtrim($configuredUrl, '/');
}
$candidates[] = 'http://127.0.0.1:8090';

$base = '';
foreach ($candidates as $candidate) {
    $probe = et_request(rtrim($candidate, '/') . '/index.php');
    if ($probe['error'] === '' && $probe['status'] === 200) {
        $base = rtrim($candidate, '/');
        break;
    }
}
et_check('servidor web alcanzable', $base !== '', 'probados: ' . implode(', ', $candidates));
if ($base === '') {
    echo PHP_EOL . 'Resumen: ' . $et_pass . ' OK, ' . ($et_fail + 1) . ' FAIL' . PHP_EOL;
    exit(1);
}

// --- Login real de admin (curl + cookie jar) --------------------------------
$cookieJar = et_temp('tkt_exp_cookie_');
file_put_contents($cookieJar, '');

$loginPage = et_request($base . '/index.php', $cookieJar);
et_check('GET /index.php', $loginPage['status'] === 200 && $loginPage['error'] === '',
    'status=' . $loginPage['status'] . ' error=' . $loginPage['error']);
preg_match('/name="_csrf"\s+value="([a-f0-9]+)"/', $loginPage['body'], $matches);
$csrf = $matches[1] ?? '';
et_check('token CSRF obtenido del login', $csrf !== '');

$loginPost = et_request($base . '/api/auth.php', $cookieJar, [
    'username' => 'admin',
    'password' => 'admin123',
    '_csrf' => $csrf,
]);
et_check('login admin (303 a dashboard)',
    $loginPost['status'] === 303
    && stripos(et_header($loginPost['headers'], 'Location'), '/dashboard.php') !== false,
    'status=' . $loginPost['status'] . ' location=' . et_header($loginPost['headers'], 'Location'));

// --- 1. XLSX completo --------------------------------------------------------
$xlsx = et_request($base . '/export.php', $cookieJar);
et_check('GET export.php (xlsx) status 200', $xlsx['status'] === 200 && $xlsx['error'] === '',
    'status=' . $xlsx['status'] . ' error=' . $xlsx['error']);
et_check('Content-Type XLSX',
    stripos(et_header($xlsx['headers'], 'Content-Type'),
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet') === 0,
    et_header($xlsx['headers'], 'Content-Type'));
et_check('Content-Disposition XLSX',
    preg_match('/^attachment;\s*filename="tkt-mady_\d{4}-\d{2}-\d{2}_\d{4}\.xlsx"$/',
        et_header($xlsx['headers'], 'Content-Disposition')) === 1,
    et_header($xlsx['headers'], 'Content-Disposition'));
et_check('Cache-Control no-store',
    stripos(et_header($xlsx['headers'], 'Cache-Control'), 'no-store') !== false,
    et_header($xlsx['headers'], 'Cache-Control'));
et_check('X-Content-Type-Options nosniff',
    strtolower(trim(et_header($xlsx['headers'], 'X-Content-Type-Options'))) === 'nosniff',
    et_header($xlsx['headers'], 'X-Content-Type-Options'));
et_check('firma ZIP (PK\003\004)', str_starts_with($xlsx['body'], "PK\x03\x04"));

$xlsxPath = et_temp('tkt_exp_full_');
file_put_contents($xlsxPath, $xlsx['body']);

$unzipOut = [];
$unzipCode = 0;
exec('unzip -t ' . escapeshellarg($xlsxPath) . ' 2>&1', $unzipOut, $unzipCode);
$unzipText = implode("\n", $unzipOut);
et_check('integridad ZIP (unzip -t)', $unzipCode === 0 && stripos($unzipText, 'No errors detected') !== false,
    'rc=' . $unzipCode . ' ' . substr($unzipText, -200));

$zip = et_open_xlsx($xlsxPath);
et_check('ZipArchive abre el archivo', $zip !== null);
if ($zip !== null) {
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = (string) $zip->getNameIndex($i);
    }
    et_check('6 partes OOXML', $zip->numFiles === 6, 'numFiles=' . $zip->numFiles . ' [' . implode(', ', $names) . ']');
    $missing = array_values(array_diff($expectedParts, $names));
    et_check('partes OOXML requeridas presentes', $missing === [], 'faltan: ' . implode(', ', $missing));

    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    $xpath = is_string($sheetXml) ? et_sheet_xpath($sheetXml) : null;
    et_check('sheet1.xml es XML válido', $xpath !== null);
    if ($xpath !== null) {
        $sheetRows = et_sheet_rows($xpath);
        $dataRows = max(0, count($sheetRows) - 1);
        et_check('filas de datos en XLSX = total local', $dataRows === $expectedTotal,
            'filas=' . $dataRows . ' esperado=' . $expectedTotal);
        et_check('encabezados XLSX exactos (19)', ($sheetRows[0] ?? []) === $expectedHeaders,
            implode('|', $sheetRows[0] ?? []));
        $ids = [];
        foreach (array_slice($sheetRows, 1) as $row) {
            $ids[] = $row[0] ?? '';
        }
        et_check('IDs T0750–T0755: Cancelado ausente y resto presente',
            in_array('T0750', $ids, true) && in_array('T0751', $ids, true)
            && !in_array('T0752', $ids, true) && in_array('T0753', $ids, true)
            && in_array('T0754', $ids, true) && in_array('T0755', $ids, true));
        et_check('XLSX: sin IDs cancelados', array_intersect($ids, $canceladosIds) === [],
            'cancelados=' . implode(',', $canceladosIds));
    }
}

// --- 2. CSV completo ---------------------------------------------------------
$csv = et_request($base . '/export.php?formato=csv', $cookieJar);
et_check('GET export.php?formato=csv status 200', $csv['status'] === 200 && $csv['error'] === '',
    'status=' . $csv['status'] . ' error=' . $csv['error']);
et_check('Content-Type CSV',
    stripos(et_header($csv['headers'], 'Content-Type'), 'text/csv') === 0,
    et_header($csv['headers'], 'Content-Type'));
et_check('Content-Disposition CSV',
    preg_match('/^attachment;\s*filename="tkt-mady_\d{4}-\d{2}-\d{2}_\d{4}\.csv"$/',
        et_header($csv['headers'], 'Content-Disposition')) === 1,
    et_header($csv['headers'], 'Content-Disposition'));
et_check('BOM UTF-8 al inicio del CSV', str_starts_with($csv['body'], "\xEF\xBB\xBF"));
et_check('separador ; en el encabezado',
    substr_count(strtok($csv['body'], "\n") ?: '', ';') === count($expectedHeaders) - 1,
    strtok($csv['body'], "\n") ?: '');
$withoutBom = str_starts_with($csv['body'], "\xEF\xBB\xBF") ? substr($csv['body'], 3) : $csv['body'];
et_check('saltos de línea CRLF',
    str_contains($withoutBom, "\r\n")
    && !str_contains(str_replace("\r\n", '', $withoutBom), "\n"));

$csvRows = et_csv_rows($csv['body']);
et_check('filas de datos en CSV = total local', count($csvRows) === $expectedTotal + 1,
    'filas=' . (count($csvRows) - 1) . ' esperado=' . $expectedTotal);
et_check('encabezados CSV exactos (19)', ($csvRows[0] ?? []) === $expectedHeaders,
    implode('|', $csvRows[0] ?? []));
$csvIds = [];
foreach (array_slice($csvRows, 1) as $row) {
    $csvIds[] = (string) ($row[0] ?? '');
}
et_check('CSV: sin IDs cancelados', array_intersect($csvIds, $canceladosIds) === [],
    'cancelados=' . implode(',', $canceladosIds));

$badWidth = 0;
$badDate = 0;
$badTime = 0;
$badIa = 0;
foreach (array_slice($csvRows, 1) as $row) {
    if (count($row) !== count($expectedHeaders)) {
        $badWidth++;
        continue;
    }
    // Fecha de carga (1), resolución (12), cierre programado (13) y cierre (14).
    foreach ([1, 12, 13, 14] as $dateIndex) {
        $value = $row[$dateIndex] ?? '';
        if ($value !== '' && preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $value) !== 1) {
            $badDate++;
        }
    }
    if (preg_match('/^\d{2}:\d{2}$/', $row[2]) !== 1) {
        $badTime++;
    }
    if (!in_array($row[15] ?? null, ['Sí', 'No'], true)) {
        $badIa++;
    }
}
et_check('todas las filas CSV tienen 19 columnas', $badWidth === 0, 'malas=' . $badWidth);
et_check('fechas CSV en dd/mm/yyyy', $badDate === 0, 'malas=' . $badDate);
et_check('horas CSV en HH:MM', $badTime === 0, 'malas=' . $badTime);
et_check('Cargado por IA = Sí/No', $badIa === 0, 'malas=' . $badIa);

// --- 3. Filtro year=2026&tab=abiertos (tabs v2) ------------------------------
$filteredXlsx = et_request($base . '/export.php?year=2026&tab=abiertos', $cookieJar);
et_check('GET export.php filtrado status 200', $filteredXlsx['status'] === 200,
    'status=' . $filteredXlsx['status']);
$filteredPath = et_temp('tkt_exp_filter_');
file_put_contents($filteredPath, $filteredXlsx['body']);
$filteredIds = [];
$filteredDatesOk = true;
$filteredZip = et_open_xlsx($filteredPath);
if ($filteredZip !== null) {
    $sheetXml = $filteredZip->getFromName('xl/worksheets/sheet1.xml');
    $filteredZip->close();
    $xpath = is_string($sheetXml) ? et_sheet_xpath($sheetXml) : null;
    if ($xpath !== null) {
        $rows = et_sheet_rows($xpath);
        foreach (array_slice($rows, 1) as $row) {
            $filteredIds[] = $row[0] ?? '';
            if (preg_match('/^\d{2}\/\d{2}\/2026$/', $row[1] ?? '') !== 1) {
                $filteredDatesOk = false;
            }
        }
    }
}
sort($filteredIds);
et_check('filtro XLSX filas = abiertos 2026 de la DB',
    count($filteredIds) === count($expectedAbiertosIds),
    'filas=' . count($filteredIds) . ' esperado=' . count($expectedAbiertosIds)
    . ' ids=' . implode(',', $filteredIds));
et_check('filtro respeta year=2026', $filteredDatesOk);
et_check('filtro respeta tab=abiertos',
    $filteredIds === $expectedAbiertosIds,
    'ids=' . implode(',', $filteredIds) . ' esperado=' . implode(',', $expectedAbiertosIds));

$filteredCsv = et_request($base . '/export.php?year=2026&tab=abiertos&formato=csv', $cookieJar);
$filteredCsvRows = et_csv_rows($filteredCsv['body']);
et_check('filtro CSV filas = abiertos 2026 de la DB',
    count($filteredCsvRows) === count($expectedAbiertosIds) + 1,
    'filas=' . (count($filteredCsvRows) - 1) . ' esperado=' . count($expectedAbiertosIds));
$filteredCsvIds = [];
foreach (array_slice($filteredCsvRows, 1) as $row) {
    $filteredCsvIds[] = $row[0] ?? '';
}
sort($filteredCsvIds);
et_check('filtro CSV coincide con XLSX',
    $filteredCsvIds === $expectedAbiertosIds, 'ids=' . implode(',', $filteredCsvIds));

// --- 4. Acceso sin sesión ----------------------------------------------------
$anon = et_request($base . '/export.php');
et_check('sin sesión devuelve 302', $anon['status'] === 302, 'status=' . $anon['status']);
$location = et_header($anon['headers'], 'Location');
et_check('sin sesión redirige a login', stripos($location, 'index.php') !== false, $location);
et_check('sin sesión no entrega archivo',
    !str_starts_with($anon['body'], "PK\x03\x04")
    && !str_starts_with($anon['body'], "\xEF\xBB\xBF"));

// --- Resultado ---------------------------------------------------------------
et_cleanup();
echo PHP_EOL . 'Resumen: ' . $et_pass . ' OK, ' . $et_fail . ' FAIL' . PHP_EOL;
exit($et_fail === 0 ? 0 : 1);
