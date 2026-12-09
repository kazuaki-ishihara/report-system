<?php

declare(strict_types=1);

$user = page_start();
$adminMenuItemList = array_values(array_filter(admin_menu_items($user), function (array $menuItem): bool {
    return $menuItem[0] !== PATH_ADMIN_INDEX;
}));
deny_unless($adminMenuItemList !== []);
$canManageSystem = can_manage_system($user);

$maintenanceErrorTextList = [];
if (is_post()) {
    deny_unless($canManageSystem);
    $action = page_action($user, REQUEST_KEY_SCOPE_ADMIN, [ACTION_MAINTENANCE_START, ACTION_MAINTENANCE_END]);
    if ($action === ACTION_MAINTENANCE_END) {
        maintenance_end();
        flash(FLASH_SUCCESS, msg('info.maintenance_ended'));
        rk_done(PATH_ADMIN_INDEX);
    }
    $untilInputText = post_str('until');
    $untilDateTime = DateTime::createFromFormat(FORMAT_DATETIME_LOCAL_PARSE, $untilInputText);
    $maintenanceMessageText = post_str('message');
    if ($untilDateTime === false) {
        $maintenanceErrorTextList[] = msg('error.maintenance_until_required');
    } elseif ($untilDateTime->format(FORMAT_DATETIME) <= now()) {
        $maintenanceErrorTextList[] = msg('error.maintenance_until_past');
    } elseif ($untilDateTime->getTimestamp() > time() + MAINTENANCE_MAX_DAYS * SECONDS_PER_DAY) {
        $maintenanceErrorTextList[] = msg('error.maintenance_too_long');
    }
    validate_text($maintenanceMessageText, t('G21', 'maintenance_message'), MAINTENANCE_MESSAGE_MAX_LENGTH, false, $maintenanceErrorTextList);
    $graceSeconds = maintenance_grace_seconds();
    if (!$maintenanceErrorTextList && $untilDateTime->getTimestamp() <= time() + $graceSeconds) {
        $maintenanceErrorTextList[] = msg('error.maintenance_until_before_start', ['minutes' => (int) ceil($graceSeconds / SECONDS_PER_MINUTE)]);
    }
    if (!$maintenanceErrorTextList && $graceSeconds > 0) {
        maintenance_start($untilDateTime->format(FORMAT_DATETIME), $maintenanceMessageText, (int) $user['id'], $graceSeconds);
        flash(FLASH_SUCCESS, msg('info.maintenance_scheduled_saved', [
            'starts' => display_datetime(date(FORMAT_DATETIME, time() + $graceSeconds)), 'until' => display_datetime($untilDateTime->format(FORMAT_DATETIME))]));
        rk_done(PATH_ADMIN_INDEX);
    }
    if (!$maintenanceErrorTextList) {
        maintenance_start($untilDateTime->format(FORMAT_DATETIME), $maintenanceMessageText, (int) $user['id']);
        flash(FLASH_SUCCESS, msg('info.maintenance_started', ['until' => display_datetime($untilDateTime->format(FORMAT_DATETIME))]));
        rk_done(PATH_ADMIN_INDEX);
    }
    rk_cancel();
}

$cardList = [];
foreach ($adminMenuItemList as $adminMenuItem) {
    [$sectionPath, $sectionLabel, $cardGroupLabel] = $adminMenuItem;
    $statusList = [];
    $descriptionText = '';
    if ($sectionPath === PATH_ADMIN_FIELDS) {
        $descriptionText = t('G21', 'card.fields');
        $statusList[] = ['text' => t('G21', 'status.active_fields', ['count' => (int) db_val('SELECT COUNT(*) FROM report_fields WHERE is_active = 1')]), 'isAttention' => false];
    } elseif ($sectionPath === PATH_ADMIN_COMMENT_TEMPLATES) {
        $descriptionText = t('G21', 'card.templates');
        $statusList[] = ['text' => t('G21', 'status.templates', ['count' => (int) db_val('SELECT COUNT(*) FROM personal_comment_templates WHERE user_id = ?', [(int) $user['id']])]), 'isAttention' => false];
    } elseif ($sectionPath === PATH_ADMIN_DEPARTMENT) {
        $descriptionText = t('G21', 'card.department');
    } elseif ($sectionPath === PATH_ADMIN_ORG) {
        $descriptionText = t('G21', 'card.org');
        $departmentWithoutFinalCount = (int) db_val(
            "SELECT COUNT(*) FROM departments d WHERE d.is_active = 1 AND NOT EXISTS (
                SELECT 1 FROM department_reviewers r JOIN users u ON u.id = r.user_id AND u.is_active = 1 WHERE r.department_id = d.id AND r.is_final = 1)"
        );
        $statusList[] = ['text' => t('G21', 'status.org', ['departments' => (int) db_val('SELECT COUNT(*) FROM departments WHERE is_active = 1'), 'users' => (int) db_val('SELECT COUNT(*) FROM users WHERE is_active = 1')]), 'isAttention' => false];
        if ($departmentWithoutFinalCount > 0) {
            $statusList[] = ['text' => t('G21', 'status.departments_without_final', ['count' => $departmentWithoutFinalCount]), 'isAttention' => true];
        }
    } elseif ($sectionPath === PATH_ADMIN_TRASH) {
        $descriptionText = t('G21', 'card.trash');
        $trashLimitText = trash_limit();
        $trashCount = (int) db_val('SELECT COUNT(*) FROM report_records WHERE deleted_at IS NOT NULL AND deleted_at >= ?', [$trashLimitText])
            + (int) db_val("SELECT COUNT(*) FROM report_field_comments WHERE deleted_at IS NOT NULL AND deleted_at >= ? AND comment_text <> ''", [$trashLimitText]);
        $statusList[] = ['text' => t('G21', 'status.trash', ['count' => $trashCount]), 'isAttention' => false];
    }
    $cardList[] = ['path' => $sectionPath, 'label' => $sectionLabel, 'description' => $descriptionText, 'statusList' => $statusList, 'groupLabel' => $cardGroupLabel];
}

render(VIEW_ADMIN_HOME, [
    'title'                    => t('G21', 'title'),
    'user'                     => $user,
    'cardList'                 => $cardList,
    'canManageSystem'          => $canManageSystem,
    'maintenanceState'         => maintenance_state(),
    'maintenancePendingState'  => maintenance_pending_state(),
    'maintenanceGraceMinutes'  => (int) ceil(maintenance_grace_seconds() / SECONDS_PER_MINUTE),
    'maintenanceErrorTextList' => $maintenanceErrorTextList,
]);
