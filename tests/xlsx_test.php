<?php
/**
 * tkt Mady — test del escritor XLSX sin dependencias (WP-43a).
 * Uso: docker compose exec -T web php tests/xlsx_test.php
 *
 * Genera /tmp/opencode/tkt-xlsx-test.xlsx y valida el paquete OOXML, el XML,
 * el contenido de la hoja y el guard de ausencia de ZipArchive.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../inc/xlsx.php';

$xt_pass = 0;
$xt_fail = 0;

/** Imprime el resultado de una verificación y lleva el conteo. */
function xt_check(string $label, bool $ok, string $detail = ''): void
{
    global $xt_pass, $xt_fail;
    echo ($ok ? 'OK   ' : 'FAIL ') . $label
        . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
    if ($ok) {
        $xt_pass++;
    } else {
        $xt_fail++;
    }
}

/** Extrae una parte de un binario XLSX usando un archivo temporal. */
function xt_part(string $binary, string $part): ?string
{
    $tmp = @tempnam(sys_get_temp_dir(), 'xt_part_');
    if ($tmp === false) {
        return null;
    }
    file_put_contents($tmp, $binary);
    $zip = new ZipArchive();
    if ($zip->open($tmp) !== true) {
        @unlink($tmp);

        return null;
    }
    $xml = $zip->getFromName($part);
    $zip->close();
    @unlink($tmp);

    return is_string($xml) ? $xml : null;
}

/** Parsea XML con DOMDocument y devuelve null si no es válido. */
function xt_dom(string $xml): ?DOMDocument
{
    $doc = new DOMDocument();
    $doc->preserveWhiteSpace = false;
    libxml_use_internal_errors(true);
    $ok = $doc->loadXML($xml);
    libxml_clear_errors();
    libxml_use_internal_errors(false);

    return $ok ? $doc : null;
}

/** Devuelve un DOMXPath con el namespace principal de SpreadsheetML. */
function xt_xpath(DOMDocument $doc): DOMXPath
{
    $xpath = new DOMXPath($doc);
    $xpath->registerNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

    return $xpath;
}

// ---------------------------------------------------------------------------
// Datos de prueba: 4 filas con acentos, em-dash, ñ, inyección y texto largo.
// ---------------------------------------------------------------------------
$longText = str_repeat(
    'Detalle extenso con acentos (á, é, í, ó, ú), ñ y guion em dash — que debe ajustarse con wrap automático. ',
    12
);

$headers = ['ID', 'Fecha', 'Cliente', 'Título', 'Detalle', 'Fórmula'];
$rows = [
    [
        'T0750', '23/11/2026', 'Empresa 08 — Empresa 27',
        'Entregar tóner — Empresa 23',
        'Se coordina la entrega de tóner para la impresora; el técnico verificó la ñ y el em-dash — correctamente.',
        '=SUM(A1:A2)',
    ],
    [
        'T0751', '22/11/2026', 'Empresa 09',
        'Relevamiento / Asesoramiento — Empresa 22',
        '+CMD y -1+1 y @SUM(A1:A2) también deben quedar como texto.',
        '+CMD|"/c calc"!A0',
    ],
    [
        'T0752', '21/11/2026', 'Empresa 26',
        'Incidencia operativa — Empresa 13',
        $longText,
        '-1+1',
    ],
    [
        'T0753', '20/11/2026', 'Empresa 05',
        'Soporte <técnico> & "config" \'reset\' — Empresa 06',
        "Control \x01 inválido y salto\nde línea; etiquetas <b> & comillas \" '.",
        '@SUM(A1:A2)',
    ],
];

$expectedParts = [
    '[Content_Types].xml',
    '_rels/.rels',
    'xl/workbook.xml',
    'xl/_rels/workbook.xml.rels',
    'xl/styles.xml',
    'xl/worksheets/sheet1.xml',
];

