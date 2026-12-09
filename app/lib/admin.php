<?php

declare(strict_types=1);

function require_system_manager(array $user): void
{
    if (!can_manage_system($user)) {
        error_page(403);
    }
}

function make_temp_password(): string
{
    $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $s = '';
    for ($i = 0; $i < 12; $i++) {
        $s .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $s;
}

function main_department(): array
{
    $departmentRow = db_one('SELECT * FROM departments ORDER BY id LIMIT 1');
    if ($departmentRow === null) {
        throw new RuntimeException('Abteilung nicht gefunden (migrate.php ausführen)');
    }
    return $departmentRow;
}

function main_department_id(): int
{
    return (int) main_department()['id'];
}

function department_teams_of(int $departmentId, bool $isActiveOnly = true): array
{
    return db_all('SELECT * FROM department_teams WHERE department_id = ?' . ($isActiveOnly ? ' AND is_active = 1' : '') . ' ORDER BY sort_order, id', [$departmentId]);
}

function department_team_label(array $teamRow, bool $withLineNo = true): string
{
    return (string) $teamRow['name'] . ($withLineNo ? '（' . (int) $teamRow['line_no'] . '）' : '');
}

const LINE_REQUIRED_MEMBER_ROLE_TITLE_LIST = ['一般', '主任', '課長代理'];
const LINE_REQUIRED_REVIEWER_ROLE_TITLE_LIST = ['一般', '主任', '課長代理'];

function role_title_requires_member_line(string $roleTitle): bool
{
    return in_array($roleTitle, LINE_REQUIRED_MEMBER_ROLE_TITLE_LIST, true);
}

function role_title_requires_reviewer_line(string $roleTitle): bool
{
    return in_array($roleTitle, LINE_REQUIRED_REVIEWER_ROLE_TITLE_LIST, true);
}

final class LineRequiredException extends RuntimeException
{
    public array $problemTextList;

    public function __construct(array $problemTextList)
    {
        parent::__construct(implode("\n", $problemTextList));
        $this->problemTextList = $problemTextList;
    }
}

function team_scope_line_problems(int $departmentId, ?int $onlyUserId = null): array
{
    $departmentRow = db_one('SELECT name FROM departments WHERE id = ? AND is_active = 1', [$departmentId]);
    if ($departmentRow === null) {
        return [];
    }
    $problemTextList = [];
    foreach (db_all(
        "SELECT u.display_name, u.login_id, u.role_title FROM users u
          WHERE u.department_id = ? AND u.is_active = 1 AND u.specialist_title = ''
            AND u.role_title IN (" . implode(', ', array_fill(0, count(LINE_REQUIRED_MEMBER_ROLE_TITLE_LIST), '?')) . ")
            AND NOT EXISTS (SELECT 1 FROM department_reviewers f WHERE f.user_id = u.id AND f.department_id = u.department_id AND f.is_final = 1)
            AND NOT EXISTS (SELECT 1 FROM department_teams t WHERE t.id = u.team_id AND t.department_id = u.department_id AND t.is_active = 1)
            AND (? IS NULL OR u.id = ?)
          ORDER BY u.display_name, u.id",
        array_merge([$departmentId], LINE_REQUIRED_MEMBER_ROLE_TITLE_LIST, [$onlyUserId, $onlyUserId])
    ) as $memberRow) {
        $problemTextList[] = msg('{department}: {name} さん（{title}）のラインが決まっていません', [
            'department' => (string) $departmentRow['name'], 'name' => (string) $memberRow['display_name'], 'title' => (string) $memberRow['role_title']]);
    }
    foreach (db_all(
        "SELECT u.display_name, u.login_id, u.role_title FROM department_reviewers r JOIN users u ON u.id = r.user_id
          WHERE r.department_id = ? AND r.is_final = 0 AND u.is_active = 1 AND u.specialist_title = ''
            AND u.role_title IN (" . implode(', ', array_fill(0, count(LINE_REQUIRED_REVIEWER_ROLE_TITLE_LIST), '?')) . ")
            AND NOT EXISTS (SELECT 1 FROM department_teams t WHERE t.id = r.team_id AND t.department_id = r.department_id AND t.is_active = 1)
            AND (? IS NULL OR u.id = ?)
          ORDER BY u.display_name, u.id",
        array_merge([$departmentId], LINE_REQUIRED_REVIEWER_ROLE_TITLE_LIST, [$onlyUserId, $onlyUserId])
    ) as $reviewerRow) {
        $problemTextList[] = msg('{department}: {name} さん（{title}）は確認者ですが、担当のラインが決まっていません', [
            'department' => (string) $departmentRow['name'], 'name' => (string) $reviewerRow['display_name'], 'title' => (string) $reviewerRow['role_title']]);
    }
    return $problemTextList;
}

function team_scope_line_assert(int $departmentId, ?int $onlyUserId = null): void
{
    $problemTextList = team_scope_line_problems($departmentId, $onlyUserId);
    if ($problemTextList) {
        throw new LineRequiredException($problemTextList);
    }
}

function department_manage_member_rows(int $departmentId): array
{
    return db_all(
        'SELECT u.id, u.login_id, u.display_name, u.role_title, u.department_id, u.team_id,
                (r.user_id IS NOT NULL) AS is_reviewer, COALESCE(r.is_final, 0) AS is_final, r.team_id AS reviewer_team_id,
                r.does_check
           FROM users u
           LEFT JOIN department_reviewers r ON r.user_id = u.id AND r.department_id = ?
          WHERE u.is_active = 1 AND u.department_id = ?
          ORDER BY COALESCE(r.is_final, 0) DESC, (r.user_id IS NOT NULL) DESC, u.display_name',
        [$departmentId, $departmentId]
    );
}

function validate_text(string $value, string $label, int $max, bool $required, array &$errors, bool $allowNewline = false): void
{
    if ($required && $value === '') {
        $errors[] = msg('{label}を入れてください', ['label' => $label]);
        return;
    }
    if (str_len($value) > $max) {
        $errors[] = msg('{label}は {max} 文字以内にしてください', ['label' => $label, 'max' => $max]);
    }
    if (has_control_chars($value, $allowNewline)) {
        $errors[] = msg('{label}に使えない文字が含まれています', ['label' => $label]);
    }
}
