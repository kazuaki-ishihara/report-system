<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];
$depts = final_departments($user);
if (!$depts) {
    error_page(403);
}
$mobile = is_mobile_request();

if (!is_post()) {
    render('export_index', [
        'title' => '出力', 'user' => $user, 'depts' => $depts, 'mobile' => $mobile,
        'period' => get_str('period', report_target_period($user)),
    ]);
}

if ($mobile) {
    error_page(403, msg('出力は PC から行ってください。'));
}
$format = post_str('format');
if (!in_array($format, ['print', 'xlsx', 'csv'], true)) {
    error_page(400);
}
$stamp = date('Y-m-d H:i');
$exporter = '出力者: ' . ($user['display_name'] !== '' ? $user['display_name'] : $user['login_id']) . '（' . $user['login_id'] . '）  出力日時: ' . $stamp;

$deptId = main_department_id();
if (!isset($depts[$deptId])) {
    error_page(403);
}
$from = post_str('from');
$to = post_str('to');
if (!is_valid_period($from) || !is_valid_period($to) || $from > $to) {
    error_page(400, msg('対象月を正しく選んでください（開始 ≦ 終了）。'));
}
if (!report_period_in_range($from) || !report_period_in_range($to)) {
    error_page(400, msg('対象月は、当月と過去 3 か月から選んでください。'));
}
$data = compare_dataset($deptId, $from, $to, true, $user);
if (!$data['rows']) {
    error_page(404, msg('出力する報告がありません。'));
}
$title = '月次報告 ' . $depts[$deptId]['name'] . ' ' . period_label($from) . ($from !== $to ? '〜' . period_label($to) : '');
$header = ['対象月'];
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
$fileBase = 'report_' . preg_replace('/[^\p{L}\p{N}]+/u', '_', $depts[$deptId]['name']) . '_' . $from . ($from !== $to ? '_' . $to : '');

$headerLines = ['社外秘', $title, $exporter];
if ($format === 'print') {
    render('export_print', [
        'title' => $title, 'user' => $user, 'headerLines' => $headerLines, 'header' => $header, 'rows' => $rows,
        'nowrapColumnList' => $printNowrapColumnList,
    ]);
}
$filename = $fileBase . '_' . date('Ymd-Hi') . '.' . $format;
send_security_headers();
if ($format === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    $body = export_csv($headerLines, $header, $rows);
} else {
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $body = export_xlsx('報告', $headerLines, $header, $rows);
}
header("Content-Disposition: attachment; filename=\"export.{$format}\"; filename*=UTF-8''" . rawurlencode($filename));
header('Content-Length: ' . strlen($body));
echo $body;
exit;
