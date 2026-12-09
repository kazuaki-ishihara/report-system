<?php

declare(strict_types=1);

const APP_DIR = __DIR__;
const TIME_ZONE = 'Asia/Tokyo';
const TEXT_ENCODING = 'UTF-8';
const PROJECT_DIR = APP_DIR . '/..';
const PUBLIC_DIR = PROJECT_DIR . '/public';
const RESOURCES_DIR = APP_DIR . '/resources';
const CORE_DIR = APP_DIR . '/core';
const LIB_DIR = APP_DIR . '/lib';
const PAGES_DIR = APP_DIR . '/pages';
const VIEWS_DIR = APP_DIR . '/views';
const CONFIG_DIR = APP_DIR . '/config';
const CONFIG_FILE = CONFIG_DIR . '/config.php';
const CONFIG_LOCAL_FILE = CONFIG_DIR . '/config.local.php';
const DATABASE_FILE_DEFAULT = APP_DIR . '/data/reports.sqlite';
const LOG_DIR_DEFAULT = APP_DIR . '/logs';
const PHP_FILE_EXTENSION = '.php';
const VIEW_LAYOUT_FILE = VIEWS_DIR . '/layout.php';
const VIEW_ACCOUNT = 'account';
const VIEW_ADMIN_DB_MAINT = 'admin_db_maint';
const VIEW_ADMIN_FIELD_EDIT = 'admin_field_edit';
const VIEW_ADMIN_FIELD_PREVIEW = 'admin_field_preview';
const VIEW_ADMIN_FIELDS = 'admin_fields';
const VIEW_ADMIN_HOME = 'admin_home';
const VIEW_ADMIN_ORG = 'admin_org';
const VIEW_ADMIN_TRASH = 'admin_trash';
const VIEW_ADMIN_USER_EDIT = 'admin_user_edit';
const VIEW_COMMENT_LIST = 'comment_list';
const VIEW_COMMENT_TEMPLATES = 'comment_templates';
const VIEW_DEPARTMENT_MANAGE = 'department_manage';
const VIEW_ERROR = 'error';
const VIEW_EXPORT_INDEX = 'export_index';
const VIEW_EXPORT_PRINT = 'export_print';
const VIEW_HOME = 'home';
const VIEW_LOGIN = 'login';
const VIEW_REPORT_EDIT = 'report_edit';
const VIEW_REPORT_MINE = 'report_mine';
const VIEW_REPORT_VIEW = 'report_view';
const VIEW_SEARCH = 'search';
const VIEW_SETUP = 'setup';
const VIEW_STATUS_COMPARE = 'status_compare';
const VIEW_STATUS_INDEX = 'status_index';
const PAGE_FILE_ACCOUNT = PAGES_DIR . '/account.php';
const PAGE_FILE_ADMIN_DB_MAINT = PAGES_DIR . '/admin_db_maint.php';
const PAGE_FILE_ADMIN_FIELD_EDIT = PAGES_DIR . '/admin_field_edit.php';
const PAGE_FILE_ADMIN_FIELDS = PAGES_DIR . '/admin_fields.php';
const PAGE_FILE_ADMIN_HOME = PAGES_DIR . '/admin_home.php';
const PAGE_FILE_ADMIN_ORG = PAGES_DIR . '/admin_org.php';
const PAGE_FILE_ADMIN_TRASH = PAGES_DIR . '/admin_trash.php';
const PAGE_FILE_ADMIN_USER_EDIT = PAGES_DIR . '/admin_user_edit.php';
const PAGE_FILE_COMMENT_LIST = PAGES_DIR . '/comment_list.php';
const PAGE_FILE_COMMENT_TEMPLATES = PAGES_DIR . '/comment_templates.php';
const PAGE_FILE_DEPARTMENT_MANAGE = PAGES_DIR . '/department_manage.php';
const PAGE_FILE_EXPORT = PAGES_DIR . '/export.php';
const PAGE_FILE_HOME = PAGES_DIR . '/home.php';
const PAGE_FILE_LOGIN = PAGES_DIR . '/login.php';
const PAGE_FILE_LOGOUT = PAGES_DIR . '/logout.php';
const PAGE_FILE_MANUAL = PAGES_DIR . '/manual.php';
const PAGE_FILE_REPORT_ACT = PAGES_DIR . '/report_act.php';
const PAGE_FILE_REPORT_EDIT = PAGES_DIR . '/report_edit.php';
const PAGE_FILE_REPORT_MINE = PAGES_DIR . '/report_mine.php';
const PAGE_FILE_REPORT_PROXY_EDIT = PAGES_DIR . '/report_proxy_edit.php';
const PAGE_FILE_REPORT_SAVE = PAGES_DIR . '/report_save.php';
const PAGE_FILE_REPORT_VIEW = PAGES_DIR . '/report_view.php';
const PAGE_FILE_SEARCH = PAGES_DIR . '/search.php';
const PAGE_FILE_SETUP = PAGES_DIR . '/setup.php';
const PAGE_FILE_STATUS_COMPARE = PAGES_DIR . '/status_compare.php';
const PAGE_FILE_STATUS_INDEX = PAGES_DIR . '/status_index.php';
const BOOTSTRAP_FILES = [
    CORE_DIR . '/config.php',
    CORE_DIR . '/log.php',
    CORE_DIR . '/message.php',
    CORE_DIR . '/text.php',
    CORE_DIR . '/token.php',
    CORE_DIR . '/request.php',
    CORE_DIR . '/response.php',
    CORE_DIR . '/html.php',
    CORE_DIR . '/view.php',
    CORE_DIR . '/session.php',
    CORE_DIR . '/guard.php',
    CORE_DIR . '/db.php',
    CORE_DIR . '/order.php',
    LIB_DIR . '/schema.php',
    LIB_DIR . '/period.php',
    LIB_DIR . '/org.php',
    LIB_DIR . '/perm.php',
    LIB_DIR . '/auth.php',
    LIB_DIR . '/page.php',
    LIB_DIR . '/menu.php',
    LIB_DIR . '/role.php',
    LIB_DIR . '/field.php',
    LIB_DIR . '/report.php',
    LIB_DIR . '/report_ui.php',
    LIB_DIR . '/comment.php',
    LIB_DIR . '/comment_template.php',
    LIB_DIR . '/review.php',
    LIB_DIR . '/search.php',
    LIB_DIR . '/compare.php',
    LIB_DIR . '/export.php',
    LIB_DIR . '/housekeeping.php',
    LIB_DIR . '/maintenance.php',
    LIB_DIR . '/db_maint.php',
    LIB_DIR . '/manual.php',
];
const SITE_NAME_DEFAULT = 'report-system';
const SESSION_KEEP_DAYS_DEFAULT = 30;
const PASSWORD_MIN_LENGTH_DEFAULT = 10;
const REQUEST_KEY_HOURS_DEFAULT = 24;
const TRASH_DAYS_DEFAULT = 30;
const VERIFY_DATABASE_ENV_NAME = 'MR_VERIFY_DB';
const SEED_FIELDS_FILE = RESOURCES_DIR . '/seed_fields.tsv';
const SESSION_DIR_DEFAULT = APP_DIR . '/data/sessions';
const MANUAL_PUBLISHED_DIR = APP_DIR . '/manual';
const MANUAL_SOURCE_DIR = PROJECT_DIR . '/docs/manual';
const MANUAL_IMAGE_DIRECTORY_NAME = 'images';
const LOG_FILE_NAME = 'app.log';
const ASSET_STYLE_PATH = '/css/app.css';
const ASSET_SCRIPT_PATH = '/js/app.js';

