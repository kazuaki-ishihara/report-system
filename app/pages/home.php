<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];

$period = report_target_period($user);
$prevPeriod = period_shift($period, -1);

$mine = db_one('SELECT id, status FROM report_records WHERE user_id = ? AND period = ? AND deleted_at IS NULL', [$uid, $period]);
$prev = db_one('SELECT id, status FROM report_records WHERE user_id = ? AND period = ? AND deleted_at IS NULL', [$uid, $prevPeriod]);
$closeDate = report_close_date($user, $period);
$currentPeriod = date('Y-m');
$currentMine = $currentPeriod !== $period
    ? db_one('SELECT id, status FROM report_records WHERE user_id = ? AND period = ? AND deleted_at IS NULL', [$uid, $currentPeriod])
    : null;
$closeSoon = $closeDate !== null && strtotime($closeDate) - strtotime(date('Y-m-d')) <= 3 * 86400;

$openComments = db_all(
    "SELECT c.id, c.report_id, COALESCE(rf.label, '報告全体') AS field_label, u.display_name AS author
       FROM report_field_comments c
       JOIN report_records r ON r.id = c.report_id
       LEFT JOIN report_record_fields rf ON rf.report_id = c.report_id AND rf.field_id = c.field_id
       JOIN users u ON u.id = c.user_id
      WHERE r.user_id = ? AND r.deleted_at IS NULL
        AND c.parent_id IS NULL AND c.thread_status = 'open' AND c.deleted_at IS NULL
      ORDER BY c.created_at",
    [$uid]
);

$reviewSections = [];
foreach (reviewer_departments($uid) as $deptId => $isFinal) {
    $dept = db_one('SELECT id, name FROM departments WHERE id = ? AND is_active = 1', [$deptId]);
    if ($dept === null) {
        continue;
    }
    $doesCheck = reviewer_does_check($uid, (int) $deptId);
    $unchecked = 0;
    foreach (!$doesCheck ? [] : db_all(
        "SELECT r.* FROM report_records r
           LEFT JOIN report_reviews v ON v.report_id = r.id AND v.user_id = ?
          WHERE r.department_id = ? AND r.period = ? AND r.status IN ('submitted', 'confirmed')
            AND r.deleted_at IS NULL AND r.user_id <> ?
            AND (v.report_id IS NULL OR v.checked_revision < r.revision)",
        [$uid, $deptId, $period, $uid]
    ) as $uncheckedReport) {
        $unchecked += can_view_report($user, $uncheckedReport) ? 1 : 0;
    }
    $answered = (int) db_val(
        "SELECT COUNT(*) FROM report_field_comments c JOIN report_records r ON r.id = c.report_id
          WHERE c.user_id = ? AND r.department_id = ? AND c.parent_id IS NULL
            AND c.thread_status = 'answered' AND c.deleted_at IS NULL AND r.deleted_at IS NULL
            AND r.user_id NOT IN (" . specialist_unviewable_id_sql($isFinal) . ')',
        [$uid, $deptId]
    );
    $notSubmitted = null;
    if ($isFinal) {
        $notSubmitted = (int) db_val(
            "SELECT COUNT(*) FROM users u
              WHERE u.department_id = ? AND u.is_active = 1 AND u.id NOT IN (" . specialist_unviewable_id_sql(true) . ")
                AND NOT EXISTS (SELECT 1 FROM report_records r WHERE r.user_id = u.id AND r.period = ?
                                AND r.status IN ('submitted', 'confirmed') AND r.deleted_at IS NULL)",
            [$deptId, $period]
        );
    }
    $reviewSections[] = [
        'dept' => $dept, 'isFinal' => $isFinal, 'unchecked' => $unchecked, 'doesCheck' => $doesCheck,
        'answered' => $answered, 'notSubmitted' => $notSubmitted,
    ];
}

$roleDutyList = role_summary_duty_list($uid);
render('home', [
    'roleLabelList'               => role_summary_label_list($user),
    'roleDutyTextList'            => array_map('role_summary_duty_text', $roleDutyList),
    'rolePermissionList'          => role_summary_permission_list($user, $roleDutyList),
    'title'          => 'ホーム',
    'user'           => $user,
    'period'         => $period,
    'prevPeriod'     => $prevPeriod,
    'mine'           => $mine,
    'prev'           => $prev,
    'currentPeriod'  => $currentPeriod,
    'currentMine'    => $currentMine,
    'closeDate'      => $closeDate,
    'closeSoon'      => $closeSoon,
    'openComments'   => $openComments,
    'reviewSections' => $reviewSections,
]);
