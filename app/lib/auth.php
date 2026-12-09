<?php

declare(strict_types=1);

function auth_normalize_login_id(string $id): string
{
    return strtolower(trim($id));
}

function auth_is_valid_login_id(string $id): bool
{
    return preg_match('/\A[a-z0-9][a-z0-9._-]{2,31}\z/', $id) === 1;
}

function auth_find_user(string $loginId): ?array
{
    if (!auth_is_valid_login_id($loginId)) {
        return null;
    }
    return db_one('SELECT * FROM users WHERE login_id = ?', [$loginId]);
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
        return 'パスワードは ' . (int) cfg('password_min_length') . ' 文字以上にしてください';
    }
    if (strlen($password) > 72) {
        return 'パスワードが長すぎます';
    }
    if (auth_normalize_login_id($password) === $loginId) {
        return 'ログイン ID と同じパスワードは使えません';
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

function housekeeping_daily(): void
{
    $today = date('Y-m-d');
    $last = db_val("SELECT value FROM app_state WHERE name = 'housekeeping'");
    if ($last === $today) {
        return;
    }
    db_exec("INSERT INTO app_state (name, value) VALUES ('housekeeping', ?) ON CONFLICT(name) DO UPDATE SET value = excluded.value", [$today]);
    $rkLimit = date('Y-m-d H:i:s', time() - 3600 * (int) cfg('request_key_hours'));
    db_exec('DELETE FROM request_keys WHERE created_at < ?', [$rkLimit]);
    try {
        foreach (retention_run() as $line) {
            app_log('Aufräumarbeiten: ' . $line);
        }
    } catch (Throwable $e) {
        app_log('FEHLER Aufräumarbeiten fehlgeschlagen: ' . $e->getMessage());
    }
}
