<?php

declare(strict_types=1);

function role_summary_label_list(array $user): array
{
    $specialistTitle = specialist_title_of((int) $user['id']);
    $labelList = [display_role_title((int) $user['id'], (string) ($user['role_title'] ?? '')), $specialistTitle !== '' ? t('G00', 'specialist') : ''];
    return array_values(array_filter($labelList, function (string $label): bool {
        return $label !== '';
    }));
}

function role_summary_duty_list(int $userId): array
{
    $dutyList = [];
    foreach (report_view_grants($userId) as $grant) {
        $departmentRow = db_one('SELECT name, is_active FROM departments WHERE id = ?', [$grant['departmentId']]);
        if ($departmentRow === null) {
            continue;
        }
        $dutyList[] = [
            'departmentId'   => $grant['departmentId'],
            'departmentName' => (string) $departmentRow['name'],
            'isActive'       => (int) $departmentRow['is_active'] === 1,
            'isFinal'        => $grant['isFinal'],
            'teamName'       => $grant['isTeamScoped'] && $grant['teamId'] !== null ? (string) db_val('SELECT name FROM department_teams WHERE id = ?', [$grant['teamId']]) : '',
            'isTeamless'     => $grant['isTeamScoped'] && $grant['teamId'] === null,
        ];
    }
    return $dutyList;
}

function role_summary_duty_text(array $duty): string
{
    $detailList = [$duty['isFinal'] ? t('G00', 'final_reviewer') : t('G00', 'reviewer')];
    if ($duty['teamName'] !== '') {
        $detailList[] = $duty['teamName'];
    }
    if (!empty($duty['isTeamless'])) {
        $detailList[] = t('G03', 'duty.teamless');
    }
    if (!$duty['isActive']) {
        $detailList[] = t('G03', 'duty.inactive_department');
    }
    return t('G03', 'duty.text', ['department' => $duty['departmentName'], 'details' => implode(t('G00', 'list_separator'), $detailList)]);
}

function role_summary_viewable_titles_text(string $roleTitle, bool $isFinal): ?string
{
    $viewerRank = reviewer_report_rank($roleTitle, $isFinal);
    if ($viewerRank > report_rank_of_title(ROLE_MANAGER)) {
        return null;
    }
    $viewableTitleList = [];
    foreach ([ROLE_DEPUTY, ROLE_CHIEF, ROLE_GENERAL, ROLE_CONTRACT] as $ownerTitle) {
        if (report_rank_of_title($ownerTitle) < $viewerRank) {
            $viewableTitleList[] = role_title_text($ownerTitle);
        }
    }
    return t('G03', 'permission.people_of_titles', ['titles' => implode(t('G00', 'list_separator'), $viewableTitleList)]);
}

function role_summary_permission_list(array $user, array $dutyList): array
{
    $permissionList = [];
    if ($user['department_id'] !== null) {
        $permissionList[] = t('G03', 'permission.own_report');
    }
    foreach ($dutyList as $duty) {
        $departmentName = $duty['departmentName'];
        $scopeText = $duty['teamName'] !== '' ? t('G03', 'permission.scope_team', ['team' => $duty['teamName']]) : t('G03', 'permission.scope_department');
        $viewableTitlesText = role_summary_viewable_titles_text((string) ($user['role_title'] ?? ''), $duty['isFinal']);
        $rangeText = t('G03', 'permission.range', ['scope' => $scopeText, 'people' => $viewableTitlesText ?? t('G03', 'permission.everyone')]);
        if ($duty['isFinal']) {
            $permissionList[] = t('G03', 'permission.final_view', ['department' => $departmentName, 'range' => $rangeText]);
            if ($duty['isActive']) {
                $permissionList[] = t('G03', 'permission.final_manage', ['department' => $departmentName]);
            }
        } elseif (!empty($duty['isTeamless'])) {
            $permissionList[] = t('G03', 'permission.teamless', ['department' => $departmentName]);
        } else {
            $permissionList[] = t('G03', 'permission.reviewer', ['department' => $departmentName, 'range' => $rangeText]);
        }
    }
    if (can_manage_system($user)) {
        $permissionList[] = t('G03', 'permission.system');
    }
    return $permissionList;
}
