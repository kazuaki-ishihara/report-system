<?php

declare(strict_types=1);

// ====================================================================
// G-28 §10 DB の保守（ライトプラン。K-084）。システム管理者だけ
//   鍵の登録・取り消し、写しを作る、DB の形を新しくする、サーバーに控えを作る、取り込む（確かめる → 反映）、元に戻す
//   写し・DB の形・取り込み・元に戻すは、メンテナンス中だけ。鍵・DB の形・反映・元に戻すは、パスワードと 2 段階認証を入れ直す
// ====================================================================

$user = page_start();
if (!is_admin($user)) {
    error_page(403);
}
// 保守の表がまだ無い DB（この版を初めて上げた直後）は、「DB の形を新しくする」だけを出す（ライトプランでは、これが migrate.php の代わり）
$isSupported = db_maint_is_supported();
$isMaintenance = maintenance_state() !== null;
$errorTextList = [];
$migrateLogLineList = null;
$inspection = null;
$typedLabelText = '';
$typedPublicKeyText = '';

if (is_post()) {
    $action = post_str('action');
    $reauthActions = ['key_add', 'key_revoke', 'migrate', 'import_apply', 'revert'];
    $maintenanceActions = ['export', 'migrate', 'import_check', 'import_apply', 'revert'];
    if (!in_array($action, array_merge($reauthActions, $maintenanceActions, ['backup']), true)) {
        error_page(400);
    }
    if (!$isSupported && $action !== 'migrate') {
        error_page(400, msg('先に「DB の形を新しくする」を押してください。'));
    }
    if (in_array($action, $maintenanceActions, true) && !$isMaintenance) {
        error_page(400, msg('この操作は、メンテナンス中にしてから行ってください（管理のトップの「メンテナンス中にする」）。'));
    }
    rk_begin('admin.db_maint.' . $action, (int) $user['id']);
    if (in_array($action, $reauthActions, true)) {
        $errorTextList = db_maint_reauth($user);
    }
    if (!$errorTextList) {
        if ($action === 'key_add') {
            $typedLabelText = trim(post_str('label'));
            $typedPublicKeyText = post_str('public_key', false);
            validate_text($typedLabelText, msg('端末の名前'), 40, true, $errorTextList);
            if (!$errorTextList) {
                $registered = db_maint_register_key($user, $typedPublicKeyText, $typedLabelText);
                if (isset($registered['error'])) {
                    $errorTextList[] = $registered['error'];
                } else {
                    flash('success', msg('鍵を登録しました。端末の道具に出た文字と、この文字が同じかを見比べてください: {fingerprint}', ['fingerprint' => $registered['fingerprint']]));
                    rk_done('/admin/db_maint.php');
                }
            }
        } elseif ($action === 'key_revoke') {
            if (!db_maint_revoke_key($user, input_id('key_id', 'POST'))) {
                error_page(404);
            }
            flash('success', msg('鍵を取り消しました。この鍵では、これからの写しは開けず、取り込みもできません'));
            rk_done('/admin/db_maint.php');
        } elseif ($action === 'export') {
            $exportCode = db_maint_create_export($user);
            if ($exportCode === null) {
                $errorTextList[] = msg('鍵が登録されていないので、写しを作れません。先に鍵を登録してください');
            } else {
                flash('success', msg('写し {code}.rkx を作りました。FTP で app/maintenance/ から落としてください', ['code' => $exportCode]));
                rk_done('/admin/db_maint.php');
            }
        } elseif ($action === 'backup') {
            $backupPath = backup_create();
            db_maint_event('backup', (int) $user['id'], 'サーバーに控え ' . basename($backupPath) . ' を作成');
            flash('success', msg('サーバーに控えを作りました（{name}）', ['name' => basename($backupPath)]));
            rk_done('/admin/db_maint.php');
        } elseif ($action === 'migrate') {
            $migrateLogLineList = db_maint_migrate($user);
            rk_cancel();
        } elseif ($action === 'import_check') {
            $inspection = db_maint_inspect_import(post_str('file'));
            if ($inspection['temp_path'] !== null) {
                @unlink($inspection['temp_path']);
            }
            rk_cancel();
        } elseif ($action === 'import_apply') {
            $errorTextList = db_maint_apply_import($user, post_str('file'));
            if (!$errorTextList) {
                flash('success', msg('取り込みました。内容を確かめてから、メンテナンスを終えてください。戻すときは「元に戻す」を押してください'));
                rk_done('/admin/db_maint.php');
            }
        } elseif ($action === 'revert') {
            $errorTextList = db_maint_revert($user);
            if (!$errorTextList) {
                flash('success', msg('取り込む前の DB に戻しました'));
                rk_done('/admin/db_maint.php');
            }
        }
    }
    if ($errorTextList) {
        rk_cancel();
    }
}

if (!$isSupported && !db_maint_is_supported()) {
    render('admin_db_maint', [
        'title' => 'DB の保守', 'user' => $user, 'isMaintenance' => $isMaintenance, 'errorTextList' => $errorTextList, 'isSupported' => false,
        'keyRowList' => [], 'exportRowList' => [], 'exportFileList' => [], 'importFileList' => [], 'beforeImportList' => [], 'eventList' => [],
        'migrateLogLineList' => $migrateLogLineList, 'inspection' => null, 'inspectedFile' => '', 'typedLabelText' => '', 'typedPublicKeyText' => '',
    ]);
    exit;
}
$keyRowList = db_all('SELECT k.*, u.login_id FROM db_maint_keys k JOIN users u ON u.id = k.user_id ORDER BY k.revoked_at IS NOT NULL, k.id DESC');
render('admin_db_maint', [
    'isSupported' => true,
    'title' => 'DB の保守', 'user' => $user, 'isMaintenance' => $isMaintenance, 'errorTextList' => $errorTextList,
    'keyRowList' => $keyRowList, 'exportRowList' => db_all('SELECT * FROM db_maint_exports ORDER BY id DESC LIMIT 5'),
    'exportFileList' => array_map('basename', db_maint_export_files()), 'importFileList' => db_maint_import_files(),
    'beforeImportList' => array_map('basename', db_maint_before_import_backups()), 'eventList' => db_maint_recent_events(),
    'migrateLogLineList' => $migrateLogLineList, 'inspection' => $inspection, 'inspectedFile' => post_str('file'),
    'typedLabelText' => $typedLabelText, 'typedPublicKeyText' => $typedPublicKeyText,
]);
