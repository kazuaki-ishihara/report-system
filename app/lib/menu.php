<?php

declare(strict_types=1);

const ADMIN_SECTION_PATH_BY_TEMPLATE = [
    'admin_home'          => '/admin/index.php',
    'admin_fields'        => '/admin/fields.php',
    'admin_field_edit'    => '/admin/fields.php',
    'admin_field_preview' => '/admin/fields.php',
    'comment_templates'   => '/admin/comment_templates.php',
    'admin_org'           => '/admin/org.php',
    'department_manage'   => '/admin/department.php',
    'admin_user_edit'     => '/admin/org.php',
    'admin_trash'         => '/admin/trash.php',
    'admin_db_maint'      => '/admin/db_maint.php',
];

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

function screen_help_text(string $templateName): string
{
    return match ($templateName) {
        'home' => msg('今月の報告の状態と、回答待ちのコメントを見ます。'),
        'report_edit' => msg('報告を書いて提出します。'),
        'report_view' => msg('報告とコメントを見ます。'),
        'report_mine' => msg('自分の報告の一覧です。'),
        'status_index' => msg('課の提出の状態とチェックの進み具合です。'),
        'status_compare' => msg('課の報告を横に並べて見ます。'),
        'comment_list' => msg('コメントの一覧です。'),
        'search' => msg('報告を探します。'),
        'account' => msg('パスワードを変えます。'),
        'comment_templates' => msg('コメントの定型文を登録します。'),
        'admin_fields', 'admin_field_edit' => msg('報告の項目を決めます。'),
        'department_manage' => msg('課の締め日、確認者、ラインを決めます。'),
        'admin_home' => msg('管理の入口です。'),
        'admin_field_preview' => msg('報告の入力画面の見え方を確かめます。'),
        'admin_org' => msg('課とユーザーを管理します。'),
        'admin_user_edit' => msg('ユーザーを編集します。'),
        'admin_trash' => msg('削除した報告とコメントを戻します。'),
        'export_index' => msg('出力します。'),
        'admin_db_maint' => msg('DB の形を新しくします。'),
        default => '',
    };
}
