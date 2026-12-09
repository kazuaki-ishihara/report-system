<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];

$depts = status_departments($user);
if (!$depts) {
    error_page(403);
}
$period = get_str('period', report_target_period($user));
if (!report_period_in_range($period)) {
    error_page(400, msg('対象月は、当月と過去 3 か月から選んでください。'));
}
$deptId = main_department_id();
if (!isset($depts[$deptId])) {
    error_page(403);
}
$isReviewerOfDept = is_reviewer_of($uid, $deptId);
$doesCheckInDept = $isReviewerOfDept && reviewer_does_check($uid, $deptId);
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
    error_page(400);
}

$filter = get_str('filter', 'all');
if (!in_array($filter, ['all', 'unchecked', 'not_submitted', 'open_comments'], true)) {
    $filter = 'all';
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
foreach ($rows as $r) {
    $submitted = in_array($r['status'], ['submitted', 'confirmed'], true);
    $mine = (int) $r['user_id'] === $uid;
    $reportForPermission = $r['report_id'] === null ? null : [
        'id' => (int) $r['report_id'], 'user_id' => (int) $r['report_user_id'], 'department_id' => $r['report_department_id'],
        'status' => (string) $r['status'], 'deleted_at' => $r['deleted_at'], 'revision' => (int) $r['revision'],
    ];
    $r['can_view'] = $submitted && $reportForPermission !== null && reviewer_can_see_report($uid, $reportForPermission, false);
    $r['my_state'] = (!$r['can_view'] || $mine || !$doesCheckInDept) ? '' : ($r['my_check'] === null ? 'unchecked' : ((int) $r['my_check'] < (int) $r['revision'] ? 'updated' : 'checked'));
    $checkCounts = $submitted ? report_check_counts($reportForPermission) : ['checked' => 0, 'expected' => 0];
    $r['checked'] = $checkCounts['checked'];
    $r['reviewers'] = $checkCounts['expected'];
    $isUnlisted = isset($unlistedSpecialistIdSet[(int) $r['user_id']])
        || ($isReviewerOfDept && !$mine && !reviewer_can_list_member($uid, $deptId, (int) $r['user_id']));
    if ($submitted) {
        $stats['submitted']++;
    }
    if ($r['status'] === 'confirmed') {
        $stats['confirmed']++;
    }
    if ($r['my_state'] === 'unchecked' || $r['my_state'] === 'updated') {
        $stats['unchecked']++;
        if ($firstUnchecked === null) {
            $firstUnchecked = (int) $r['report_id'];
        }
    }
    $keep = true;
    if ($filter === 'unchecked') {
        $keep = in_array($r['my_state'], ['unchecked', 'updated'], true);
    } elseif ($filter === 'not_submitted') {
        $keep = !$submitted;
    } elseif ($filter === 'open_comments') {
        $keep = (int) $r['open_count'] > 0;
    }
    if ($keep && !$isUnlisted) {
        $list[] = $r;
    }
}
if ($filter === 'unchecked' && $firstUnchecked !== null && ($_GET['go'] ?? '') === '1') {
    redirect('/reports/view.php?id=' . $firstUnchecked . '&seq=1');
}

render('status_index', [
    'title' => '提出状況', 'user' => $user, 'depts' => $depts, 'deptId' => $deptId, 'period' => $period,
    'filter' => $filter, 'list' => $list, 'stats' => $stats, 'firstUnchecked' => $firstUnchecked,
]);