const PATH_ACCOUNT = '/account.php';
const PATH_ADMIN_COMMENT_TEMPLATES = '/admin/comment_templates.php';
const PATH_ADMIN_DB_MAINT = '/admin/db_maint.php';
const PATH_ADMIN_DEPARTMENT = '/admin/department.php';
const PATH_ADMIN_FIELDS = '/admin/fields.php';
const PATH_ADMIN_FIELD_EDIT = '/admin/field_edit.php';
const PATH_ADMIN_INDEX = '/admin/index.php';
const PATH_ADMIN_ORG = '/admin/org.php';
const PATH_ADMIN_TRASH = '/admin/trash.php';
const PATH_ADMIN_USER_EDIT = '/admin/user_edit.php';
const PATH_EXPORT_INDEX = '/export/index.php';
const PATH_INDEX = '/index.php';
const PATH_LOGIN = '/login.php';
const PATH_LOGOUT = '/logout.php';
const PATH_MANUAL = '/manual.php';
const PATH_REPORTS_ACT = '/reports/act.php';
const PATH_REPORTS_COMMENTS = '/reports/comments.php';
const PATH_REPORTS_EDIT = '/reports/edit.php';
const PATH_REPORTS_MINE = '/reports/mine.php';
const PATH_REPORTS_PROXY_EDIT = '/reports/proxy_edit.php';
const PATH_REPORTS_SAVE = '/reports/save.php';
const PATH_REPORTS_SEARCH = '/reports/search.php';
const PATH_REPORTS_VIEW = '/reports/view.php';
const PATH_SETUP = '/setup.php';
const PATH_STATUS_COMPARE = '/status/compare.php';
const PATH_STATUS_INDEX = '/status/index.php';

const ROLE_GENERAL = 'general';
const ROLE_CHIEF = 'chief';
const ROLE_DEPUTY = 'deputy';
const ROLE_MANAGER = 'manager';
const ROLE_CONTRACT = 'contract';

