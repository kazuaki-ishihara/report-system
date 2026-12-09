<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];
$deptId = page_department(reviewable_departments($user));

if (isset($_GET['cell'])) {
    if (preg_match(PATTERN_COMPARE_CELL, get_str('cell'), $cellMatch) !== 1) {
        error_page(HTTP_BAD_REQUEST);
    }
    [, $rid, $fid] = array_map('intval', $cellMatch);
    $report = report_find($rid);
    if ($report === null || !reviewer_can_see_report($uid, $report, false) || $report['status'] === REPORT_STATUS_DRAFT) {
        json_response(['ok' => false], HTTP_NOT_FOUND);
    }
    $def = null;
    foreach (form_snapshot_fields($rid) as $field) {
        if ($field['id'] === $fid) {
            $def = $field;
        }
    }
    if ($def === null) {
        json_response(['ok' => false], HTTP_NOT_FOUND);
    }
    $valueText = report_values($rid)[$fid]['value'] ?? '';
    json_response(['ok' => true, 'text' => (string) $valueText]);
}

$period = requested_period($user);

$data = compare_dataset($deptId, $period, $period, false, $user);
$hasFree = [];
foreach ($data['rows'] as $dataRow) {
    foreach (db_all("SELECT v.field_id FROM report_field_values v WHERE v.report_id = ? AND v.value_text <> ''", [$dataRow['report_id']]) as $valueText) {
        $hasFree[$dataRow['report_id'] . ':' . (int) $valueText['field_id']] = true;
    }
}

render(VIEW_STATUS_COMPARE, [
    'title' => t('G09', 'title'), 'user' => $user, 'deptId' => $deptId, 'period' => $period,
    'data' => $data, 'hasFree' => $hasFree,
]);