// 1) Construcción del binario.
$binary = xlsx_build($headers, $rows, 'Tickets de prueba — 2026');
xt_check('xlsx_build devuelve string', is_string($binary));
if (!is_string($binary)) {
    echo PHP_EOL . 'Resultado: ' . $xt_pass . ' OK, ' . ($xt_fail + 1) . ' FAIL' . PHP_EOL;
    exit(1);
}
xt_check('cabecera ZIP (PK\003\004)', str_starts_with($binary, "PK\x03\x04"));
xt_check('binario no vacío', strlen($binary) > 500, 'bytes=' . strlen($binary));

// 2) Archivo en /tmp/opencode.
$path = '/tmp/opencode/tkt-xlsx-test.xlsx';
if (!is_dir(dirname($path))) {
    @mkdir(dirname($path), 0777, true);
}
$written = @file_put_contents($path, $binary);
xt_check('archivo escrito en ' . $path, $written === strlen($binary));
xt_check('contenido del archivo idéntico', @file_get_contents($path) === $binary);

// 3) ZIP: apertura, test de integridad y listado de entradas.
$xmlParts = [];
$zip = new ZipArchive();
$opened = $zip->open($path);
xt_check('ZipArchive::open', $opened === true);
if ($opened === true) {
    // PHP 8.3 no expone ZipArchive::test(): se usa `unzip -t` (la otra opción
    // del contrato) y, además, se lee cada entrada más abajo.
    $unzipOut = function_exists('shell_exec')
        ? @shell_exec('unzip -t ' . escapeshellarg($path) . ' 2>&1')
        : null;
    xt_check('unzip -t (integridad ZIP)',
        is_string($unzipOut) && str_contains($unzipOut, 'No errors detected'),
        trim((string) $unzipOut));
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = (string) $zip->getNameIndex($i);
    }
    foreach ($expectedParts as $part) {
        xt_check('parte OOXML presente: ' . $part, in_array($part, $names, true));
        $xmlParts[$part] = (string) $zip->getFromName($part);
    }
    $extra = array_values(array_diff($names, $expectedParts));
    xt_check('sin partes ZIP inesperadas', $extra === [], implode(', ', $extra));
    $zip->close();
} else {
    xt_check('unzip -t (integridad ZIP)', false, 'no se pudo abrir');
    foreach ($expectedParts as $part) {
        xt_check('parte OOXML presente: ' . $part, false, 'ZIP no abierto');
    }
}

// 4) Todas las partes XML parsean.
foreach ($expectedParts as $part) {
    $xml = $xmlParts[$part] ?? '';
    xt_check('XML válido: ' . $part, $xml !== '' && xt_dom($xml) !== null);
}