const SPECIALIST_ENGINEER = 'engineer';
const SPECIALIST_SECTION_MANAGER = 'section_manager';

const FIELD_TYPE_SINGLE_TEXT = 'single_text';
const FIELD_TYPE_MULTI_TEXT = 'multi_text';

const FIELD_CONF_NORMAL = 'normal';
const FIELD_CONF_INTERNAL = 'internal';

const COMMENT_TYPE_REQUEST = 'request';
const COMMENT_TYPE_CONFIRM = 'confirm';
const COMMENT_TYPE_NOTE = 'note';

const MENU_GROUP_HOME = 'home';
const MENU_GROUP_REPORT = 'report';
const MENU_GROUP_REVIEW = 'review';
const MENU_GROUP_DEPARTMENT = 'department';
const MENU_GROUP_SYSTEM = 'system';
const MENU_GROUP_HELP = 'help';

const REPORT_STATUS_DRAFT = 'draft';
const REPORT_STATUS_SUBMITTED = 'submitted';
const REPORT_STATUS_CONFIRMED = 'confirmed';

const COMMENT_THREAD_OPEN = 'open';
const COMMENT_THREAD_ANSWERED = 'answered';
const COMMENT_THREAD_RESOLVED = 'resolved';

const REPORT_STATUS_LIST = [REPORT_STATUS_DRAFT, REPORT_STATUS_SUBMITTED, REPORT_STATUS_CONFIRMED];
const COMMENT_THREAD_STATUS_LIST = [COMMENT_THREAD_OPEN, COMMENT_THREAD_ANSWERED, COMMENT_THREAD_RESOLVED];

const HTTP_OK = 200;
const HTTP_SEE_OTHER = 303;
const HTTP_BAD_REQUEST = 400;
const HTTP_UNAUTHORIZED = 401;
const HTTP_FORBIDDEN = 403;
const HTTP_NOT_FOUND = 404;
const HTTP_CONFLICT = 409;
const HTTP_INTERNAL_SERVER_ERROR = 500;
const HTTP_SERVICE_UNAVAILABLE = 503;

const HSTS_MAX_AGE_SECONDS = 86400;

const TEXT_MASTER_FILES = [
    'screens'      => 'screens.tsv',
    'screen_items' => 'screen_items.tsv',
    'messages'     => 'messages.tsv',
];

const REPORT_KEEP_PAST_MONTHS = 3;

const ROLE_TITLE_LIST = [ROLE_GENERAL, ROLE_CHIEF, ROLE_DEPUTY, ROLE_MANAGER, ROLE_CONTRACT];
const LINE_REQUIRED_MEMBER_ROLE_TITLE_LIST = [ROLE_GENERAL, ROLE_CHIEF, ROLE_DEPUTY];
const LINE_REQUIRED_REVIEWER_ROLE_TITLE_LIST = [ROLE_GENERAL, ROLE_CHIEF, ROLE_DEPUTY];
const SPECIALIST_TITLE_LIST = [SPECIALIST_ENGINEER, SPECIALIST_SECTION_MANAGER];
const FINAL_ROLE_TITLE_LIST = [ROLE_MANAGER];

const REPORT_RANK_BY_ROLE_TITLE = [ROLE_GENERAL => 0, ROLE_CONTRACT => 0, ROLE_CHIEF => 1, ROLE_DEPUTY => 2, ROLE_MANAGER => 3];

