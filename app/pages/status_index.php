<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];

$deptId = page_department(status_departments($user));
$period = requested_period($user);
$isReviewerOfDept = is_reviewer_of($uid, $deptId);
$hiddenSpecialistIdSet = array_fill_keys(specialist_unviewable_user_id_list(true), true);
$isFinalOfDept = is_final_reviewer_of($uid, $deptId);
$unlistedSpecialistIdSet = $isReviewerOfDept && !$isFinalOfDept ? array_fill_keys(specialist_unviewable_user_id_list(false), true) : $hiddenSpecialistIdSet;
if ($isReviewerOfDept) {
    foreach (db_all('SELECT id FROM users WHERE department_id = ? AND is_active = 1 AND id <> ?', [$deptId, $uid]) as $memberRow) {
        if (!reviewer_can_list_member($uid, $deptId, (int) $memberRow['id'])) {
            $unlistedSpecialistIdSet[(int) $memberRow['id']] = true;
        }
    }
}

if (is_post()) {
    error_page(HTTP_BAD_REQUEST);
}

$filter = get_str('filter', STATUS_FILTER_ALL);
if (!in_array($filter, STATUS_FILTER_LIST, true)) {
    $filter = STATUS_FILTER_ALL;
}

$rows = db_all(
    "SELECT u.id AS user_id, u.display_name, (u.department_id = ? AND u.is_active = 1) AS is_member, r.id AS report_id, r.user_id AS report_user_id, r.department_id AS report_department_id,
            r.status, r.revision, r.submitted_at, r.unchanged, r.deleted_at,
            v.checked_revision AS my_check,
            (SELECT COUNT(*) FROM report_field_comments c WHERE c.report_id = r.id AND c.parent_id IS NULL AND c.thread_status = 'open' AND c.deleted_at IS NULL) AS open_count
       FROM users u
       LEFT JOIN report_records r ON r.user_id = u.id AND r.period = ? AND r.department_id = ? AND r.deleted_at IS NULL
       LEFT JOIN report_reviews v ON v.report_id = r.id AND v.user_id = ?
      WHERE (u.department_id = ? AND u.is_active = 1) OR r.id IS NOT NULL
      ORDER BY u.display_name",
    [$deptId, $period, $deptId, $uid, $deptId]
);

$rows = array_values(array_filter($rows, function (array $row) use ($hiddenSpecialistIdSet): bool {
    return !isset($hiddenSpecialistIdSet[(int) $row['user_id']]);
}));

$stats = ['members' => count($rows), 'submitted' => 0, 'confirmed' => 0, 'unchecked' => 0];
$list = [];
$firstUnchecked = null;
foreach ($rows as $statusRow) {
    $submitted = in_array($statusRow['status'], [REPORT_STATUS_SUBMITTED, REPORT_STATUS_CONFIRMED], true);
    $mine = (int) $statusRow['user_id'] === $uid;
    $reportForPermission = $statusRow['report_id'] === null ? null : [
        'id' => (int) $statusRow['report_id'], 'user_id' => (int) $statusRow['report_user_id'], 'department_id' => $statusRow['report_department_id'],
        'status' => (string) $statusRow['status'], 'deleted_at' => $statusRow['deleted_at'], 'revision' => (int) $statusRow['revision'],
    ];
    $statusRow['can_view'] = $submitted && $reportForPermission !== null && reviewer_can_see_report($uid, $reportForPermission, false);
    $statusRow['my_state'] = (!$statusRow['can_view'] || $mine || !$isReviewerOfDept) ? '' : ($statusRow['my_check'] === null ? MY_CHECK_STATE_UNCHECKED : ((int) $statusRow['my_check'] < (int) $statusRow['revision'] ? MY_CHECK_STATE_UPDATED : MY_CHECK_STATE_CHECKED));
    $checkCounts = $submitted ? report_check_counts($reportForPermission) : ['checked' => 0, 'expected' => 0];
    $statusRow['checked'] = $checkCounts['checked'];
    $statusRow['reviewers'] = $checkCounts['expected'];
    $isUnlisted = isset($unlistedSpecialistIdSet[(int) $statusRow['user_id']])
        || ($isReviewerOfDept && !$mine && !reviewer_can_list_member($uid, $deptId, (int) $statusRow['user_id']));
    if ($submitted) {
        $stats['submitted']++;
    }
    if ($statusRow['status'] === REPORT_STATUS_CONFIRMED) {
        $stats['confirmed']++;
    }
    if ($statusRow['my_state'] === MY_CHECK_STATE_UNCHECKED || $statusRow['my_state'] === MY_CHECK_STATE_UPDATED) {
        $stats['unchecked']++;
        if ($firstUnchecked === null) {
            $firstUnchecked = (int) $statusRow['report_id'];
        }
    }
    $keep = true;
    if ($filter === STATUS_FILTER_UNCHECKED) {
        $keep = in_array($statusRow['my_state'], [MY_CHECK_STATE_UNCHECKED, MY_CHECK_STATE_UPDATED], true);
    } elseif ($filter === STATUS_FILTER_NOT_SUBMITTED) {
        $keep = !$submitted;
    } elseif ($filter === STATUS_FILTER_OPEN_COMMENTS) {
        $keep = (int) $statusRow['open_count'] > 0;
    }
    if ($keep && !$isUnlisted) {
        $list[] = $statusRow;
    }
}
if ($filter === STATUS_FILTER_UNCHECKED && $firstUnchecked !== null && ($_GET['go'] ?? '') === '1') {
    redirect(PATH_REPORTS_VIEW . '?id=' . $firstUnchecked . '&seq=1');
}

render(VIEW_STATUS_INDEX, [
    'title' => t('G08', 'title'), 'user' => $user, 'deptId' => $deptId, 'period' => $period,
    'filter' => $filter, 'list' => $list, 'stats' => $stats, 'firstUnchecked' => $firstUnchecked,
]);
