<?php

declare(strict_types=1);

require_once __DIR__ . '/constants.php';

$GLOBALS['APP_CONFIG'] = require APP_DIR . '/config/config.php';

date_default_timezone_set('Asia/Tokyo');
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}

require_once APP_DIR . '/core/config.php';
require_once APP_DIR . '/core/log.php';
require_once APP_DIR . '/core/message.php';
require_once APP_DIR . '/core/text.php';
require_once APP_DIR . '/core/token.php';
require_once APP_DIR . '/core/request.php';
require_once APP_DIR . '/core/response.php';
require_once APP_DIR . '/core/html.php';
require_once APP_DIR . '/core/view.php';
require_once APP_DIR . '/core/session.php';
require_once APP_DIR . '/core/guard.php';
require_once APP_DIR . '/core/db.php';
require_once APP_DIR . '/core/order.php';
require_once APP_DIR . '/lib/schema.php';
require_once APP_DIR . '/lib/period.php';
require_once APP_DIR . '/lib/org.php';
require_once APP_DIR . '/lib/perm.php';
require_once APP_DIR . '/lib/auth.php';
require_once APP_DIR . '/lib/page.php';
require_once APP_DIR . '/lib/menu.php';
require_once APP_DIR . '/lib/role.php';
require_once APP_DIR . '/lib/field.php';
require_once APP_DIR . '/lib/report.php';
require_once APP_DIR . '/lib/report_ui.php';
require_once APP_DIR . '/lib/comment.php';
require_once APP_DIR . '/lib/comment_template.php';
require_once APP_DIR . '/lib/review.php';
require_once APP_DIR . '/lib/search.php';
require_once APP_DIR . '/lib/compare.php';
require_once APP_DIR . '/lib/export.php';
require_once APP_DIR . '/lib/housekeeping.php';
require_once APP_DIR . '/lib/maintenance.php';
require_once APP_DIR . '/lib/db_maint.php';
require_once APP_DIR . '/lib/manual.php';

app_init_error_handling();