const ADMIN_SECTION_PATH_BY_TEMPLATE = [
    VIEW_ADMIN_HOME          => PATH_ADMIN_INDEX,
    VIEW_ADMIN_FIELDS        => PATH_ADMIN_FIELDS,
    VIEW_ADMIN_FIELD_EDIT    => PATH_ADMIN_FIELDS,
    VIEW_ADMIN_FIELD_PREVIEW => PATH_ADMIN_FIELDS,
    VIEW_COMMENT_TEMPLATES   => PATH_ADMIN_COMMENT_TEMPLATES,
    VIEW_ADMIN_ORG           => PATH_ADMIN_ORG,
    VIEW_DEPARTMENT_MANAGE   => PATH_ADMIN_DEPARTMENT,
    VIEW_ADMIN_USER_EDIT     => PATH_ADMIN_ORG,
    VIEW_ADMIN_TRASH         => PATH_ADMIN_TRASH,
    VIEW_ADMIN_DB_MAINT      => PATH_ADMIN_DB_MAINT,
];
const MENU_ITEM_ACCOUNT = 'account';
const MENU_ITEM_ADMIN_HOME = 'admin_home';
const MENU_ITEM_COMMENT_TEMPLATES = 'comment_templates';
const MENU_ITEM_COMMENTS = 'comments';
const MENU_ITEM_DB_MAINT = 'db_maint';
const MENU_ITEM_DEPARTMENT = 'department';
const MENU_ITEM_EXPORT = 'export';
const MENU_ITEM_FIELDS = 'fields';
const MENU_ITEM_HOME = 'home';
const MENU_ITEM_MANUAL = 'manual';
const MENU_ITEM_MINE = 'mine';
const MENU_ITEM_ORG = 'org';
const MENU_ITEM_SEARCH = 'search';
const MENU_ITEM_STATUS = 'status';
const MENU_ITEM_TRASH = 'trash';
const MENU_GROUPS = [MENU_GROUP_HOME, MENU_GROUP_REPORT, MENU_GROUP_REVIEW, MENU_GROUP_DEPARTMENT, MENU_GROUP_SYSTEM, MENU_GROUP_HELP];
const MENU_CARD_PHRASE_BY_PATH = [
    PATH_REPORTS_MINE, PATH_REPORTS_COMMENTS, PATH_REPORTS_SEARCH, PATH_STATUS_INDEX, PATH_EXPORT_INDEX,
    PATH_ADMIN_DEPARTMENT, PATH_ADMIN_FIELDS, PATH_ADMIN_COMMENT_TEMPLATES, PATH_ADMIN_ORG, PATH_ADMIN_TRASH, PATH_ADMIN_DB_MAINT,
    PATH_MANUAL, PATH_ACCOUNT,
];
const ADMIN_MENU_GROUPS = [MENU_GROUP_DEPARTMENT, MENU_GROUP_SYSTEM];
const SCREEN_ID_COMMON = 'G00';
const SCREEN_ID_BY_TEMPLATE = [
    VIEW_LOGIN => 'G01', VIEW_HOME => 'G03', VIEW_REPORT_EDIT => 'G04', VIEW_REPORT_VIEW => 'G05', VIEW_REPORT_MINE => 'G06',
    VIEW_STATUS_INDEX => 'G08', VIEW_STATUS_COMPARE => 'G09', VIEW_EXPORT_INDEX => 'G10', VIEW_EXPORT_PRINT => 'G10',
    VIEW_ADMIN_FIELDS => 'G12', VIEW_ADMIN_FIELD_EDIT => 'G12', VIEW_ADMIN_FIELD_PREVIEW => 'G12',
    VIEW_ADMIN_ORG => 'G14', VIEW_ADMIN_USER_EDIT => 'G14', VIEW_ADMIN_TRASH => 'G15', VIEW_ACCOUNT => 'G16',
    VIEW_COMMENT_LIST => 'G18', VIEW_COMMENT_TEMPLATES => 'G19', VIEW_SEARCH => 'G20', VIEW_ADMIN_HOME => 'G21',
    VIEW_DEPARTMENT_MANAGE => 'G23', VIEW_ADMIN_DB_MAINT => 'G28', VIEW_ERROR => SCREEN_ID_COMMON,
];

const FIELD_TYPES = [
    FIELD_TYPE_SINGLE_TEXT => 'field_type.single_text',
    FIELD_TYPE_MULTI_TEXT  => 'field_type.multi_text',
];
const FIELD_CONF = [FIELD_CONF_NORMAL => 'field_conf.normal', FIELD_CONF_INTERNAL => 'field_conf.internal'];

const REPORT_COMMENT_MAX_LENGTH = 1000;
const REPORT_COMMENT_TYPE_LABELS = [COMMENT_TYPE_REQUEST => 'comment_type.request', COMMENT_TYPE_CONFIRM => 'comment_type.confirm', COMMENT_TYPE_NOTE => 'comment_type.note'];

const COMMENT_TEMPLATE_ROLE_TITLES = [ROLE_GENERAL, ROLE_CHIEF];
const COMMENT_TEMPLATE_MAX_COUNT = 30;
const COMMENT_TEMPLATE_MAX_LENGTH = 300;

const MAINTENANCE_MESSAGE_MAX_LENGTH = 100;
const MAINTENANCE_GRACE_SECONDS = 120;

const MANUAL_FILE_NAME = 'manual.html';

