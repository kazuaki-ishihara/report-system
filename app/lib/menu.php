<?php

declare(strict_types=1);

function menu_item_codes(array $user): array
{
    $userId = (int) $user['id'];
    $canManageSystem = can_manage_system($user);
    $isFinalByReviewerDepartmentId = reviewer_departments($userId);
    $isReviewer = (bool) $isFinalByReviewerDepartmentId;
    $isFinalReviewer = in_array(true, $isFinalByReviewerDepartmentId, true);
    $hasReportScreens = $user['department_id'] !== null || $isReviewer
        || db_val('SELECT 1 FROM report_records WHERE user_id = ? LIMIT 1', [$userId]) !== null;
    $items = [[PATH_INDEX, MENU_ITEM_HOME, MENU_GROUP_HOME]];
    if ($hasReportScreens) {
        $items[] = [PATH_REPORTS_MINE, MENU_ITEM_MINE, MENU_GROUP_REPORT, ''];
        $items[] = [PATH_REPORTS_COMMENTS, MENU_ITEM_COMMENTS, MENU_GROUP_REPORT, ''];
        $items[] = [PATH_REPORTS_SEARCH, MENU_ITEM_SEARCH, MENU_GROUP_REPORT, ''];
    }
    if ($isReviewer) {
        $items[] = [PATH_STATUS_INDEX, MENU_ITEM_STATUS, MENU_GROUP_REVIEW, ''];
    }
    if ($isFinalReviewer) {
        $items[] = [PATH_EXPORT_INDEX, MENU_ITEM_EXPORT, MENU_GROUP_REVIEW, ''];
        $items[] = [PATH_ADMIN_DEPARTMENT, MENU_ITEM_DEPARTMENT, MENU_GROUP_DEPARTMENT, ''];
        $items[] = [PATH_ADMIN_FIELDS, MENU_ITEM_FIELDS, MENU_GROUP_DEPARTMENT, ''];
    }
    if (comment_template_can_use($user)) {
        $items[] = [PATH_ADMIN_COMMENT_TEMPLATES, MENU_ITEM_COMMENT_TEMPLATES, MENU_GROUP_REPORT, ''];
    }
    if ($canManageSystem) {
        $items[] = [PATH_ADMIN_ORG, MENU_ITEM_ORG, MENU_GROUP_SYSTEM];
        $items[] = [PATH_ADMIN_TRASH, MENU_ITEM_TRASH, MENU_GROUP_SYSTEM];
        $items[] = [PATH_ADMIN_DB_MAINT, MENU_ITEM_DB_MAINT, MENU_GROUP_SYSTEM];
    }
    $items[] = [PATH_MANUAL, MENU_ITEM_MANUAL, MENU_GROUP_HELP, ''];
    $items[] = [PATH_ACCOUNT, MENU_ITEM_ACCOUNT, MENU_GROUP_HELP, ''];
    $adminItemCount = count(array_filter($items, function (array $menuItem): bool { return in_array($menuItem[2], ADMIN_MENU_GROUPS, true); }));
    foreach ($adminItemCount >= ADMIN_HOME_MIN_ITEMS ? $items : [] as $itemIndex => $menuItem) {
        if (in_array($menuItem[2], ADMIN_MENU_GROUPS, true)) {
            array_splice($items, $itemIndex, 0, [[PATH_ADMIN_INDEX, MENU_ITEM_ADMIN_HOME, $menuItem[2]]]);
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
    [$path, $labelCode, $groupCode] = $menuItemCodes;
    return [$path, t('G00', 'menu.item.' . $labelCode), t('G00', 'menu.group.' . $groupCode)];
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
    foreach (menu_item_codes($user) as [$path, $labelCode, $groupCode]) {
        if ($groupCode === MENU_GROUP_HOME) {
            continue;
        }
        $cardByGroup[$groupCode] = $cardByGroup[$groupCode] ?? ['label' => t('G00', 'menu.group.' . $groupCode), 'description' => '', 'itemList' => [], 'phraseList' => []];
        $cardByGroup[$groupCode]['itemList'][] = ['path' => $path, 'label' => t('G00', 'menu.item.' . $labelCode)];
        if (in_array($path, MENU_CARD_PHRASE_BY_PATH, true)) {
            $cardByGroup[$groupCode]['phraseList'][] = t('G00', 'menu.phrase.' . $labelCode);
        }
    }
    foreach ($cardByGroup as $groupCode => $menuCard) {
        $cardByGroup[$groupCode]['description'] = implode(t('G00', 'list_separator'), $menuCard['phraseList']);
    }
    return array_values($cardByGroup);
}

function screen_help_text(string $templateName): string
{
    $screenId = SCREEN_ID_BY_TEMPLATE[$templateName] ?? null;
    if ($screenId === null || $screenId === SCREEN_ID_COMMON || $templateName === VIEW_LOGIN || $templateName === VIEW_EXPORT_PRINT) {
        return '';
    }
    return t($screenId, 'help.' . $templateName);
}
