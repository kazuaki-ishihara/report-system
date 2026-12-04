<?php

declare(strict_types=1);

// ====================================================================
// G-28 §11 アクセス中の利用者（K-093）。システム管理者と補佐の全員
//   最後の操作から 15 分以内の人（名前・課・役割・最後の操作・ログインした日時・端末の種類）
//   強制ログアウト: 理由・パスワード・2 段階認証のコードを入れて、その人のログインをすべて切る
// ====================================================================

$user = page_start();
if (!can_manage_system($user)) {
    error_page(403);
}
if (!active_session_is_supported()) {
    error_page(400, msg('DB の形がまだ古いままです。システム管理者が「DB の保守」で「DB の形を新しくする」を押してから使ってください。'));
}
$errorTextList = [];
$typedReasonText = '';
$targetUserId = 0;

if (is_post()) {
    if (post_str('action') !== 'force_logout') {
        error_page(400);
    }
    $targetUserId = input_id('user_id', 'POST');
    $targetUser = db_one('SELECT * FROM users WHERE id = ? AND is_active = 1', [$targetUserId]);
    if ($targetUser === null) {
        error_page(404);
    }
    if (!active_session_can_force_logout($user, $targetUser)) {
        error_page(403);
    }
    rk_begin('admin.sessions.force_logout', (int) $user['id']);
    $typedReasonText = trim(post_str('reason'));
    validate_text($typedReasonText, msg('理由'), FORCED_LOGOUT_REASON_MAX_LENGTH, true, $errorTextList);
    if (!$errorTextList) {
        $errorTextList = db_maint_reauth($user);
    }
    if (!$errorTextList) {
        $graceSeconds = forced_logout_grace_seconds();
        active_session_force_logout($user, $targetUser, $typedReasonText, $graceSeconds);
        flash('success', $graceSeconds > 0
            ? msg('{name} さんのログインを、1 分後に切ります（強制ログアウト）。それまでの間に、書いている報告を下書きに保存させます。本人のホームに知らせます', ['name' => (string) $targetUser['display_name']])
            : msg('{name} さんのログインを切りました（強制ログアウト）。本人のホームに知らせます', ['name' => (string) $targetUser['display_name']]));
        rk_done('/admin/sessions.php');
    }
    rk_cancel();
}

$sessionRowList = active_session_list();
foreach ($sessionRowList as $rowIndex => $sessionRow) {
    $sessionRowList[$rowIndex]['role_text'] = trim((string) $sessionRow['role_title'] . ' ' . system_role_label($sessionRow));
    $sessionRowList[$rowIndex]['can_force'] = active_session_can_force_logout($user, array_merge($sessionRow, ['id' => (int) $sessionRow['user_id']]));
}
render('admin_sessions', [
    'title' => 'アクセス中の利用者', 'user' => $user, 'sessionRowList' => $sessionRowList,
    'errorTextList' => $errorTextList, 'typedReasonText' => $typedReasonText, 'targetUserId' => $targetUserId,
]);
