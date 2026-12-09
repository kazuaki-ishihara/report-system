<?php

declare(strict_types=1);

$user = page_start();
$adminMenuItemList = array_values(array_filter(admin_menu_items($user), function (array $menuItem): bool {
    return $menuItem[0] !== '/admin/index.php';
}));
deny_unless($adminMenuItemList !== []);
$canManageSystem = can_manage_system($user);

$maintenanceErrorTextList = [];
if (is_post()) {
    deny_unless($canManageSystem);
    $action = page_action($user, 'admin', ['maintenance_start', 'maintenance_end']);
    if ($action === 'maintenance_end') {
        maintenance_end();
        flash('success', msg('info.maintenance_ended'));
        rk_done('/admin/index.php');
    }
    $untilInputText = post_str('until');
    $untilDateTime = DateTime::createFromFormat('!Y-m-d\TH:i', $untilInputText);
    $maintenanceMessageText = post_str('message');
    if ($untilDateTime === false) {
        $maintenanceErrorTextList[] = msg('error.maintenance_until_required');
    } elseif ($untilDateTime->format('Y-m-d H:i:s') <= now()) {
        $maintenanceErrorTextList[] = msg('error.maintenance_until_past');
    } elseif ($untilDateTime->getTimestamp() > time() + 7 * 86400) {
        $maintenanceErrorTextList[] = msg('error.maintenance_too_long');
    }
    validate_text($maintenanceMessageText, t('G21', 'maintenance_message'), MAINTENANCE_MESSAGE_MAX_LENGTH, false, $maintenanceErrorTextList);
    $graceSeconds = maintenance_grace_seconds();
    if (!$maintenanceErrorTextList && $untilDateTime->getTimestamp() <= time() + $graceSeconds) {
        $maintenanceErrorTextList[] = msg('error.maintenance_until_before_start', ['minutes' => (int) ceil($graceSeconds / 60)]);
    }
    if (!$maintenanceErrorTextList && $graceSeconds > 0) {
        maintenance_start($untilDateTime->format('Y-m-d H:i:s'), $maintenanceMessageText, (int) $user['id'], $graceSeconds);
        flash('success', msg('info.maintenance_scheduled_saved', [
            'starts' => display_datetime(date('Y-m-d H:i:s', time() + $graceSeconds)), 'until' => display_datetime($untilDateTime->format('Y-m-d H:i:s'))]));
        rk_done('/admin/index.php');
    }
    if (!$maintenanceErrorTextList) {
        maintenance_start($untilDateTime->format('Y-m-d H:i:s'), $maintenanceMessageText, (int) $user['id']);
        flash('success', msg('info.maintenance_started', ['until' => display_datetime($untilDateTime->format('Y-m-d H:i:s'))]));
        rk_done('/admin/index.php');
    }
    rk_cancel();
}

$cardList = [];
foreach ($adminMenuItemList as $adminMenuItem) {
    [$sectionPath, $sectionLabel] = $adminMenuItem;
    $cardGroupLabel = $adminMenuItem[3] !== '' ? $adminMenuItem[3] : $adminMenuItem[2];
    $statusList = [];
    $descriptionText = '';
    if ($sectionPath === '/admin/fields.php') {
        $descriptionText = t('G21', 'card.fields');
        $statusList[] = ['text' => t('G21', 'status.active_fields', ['count' => (int) db_val('SELECT COUNT(*) FROM report_fields WHERE is_active = 1')]), 'isAttention' => false];
    } elseif ($sectionPath === '/admin/comment_templates.php') {
        $descriptionText = t('G21', 'card.templates');
        $statusList[] = ['text' => t('G21', 'status.templates', ['count' => (int) db_val('SELECT COUNT(*) FROM personal_comment_templates WHERE user_id = ?', [(int) $user['id']])]), 'isAttention' => false];
    } elseif ($sectionPath === '/admin/department.php') {
        $descriptionText = t('G21', 'card.department');
    } elseif ($sectionPath === '/admin/org.php') {
        $descriptionText = t('G21', 'card.org');
        $departmentWithoutFinalCount = (int) db_val(
            "SELECT COUNT(*) FROM departments d WHERE d.is_active = 1 AND NOT EXISTS (
                SELECT 1 FROM department_reviewers r JOIN users u ON u.id = r.user_id AND u.is_active = 1 WHERE r.department_id = d.id AND r.is_final = 1)"
        );
        $statusList[] = ['text' => t('G21', 'status.org', ['departments' => (int) db_val('SELECT COUNT(*) FROM departments WHERE is_active = 1'), 'users' => (int) db_val('SELECT COUNT(*) FROM users WHERE is_active = 1')]), 'isAttention' => false];
        if ($departmentWithoutFinalCount > 0) {
            $statusList[] = ['text' => t('G21', 'status.departments_without_final', ['count' => $departmentWithoutFinalCount]), 'isAttention' => true];
        }
    } elseif ($sectionPath === '/admin/trash.php') {
        $descriptionText = t('G21', 'card.trash');
        $trashLimitText = trash_limit();
        $trashCount = (int) db_val('SELECT COUNT(*) FROM report_records WHERE deleted_at IS NOT NULL AND deleted_at >= ?', [$trashLimitText])
            + (int) db_val("SELECT COUNT(*) FROM report_field_comments WHERE deleted_at IS NOT NULL AND deleted_at >= ? AND comment_text <> ''", [$trashLimitText]);
        $statusList[] = ['text' => t('G21', 'status.trash', ['count' => $trashCount]), 'isAttention' => false];
    }
    $cardList[] = ['path' => $sectionPath, 'label' => $sectionLabel, 'description' => $descriptionText, 'statusList' => $statusList, 'groupLabel' => $cardGroupLabel];
}

render('admin_home', [
    'title'                    => t('G21', 'title'),
    'user'                     => $user,
    'cardList'                 => $cardList,
    'canManageSystem'          => $canManageSystem,
    'maintenanceState'         => maintenance_state(),
    'maintenancePendingState'  => maintenance_pending_state(),
    'maintenanceGraceMinutes'  => (int) ceil(maintenance_grace_seconds() / 60),
    'maintenanceErrorTextList' => $maintenanceErrorTextList,
]);
