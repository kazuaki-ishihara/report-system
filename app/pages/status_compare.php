<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];
$deptId = page_department(reviewable_departments($user));

if (isset($_GET['cell'])) {
    if (preg_match(PATTERN_COMPARE_CELL, get_str('cell'), $m) !== 1) {
        error_page(HTTP_BAD_REQUEST);
    }
    [$_x, $rid, $fid] = array_map('intval', $m);
    $report = report_find($rid);
    if ($report === null || !reviewer_can_see_report($uid, $report, false) || $report['status'] === REPORT_STATUS_DRAFT) {
        json_response(['ok' => false], HTTP_NOT_FOUND);
    }
    $def = null;
    foreach (form_snapshot_fields($rid) as $f) {
        if ($f['id'] === $fid) {
            $def = $f;
        }
    }
    if ($def === null) {
        json_response(['ok' => false], HTTP_NOT_FOUND);
    }
    $v = report_values($rid)[$fid]['value'] ?? '';
    json_response(['ok' => true, 'text' => (string) $v]);
}

$period = requested_period($user);

$data = compare_dataset($deptId, $period, $period, false, $user);
$hasFree = [];
foreach ($data['rows'] as $r) {
    foreach (db_all("SELECT v.field_id FROM report_field_values v WHERE v.report_id = ? AND v.value_text <> ''", [$r['report_id']]) as $v) {
        $hasFree[$r['report_id'] . ':' . (int) $v['field_id']] = true;
    }
}

render('status_compare', [
    'title' => t('G09', 'title'), 'user' => $user, 'deptId' => $deptId, 'period' => $period,
    'data' => $data, 'hasFree' => $hasFree,
]);
