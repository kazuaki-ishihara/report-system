<?php

declare(strict_types=1);

$user = page_start();
$adminMenuItemList = array_values(array_filter(admin_menu_items($user), function (array $menuItem): bool {
    return $menuItem[0] !== '/admin/index.php';
}));
if (!$adminMenuItemList) {
    error_page(403);
}
$canManageSystem = can_manage_system($user);

$maintenanceErrorTextList = [];
if (is_post()) {
    if (!$canManageSystem) {
        error_page(403);
    }
    $action = post_str('action');
    if (!in_array($action, ['maintenance_start', 'maintenance_end'], true)) {
        error_page(400);
    }
    rk_begin('admin.' . $action, (int) $user['id']);
    if ($action === 'maintenance_end') {
        maintenance_end();
        flash('success', msg('メンテナンスを終えました'));
        rk_done('/admin/index.php');
    }
    $untilInputText = post_str('until');
    $untilDateTime = DateTime::createFromFormat('!Y-m-d\TH:i', $untilInputText);
    $maintenanceMessageText = post_str('message');
    if ($untilDateTime === false) {
        $maintenanceErrorTextList[] = msg('終わる日時を入れてください');
    } elseif ($untilDateTime->format('Y-m-d H:i:s') <= now()) {
        $maintenanceErrorTextList[] = msg('終わる日時は、今より後にしてください');
    } elseif ($untilDateTime->getTimestamp() > time() + 7 * 86400) {
        $maintenanceErrorTextList[] = msg('メンテナンスは 7 日以内にしてください');
    }
    validate_text($maintenanceMessageText, msg('一言'), MAINTENANCE_MESSAGE_MAX_LENGTH, false, $maintenanceErrorTextList);
    $graceSeconds = maintenance_grace_seconds();
    if (!$maintenanceErrorTextList && $untilDateTime->getTimestamp() <= time() + $graceSeconds) {
        $maintenanceErrorTextList[] = msg('終わる日時は、メンテナンス中になる時刻（{minutes} 分後）より後にしてください', ['minutes' => (int) ceil($graceSeconds / 60)]);
    }
    if (!$maintenanceErrorTextList && $graceSeconds > 0) {
        maintenance_start($untilDateTime->format('Y-m-d H:i:s'), $maintenanceMessageText, (int) $user['id'], $graceSeconds);
        flash('success', msg('{starts} にメンテナンス中になります（{until} まで）', [
            'starts' => display_datetime(date('Y-m-d H:i:s', time() + $graceSeconds)), 'until' => display_datetime($untilDateTime->format('Y-m-d H:i:s'))]));
        rk_done('/admin/index.php');
    }
    if (!$maintenanceErrorTextList) {
        maintenance_start($untilDateTime->format('Y-m-d H:i:s'), $maintenanceMessageText, (int) $user['id']);
        flash('success', msg('メンテナンス中にしました（{until} まで）', ['until' => display_datetime($untilDateTime->format('Y-m-d H:i:s'))]));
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
        $descriptionText = '報告の項目';
        $statusList[] = ['text' => '有効な項目 ' . (int) db_val('SELECT COUNT(*) FROM report_fields WHERE is_active = 1') . ' 件', 'isAttention' => false];
    } elseif ($sectionPath === '/admin/comment_templates.php') {
        $descriptionText = '自分の定型文';
        $statusList[] = ['text' => '自分の定型文 ' . (int) db_val('SELECT COUNT(*) FROM personal_comment_templates WHERE user_id = ?', [(int) $user['id']]) . ' 件', 'isAttention' => false];
    } elseif ($sectionPath === '/admin/department.php') {
        $descriptionText = '締め日、確認者、ライン';
    } elseif ($sectionPath === '/admin/org.php') {
        $descriptionText = '課とユーザー';
        $departmentWithoutFinalCount = (int) db_val(
            "SELECT COUNT(*) FROM departments d WHERE d.is_active = 1 AND NOT EXISTS (
                SELECT 1 FROM department_reviewers r JOIN users u ON u.id = r.user_id AND u.is_active = 1 WHERE r.department_id = d.id AND r.is_final = 1)"
        );
        $statusList[] = ['text' => '有効な課 ' . (int) db_val('SELECT COUNT(*) FROM departments WHERE is_active = 1') . ' ／ 有効なユーザー ' . (int) db_val('SELECT COUNT(*) FROM users WHERE is_active = 1'), 'isAttention' => false];
        if ($departmentWithoutFinalCount > 0) {
            $statusList[] = ['text' => '課長がいない課 ' . $departmentWithoutFinalCount, 'isAttention' => true];
        }
    } elseif ($sectionPath === '/admin/trash.php') {
        $descriptionText = '削除した報告とコメント';
        $trashLimitText = date('Y-m-d H:i:s', strtotime('-' . (int) cfg('trash_days') . ' days'));
        $trashCount = (int) db_val('SELECT COUNT(*) FROM report_records WHERE deleted_at IS NOT NULL AND deleted_at >= ?', [$trashLimitText])
            + (int) db_val("SELECT COUNT(*) FROM report_field_comments WHERE deleted_at IS NOT NULL AND deleted_at >= ? AND comment_text <> ''", [$trashLimitText]);
        $statusList[] = ['text' => '戻せる削除データ ' . $trashCount . ' 件', 'isAttention' => false];
    }
    $cardList[] = ['path' => $sectionPath, 'label' => $sectionLabel, 'description' => $descriptionText, 'statusList' => $statusList, 'groupLabel' => $cardGroupLabel];
}

render('admin_home', [
    'title'                    => '管理のトップ',
    'user'                     => $user,
    'cardList'                 => $cardList,
    'canManageSystem'          => $canManageSystem,
    'maintenanceState'         => maintenance_state(),
    'maintenancePendingState'  => maintenance_pending_state(),
    'maintenanceGraceMinutes'  => (int) ceil(maintenance_grace_seconds() / 60),
    'maintenanceErrorTextList' => $maintenanceErrorTextList,
]);
