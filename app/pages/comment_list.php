<?php

declare(strict_types=1);

$user = page_start();
$userId = (int) $user['id'];

$tabName = get_str('tab');
if (!in_array($tabName, [COMMENT_TAB_SENT, COMMENT_TAB_RECEIVED], true)) {
    $tabName = reviewer_departments($userId) ? COMMENT_TAB_SENT : COMMENT_TAB_RECEIVED;
}

$seenCommentId = comment_seen_id($userId, $tabName);
comment_mark_seen($userId, $tabName);

$commentItemList = [];
foreach (comment_head_rows($user, $tabName, -1, COMMENT_LIST_LIMIT) as $commentRow) {
    $commentText = (string) $commentRow['comment_text'];
    $commentItemList[] = [
        'commentId'    => (int) $commentRow['id'],
        'reportId'     => (int) $commentRow['report_id'],
        'periodLabel'  => period_label((string) $commentRow['period']),
        'ownerName'    => (string) $commentRow['owner_name'],
        'authorName'   => (string) $commentRow['author_name'],
        'targetLabel'  => (string) $commentRow['field_label'] !== '' ? (string) $commentRow['field_label'] : t('G00', 'whole_report'),
        'threadStatus' => (string) $commentRow['thread_status'],
        'snippetText'  => $commentText === null ? '' : mb_strimwidth(str_replace("\n", ' ', $commentText), 0, COMMENT_SNIPPET_WIDTH, '…', TEXT_ENCODING),
        'replyCount'   => (int) $commentRow['reply_count'],
        'createdAt'    => (string) $commentRow['created_at'],
        'isNew'        => (int) $commentRow['other_comment_id'] > $seenCommentId,
    ];
}

render(VIEW_COMMENT_LIST, [
    'title'            => t('G18', 'title'),
    'user'             => $user,
    'tabName'          => $tabName,
    'commentItemList'  => $commentItemList,
    'isReviewer'       => (bool) reviewer_departments($userId),
]);
