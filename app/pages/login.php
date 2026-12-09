<?php

declare(strict_types=1);

page_start(['auth' => PAGE_AUTH_NONE]);
if (setup_is_needed()) {
    redirect(PATH_SETUP);
}
housekeeping_daily();

if (($_SESSION['stage'] ?? '') === SESSION_STAGE_FULL && session_user() !== null) {
    redirect(PATH_INDEX);
}

$next = $_POST['next'] ?? ($_GET['next'] ?? PATH_INDEX);
if (!is_string($next) || !is_safe_local_path($next) || strpos($next, PATH_LOGIN) === 0) {
    $next = PATH_INDEX;
}

$errors = [];
$loginId = '';

if (is_post()) {
    post_action([ACTION_PASSWORD]);
    $loginId = auth_normalize_login_id(post_str('login_id'));
    $password = post_str('password', false);
    if ($loginId === '' || $password === '') {
        $errors[] = msg('error.login_required');
    } else {
        $user = auth_find_user($loginId);
        if ($user === null || (int) $user['is_active'] !== 1) {
            auth_dummy_verify($password);
            $errors[] = msg('error.login_failed');
        } elseif (!password_verify($password, (string) $user['password_hash'])) {
            $errors[] = msg('error.login_failed');
        } else {
            if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
                db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), (int) $user['id']]);
            }
            if (maintenance_blocks($user)) {
                redirect(PATH_LOGIN);
            }
            session_login($user, SESSION_STAGE_FULL);
            redirect($next);
        }
    }
}

render(VIEW_LOGIN, [
    'title'   => t('G01', 'title'),
    'user'    => null,
    'errors'  => $errors,
    'loginId' => $loginId,
    'next'    => $next,
]);
