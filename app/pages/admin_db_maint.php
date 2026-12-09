<?php

declare(strict_types=1);

$user = page_start();
$selfPath = '/admin/db_maint.php';
if (!can_manage_system($user)) {
    error_page(403);
}
$isMaintenance = maintenance_state() !== null;
$errorTextList = [];
$migrateLogLineList = null;

if (is_post()) {
    $action = post_str('action');
    if ($action !== 'migrate') {
        error_page(400);
    }
    if (!$isMaintenance) {
        error_page(400, msg('メンテナンス中にしてから行ってください。'));
    }
    rk_begin('admin.db_maint.' . $action, (int) $user['id']);
    $errorTextList = db_maint_reauth($user);
    if (!$errorTextList) {
        $migrateLogLineList = db_maint_migrate($user);
        rk_cancel();
    }
    if ($errorTextList) {
        rk_cancel();
    }
}

render('admin_db_maint', [
    'title' => 'DB の保守', 'user' => $user, 'selfPath' => $selfPath, 'isMaintenance' => $isMaintenance, 'errorTextList' => $errorTextList,
    'migrateLogLineList' => $migrateLogLineList,
    'eventList' => db_maint_recent_events(),
    'referenceInfo' => db_maint_reference_info(),
]);
