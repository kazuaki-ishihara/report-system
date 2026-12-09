<?php

declare(strict_types=1);

require_once __DIR__ . '/constants.php';

$GLOBALS['APP_CONFIG'] = require CONFIG_FILE;

date_default_timezone_set(TIME_ZONE);
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding(TEXT_ENCODING);
}

foreach (BOOTSTRAP_FILES as $bootstrapFile) {
    require_once $bootstrapFile;
}

app_init_error_handling();