const PATTERN_REQUEST_KEY = '/\A[0-9a-f]{32}\z/';
const PATTERN_STORED_DATETIME = '/\A(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/';
const PATTERN_LINE_BREAK = '/\R/u';
const PATTERN_SPACE_BEFORE_DIGIT = '/ (?=\d)/u';
const PATTERN_PHRASE_BREAK = '/(?<=[\x{3001}\x{3002}\x{301C}\x{FF1A}\x{FF09}\x{300D}\x{3092}])(?![\x{3001}\x{3002}\x{FF0C}\x{FF0E}\x{FF09}\x{300D}])|(?<=: )|(?=[\x{FF08}\x{300C}])/u';
const PATTERN_POSITIVE_ID = '/\A[1-9][0-9]{0,9}\z/';
const PATTERN_UTF8 = '//u';
const PATTERN_MOBILE_USER_AGENT = '/iPhone|iPod|Android.*Mobile|Mobile Safari|Windows Phone/i';
const PATTERN_CONTROL_CHARACTER = '/[\x00-\x1F\x7F]/';
const PATTERN_ANY_CHARACTER = '/./us';
const PATTERN_LOGIN_ID = '/\A[a-z0-9][a-z0-9._-]{2,31}\z/';
const PATTERN_HALF_WIDTH_KATAKANA = '/\A[\x{FF61}-\x{FF9F}]\z/u';
const PATTERN_FULL_WIDTH_FORMULA_START = '/\A[\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]/u';
const PATTERN_EXPORT_CONTROL_CHARACTER = '/[\x00-\x08\x0B\x0C\x0E-\x1F]/';
const PATTERN_MAINTENANCE_GRACE_HEADER = '/\A\d{1,4}\z/';
const PATTERN_MANUAL_IMAGE_SOURCE = '/src="images\/([A-Za-z0-9_\-]+\.png)"/';
const PATTERN_PERIOD = '/\A\d{4}-(0[1-9]|1[0-2])\z/';
const PATTERN_FIELD_CODE = '/\A[a-z][a-z0-9_]{2,39}\z/';
const PATTERN_DIGITS = '/\A\d+\z/';
const PATTERN_ID_TEXT = '/\A\d{1,10}\z/';
const PATTERN_CLOSE_DAY = '/\A\d{1,2}\z/';
const PATTERN_FILE_NAME_UNSAFE = '/[^\p{L}\p{N}]+/u';
const PATTERN_MANUAL_IMAGE_NAME = '/\A[A-Za-z0-9_\-]{1,80}\.png\z/';
const PATTERN_COMPARE_CELL = '/\A(\d+):(\d+)\z/';
const PATTERN_HTML_ELEMENT = '/<%1$s>(.*?)<\/%1$s>/s';

const FORMAT_DATETIME = 'Y-m-d H:i:s';
const FORMAT_DATETIME_MINUTE = 'Y-m-d H:i';
const FORMAT_DATE = 'Y-m-d';
const FORMAT_PERIOD = 'Y-m';
const FORMAT_PERIOD_PARSE = '!Y-m';
const FORMAT_DATETIME_LOCAL = 'Y-m-d\\TH:i';
const FORMAT_DATETIME_LOCAL_PARSE = '!Y-m-d\\TH:i';
const FORMAT_TIME_MINUTE = 'H:i';
const FORMAT_FILE_STAMP = 'Ymd-Hi';
const FORMAT_YEAR = 'Y';
const FORMAT_MONTH_NUMBER = 'n';
const FORMAT_DAY_NUMBER = 'j';
const FORMAT_DAYS_IN_MONTH = 't';
const FORMAT_HOUR = 'H';
const FORMAT_MINUTE = 'i';
const FORMAT_SECOND = 's';

const SECONDS_PER_MINUTE = 60;
const SECONDS_PER_HOUR = 3600;
const SECONDS_PER_DAY = 86400;
const MICROSECONDS_VERIFY_PAUSE = 1500000;

const PRIVATE_DIRECTORY_MODE = 0700;
const CSRF_TOKEN_BYTES = 32;
const REQUEST_KEY_BYTES = 16;
const TEMP_PASSWORD_LENGTH = 12;
const TEMP_PASSWORD_ALPHABET = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
const PASSWORD_HASH_MAX_BYTES = 72;
const PASSWORD_INPUT_MAX_LENGTH = 200;
const LOGIN_ID_MAX_LENGTH = 32;
const DISPLAY_NAME_MAX_LENGTH = 20;
const DEPARTMENT_NAME_MAX_LENGTH = 40;
const TEAM_NAME_MAX_LENGTH = 40;
const CLOSE_DAY_MIN = 1;
const CLOSE_DAY_MAX = 31;
const CLOSE_SOON_DAYS = 3;

const DATE_TEXT_LENGTH = 10;
const PERIOD_YEAR_OFFSET = 0;
const PERIOD_YEAR_LENGTH = 4;
const PERIOD_MONTH_OFFSET = 5;
const TWO_DIGIT_LENGTH = 2;
const SORT_ORDER_STEP = 10;
const SEED_FIELD_COLUMN_COUNT = 7;

const FIELD_SINGLE_TEXT_DEFAULT_MAX_LENGTH = 200;
const FIELD_MULTI_TEXT_DEFAULT_MAX_LENGTH = 2000;
const FIELD_MAX_LENGTH_MIN = 1;
const FIELD_MAX_LENGTH_LIMIT = 10000;
const FIELD_LABEL_MAX_LENGTH = 60;
const FIELD_CODE_MAX_LENGTH = 40;
const FIELD_HELP_MAX_LENGTH = 300;
const FIELD_PLACEHOLDER_MAX_LENGTH = 100;
const HTML_PATTERN_FIELD_CODE = '[a-z][a-z0-9_]{2,39}';

