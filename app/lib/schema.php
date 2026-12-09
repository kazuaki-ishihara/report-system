<?php

declare(strict_types=1);

function schema_ensure(PDO $pdo): array
{
    $log = [];

    $pdo->exec("CREATE TABLE IF NOT EXISTS departments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE,
        sort_order INTEGER NOT NULL DEFAULT 0,
        close_day INTEGER CHECK (close_day BETWEEN 1 AND 31),
        is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        login_id TEXT NOT NULL UNIQUE,
        display_name TEXT NOT NULL DEFAULT '',
        password_hash TEXT NOT NULL,
        role_title TEXT NOT NULL DEFAULT 'general'
            CHECK (role_title IN ('general', 'chief', 'deputy', 'manager', 'contract')),
        specialist_title TEXT NOT NULL DEFAULT '' CHECK (specialist_title IN ('', 'engineer', 'section_manager')),
        department_id INTEGER REFERENCES departments(id),
        team_id INTEGER REFERENCES department_teams(id),
        session_version INTEGER NOT NULL DEFAULT 1,
        password_changed_at TEXT,
        must_change_password INTEGER NOT NULL DEFAULT 0 CHECK (must_change_password IN (0, 1)),
        is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
        created_at TEXT NOT NULL,
        updated_at TEXT
    )");

    $statements = [
        "CREATE TABLE IF NOT EXISTS department_reviewers (
            department_id INTEGER NOT NULL REFERENCES departments(id),
            user_id INTEGER NOT NULL REFERENCES users(id),
            is_final INTEGER NOT NULL DEFAULT 0 CHECK (is_final IN (0, 1)),
            sort_order INTEGER NOT NULL DEFAULT 0,
            team_id INTEGER REFERENCES department_teams(id),
            PRIMARY KEY (department_id, user_id)
        )",
        "CREATE UNIQUE INDEX IF NOT EXISTS ux_department_final ON department_reviewers (department_id) WHERE is_final = 1",
        "CREATE TABLE IF NOT EXISTS report_fields (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code TEXT NOT NULL UNIQUE,
            label TEXT NOT NULL,
            field_type TEXT NOT NULL CHECK (field_type IN ('single_text', 'multi_text')),
            confidentiality TEXT NOT NULL DEFAULT 'normal' CHECK (confidentiality IN ('normal', 'internal')),
            sort_order INTEGER NOT NULL DEFAULT 0,
            is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
            help_text TEXT NOT NULL DEFAULT '',
            placeholder TEXT NOT NULL DEFAULT '',
            settings_json TEXT NOT NULL DEFAULT '{}',
            carry_over INTEGER NOT NULL DEFAULT 0 CHECK (carry_over IN (0, 1)),
            is_searchable INTEGER NOT NULL DEFAULT 0 CHECK (is_searchable IN (0, 1)),
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_report_fields_sort ON report_fields (is_active, sort_order)",
        "CREATE TRIGGER IF NOT EXISTS tr_report_fields_no_delete_used BEFORE DELETE ON report_fields
         WHEN EXISTS (SELECT 1 FROM report_field_values WHERE field_id = OLD.id)
           OR EXISTS (SELECT 1 FROM report_record_fields WHERE field_id = OLD.id)
           OR EXISTS (SELECT 1 FROM report_value_history WHERE field_id = OLD.id)
           OR EXISTS (SELECT 1 FROM report_field_comments WHERE field_id = OLD.id)
         BEGIN SELECT RAISE(ABORT, 'report_fields in use cannot be deleted; deactivate the field instead'); END",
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
            deleted_at TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE UNIQUE INDEX IF NOT EXISTS ux_report_user_period ON report_records (user_id, period) WHERE deleted_at IS NULL",
        "CREATE INDEX IF NOT EXISTS ix_report_dept_period ON report_records (department_id, period, status)",
        "CREATE TABLE IF NOT EXISTS report_record_fields (
            report_id INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
            field_id INTEGER NOT NULL REFERENCES report_fields(id),
            label TEXT NOT NULL,
            field_type TEXT NOT NULL,
            confidentiality TEXT NOT NULL,
            sort_order INTEGER NOT NULL,
            settings_json TEXT NOT NULL,
            PRIMARY KEY (report_id, field_id)
        )",
        "CREATE TABLE IF NOT EXISTS report_field_values (
            report_id INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
            field_id INTEGER NOT NULL REFERENCES report_fields(id),
            value_text TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL,
            PRIMARY KEY (report_id, field_id)
        )",
        "CREATE INDEX IF NOT EXISTS ix_rfv_field ON report_field_values (field_id, value_text)",
        "CREATE TABLE IF NOT EXISTS report_value_history (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            report_id INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
            field_id INTEGER NOT NULL REFERENCES report_fields(id),
            revision INTEGER NOT NULL,
            old_value TEXT NOT NULL,
            new_value TEXT NOT NULL,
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
            user_id INTEGER NOT NULL REFERENCES users(id),
            parent_id INTEGER REFERENCES report_field_comments(id),
            comment_type TEXT NOT NULL DEFAULT 'note' CHECK (comment_type IN ('request', 'confirm', 'note')),
            thread_status TEXT CHECK (thread_status IN ('open', 'answered', 'resolved')),
            resolved_by INTEGER REFERENCES users(id),
            resolved_at TEXT,
            comment_text TEXT NOT NULL,
            edited_at TEXT,
            deleted_at TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_comments_report ON report_field_comments (report_id, field_id, created_at)",
        "CREATE INDEX IF NOT EXISTS ix_comments_open ON report_field_comments (thread_status) WHERE parent_id IS NULL",
        "CREATE TABLE IF NOT EXISTS request_keys (
            request_key TEXT PRIMARY KEY,
            user_id INTEGER NOT NULL,
            action TEXT NOT NULL,
            status TEXT NOT NULL CHECK (status IN ('processing', 'done')),
            result_url TEXT,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS department_teams (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            department_id INTEGER NOT NULL REFERENCES departments(id),
            line_no INTEGER,
            name TEXT NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 0,
            is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS personal_comment_templates (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id),
            body TEXT NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_personal_comment_templates_user ON personal_comment_templates (user_id, sort_order)",
        "CREATE TABLE IF NOT EXISTS app_state (
            name TEXT PRIMARY KEY,
            value TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS report_proxy_edits (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            report_id INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
            revision INTEGER NOT NULL,
            actor_id INTEGER NOT NULL REFERENCES users(id),
            reason TEXT NOT NULL,
            created_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS ix_report_proxy_edits_report ON report_proxy_edits (report_id, revision)",
        "CREATE TABLE IF NOT EXISTS db_maint_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            kind TEXT NOT NULL CHECK (kind IN ('migrate')),
            user_id INTEGER REFERENCES users(id),
            detail TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        )",
    ];
    foreach ($statements as $sql) {
        $pdo->exec($sql);
    }

    $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS ux_department_teams_line_no ON department_teams (department_id, line_no)');
    $pdo->exec("CREATE TRIGGER IF NOT EXISTS tr_department_teams_line_no AFTER INSERT ON department_teams
       WHEN NEW.line_no IS NULL
       BEGIN
         UPDATE department_teams SET line_no = (SELECT COALESCE(MAX(line_no), 0) + 1 FROM department_teams WHERE department_id = NEW.department_id AND id <> NEW.id)
          WHERE id = NEW.id;
       END");

    foreach (['department_reviewers'] as $roleTableName) {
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
       END");

    $pdo->exec("CREATE TABLE IF NOT EXISTS screens (
        screen_id TEXT PRIMARY KEY,
        screen_name TEXT NOT NULL
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS screen_items (
        screen_id TEXT NOT NULL REFERENCES screens(screen_id),
        item_id TEXT NOT NULL,
        item_text TEXT NOT NULL,
        PRIMARY KEY (screen_id, item_id)
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS messages (
        message_id TEXT PRIMARY KEY,
        message_text TEXT NOT NULL
    )");
    $log[] = text_master_sync($pdo);

    if ((int) $pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn() === 0) {
        $mainDepartmentName = msg('data.main_department_name');
        $pdo->prepare("INSERT INTO departments (name, sort_order, close_day, is_active, created_at, updated_at) VALUES (?, 0, NULL, 1, ?, ?)")
            ->execute([$mainDepartmentName, now(), now()]);
        $log[] = msg('info.department_created', ['name' => $mainDepartmentName]);
    }

    return $log;
}

function text_master_sync(PDO $pdo): string
{
    $pdo->exec('DELETE FROM screen_items');
    $pdo->exec('DELETE FROM messages');
    $pdo->exec('DELETE FROM screens');
    $insertScreen = $pdo->prepare('INSERT INTO screens (screen_id, screen_name) VALUES (?, ?)');
    foreach (text_master_file_rows('screens') as [$screenId, $screenName]) {
        $insertScreen->execute([$screenId, $screenName]);
    }
    $insertItem = $pdo->prepare('INSERT INTO screen_items (screen_id, item_id, item_text) VALUES (?, ?, ?)');
    $itemCount = 0;
    foreach (text_master_file_rows('screen_items') as [$screenId, $itemId, $itemText]) {
        $insertItem->execute([$screenId, $itemId, $itemText]);
        $itemCount++;
    }
    $insertMessage = $pdo->prepare('INSERT INTO messages (message_id, message_text) VALUES (?, ?)');
    $messageCount = 0;
    foreach (text_master_file_rows('messages') as [$messageId, $messageText]) {
        $insertMessage->execute([$messageId, $messageText]);
        $messageCount++;
    }
    return msg('info.text_master_synced', ['items' => $itemCount, 'messages' => $messageCount]);
}
