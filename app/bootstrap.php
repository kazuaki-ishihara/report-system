<?php

declare(strict_types=1);

define('APP_DIR', __DIR__);

$GLOBALS['APP_CONFIG'] = require APP_DIR . '/config/config.php';

date_default_timezone_set('Asia/Tokyo');
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}

require_once APP_DIR . '/lib/util.php';
require_once APP_DIR . '/lib/html.php';
require_once APP_DIR . '/lib/db.php';
require_once APP_DIR . '/lib/message.php';
require_once APP_DIR . '/lib/schema.php';
require_once APP_DIR . '/lib/csrf.php';
require_once APP_DIR . '/lib/request_key.php';
require_once APP_DIR . '/lib/auth.php';
require_once APP_DIR . '/lib/session.php';
require_once APP_DIR . '/lib/perm.php';
require_once APP_DIR . '/lib/report.php';
require_once APP_DIR . '/lib/admin.php';
require_once APP_DIR . '/lib/form.php';
require_once APP_DIR . '/lib/role.php';
require_once APP_DIR . '/lib/db_maint.php';
require_once APP_DIR . '/lib/search.php';
require_once APP_DIR . '/lib/export.php';
require_once APP_DIR . '/lib/retention.php';
require_once APP_DIR . '/lib/maintenance.php';
require_once APP_DIR . '/lib/screen_help.php';
require_once APP_DIR . '/lib/manual.php';

app_init_error_handling();
