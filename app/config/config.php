<?php

declare(strict_types=1);

$appDir = dirname(__DIR__);

$config = [
    'db_path'   => $appDir . '/data/reports.sqlite',
    'log_dir'   => $appDir . '/logs',
    'base_path' => '/' . ($GLOBALS['APP_SITE_NAME'] ?? 'report-system'),
    'https'     => true,

    'session_keep_days'     => 30,
    'password_min_length'   => 10,

    'request_key_hours'     => 24,
    'trash_days'            => 30,

    'report_period_rule'    => 'previous',

    'verify_mode'           => false,
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $override = require $local;
    if (is_array($override)) {
        $config = array_merge($config, $override);
    }
    $verifyDatabasePath = getenv('MR_VERIFY_DB');
    if (is_string($verifyDatabasePath) && $verifyDatabasePath !== '' && ($config['allow_dev_seed'] ?? false) === true && ($config['https'] ?? true) === false) {
        $config['db_path'] = $verifyDatabasePath;
        $config['verify_mode'] = true;
    }
}

return $config;
