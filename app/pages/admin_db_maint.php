<?php

declare(strict_types=1);

$user = page_start();
$selfPath = '/admin/db_maint.php';
deny_unless(can_manage_system($user));
$isMaintenance = maintenance_state() !== null;
$errorTextList = [];
$migrateLogLineList = null;

if (is_post()) {
    post_action(['migrate']);
    if (!$isMaintenance) {
        error_page(400, msg('error.maintenance_required'));
    }
    page_action($user, 'admin.db_maint', ['migrate']);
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
    'title' => t('G28', 'title'), 'user' => $user, 'selfPath' => $selfPath, 'isMaintenance' => $isMaintenance, 'errorTextList' => $errorTextList,
    'migrateLogLineList' => $migrateLogLineList,
    'eventList' => db_maint_recent_events(),
    'referenceInfo' => db_maint_reference_info(),
]);
