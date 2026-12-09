<?php

declare(strict_types=1);

const REPORT_COMMENT_MAX_LENGTH = 1000;

const REPORT_COMMENT_TYPE_LABELS = ['request' => 'comment_type.request', 'confirm' => 'comment_type.confirm', 'note' => 'comment_type.note'];

function comment_insert(int $reportId, ?int $fieldId, int $userId, ?int $parentId, string $commentType, ?string $threadStatus, string $commentText): int
{
    db_exec(
        'INSERT INTO report_field_comments (report_id, field_id, user_id, parent_id, comment_type, thread_status, comment_text, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$reportId, $fieldId, $userId, $parentId, $commentType, $threadStatus, $commentText, now(), now()]
    );
    return (int) db()->lastInsertId();
}

function comment_text_error(string $commentText): ?string
{
    return text_error($commentText, t('G00', 'comment'), REPORT_COMMENT_MAX_LENGTH, true, true);
}

function comment_own_or_fail(int $commentId, int $reportId, int $userId): array
{
    $commentRow = db_one('SELECT * FROM report_field_comments WHERE id = ? AND report_id = ?', [$commentId, $reportId]);
    if ($commentRow === null || $commentRow['deleted_at'] !== null) {
        error_page(404);
    }
    deny_unless((int) $commentRow['user_id'] === $userId);
    return $commentRow;
}

function comment_set_thread_status(int $headCommentId, string $threadStatus, int $userId): void
{
    if ($threadStatus === 'resolved') {
        db_exec("UPDATE report_field_comments SET thread_status = 'resolved', resolved_by = ?, resolved_at = ?, updated_at = ? WHERE id = ?", [$userId, now(), now(), $headCommentId]);
        return;
    }
    db_exec('UPDATE report_field_comments SET thread_status = ?, resolved_by = NULL, resolved_at = NULL, updated_at = ? WHERE id = ?', [$threadStatus, now(), $headCommentId]);
}
