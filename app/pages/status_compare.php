<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];
$depts = reviewable_departments($user);
if (!$depts) {
    error_page(403);
}

if (isset($_GET['cell'])) {
    if (preg_match('/\A(\d+):(\d+)\z/', get_str('cell'), $m) !== 1) {
        error_page(400);
    }
    [$_x, $rid, $fid] = array_map('intval', $m);
    $report = report_find($rid);
    if ($report === null || !reviewer_can_see_report($uid, $report, false) || $report['status'] === 'draft') {
        json_response(['ok' => false], 404);
    }
    $def = null;
    foreach (form_snapshot_fields($rid) as $f) {
        if ($f['id'] === $fid) {
            $def = $f;
        }
    }
    if ($def === null) {
        json_response(['ok' => false], 404);
    }
    $v = report_values($rid)[$fid]['value'] ?? '';
    json_response(['ok' => true, 'text' => (string) $v]);
}

$period = get_str('period', report_target_period($user));
if (!report_period_in_range($period)) {
    error_page(400, msg('対象月は、当月と過去 3 か月から選んでください。'));
}
$deptId = main_department_id();
if (!isset($depts[$deptId])) {
    error_page(403);
}

$data = compare_dataset($deptId, $period, $period, false, $user);
$hasFree = [];
foreach ($data['rows'] as $r) {
    foreach (db_all("SELECT v.field_id FROM report_field_values v WHERE v.report_id = ? AND v.value_text <> ''", [$r['report_id']]) as $v) {
        $hasFree[$r['report_id'] . ':' . (int) $v['field_id']] = true;
    }
}

render('status_compare', [
    'title' => '横並び', 'user' => $user, 'depts' => $depts, 'deptId' => $deptId, 'period' => $period,
    'data' => $data, 'hasFree' => $hasFree,
]);
