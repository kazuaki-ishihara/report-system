<?php

declare(strict_types=1);

// ====================================================================
// G-28 §10 DB の保守（ライトプラン。K-084）と、補佐（開発担当）の保守の承認（K-079 の第 2 段・K-091）
//   入口ごとに使う人とできることを分ける（$dbMaintMode。入口のファイルが決める）:
//   ・admin  「DB の保守」（/admin/db_maint.php）: システム管理者。作業のすべてと、補佐（開発担当）の鍵の承認・保守の承認
//   ・lead   「DB の保守（補佐（開発担当））」（/admin/db_maint_lead.php）: 補佐（開発担当）。自分の鍵の登録（承認待ち）・止める。
//            有効な保守の承認があるときだけ、写し・取り込み・元に戻す・DB の形・控えの作業
//   ・deputy 「DB の保守（補佐）」（/admin/db_maint_deputy.php）: ふつうの補佐。補佐（開発担当）の鍵の承認・保守の承認を出す・取り消す
//   写し・DB の形・取り込み・元に戻すは、メンテナンス中だけ。鍵・承認・DB の形・反映・元に戻すは、パスワードと 2 段階認証を入れ直す
// ====================================================================

$user = page_start();
$dbMaintMode = $dbMaintMode ?? 'admin';
$selfPath = ['admin' => '/admin/db_maint.php', 'lead' => '/admin/db_maint_lead.php', 'deputy' => '/admin/db_maint_deputy.php'][$dbMaintMode] ?? null;
$isAllowed = [
    'admin'  => is_admin($user),
    'lead'   => is_admin_deputy_lead($user) && !is_admin($user),
    'deputy' => is_admin_deputy($user) && !is_admin_deputy_lead($user),
][$dbMaintMode] ?? false;
if ($selfPath === null || !$isAllowed) {
    error_page(403);
}
$pageTitle = ['admin' => 'DB の保守', 'lead' => 'DB の保守（補佐（開発担当））', 'deputy' => 'DB の保守（補佐）'][$dbMaintMode];
// 保守の表がまだ無い DB（この版を初めて上げた直後）は、「DB の形を新しくする」だけを出す（ライトプランでは、これが migrate.php の代わり）。
// 補佐の画面では、DB の形を新しくするのはシステム管理者に任せる
$isSupported = db_maint_is_supported();
if (!$isSupported && $dbMaintMode !== 'admin') {
    error_page(400, msg('DB の形がまだ古いままです。システム管理者が「DB の保守」で「DB の形を新しくする」を押してから使ってください。'));
}
$isMaintenance = maintenance_state() !== null;
$leadUserForApproval = $isSupported ? db_maint_lead_user() : null;
$leadApproval = $leadUserForApproval === null ? null : db_maint_active_approval((int) $leadUserForApproval['id']);
$errorTextList = [];
$migrateLogLineList = null;
$inspection = null;
$typedLabelText = '';
$typedPublicKeyText = '';

if (is_post()) {
    $action = post_str('action');
    $workActions = ['export', 'backup', 'migrate', 'import_check', 'import_apply', 'revert'];
    $keyActions = ['key_add', 'key_revoke'];
    $approvalActions = ['key_approve', 'approval_grant', 'approval_revoke'];
    $actionsByMode = [
        'admin'  => array_merge($workActions, $keyActions, $approvalActions),
        'lead'   => array_merge($workActions, $keyActions),
        'deputy' => $approvalActions,
    ];
    if (!in_array($action, $actionsByMode[$dbMaintMode], true)) {
        error_page(in_array($action, array_merge($workActions, $keyActions, $approvalActions), true) ? 403 : 400);
    }
    $reauthActions = ['key_add', 'key_revoke', 'migrate', 'import_apply', 'revert', 'key_approve', 'approval_grant', 'approval_revoke'];
    $maintenanceActions = ['export', 'migrate', 'import_check', 'import_apply', 'revert'];
    if (!$isSupported && $action !== 'migrate') {
        error_page(400, msg('先に「DB の形を新しくする」を押してください。'));
    }
    if (in_array($action, $maintenanceActions, true) && !$isMaintenance) {
        error_page(400, msg('この操作は、メンテナンス中にしてから行ってください（管理のトップの「メンテナンス中にする」）。'));
    }
    // 補佐（開発担当）の作業は、有効な保守の承認があるときだけ（K-091）
    if ($dbMaintMode === 'lead' && in_array($action, $workActions, true) && $leadApproval === null) {
        error_page(403, msg('保守の承認がありません。システム管理者か補佐に、保守の承認（14 日）を出してもらってください。'));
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
                    flash('success', $dbMaintMode === 'lead'
                        ? msg('鍵を登録しました（承認待ち）。見比べる文字 {fingerprint} を、チャットなど別の道でシステム管理者か補佐に伝え、承認してもらってください', ['fingerprint' => $registered['fingerprint']])
                        : msg('鍵を登録しました。端末の道具に出た文字と、この文字が同じかを見比べてください: {fingerprint}', ['fingerprint' => $registered['fingerprint']]));
                    rk_done($selfPath);
                }
            }
        } elseif ($action === 'key_revoke') {
            if (!db_maint_revoke_key($user, input_id('key_id', 'POST'))) {
                error_page(404);
            }
            flash('success', msg('鍵を取り消しました。この鍵では、これからの写しは開けず、取り込みもできません'));
            rk_done($selfPath);
        } elseif ($action === 'key_approve') {
            if (!db_maint_can_approve($user) || !db_maint_approve_key($user, input_id('key_id', 'POST'))) {
                error_page(404);
            }
            flash('success', msg('補佐（開発担当）の鍵を承認しました'));
            rk_done($selfPath);
        } elseif ($action === 'approval_grant') {
            $expiresAt = db_maint_can_approve($user) ? db_maint_grant_approval($user) : null;
            if ($expiresAt === null) {
                $errorTextList[] = msg('保守の承認を出せません（補佐（開発担当）がいないか、あなたは承認を出せません）');
            } else {
                flash('success', msg('補佐（開発担当）に保守の承認を出しました（{until} まで）', ['until' => display_datetime($expiresAt)]));
                rk_done($selfPath);
            }
        } elseif ($action === 'approval_revoke') {
            if (!db_maint_can_approve($user)) {
                error_page(403);
            }
            $revokedCount = db_maint_revoke_approval($user);
            flash($revokedCount > 0 ? 'success' : 'info', $revokedCount > 0 ? msg('保守の承認を取り消しました') : msg('取り消す保守の承認はありません'));
            rk_done($selfPath);
        } elseif ($action === 'export') {
            $exportCode = db_maint_create_export($user);
            if ($exportCode === null) {
                $errorTextList[] = msg('鍵が登録されていないので、写しを作れません。先に鍵を登録してください');
            } else {
                flash('success', msg('写し {code}.rkx を作りました。FTP で app/maintenance/ から落としてください', ['code' => $exportCode]));
                rk_done($selfPath);
            }
        } elseif ($action === 'backup') {
            $backupPath = backup_create();
            db_maint_event('backup', (int) $user['id'], 'サーバーに控え ' . basename($backupPath) . ' を作成');
            flash('success', msg('サーバーに控えを作りました（{name}）', ['name' => basename($backupPath)]));
            rk_done($selfPath);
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
                rk_done($selfPath);
            }
        } elseif ($action === 'revert') {
            $errorTextList = db_maint_revert($user);
            if (!$errorTextList) {
                flash('success', msg('取り込む前の DB に戻しました'));
                rk_done($selfPath);
            }
        }
    }
    if ($errorTextList) {
        rk_cancel();
    }
}

