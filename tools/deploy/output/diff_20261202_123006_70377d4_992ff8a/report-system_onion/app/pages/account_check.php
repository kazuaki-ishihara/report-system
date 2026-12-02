<?php

declare(strict_types=1);

// ====================================================================
// G-16 §4.7 管理のアカウントの点検（ふだんのアカウントで開く。K-080）
// ホームの知らせ（ログイン・ひも付けの変更）への答えと、点検の依頼の画面。
// 「心当たりがない」は、管理のアカウントを一時凍結し、ほかの管理者と補佐（開発担当）に知らせる。
// ====================================================================

$user = page_start();
$uid = (int) $user['id'];
if (!admin_check_is_supported()) {
    error_page(404);
}

if (is_post()) {
    $action = post_str('action');
    if (!in_array($action, ['notice_ack', 'notice_report', 'check_ok', 'check_report'], true)) {
        error_page(400);
    }
    rk_begin('admin_check.' . $action, $uid);
    if ($action === 'notice_ack' || $action === 'notice_report') {
        $adminNotice = admin_check_find_notice($uid, input_id('notice_id', 'POST'));
        if ($adminNotice === null) {
            error_page(404);
        }
        if ($action === 'notice_ack') {
            admin_check_acknowledge((int) $adminNotice['id']);
            flash('success', msg('知らせを消しました'));
            rk_done('/index.php');
        }
        $adminUser = (array) db_one('SELECT * FROM users WHERE id = ?', [(int) $adminNotice['admin_user_id']]);
        $isLoginStopped = admin_check_report($user, $adminUser, admin_check_notice_text($adminNotice), function () use ($adminNotice): void {
            db_exec('UPDATE admin_account_notices SET reported_at = ? WHERE id = ?', [now(), (int) $adminNotice['id']]);
        });
    } else {
        $adminCheck = admin_check_find_pending($uid, input_id('check_id', 'POST'));
        if ($adminCheck === null) {
            error_page(404);
        }
        if ($action === 'check_ok') {
            admin_check_answer_ok($user, $adminCheck);
            flash('success', msg('点検の答えを送りました。ありがとうございました'));
            rk_done('/index.php');
        }
        $adminUser = (array) db_one('SELECT * FROM users WHERE id = ?', [(int) $adminCheck['admin_user_id']]);
        $isLoginStopped = admin_check_report($user, $adminUser, msg('点検の依頼（{date}）で、心当たりのないログインか操作があった', ['date' => display_datetime((string) $adminCheck['created_at'])]), function () use ($adminCheck): void {
            db_exec("UPDATE admin_account_checks SET status = 'reported', answered_at = ? WHERE id = ? AND status = 'pending'", [now(), (int) $adminCheck['id']]);
        });
    }
    flash('info', $isLoginStopped
        ? msg('管理のアカウントを一時凍結し、ほかのシステム管理者と補佐（開発担当）に知らせました。再初期化が済むまで、管理のアカウントではログインできません')
        : msg('管理のアカウントのコードと端末をすべて無効にし、ログインを切りました。ほかに管理者がいないため、ログインは止めていません。管理のアカウントでログインして、パスワードを変えてください'));
    rk_done('/index.php');
}

$adminCheck = admin_check_find_pending($uid, input_id('id'));
if ($adminCheck === null) {
    error_page(404, msg('この点検の依頼は、答え済みか、取り消されました。'));
}
$adminUser = (array) db_one('SELECT * FROM users WHERE id = ?', [(int) $adminCheck['admin_user_id']]);

render('account_check', [
    'title'      => '管理のアカウントの点検',
    'user'       => $user,
    'adminCheck' => $adminCheck,
    'adminUser'  => $adminUser,
    'summary'    => admin_check_summary($adminUser, (string) $adminCheck['since_at']),
]);
