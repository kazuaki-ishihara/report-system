<?php

declare(strict_types=1);

$user = page_start(['allow' => ['must_change']]);
$uid = (int) $user['id'];

$errors = [];

$requireCurrentPassword = function (array $user) use (&$errors): bool {
    $pw = post_str('current_password', false);
    if (!password_verify($pw, (string) $user['password_hash'])) {
        $errors[] = msg('今のパスワードが違います');
        return false;
    }
    return true;
};

if (is_post()) {
    if (post_str('action') !== 'password_change') {
        error_page(400);
    }
    $mustChange = (int) $user['must_change_password'] === 1;
    if ($mustChange || $requireCurrentPassword($user)) {
        $new = post_str('new_password', false);
        $confirm = post_str('new_password_confirm', false);
        $pwError = auth_validate_new_password($new, (string) $user['login_id']);
        if ($pwError === null && password_verify($new, (string) $user['password_hash'])) {
            $pwError = msg('今と同じパスワードは使えません');
        }
        if ($pwError !== null) {
            $errors[] = $pwError;
        } elseif ($new !== $confirm) {
            $errors[] = msg('確認のパスワードが一致しません');
        } else {
            auth_set_password($uid, $new);
            session_login(db_one('SELECT * FROM users WHERE id = ?', [$uid]), 'full');
            flash('success', msg('パスワードを変更しました。ほかの端末はログアウトしました'));
            redirect('/index.php');
        }
    }
}

render('account', [
    'title'  => 'アカウント設定',
    'user'   => $user,
    'errors' => $errors,
]);
