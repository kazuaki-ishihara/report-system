<?php

declare(strict_types=1);

function db_maint_reauth(array $user): array
{
    $errorTextList = [];
    $user = db_one('SELECT * FROM users WHERE id = ?', [(int) $user['id']]) ?? $user;
    if (!password_verify(post_str('operator_password', false), (string) $user['password_hash'])) {
        $errorTextList[] = msg('error.password_wrong');
    }
    return $errorTextList;
}

function db_maint_migrate(): array
{
    $logLineList = tx(function (PDO $pdo): array {
        return schema_ensure($pdo);
    });
    return $logLineList;
}
