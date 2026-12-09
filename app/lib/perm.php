<?php

declare(strict_types=1);

function can_manage_system(array $user): bool
{
    return is_final_reviewer_of((int) $user['id'], main_department_id());
}

function reviewer_role_label(int $userId, string $roleTitle, bool $isFinal): string
{
    if ($isFinal) {
        return t('G00', 'final_reviewer');
    }
    if (specialist_title_of($userId) === '' && in_array($roleTitle, ['', ROLE_GENERAL, ROLE_CONTRACT], true)) {
        return t('G00', 'reviewer');
    }
    return display_role_title($userId, $roleTitle);
}

function specialist_viewable_as(string $specialistTitle, bool $isFinal): bool
{
    return $specialistTitle === '' || $isFinal;
}

function specialist_unviewable_user_id_list(bool $isFinal): array
{
    return array_keys(array_filter(specialist_title_by_user_id(), function (string $specialistTitle) use ($isFinal): bool {
        return !specialist_viewable_as($specialistTitle, $isFinal);
    }));
}

function specialist_unviewable_id_sql(bool $isFinal): string
{
    return implode(',', specialist_unviewable_user_id_list($isFinal) ?: [0]);
}

function reviewer_departments(int $userId): array
{
    $out = [];
    foreach (db_all('SELECT department_id, is_final FROM department_reviewers WHERE user_id = ?', [$userId]) as $reviewerAssignment) {
        $out[(int) $reviewerAssignment['department_id']] = (int) $reviewerAssignment['is_final'] === 1;
    }
    return $out;
}

function is_reviewer_of(int $userId, int $departmentId): bool
{
    return db_val('SELECT 1 FROM department_reviewers WHERE user_id = ? AND department_id = ?', [$userId, $departmentId]) !== null;
}

function is_final_reviewer_of(int $userId, int $departmentId): bool
{
    return db_val('SELECT 1 FROM department_reviewers WHERE user_id = ? AND department_id = ? AND is_final = 1', [$userId, $departmentId]) !== null;
}

function report_rank_of_title(string $roleTitle): int
{
    return REPORT_RANK_BY_ROLE_TITLE[$roleTitle] ?? 0;
}

function reviewer_report_rank(string $roleTitle, bool $isFinal): int
{
    return max(report_rank_of_title($roleTitle), report_rank_of_title($isFinal ? ROLE_MANAGER : ROLE_CHIEF));
}

function owner_report_rank(int $ownerUserId): int
{
    static $rankByUserId = [];
    if (!isset($rankByUserId[$ownerUserId])) {
        $roleRank = 0;
        foreach (reviewer_departments($ownerUserId) as $isFinal) {
            $roleRank = max($roleRank, report_rank_of_title($isFinal ? ROLE_MANAGER : ROLE_CHIEF));
        }
        $rankByUserId[$ownerUserId] = max(report_rank_of_title(user_role_title($ownerUserId)), $roleRank);
    }
    return $rankByUserId[$ownerUserId];
}

function reviewer_outranks_owner(int $viewerUserId, bool $isFinal, int $ownerUserId): bool
{
    if (specialist_title_of($ownerUserId) !== '') {
        return true;
    }
    return owner_report_rank($ownerUserId) < reviewer_report_rank(user_role_title($viewerUserId), $isFinal);
}

function can_manage_fields(array $user): bool
{
    return is_final_reviewer_of((int) $user['id'], main_department_id());
}

function report_view_grants(int $userId): array
{
    static $grantListByUserId = [];
    if (isset($grantListByUserId[$userId])) {
        return $grantListByUserId[$userId];
    }
    $grantList = [];
    foreach (specialist_title_of($userId) !== '' ? [] : db_all(
        'SELECT r.department_id, r.is_final, r.team_id FROM department_reviewers r WHERE r.user_id = ?',
        [$userId]
    ) as $reviewerRow) {
        $isFinal = (int) $reviewerRow['is_final'] === 1;
        $teamId = $reviewerRow['team_id'] === null ? null : (int) $reviewerRow['team_id'];
        $grantList[] = [
            'departmentId'           => (int) $reviewerRow['department_id'],
            'isFinal'                => $isFinal,
            'teamId'                 => $teamId,
            'isTeamScoped'           => !$isFinal,
        ];
    }
    $grantListByUserId[$userId] = $grantList;
    return $grantList;
}

