<?php

declare(strict_types=1);

$user = page_start(['allow' => ['must_change']]);
$uid = (int) $user['id'];

$errors = [];

$requireCurrentPassword = function (array $user) use (&$errors): bool {
    $currentPassword = post_str('current_password', false);
    if (!password_verify($currentPassword, (string) $user['password_hash'])) {
        $errors[] = msg('error.current_password_wrong');
        return false;
    }
    return true;
};

if (is_post()) {
    post_action([ACTION_PASSWORD_CHANGE]);
    $mustChange = (int) $user['must_change_password'] === 1;
    if ($mustChange || $requireCurrentPassword($user)) {
        $new = post_str('new_password', false);
        $confirm = post_str('new_password_confirm', false);
        $pwError = auth_validate_new_password($new, (string) $user['login_id']);
        if ($pwError === null && password_verify($new, (string) $user['password_hash'])) {
            $pwError = msg('error.password_unchanged');
        }
        if ($pwError !== null) {
            $errors[] = $pwError;
        } elseif ($new !== $confirm) {
            $errors[] = msg('error.password_confirm_mismatch');
        } else {
            auth_set_password($uid, $new);
            session_login(db_one('SELECT * FROM users WHERE id = ?', [$uid]), SESSION_STAGE_FULL);
            flash(FLASH_SUCCESS, msg('info.password_changed'));
            redirect(PATH_INDEX);
        }
    }
}

render(VIEW_ACCOUNT, [
    'title'  => t('G16', 'title'),
    'user'   => $user,
    'errors' => $errors,
]);
