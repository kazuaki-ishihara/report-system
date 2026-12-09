<?php

declare(strict_types=1);

function db_file_bytes(): int
{
    $databasePath = (string) cfg('db_path');
    $databaseBytes = 0;
    foreach (['', '-wal'] as $fileSuffix) {
        if (is_file($databasePath . $fileSuffix)) {
            $databaseBytes += (int) filesize($databasePath . $fileSuffix);
        }
    }
    return $databaseBytes;
}

function byte_size_text(int $byteCount): string
{
    if ($byteCount >= 1024 * 1024) {
        return number_format($byteCount / 1024 / 1024, 1) . ' MB';
    }
    return number_format(max(1, (int) ceil($byteCount / 1024))) . ' KB';
}

const DB_MAINT_TABLE_LABELS = [
    'users' => '利用者', 'departments' => '課', 'department_reviewers' => '課の確認者・課長',
    'report_fields' => '報告の項目', 'report_records' => '報告',
    'report_field_values' => '報告の値', 'report_record_fields' => '報告の様式の控え',
    'report_value_history' => '報告の変更履歴', 'report_status_history' => '報告の状態の履歴', 'report_reviews' => 'チェック',
    'report_field_comments' => 'コメント',
];

function db_maint_reference_info(): array
{
    $databasePath = (string) cfg('db_path');
    $pdo = db();
    $tableList = [];
    $totalRowCount = 0;
    foreach (db_maint_table_names($pdo) as $tableName) {
        $rowCount = (int) $pdo->query('SELECT COUNT(*) FROM "' . str_replace('"', '""', $tableName) . '"')->fetchColumn();
        $totalRowCount += $rowCount;
        $tableList[] = ['name' => $tableName, 'label' => db_maint_table_label($tableName), 'rowCount' => $rowCount, 'columnCount' => count(db_maint_column_names($pdo, $tableName))];
    }
    return [
        'fileBytes'     => is_file($databasePath) ? (int) filesize($databasePath) : 0,
        'walBytes'      => is_file($databasePath . '-wal') ? (int) filesize($databasePath . '-wal') : 0,
        'sqliteVersion' => (string) $pdo->query('SELECT sqlite_version()')->fetchColumn(),
        'pageSize'      => (int) $pdo->query('PRAGMA page_size')->fetchColumn(),
        'pageCount'     => (int) $pdo->query('PRAGMA page_count')->fetchColumn(),
        'freePageCount' => (int) $pdo->query('PRAGMA freelist_count')->fetchColumn(),
        'journalMode'   => (string) $pdo->query('PRAGMA journal_mode')->fetchColumn(),
        'tableList'     => $tableList,
        'totalRowCount' => $totalRowCount,
    ];
}

function db_maint_table_names(PDO $pdo): array
{
    return array_column($pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC), 'name');
}

function db_maint_column_names(PDO $pdo, string $tableName): array
{
    return array_column($pdo->query('PRAGMA table_info(' . $pdo->quote($tableName) . ')')->fetchAll(PDO::FETCH_ASSOC), 'name');
}

function db_maint_table_label(string $tableName): string
{
    return DB_MAINT_TABLE_LABELS[$tableName] ?? $tableName;
}

function db_maint_event(string $kind, int $userId, string $detailText): void
{
    db_exec('INSERT INTO db_maint_events (kind, user_id, detail, created_at) VALUES (?, ?, ?, ?)', [$kind, $userId, mb_substr($detailText, 0, 300), now()]);
}

function db_maint_recent_events(): array
{
    return db_all('SELECT e.*, u.display_name FROM db_maint_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.created_at > ? ORDER BY e.id DESC LIMIT 20',
        [date('Y-m-d H:i:s', time() - 7 * 86400)]);
}

function db_maint_reauth(array $user): array
{
    $errorTextList = [];
    $user = db_one('SELECT * FROM users WHERE id = ?', [(int) $user['id']]) ?? $user;
    if (!password_verify(post_str('operator_password', false), (string) $user['password_hash'])) {
        $errorTextList[] = msg('パスワードが違います');
    }
    return $errorTextList;
}

function db_maint_migrate(array $user): array
{
    $logLineList = tx(function (PDO $pdo): array {
        return schema_ensure($pdo);
    });
    db_maint_event('migrate', (int) $user['id'], 'DB の形を新しくした（' . count($logLineList) . ' 行）');
    return $logLineList;
}
