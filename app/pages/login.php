<?php

declare(strict_types=1);

page_start(['auth' => 'none']);
housekeeping_daily();

const LOGIN_MSG_FAIL = 'ログイン ID またはパスワードが違います';

if (($_SESSION['stage'] ?? '') === 'full' && session_user() !== null) {
    redirect('/index.php');
}

$next = $_POST['next'] ?? ($_GET['next'] ?? '/index.php');
if (!is_string($next) || !is_safe_local_path($next) || strpos($next, '/login.php') === 0) {
    $next = '/index.php';
}

$errors = [];
$loginId = '';

if (is_post()) {
    if (post_str('action') !== 'password') {
        error_page(400);
    }
    $loginId = auth_normalize_login_id(post_str('login_id'));
    $password = post_str('password', false);
    if ($loginId === '' || $password === '') {
        $errors[] = 'ログイン ID とパスワードを入れてください';
    } else {
        $user = auth_find_user($loginId);
        if ($user === null || (int) $user['is_active'] !== 1) {
            auth_dummy_verify($password);
            $errors[] = LOGIN_MSG_FAIL;
        } elseif (!password_verify($password, (string) $user['password_hash'])) {
            $errors[] = LOGIN_MSG_FAIL;
        } else {
            if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
                db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), (int) $user['id']]);
            }
            if (maintenance_blocks($user)) {
                redirect('/login.php');
            }
            session_login($user, 'full');
            redirect($next);
        }
    }
}

render('login', [
    'title'   => 'ログイン',
    'user'    => null,
    'errors'  => $errors,
    'loginId' => $loginId,
    'next'    => $next,
]);
