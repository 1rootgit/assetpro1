<?php
/** Create a styled Office Open XML workbook using the PHP zlib extension. */
function excel_xml($value): string
{
    $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string)($value ?? '')) ?? '';
    return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function excel_column(int $index): string
{
    $name = '';
    for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
        $name = chr(65 + ($index - 1) % 26) . $name;
    }
    return $name;
}

/** Package XML parts as a ZIP archive without requiring the optional zip extension. */
function excel_zip(array $parts): string
{
    $body = $directory = '';
    foreach ($parts as $name => $data) {
        $compressed = gzdeflate($data, 6);
        $crc = crc32($data);
        $offset = strlen($body);
        $size = strlen($data);
        $packed = strlen($compressed);
        $length = strlen($name);
        $body .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 8, 0, 33, $crc, $packed, $size, $length, 0) . $name . $compressed;
        $directory .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 8, 0, 33, $crc, $packed, $size, $length, 0, 0, 0, 0, 0, $offset) . $name;
    }
    return $body . $directory . pack('VvvvvVVv', 0x06054b50, 0, 0, count($parts), count($parts), strlen($directory), strlen($body), 0);
}

function excel_workbook(string $title, array $headers, array $rows, array $widths, array $dates = [], array $numbers = [], ?int $statusColumn = null): string
{
    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $last = excel_column(count($headers) - 1);
    $end = max(3, count($rows) + 3);
    $cell = function (string $ref, $value, int $style, bool $numeric = false): string {
        if ($numeric && $value !== null && $value !== '' && is_numeric($value)) {
            return '<c r="' . $ref . '" s="' . $style . '"><v>' . excel_xml($value) . '</v></c>';
        }
        return '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . excel_xml($value) . '</t></is></c>';
    };
    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="' . $ns . '">'
        . '<dimension ref="A1:' . $last . $end . '"/><sheetViews><sheetView workbookViewId="0" showGridLines="0"><pane ySplit="3" topLeftCell="A4" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="18"/><cols>';
    foreach ($headers as $i => $_) {
        $sheet .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . ($widths[$i] ?? 20) . '" customWidth="1"/>';
    }
    $sheet .= '</cols><sheetData><row r="1" ht="32" customHeight="1">' . $cell('A1', 'AssetPro  |  ' . $title, 1) . '</row>'
        . '<row r="2" ht="23" customHeight="1">' . $cell('A2', count($rows) . ' enregistrement(s) · Export du ' . date('d/m/Y'), 2) . '</row>'
        . '<row r="3" ht="26" customHeight="1">';
    foreach ($headers as $i => $h) $sheet .= $cell(excel_column($i) . '3', $h, 3);
    $sheet .= '</row>';
    foreach ($rows as $r => $row) {
        $n = $r + 4;
        $sheet .= '<row r="' . $n . '" ht="22" customHeight="1">';
        foreach ($headers as $i => $_) {
            $v = $row[$i] ?? null;
            $style = $r % 2 ? 5 : 4;
            $numeric = false;
            if (in_array($i, $dates, true) && is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
                $v = (int)((gmmktime(0, 0, 0, (int)$m[2], (int)$m[3], (int)$m[1]) - gmmktime(0, 0, 0, 12, 30, 1899)) / 86400);
                $style = $r % 2 ? 7 : 6; $numeric = true;
            } elseif (in_array($i, $numbers, true) && $v !== null && $v !== '' && is_numeric($v)) {
                $style = $r % 2 ? 9 : 8; $numeric = true;
            } elseif ($i === $statusColumn) {
                $style = ['En service'=>10, 'En maintenance'=>11, 'Hors service'=>12, 'Manquant'=>13][$v ?? ''] ?? $style;
            }
            $sheet .= $cell(excel_column($i) . $n, $v, $style, $numeric);
        }
        $sheet .= '</row>';
    }
    $sheet .= '</sheetData><autoFilter ref="A3:' . $last . $end . '"/><mergeCells count="2"><mergeCell ref="A1:' . $last . '1"/><mergeCell ref="A2:' . $last . '2"/></mergeCells></worksheet>';
    $fonts = '<fonts count="4"><font><sz val="11"/><name val="Calibri"/><color rgb="FF20334D"/></font><font><b/><sz val="18"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font><font><sz val="11"/><name val="Calibri"/><color rgb="FF315480"/></font><font><b/><sz val="11"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font></fonts>';
    $colors = ['17365D','E6EFFB','2864C5','FFFFFF','F1F6FC','DDF5E9','FFF0CC','FFE0E0','EDE3FF'];
    $fills = '<fills count="11"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>';
    foreach ($colors as $color) $fills .= '<fill><patternFill patternType="solid"><fgColor rgb="FF' . $color . '"/><bgColor indexed="64"/></patternFill></fill>';
    $fills .= '</fills>';
    $styles = [[0,0,0],[1,2,0],[2,3,0],[3,4,0],[0,5,0],[0,6,0],[0,5,14],[0,6,14],[0,5,4],[0,6,4],[0,7,0],[0,8,0],[0,9,0],[0,10,0]];
    $xfs = '<cellXfs count="14">';
    foreach ($styles as [$font,$fill,$num]) $xfs .= '<xf numFmtId="' . $num . '" fontId="' . $font . '" fillId="' . $fill . '" borderId="0" xfId="0" applyFill="1" applyFont="1" applyNumberFormat="1"/>';
    $xfs .= '</cellXfs>';
    $stylesXml = '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="' . $ns . '">' . $fonts . $fills . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' . $xfs . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    return excel_zip([
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="' . $ns . '" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . excel_xml($title) . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => $stylesXml,
        'xl/worksheets/sheet1.xml' => $sheet,
    ]);
}