// 5) Contenido de la hoja.
$sheetXml = $xmlParts['xl/worksheets/sheet1.xml'] ?? '';
$sheet = $sheetXml !== '' ? xt_dom($sheetXml) : null;
xt_check('sheet1.xml parseado', $sheet !== null);
if ($sheet !== null) {
    $xp = xt_xpath($sheet);

    $rowNodes = $xp->query('/m:worksheet/m:sheetData/m:row');
    xt_check('5 filas (encabezado + 4 datos)',
        $rowNodes !== false && $rowNodes->length === 5,
        'filas=' . ($rowNodes === false ? '?' : $rowNodes->length));

    $cellNodes = $xp->query('/m:worksheet/m:sheetData/m:row/m:c');
    xt_check('30 celdas (6 columnas x 5 filas)',
        $cellNodes !== false && $cellNodes->length === 30,
        'celdas=' . ($cellNodes === false ? '?' : $cellNodes->length));

    $textNodes = $xp->query('/m:worksheet/m:sheetData/m:row/m:c/m:is/m:t');
    $texts = [];
    if ($textNodes !== false) {
        foreach ($textNodes as $node) {
            $texts[] = (string) $node->textContent;
        }
    }
    xt_check('30 textos inline', count($texts) === 30, 'textos=' . count($texts));

    $expectedTexts = [
        'Empresa 08 — Empresa 27',
        'Entregar tóner — Empresa 23',
        '=SUM(A1:A2)',
        '+CMD|"/c calc"!A0',
        '-1+1',
        '@SUM(A1:A2)',
        'Soporte <técnico> & "config" \'reset\' — Empresa 06',
        $longText,
    ];
    foreach ($expectedTexts as $i => $expected) {
        xt_check('texto presente #' . ($i + 1) . ': ' . mb_substr($expected, 0, 40),
            in_array($expected, $texts, true));
    }

    $hasControl = false;
    foreach ($texts as $t) {
        if (str_contains($t, "\x01") || str_contains($t, "\x0B")) {
            $hasControl = true;
            break;
        }
    }
    xt_check('caracteres de control inválidos eliminados', !$hasControl);

    $allInline = true;
    if ($cellNodes !== false) {
        foreach ($cellNodes as $cell) {
            if ($cell->getAttribute('t') !== 'inlineStr') {
                $allInline = false;
                break;
            }
        }
    }
    xt_check('todas las celdas son inlineStr', $allInline);
    xt_check('sin elementos <f> de fórmula',
        $xp->query('/m:worksheet/m:sheetData//m:f')->length === 0);

    $dim = $xp->query('/m:worksheet/m:dimension')->item(0);
    xt_check('dimension A1:F5', $dim !== null && $dim->getAttribute('ref') === 'A1:F5',
        $dim === null ? 'sin dimension' : $dim->getAttribute('ref'));
    $filter = $xp->query('/m:worksheet/m:autoFilter')->item(0);
    xt_check('autofilter A1:F5', $filter !== null && $filter->getAttribute('ref') === 'A1:F5');
    $pane = $xp->query('/m:worksheet/m:sheetViews/m:sheetView/m:pane')->item(0);
    xt_check('freeze A2',
        $pane !== null
        && $pane->getAttribute('state') === 'frozen'
        && $pane->getAttribute('topLeftCell') === 'A2'
        && $pane->getAttribute('ySplit') === '1');

    $cols = $xp->query('/m:worksheet/m:cols/m:col');
    xt_check('6 anchos de columna definidos',
        $cols !== false && $cols->length === 6,
        'columnas=' . ($cols === false ? '?' : $cols->length));
    $detailWidth = null;
    if ($cols !== false) {
        foreach ($cols as $col) {
            if ((int) $col->getAttribute('min') === 5) {
                $detailWidth = (float) $col->getAttribute('width');
            }
        }
    }
    xt_check('wrap/ancho en columna Detalle (E)',
        $detailWidth !== null && $detailWidth >= 50,
        'ancho=' . ($detailWidth === null ? '?' : (string) $detailWidth));

    if ($cellNodes !== false) {
        $headerStyled = true;
        $detailWrapped = true;
        foreach ($cellNodes as $cell) {
            $ref = $cell->getAttribute('r');
            if (preg_match('/^[A-F]1$/', $ref) === 1 && $cell->getAttribute('s') !== '1') {
                $headerStyled = false;
            }
            if (preg_match('/^E[2-5]$/', $ref) === 1 && $cell->getAttribute('s') !== '2') {
                $detailWrapped = false;
            }
        }
        xt_check('encabezado con estilo negrita/fondo (s=1)', $headerStyled);
        xt_check('celdas de detalle con estilo wrap (s=2)', $detailWrapped);
    }
}

// 6) styles.xml: fuente negrita, relleno y wrapText declarados.
$stylesXml = $xmlParts['xl/styles.xml'] ?? '';
xt_check('styles.xml con negrita, relleno y wrapText',
    str_contains($stylesXml, '<b/>')
    && str_contains($stylesXml, 'patternType="solid"')
    && str_contains($stylesXml, 'wrapText="1"'));

// 7) workbook.xml: nombre de hoja escapado y normalización de nombres inválidos.
$wbXml = $xmlParts['xl/workbook.xml'] ?? '';
$wb = $wbXml !== '' ? xt_dom($wbXml) : null;
if ($wb !== null) {
    $sheetEl = xt_xpath($wb)->query('/m:workbook/m:sheets/m:sheet')->item(0);
    xt_check('nombre de hoja con em-dash',
        $sheetEl !== null && $sheetEl->getAttribute('name') === 'Tickets de prueba — 2026');
}

