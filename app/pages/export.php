<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];
$depts = final_departments($user);
$deptId = page_department($depts);
$mobile = is_mobile_request();

if (!is_post()) {
    render('export_index', [
        'title' => t('G10', 'title'), 'user' => $user, 'depts' => $depts, 'mobile' => $mobile,
        'period' => get_str('period', report_target_period($user)),
    ]);
}

if ($mobile) {
    error_page(HTTP_FORBIDDEN, msg('error.export_pc_only'));
}
$format = post_str('format');
if (!in_array($format, [EXPORT_FORMAT_PRINT, EXPORT_FORMAT_XLSX, EXPORT_FORMAT_CSV], true)) {
    error_page(HTTP_BAD_REQUEST);
}
$stamp = date(FORMAT_DATETIME_MINUTE);
$exporter = t('G10', 'exporter', ['name' => $user['display_name'] !== '' ? $user['display_name'] : $user['login_id'], 'login' => $user['login_id'], 'time' => $stamp]);

$from = post_str('from');
$to = post_str('to');
if (!is_valid_period($from) || !is_valid_period($to) || $from > $to) {
    error_page(HTTP_BAD_REQUEST, msg('error.export_period_order'));
}
period_or_fail($from);
period_or_fail($to);
$data = compare_dataset($deptId, $from, $to, true, $user);
if (!$data['rows']) {
    error_page(HTTP_NOT_FOUND, msg('error.export_no_reports'));
}
$periodRangeText = $from !== $to ? t('G10', 'period_range', ['from' => period_label($from), 'to' => period_label($to)]) : period_label($from);
$title = t('G10', 'export_title', ['department' => $depts[$deptId]['name'], 'periods' => $periodRangeText]);
$header = [t('G10', 'period_column')];
$printNowrapColumnList = [true];
foreach ($data['columns'] as $f) {
    $header[] = $f['label'];
    $printNowrapColumnList[] = false;
}
$rows = [];
foreach ($data['rows'] as $r) {
    $line = [$r['period']];
    foreach ($data['columns'] as $f) {
        $line[] = $r['cells'][$f['code']]['text'] ?? '';
    }
    $rows[] = $line;
}
$fileBase = 'report_' . preg_replace(PATTERN_FILE_NAME_UNSAFE, '_', $depts[$deptId]['name']) . '_' . $from . ($from !== $to ? '_' . $to : '');

$headerLines = [t('G00', 'field_conf.internal'), $title, $exporter];
if ($format === EXPORT_FORMAT_PRINT) {
    render('export_print', [
        'title' => $title, 'user' => $user, 'headerLines' => $headerLines, 'header' => $header, 'rows' => $rows,
        'nowrapColumnList' => $printNowrapColumnList,
    ]);
}
$filename = $fileBase . '_' . date(FORMAT_FILE_STAMP) . '.' . $format;
send_security_headers();
if ($format === EXPORT_FORMAT_CSV) {
    header('Content-Type: text/csv; charset=UTF-8');
    $body = export_csv($headerLines, $header, $rows);
} else {
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $body = export_xlsx(t('G10', 'sheet_name'), $headerLines, $header, $rows);
}
header("Content-Disposition: attachment; filename=\"export.{$format}\"; filename*=UTF-8''" . rawurlencode($filename));
header('Content-Length: ' . strlen($body));
echo $body;
exit;
