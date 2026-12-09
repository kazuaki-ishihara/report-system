<?php

declare(strict_types=1);

$user = page_start();
$selfPath = PATH_ADMIN_DB_MAINT;
deny_unless(can_manage_system($user));
$isMaintenance = maintenance_state() !== null;
$errorTextList = [];
$migrateLogLineList = null;

if (is_post()) {
    post_action([ACTION_MIGRATE]);
    if (!$isMaintenance) {
        error_page(HTTP_BAD_REQUEST, msg('error.maintenance_required'));
    }
    page_action($user, REQUEST_KEY_SCOPE_ADMIN_DB_MAINT, [ACTION_MIGRATE]);
    $errorTextList = db_maint_reauth($user);
    if (!$errorTextList) {
        $migrateLogLineList = db_maint_migrate();
        rk_cancel();
    }
    if ($errorTextList) {
        rk_cancel();
    }
}

render(VIEW_ADMIN_DB_MAINT, [
    'title' => t('G28', 'title'), 'user' => $user, 'selfPath' => $selfPath, 'isMaintenance' => $isMaintenance, 'errorTextList' => $errorTextList,
    'migrateLogLineList' => $migrateLogLineList,
]);
