<?php

declare(strict_types=1);

function role_summary_label_list(array $user): array
{
    $specialistTitle = specialist_title_of((int) $user['id']);
    $labelList = [display_role_title((int) $user['id'], (string) ($user['role_title'] ?? '')), $specialistTitle !== '' ? '専門職' : ''];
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
            'doesCheck'      => reviewer_does_check($userId, $grant['departmentId']),
        ];
    }
    return $dutyList;
}

function role_summary_duty_text(array $duty): string
{
    return $duty['departmentName'] . '（' . ($duty['isFinal'] ? '課長' : '確認者')
        . ($duty['teamName'] !== '' ? '、' . $duty['teamName'] : '') . (!empty($duty['isTeamless']) ? '、担当のライン未定' : '') . ($duty['isActive'] ? '' : '、無効の課') . '）';
}

function role_summary_viewable_titles_text(string $roleTitle, bool $isFinal): ?string
{
    $viewerRank = reviewer_report_rank($roleTitle, $isFinal);
    if ($viewerRank > report_rank_of_title('課長')) {
        return null;
    }
    $viewableTitleList = [];
    foreach (['課長代理', '主任', '一般', '契約社員'] as $ownerTitle) {
        if (report_rank_of_title($ownerTitle) < $viewerRank) {
            $viewableTitleList[] = $ownerTitle;
        }
    }
    return implode('、', $viewableTitleList) . 'の人';
}

function role_summary_permission_list(array $user, array $dutyList): array
{
    $permissionList = [];
    if ($user['department_id'] !== null) {
        $permissionList[] = '自分の月次報告を作って提出する';
    }
    foreach ($dutyList as $duty) {
        $departmentPrefix = $duty['departmentName'] . ': ';
        $rangeText = $duty['teamName'] !== '' ? '担当のライン（' . $duty['teamName'] . '）' : '課';
        $viewableTitlesText = role_summary_viewable_titles_text((string) ($user['role_title'] ?? ''), $duty['isFinal']);
        $rangeText .= 'の' . ($viewableTitlesText ?? '全員');
        if ($duty['isFinal']) {
            $permissionList[] = $departmentPrefix . $rangeText . 'の報告を見る';
            if ($duty['isActive']) {
                $permissionList[] = $departmentPrefix . '報告の確認を完了にする、出力する、課の管理をする';
            }
        } elseif (!empty($duty['isTeamless'])) {
            $permissionList[] = $departmentPrefix . '担当のラインが決まっていないため、報告を見られない（課長が「課の管理」で決める）';
        } else {
            $permissionList[] = $departmentPrefix . $rangeText . 'の報告を見る、コメントする' . ($duty['doesCheck'] ? '、チェックする' : '（チェックはしない設定）');
        }
    }
    if (can_manage_system($user)) {
        $permissionList[] = 'システムの管理（組織、ユーザー、削除データ、DB の保守など）をする';
    }
    return $permissionList;
}
