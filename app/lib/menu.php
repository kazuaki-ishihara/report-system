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

const MENU_GROUPS = ['home', 'report', 'review', 'department', 'system', 'help'];

const MENU_CARD_PHRASE_BY_PATH = [
    '/reports/mine.php', '/reports/comments.php', '/reports/search.php', '/status/index.php', '/export/index.php',
    '/admin/department.php', '/admin/fields.php', '/admin/comment_templates.php', '/manual.php', '/account.php',
];

const MENU_SUBGROUPS = ['org', 'maint'];

const ADMIN_MENU_GROUPS = ['department', 'system'];

const SCREEN_ID_BY_TEMPLATE = [
    'login' => 'G01', 'home' => 'G03', 'report_edit' => 'G04', 'report_view' => 'G05', 'report_mine' => 'G06',
    'status_index' => 'G08', 'status_compare' => 'G09', 'export_index' => 'G10', 'export_print' => 'G10',
    'admin_fields' => 'G12', 'admin_field_edit' => 'G12', 'admin_field_preview' => 'G12',
    'admin_org' => 'G14', 'admin_user_edit' => 'G14', 'admin_trash' => 'G15', 'account' => 'G16',
    'comment_list' => 'G18', 'comment_templates' => 'G19', 'search' => 'G20', 'admin_home' => 'G21',
    'department_manage' => 'G23', 'admin_db_maint' => 'G28', 'error' => 'G00',
];

function menu_item_codes(array $user): array
{
    $userId = (int) $user['id'];
    $canManageSystem = can_manage_system($user);
    $isFinalByReviewerDepartmentId = reviewer_departments($userId);
    $isReviewer = (bool) $isFinalByReviewerDepartmentId;
    $isFinalReviewer = in_array(true, $isFinalByReviewerDepartmentId, true);
    $hasReportScreens = $user['department_id'] !== null || $isReviewer
        || db_val('SELECT 1 FROM report_records WHERE user_id = ? LIMIT 1', [$userId]) !== null;
    $items = [['/index.php', 'home', 'home', '']];
    if ($hasReportScreens) {
        $items[] = ['/reports/mine.php', 'mine', 'report', ''];
        $items[] = ['/reports/comments.php', 'comments', 'report', ''];
        $items[] = ['/reports/search.php', 'search', 'report', ''];
    }
    if ($isReviewer) {
        $items[] = ['/status/index.php', 'status', 'review', ''];
    }
    if ($isFinalReviewer) {
        $items[] = ['/export/index.php', 'export', 'review', ''];
        $items[] = ['/admin/department.php', 'department', 'department', ''];
        $items[] = ['/admin/fields.php', 'fields', 'department', ''];
    }
    if (comment_template_can_use($user)) {
        $items[] = ['/admin/comment_templates.php', 'comment_templates', 'report', ''];
    }
    if ($canManageSystem) {
        $items[] = ['/admin/org.php', 'org', 'system', 'org'];
        $items[] = ['/admin/trash.php', 'trash', 'system', 'maint'];
        $items[] = ['/admin/db_maint.php', 'db_maint', 'system', 'maint'];
    }
    $items[] = ['/manual.php', 'manual', 'help', ''];
    $items[] = ['/account.php', 'account', 'help', ''];
    $adminItemCount = count(array_filter($items, function (array $menuItem): bool { return in_array($menuItem[2], ADMIN_MENU_GROUPS, true); }));
    foreach ($adminItemCount >= 2 ? $items : [] as $itemIndex => $menuItem) {
        if (in_array($menuItem[2], ADMIN_MENU_GROUPS, true)) {
            array_splice($items, $itemIndex, 0, [['/admin/index.php', 'admin_home', $menuItem[2], '']]);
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

function menu_item_texts(array $menuItemCodes): array
{
    [$path, $labelCode, $groupCode, $subgroupCode] = $menuItemCodes;
    return [
        $path,
        t('G00', 'menu.item.' . $labelCode),
        t('G00', 'menu.group.' . $groupCode),
        $subgroupCode === '' ? '' : t('G00', 'menu.subgroup.' . $subgroupCode),
    ];
}

function menu_items(array $user): array
{
    return array_map('menu_item_texts', menu_item_codes($user));
}

function admin_menu_items(array $user): array
{
    return array_values(array_map('menu_item_texts', array_filter(menu_item_codes($user), function (array $menuItem): bool {
        return in_array($menuItem[2], ADMIN_MENU_GROUPS, true);
    })));
}

function menu_cards(array $user): array
{
    $cardByGroup = [];
    foreach (menu_item_codes($user) as [$path, $labelCode, $groupCode, $subgroupCode]) {
        if ($groupCode === 'home') {
            continue;
        }
        $cardByGroup[$groupCode] = $cardByGroup[$groupCode] ?? ['label' => t('G00', 'menu.group.' . $groupCode), 'description' => '', 'sectionList' => []];
        $sectionList = &$cardByGroup[$groupCode]['sectionList'];
        if (!$sectionList || end($sectionList)['code'] !== $subgroupCode) {
            $sectionList[] = ['code' => $subgroupCode, 'label' => $subgroupCode === '' ? '' : t('G00', 'menu.subgroup.' . $subgroupCode), 'itemList' => []];
        }
        $sectionList[count($sectionList) - 1]['itemList'][] = ['path' => $path, 'label' => t('G00', 'menu.item.' . $labelCode), 'code' => $labelCode];
        unset($sectionList);
    }
    foreach ($cardByGroup as $groupCode => $menuCard) {
        $phraseList = [];
        foreach ($menuCard['sectionList'] as $menuSection) {
            if (in_array($menuSection['code'], MENU_SUBGROUPS, true)) {
                $phraseList[] = t('G00', 'menu.subgroup_phrase.' . $menuSection['code']);
                continue;
            }
            foreach ($menuSection['itemList'] as $menuLink) {
                if (in_array($menuLink['path'], MENU_CARD_PHRASE_BY_PATH, true)) {
                    $phraseList[] = t('G00', 'menu.phrase.' . $menuLink['code']);
                }
            }
        }
        $cardByGroup[$groupCode]['description'] = implode(t('G00', 'list_separator'), array_values(array_unique($phraseList)));
    }
    return array_values($cardByGroup);
}

function screen_help_text(string $templateName): string
{
    $screenId = SCREEN_ID_BY_TEMPLATE[$templateName] ?? null;
    if ($screenId === null || $screenId === 'G00' || $templateName === 'login' || $templateName === 'export_print') {
        return '';
    }
    return t($screenId, 'help.' . $templateName);
}
