<?php

declare(strict_types=1);

function can_manage_system(array $user): bool
{
    return is_final_reviewer_of((int) $user['id'], main_department_id());
}

const SPECIALIST_TITLE_LIST = ['技師', '担当課長'];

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

function display_role_title(int $userId, string $roleTitle): string
{
    $specialistTitle = specialist_title_of($userId);
    return $specialistTitle !== '' ? $specialistTitle : $roleTitle;
}

function reviewer_role_label(int $userId, string $roleTitle, bool $isFinal): string
{
    if ($isFinal) {
        return '課長';
    }
    $titleText = display_role_title($userId, $roleTitle);
    return ($titleText === '' || $titleText === '一般' || $titleText === '契約社員') ? '確認者' : $titleText;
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
    foreach (db_all('SELECT department_id, is_final FROM department_reviewers WHERE user_id = ?', [$userId]) as $r) {
        $out[(int) $r['department_id']] = (int) $r['is_final'] === 1;
    }
    return $out;
}

function is_reviewer_of(int $userId, int $departmentId): bool
{
    return db_val('SELECT 1 FROM department_reviewers WHERE user_id = ? AND department_id = ?', [$userId, $departmentId]) !== null;
}

function reviewer_does_check(int $userId, int $departmentId): bool
{
    return db_val('SELECT 1 FROM department_reviewers WHERE user_id = ? AND department_id = ? AND (does_check = 1 OR is_final = 1)', [$userId, $departmentId]) !== null;
}

function reviewer_default_does_check(int $userId, bool $isFinal): int
{
    if ($isFinal) {
        return 1;
    }
    return (string) db_val('SELECT role_title FROM users WHERE id = ?', [$userId]) === '課長代理' ? 1 : 0;
}

function is_final_reviewer_of(int $userId, int $departmentId): bool
{
    return db_val('SELECT 1 FROM department_reviewers WHERE user_id = ? AND department_id = ? AND is_final = 1', [$userId, $departmentId]) !== null;
}

const FINAL_ROLE_TITLE_LIST = ['課長'];

function role_title_fits_final(string $roleTitle): bool
{
    return in_array($roleTitle, FINAL_ROLE_TITLE_LIST, true);
}

const REPORT_RANK_BY_ROLE_TITLE = ['一般' => 0, '契約社員' => 0, '主任' => 1, '課長代理' => 2, '課長' => 3];

function report_rank_of_title(string $roleTitle): int
{
    return REPORT_RANK_BY_ROLE_TITLE[$roleTitle] ?? 0;
}

function reviewer_report_rank(string $roleTitle, bool $isFinal): int
{
    return max(report_rank_of_title($roleTitle), report_rank_of_title($isFinal ? '課長' : '主任'));
}

function user_role_title(int $userId): string
{
    static $roleTitleByUserId = [];
    if (!isset($roleTitleByUserId[$userId])) {
        $roleTitleByUserId[$userId] = (string) db_val('SELECT role_title FROM users WHERE id = ?', [$userId]);
    }
    return $roleTitleByUserId[$userId];
}

