<?php

declare(strict_types=1);

function comment_insert(int $reportId, ?int $fieldId, int $userId, ?int $parentId, ?string $threadStatus, string $commentText): int
{
    db_exec(
        'INSERT INTO report_field_comments (report_id, field_id, user_id, parent_id, thread_status, comment_text, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$reportId, $fieldId, $userId, $parentId, $threadStatus, $commentText, now(), now()]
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
        error_page(HTTP_NOT_FOUND);
    }
    deny_unless((int) $commentRow['user_id'] === $userId);
    return $commentRow;
}

function comment_set_thread_status(int $headCommentId, string $threadStatus): void
{
    db_exec('UPDATE report_field_comments SET thread_status = ?, updated_at = ? WHERE id = ?', [$threadStatus, now(), $headCommentId]);
}

function comment_seen_state_name(int $userId, string $tabName): string
{
    return 'comment_seen_id.' . $tabName . '.' . $userId;
}

function comment_seen_id(int $userId, string $tabName): int
{
    return (int) db_val('SELECT value FROM app_state WHERE name = ?', [comment_seen_state_name($userId, $tabName)]);
}

function comment_mark_seen(int $userId, string $tabName): void
{
    db_exec('INSERT INTO app_state (name, value) VALUES (?, (SELECT COALESCE(MAX(id), 0) FROM report_field_comments)) ON CONFLICT(name) DO UPDATE SET value = excluded.value',
        [comment_seen_state_name($userId, $tabName)]);
}

function comment_head_rows(array $user, string $tabName, int $seenCommentId, int $limit): array
{
    $userId = (int) $user['id'];
    $commentRowList = db_all(
        "SELECT * FROM (
            SELECT c.id, c.report_id, c.field_id, c.thread_status, c.comment_text, c.created_at,
                   r.period, r.user_id AS owner_id, r.department_id, r.status AS report_status, r.deleted_at AS report_deleted_at,
                   owner.display_name AS owner_name, author.display_name AS author_name,
                   COALESCE(rf.label, '') AS field_label,
                   (SELECT COUNT(*) FROM report_field_comments reply WHERE reply.parent_id = c.id AND reply.deleted_at IS NULL) AS reply_count,
                   (SELECT MAX(other.id) FROM report_field_comments other
                     WHERE (other.id = c.id OR other.parent_id = c.id) AND other.user_id <> ? AND other.deleted_at IS NULL) AS other_comment_id
              FROM report_field_comments c
              JOIN report_records r ON r.id = c.report_id
              JOIN users owner ON owner.id = r.user_id
              JOIN users author ON author.id = c.user_id
              LEFT JOIN report_record_fields rf ON rf.report_id = c.report_id AND rf.field_id = c.field_id
             WHERE c.parent_id IS NULL AND c.deleted_at IS NULL AND r.deleted_at IS NULL
               AND (CASE WHEN ? = ? THEN c.user_id ELSE r.user_id END) = CAST(? AS INTEGER)
           ) head
          WHERE COALESCE(head.other_comment_id, 0) > CAST(? AS INTEGER)
          ORDER BY head.created_at DESC, head.id DESC
          LIMIT CAST(? AS INTEGER)",
        [$userId, $tabName, COMMENT_TAB_SENT, $userId, $seenCommentId, $limit]
    );
    return array_values(array_filter($commentRowList, function (array $commentRow) use ($user): bool {
        return can_view_report($user, ['user_id' => $commentRow['owner_id'], 'department_id' => $commentRow['department_id'], 'period' => $commentRow['period'],
                                       'status' => $commentRow['report_status'], 'deleted_at' => $commentRow['report_deleted_at']]);
    }));
}

function comment_new_count(array $user, string $tabName): int
{
    return count(comment_head_rows($user, $tabName, comment_seen_id((int) $user['id'], $tabName), COMMENT_LIST_LIMIT));
}
