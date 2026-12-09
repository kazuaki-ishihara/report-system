<?php

declare(strict_types=1);

function export_safe_cell(string $s): string
{
    if ($s !== '' && (strpos("=+-@\t\r", $s[0]) !== false || preg_match(PATTERN_FULL_WIDTH_FORMULA_START, $s) === 1)) {
        return "'" . $s;
    }
    return $s;
}

function export_csv(array $headerLines, array $header, array $rows): string
{
    $line = function (array $cells): string {
        return implode(',', array_map(function ($c) {
            return '"' . str_replace('"', '""', export_safe_cell((string) $c)) . '"';
        }, $cells)) . "\r\n";
    };
    $out = "\xEF\xBB\xBF";
    foreach ($headerLines as $hl) {
        $out .= $line([$hl]);
    }
    $out .= $line($header);
    foreach ($rows as $r) {
        $out .= $line($r);
    }
    return $out;
}

function zip_store(array $files): string
{
    $data = '';
    $central = '';
    $offset = 0;
    $time = (int) ((date(FORMAT_HOUR) << DOS_HOUR_SHIFT) | (date(FORMAT_MINUTE) << DOS_MINUTE_SHIFT) | (int) (date(FORMAT_SECOND) / DOS_SECOND_DIVISOR));
    $date = (int) (((date(FORMAT_YEAR) - DOS_YEAR_BASE) << DOS_YEAR_SHIFT) | (date(FORMAT_MONTH_NUMBER) << DOS_MONTH_SHIFT) | date(FORMAT_DAY_NUMBER));
    foreach ($files as $name => $content) {
        $crc = crc32($content);
        $len = strlen($content);
        $local = pack('VvvvvvVVVvv', ZIP_LOCAL_FILE_SIGNATURE, ZIP_VERSION, ZIP_FLAG_UTF8, 0, $time, $date, $crc, $len, $len, strlen($name), 0) . $name;
        $data .= $local . $content;
        $central .= pack('VvvvvvvVVVvvvvvVV', ZIP_CENTRAL_DIRECTORY_SIGNATURE, ZIP_VERSION, ZIP_VERSION, ZIP_FLAG_UTF8, 0, $time, $date, $crc, $len, $len, strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
        $offset += strlen($local) + $len;
    }
    $end = pack('VvvvvVVv', ZIP_END_SIGNATURE, 0, 0, count($files), count($files), strlen($central), $offset, 0);
    return $data . $central . $end;
}

function xlsx_text_width(string $text): int
{
    $maxWidth = 0;
    foreach (explode("\n", str_replace("\r", '', $text)) as $line) {
        $characterList = preg_split(PATTERN_UTF8, $line, -1, PREG_SPLIT_NO_EMPTY);
        if ($characterList === false) {
            $maxWidth = max($maxWidth, strlen($line));
            continue;
        }
        $lineWidth = 0;
        foreach ($characterList as $character) {
            $lineWidth += (strlen($character) === 1 || preg_match(PATTERN_HALF_WIDTH_KATAKANA, $character) === 1) ? TEXT_WIDTH_NARROW : TEXT_WIDTH_WIDE;
        }
        $maxWidth = max($maxWidth, $lineWidth);
    }
    return $maxWidth;
}

function xlsx_col(int $i): string
{
    $s = '';
    $i++;
    while ($i > 0) {
        $m = ($i - 1) % XLSX_COLUMN_LETTER_COUNT;
        $s = chr(XLSX_COLUMN_FIRST_LETTER_CODE + $m) . $s;
        $i = intdiv($i - 1, XLSX_COLUMN_LETTER_COUNT);
    }
    return $s;
}

function export_xlsx(string $sheetName, array $headerLines, array $header, array $rows): string
{
    $x = function (string $s): string {
        $s = (string) preg_replace(PATTERN_EXPORT_CONTROL_CHARACTER, '', $s);
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, TEXT_ENCODING);
    };
    $all = [];
    foreach ($headerLines as $hl) {
        $all[] = ['cells' => [$hl], 'style' => XLSX_STYLE_TITLE];
    }
    $all[] = ['cells' => [], 'style' => XLSX_STYLE_NORMAL];
    $all[] = ['cells' => $header, 'style' => XLSX_STYLE_HEADER];
    $columnWidthList = [];
    foreach (array_merge([$header], $rows) as $cellList) {
        foreach (array_values($cellList) as $columnIndex => $cellValue) {
            $columnWidthList[$columnIndex] = max($columnWidthList[$columnIndex] ?? 0, xlsx_text_width((string) $cellValue));
        }
    }
    $columnXml = '';
    foreach ($columnWidthList as $columnIndex => $textWidth) {
        $columnXml .= '<col min="' . ($columnIndex + 1) . '" max="' . ($columnIndex + 1) . '" width="' . min(XLSX_COLUMN_MAX_WIDTH, max(XLSX_COLUMN_MIN_WIDTH, (int) ceil($textWidth * XLSX_COLUMN_WIDTH_RATIO) + XLSX_COLUMN_PADDING)) . '" customWidth="1"/>';
    }
    foreach ($rows as $r) {
        $all[] = ['cells' => $r, 'style' => XLSX_STYLE_NORMAL];
    }
    $sheetRows = '';
    foreach ($all as $ri => $row) {
        $sheetRows .= '<row r="' . ($ri + 1) . '">';
        foreach ($row['cells'] as $ci => $cell) {
            $sheetRows .= '<c r="' . xlsx_col($ci) . ($ri + 1) . '" t="inlineStr"' . ($row['style'] ? ' s="' . $row['style'] . '"' : ' s="' . XLSX_STYLE_BODY . '"') . '><is><t xml:space="preserve">' . $x((string) $cell) . '</t></is></c>';
        }
        $sheetRows .= '</row>';
    }
    $headerFooter = '<headerFooter><oddHeader>&amp;L' . $x(t('G00', 'field_conf.internal')) . '&amp;R' . $x($headerLines[2] ?? '') . '</oddHeader><oddFooter>&amp;C&amp;P / &amp;N</oddFooter></headerFooter>';
    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $x(mb_substr($sheetName, 0, XLSX_SHEET_NAME_MAX_LENGTH)) . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>',
        'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="' . XLSX_FONT_COUNT . '"><font><sz val="' . XLSX_FONT_SIZE . '"/><name val="BIZ UDGothic"/></font><font><b/><sz val="' . XLSX_FONT_SIZE . '"/><color rgb="FFCF222E"/><name val="BIZ UDGothic"/></font><font><b/><sz val="' . XLSX_FONT_SIZE . '"/><name val="BIZ UDGothic"/></font></fonts>'
            . '<fills count="' . XLSX_FILL_COUNT . '"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFEAEEF2"/></patternFill></fill></fills>'
            . '<borders count="1"><border/></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="' . XLSX_CELL_STYLE_COUNT . '"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="' . XLSX_FONT_HEADER . '" fillId="' . XLSX_FILL_HEADER . '" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="' . XLSX_NUMBER_FORMAT_TEXT . '" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment wrapText="1" vertical="top"/></xf></cellXfs>'
            . '</styleSheet>',
        'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . ($columnXml !== '' ? '<cols>' . $columnXml . '</cols>' : '')
            . '<sheetData>' . $sheetRows . '</sheetData>'
            . '<pageSetup orientation="landscape" paperSize="' . XLSX_PAPER_SIZE_A4 . '"/>' . $headerFooter . '</worksheet>',
    ];
    return zip_store($files);
}
