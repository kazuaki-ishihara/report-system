<?php

declare(strict_types=1);

const COMMENT_TEMPLATE_ROLE_TITLES = ['general', 'chief'];

function comment_template_can_use(array $user): bool
{
    return in_array((string) ($user['role_title'] ?? ''), COMMENT_TEMPLATE_ROLE_TITLES, true)
        && (string) ($user['specialist_title'] ?? '') === '';
}

function comment_template_rows(int $userId): array
{
    return db_all('SELECT id, body, sort_order FROM personal_comment_templates WHERE user_id = ? ORDER BY sort_order, id', [$userId]);
}

function comment_template_insert(int $userId, string $bodyText, int $sortOrder): int
{
    db_exec('INSERT INTO personal_comment_templates (user_id, body, sort_order, created_at, updated_at) VALUES (?, ?, ?, ?, ?)',
        [$userId, $bodyText, $sortOrder, now(), now()]);
    return (int) db()->lastInsertId();
}

const COMMENT_TEMPLATE_MAX_COUNT = 30;

const COMMENT_TEMPLATE_MAX_LENGTH = 300;

function comment_template_next_sort_order(array $templateList): int
{
    return order_next($templateList ? (int) end($templateList)['sort_order'] : null);
}

function comment_template_update(int $templateId, string $bodyText): void
{
    db_exec('UPDATE personal_comment_templates SET body = ?, updated_at = ? WHERE id = ?', [$bodyText, now(), $templateId]);
}

function comment_template_delete(int $templateId): void
{
    db_exec('DELETE FROM personal_comment_templates WHERE id = ?', [$templateId]);
}

function comment_template_move(array $templateList, int $templateId, string $direction): void
{
    order_move(array_column($templateList, 'id'), $templateId, $direction, function (int $orderedId, int $sortOrder): void {
        db_exec('UPDATE personal_comment_templates SET sort_order = ? WHERE id = ?', [$sortOrder, $orderedId]);
    });
}
