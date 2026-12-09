<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../bootstrap.php';

$opt = getopt('', ['login:', 'name:', 'reviewer', 'final']);
$login = auth_normalize_login_id((string) ($opt['login'] ?? ''));
$name = trim((string) ($opt['name'] ?? ''));
if (!auth_is_valid_login_id($login) || $name === '') {
    fwrite(STDERR, "使い方: php app/bin/create_user.php --login=<ID> --name=<表示名> [--reviewer|--final]\n");
    fwrite(STDERR, "ログイン ID は英小文字・数字・. _ - の 3〜32 文字（メールアドレスは不可）\n");
    exit(1);
}
if (isset($opt['final']) && db_val('SELECT 1 FROM department_reviewers WHERE department_id = ? AND is_final = 1', [main_department_id()]) !== null) {
    fwrite(STDERR, "課長はすでにいます。課長を代えるときは、組織・ユーザーの画面の「課長」で行ってください" . PHP_EOL);
    exit(1);
}
if (auth_find_user($login) !== null) {
    fwrite(STDERR, "同じログイン ID があります: {$login}\n");
    exit(1);
}

$temp = substr(str_replace(['+', '/', '='], ['a', 'b', ''], base64_encode(random_bytes(12))), 0, 12);

$id = tx(function () use ($opt, $login, $name, $temp) {
    $deptId = main_department_id();
    db_exec(
        'INSERT INTO users (password_hash, role_title, created_at, login_id, display_name, department_id, must_change_password, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, 1, ?)',
        [password_hash($temp, PASSWORD_DEFAULT), isset($opt['final']) ? '課長' : '一般', now(), $login, $name, $deptId, now()]
    );
    $id = (int) db()->lastInsertId();
    if (isset($opt['reviewer']) || isset($opt['final'])) {
        db_exec(
            'INSERT INTO department_reviewers (department_id, user_id, is_final) VALUES (?, ?, ?)',
            [(int) $deptId, $id, isset($opt['final']) ? 1 : 0]
        );
    }
    return $id;
});

echo "利用者を作りました: id={$id} login_id={$login}\n";
echo "仮のパスワード: {$temp}\n";
echo "（この表示は一度だけです。本人に伝えてください）\n";
