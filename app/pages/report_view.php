<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];

$id = input_id('id');
$report = report_find($id);
if ($report === null || !can_view_report($user, $report)) {
    error_page(404);
}
$owner = db_one('SELECT id, display_name, login_id FROM users WHERE id = ?', [(int) $report['user_id']]);
$isOwner = (int) $report['user_id'] === $uid;
$deptId = $report['department_id'] === null ? 0 : (int) $report['department_id'];
$isReviewer = !$isOwner && reviewer_can_see_report($uid, $report, false);
$isExpectedReviewer = !$isOwner && in_array($uid, report_expected_reviewer_ids($report), true);
$isFinal = reviewer_can_see_report($uid, $report, true, false);

$fields = form_snapshot_fields($id);
$values = report_values($id);

$reviewers = db_all(
    'SELECT r.user_id, r.is_final, u.display_name, v.checked_revision, v.checked_at
       FROM department_reviewers r JOIN users u ON u.id = r.user_id
       LEFT JOIN report_reviews v ON v.report_id = ? AND v.user_id = r.user_id
      WHERE r.department_id = ? AND r.user_id <> ? AND u.is_active = 1
      ORDER BY r.is_final DESC, r.sort_order',
    [$id, $deptId, (int) $report['user_id']]
);
$expectedReviewerIdSet = array_fill_keys(report_expected_reviewer_ids($report), true);
$reviewers = array_values(array_filter($reviewers, function (array $reviewerRow) use ($expectedReviewerIdSet): bool {
    return isset($expectedReviewerIdSet[(int) $reviewerRow['user_id']]);
}));
$myCheck = db_one('SELECT checked_revision FROM report_reviews WHERE report_id = ? AND user_id = ?', [$id, $uid]);

$changedKeys = [];
if ($myCheck !== null) {
    foreach (db_all('SELECT DISTINCT field_id FROM report_value_history WHERE report_id = ? AND revision > ?', [$id, (int) $myCheck['checked_revision']]) as $c) {
        $changedKeys[(int) $c['field_id']] = true;
    }
}

$threads = [];
$comments = db_all(
    'SELECT c.*, u.display_name AS author FROM report_field_comments c JOIN users u ON u.id = c.user_id
      WHERE c.report_id = ? ORDER BY c.created_at, c.id',
    [$id]
);
foreach ($comments as $c) {
    $fid = $c['field_id'] === null ? 0 : (int) $c['field_id'];
    $c['text'] = $c['deleted_at'] !== null ? null : (string) $c['comment_text'];
    $target = $fid;
    if ($c['parent_id'] === null) {
        $threads[$target][(int) $c['id']] = ['head' => $c, 'replies' => []];
    } else {
        foreach ($threads as $t => $list) {
            if (isset($list[(int) $c['parent_id']])) {
                $threads[$t][(int) $c['parent_id']]['replies'][] = $c;
                break;
            }
        }
    }
}

$history = [];
foreach (db_all('SELECT h.*, u.display_name AS author FROM report_value_history h JOIN users u ON u.id = h.user_id WHERE h.report_id = ? ORDER BY h.id DESC', [$id]) as $hrow) {
    $history[] = $hrow;
}

$previousComparison = report_previous_comparison($user, (int) $report['user_id'], (string) $report['period']);

$canComment = !$isOwner && $isReviewer && $report['status'] !== 'draft';

render('report_view', [
    'commentTemplateList' => comment_template_can_use($user) ? comment_template_rows($uid) : [],
    'previousComparison' => $previousComparison,
    'title'         => t('G05', 'title', ['period' => period_label((string) $report['period'])]),
    'user'          => $user,
    'report'        => $report,
    'owner'         => $owner,
    'isOwner'       => $isOwner,
    'isReviewer'    => $isReviewer,
    'isExpectedReviewer' => $isExpectedReviewer,
    'isFinal'       => $isFinal,
    'fields'        => $fields,
    'values'        => $values,
    'reviewers'     => $reviewers,
    'myCheck'       => $myCheck,
    'changedKeys'   => $changedKeys,
    'threads'       => $threads,
    'history'       => $history,
    'proxyEditByRevision' => report_proxy_edits_by_revision($id),
    'canProxyEdit'  => report_proxy_can_edit($user, $report),
    'canComment'    => $canComment,
    'next'          => isset($_GET['seq']) && $_GET['seq'] === '1',
]);