const SEARCH_KEYWORD_MAX_LENGTH = 50;
const SEARCH_RESULT_LIMIT = 200;
const SEARCH_MATCHES_PER_REPORT = 5;
const SEARCH_SNIPPET_LEAD = 20;
const SEARCH_SNIPPET_LENGTH = 60;
const COMMENT_LIST_LIMIT = 200;
const COMMENT_SNIPPET_WIDTH = 80;
const COMMENT_TEMPLATE_OPTION_WIDTH = 60;
const COMMENT_TEMPLATE_EDIT_ROWS = 2;
const COMMENT_TEMPLATE_NEW_ROWS = 3;
const HISTORY_VALUE_WIDTH = 40;
const HOME_OPEN_COMMENT_LIMIT = 5;
const REPORT_MINE_PAGE_SIZE = 12;
const REPORT_COPY_SOURCE_LIMIT = 12;
const ADMIN_HOME_MIN_ITEMS = 2;
const MAINTENANCE_MAX_DAYS = 7;
const MAINTENANCE_DEFAULT_SECONDS = 3600;
const EXPORT_HEADER_FIXED_LINES = 3;

const ZIP_LOCAL_FILE_SIGNATURE = 0x04034b50;
const ZIP_CENTRAL_DIRECTORY_SIGNATURE = 0x02014b50;
const ZIP_END_SIGNATURE = 0x06054b50;
const ZIP_VERSION = 20;
const ZIP_FLAG_UTF8 = 0x0800;
const DOS_HOUR_SHIFT = 11;
const DOS_MINUTE_SHIFT = 5;
const DOS_SECOND_DIVISOR = 2;
const DOS_YEAR_BASE = 1980;
const DOS_YEAR_SHIFT = 9;
const DOS_MONTH_SHIFT = 5;
const TEXT_WIDTH_NARROW = 1;
const TEXT_WIDTH_WIDE = 2;
const XLSX_COLUMN_LETTER_COUNT = 26;
const XLSX_COLUMN_FIRST_LETTER_CODE = 65;
const XLSX_COLUMN_MIN_WIDTH = 6;
const XLSX_COLUMN_MAX_WIDTH = 255;
const XLSX_COLUMN_WIDTH_RATIO = 1.05;
const XLSX_COLUMN_PADDING = 2;
const XLSX_SHEET_NAME_MAX_LENGTH = 31;
const XLSX_STYLE_NORMAL = 0;
const XLSX_STYLE_TITLE = 1;
const XLSX_STYLE_HEADER = 2;
const XLSX_STYLE_BODY = 3;
const XLSX_FONT_COUNT = 3;
const XLSX_FONT_SIZE = 10;
const XLSX_FONT_HEADER = 2;
const XLSX_FILL_COUNT = 3;
const XLSX_FILL_HEADER = 2;
const XLSX_CELL_STYLE_COUNT = 4;
const XLSX_NUMBER_FORMAT_TEXT = 49;
const XLSX_PAPER_SIZE_A4 = 9;