function owner_report_rank(int $ownerUserId): int
{
    static $rankByUserId = [];
    if (!isset($rankByUserId[$ownerUserId])) {
        $roleRank = 0;
        foreach (reviewer_departments($ownerUserId) as $isFinal) {
            $roleRank = max($roleRank, report_rank_of_title($isFinal ? '課長' : '主任'));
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
    if ($report['status'] === 'draft') {
        return false;
    }
    return reviewer_can_see_report($uid, $report, false);
}

function report_expected_reviewer_ids(array $report): array
{
    $expectedReviewerIdList = [];
    foreach (db_all('SELECT DISTINCT r.user_id FROM department_reviewers r JOIN users u ON u.id = r.user_id AND u.is_active = 1
                      WHERE r.user_id <> ? AND (r.does_check = 1 OR r.is_final = 1)', [(int) $report['user_id']]) as $reviewerRow) {
        if (reviewer_can_see_report((int) $reviewerRow['user_id'], $report, false, false)) {
            $expectedReviewerIdList[] = (int) $reviewerRow['user_id'];
        }
    }
    return $expectedReviewerIdList;
}

function report_check_counts(array $report): array
{
    $expectedReviewerIdList = report_expected_reviewer_ids($report);
    $checkedCount = 0;
    if ($expectedReviewerIdList) {
        $checkedUserIdSet = array_fill_keys(array_map('intval', array_column(
            db_all('SELECT user_id FROM report_reviews WHERE report_id = ? AND checked_revision >= ?', [(int) $report['id'], (int) $report['revision']]),
            'user_id'
        )), true);
        foreach ($expectedReviewerIdList as $expectedReviewerId) {
            $checkedCount += isset($checkedUserIdSet[$expectedReviewerId]) ? 1 : 0;
        }
    }
    return ['checked' => $checkedCount, 'expected' => count($expectedReviewerIdList)];
}

function reviewable_departments(array $user): array
{
    $out = [];
    foreach (db_all(
        'SELECT d.* FROM departments d JOIN department_reviewers r ON r.department_id = d.id
          WHERE r.user_id = ? AND d.is_active = 1 ORDER BY d.sort_order, d.id',
        [(int) $user['id']]
    ) as $d) {
        $out[(int) $d['id']] = $d;
    }
    return $out;
}

function final_departments(array $user): array
{
    $out = [];
    foreach (reviewable_departments($user) as $id => $d) {
        if (is_final_reviewer_of((int) $user['id'], $id)) {
            $out[$id] = $d;
        }
    }
    return $out;
}

function status_departments(array $user): array
{
    return reviewable_departments($user);
}

const MENU_GROUPS = ['ホーム', '報告', '確認', '課の設定', 'システムの管理', 'ヘルプ・アカウント'];

const MENU_ITEM_PHRASES = [
    '/reports/mine.php' => '月次報告', '/reports/comments.php' => 'コメント', '/reports/search.php' => '検索',
    '/status/index.php' => '課の報告の提出状況', '/export/index.php' => '報告の出力',
    '/admin/department.php' => '課の締め日・確認者', '/admin/fields.php' => '報告の項目', '/admin/comment_templates.php' => 'コメントの定型文',
    '/manual.php' => 'マニュアル', '/account.php' => 'パスワードの設定',
];
const MENU_SUBGROUP_PHRASES = ['組織とアカウント' => '組織とアカウント', '保守' => 'システムの保守'];
const ADMIN_MENU_GROUPS = ['課の設定', 'システムの管理'];

function menu_items(array $user): array
{
    $userId = (int) $user['id'];
    $canManageSystem = can_manage_system($user);
    $isFinalByReviewerDepartmentId = reviewer_departments($userId);
    $isReviewer = (bool) $isFinalByReviewerDepartmentId;
    $isFinalReviewer = in_array(true, $isFinalByReviewerDepartmentId, true);
    $hasReportScreens = $user['department_id'] !== null || $isReviewer
        || db_val('SELECT 1 FROM report_records WHERE user_id = ? LIMIT 1', [$userId]) !== null;
    $items = [['/index.php', 'ホーム', 'ホーム', '']];
    if ($hasReportScreens) {
        $items[] = ['/reports/mine.php', '自分の報告', '報告', ''];
        $items[] = ['/reports/comments.php', 'コメント', '報告', ''];
        $items[] = ['/reports/search.php', '検索', '報告', ''];
    }
    if ($isReviewer) {
        $items[] = ['/status/index.php', '提出状況', '確認', ''];
    }
    if ($isFinalReviewer) {
        $items[] = ['/export/index.php', '出力', '確認', ''];
    }
    if ($isFinalReviewer) {
        $items[] = ['/admin/department.php', '課の管理', '課の設定', ''];
    }
    if ($isFinalReviewer) {
        $items[] = ['/admin/fields.php', '項目マスタ', '課の設定', ''];
    }
    if (comment_template_can_use($user)) {
        $items[] = ['/admin/comment_templates.php', 'コメントの定型文', '報告', ''];
    }
    if ($canManageSystem) {
        $items[] = ['/admin/org.php', '組織・ユーザー', 'システムの管理', '組織とアカウント'];
        $items[] = ['/admin/trash.php', '削除データ', 'システムの管理', '保守'];
        $items[] = ['/admin/db_maint.php', 'DB の保守', 'システムの管理', '保守'];
    }
    $items[] = ['/manual.php', 'マニュアル', 'ヘルプ・アカウント', ''];
    $items[] = ['/account.php', 'アカウント設定', 'ヘルプ・アカウント', ''];
    $adminItemCount = count(array_filter($items, function (array $menuItem): bool { return in_array($menuItem[2], ADMIN_MENU_GROUPS, true); }));
    foreach ($adminItemCount >= 2 ? $items : [] as $itemIndex => $menuItem) {
        if (in_array($menuItem[2], ADMIN_MENU_GROUPS, true)) {
            array_splice($items, $itemIndex, 0, [['/admin/index.php', '管理のトップ', $menuItem[2], '']]);
            break;
        }
    }
    $groupOrder = array_flip(MENU_GROUPS);
    $positionByIndex = array_keys($items);
    usort($positionByIndex, function (int $leftIndex, int $rightIndex) use ($items, $groupOrder): int {
        return [$groupOrder[$items[$leftIndex][2]], $leftIndex] <=> [$groupOrder[$items[$rightIndex][2]], $rightIndex];
    });
    return array_map(function (int $itemIndex) use ($items): array { return $items[$itemIndex]; }, $positionByIndex);
}

function admin_menu_items(array $user): array
{
    return array_values(array_filter(menu_items($user), function (array $menuItem): bool {
        return in_array($menuItem[2], ADMIN_MENU_GROUPS, true);
    }));
}

function menu_cards(array $user): array
{
    $cardByGroup = [];
    foreach (menu_items($user) as $menuItem) {
        [$path, $label, $groupName, $subgroupName] = $menuItem;
        if ($groupName === 'ホーム') {
            continue;
        }
        $cardByGroup[$groupName] = $cardByGroup[$groupName] ?? ['label' => $groupName, 'description' => '', 'sectionList' => []];
        $sectionList = &$cardByGroup[$groupName]['sectionList'];
        if (!$sectionList || end($sectionList)['label'] !== $subgroupName) {
            $sectionList[] = ['label' => $subgroupName, 'itemList' => []];
        }
        $sectionList[count($sectionList) - 1]['itemList'][] = ['path' => $path, 'label' => $label];
        unset($sectionList);
    }
    foreach ($cardByGroup as $groupName => $menuCard) {
        $phraseList = [];
        foreach ($menuCard['sectionList'] as $menuSection) {
            if ($menuSection['label'] !== '' && isset(MENU_SUBGROUP_PHRASES[$menuSection['label']])) {
                $phraseList[] = MENU_SUBGROUP_PHRASES[$menuSection['label']];
                continue;
            }
            foreach ($menuSection['itemList'] as $menuLink) {
                if (isset(MENU_ITEM_PHRASES[$menuLink['path']])) {
                    $phraseList[] = MENU_ITEM_PHRASES[$menuLink['path']];
                }
            }
        }
        $cardByGroup[$groupName]['description'] = implode('、', array_values(array_unique($phraseList)));
    }
    return array_values($cardByGroup);
}
