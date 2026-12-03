<?php

declare(strict_types=1);

// ====================================================================
// すべての入り口が最初に読む（詳細設計書 共通編 §3）
// PHP 7.4 で動く書き方にする（match、nullsafe、str_contains などは使わない）
// ====================================================================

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
require_once APP_DIR . '/lib/crypto.php';
require_once APP_DIR . '/lib/csrf.php';
require_once APP_DIR . '/lib/request_key.php';
require_once APP_DIR . '/lib/audit_log.php';
require_once APP_DIR . '/lib/totp.php';
require_once APP_DIR . '/lib/auth.php';
require_once APP_DIR . '/lib/session.php';
require_once APP_DIR . '/lib/perm.php';
require_once APP_DIR . '/lib/report.php';
require_once APP_DIR . '/lib/reminder.php';
require_once APP_DIR . '/lib/admin.php';
require_once APP_DIR . '/lib/form.php';
require_once APP_DIR . '/lib/survey.php';
require_once APP_DIR . '/lib/role.php';
require_once APP_DIR . '/lib/account_security.php';
require_once APP_DIR . '/lib/admin_check.php';
require_once APP_DIR . '/lib/conduct.php';
require_once APP_DIR . '/lib/conduct_alert.php';
require_once APP_DIR . '/lib/system_status.php';
require_once APP_DIR . '/lib/db_maint.php';
require_once APP_DIR . '/lib/search.php';
require_once APP_DIR . '/lib/org_csv.php';
require_once APP_DIR . '/lib/export.php';
require_once APP_DIR . '/lib/retention.php';
require_once APP_DIR . '/lib/support_request.php';
require_once APP_DIR . '/lib/active_session.php';
require_once APP_DIR . '/lib/user_theme.php';
require_once APP_DIR . '/lib/maintenance.php';
require_once APP_DIR . '/lib/backup.php';
require_once APP_DIR . '/lib/notice.php';
require_once APP_DIR . '/lib/faq_chat_log.php';
require_once APP_DIR . '/lib/faq_csv.php';
require_once APP_DIR . '/lib/expense.php';
require_once APP_DIR . '/lib/goal.php';
require_once APP_DIR . '/lib/tanka.php';

app_init_error_handling();
