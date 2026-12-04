<?php

declare(strict_types=1);

// ====================================================================
// テーブルの作成（詳細設計書 DB 編 §3）
// 何度流しても同じ結果になる。既存の users には足りない列だけを足す。
// 画面からは呼ばない（app/bin/migrate.php から呼ぶ）。
// ====================================================================

/**
 * 案件がない人（社内待機・研修など）が選ぶ、予約の案件のコード。
 * schema_ensure() が 1 つだけ作り、いつも有効にする。課の指定はなく、どの課でも選べる。
 * 案件の管理の一覧・案件の一覧の CSV（案件台帳の道具）には出さず、管理者も編集・終了できない。
 */
const NO_PROJECT_CODE = '案件なし';
const NO_PROJECT_ALIAS = '社内待機・研修など';

function schema_ensure(PDO $pdo): array
{
    $log = [];

    // 既存の Web 版と同じ形の users（なければ作る）
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        role_title TEXT NOT NULL DEFAULT '一般'
            CHECK (role_title IN ('一般', '主任', '課長代理', '課長', '部長')),
        manager_id INTEGER,
        is_admin INTEGER NOT NULL DEFAULT 0 CHECK (is_admin IN (0, 1)),
        created_at TEXT NOT NULL,
        FOREIGN KEY (manager_id) REFERENCES users(id) ON DELETE SET NULL
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS departments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE,
        sort_order INTEGER NOT NULL DEFAULT 0,
        close_day INTEGER CHECK (close_day BETWEEN 1 AND 31),
        is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )");

    $userColumns = [
        'login_id'             => 'TEXT',
        'display_name'         => "TEXT NOT NULL DEFAULT ''",
        'department_id'        => 'INTEGER REFERENCES departments(id)',
        'totp_secret_enc'      => 'TEXT',
        'totp_enabled_at'      => 'TEXT',
        'totp_last_step'       => 'INTEGER',
        'session_version'      => 'INTEGER NOT NULL DEFAULT 1',
        'failed_count'         => 'INTEGER NOT NULL DEFAULT 0',
        'locked_until'         => 'TEXT',
        'password_changed_at'  => 'TEXT',
        'must_change_password' => 'INTEGER NOT NULL DEFAULT 0 CHECK (must_change_password IN (0, 1))',
        'is_active'            => 'INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1))',
        'updated_at'           => 'TEXT',
        'ui_theme'             => "TEXT NOT NULL DEFAULT 'auto'",   // 画面のテーマ（G-16。UI_THEMES のキー）
        'team_id'              => 'INTEGER REFERENCES department_teams(id)',   // 今のライン（「ラインごと」の課。G-14 §6.7）
        'is_admin_deputy'      => 'INTEGER NOT NULL DEFAULT 0 CHECK (is_admin_deputy IN (0, 1))',
        'is_executive'         => 'INTEGER NOT NULL DEFAULT 0 CHECK (is_executive IN (0, 1))',   // 部長以上: すべての全課共通の調査の結果（集計）を見られる（K-067）
        'frozen_at'            => 'TEXT',   // 一時凍結した日時（本人が「心当たりがない」と知らせた。K-075）
        'is_credential_reset'  => 'INTEGER NOT NULL DEFAULT 0 CHECK (is_credential_reset IN (0, 1))',   // 総入れ替えの途中（今のパスワードで変更し、2 段階認証を設定し直す。K-075）
        'was_admin_deputy_lead' => 'INTEGER NOT NULL DEFAULT 0 CHECK (was_admin_deputy_lead IN (0, 1))',   // 一度でも補佐（開発担当）になった（管理者だけではパスワード・2 段階認証を初期化できない。K-075）
        'specialist_title'     => "TEXT NOT NULL DEFAULT '' CHECK (specialist_title IN ('', '技師', '担当課長', '担当部長'))",   // 専門職（K-074）。表示する役職。ラインを管理しない
        'is_hr_manager'        => 'INTEGER NOT NULL DEFAULT 0 CHECK (is_hr_manager IN (0, 1))',   // 人財管理者: 全課共通の調査を作り、結果（集計）を見られる（K-071）
        'is_admin_deputy_lead' => 'INTEGER NOT NULL DEFAULT 0 CHECK (is_admin_deputy_lead IN (0, 1))',   // 補佐（開発担当）。補佐のうち 1 名。管理者・補佐の予備のコードも初期化できる（G-14 §6.9。K-059）
        'personal_user_id'     => 'INTEGER REFERENCES users(id)',   // 管理のアカウントの本人のふだんのアカウント（K-080。ログインの知らせと点検の依頼を出す先）
        'ui_custom_colors'     => "TEXT NOT NULL DEFAULT ''",   // 自分の色（G-16 §4.6。JSON: base・accent・background）   // システム管理者補佐（G-14 §6.9。最大 3 名）
    ];
    $existing = [];
    foreach ($pdo->query('PRAGMA table_info(users)')->fetchAll() as $col) {
        $existing[$col['name']] = true;
    }
    foreach ($userColumns as $name => $def) {
        if (!isset($existing[$name])) {
            $pdo->exec("ALTER TABLE users ADD COLUMN {$name} {$def}");
            $log[] = "users.{$name} を追加";
        }
    }
    $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS ux_users_login_id ON users (login_id)');

    $statements = [
        "CREATE TABLE IF NOT EXISTS user_backup_codes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id),
            code_hash TEXT NOT NULL,
            used_at TEXT,
            created_at TEXT NOT NULL
        )",
        // 予備のコードの確認・復旧コード・凍結・総入れ替え（K-075）
        "CREATE TABLE IF NOT EXISTS security_notices (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id),
            kind TEXT NOT NULL CHECK (kind IN ('codes_view', 'recovery_issue', 'recovery_used', 'reinit', 'mass_reset', 'codes_issue', 'admin_report')),
            actor_id INTEGER NOT NULL REFERENCES users(id),
            actor_name TEXT NOT NULL,
            actor_role TEXT NOT NULL,
            reason TEXT NOT NULL,
            reported_at TEXT,
            created_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_security_notices_user ON security_notices (user_id, created_at)",
        "CREATE TABLE IF NOT EXISTS user_recovery_codes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id),
            code_hash TEXT NOT NULL,
            notice_id INTEGER NOT NULL REFERENCES security_notices(id),
            expires_at TEXT NOT NULL,
            used_at TEXT,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS user_blocked_passwords (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id),
            password_hash TEXT NOT NULL,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS account_freezes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id),
            notice_id INTEGER NOT NULL REFERENCES security_notices(id),
            operator_id INTEGER NOT NULL REFERENCES users(id),
            is_login_stopped INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL,
            resolved_at TEXT,
            resolved_by INTEGER REFERENCES users(id)
        )",
        "CREATE TABLE IF NOT EXISTS mass_credential_resets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            request_id INTEGER NOT NULL REFERENCES mass_reset_requests(id),
            user_count INTEGER NOT NULL,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS lead_recovery_requests (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id),
            requester_id INTEGER NOT NULL REFERENCES users(id),
            requester_name TEXT NOT NULL,
            requester_role TEXT NOT NULL,
            reason TEXT NOT NULL,
            first_half_enc TEXT,
            status TEXT NOT NULL CHECK (status IN ('pending', 'approved', 'cancelled', 'expired')),
            approver_id INTEGER REFERENCES users(id),
            decided_at TEXT,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS mass_reset_requests (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            requester_id INTEGER NOT NULL REFERENCES users(id),
            requester_name TEXT NOT NULL,
            requester_role TEXT NOT NULL,
            reason TEXT NOT NULL,
            status TEXT NOT NULL CHECK (status IN ('pending', 'approved', 'cancelled', 'expired')),
            approver_id INTEGER REFERENCES users(id),
            decided_at TEXT,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS remembered_devices (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id),
            token_hash TEXT NOT NULL UNIQUE,
            label TEXT NOT NULL DEFAULT '',
            expires_at TEXT NOT NULL,
            last_used_at TEXT,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS login_throttle (
            throttle_key TEXT PRIMARY KEY,
            failures INTEGER NOT NULL DEFAULT 0,
            locked_until TEXT,
            updated_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS department_reviewers (
            department_id INTEGER NOT NULL REFERENCES departments(id),
            user_id INTEGER NOT NULL REFERENCES users(id),
            is_final INTEGER NOT NULL DEFAULT 0 CHECK (is_final IN (0, 1)),
            sort_order INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (department_id, user_id)
        )",
        "CREATE UNIQUE INDEX IF NOT EXISTS ux_department_final ON department_reviewers (department_id) WHERE is_final = 1",
        "CREATE TABLE IF NOT EXISTS department_admins (
            department_id INTEGER NOT NULL REFERENCES departments(id),
            user_id INTEGER NOT NULL REFERENCES users(id),
            PRIMARY KEY (department_id, user_id)
        )",
        "CREATE TABLE IF NOT EXISTS report_fields (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code TEXT NOT NULL UNIQUE,
            label TEXT NOT NULL,
            field_type TEXT NOT NULL CHECK (field_type IN (
                'single_text', 'multi_text', 'date', 'month', 'number',
                'select', 'radio', 'checkbox', 'multi_check', 'table', 'project')),
            department_id INTEGER REFERENCES departments(id),
            field_scope TEXT NOT NULL DEFAULT 'report' CHECK (field_scope IN ('report', 'project')),
            confidentiality TEXT NOT NULL DEFAULT 'normal' CHECK (confidentiality IN ('normal', 'internal', 'restricted')),
            sort_order INTEGER NOT NULL DEFAULT 0,
            is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
            is_required INTEGER NOT NULL DEFAULT 0 CHECK (is_required IN (0, 1)),
            help_text TEXT NOT NULL DEFAULT '',
            placeholder TEXT NOT NULL DEFAULT '',
            settings_json TEXT NOT NULL DEFAULT '{}',
            carry_over INTEGER NOT NULL DEFAULT 0 CHECK (carry_over IN (0, 1)),
            show_in_list INTEGER NOT NULL DEFAULT 0 CHECK (show_in_list IN (0, 1)),
            is_searchable INTEGER NOT NULL DEFAULT 0 CHECK (is_searchable IN (0, 1)),
            include_in_export INTEGER NOT NULL DEFAULT 1 CHECK (include_in_export IN (0, 1)),
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_report_fields_scope ON report_fields (department_id, field_scope, is_active, sort_order)",
        "CREATE TRIGGER IF NOT EXISTS tr_report_fields_no_delete BEFORE DELETE ON report_fields
         BEGIN SELECT RAISE(ABORT, 'report_fields cannot be deleted; deactivate the field instead'); END",
        "CREATE TABLE IF NOT EXISTS report_field_options (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            field_id INTEGER NOT NULL REFERENCES report_fields(id),
            code TEXT NOT NULL,
            label TEXT NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 0,
            is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
            UNIQUE (field_id, code)
        )",
        // 選択肢は、報告で使われていれば削除させない（無効にする）。使われていなければ削除できる（G-12）。
        // 暗号化した値（「限定」の項目）は中身で照合できないので、値が 1 つでもあれば使われているとみなす。
        // 以前の「いつでも削除させない」トリガーは置き換える
        "DROP TRIGGER IF EXISTS tr_report_field_options_no_delete",
        "CREATE TRIGGER IF NOT EXISTS tr_report_field_options_no_delete_used BEFORE DELETE ON report_field_options
         WHEN EXISTS (SELECT 1 FROM report_field_values v WHERE v.field_id = OLD.field_id
                        AND (v.is_encrypted = 1 OR v.value_text = OLD.code
                             OR (v.value_text LIKE '[%' AND instr(v.value_text, '\"' || OLD.code || '\"') > 0)))
         BEGIN SELECT RAISE(ABORT, 'report_field_options in use cannot be deleted; deactivate the option instead'); END",
        "CREATE TABLE IF NOT EXISTS warning_words (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            word TEXT NOT NULL UNIQUE,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS projects (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code TEXT NOT NULL UNIQUE,
            alias TEXT NOT NULL DEFAULT '',
            department_id INTEGER REFERENCES departments(id),
            is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
            ended_on TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS report_records (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id),
            department_id INTEGER REFERENCES departments(id),
            period TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'submitted', 'confirmed')),
            revision INTEGER NOT NULL DEFAULT 0,
            unchanged INTEGER NOT NULL DEFAULT 0 CHECK (unchanged IN (0, 1)),
            copied_from_id INTEGER REFERENCES report_records(id),
            submitted_at TEXT,
            confirmed_by INTEGER REFERENCES users(id),
            confirmed_at TEXT,
            is_legacy INTEGER NOT NULL DEFAULT 0 CHECK (is_legacy IN (0, 1)),
            legacy_report_id INTEGER,
            free_text_purged_at TEXT,
            deleted_at TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE UNIQUE INDEX IF NOT EXISTS ux_report_user_period ON report_records (user_id, period) WHERE is_legacy = 0 AND deleted_at IS NULL",
        "CREATE INDEX IF NOT EXISTS ix_report_dept_period ON report_records (department_id, period, status)",
        "CREATE TABLE IF NOT EXISTS report_record_fields (
            report_id INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
            field_id INTEGER NOT NULL REFERENCES report_fields(id),
            label TEXT NOT NULL,
            field_type TEXT NOT NULL,
            field_scope TEXT NOT NULL,
            confidentiality TEXT NOT NULL,
            sort_order INTEGER NOT NULL,
            is_required INTEGER NOT NULL,
            settings_json TEXT NOT NULL,
            options_json TEXT NOT NULL DEFAULT '[]',
            PRIMARY KEY (report_id, field_id)
        )",
        "CREATE TABLE IF NOT EXISTS report_projects (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            report_id INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
            project_id INTEGER NOT NULL REFERENCES projects(id),
            sort_order INTEGER NOT NULL DEFAULT 0,
            UNIQUE (report_id, project_id)
        )",
        "CREATE TABLE IF NOT EXISTS report_field_values (
            report_id INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
            field_id INTEGER NOT NULL REFERENCES report_fields(id),
            report_project_id INTEGER NOT NULL DEFAULT 0,
            value_text TEXT NOT NULL DEFAULT '',
            is_encrypted INTEGER NOT NULL DEFAULT 0 CHECK (is_encrypted IN (0, 1)),
            has_warning INTEGER NOT NULL DEFAULT 0 CHECK (has_warning IN (0, 1)),
            updated_at TEXT NOT NULL,
            PRIMARY KEY (report_id, field_id, report_project_id)
        )",
        "CREATE INDEX IF NOT EXISTS ix_rfv_field ON report_field_values (field_id, value_text)",
        "CREATE TABLE IF NOT EXISTS report_value_history (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            report_id INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
            field_id INTEGER NOT NULL REFERENCES report_fields(id),
            report_project_id INTEGER NOT NULL DEFAULT 0,
            revision INTEGER NOT NULL,
            old_value TEXT NOT NULL,
            new_value TEXT NOT NULL,
            is_encrypted INTEGER NOT NULL DEFAULT 0 CHECK (is_encrypted IN (0, 1)),
            user_id INTEGER NOT NULL REFERENCES users(id),
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS report_status_history (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            report_id INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
            from_status TEXT,
            to_status TEXT NOT NULL,
            user_id INTEGER NOT NULL REFERENCES users(id),
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS report_reviews (
            report_id INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
            user_id INTEGER NOT NULL REFERENCES users(id),
            checked_revision INTEGER NOT NULL,
            checked_at TEXT NOT NULL,
            PRIMARY KEY (report_id, user_id)
        )",
        "CREATE TABLE IF NOT EXISTS report_field_comments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            report_id INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
            field_id INTEGER REFERENCES report_fields(id),
            report_project_id INTEGER NOT NULL DEFAULT 0,
            user_id INTEGER NOT NULL REFERENCES users(id),
            parent_id INTEGER REFERENCES report_field_comments(id),
            comment_type TEXT NOT NULL DEFAULT 'note' CHECK (comment_type IN ('request', 'confirm', 'note')),
            thread_status TEXT CHECK (thread_status IN ('open', 'answered', 'resolved')),
            resolved_by INTEGER REFERENCES users(id),
            resolved_at TEXT,
            comment_enc TEXT NOT NULL,
            deleted_at TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_comments_report ON report_field_comments (report_id, field_id, report_project_id, created_at)",
        "CREATE INDEX IF NOT EXISTS ix_comments_open ON report_field_comments (thread_status) WHERE parent_id IS NULL",
        "CREATE TABLE IF NOT EXISTS adhoc_requests (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            department_id INTEGER REFERENCES departments(id),   -- NULL は全課共通の調査（システム管理者・補佐が作る。K-066）
            title TEXT NOT NULL,
            requester TEXT NOT NULL DEFAULT '',
            purpose TEXT NOT NULL DEFAULT '',
            result_visibility TEXT NOT NULL DEFAULT 'summary' CHECK (result_visibility IN ('summary', 'detail')),
            target_type TEXT NOT NULL DEFAULT 'all' CHECK (target_type IN ('all', 'users')),
            is_template INTEGER NOT NULL DEFAULT 0 CHECK (is_template IN (0, 1)),
            status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'open', 'closed')),
            due_at TEXT,
            created_by INTEGER NOT NULL REFERENCES users(id),
            opened_at TEXT,
            closed_at TEXT,
            deleted_at TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS adhoc_request_fields (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            request_id INTEGER NOT NULL REFERENCES adhoc_requests(id) ON DELETE CASCADE,
            source_field_id INTEGER REFERENCES report_fields(id),
            label TEXT NOT NULL,
            field_type TEXT NOT NULL,
            confidentiality TEXT NOT NULL DEFAULT 'internal',
            is_required INTEGER NOT NULL DEFAULT 0,
            help_text TEXT NOT NULL DEFAULT '',
            settings_json TEXT NOT NULL DEFAULT '{}',
            options_json TEXT NOT NULL DEFAULT '[]',
            sort_order INTEGER NOT NULL DEFAULT 0
        )",
        "CREATE TABLE IF NOT EXISTS adhoc_request_targets (
            request_id INTEGER NOT NULL REFERENCES adhoc_requests(id) ON DELETE CASCADE,
            user_id INTEGER NOT NULL REFERENCES users(id),
            PRIMARY KEY (request_id, user_id)
        )",
        // 全課共通の調査の結果を見られる人（依頼元の担当など。調査ごとに管理者・補佐が指定する。集計だけを見る。K-067）
        "CREATE TABLE IF NOT EXISTS adhoc_request_viewers (
            request_id INTEGER NOT NULL REFERENCES adhoc_requests(id) ON DELETE CASCADE,
            user_id INTEGER NOT NULL REFERENCES users(id),
            PRIMARY KEY (request_id, user_id)
        )",
        "CREATE TABLE IF NOT EXISTS adhoc_responses (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            request_id INTEGER NOT NULL REFERENCES adhoc_requests(id) ON DELETE CASCADE,
            user_id INTEGER NOT NULL REFERENCES users(id),
            submitted_at TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            UNIQUE (request_id, user_id)
        )",
        "CREATE TABLE IF NOT EXISTS adhoc_response_values (
            response_id INTEGER NOT NULL REFERENCES adhoc_responses(id) ON DELETE CASCADE,
            request_field_id INTEGER NOT NULL REFERENCES adhoc_request_fields(id) ON DELETE CASCADE,
            value_text TEXT NOT NULL DEFAULT '',
            is_encrypted INTEGER NOT NULL DEFAULT 0 CHECK (is_encrypted IN (0, 1)),
            has_warning INTEGER NOT NULL DEFAULT 0 CHECK (has_warning IN (0, 1)),
            PRIMARY KEY (response_id, request_field_id)
        )",
        "CREATE TABLE IF NOT EXISTS request_keys (
            request_key TEXT PRIMARY KEY,
            user_id INTEGER NOT NULL,
            action TEXT NOT NULL,
            status TEXT NOT NULL CHECK (status IN ('processing', 'done')),
            result_url TEXT,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS access_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER,
            action TEXT NOT NULL CHECK (action IN ('view', 'export', 'admin', 'auth')),
            target TEXT NOT NULL,
            ip_address TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_access_logs_created ON access_logs (created_at)",
        "CREATE INDEX IF NOT EXISTS ix_access_logs_target ON access_logs (target)",
        "CREATE TABLE IF NOT EXISTS department_teams (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            department_id INTEGER NOT NULL REFERENCES departments(id),
            line_no INTEGER,   -- 課の中の番号（1, 2, …。変えない。組織の CSV はこれで書く。空で足すとトリガーが次の番号を振る。K-097）
            name TEXT NOT NULL,   -- 表示名（例: 鈴木ライン。課長・管理者が変えられる。重なっても DB では止めない）
            sort_order INTEGER NOT NULL DEFAULT 0,
            is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS department_successions (
            predecessor_department_id INTEGER NOT NULL REFERENCES departments(id),
            successor_department_id INTEGER NOT NULL REFERENCES departments(id),
            created_by INTEGER REFERENCES users(id),
            created_at TEXT NOT NULL,
            PRIMARY KEY (predecessor_department_id, successor_department_id),
            CHECK (predecessor_department_id <> successor_department_id)
        )",
        "CREATE TABLE IF NOT EXISTS department_field_options (
            department_id INTEGER NOT NULL REFERENCES departments(id),
            field_id INTEGER NOT NULL REFERENCES report_fields(id),
            code TEXT NOT NULL,
            label TEXT NOT NULL DEFAULT '',
            is_added INTEGER NOT NULL DEFAULT 0 CHECK (is_added IN (0, 1)),
            is_hidden INTEGER NOT NULL DEFAULT 0 CHECK (is_hidden IN (0, 1)),
            sort_order INTEGER NOT NULL DEFAULT 0,
            updated_by INTEGER REFERENCES users(id),
            updated_at TEXT NOT NULL,
            PRIMARY KEY (department_id, field_id, code)
        )",
        "CREATE TABLE IF NOT EXISTS comment_templates (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            department_id INTEGER NOT NULL REFERENCES departments(id),
            body TEXT NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 0,
            updated_by INTEGER REFERENCES users(id),
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_comment_templates_dept ON comment_templates (department_id, sort_order)",
        "CREATE TABLE IF NOT EXISTS personal_comment_templates (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id),
            body TEXT NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_personal_comment_templates_user ON personal_comment_templates (user_id, sort_order)",
        "CREATE TABLE IF NOT EXISTS ui_messages (
            msg_key TEXT PRIMARY KEY,
            body TEXT NOT NULL,
            updated_by INTEGER REFERENCES users(id),
            updated_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS app_state (
            name TEXT PRIMARY KEY,
            value TEXT NOT NULL
        )",
        // 要望・依頼（G-22）。件名・本文は暗号化（title_enc・body_enc）
        "CREATE TABLE IF NOT EXISTS support_requests (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id),
            department_id INTEGER REFERENCES departments(id),
            kind TEXT NOT NULL CHECK (kind IN ('improvement', 'task', 'bug', 'question')),
            urgency TEXT NOT NULL DEFAULT 'normal' CHECK (urgency IN ('normal', 'urgent')),
            screen_code TEXT NOT NULL DEFAULT '',
            title_enc TEXT NOT NULL DEFAULT '',
            body_enc TEXT NOT NULL DEFAULT '',
            has_warning INTEGER NOT NULL DEFAULT 0 CHECK (has_warning IN (0, 1)),
            status TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'reviewing', 'in_progress', 'testing', 'release_waiting', 'released', 'done', 'declined', 'withdrawn')),
            source_path TEXT NOT NULL DEFAULT '',   -- 開いていた画面（同じサイトのパスと決まった問い合わせの項目だけ）
            client_text TEXT NOT NULL DEFAULT '',   -- 出したときの端末（PC／スマートフォン、ブラウザー・OS の名前）
            requester_seen_message_id INTEGER NOT NULL DEFAULT 0,   -- 出した人が最後に見たやり取りの番号（これより後の管理者側の返信が「回答あり」）
            last_activity_at TEXT NOT NULL,
            closed_at TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_support_requests_user ON support_requests (user_id, last_activity_at)",
        "CREATE INDEX IF NOT EXISTS ix_support_requests_status ON support_requests (status, last_activity_at)",
        "CREATE TABLE IF NOT EXISTS support_request_messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            request_id INTEGER NOT NULL REFERENCES support_requests(id),
            user_id INTEGER NOT NULL REFERENCES users(id),
            is_staff INTEGER NOT NULL DEFAULT 0 CHECK (is_staff IN (0, 1)),
            body_enc TEXT NOT NULL DEFAULT '',
            status_change TEXT CHECK (status_change IS NULL OR status_change IN ('open', 'reviewing', 'in_progress', 'testing', 'release_waiting', 'released', 'done', 'declined', 'withdrawn')),
            created_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_support_request_messages_request ON support_request_messages (request_id, id)",
        // 要望・依頼の返信の定型文（便利機能 B。管理者・補佐が使う）
        "CREATE TABLE IF NOT EXISTS support_reply_templates (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            kind TEXT NOT NULL DEFAULT '',   -- 要望の種類（improvement・task・bug・question。空はすべての種類）
            body TEXT NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 0,
            updated_by INTEGER REFERENCES users(id),
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        // 更新のお知らせ（便利機能 A。全員のホームに表示期間の間だけ出す）
        "CREATE TABLE IF NOT EXISTS update_notices (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            body TEXT NOT NULL DEFAULT '',
            show_from TEXT NOT NULL,
            show_until TEXT NOT NULL,
            source_request_id INTEGER REFERENCES support_requests(id),
            created_by INTEGER REFERENCES users(id),
            updated_by INTEGER REFERENCES users(id),
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_update_notices_show ON update_notices (show_from, show_until)",
        // よくある質問（便利機能 J。全員が見られる。管理者側が文を書く）
        "CREATE TABLE IF NOT EXISTS faq_entries (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            question TEXT NOT NULL,
            answer TEXT NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 0,
            source_request_id INTEGER REFERENCES support_requests(id),
            updated_by INTEGER REFERENCES users(id),
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        // よくある質問のチャットの記録（G-25 §2.7。質問の文は暗号化。1 年で消す）
        FAQ_CHAT_LOG_CREATE_SQL,
        FAQ_CHAT_LOG_INDEX_SQL,
        // 組織の改訂の予約（便利機能 G。予約した日に一括の CSV を反映する）
        "CREATE TABLE IF NOT EXISTS org_schedules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            apply_on TEXT NOT NULL,
            csv_text TEXT NOT NULL,
            change_count INTEGER NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'scheduled' CHECK (status IN ('scheduled', 'applied', 'failed', 'cancelled')),
            result_text TEXT NOT NULL DEFAULT '',
            created_by INTEGER REFERENCES users(id),
            created_at TEXT NOT NULL,
            finished_at TEXT
        )",
        "CREATE INDEX IF NOT EXISTS ix_org_schedules_status ON org_schedules (status, apply_on)",
        // 提出を促した記録（G-08 §6.3。課長・確認者が未提出の人に。画面の中で知らせる。1 年で消す）
        "CREATE TABLE IF NOT EXISTS report_reminders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            period TEXT NOT NULL,
            department_id INTEGER NOT NULL REFERENCES departments(id),
            user_id INTEGER NOT NULL REFERENCES users(id),
            sent_by INTEGER NOT NULL REFERENCES users(id),
            created_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_report_reminders_user ON report_reminders (user_id, period)",
        // 交通費の精算書（G-26。K-063）。見られるのは作った本人だけ。中身（提出日・明細・金額など）はまとめて暗号化して data_enc に入れる
        "CREATE TABLE IF NOT EXISTS expense_sheets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id),
            data_enc TEXT NOT NULL,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_expense_sheets_user ON expense_sheets (user_id, id)",
        // 目標管理（G-27。K-064）。見られるのは本人・その課の課長・課長代理（一般・主任の分）。中身・コメント・面談の記録は暗号化
        "CREATE TABLE IF NOT EXISTS goal_sheets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id),
            fiscal_year INTEGER NOT NULL,
            kind TEXT NOT NULL CHECK (kind IN ('general', 'leader', 'manager', 'sales', 'indirect')),
            data_enc TEXT NOT NULL,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            UNIQUE (user_id, fiscal_year)
        )",
        "CREATE TABLE IF NOT EXISTS goal_sheet_comments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            sheet_id INTEGER NOT NULL REFERENCES goal_sheets(id),
            user_id INTEGER NOT NULL REFERENCES users(id),
            parent_id INTEGER REFERENCES goal_sheet_comments(id),
            body_enc TEXT NOT NULL,
            created_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_goal_sheet_comments_sheet ON goal_sheet_comments (sheet_id, id)",
        "CREATE TABLE IF NOT EXISTS goal_sheet_meetings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            sheet_id INTEGER NOT NULL REFERENCES goal_sheets(id),
            held_on TEXT NOT NULL,
            note_enc TEXT NOT NULL,
            created_by INTEGER NOT NULL REFERENCES users(id),
            created_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_goal_sheet_meetings_sheet ON goal_sheet_meetings (sheet_id, held_on)",
        "CREATE TABLE IF NOT EXISTS goal_sheet_history (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            sheet_id INTEGER NOT NULL REFERENCES goal_sheets(id),
            user_id INTEGER NOT NULL REFERENCES users(id),
            action TEXT NOT NULL,
            created_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_goal_sheet_history_sheet ON goal_sheet_history (sheet_id, id)",
        // 管理のアカウントの点検（K-080）: ふだんのアカウントへの知らせ（ログイン・ひも付けの変更）と、点検の依頼
        "CREATE UNIQUE INDEX IF NOT EXISTS ux_users_personal_user ON users (personal_user_id) WHERE personal_user_id IS NOT NULL",
        "CREATE TABLE IF NOT EXISTS admin_account_notices (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            admin_user_id INTEGER NOT NULL REFERENCES users(id),
            personal_user_id INTEGER NOT NULL REFERENCES users(id),
            kind TEXT NOT NULL CHECK (kind IN ('login', 'link', 'unlink')),
            detail TEXT NOT NULL DEFAULT '',   -- ログイン: 端末（Windows の Chrome など）。ひも付け: 操作した人と理由
            acknowledged_at TEXT,
            reported_at TEXT,
            created_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_admin_account_notices_personal ON admin_account_notices (personal_user_id, id)",
        "CREATE INDEX IF NOT EXISTS ix_admin_account_notices_admin ON admin_account_notices (admin_user_id, id)",
        "CREATE TABLE IF NOT EXISTS admin_account_checks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            admin_user_id INTEGER NOT NULL REFERENCES users(id),
            personal_user_id INTEGER NOT NULL REFERENCES users(id),
            requester_id INTEGER REFERENCES users(id),   -- NULL はシステムが決まった間隔で出したもの
            requester_name TEXT NOT NULL,
            requester_role TEXT NOT NULL DEFAULT '',
            since_at TEXT NOT NULL,   -- 点検する期間の始まり（前の点検の依頼か、ひも付けた日）
            status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'ok', 'reported', 'cancelled')),
            answered_at TEXT,
            created_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_admin_account_checks_admin ON admin_account_checks (admin_user_id, id)",
        "CREATE INDEX IF NOT EXISTS ix_admin_account_checks_personal ON admin_account_checks (personal_user_id, status)",
        // 人から人への文の困った書き込み（K-083）: 直す前のコメントの文（証拠）と、止めた回数（人を出さない）
        "CREATE TABLE IF NOT EXISTS report_comment_history (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            comment_id INTEGER NOT NULL REFERENCES report_field_comments(id),
            report_id INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
            old_enc TEXT NOT NULL DEFAULT '',   -- 直す前の文（暗号化。付加データ cmthist:<報告>:<コメント>:<ID>）
            edited_by INTEGER NOT NULL REFERENCES users(id),
            edited_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_report_comment_history_comment ON report_comment_history (comment_id, id)",
        "CREATE TABLE IF NOT EXISTS conduct_block_counts (
            counted_on TEXT NOT NULL,
            place_code TEXT NOT NULL,   -- report_comment・report_body・goal_comment・goal_meeting・tanka_comment・support_request・survey
            category TEXT NOT NULL,     -- abuse・sarcasm・evaluation・sexual・family
            verdict TEXT NOT NULL CHECK (verdict IN ('block', 'gray', 'gray_sent')),
            count INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (counted_on, place_code, category, verdict)
        )",
        // ライトプラン（SSH なし）での DB の保守（K-084。G-28 §10）: システム管理者の端末の鍵・写し・行ったこと
        "CREATE TABLE IF NOT EXISTS db_maint_keys (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id),   -- 持ち主（システム管理者）
            label TEXT NOT NULL DEFAULT '',                  -- 端末の名前
            key_id TEXT NOT NULL UNIQUE,                     -- 公開鍵 2 つの SHA-256 の頭 8 バイト（見比べる文字のもと）
            enc_pub TEXT NOT NULL,                           -- 暗号化用の公開鍵（RSA-3072。PEM）
            sign_pub TEXT NOT NULL,                          -- 署名用の公開鍵（RSA-3072。PEM）
            created_at TEXT NOT NULL,
            revoked_at TEXT
        )",
        // アクセス中の利用者（G-28 §11。K-093）。ログインごとに 1 行。セッションの ID は残さず、ハッシュを鍵にする。1 日より古いものは片付ける
        "CREATE TABLE IF NOT EXISTS active_sessions (
            session_key TEXT PRIMARY KEY,                  -- セッションの ID の SHA-256
            user_id INTEGER NOT NULL REFERENCES users(id),
            login_at TEXT NOT NULL,                        -- ログインした日時
            last_seen_at TEXT NOT NULL,                    -- 最後の操作（1 分に 1 回だけ書く）
            client_text TEXT NOT NULL DEFAULT ''           -- 端末の種類（PC／スマートフォンと、ブラウザー・OS の名前。版は残さない）
        )",
        "CREATE INDEX IF NOT EXISTS ix_active_sessions_seen ON active_sessions (last_seen_at)",
        // 強制ログアウトの記録（K-093。本人のホームに 7 日知らせる）
        "CREATE TABLE IF NOT EXISTS forced_logouts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id),   -- ログインを切られた人
            actor_id INTEGER NOT NULL REFERENCES users(id),  -- 切った人
            actor_name TEXT NOT NULL,
            actor_role TEXT NOT NULL,
            reason TEXT NOT NULL,
            created_at TEXT NOT NULL,
            logout_at TEXT NOT NULL,                         -- 切る時刻（押してから 1 分後。K-095）
            applied_at TEXT                                  -- 切った時刻（その人の次の操作で当てる）
        )",
        "CREATE INDEX IF NOT EXISTS ix_forced_logouts_user ON forced_logouts (user_id, applied_at)",
        // 補佐（開発担当）の保守の承認（K-079 の第 2 段・K-091）。システム管理者か、ふつうの補佐が出す。14 日。いつでも取り消せる
        "CREATE TABLE IF NOT EXISTS db_maint_approvals (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            lead_user_id INTEGER NOT NULL REFERENCES users(id),   -- 承認を受けた補佐（開発担当）
            approved_by INTEGER NOT NULL REFERENCES users(id),    -- 承認した人（システム管理者・ふつうの補佐）
            approved_at TEXT NOT NULL,
            expires_at TEXT NOT NULL,                             -- 承認の期限（出した日時から 14 日）
            revoked_at TEXT,                                      -- 取り消した日時
            revoked_by INTEGER REFERENCES users(id)
        )",
        "CREATE TABLE IF NOT EXISTS db_maint_exports (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            export_code TEXT NOT NULL UNIQUE,                -- 写しの番号（ファイル名）
            created_by INTEGER NOT NULL REFERENCES users(id),
            key_ids TEXT NOT NULL DEFAULT '',                -- 読める鍵（key_id をカンマで）
            fingerprint_json TEXT NOT NULL DEFAULT '{}',     -- 表ごとの印（取り込むときに、写しのあとでサーバーの DB が変わっていないかを見る）
            created_at TEXT NOT NULL,
            imported_at TEXT                                 -- この写しから取り込んだ日時（2 回は取り込まない）
        )",
        "CREATE TABLE IF NOT EXISTS db_maint_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            kind TEXT NOT NULL CHECK (kind IN ('key_add', 'key_revoke', 'export', 'migrate', 'backup', 'import', 'revert', 'key_approve', 'approval_grant', 'approval_revoke')),
            user_id INTEGER REFERENCES users(id),
            detail TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        )",
        // エラーの記録（K-079 の第 1 段。お問い合わせ番号。90 日で消す）
        "CREATE TABLE IF NOT EXISTS error_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            inquiry_code TEXT NOT NULL UNIQUE,     -- お問い合わせ番号（E-MMDD-XXXX）
            kind TEXT NOT NULL CHECK (kind IN ('exception', 'fatal')),
            request_method TEXT NOT NULL DEFAULT '',
            request_path TEXT NOT NULL DEFAULT '',  -- 画面の場所（? のあとは残さない）
            user_id INTEGER,                        -- ログインしていた人（外部キーにしない: 消えた人の記録も残す）
            error_class TEXT NOT NULL DEFAULT '',
            error_message TEXT NOT NULL DEFAULT '',
            location TEXT NOT NULL DEFAULT '',      -- app/ からの場所と行
            trace_text TEXT NOT NULL DEFAULT '',    -- 呼び出しの経路（関数の名前と場所だけ。引数は入れない）
            php_version TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_error_events_created ON error_events (created_at)",
        // 困った書き込みの知らせ（K-083 の第 2 段）と、補佐たちの判定
        "CREATE TABLE IF NOT EXISTS conduct_alerts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            source_kind TEXT NOT NULL CHECK (source_kind IN ('report_comment', 'report_body')),
            report_id INTEGER NOT NULL REFERENCES report_records(id),
            comment_id INTEGER REFERENCES report_field_comments(id),
            department_id INTEGER REFERENCES departments(id),
            reason TEXT NOT NULL CHECK (reason IN ('recipient', 'gray', 'complaint', 'distress')),
            reporter_id INTEGER REFERENCES users(id),        -- 知らせた人（受け取った本人）。システムが作った知らせは NULL
            subject_user_id INTEGER NOT NULL REFERENCES users(id),   -- 書いた人
            counterpart_user_id INTEGER REFERENCES users(id),        -- 受け取った人
            head_user_id INTEGER REFERENCES users(id),       -- 知らせを作ったときの課の部長
            stage TEXT NOT NULL CHECK (stage IN ('head', 'hr')),   -- 今の受け取る段（部長・人財管理者）
            escalation_reason TEXT,   -- no_head・party・vote・days
            escalated_at TEXT,
            vote_due_at TEXT,         -- 補佐たちの判定の期限（recipient・gray だけ）
            status TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'handled')),
            handled_by INTEGER REFERENCES users(id),
            handled_at TEXT,
            created_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_conduct_alerts_status ON conduct_alerts (status, stage)",
        "CREATE TABLE IF NOT EXISTS conduct_votes (
            alert_id INTEGER NOT NULL REFERENCES conduct_alerts(id),
            voter_id INTEGER NOT NULL REFERENCES users(id),
            vote TEXT NOT NULL CHECK (vote IN ('allow', 'out')),
            voted_at TEXT NOT NULL,
            PRIMARY KEY (alert_id, voter_id)
        )",
        // 業務の振り返り（G-29。単価改定申請書の材料。dev_ono_check8_3_tanka だけの試作）: 項目マスタ・振り返り・コメント・更新の履歴
        "CREATE TABLE IF NOT EXISTS tanka_fields (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            department_id INTEGER REFERENCES departments(id),   -- NULL は共通項目
            code TEXT NOT NULL,
            label TEXT NOT NULL,
            field_type TEXT NOT NULL CHECK (field_type IN ('text', 'textarea', 'number', 'month', 'date')),
            template_cell TEXT NOT NULL DEFAULT '',   -- 様式の欄の位置（A2 など）。空は足した項目（様式の下の「追加の項目」）
            is_input INTEGER NOT NULL DEFAULT 1 CHECK (is_input IN (0, 1)),       -- 入力する（しないなら画面に出さず、保存のときに値を消す）
            is_required INTEGER NOT NULL DEFAULT 0 CHECK (is_required IN (0, 1)), -- 必須（提出のときだけ見る）
            is_carry INTEGER NOT NULL DEFAULT 0 CHECK (is_carry IN (0, 1)),       -- 前回から写せる
            placeholder TEXT NOT NULL DEFAULT '',
            help_text TEXT NOT NULL DEFAULT '',
            max_length INTEGER NOT NULL DEFAULT 0,
            sort_order INTEGER NOT NULL DEFAULT 0,
            is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE UNIQUE INDEX IF NOT EXISTS ux_tanka_fields_code ON tanka_fields (IFNULL(department_id, 0), code)",
        "CREATE TABLE IF NOT EXISTS tanka_sheets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id),
            department_id INTEGER REFERENCES departments(id),   -- 作ったときの課
            status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'submitted')),
            data_enc TEXT NOT NULL,   -- 値の JSON（項目のコード => 値）を暗号化。付加データ tanka_sheets:<ID>
            submitted_at TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_tanka_sheets_user ON tanka_sheets (user_id, created_at)",
        "CREATE TABLE IF NOT EXISTS tanka_sheet_comments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            sheet_id INTEGER NOT NULL REFERENCES tanka_sheets(id),
            user_id INTEGER NOT NULL REFERENCES users(id),
            parent_id INTEGER REFERENCES tanka_sheet_comments(id),
            body_enc TEXT NOT NULL,   -- 付加データ tanka_sheet_comments:<申請書 ID>
            created_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_tanka_sheet_comments_sheet ON tanka_sheet_comments (sheet_id, id)",
        "CREATE TABLE IF NOT EXISTS tanka_sheet_history (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            sheet_id INTEGER NOT NULL REFERENCES tanka_sheets(id),
            user_id INTEGER NOT NULL REFERENCES users(id),
            action TEXT NOT NULL,
            created_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_tanka_sheet_history_sheet ON tanka_sheet_history (sheet_id, id)",
    ];
    foreach ($statements as $sql) {
        $pdo->exec($sql);
    }

    // あとから足した列（既存の DB には ALTER TABLE で足す）
    $addedColumnsByTable = [
        'departments'         => [
            'review_scope' => "TEXT NOT NULL DEFAULT 'department' CHECK (review_scope IN ('department', 'team'))",   // 管理の仕方（G-14 §6.7）
            'head_user_id' => 'INTEGER REFERENCES users(id)',   // この課の部長（困った書き込みの知らせの 1 段目。K-083。空なら人財管理者へ）
        ],
        'department_reviewers' => [
            'team_id'    => 'INTEGER REFERENCES department_teams(id)',   // 担当のライン（NULL なら課全体）
            'does_check' => 'INTEGER NOT NULL DEFAULT 1 CHECK (does_check IN (0, 1))',   // チェックするか（K-039。課長は常に 1。課長が「課の管理」で決める）
        ],
        'access_logs'         => ['acted_as_deputy' => 'INTEGER NOT NULL DEFAULT 0 CHECK (acted_as_deputy IN (0, 1))'],   // 補佐としての操作（G-15）
        'support_requests'    => [
            'plan_text'      => "TEXT NOT NULL DEFAULT ''",   // 対応の予定（便利機能 D。例: 2026年12月にリリース予定）
            'merged_into_id' => 'INTEGER REFERENCES support_requests(id)',   // まとめた先（便利機能 C。重複の要望）
            'inquiry_code'   => "TEXT NOT NULL DEFAULT ''",   // エラーの画面のお問い合わせ番号（K-079 の第 1 段。任意）
            'origin_user_id' => 'INTEGER REFERENCES users(id)',   // もとの依頼者（補佐（開発担当）が一般職などから受けて起票したとき。K-088。任意）
        ],
        'support_reply_templates' => ['kind' => "TEXT NOT NULL DEFAULT ''"],   // 要望の種類（便利機能 B。K-047。空はすべての種類）
        'db_maint_keys'       => [
            'approved_at' => 'TEXT',   // 鍵の承認の日時（補佐（開発担当）の鍵は、承認するまで使えない。システム管理者の鍵は承認なしで使える。K-091）
            'approved_by' => 'INTEGER REFERENCES users(id)',
        ],
        'faq_entries'         => ['category' => "TEXT NOT NULL DEFAULT ''"],   // 分野（G-25 §2.3。空は「そのほか」）
        'report_field_comments' => [
            'edited_at'    => 'TEXT',   // 書いた人が直した日時（G-05 §6。直していなければ NULL）
            'comment_form' => "TEXT NOT NULL DEFAULT ''",   // コメントの型（K-083。instruction・hearing・thanks・done・question・explain・consult。空は型の前のコメント）
            'parts_enc'    => "TEXT NOT NULL DEFAULT ''",   // 型の欄ごとの中身（JSON を暗号化。付加データ cmtparts:<報告>:<コメント>。直すときに欄へ戻す）
            'conduct_flag' => "TEXT NOT NULL DEFAULT ''",   // gray = 評価・処遇の言い回しを警告のうえで送った（K-083。部長が見られる例外）
        ],
    ];
    foreach ($addedColumnsByTable as $tableName => $columnDefinitionByName) {
        $existingColumnNameSet = [];
        foreach ($pdo->query('PRAGMA table_info(' . $tableName . ')')->fetchAll() as $columnInfo) {
            $existingColumnNameSet[$columnInfo['name']] = true;
        }
        foreach ($columnDefinitionByName as $columnName => $columnDefinition) {
            if (!isset($existingColumnNameSet[$columnName])) {
                $pdo->exec("ALTER TABLE {$tableName} ADD COLUMN {$columnName} {$columnDefinition}");
                $log[] = "{$tableName}.{$columnName} を追加";
            }
        }
    }

    // システム管理者補佐: 有効な人で最大 3 名。管理者と補佐は兼ねない（G-14 §6.9。画面でも確かめるが、DB でも止める）
    // 予備のコードの暗号文（管理者と補佐（開発担当）が確認するため。古いコードは NULL。使ったら消す。K-075）
    if (!in_array('code_enc', array_column($pdo->query('PRAGMA table_info(user_backup_codes)')->fetchAll(), 'name'), true)) {
        $pdo->exec('ALTER TABLE user_backup_codes ADD COLUMN code_enc TEXT');
        $log[] = 'user_backup_codes.code_enc を追加';
    }

    // 一度でも補佐（開発担当）になった人の印（外れない。K-075）
    $pdo->exec('UPDATE users SET was_admin_deputy_lead = 1 WHERE is_admin_deputy_lead = 1 AND was_admin_deputy_lead = 0');
    foreach (['INSERT ON users', 'UPDATE OF is_admin_deputy_lead ON users'] as $leadMarkNumber => $leadMarkEvent) {
        $pdo->exec("CREATE TRIGGER IF NOT EXISTS tr_users_was_lead_{$leadMarkNumber} AFTER {$leadMarkEvent}
           WHEN NEW.is_admin_deputy_lead = 1 AND NEW.was_admin_deputy_lead = 0
           BEGIN
             UPDATE users SET was_admin_deputy_lead = 1 WHERE id = NEW.id;
           END");
    }

    // ラインの番号（K-097）: 課の中で重ならない。番号を空で足したら、その課の次の番号を振る
    $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS ux_department_teams_line_no ON department_teams (department_id, line_no)');
    $pdo->exec("CREATE TRIGGER IF NOT EXISTS tr_department_teams_line_no AFTER INSERT ON department_teams
       WHEN NEW.line_no IS NULL
       BEGIN
         UPDATE department_teams SET line_no = (SELECT COALESCE(MAX(line_no), 0) + 1 FROM department_teams WHERE department_id = NEW.department_id AND id <> NEW.id)
          WHERE id = NEW.id;
       END");

    // 専門職（K-074）: 課長・確認者・項目管理者にしない。専門職にしたら、それまでの役割を外す
    foreach (['department_reviewers', 'department_admins'] as $roleTableName) {
        foreach (['INSERT', 'UPDATE'] as $roleOperation) {
            $pdo->exec("CREATE TRIGGER IF NOT EXISTS tr_{$roleTableName}_specialist_" . strtolower($roleOperation) . " BEFORE {$roleOperation} ON {$roleTableName}
               WHEN (SELECT specialist_title FROM users WHERE id = NEW.user_id) <> ''
               BEGIN
                 SELECT RAISE(ABORT, 'specialist: no line role');
               END");
        }
    }
    $pdo->exec("CREATE TRIGGER IF NOT EXISTS tr_users_specialist_update AFTER UPDATE OF specialist_title ON users
       WHEN NEW.specialist_title <> ''
       BEGIN
         DELETE FROM department_reviewers WHERE user_id = NEW.id;
         DELETE FROM department_admins WHERE user_id = NEW.id;
       END");

    // システム管理者・補佐（K-096）: システムの管理のためのアカウント。所属の課・課長・確認者・項目管理者を持たない
    // （課の仕事をする人は別のアカウントにする。画面でも確かめるが、DB でも止める）
    $systemAccountViolationCount = (int) $pdo->query('SELECT COUNT(*) FROM users u WHERE (u.is_admin = 1 OR u.is_admin_deputy = 1)
        AND (u.department_id IS NOT NULL OR EXISTS (SELECT 1 FROM department_reviewers r WHERE r.user_id = u.id)
             OR EXISTS (SELECT 1 FROM department_admins a WHERE a.user_id = u.id))')->fetchColumn();
    if ($systemAccountViolationCount > 0) {
        $log[] = "注意: 所属の課・課長・確認者・項目管理者を持つ管理者・補佐が {$systemAccountViolationCount} 人います。組織・ユーザーの画面で、課と役割を外してください（課の仕事は別のアカウントにする）";
    }
    foreach (['department_reviewers', 'department_admins'] as $roleTableName) {
        foreach (['INSERT', 'UPDATE'] as $roleOperation) {
            $pdo->exec("CREATE TRIGGER IF NOT EXISTS tr_{$roleTableName}_system_account_" . strtolower($roleOperation) . " BEFORE {$roleOperation} ON {$roleTableName}
               WHEN (SELECT is_admin = 1 OR is_admin_deputy = 1 FROM users WHERE id = NEW.user_id)
               BEGIN
                 SELECT RAISE(ABORT, 'system account: no line role');
               END");
        }
    }
    foreach (['insert' => 'INSERT ON users', 'update' => 'UPDATE OF is_admin, is_admin_deputy, department_id ON users'] as $systemAccountEventName => $systemAccountEvent) {
        $pdo->exec("CREATE TRIGGER IF NOT EXISTS tr_users_system_account_{$systemAccountEventName} AFTER {$systemAccountEvent}
           WHEN NEW.is_admin = 1 OR NEW.is_admin_deputy = 1
           BEGIN
             SELECT RAISE(ABORT, 'system account: no department') WHERE NEW.department_id IS NOT NULL;
             SELECT RAISE(ABORT, 'system account: no line role')
              WHERE EXISTS (SELECT 1 FROM department_reviewers WHERE user_id = NEW.id) OR EXISTS (SELECT 1 FROM department_admins WHERE user_id = NEW.id);
           END");
    }

    foreach ([
        "CREATE TRIGGER IF NOT EXISTS tr_users_admin_deputy_insert AFTER INSERT ON users
           WHEN NEW.is_admin_deputy = 1
           BEGIN
             SELECT RAISE(ABORT, 'admin deputy: not with admin') WHERE NEW.is_admin = 1;
             SELECT RAISE(ABORT, 'admin deputy: max 3') WHERE (SELECT COUNT(*) FROM users WHERE is_admin_deputy = 1 AND is_active = 1) > 3;
           END",
        "CREATE TRIGGER IF NOT EXISTS tr_users_admin_deputy_update AFTER UPDATE OF is_admin_deputy, is_admin, is_active ON users
           WHEN NEW.is_admin_deputy = 1
           BEGIN
             SELECT RAISE(ABORT, 'admin deputy: not with admin') WHERE NEW.is_admin = 1;
             SELECT RAISE(ABORT, 'admin deputy: max 3') WHERE (SELECT COUNT(*) FROM users WHERE is_admin_deputy = 1 AND is_active = 1) > 3;
           END",
        // 補佐（開発担当）: 補佐であること、有効な人で 1 名まで（K-059）
        "CREATE TRIGGER IF NOT EXISTS tr_users_admin_deputy_lead_insert AFTER INSERT ON users
           WHEN NEW.is_admin_deputy_lead = 1
           BEGIN
             SELECT RAISE(ABORT, 'admin deputy lead: must be deputy') WHERE NEW.is_admin_deputy <> 1;
             SELECT RAISE(ABORT, 'admin deputy lead: max 1') WHERE (SELECT COUNT(*) FROM users WHERE is_admin_deputy_lead = 1 AND is_active = 1) > 1;
           END",
        "CREATE TRIGGER IF NOT EXISTS tr_users_admin_deputy_lead_update AFTER UPDATE OF is_admin_deputy_lead, is_admin_deputy, is_active ON users
           WHEN NEW.is_admin_deputy_lead = 1
           BEGIN
             SELECT RAISE(ABORT, 'admin deputy lead: must be deputy') WHERE NEW.is_admin_deputy <> 1;
             SELECT RAISE(ABORT, 'admin deputy lead: max 1') WHERE (SELECT COUNT(*) FROM users WHERE is_admin_deputy_lead = 1 AND is_active = 1) > 1;
           END",
    ] as $deputyTriggerSql) {
        $pdo->exec($deputyTriggerSql);
    }

    // 作業フェーズの表示名「総合テスト」を「システムテスト」に（APP-021。課長が別の名前に変えていれば変えない。作成済みの報告の表示はそのまま）
    $pdo->exec("UPDATE report_field_options SET label = 'システムテスト'
                 WHERE code = 'system_test' AND label = '総合テスト'
                   AND field_id IN (SELECT id FROM report_fields WHERE code = 'phase')");

    // 案件がない人（社内待機・研修など）が選ぶ予約の案件。いつも有効で、課の指定はない
    $pdo->prepare('INSERT OR IGNORE INTO projects (code, alias, department_id, is_active, created_at, updated_at) VALUES (?, ?, NULL, 1, ?, ?)')
        ->execute([NO_PROJECT_CODE, NO_PROJECT_ALIAS, now(), now()]);
    $pdo->prepare('UPDATE projects SET is_active = 1, ended_on = NULL, department_id = NULL WHERE code = ? AND (is_active = 0 OR ended_on IS NOT NULL OR department_id IS NOT NULL)')
        ->execute([NO_PROJECT_CODE]);

    // 客先名らしい言葉の初期値（一般的な言葉だけ。実際の客先名は入れない）
    // 業務の振り返りのはじめからある欄（G-29。様式の「2．」。無いものだけ）
    tanka_seed_template_fields($pdo);

    $words = ['株式会社', '（株）', '(株)', '㈱', '有限会社', '（有）', '㈲', '合同会社', '様', '御中', 'Inc.', 'Co., Ltd.', 'Corporation', 'Ltd.'];
    $st = $pdo->prepare('INSERT OR IGNORE INTO warning_words (word, created_at) VALUES (?, ?)');
    foreach ($words as $w) {
        $st->execute([$w, now()]);
    }

    return $log;
}

/**
 * 知らせ（security_notices）の種類を足す: codes_issue（補佐（開発担当）が予備のコードを発行した）・
 * admin_report（管理のアカウントの点検で、ふだんのアカウントから「心当たりがない」と知らせた。K-080）。
 * SQLite は CHECK を変えられないので、表を作り直す（adhoc_requests と同じ手順。外部キーを止めて、トランザクションの外の migrate.php で呼ぶ）。
 * 作り直す必要がなければ何もしない。作り直したら記録の行を返す。
 */
function schema_widen_security_notice_kinds(PDO $pdo): ?string
{
    $tableSql = (string) $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'security_notices'")->fetchColumn();
    if ($tableSql === '' || strpos($tableSql, "'admin_report'") !== false) {
        return null;   // 表がまだない（schema_ensure() が新しい形で作る）か、作り直し済み
    }
    $columnNameList = array_map(function (array $columnInfo): string { return (string) $columnInfo['name']; }, $pdo->query('PRAGMA table_info(security_notices)')->fetchAll());
    $pdo->exec('PRAGMA foreign_keys = OFF');
    try {
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $pdo->exec("CREATE TABLE security_notices_rebuild (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL REFERENCES users(id),
                kind TEXT NOT NULL CHECK (kind IN ('codes_view', 'recovery_issue', 'recovery_used', 'reinit', 'mass_reset', 'codes_issue', 'admin_report')),
                actor_id INTEGER NOT NULL REFERENCES users(id),
                actor_name TEXT NOT NULL,
                actor_role TEXT NOT NULL,
                reason TEXT NOT NULL,
                reported_at TEXT,
                created_at TEXT NOT NULL
            )");
            $columnListSql = implode(', ', $columnNameList);
            $pdo->exec("INSERT INTO security_notices_rebuild ({$columnListSql}) SELECT {$columnListSql} FROM security_notices");
            $rowCountBefore = (int) $pdo->query('SELECT COUNT(*) FROM security_notices')->fetchColumn();
            $pdo->exec('DROP TABLE security_notices');
            $pdo->exec('ALTER TABLE security_notices_rebuild RENAME TO security_notices');
            $pdo->exec('CREATE INDEX IF NOT EXISTS ix_security_notices_user ON security_notices (user_id, created_at)');
            $rowCountAfter = (int) $pdo->query('SELECT COUNT(*) FROM security_notices')->fetchColumn();
            $foreignKeyProblemList = $pdo->query('PRAGMA foreign_key_check')->fetchAll();
            if ($rowCountAfter !== $rowCountBefore || $foreignKeyProblemList) {
                throw new RuntimeException('知らせの表の作り直しで、件数か外部キーが合いません（元に戻しました）');
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $rebuildError) {
            $pdo->exec('ROLLBACK');
            throw $rebuildError;
        }
    } finally {
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    return 'security_notices の種類に codes_issue・admin_report を足した（予備のコードの発行・管理のアカウントの点検の知らせ。' . $rowCountAfter . ' 件を写した）';
}

/**
 * 保守の記録（db_maint_events）の種類に、鍵の承認・保守の承認・承認の取り消しを足す（K-091）。
 * SQLite は CHECK を変えられないので、表を作り直す（security_notices と同じ手順）。作り直す必要がなければ何もしない
 */
function schema_widen_db_maint_event_kinds(PDO $pdo): ?string
{
    $tableSql = (string) $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'db_maint_events'")->fetchColumn();
    if ($tableSql === '' || strpos($tableSql, "'approval_grant'") !== false) {
        return null;
    }
    $columnNameList = array_map(function (array $columnInfo): string { return (string) $columnInfo['name']; }, $pdo->query('PRAGMA table_info(db_maint_events)')->fetchAll());
    $pdo->exec('PRAGMA foreign_keys = OFF');
    try {
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $pdo->exec("CREATE TABLE db_maint_events_rebuild (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kind TEXT NOT NULL CHECK (kind IN ('key_add', 'key_revoke', 'export', 'migrate', 'backup', 'import', 'revert', 'key_approve', 'approval_grant', 'approval_revoke')),
                user_id INTEGER REFERENCES users(id),
                detail TEXT NOT NULL DEFAULT '',
                created_at TEXT NOT NULL
            )");
            $columnListSql = implode(', ', $columnNameList);
            $pdo->exec("INSERT INTO db_maint_events_rebuild ({$columnListSql}) SELECT {$columnListSql} FROM db_maint_events");
            $rowCountBefore = (int) $pdo->query('SELECT COUNT(*) FROM db_maint_events')->fetchColumn();
            $pdo->exec('DROP TABLE db_maint_events');
            $pdo->exec('ALTER TABLE db_maint_events_rebuild RENAME TO db_maint_events');
            $rowCountAfter = (int) $pdo->query('SELECT COUNT(*) FROM db_maint_events')->fetchColumn();
            if ($rowCountAfter !== $rowCountBefore || $pdo->query('PRAGMA foreign_key_check')->fetchAll()) {
                throw new RuntimeException('保守の記録の表の作り直しで、件数か外部キーが合いません（元に戻しました）');
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $rebuildError) {
            $pdo->exec('ROLLBACK');
            throw $rebuildError;
        }
    } finally {
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    return 'db_maint_events の種類に key_approve・approval_grant・approval_revoke を足した（' . $rowCountAfter . ' 件を写した）';
}

/**
 * 表の作り直し（外部キーを止めるので、トランザクションの外で、schema_ensure() より先に流す）。
 * migrate.php と、画面の「DB の形を新しくする」（DB の保守。ライトプラン）の両方で使う。作り直したものの記録の行を返す
 *
 * @return string[]
 */
function schema_rebuild_tables(PDO $pdo): array
{
    return array_values(array_filter([schema_make_survey_department_nullable($pdo), schema_widen_security_notice_kinds($pdo), schema_widen_db_maint_event_kinds($pdo),
        schema_number_department_teams($pdo)]));
}

/**
 * ラインに課の中の番号（line_no）を振る（K-097）。番号の列が無い前の形の表を作り直す。
 * 番号は課ごとに、並び順（sort_order）、同じなら作った順（id）で 1, 2, … と振る（無効のラインも含む）。今の名前はそのまま表示名にする。
 * 課員（users.team_id）・確認者（department_reviewers.team_id）は id で結ばれているので、id を変えずに写す（だれが何を見られるかは変わらない）。
 * 前の形にあった「課の中で名前が重ならない」の止めは外す（表示名は重なってもよい）。
 * 外部キーを止めるので、schema_ensure() の tx() の外で先に流す。作り直す必要がなければ何もしない。作り直したら記録の行を返す。
 */
function schema_number_department_teams(PDO $pdo): ?string
{
    $tableSql = (string) $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'department_teams'")->fetchColumn();
    if ($tableSql === '' || strpos($tableSql, 'line_no') !== false) {
        return null;   // 表がまだない（schema_ensure() が新しい形で作る）か、作り直し済み
    }
    $pdo->exec('PRAGMA foreign_keys = OFF');
    try {
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $pdo->exec("CREATE TABLE department_teams_rebuild (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                department_id INTEGER NOT NULL REFERENCES departments(id),
                line_no INTEGER,
                name TEXT NOT NULL,
                sort_order INTEGER NOT NULL DEFAULT 0,
                is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )");
            $lineNoByDepartmentId = [];
            $insertStatement = $pdo->prepare('INSERT INTO department_teams_rebuild (id, department_id, line_no, name, sort_order, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($pdo->query('SELECT id, department_id, name, sort_order, is_active, created_at, updated_at FROM department_teams ORDER BY department_id, sort_order, id')->fetchAll() as $teamRow) {
                $departmentId = (int) $teamRow['department_id'];
                $lineNoByDepartmentId[$departmentId] = ($lineNoByDepartmentId[$departmentId] ?? 0) + 1;
                $insertStatement->execute([(int) $teamRow['id'], $departmentId, $lineNoByDepartmentId[$departmentId], $teamRow['name'], (int) $teamRow['sort_order'],
                    (int) $teamRow['is_active'], $teamRow['created_at'], $teamRow['updated_at']]);
            }
            $rowCountBefore = (int) $pdo->query('SELECT COUNT(*) FROM department_teams')->fetchColumn();
            $pdo->exec('DROP TABLE department_teams');
            $pdo->exec('ALTER TABLE department_teams_rebuild RENAME TO department_teams');
            $rowCountAfter = (int) $pdo->query('SELECT COUNT(*) FROM department_teams')->fetchColumn();
            $foreignKeyProblemList = $pdo->query('PRAGMA foreign_key_check')->fetchAll();
            if ($rowCountAfter !== $rowCountBefore || $foreignKeyProblemList) {
                throw new RuntimeException('ラインの表の作り直しで、件数か外部キーが合いません（元に戻しました）');
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $rebuildError) {
            $pdo->exec('ROLLBACK');
            throw $rebuildError;
        }
    } finally {
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    return 'department_teams に課の中の番号（line_no）を足した（' . $rowCountAfter . ' 本のラインに、課ごとの並び順で番号を振った。今の名前は表示名のまま）';
}

/**
 * 臨時の調査（adhoc_requests）の department_id を NULL にできるようにする（全課共通の調査。K-066）。
 * SQLite は NOT NULL を外せないので、表を作り直す（SQLite の手順「12 steps」に従う）。
 * 外部キーを有効のまま古い表を消すと、質問・対象・回答が連鎖で消えるため、外部キーを止めてから行う。
 * PRAGMA foreign_keys はトランザクションの中では変えられないので、schema_ensure() の tx() の外（migrate.php）で呼ぶ。
 * 作り直す必要がなければ何もしない。作り直したら記録の行を返す。
 */
function schema_make_survey_department_nullable(PDO $pdo): ?string
{
    $departmentColumn = null;
    foreach ($pdo->query('PRAGMA table_info(adhoc_requests)')->fetchAll() as $columnInfo) {
        if ($columnInfo['name'] === 'department_id') {
            $departmentColumn = $columnInfo;
        }
    }
    if ($departmentColumn === null || (int) $departmentColumn['notnull'] === 0) {
        return null;   // 表がまだない（schema_ensure() が新しい形で作る）か、作り直し済み
    }
    $columnNameList = array_map(function (array $columnInfo): string { return (string) $columnInfo['name']; }, $pdo->query('PRAGMA table_info(adhoc_requests)')->fetchAll());
    $pdo->exec('PRAGMA foreign_keys = OFF');
    try {
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $pdo->exec("CREATE TABLE adhoc_requests_rebuild (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                department_id INTEGER REFERENCES departments(id),
                title TEXT NOT NULL,
                requester TEXT NOT NULL DEFAULT '',
                purpose TEXT NOT NULL DEFAULT '',
                result_visibility TEXT NOT NULL DEFAULT 'summary' CHECK (result_visibility IN ('summary', 'detail')),
                target_type TEXT NOT NULL DEFAULT 'all' CHECK (target_type IN ('all', 'users')),
                is_template INTEGER NOT NULL DEFAULT 0 CHECK (is_template IN (0, 1)),
                status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'open', 'closed')),
                due_at TEXT,
                created_by INTEGER NOT NULL REFERENCES users(id),
                opened_at TEXT,
                closed_at TEXT,
                deleted_at TEXT,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )");
            $columnListSql = implode(', ', $columnNameList);
            $pdo->exec("INSERT INTO adhoc_requests_rebuild ({$columnListSql}) SELECT {$columnListSql} FROM adhoc_requests");
            $rowCountBefore = (int) $pdo->query('SELECT COUNT(*) FROM adhoc_requests')->fetchColumn();
            $pdo->exec('DROP TABLE adhoc_requests');
            $pdo->exec('ALTER TABLE adhoc_requests_rebuild RENAME TO adhoc_requests');
            $rowCountAfter = (int) $pdo->query('SELECT COUNT(*) FROM adhoc_requests')->fetchColumn();
            $foreignKeyProblemList = $pdo->query('PRAGMA foreign_key_check')->fetchAll();
            if ($rowCountAfter !== $rowCountBefore || $foreignKeyProblemList) {
                throw new RuntimeException('臨時の調査の表の作り直しで、件数か外部キーが合いません（元に戻しました）');
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $rebuildError) {
            $pdo->exec('ROLLBACK');
            throw $rebuildError;
        }
    } finally {
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    return 'adhoc_requests.department_id を NULL にできるようにした（全課共通の調査。' . $rowCountAfter . ' 件を写した）';
}
