<?php

declare(strict_types=1);

page_start(['auth' => PAGE_AUTH_NONE]);

if (!setup_has_users_table()) {
    tx(function (PDO $pdo) {
        return schema_ensure($pdo);
    });
}
if (!setup_is_needed()) {
    redirect(PATH_LOGIN);
}

$errors = [];
$loginId = '';
$displayName = '';

if (is_post()) {
    post_action([ACTION_CREATE]);
    $loginId = auth_normalize_login_id(post_str('login_id'));
    $displayName = post_str('display_name');
    $password = post_str('password', false);
    $passwordConfirm = post_str('password_confirm', false);
    if (strpos($loginId, '@') !== false) {
        $errors[] = msg('error.login_id_email');
    } elseif (!auth_is_valid_login_id($loginId)) {
        $errors[] = msg('error.login_id_rule');
    }
    validate_text($displayName, t('G02', 'display_name'), DISPLAY_NAME_MAX_LENGTH, true, $errors);
    $passwordError = auth_validate_new_password($password, $loginId);
    if ($passwordError !== null) {
        $errors[] = $passwordError;
    } elseif ($password !== $passwordConfirm) {
        $errors[] = msg('error.password_confirm_mismatch');
    }
    if ($errors === []) {
        $createdUserId = tx(function () use ($loginId, $displayName, $password) {
            if (db_val('SELECT 1 FROM users LIMIT 1') !== null) {
                return null;
            }
            $departmentId = main_department_id();
            db_exec(
                'INSERT INTO users (password_hash, role_title, created_at, login_id, display_name, department_id, must_change_password, password_changed_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?)',
                [password_hash($password, PASSWORD_DEFAULT), ROLE_MANAGER, now(), $loginId, $displayName, $departmentId, now(), now()]
            );
            $userId = (int) db()->lastInsertId();
            db_exec('INSERT INTO department_reviewers (department_id, user_id, is_final) VALUES (?, ?, 1)', [$departmentId, $userId]);
            field_seed_defaults();
            return $userId;
        });
        if ($createdUserId === null) {
            redirect(PATH_LOGIN);
        }
        app_log('INFO Erster Abteilungsleiter angelegt: ' . $loginId);
        session_login(auth_find_user($loginId));
        redirect(PATH_INDEX);
    }
}

render(VIEW_SETUP, [
    'title'       => t('G02', 'title'),
    'user'        => null,
    'errors'      => $errors,
    'loginId'     => $loginId,
    'displayName' => $displayName,
]);