$emptyLists = ['keyRowList' => [], 'exportRowList' => [], 'exportFileList' => [], 'importFileList' => [], 'beforeImportList' => [], 'eventList' => [],
               'pendingKeyList' => [], 'approvalHistoryList' => [], 'leadUser' => null, 'leadApproval' => null, 'referenceInfo' => null];
if (!$isSupported && !db_maint_is_supported()) {
    render('admin_db_maint', array_merge($emptyLists, [
        'title' => $pageTitle, 'user' => $user, 'dbMaintMode' => $dbMaintMode, 'selfPath' => $selfPath, 'isMaintenance' => $isMaintenance,
        'errorTextList' => $errorTextList, 'isSupported' => false,
        'migrateLogLineList' => $migrateLogLineList, 'inspection' => null, 'inspectedFile' => '', 'typedLabelText' => '', 'typedPublicKeyText' => '',
    ]));
    exit;
}
$leadUser = db_maint_lead_user();
// 鍵の一覧: システム管理者はすべて、補佐（開発担当）は自分の鍵だけ、ふつうの補佐は補佐（開発担当）の鍵だけ
$keyRowList = db_all('SELECT k.*, u.login_id, u.is_admin AS owner_is_admin FROM db_maint_keys k JOIN users u ON u.id = k.user_id ORDER BY k.revoked_at IS NOT NULL, k.id DESC');
if ($dbMaintMode === 'lead') {
    $keyRowList = array_values(array_filter($keyRowList, static fn (array $keyRow): bool => (int) $keyRow['user_id'] === (int) $user['id']));
} elseif ($dbMaintMode === 'deputy') {
    $keyRowList = array_values(array_filter($keyRowList, static fn (array $keyRow): bool => (int) $keyRow['owner_is_admin'] === 0));
}
render('admin_db_maint', [
    'isSupported' => true,
    'title' => $pageTitle, 'user' => $user, 'dbMaintMode' => $dbMaintMode, 'selfPath' => $selfPath, 'isMaintenance' => $isMaintenance, 'errorTextList' => $errorTextList,
    'keyRowList' => $keyRowList, 'exportRowList' => db_all('SELECT * FROM db_maint_exports ORDER BY id DESC LIMIT 5'),
    'exportFileList' => array_map('basename', db_maint_export_files()), 'importFileList' => db_maint_import_files(),
    'beforeImportList' => array_map('basename', db_maint_before_import_backups()), 'eventList' => db_maint_recent_events(),
    'migrateLogLineList' => $migrateLogLineList, 'inspection' => $inspection, 'inspectedFile' => post_str('file'),
    'typedLabelText' => $typedLabelText, 'typedPublicKeyText' => $typedPublicKeyText,
    'pendingKeyList' => $dbMaintMode === 'lead' ? [] : db_maint_pending_keys(),
    'approvalHistoryList' => db_maint_approval_history(),
    'leadUser' => $leadUser,
    'leadApproval' => $leadUser === null ? null : db_maint_active_approval((int) $leadUser['id']),
    // DB の参考情報（数と大きさだけ。中身は出さない。補佐（開発担当）とシステム管理者。承認が無くても見られる。K-092）
    'referenceInfo' => $dbMaintMode === 'deputy' ? null : db_maint_reference_info(),
]);