const ACTION_ACTIVATE = 'activate';
const ACTION_ADD = 'add';
const ACTION_AUTOSAVE = 'autosave';
const ACTION_CHECK = 'check';
const ACTION_COMMENT = 'comment';
const ACTION_COMMENT_DELETE = 'comment_delete';
const ACTION_COMMENT_EDIT = 'comment_edit';
const ACTION_CONFIRM = 'confirm';
const ACTION_CREATE = 'create';
const ACTION_DEACTIVATE = 'deactivate';
const ACTION_DELETE = 'delete';
const ACTION_DEPT_SAVE = 'dept_save';
const ACTION_DRAFT = 'draft';
const ACTION_FINAL_SAVE = 'final_save';
const ACTION_LOGOUT_ALL = 'logout_all';
const ACTION_MAINTENANCE_END = 'maintenance_end';
const ACTION_MAINTENANCE_START = 'maintenance_start';
const ACTION_MEMBERS_SAVE = 'members_save';
const ACTION_MIGRATE = 'migrate';
const ACTION_MOVE_DOWN = 'move_down';
const ACTION_MOVE_UP = 'move_up';
const ACTION_PASSWORD = 'password';
const ACTION_PASSWORD_CHANGE = 'password_change';
const ACTION_REOPEN = 'reopen';
const ACTION_REPLY = 'reply';
const ACTION_RESOLVE = 'resolve';
const ACTION_RESTORE_COMMENT = 'restore_comment';
const ACTION_RESTORE_REPORT = 'restore_report';
const ACTION_SAVE = 'save';
const ACTION_SETTINGS_SAVE = 'settings_save';
const ACTION_SUBMIT = 'submit';
const ACTION_TEAM_ADD = 'team_add';
const ACTION_TEAM_UPDATE = 'team_update';
const ACTION_TEMP_PASSWORD = 'temp_password';
const ACTION_UNCHANGED = 'unchanged';
const ACTION_UNCONFIRM = 'unconfirm';
const ACTION_UPDATE = 'update';
const ACTION_WITHDRAW = 'withdraw';
const ACTION_LIST = [
    ACTION_ACTIVATE,
    ACTION_ADD,
    ACTION_AUTOSAVE,
    ACTION_CHECK,
    ACTION_COMMENT,
    ACTION_COMMENT_DELETE,
    ACTION_COMMENT_EDIT,
    ACTION_CONFIRM,
    ACTION_CREATE,
    ACTION_DEACTIVATE,
    ACTION_DELETE,
    ACTION_DEPT_SAVE,
    ACTION_DRAFT,
    ACTION_FINAL_SAVE,
    ACTION_LOGOUT_ALL,
    ACTION_MAINTENANCE_END,
    ACTION_MAINTENANCE_START,
    ACTION_MEMBERS_SAVE,
    ACTION_MIGRATE,
    ACTION_MOVE_DOWN,
    ACTION_MOVE_UP,
    ACTION_PASSWORD,
    ACTION_PASSWORD_CHANGE,
    ACTION_REOPEN,
    ACTION_REPLY,
    ACTION_RESOLVE,
    ACTION_RESTORE_COMMENT,
    ACTION_RESTORE_REPORT,
    ACTION_SAVE,
    ACTION_SETTINGS_SAVE,
    ACTION_SUBMIT,
    ACTION_TEAM_ADD,
    ACTION_TEAM_UPDATE,
    ACTION_TEMP_PASSWORD,
    ACTION_UNCHANGED,
    ACTION_UNCONFIRM,
    ACTION_UPDATE,
    ACTION_WITHDRAW,
];

const ORG_TAB_DEPARTMENT = 'department';
const ORG_TAB_USERS = 'users';
const ORG_TAB_LIST = [ORG_TAB_DEPARTMENT, ORG_TAB_USERS];
const USER_STATE_FILTER_ACTIVE = 'active';
const USER_STATE_FILTER_INACTIVE = 'inactive';
const COMMENT_TAB_SENT = 'sent';
const COMMENT_TAB_RECEIVED = 'received';
const COMMENT_TAB_LIST = [COMMENT_TAB_SENT, COMMENT_TAB_RECEIVED];
const COMMENT_FILTER_UNRESOLVED = 'unresolved';
const COMMENT_FILTER_OPEN = 'open';
const COMMENT_FILTER_ANSWERED = 'answered';
const COMMENT_FILTER_RESOLVED = 'resolved';
const SEARCH_SCOPE_DEPARTMENT = 'department';
const SEARCH_SCOPE_MINE = 'mine';
const EXPORT_FORMAT_PRINT = 'print';
const EXPORT_FORMAT_XLSX = 'xlsx';
const EXPORT_FORMAT_CSV = 'csv';
const EXPORT_FORMAT_LIST = [EXPORT_FORMAT_PRINT, EXPORT_FORMAT_XLSX, EXPORT_FORMAT_CSV];
const REQUEST_FORMAT_JSON = 'json';

const HEADER_CONTENT_TYPE_HTML = 'Content-Type: text/html; charset=' . TEXT_ENCODING;
const HEADER_CONTENT_TYPE_JSON = 'Content-Type: application/json; charset=' . TEXT_ENCODING;
const HEADER_CONTENT_TYPE_TEXT = 'Content-Type: text/plain; charset=' . TEXT_ENCODING;
const HEADER_CONTENT_TYPE_CSV = 'Content-Type: text/csv; charset=' . TEXT_ENCODING;
const HEADER_CONTENT_TYPE_XLSX = 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
const HEADER_CONTENT_TYPE_PNG = 'Content-Type: image/png';
const HEADER_CACHE_NO_STORE = 'Cache-Control: no-store';
const HEADER_LOCATION_PREFIX = 'Location: ';
const HEADER_CONTENT_LENGTH_PREFIX = 'Content-Length: ';
const HEADER_CONTENT_SECURITY_POLICY_PREFIX = 'Content-Security-Policy: ';
const HEADER_CONTENT_DISPOSITION_FORMAT = 'Content-Disposition: attachment; filename="export.%s"; filename*=' . TEXT_ENCODING . "''%s";
const HEADER_HSTS_PREFIX = 'Strict-Transport-Security: max-age=';
const SECURITY_HEADER_LINES = [
    HEADER_CACHE_NO_STORE,
    'Pragma: no-cache',
    'X-Frame-Options: DENY',
    'X-Content-Type-Options: nosniff',
    'Referrer-Policy: same-origin',
    "Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'",
];