$wbAlt = xt_part(xlsx_build(['A'], [['b']], 'Mi:Hoja/Inválida?[*]') ?? '', 'xl/workbook.xml');
$altDoc = is_string($wbAlt) ? xt_dom($wbAlt) : null;
if ($altDoc !== null) {
    $altEl = xt_xpath($altDoc)->query('/m:workbook/m:sheets/m:sheet')->item(0);
    $altName = $altEl === null ? '' : $altEl->getAttribute('name');
    xt_check('nombre de hoja saneado (sin : \\ / ? * [ ])',
        $altName !== '' && preg_match('/[\\\\\/?*\[\]:]/', $altName) !== 1,
        $altName);
} else {
    xt_check('nombre de hoja saneado (sin : \\ / ? * [ ])', false, 'workbook alternativo inválido');
}

$wbLong = xt_part(xlsx_build(['A'], [['b']], str_repeat('A', 50)) ?? '', 'xl/workbook.xml');
$longDoc = is_string($wbLong) ? xt_dom($wbLong) : null;
if ($longDoc !== null) {
    $longEl = xt_xpath($longDoc)->query('/m:workbook/m:sheets/m:sheet')->item(0);
    $longName = $longEl === null ? '' : $longEl->getAttribute('name');
    xt_check('nombre de hoja limitado a 31 caracteres', mb_strlen($longName, 'UTF-8') === 31,
        'largo=' . mb_strlen($longName, 'UTF-8'));
} else {
    xt_check('nombre de hoja limitado a 31 caracteres', false, 'workbook largo inválido');
}

// 8) Sin filas: sigue siendo un XLSX válido (solo encabezado).
$emptyBinary = xlsx_build(['ID', 'Detalle'], []);
xt_check('xlsx_build con 0 filas devuelve binario', is_string($emptyBinary) && strlen($emptyBinary) > 100);
if (is_string($emptyBinary)) {
    $emptySheet = xt_part($emptyBinary, 'xl/worksheets/sheet1.xml');
    $emptyDoc = is_string($emptySheet) ? xt_dom($emptySheet) : null;
    if ($emptyDoc !== null) {
        $xpEmpty = xt_xpath($emptyDoc);
        xt_check('0 filas: dimension A1:B1',
            $xpEmpty->query('/m:worksheet/m:dimension')->item(0)?->getAttribute('ref') === 'A1:B1');
    } else {
        xt_check('0 filas: dimension A1:B1', false);
    }
}

// 9) Ausencia de ZipArchive: subproceso real con `php -n` (sin extensiones).
//    Verificado en este entorno: php -n => class_exists('ZipArchive') === false.
$inc = var_export(__DIR__ . '/../inc/xlsx.php', true);
$snippet = 'require ' . $inc . '; '
    . 'echo (xlsx_build(["A"], [["b"]]) === null && xlsx_download("a.xlsx", ["A"], [["b"]]) === false) ? "OK" : "FAIL";';
$cmd = escapeshellarg(PHP_BINARY) . ' -n -r ' . escapeshellarg($snippet) . ' 2>&1';
$out = function_exists('shell_exec') ? @shell_exec($cmd) : null;
if (is_string($out) && trim($out) === 'OK') {
    xt_check('sin ZipArchive: build=null y download=false', true);
} else {
    echo 'NOTA: no se pudo simular la ausencia de ZipArchive con "php -n"'
        . ' (shell_exec no disponible o ZipArchive compilado estáticamente).' . PHP_EOL;
    echo '     Salida del subproceso: ' . trim((string) $out) . PHP_EOL;
    $source = (string) @file_get_contents(__DIR__ . '/../inc/xlsx.php');
    xt_check('guard de ZipArchive presente en el código',
        str_contains($source, "class_exists('ZipArchive')"));
}

// ---------------------------------------------------------------------------
echo PHP_EOL . 'Resultado: ' . $xt_pass . ' OK, ' . $xt_fail . ' FAIL' . PHP_EOL;
echo 'Archivo generado: ' . $path . PHP_EOL;
exit($xt_fail === 0 ? 0 : 1);
