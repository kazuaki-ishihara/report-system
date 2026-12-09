<?php

declare(strict_types=1);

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

function org_row_with_team_label(array $userRow): array
{
    $userRow['team_name'] = $userRow['team_name'] === null ? null : department_team_label(['name' => $userRow['team_name'], 'line_no' => $userRow['team_line_no']]);
    return $userRow;
}

function department_team_label(array $teamRow, bool $withLineNo = true): string
{
    return $withLineNo ? t('G00', 'team_label', ['name' => (string) $teamRow['name'], 'line' => (int) $teamRow['line_no']]) : (string) $teamRow['name'];
}

const ROLE_TITLE_LIST = ['general', 'chief', 'deputy', 'manager', 'contract'];

const LINE_REQUIRED_MEMBER_ROLE_TITLE_LIST = ['general', 'chief', 'deputy'];

const LINE_REQUIRED_REVIEWER_ROLE_TITLE_LIST = ['general', 'chief', 'deputy'];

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
        $problemTextList[] = msg('error.member_line_missing', [
            'department' => (string) $departmentRow['name'], 'name' => (string) $memberRow['display_name'], 'title' => role_title_text((string) $memberRow['role_title'])]);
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
        $problemTextList[] = msg('error.reviewer_line_missing', [
            'department' => (string) $departmentRow['name'], 'name' => (string) $reviewerRow['display_name'], 'title' => role_title_text((string) $reviewerRow['role_title'])]);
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
                (r.user_id IS NOT NULL) AS is_reviewer, COALESCE(r.is_final, 0) AS is_final, r.team_id AS reviewer_team_id
           FROM users u
           LEFT JOIN department_reviewers r ON r.user_id = u.id AND r.department_id = ?
          WHERE u.is_active = 1 AND u.department_id = ?
          ORDER BY COALESCE(r.is_final, 0) DESC, (r.user_id IS NOT NULL) DESC, u.display_name',
        [$departmentId, $departmentId]
    );
}

const SPECIALIST_TITLE_LIST = ['engineer', 'section_manager'];

function specialist_title_by_user_id(): array
{
    $titleByUserId = [];
    foreach (db_all("SELECT id, specialist_title FROM users WHERE specialist_title <> ''") as $specialistRow) {
        $titleByUserId[(int) $specialistRow['id']] = (string) $specialistRow['specialist_title'];
    }
    return $titleByUserId;
}

function specialist_title_of(int $userId): string
{
    return specialist_title_by_user_id()[$userId] ?? '';
}

function role_title_text(string $roleTitle): string
{
    return in_array($roleTitle, ROLE_TITLE_LIST, true) ? t('G00', 'role_title.' . $roleTitle) : $roleTitle;
}

function specialist_title_text(string $specialistTitle): string
{
    return in_array($specialistTitle, SPECIALIST_TITLE_LIST, true) ? t('G00', 'specialist_title.' . $specialistTitle) : $specialistTitle;
}

function display_role_title(int $userId, string $roleTitle): string
{
    $specialistTitle = specialist_title_of($userId);
    return $specialistTitle !== '' ? specialist_title_text($specialistTitle) : role_title_text($roleTitle);
}

const FINAL_ROLE_TITLE_LIST = ['manager'];

function role_title_fits_final(string $roleTitle): bool
{
    return in_array($roleTitle, FINAL_ROLE_TITLE_LIST, true);
}

function user_role_title(int $userId): string
{
    static $roleTitleByUserId = [];
    if (!isset($roleTitleByUserId[$userId])) {
        $roleTitleByUserId[$userId] = (string) db_val('SELECT role_title FROM users WHERE id = ?', [$userId]);
    }
    return $roleTitleByUserId[$userId];
}

function user_current_placement(int $userId): array
{
    static $placementByUserId = [];
    if (!isset($placementByUserId[$userId])) {
        $userRow = db_one('SELECT department_id, team_id FROM users WHERE id = ?', [$userId]);
        $placementByUserId[$userId] = [
            'departmentId' => $userRow === null || $userRow['department_id'] === null ? null : (int) $userRow['department_id'],
            'teamId'       => $userRow === null || $userRow['team_id'] === null ? null : (int) $userRow['team_id'],
        ];
    }
    return $placementByUserId[$userId];
}

function team_next_sort_order(int $departmentId): int
{
    return order_next(db_val('SELECT MAX(sort_order) FROM department_teams WHERE department_id = ?', [$departmentId]));
}
