<?php
/**
 * tkt Mady — escritor XLSX mínimo (OOXML) sin librerías externas (WP-43a).
 *
 * API pública:
 *   xlsx_build(array $headers, array $rows, string $sheetName = 'Tickets'): ?string
 *   xlsx_download(string $filename, array $headers, array $rows, string $sheetName = 'Tickets'): bool
 *
 * Requiere la extensión zip (ZipArchive). Si no está disponible, xlsx_build()
 * devuelve null y xlsx_download() devuelve false para que el llamador caiga a CSV.
 *
 * Todas las celdas se escriben como inlineStr: eso mantiene acentos/em-dashes/ñ,
 * fechas y horas como texto, y evita que valores que empiezan con =, +, - o @
 * se evalúen como fórmulas (anti-inyección). No se agrega prefijo "'": el valor
 * visible debe ser el original.
 */

declare(strict_types=1);

if (!function_exists('xlsx_build')) {

    /** Normaliza un valor a texto XML 1.0 válido (sin caracteres de control). */
    function xlsx_clean_text(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_array($value) || is_object($value)) {
            return '';
        }

        $s = (string) $value;

        // UTF-8 inválido: se sanea antes de pasar por htmlspecialchars().
        if (preg_match('//u', $s) !== 1) {
            if (function_exists('iconv')) {
                $fixed = @iconv('UTF-8', 'UTF-8//IGNORE', $s);
                $s = is_string($fixed) ? $fixed : '';
            } elseif (function_exists('mb_convert_encoding')) {
                $s = mb_convert_encoding($s, 'UTF-8', 'UTF-8');
            } else {
                $s = '';
            }
        }

        // Bytes de control prohibidos por XML 1.0 (se conservan TAB, LF y CR).
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s) ?? $s;
        // Puntos de código no válidos en XML 1.0.
        $clean = preg_replace('/[\x{FFFE}\x{FFFF}]/u', '', $s);

        return $clean === null ? $s : $clean;
    }

    /** Escapa texto para contenido XML. */
    function xlsx_escape(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** Cabecera XML common a todas las partes del paquete. */
    function xlsx_xml_prolog(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    }

    /** 1 -> A, 26 -> Z, 27 -> AA. */
    function xlsx_col_letter(int $index): string
    {
        $letter = '';
        $n = max(1, $index);
        while ($n > 0) {
            $n--;
            $letter = chr(65 + ($n % 26)) . $letter;
            $n = intdiv($n, 26);
        }

        return $letter === '' ? 'A' : $letter;
    }

    /** Longitud en caracteres UTF-8 sin exigir mbstring. */
    function xlsx_utf8_len(string $s): int
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($s, 'UTF-8');
        }
        $parts = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);

        return $parts === false ? strlen($s) : count($parts);
    }

    /** Subcadena en caracteres UTF-8 sin exigir mbstring. */
    function xlsx_utf8_substr(string $s, int $start, int $length): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($s, $start, $length, 'UTF-8');
        }
        $parts = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
        if ($parts === false) {
            return substr($s, $start, $length);
        }

        return implode('', array_slice($parts, $start, $length));
    }

    /** Nombre de hoja válido para Excel (<= 31 chars, sin : \ / ? * [ ]). */
    function xlsx_sheet_name(string $name): string
    {
        $name = trim(xlsx_clean_text($name));
        if ($name === '') {
            return 'Tickets';
        }

        $name = preg_replace('/[\\\\\/?*\[\]:]/u', '_', $name) ?? $name;
        $name = trim($name, "'");
        if ($name === '') {
            return 'Tickets';
        }
        if (xlsx_utf8_len($name) > 31) {
            $name = xlsx_utf8_substr($name, 0, 31);
        }

        return $name;
    }

    /** Devuelve el número de columna (1-based) del encabezado "Detalle", o null. */
    function xlsx_detail_column(array $headers): ?int
    {
        foreach ($headers as $i => $header) {
            $h = strtolower(trim(xlsx_clean_text($header)));
            if ($h === 'detalle' || $h === 'detalles') {
                return $i + 1;
            }
        }

        return null;
    }

    /** Ancho de columna en unidades de Excel (aproximación por caracteres). */
    function xlsx_column_width(int $index, array $headers, array $rows, ?int $detailCol): int
    {
        $header = xlsx_clean_text($headers[$index - 1] ?? '');
        $max = xlsx_utf8_len($header) + 2;

        foreach (array_slice($rows, 0, 60) as $row) {
            $cell = is_array($row) ? ($row[$index - 1] ?? '') : '';
            $text = xlsx_clean_text($cell);
            foreach (explode("\n", $text) as $line) {
                $max = max($max, xlsx_utf8_len($line) + 2);
            }
        }

        if ($index === $detailCol) {
            return max(50, min(80, $max));
        }

        return max(10, min(42, $max));
    }

    /** [Content_Types].xml */
    function xlsx_content_types_xml(): string
    {
        return xlsx_xml_prolog()
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>' . "\n";
    }

    /** _rels/.rels */
    function xlsx_root_rels_xml(): string
    {
        return xlsx_xml_prolog()
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>' . "\n";
    }

    /** xl/workbook.xml */
    function xlsx_workbook_xml(string $sheetName): string
    {
        return xlsx_xml_prolog()
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . xlsx_escape($sheetName) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>' . "\n";
    }

    /** xl/_rels/workbook.xml.rels */
    function xlsx_workbook_rels_xml(): string
    {
        return xlsx_xml_prolog()
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>' . "\n";
    }

    /**
     * xl/styles.xml
     * cellXfs: 0 = normal, 1 = encabezado (negrita + fondo), 2 = detalle con wrap.
     */
    function xlsx_styles_xml(): string
    {
        return xlsx_xml_prolog()
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><color rgb="FF1F2937"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF2B3A67"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>' . "\n";
    }

    /** xl/worksheets/sheet1.xml */
    function xlsx_sheet_xml(array $headers, array $rows, ?int $detailCol): string
    {
        $nCols = max(1, count($headers));
        $lastCol = xlsx_col_letter($nCols);
        $nRows = count($rows) + 1;
        $ref = 'A1:' . $lastCol . $nRows;

        $x = xlsx_xml_prolog()
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<dimension ref="' . $ref . '"/>'
            . '<sheetViews><sheetView workbookViewId="0">'
            . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
            . '<selection pane="bottomLeft" activeCell="A2" sqref="A2"/>'
            . '</sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . '<cols>';

        for ($c = 1; $c <= $nCols; $c++) {
            $width = xlsx_column_width($c, $headers, $rows, $detailCol);
            $x .= '<col min="' . $c . '" max="' . $c . '" width="' . $width . '" customWidth="1"/>';
        }
        $x .= '</cols><sheetData>';

        // Fila de encabezado (estilo 1: negrita + fondo).
        $x .= '<row r="1" ht="20" customHeight="1">';
        foreach ($headers as $i => $header) {
            $cellRef = xlsx_col_letter($i + 1) . '1';
            $x .= '<c r="' . $cellRef . '" s="1" t="inlineStr"><is><t xml:space="preserve">'
                . xlsx_escape(xlsx_clean_text($header))
                . '</t></is></c>';
        }
        $x .= '</row>';

        // Filas de datos. La columna "Detalle" usa el estilo 2 (wrap + arriba).
        foreach ($rows as $r => $row) {
            $rowNum = $r + 2;
            $cells = is_array($row) ? array_values($row) : [];
            $x .= '<row r="' . $rowNum . '">';
            for ($c = 0; $c < $nCols; $c++) {
                $cellRef = xlsx_col_letter($c + 1) . $rowNum;
                $style = ($detailCol !== null && $c + 1 === $detailCol) ? ' s="2"' : '';
                $x .= '<c r="' . $cellRef . '"' . $style . ' t="inlineStr"><is><t xml:space="preserve">'
                    . xlsx_escape(xlsx_clean_text($cells[$c] ?? ''))
                    . '</t></is></c>';
            }
            $x .= '</row>';
        }
        $x .= '</sheetData>'
            . '<autoFilter ref="' . $ref . '"/>'
            . '<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
            . '</worksheet>' . "\n";

        return $x;
    }

    /**
     * Construye el binario XLSX.
     *
     * @return string|null Binario del archivo, o null si no hay ZipArchive.
     */
    function xlsx_build(array $headers, array $rows, string $sheetName = 'Tickets'): ?string
    {
        if (!class_exists('ZipArchive')) {
            return null;
        }

        $headers = array_values($headers);
        $rows = array_values($rows);
        $sheetName = xlsx_sheet_name($sheetName);
        $detailCol = xlsx_detail_column($headers);

        $parts = [
            '[Content_Types].xml' => xlsx_content_types_xml(),
            '_rels/.rels' => xlsx_root_rels_xml(),
            'xl/workbook.xml' => xlsx_workbook_xml($sheetName),
            'xl/_rels/workbook.xml.rels' => xlsx_workbook_rels_xml(),
            'xl/styles.xml' => xlsx_styles_xml(),
            'xl/worksheets/sheet1.xml' => xlsx_sheet_xml($headers, $rows, $detailCol),
        ];

        $tmp = @tempnam(sys_get_temp_dir(), 'tkt_xlsx_');
        if ($tmp === false) {
            return null;
        }

        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);

            return null;
        }

        foreach ($parts as $path => $xml) {
            $zip->addFromString($path, $xml);
        }
        $closed = $zip->close();
        $binary = $closed ? @file_get_contents($tmp) : false;
        @unlink($tmp);

        if (!is_string($binary) || $binary === '') {
            return null;
        }

        return $binary;
    }

    /**
     * Envía el XLSX al navegador con headers de descarga.
     *
     * @return bool false si no hay ZipArchive, falla la construcción o ya hay salida enviada.
     */
    function xlsx_download(string $filename, array $headers, array $rows, string $sheetName = 'Tickets'): bool
    {
        if (!class_exists('ZipArchive')) {
            return false;
        }

        $binary = xlsx_build($headers, $rows, $sheetName);
        if ($binary === null || headers_sent()) {
            return false;
        }

        $name = str_replace(['\\', '/', "\r", "\n", '"'], '_', xlsx_clean_text($filename));
        $name = basename($name);
        if ($name === '' || $name === '.' || $name === '..') {
            $name = 'tkt-mady.xlsx';
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . strlen($binary));
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('X-Content-Type-Options: nosniff');

        echo $binary;

        return true;
    }
}
