<?php

declare(strict_types=1);

function auth_normalize_login_id(string $id): string
{
    return strtolower(trim($id));
}

function auth_is_valid_login_id(string $id): bool
{
    return preg_match(PATTERN_LOGIN_ID, $id) === 1;
}

function auth_find_user(string $loginId): ?array
{
    if (!auth_is_valid_login_id($loginId)) {
        return null;
    }
    return db_one('SELECT * FROM users WHERE login_id = ?', [$loginId]);
}

function setup_has_users_table(): bool
{
    return db_val("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'users'") !== null;
}

function setup_is_needed(): bool
{
    return !setup_has_users_table() || db_val('SELECT 1 FROM users LIMIT 1') === null;
}

function auth_dummy_verify(string $password): void
{
    static $dummy = null;
    if ($dummy === null) {
        $dummy = password_hash('dummy-password-for-timing', PASSWORD_DEFAULT);
    }
    password_verify($password, $dummy);
}

function auth_validate_new_password(string $password, string $loginId): ?string
{
    if (str_len($password) < (int) cfg('password_min_length')) {
        return msg('error.password_too_short', ['min' => (int) cfg('password_min_length')]);
    }
    if (strlen($password) > PASSWORD_HASH_MAX_BYTES) {
        return msg('error.password_too_long');
    }
    if (auth_normalize_login_id($password) === $loginId) {
        return msg('error.password_same_as_login');
    }
    return null;
}

function auth_set_password(int $userId, string $password): void
{
    db_exec(
        'UPDATE users SET password_hash = ?, password_changed_at = ?, must_change_password = 0,
         session_version = session_version + 1, updated_at = ? WHERE id = ?',
        [password_hash($password, PASSWORD_DEFAULT), now(), now(), $userId]
    );
}

function session_login(array $user, string $stage): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];
    $_SESSION['sv'] = (int) $user['session_version'];
    $_SESSION['stage'] = $stage;
}

function session_user(): ?array
{
    if (empty($_SESSION['uid'])) {
        return null;
    }
    $user = db_one('SELECT * FROM users WHERE id = ?', [(int) $_SESSION['uid']]);
    if ($user === null || (int) $user['is_active'] !== 1 || (int) $user['session_version'] !== (int) ($_SESSION['sv'] ?? -1)) {
        session_logout();
        session_boot();
        return null;
    }
    return $user;
}