const REQUEST_KEY_SCOPE_SEPARATOR = '.';
const REQUEST_KEY_SCOPE_ADMIN = 'admin';
const REQUEST_KEY_SCOPE_ADMIN_DB_MAINT = 'admin.db_maint';
const REQUEST_KEY_SCOPE_ADMIN_FIELDS = 'admin.fields';
const REQUEST_KEY_SCOPE_ADMIN_FIELD_SAVE = 'admin.field.save';
const REQUEST_KEY_SCOPE_ADMIN_ORG = 'admin.org';
const REQUEST_KEY_SCOPE_ADMIN_TRASH = 'admin.trash';
const REQUEST_KEY_SCOPE_ADMIN_USER = 'admin.user';
const REQUEST_KEY_SCOPE_COMMENT_TEMPLATE = 'comment_template';
const REQUEST_KEY_SCOPE_DEPARTMENT = 'department';
const REQUEST_KEY_SCOPE_REPORT = 'report';
const REQUEST_KEY_SCOPE_REPORT_ACT = 'report.act';

const ORDER_DIRECTION_UP = 'up';
const ORDER_DIRECTION_DOWN = 'down';

const JSON_REASON_ERROR = 'error';
const JSON_REASON_LOGIN = 'login';
const JSON_REASON_NOT_DRAFT = 'not_draft';
const JSON_REASON_INVALID = 'invalid';
const JSON_REASON_CONFLICT = 'conflict';

const HEALTH_OK_TEXT = 'ok';
const HEALTH_NG_TEXT = 'ng';
const SQLITE_DSN_PREFIX = 'sqlite:';
const REAUTH_ID_PREFIX_MIGRATE = 'migrate';

const HISTORY_MISSING_VALUE_TEXT = '?';
const SAPI_CLI = 'cli';
const HTTP_METHOD_GET = 'GET';
const HTTP_METHOD_POST = 'POST';
const URL_PATH_ROOT = '/';
const TEXT_SPACE = ' ';
const SESSION_SAVE_HANDLER_FILES = 'files';
const SESSION_STAGE_FULL = 'full';
const PAGE_AUTH_FULL = 'full';
const PAGE_AUTH_NONE = 'none';
const REQUEST_KEY_STATUS_DONE = 'done';
const TEXT_PROBLEM_CONTROL = 'control';
const TEXT_PROBLEM_TOO_LONG = 'too_long';
const VERIFY_PAUSE_REPORT_SAVE = 'report_save';
const USER_STATE_FILTER_ALL = 'all';
const STATUS_FILTER_ALL = 'all';
const STATUS_FILTER_UNCHECKED = 'unchecked';
const STATUS_FILTER_NOT_SUBMITTED = 'not_submitted';
const STATUS_FILTER_OPEN_COMMENTS = 'open_comments';
const STATUS_FILTER_LIST = [STATUS_FILTER_ALL, STATUS_FILTER_UNCHECKED, STATUS_FILTER_NOT_SUBMITTED, STATUS_FILTER_OPEN_COMMENTS];
const MY_CHECK_STATE_UNCHECKED = 'unchecked';
const MY_CHECK_STATE_UPDATED = 'updated';
const MY_CHECK_STATE_CHECKED = 'checked';

const FLASH_SUCCESS = 'success';
const FLASH_ERROR = 'error';
const FLASH_INFO = 'info';

const CLI_OPTION_LOGIN = 'login';
const CLI_OPTION_NAME = 'name';
const CLI_OPTION_REVIEWER = 'reviewer';
const CLI_OPTION_FINAL = 'final';
const CLI_OPTION_DB = 'db';
const CLI_OPTION_VALUE_SUFFIX = ':';

const FETCH_METHOD_POST = HTTP_METHOD_POST;
const FETCH_CREDENTIALS = 'same-origin';
const FETCH_ACCEPT_JSON = 'application/json';

const UI_SETTINGS = [
    'requestKeyBytes'      => REQUEST_KEY_BYTES,
    'autosaveIntervalMs'   => 60000,
    'submitResetMs'        => 30000,
    'fetchTimeoutMs'       => 30000,
    'tagPickerMaxItems'    => 50,
    'tabMinSections'       => 2,
    'httpForbidden'        => HTTP_FORBIDDEN,
    'hexRadix'             => 16,
    'hexByteDigits'        => 2,
    'actionAutosave'       => ACTION_AUTOSAVE,
    'reasonError'          => JSON_REASON_ERROR,
    'reasonLogin'          => JSON_REASON_LOGIN,
    'reasonNotDraft'       => JSON_REASON_NOT_DRAFT,
    'reasonConflict'       => JSON_REASON_CONFLICT,
    'fetchMethodPost'      => FETCH_METHOD_POST,
    'fetchCredentials'     => FETCH_CREDENTIALS,
    'fetchAcceptJson'      => FETCH_ACCEPT_JSON,
];
