<?php

declare(strict_types=1);

function compare_dataset(int $deptId, string $fromPeriod, string $toPeriod, bool $withValues, ?array $viewer = null): array
{
    $reports = db_all(
        "SELECT r.*, u.display_name FROM report_records r JOIN users u ON u.id = r.user_id
          WHERE r.department_id = ? AND r.period BETWEEN ? AND ? AND r.status IN ('submitted', 'confirmed') AND r.deleted_at IS NULL
          ORDER BY r.period, u.display_name",
        [$deptId, $fromPeriod, $toPeriod]
    );
    if ($viewer !== null) {
        $reports = array_values(array_filter($reports, function (array $reportRow) use ($viewer): bool {
            return can_view_report($viewer, $reportRow);
        }));
    }
    $columns = [];
    foreach (form_template_fields() as $f) {
        $columns[] = $f;
    }
    $rows = [];
    foreach ($reports as $r) {
        $rid = (int) $r['id'];
        $valueByFieldId = $withValues ? report_values($rid) : [];
        $row = ['report_id' => $rid, 'period' => $r['period'], 'name' => $r['display_name'], 'status' => $r['status'], 'cells' => []];
        foreach ($withValues ? $columns : [] as $f) {
            $value = (string) ($valueByFieldId[$f['id']]['value'] ?? '');
            $row['cells'][$f['code']] = ['text' => $value, 'value' => $value];
        }
        $rows[] = $row;
    }
    return ['columns' => $columns, 'rows' => $rows, 'reports' => count($reports)];
}

function export_safe_cell(string $s): string
{
    if ($s !== '' && (strpos("=+-@\t\r", $s[0]) !== false || preg_match('/\A[\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]/u', $s) === 1)) {
        return "'" . $s;
    }
    return $s;
}

function is_mobile_request(): bool
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    return preg_match('/iPhone|iPod|Android.*Mobile|Mobile Safari|Windows Phone/i', $ua) === 1;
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
    $time = (int) ((date('H') << 11) | (date('i') << 5) | (int) (date('s') / 2));
    $date = (int) (((date('Y') - 1980) << 9) | (date('n') << 5) | date('j'));
    foreach ($files as $name => $content) {
        $crc = crc32($content);
        $len = strlen($content);
        $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, $time, $date, $crc, $len, $len, strlen($name), 0) . $name;
        $data .= $local . $content;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, $time, $date, $crc, $len, $len, strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
        $offset += strlen($local) + $len;
    }
    $end = pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($central), $offset, 0);
    return $data . $central . $end;
}

function xlsx_text_width(string $text): int
{
    $maxWidth = 0;
    foreach (explode("\n", str_replace("\r", '', $text)) as $line) {
        $characterList = preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY);
        if ($characterList === false) {
            $maxWidth = max($maxWidth, strlen($line));
            continue;
        }
        $lineWidth = 0;
        foreach ($characterList as $character) {
            $lineWidth += (strlen($character) === 1 || preg_match('/\A[\x{FF61}-\x{FF9F}]\z/u', $character) === 1) ? 1 : 2;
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
        $m = ($i - 1) % 26;
        $s = chr(65 + $m) . $s;
        $i = intdiv($i - 1, 26);
    }
    return $s;
}

function export_xlsx(string $sheetName, array $headerLines, array $header, array $rows): string
{
    $x = function (string $s): string {
        $s = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s);
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    };
    $all = [];
    foreach ($headerLines as $hl) {
        $all[] = ['cells' => [$hl], 'style' => 1];
    }
    $all[] = ['cells' => [], 'style' => 0];
    $all[] = ['cells' => $header, 'style' => 2];
    $columnWidthList = [];
    foreach (array_merge([$header], $rows) as $cellList) {
        foreach (array_values($cellList) as $columnIndex => $cellValue) {
            $columnWidthList[$columnIndex] = max($columnWidthList[$columnIndex] ?? 0, xlsx_text_width((string) $cellValue));
        }
    }
    $columnXml = '';
    foreach ($columnWidthList as $columnIndex => $textWidth) {
        $columnXml .= '<col min="' . ($columnIndex + 1) . '" max="' . ($columnIndex + 1) . '" width="' . min(255, max(6, (int) ceil($textWidth * 1.05) + 2)) . '" customWidth="1"/>';
    }
    foreach ($rows as $r) {
        $all[] = ['cells' => $r, 'style' => 0];
    }
    $sheetRows = '';
    foreach ($all as $ri => $row) {
        $sheetRows .= '<row r="' . ($ri + 1) . '">';
        foreach ($row['cells'] as $ci => $cell) {
            $sheetRows .= '<c r="' . xlsx_col($ci) . ($ri + 1) . '" t="inlineStr"' . ($row['style'] ? ' s="' . $row['style'] . '"' : ' s="3"') . '><is><t xml:space="preserve">' . $x((string) $cell) . '</t></is></c>';
        }
        $sheetRows .= '</row>';
    }
    $headerFooter = '<headerFooter><oddHeader>&amp;L' . $x('社外秘') . '&amp;R' . $x($headerLines[2] ?? '') . '</oddHeader><oddFooter>&amp;C&amp;P / &amp;N</oddFooter></headerFooter>';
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
            . '<sheets><sheet name="' . $x(mb_substr($sheetName, 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>',
        'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="3"><font><sz val="10"/><name val="BIZ UDゴシック"/></font><font><b/><sz val="10"/><color rgb="FFCF222E"/><name val="BIZ UDゴシック"/></font><font><b/><sz val="10"/><name val="BIZ UDゴシック"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFEAEEF2"/></patternFill></fill></fills>'
            . '<borders count="1"><border/></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment wrapText="1" vertical="top"/></xf></cellXfs>'
            . '</styleSheet>',
        'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . ($columnXml !== '' ? '<cols>' . $columnXml . '</cols>' : '')
            . '<sheetData>' . $sheetRows . '</sheetData>'
            . '<pageSetup orientation="landscape" paperSize="9"/>' . $headerFooter . '</worksheet>',
    ];
    return zip_store($files);
}
