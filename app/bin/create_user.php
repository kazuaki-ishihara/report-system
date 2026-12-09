<?php

declare(strict_types=1);

require_once __DIR__ . '/../constants.php';

if (PHP_SAPI !== SAPI_CLI) {
    http_response_code(HTTP_NOT_FOUND);
    exit;
}
require __DIR__ . '/../bootstrap.php';

$opt = getopt('', [CLI_OPTION_LOGIN . CLI_OPTION_VALUE_SUFFIX, CLI_OPTION_NAME . CLI_OPTION_VALUE_SUFFIX, CLI_OPTION_REVIEWER, CLI_OPTION_FINAL]);
$login = auth_normalize_login_id((string) ($opt[CLI_OPTION_LOGIN] ?? ''));
$name = trim((string) ($opt[CLI_OPTION_NAME] ?? ''));
if (!auth_is_valid_login_id($login) || $name === '') {
    fwrite(STDERR, msg('cli.create_user_usage') . "\n");
    fwrite(STDERR, msg('cli.login_id_rule') . "\n");
    exit(1);
}
if (isset($opt[CLI_OPTION_FINAL]) && db_val('SELECT 1 FROM department_reviewers WHERE department_id = ? AND is_final = 1', [main_department_id()]) !== null) {
    fwrite(STDERR, msg('cli.final_exists') . PHP_EOL);
    exit(1);
}
if (auth_find_user($login) !== null) {
    fwrite(STDERR, msg('cli.login_id_taken', ['login' => $login]) . "\n");
    exit(1);
}

$temp = substr(str_replace(['+', '/', '='], ['a', 'b', ''], base64_encode(random_bytes(TEMP_PASSWORD_LENGTH))), 0, TEMP_PASSWORD_LENGTH);

$id = tx(function () use ($opt, $login, $name, $temp) {
    $deptId = main_department_id();
    db_exec(
        'INSERT INTO users (password_hash, role_title, created_at, login_id, display_name, department_id, must_change_password, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, 1, ?)',
        [password_hash($temp, PASSWORD_DEFAULT), isset($opt[CLI_OPTION_FINAL]) ? ROLE_MANAGER : ROLE_GENERAL, now(), $login, $name, $deptId, now()]
    );
    $id = (int) db()->lastInsertId();
    if (isset($opt[CLI_OPTION_REVIEWER]) || isset($opt[CLI_OPTION_FINAL])) {
        db_exec(
            'INSERT INTO department_reviewers (department_id, user_id, is_final) VALUES (?, ?, ?)',
            [(int) $deptId, $id, isset($opt[CLI_OPTION_FINAL]) ? 1 : 0]
        );
    }
    return $id;
});

echo msg('cli.user_created', ['id' => $id, 'login' => $login]) . "\n";
echo msg('cli.temp_password', ['password' => $temp]) . "\n";
echo msg('cli.temp_password_once') . "\n";
