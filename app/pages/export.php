<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];
$depts = final_departments($user);
$deptId = page_department($depts);
$mobile = is_mobile_request();

if (!is_post()) {
    render(VIEW_EXPORT_INDEX, [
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

$periodFrom = post_str('from');
$periodTo = post_str('to');
if (!is_valid_period($periodFrom) || !is_valid_period($periodTo) || $periodFrom > $periodTo) {
    error_page(HTTP_BAD_REQUEST, msg('error.export_period_order'));
}
period_or_fail($periodFrom);
period_or_fail($periodTo);
$data = compare_dataset($deptId, $periodFrom, $periodTo, true, $user);
if (!$data['rows']) {
    error_page(HTTP_NOT_FOUND, msg('error.export_no_reports'));
}
$periodRangeText = $periodFrom !== $periodTo ? t('G10', 'period_range', ['from' => period_label($periodFrom), 'to' => period_label($periodTo)]) : period_label($periodFrom);
$title = t('G10', 'export_title', ['department' => $depts[$deptId]['name'], 'periods' => $periodRangeText]);
$header = [t('G10', 'period_column')];
$printNowrapColumnList = [true];
foreach ($data['columns'] as $column) {
    $header[] = $column['label'];
    $printNowrapColumnList[] = false;
}
$rows = [];
foreach ($data['rows'] as $dataRow) {
    $line = [$dataRow['period']];
    foreach ($data['columns'] as $column) {
        $line[] = $dataRow['cells'][$column['code']]['text'] ?? '';
    }
    $rows[] = $line;
}
$fileBase = 'report_' . preg_replace(PATTERN_FILE_NAME_UNSAFE, '_', $depts[$deptId]['name']) . '_' . $periodFrom . ($periodFrom !== $periodTo ? '_' . $periodTo : '');

$headerLines = [t('G00', 'field_conf.internal'), $title, $exporter];
if ($format === EXPORT_FORMAT_PRINT) {
    render(VIEW_EXPORT_PRINT, [
        'title' => $title, 'user' => $user, 'headerLines' => $headerLines, 'header' => $header, 'rows' => $rows,
        'nowrapColumnList' => $printNowrapColumnList,
    ]);
}
$filename = $fileBase . '_' . date(FORMAT_FILE_STAMP) . '.' . $format;
send_security_headers();
if ($format === EXPORT_FORMAT_CSV) {
    header(HEADER_CONTENT_TYPE_CSV);
    $body = export_csv($headerLines, $header, $rows);
} else {
    header(HEADER_CONTENT_TYPE_XLSX);
    $body = export_xlsx(t('G10', 'sheet_name'), $headerLines, $header, $rows);
}
header(sprintf(HEADER_CONTENT_DISPOSITION_FORMAT, $format, rawurlencode($filename)));
header(HEADER_CONTENT_LENGTH_PREFIX . strlen($body));
echo $body;
exit;