function reviewer_can_see_report(int $viewerUserId, array $report, bool $isFinalRequired, bool $isOwnerDepartmentIncluded = true): bool
{
    $ownerPlacement = user_current_placement((int) $report['user_id']);
    $ownerSpecialistTitle = specialist_title_of((int) $report['user_id']);
    $relevantDepartmentIdSet = [];
    if ($report['department_id'] !== null) {
        $relevantDepartmentIdSet[(int) $report['department_id']] = true;
    }
    if ($isOwnerDepartmentIncluded && $ownerPlacement['departmentId'] !== null) {
        $relevantDepartmentIdSet[$ownerPlacement['departmentId']] = true;
    }
    foreach (report_view_grants($viewerUserId) as $grant) {
        if ($isFinalRequired && !$grant['isFinal']) {
            continue;
        }
        if (!specialist_viewable_as($ownerSpecialistTitle, $grant['isFinal'])) {
            continue;
        }
        if (!isset($relevantDepartmentIdSet[$grant['departmentId']])) {
            continue;
        }
        if (!reviewer_grant_matches_team($grant, $ownerPlacement['teamId'])) {
            continue;
        }
        if (!reviewer_grant_allows_rank($viewerUserId, $grant, (int) $report['user_id'])) {
            continue;
        }
        return true;
    }
    return false;
}

function reviewer_grant_matches_team(array $grant, ?int $ownerTeamId): bool
{
    if (!$grant['isTeamScoped']) {
        return true;
    }
    return $grant['teamId'] !== null && $ownerTeamId === $grant['teamId'];
}

function reviewer_grant_allows_rank(int $viewerUserId, array $grant, int $ownerUserId): bool
{
    return reviewer_outranks_owner($viewerUserId, $grant['isFinal'], $ownerUserId);
}

function reviewer_can_list_member(int $viewerUserId, int $departmentId, int $memberUserId): bool
{
    $memberPlacement = user_current_placement($memberUserId);
    foreach (report_view_grants($viewerUserId) as $grant) {
        if ($grant['departmentId'] !== $departmentId) {
            continue;
        }
        if (!reviewer_grant_matches_team($grant, $memberPlacement['teamId'])) {
            continue;
        }
        if (reviewer_grant_allows_rank($viewerUserId, $grant, $memberUserId)) {
            return true;
        }
    }
    return false;
}

function can_view_report(array $user, array $report): bool
{
    if ($report['deleted_at'] !== null || !report_period_in_range((string) $report['period'])) {
        return false;
    }
    $uid = (int) $user['id'];
    if ((int) $report['user_id'] === $uid) {
        return true;
    }
    if ($report['status'] === REPORT_STATUS_DRAFT) {
        return false;
    }
    return reviewer_can_see_report($uid, $report, false);
}

function reviewable_departments(array $user): array
{
    $out = [];
    foreach (db_all(
        'SELECT d.* FROM departments d JOIN department_reviewers r ON r.department_id = d.id
          WHERE r.user_id = ? AND d.is_active = 1 ORDER BY d.sort_order, d.id',
        [(int) $user['id']]
    ) as $department) {
        $out[(int) $department['id']] = $department;
    }
    return $out;
}

function final_departments(array $user): array
{
    $out = [];
    foreach (reviewable_departments($user) as $id => $department) {
        if (is_final_reviewer_of((int) $user['id'], $id)) {
            $out[$id] = $department;
        }
    }
    return $out;
}

function status_departments(array $user): array
{
    return reviewable_departments($user);
}
