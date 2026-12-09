<?php

declare(strict_types=1);

$config = [
    'db_path'   => DATABASE_FILE_DEFAULT,
    'log_dir'   => LOG_DIR_DEFAULT,
    'base_path' => '/' . ($GLOBALS['APP_SITE_NAME'] ?? SITE_NAME_DEFAULT),
    'https'     => true,

    'session_keep_days'     => SESSION_KEEP_DAYS_DEFAULT,
    'password_min_length'   => PASSWORD_MIN_LENGTH_DEFAULT,

    'request_key_hours'     => REQUEST_KEY_HOURS_DEFAULT,
    'trash_days'            => TRASH_DAYS_DEFAULT,

    'report_period_rule'    => REPORT_PERIOD_RULE_DEFAULT,

    'verify_mode'           => false,
];

if (is_file(CONFIG_LOCAL_FILE)) {
    $override = require CONFIG_LOCAL_FILE;
    if (is_array($override)) {
        $config = array_merge($config, $override);
    }
    $verifyDatabasePath = getenv(VERIFY_DATABASE_ENV_NAME);
    if (is_string($verifyDatabasePath) && $verifyDatabasePath !== '' && ($config['allow_dev_seed'] ?? false) === true && ($config['https'] ?? true) === false) {
        $config['db_path'] = $verifyDatabasePath;
        $config['verify_mode'] = true;
    }
}

return $config;
