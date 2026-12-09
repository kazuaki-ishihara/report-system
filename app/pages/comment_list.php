<?php

declare(strict_types=1);

$user = page_start();
$userId = (int) $user['id'];

$tabName = get_str('tab');
if (!in_array($tabName, ['sent', 'received'], true)) {
    $tabName = reviewer_departments($userId) ? 'sent' : 'received';
}
$statusFilterName = get_str('status', 'unresolved');
$threadStatusListByFilterName = [
    'unresolved' => [COMMENT_THREAD_OPEN, COMMENT_THREAD_ANSWERED],
    'open'       => [COMMENT_THREAD_OPEN],
    'answered'   => [COMMENT_THREAD_ANSWERED],
    'resolved'   => [COMMENT_THREAD_RESOLVED],
];
if (!isset($threadStatusListByFilterName[$statusFilterName])) {
    $statusFilterName = 'unresolved';
}
$threadStatusList = $threadStatusListByFilterName[$statusFilterName];
$statusPlaceholders = implode(', ', array_fill(0, count($threadStatusList), '?'));

$commentRowList = db_all(
    "SELECT c.id, c.report_id, c.field_id, c.user_id AS author_id, c.comment_type, c.thread_status,
            c.comment_text, c.created_at,
            r.period, r.user_id AS owner_id, r.department_id, r.status AS report_status, r.deleted_at AS report_deleted_at,
            owner.display_name AS owner_name, author.display_name AS author_name,
            COALESCE(rf.label, '') AS field_label,
            (SELECT COUNT(*) FROM report_field_comments reply WHERE reply.parent_id = c.id AND reply.deleted_at IS NULL) AS reply_count
       FROM report_field_comments c
       JOIN report_records r ON r.id = c.report_id
       JOIN users owner ON owner.id = r.user_id
       JOIN users author ON author.id = c.user_id
       LEFT JOIN report_record_fields rf ON rf.report_id = c.report_id AND rf.field_id = c.field_id
      WHERE c.parent_id IS NULL AND c.deleted_at IS NULL AND r.deleted_at IS NULL
        AND c.thread_status IN ($statusPlaceholders)
        AND " . ($tabName === 'sent' ? 'c.user_id = ?' : 'r.user_id = ?') . "
      ORDER BY c.created_at DESC, c.id DESC
      LIMIT " . COMMENT_LIST_LIMIT . "",
    array_merge($threadStatusList, [$userId])
);

$commentItemList = [];
foreach ($commentRowList as $commentRow) {
    $reportForPermission = ['user_id' => $commentRow['owner_id'], 'department_id' => $commentRow['department_id'], 'period' => $commentRow['period'],
                            'status' => $commentRow['report_status'], 'deleted_at' => $commentRow['report_deleted_at']];
    if (!can_view_report($user, $reportForPermission)) {
        continue;
    }
    $commentText = (string) $commentRow['comment_text'];
    $commentItemList[] = [
        'commentId'    => (int) $commentRow['id'],
        'reportId'     => (int) $commentRow['report_id'],
        'periodLabel'  => period_label((string) $commentRow['period']),
        'ownerName'    => (string) $commentRow['owner_name'],
        'authorName'   => (string) $commentRow['author_name'],
        'targetLabel'  => (string) $commentRow['field_label'] !== '' ? (string) $commentRow['field_label'] : t('G00', 'whole_report'),
        'commentType'  => (string) $commentRow['comment_type'],
        'threadStatus' => (string) $commentRow['thread_status'],
        'snippetText'  => $commentText === null ? '' : mb_strimwidth(str_replace("\n", ' ', $commentText), 0, COMMENT_SNIPPET_WIDTH, '…', 'UTF-8'),
        'replyCount'   => (int) $commentRow['reply_count'],
        'createdAt'    => (string) $commentRow['created_at'],
    ];
}

render('comment_list', [
    'title'            => t('G18', 'title'),
    'user'             => $user,
    'tabName'          => $tabName,
    'statusFilterName' => $statusFilterName,
    'commentItemList'  => $commentItemList,
    'isReviewer'       => (bool) reviewer_departments($userId),
]);
