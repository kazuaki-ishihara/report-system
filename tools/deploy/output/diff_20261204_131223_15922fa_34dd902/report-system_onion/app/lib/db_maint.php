<?php

declare(strict_types=1);

require_once __DIR__ . '/db_maint_format.php';

// ====================================================================
// ライトプラン（SSH なし）での DB の保守（G-28 §10・K-084）
//   メンテナンス中に、DB の暗号化した写し（.rkx）を app/maintenance/ に作る。システム管理者が FTP で落とし、
//   端末の道具（tools/lib/db_maint.php）で復号して作業し、暗号化・署名した取り込みのファイル（.rki）を FTP で上げる。
//   画面の「取り込む」で、署名・どの写しから作ったか・壊れ・DB の形・写しのあとでサーバーの DB が変わっていないか・
//   変わる中身を確かめてから入れ替える。入れ替える前の DB は控えに残し「元に戻す」で戻せる。
//   DB の形を新しくする（migrate）は、メンテナンス中のボタンで行う（DB を外に出さない）。
//   鍵の登録・取り消し・DB の形を新しくする・取り込み・元に戻すは、パスワードと 2 段階認証のコード（予備のコードは不可）を入れ直す。
//   行ったことは、管理者・補佐全員のホームに 7 日出し、記録に残す。
//
// 使う人と画面（K-091。K-079 の第 2 段）:
//   ・システム管理者: 「DB の保守」（/admin/db_maint.php）。作業のすべてと、補佐（開発担当）の鍵の承認・保守の承認
//   ・補佐（開発担当）: 「DB の保守（補佐（開発担当））」（/admin/db_maint_lead.php）。自分の鍵の登録（承認待ちになる）・止める。
//     有効な保守の承認（14 日）があるときだけ、写し・取り込み・元に戻す・DB の形・控えの作業をする
//   ・ふつうの補佐: 「DB の保守（補佐）」（/admin/db_maint_deputy.php）。補佐（開発担当）の鍵の承認・保守の承認を出す・取り消す
//   補佐（開発担当）の鍵は、鍵が承認済みで、保守の承認が有効な間だけ使える（写しを読める・取り込みの署名に使える）
// ====================================================================

/** 写しを作ったあとも変わってよい表（管理者がログイン・閲覧するだけで変わる）。取り込みのときは、今の DB から引き継ぐ */
const DB_MAINT_VOLATILE_TABLES = ['access_logs', 'error_events', 'admin_account_notices', 'request_keys', 'login_throttle', 'remembered_devices', 'app_state',
                                   'db_maint_keys', 'db_maint_exports', 'db_maint_events', 'db_maint_approvals', 'active_sessions', 'forced_logouts'];
/** 足すだけの表（取り込んだ DB に無い、新しい行だけを今の DB から足す） */
const DB_MAINT_APPEND_TABLES = ['access_logs', 'error_events', 'admin_account_notices'];
/** 丸ごと今の DB から写す表 */
const DB_MAINT_REPLACE_TABLES = ['request_keys', 'login_throttle', 'remembered_devices', 'db_maint_keys', 'db_maint_exports', 'db_maint_events', 'db_maint_approvals',
                                 'active_sessions', 'forced_logouts'];
/** 保守の承認の期間（日。K-079・K-091） */
const DB_MAINT_APPROVAL_DAYS = 14;
/** 保守の承認の期限が近いと、補佐（開発担当）のホームに知らせる日数 */
const DB_MAINT_APPROVAL_WARN_DAYS = 3;
/** ログインで変わる利用者の列（今の DB から写す。2 段階認証のコードの使い回しを防ぐ・ログインの状態を保つ） */
const DB_MAINT_USER_VOLATILE_COLUMNS = ['failed_count', 'locked_until', 'totp_last_step', 'session_version', 'password_hash'];
/** 今の DB から写す app_state の名前 */
const DB_MAINT_APP_STATE_NAMES = ['maintenance', 'housekeeping'];
/** サーバーに残す写しの数（落としたあとは要らない。手元には道具で 3 世代残す） */
const DB_MAINT_SERVER_EXPORT_KEEP = 3;
/** 変わる中身の見本を、表ごとに何行まで出すか */
const DB_MAINT_DIFF_SAMPLE_COUNT = 20;

/** 表を業務の言葉で（無いものは表の名前のまま） */
const DB_MAINT_TABLE_LABELS = [
    'users' => '利用者', 'departments' => '課', 'department_reviewers' => '課の確認者・課長', 'department_admins' => '課の項目を管理できる人',
    'report_fields' => '報告の項目', 'report_field_options' => '項目の選択肢', 'projects' => '案件', 'report_records' => '報告',
    'report_projects' => '報告の案件', 'report_field_values' => '報告の値', 'report_record_fields' => '報告の様式の控え',
    'report_value_history' => '報告の変更履歴', 'report_status_history' => '報告の状態の履歴', 'report_reviews' => 'チェック',
    'report_field_comments' => 'コメント', 'report_comment_history' => 'コメントの直す前の文', 'adhoc_requests' => '臨時の調査',
    'support_requests' => '要望・依頼', 'support_request_messages' => '要望・依頼のやり取り', 'faq_entries' => 'よくある質問',
    'update_notices' => '更新のお知らせ', 'goal_sheets' => '目標管理シート', 'tanka_sheets' => '単価改定申請書', 'expense_sheets' => '通勤定期代の精算書',
    'user_backup_codes' => '予備のコード', 'conduct_alerts' => '困った書き込みの知らせ',
];

/** 表のある DB か */
function db_maint_is_supported(): bool
{
    return db_val("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'db_maint_keys'") !== null;
}

/** 写し・取り込みのファイルを置く場所（app/maintenance/。Web からは .htaccess で拒否、FTP で取れる） */
function db_maint_directory(): string
{
    $directory = APP_DIR . '/maintenance';
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('保守のファイルの置き場所を作れません: app/maintenance');
    }
    return $directory;
}

/** サーバーの暗号化用の鍵の組（初めて使うときに app/keys/maint_server.pem を作る。リポジトリには入れない） */
function db_maint_server_keypair(): array
{
    $keyPath = (string) cfg('key_dir') . '/maint_server.pem';
    if (!is_file($keyPath)) {
        $keyPair = db_maint_rsa_keypair();
        if (!is_dir(dirname($keyPath))) {
            mkdir(dirname($keyPath), 0700, true);
        }
        file_put_contents($keyPath, $keyPair['private'], LOCK_EX);
        @chmod($keyPath, 0600);
    }
    $privatePem = (string) file_get_contents($keyPath);
    $privateKey = openssl_pkey_get_private($privatePem);
    if ($privateKey === false) {
        throw new RuntimeException('サーバーの保守の鍵が読めません: app/keys/maint_server.pem');
    }
    return ['private' => $privatePem, 'public' => (string) openssl_pkey_get_details($privateKey)['key']];
}

/**
 * 使える鍵（写しを読める・取り込みの署名に使える）。取り消していない・持ち主が有効で凍結していない鍵のうち、
 * 持ち主がシステム管理者の鍵と、持ち主が補佐（開発担当）で鍵が承認済み・保守の承認が有効な鍵（K-091）
 */
function db_maint_active_keys(): array
{
    $usableKeyList = [];
    foreach (db_all(
        'SELECT k.*, u.login_id, u.display_name, u.is_admin, u.is_admin_deputy, u.is_admin_deputy_lead FROM db_maint_keys k JOIN users u ON u.id = k.user_id
          WHERE k.revoked_at IS NULL AND u.is_active = 1 AND u.frozen_at IS NULL ORDER BY k.id'
    ) as $keyRow) {
        if ((int) $keyRow['is_admin'] === 1
            || ((int) $keyRow['is_admin_deputy_lead'] === 1 && $keyRow['approved_at'] !== null && db_maint_active_approval((int) $keyRow['user_id']) !== null)) {
            $usableKeyList[] = $keyRow;
        }
    }
    return $usableKeyList;
}

/**
 * DB の参考情報（補佐（開発担当）・システム管理者の画面。K-092）。数と大きさだけで、行の中身は出さない。
 *
 * @return array{fileBytes: int, walBytes: int, sqliteVersion: string, pageSize: int, pageCount: int, freePageCount: int, journalMode: string,
 *               tableList: array<int, array{name: string, label: string, rowCount: int, columnCount: int}>, totalRowCount: int}
 */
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

/** 補佐（開発担当）の有効な保守の承認（取り消していない・期限の前のいちばん新しいもの）。無ければ null */
function db_maint_active_approval(int $leadUserId): ?array
{
    if (db_val("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'db_maint_approvals'") === null) {
        return null;
    }
    return db_one(
        'SELECT a.*, u.display_name AS approver_name FROM db_maint_approvals a LEFT JOIN users u ON u.id = a.approved_by
          WHERE a.lead_user_id = ? AND a.revoked_at IS NULL AND a.expires_at > ? ORDER BY a.id DESC LIMIT 1',
        [$leadUserId, now()]
    );
}

/** 今の補佐（開発担当）（有効な人。いなければ null） */
function db_maint_lead_user(): ?array
{
    return db_one('SELECT * FROM users WHERE is_admin_deputy_lead = 1 AND is_active = 1 ORDER BY id LIMIT 1');
}

/** 保守の承認を出せる人か（システム管理者か、ふつうの補佐。補佐（開発担当）本人は出せない。凍結中は出せない） */
function db_maint_can_approve(array $user): bool
{
    return (is_admin($user) || (is_admin_deputy($user) && !is_admin_deputy_lead($user))) && ($user['frozen_at'] ?? null) === null;
}

/** 承認待ちの鍵（補佐（開発担当）が登録して、まだ承認していないもの） */
function db_maint_pending_keys(): array
{
    if (!db_maint_is_supported()) {
        return [];
    }
    return db_all(
        'SELECT k.*, u.login_id, u.display_name FROM db_maint_keys k JOIN users u ON u.id = k.user_id
          WHERE k.revoked_at IS NULL AND k.approved_at IS NULL AND u.is_admin = 0 AND u.is_active = 1 ORDER BY k.id'
    );
}

/** 鍵を承認する（承認待ちの、補佐（開発担当）の鍵だけ） */
function db_maint_approve_key(array $approver, int $keyRowId): bool
{
    $keyRow = db_one('SELECT k.* FROM db_maint_keys k JOIN users u ON u.id = k.user_id WHERE k.id = ? AND k.revoked_at IS NULL AND k.approved_at IS NULL AND u.is_admin = 0',
        [$keyRowId]);
    if ($keyRow === null || (int) $keyRow['user_id'] === (int) $approver['id']) {
        return false;
    }
    db_exec('UPDATE db_maint_keys SET approved_at = ?, approved_by = ? WHERE id = ?', [now(), (int) $approver['id'], $keyRowId]);
    db_maint_event('key_approve', (int) $approver['id'], '補佐（開発担当）の鍵 ' . db_maint_fingerprint((string) $keyRow['key_id']) . '（' . $keyRow['label'] . '）を承認');
    return true;
}

/** 補佐（開発担当）に保守の承認を出す（14 日）。出した承認の期限を返す（補佐（開発担当）がいなければ null） */
function db_maint_grant_approval(array $approver): ?string
{
    $leadUser = db_maint_lead_user();
    if ($leadUser === null || (int) $leadUser['id'] === (int) $approver['id']) {
        return null;
    }
    $expiresAt = date('Y-m-d H:i:s', time() + DB_MAINT_APPROVAL_DAYS * 86400);
    db_exec('INSERT INTO db_maint_approvals (lead_user_id, approved_by, approved_at, expires_at) VALUES (?, ?, ?, ?)',
        [(int) $leadUser['id'], (int) $approver['id'], now(), $expiresAt]);
    db_maint_event('approval_grant', (int) $approver['id'], '補佐（開発担当）' . $leadUser['display_name'] . ' さんに保守の承認を出した（' . display_datetime($expiresAt) . ' まで）');
    return $expiresAt;
}

/** 保守の承認を取り消す（有効なものをすべて） */
function db_maint_revoke_approval(array $approver): int
{
    $leadUser = db_maint_lead_user();
    if ($leadUser === null) {
        return 0;
    }
    $revokedCount = db_exec('UPDATE db_maint_approvals SET revoked_at = ?, revoked_by = ? WHERE lead_user_id = ? AND revoked_at IS NULL AND expires_at > ?',
        [now(), (int) $approver['id'], (int) $leadUser['id'], now()]);
    if ($revokedCount > 0) {
        db_maint_event('approval_revoke', (int) $approver['id'], '補佐（開発担当）' . $leadUser['display_name'] . ' さんの保守の承認を取り消した');
    }
    return $revokedCount;
}

/** 保守の承認の履歴（新しい順） */
function db_maint_approval_history(int $limit = 10): array
{
    return db_all(
        'SELECT a.*, l.display_name AS lead_name, g.display_name AS approver_name, r.display_name AS revoker_name FROM db_maint_approvals a
           JOIN users l ON l.id = a.lead_user_id JOIN users g ON g.id = a.approved_by LEFT JOIN users r ON r.id = a.revoked_by
          ORDER BY a.id DESC LIMIT ' . max(1, $limit)
    );
}

/** 行ったことを残す（管理者・補佐全員のホームに 7 日出す。記録にも残す） */
function db_maint_event(string $kind, int $userId, string $detailText): void
{
    db_exec('INSERT INTO db_maint_events (kind, user_id, detail, created_at) VALUES (?, ?, ?, ?)', [$kind, $userId, mb_substr($detailText, 0, 300), now()]);
    audit_log('admin', 'db_maint:' . $kind . ';' . mb_substr($detailText, 0, 120));
}

/** ホームに出す、直近 7 日の保守の記録 */
function db_maint_recent_events(): array
{
    if (!db_maint_is_supported()) {
        return [];
    }
    return db_all('SELECT e.*, u.display_name FROM db_maint_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.created_at > ? ORDER BY e.id DESC LIMIT 20',
        [date('Y-m-d H:i:s', time() - 7 * 86400)]);
}

/**
 * パスワードと 2 段階認証のコード（6 桁。予備のコードは不可）を確かめる。誤りの文の一覧を返す
 */
function db_maint_reauth(array $user): array
{
    $errorTextList = [];
    $user = db_one('SELECT * FROM users WHERE id = ?', [(int) $user['id']]) ?? $user;
    if (!password_verify(post_str('operator_password', false), (string) $user['password_hash'])) {
        $errorTextList[] = msg('パスワードが違います');
    }
    $codeText = (string) preg_replace('/[\s-]/', '', post_str('operator_code'));
    if (preg_match('/\A\d{6}\z/', $codeText) !== 1) {
        $errorTextList[] = msg('2 段階認証のアプリの 6 桁のコードを入れてください（予備のコードは使えません）');
    } elseif (!$errorTextList && !auth_verify_second_factor($user, $codeText)) {
        $errorTextList[] = msg('2 段階認証のコードが違います（同じコードは 2 回使えません。次のコードを待ってください）');
    }
    return $errorTextList;
}

/** 鍵を登録する（公開鍵の文字と、端末の名前） */
function db_maint_register_key(array $user, string $publicKeyText, string $labelText): array
{
    $parsed = db_maint_parse_public_key($publicKeyText);
    if ($parsed === null) {
        return ['error' => msg('公開鍵の形が違います。道具の keygen か pubkey で出た「rkm1:」で始まる文字を、そのまま貼ってください')];
    }
    if (db_val('SELECT 1 FROM db_maint_keys WHERE key_id = ?', [$parsed['key_id']]) !== null) {
        return ['error' => msg('この鍵は、もう登録されています（取り消した鍵は登録し直せません。道具で作り直してください）')];
    }
    // システム管理者の鍵は登録してすぐ使える。補佐（開発担当）の鍵は承認待ち（K-091）
    $isAdminKey = is_admin($user);
    db_exec('INSERT INTO db_maint_keys (user_id, label, key_id, enc_pub, sign_pub, created_at, approved_at, approved_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [(int) $user['id'], $labelText, $parsed['key_id'], $parsed['enc_pub'], $parsed['sign_pub'], now(), $isAdminKey ? now() : null, $isAdminKey ? (int) $user['id'] : null]);
    db_maint_event('key_add', (int) $user['id'], '鍵 ' . db_maint_fingerprint($parsed['key_id']) . '（' . $labelText . '）を登録' . ($isAdminKey ? '' : '（承認待ち）'));
    return ['fingerprint' => db_maint_fingerprint($parsed['key_id'])];
}

/** 鍵を取り消す（システム管理者はすべての鍵、補佐（開発担当）は自分の鍵だけ） */
function db_maint_revoke_key(array $user, int $keyRowId): bool
{
    $keyRow = db_one('SELECT * FROM db_maint_keys WHERE id = ? AND revoked_at IS NULL', [$keyRowId]);
    if ($keyRow === null || (!is_admin($user) && (int) $keyRow['user_id'] !== (int) $user['id'])) {
        return false;
    }
    db_exec('UPDATE db_maint_keys SET revoked_at = ? WHERE id = ?', [now(), $keyRowId]);
    db_maint_event('key_revoke', (int) $user['id'], '鍵 ' . db_maint_fingerprint((string) $keyRow['key_id']) . '（' . $keyRow['label'] . '）を取り消し');
    return true;
}

// ---- DB の中身の見比べ -----------------------------------------------------

/** 表の一覧（SQLite の内部の表を除く） */
function db_maint_table_names(PDO $pdo, string $schemaName = 'main'): array
{
    return array_column($pdo->query("SELECT name FROM {$schemaName}.sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC), 'name');
}

/** 表の列の名前 */
function db_maint_column_names(PDO $pdo, string $tableName, string $schemaName = 'main'): array
{
    return array_column($pdo->query('PRAGMA ' . $schemaName . '.table_info(' . $pdo->quote($tableName) . ')')->fetchAll(PDO::FETCH_ASSOC), 'name');
}

/**
 * 表ごとの行の印（rowid => 行の SHA-256）。変わってよい表・列は除く。
 *
 * @return array<string, array<int, string>>
 */
function db_maint_row_hashes(PDO $pdo): array
{
    $hashByTable = [];
    foreach (db_maint_table_names($pdo) as $tableName) {
        if (in_array($tableName, DB_MAINT_VOLATILE_TABLES, true)) {
            continue;
        }
        $columnList = db_maint_column_names($pdo, $tableName);
        if ($tableName === 'users') {
            $columnList = array_values(array_diff($columnList, DB_MAINT_USER_VOLATILE_COLUMNS));
        }
        $quotedColumns = implode(', ', array_map(function (string $columnName): string { return '"' . str_replace('"', '""', $columnName) . '"'; }, $columnList));
        $hashByTable[$tableName] = [];
        foreach ($pdo->query('SELECT rowid AS rk_rowid, ' . $quotedColumns . ' FROM "' . str_replace('"', '""', $tableName) . '" ORDER BY rowid')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rowId = (int) $row['rk_rowid'];
            unset($row['rk_rowid']);
            $hashByTable[$tableName][$rowId] = hash('sha256', (string) json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
        }
    }
    return $hashByTable;
}

/** 表ごとの印をまとめた値（写しを作ったときと、取り込むときの今の DB を比べる） */
function db_maint_table_fingerprints(PDO $pdo): array
{
    $fingerprintByTable = [];
    foreach (db_maint_row_hashes($pdo) as $tableName => $hashByRowId) {
        $fingerprintByTable[$tableName] = hash('sha256', (string) json_encode($hashByRowId));
    }
    return $fingerprintByTable;
}

/** 表を業務の言葉で */
function db_maint_table_label(string $tableName): string
{
    return DB_MAINT_TABLE_LABELS[$tableName] ?? $tableName;
}

/** DB のファイルを開く（取り込む前の確かめ用。WAL にしない） */
function db_maint_open_file(string $databasePath): PDO
{
    $pdo = new PDO('sqlite:' . $databasePath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $pdo;
}

/** 動いている DB の、ひとまとまりの写しのファイルを作る（VACUUM INTO） */
function db_maint_snapshot(string $targetPath): void
{
    if (is_file($targetPath)) {
        unlink($targetPath);
    }
    db()->exec('VACUUM INTO ' . db()->quote($targetPath));
    @chmod($targetPath, 0600);
}

// ---- 写し -------------------------------------------------------------

/** 写しのファイル（新しい順） */
function db_maint_export_files(): array
{
    $pathList = glob(db_maint_directory() . '/*.rkx') ?: [];
    rsort($pathList);
    return $pathList;
}

/** 写しを作る。作った写しの番号を返す（鍵が 1 つも無ければ null） */
function db_maint_create_export(array $user): ?string
{
    $activeKeyList = db_maint_active_keys();
    if (!$activeKeyList) {
        return null;
    }
    $exportCode = 'X' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(2)));
    $directory = db_maint_directory();
    $snapshotPath = $directory . '/tmp_' . bin2hex(random_bytes(8)) . '.sqlite';
    db_maint_snapshot($snapshotPath);
    try {
        $snapshotPdo = db_maint_open_file($snapshotPath);
        $fingerprintByTable = db_maint_table_fingerprints($snapshotPdo);
        $snapshotPdo = null;
        $recipientList = array_map(function (array $keyRow): array { return ['key_id' => (string) $keyRow['key_id'], 'enc_pub' => (string) $keyRow['enc_pub']]; }, $activeKeyList);
        $exportBytes = db_maint_build_export((string) file_get_contents($snapshotPath), $exportCode, db_maint_server_keypair()['public'], $recipientList, now());
    } finally {
        @unlink($snapshotPath);
    }
    $exportPath = $directory . '/' . $exportCode . '.rkx';
    file_put_contents($exportPath, $exportBytes, LOCK_EX);
    @chmod($exportPath, 0600);
    db_exec('INSERT INTO db_maint_exports (export_code, created_by, key_ids, fingerprint_json, created_at) VALUES (?, ?, ?, ?, ?)',
        [$exportCode, (int) $user['id'], implode(',', array_column($recipientList, 'key_id')), json_encode($fingerprintByTable), now()]);
    foreach (array_slice(db_maint_export_files(), DB_MAINT_SERVER_EXPORT_KEEP) as $oldExportPath) {
        @unlink($oldExportPath);
    }
    db_maint_event('export', (int) $user['id'], '写し ' . $exportCode . '.rkx を作成（読める鍵 ' . count($recipientList) . ' つ）');
    return $exportCode;
}

// ---- DB の形を新しくする・控え --------------------------------------------

/** DB の形を新しくする（先にサーバーに控えを作る）。出た行を返す */
function db_maint_migrate(array $user): array
{
    $backupPath = backup_create();
    // 表の作り直し（migrate.php と同じ。外部キーを止めるので、トランザクションの外で先に流す）。前は画面のボタンでは流していなかった
    $logLineList = schema_rebuild_tables(db());
    $logLineList = array_merge($logLineList, tx(function (PDO $pdo): array {
        return schema_ensure($pdo);
    }));
    db_maint_event('migrate', (int) $user['id'], 'DB の形を新しくした（' . count($logLineList) . ' 行。控え ' . basename($backupPath) . '）');
    return $logLineList;
}

// ---- 取り込み ----------------------------------------------------------

/** 上げてある取り込みのファイルの名前（新しい順） */
function db_maint_import_files(): array
{
    $nameList = array_map('basename', glob(db_maint_directory() . '/*.rki') ?: []);
    rsort($nameList);
    return $nameList;
}

/**
 * 取り込みのファイルを確かめる（入れ替えはしない）。確かめに使った DB のファイル（tmp_…）は呼んだ側が消す。
 *
 * @return array{problems: string[], header: array, signer: ?array, export: ?array, diff: array, temp_path: ?string}
 */
function db_maint_inspect_import(string $fileName): array
{
    $result = ['problems' => [], 'header' => [], 'signer' => null, 'export' => null, 'diff' => [], 'temp_path' => null];
    if (preg_match('/\A[A-Za-z0-9._-]+\.rki\z/', $fileName) !== 1 || !in_array($fileName, db_maint_import_files(), true)) {
        $result['problems'][] = msg('取り込みのファイルが見つかりません（app/maintenance/ に .rki を上げてください）');
        return $result;
    }
    try {
        $import = db_maint_read_import((string) file_get_contents(db_maint_directory() . '/' . $fileName));
    } catch (RuntimeException $readError) {
        $result['problems'][] = $readError->getMessage();
        return $result;
    }
    $result['header'] = $import['header'];
    // 署名: 有効な鍵（システム管理者のもの）で署名されているか
    foreach (db_maint_active_keys() as $keyRow) {
        if ((string) $keyRow['key_id'] === (string) $import['header']['signer_key_id']) {
            $result['signer'] = $keyRow;
        }
    }
    if ($result['signer'] === null) {
        $result['problems'][] = msg('署名した鍵が、登録された有効な鍵ではありません（取り消した鍵・登録していない鍵）');
        return $result;
    }
    if (!db_maint_verify_import($import, (string) $result['signer']['sign_pub'])) {
        $result['problems'][] = msg('署名が合いません（ファイルが書き換えられています）');
        return $result;
    }
    // どの写しから作ったか: いちばん新しい写しで、まだ取り込んでいないもの
    $result['export'] = db_one('SELECT * FROM db_maint_exports WHERE export_code = ?', [(string) $import['header']['base_export_code']]);
    $latestExportCode = db_val('SELECT export_code FROM db_maint_exports ORDER BY id DESC LIMIT 1');
    if ($result['export'] === null) {
        $result['problems'][] = msg('もとにした写しが、このサーバーの記録にありません');
        return $result;
    }
    if ((string) $latestExportCode !== (string) $result['export']['export_code']) {
        $result['problems'][] = msg('もとにした写しより新しい写しがあります。いちばん新しい写しから作り直してください');
    }
    if ($result['export']['imported_at'] !== null) {
        $result['problems'][] = msg('もとにした写しからは、もう取り込みました（同じ写しから 2 回は取り込めません）');
    }
    try {
        $databaseBytes = db_maint_open_import($import, db_maint_server_keypair()['private']);
    } catch (RuntimeException $openError) {
        $result['problems'][] = $openError->getMessage();
        return $result;
    }
    $tempPath = db_maint_directory() . '/tmp_' . bin2hex(random_bytes(8)) . '.sqlite';
    file_put_contents($tempPath, $databaseBytes, LOCK_EX);
    @chmod($tempPath, 0600);
    $result['temp_path'] = $tempPath;
    try {
        $importedPdo = db_maint_open_file($tempPath);
        $integrityText = (string) $importedPdo->query('PRAGMA integrity_check')->fetchColumn();
        if ($integrityText !== 'ok') {
            $result['problems'][] = msg('取り込む DB が壊れています（{detail}）', ['detail' => mb_substr($integrityText, 0, 80)]);
            return $result;
        }
        $foreignKeyProblemCount = count($importedPdo->query('PRAGMA foreign_key_check')->fetchAll());
        $currentForeignKeyProblemCount = count(db()->query('PRAGMA foreign_key_check')->fetchAll());
        if ($foreignKeyProblemCount > $currentForeignKeyProblemCount) {
            $result['problems'][] = msg('取り込む DB に、つながりの切れた行が {count} 行あります（今の DB より多い）', ['count' => $foreignKeyProblemCount - $currentForeignKeyProblemCount]);
        }
        // DB の形が同じか（DB の形を新しくするのは、サーバーのボタンで行う）
        foreach (db_maint_table_names(db()) as $tableName) {
            $currentColumns = db_maint_column_names(db(), $tableName);
            $importedColumns = in_array($tableName, db_maint_table_names($importedPdo), true) ? db_maint_column_names($importedPdo, $tableName) : [];
            sort($currentColumns);
            sort($importedColumns);
            if ($currentColumns !== $importedColumns) {
                $result['problems'][] = msg('DB の形が今の DB と違います（{table}）。DB の形を新しくするのは「DB の形を新しくする」ボタンで行い、そのあとで写しを作り直してください', ['table' => db_maint_table_label($tableName)]);
                return $result;
            }
        }
        // 写しを作ったあとで、サーバーの DB が変わっていないか（管理者のログイン・閲覧で変わる表と列は見ない）
        $exportFingerprintByTable = json_decode((string) $result['export']['fingerprint_json'], true) ?: [];
        $currentHashByTable = db_maint_row_hashes(db());
        foreach ($currentHashByTable as $tableName => $hashByRowId) {
            if (($exportFingerprintByTable[$tableName] ?? null) !== hash('sha256', (string) json_encode($hashByRowId))) {
                $result['problems'][] = msg('写しを作ったあとで、サーバーの「{table}」が変わっています。写しを作り直してから作業してください', ['table' => db_maint_table_label($tableName)]);
            }
        }
        // 変わる中身（今の DB → 取り込む DB）
        $importedHashByTable = db_maint_row_hashes($importedPdo);
        foreach ($importedHashByTable as $tableName => $importedHashByRowId) {
            $currentHashByRowId = $currentHashByTable[$tableName] ?? [];
            $addedRowIdList = array_keys(array_diff_key($importedHashByRowId, $currentHashByRowId));
            $removedRowIdList = array_keys(array_diff_key($currentHashByRowId, $importedHashByRowId));
            $changedRowIdList = [];
            foreach (array_intersect_key($importedHashByRowId, $currentHashByRowId) as $rowId => $rowHash) {
                if ($currentHashByRowId[$rowId] !== $rowHash) {
                    $changedRowIdList[] = $rowId;
                }
            }
            if (!$addedRowIdList && !$removedRowIdList && !$changedRowIdList) {
                continue;
            }
            $sampleList = [];
            foreach (array_slice($changedRowIdList, 0, DB_MAINT_DIFF_SAMPLE_COUNT) as $rowId) {
                $quotedTable = '"' . str_replace('"', '""', $tableName) . '"';
                $currentRow = db_one('SELECT * FROM ' . $quotedTable . ' WHERE rowid = ?', [$rowId]) ?? [];
                $importedStatement = $importedPdo->prepare('SELECT * FROM ' . $quotedTable . ' WHERE rowid = ?');
                $importedStatement->execute([$rowId]);
                $importedRow = $importedStatement->fetch() ?: [];
                $changedColumnList = [];
                foreach ($importedRow as $columnName => $importedValue) {
                    if (($currentRow[$columnName] ?? null) !== $importedValue && !in_array($columnName, $tableName === 'users' ? DB_MAINT_USER_VOLATILE_COLUMNS : [], true)) {
                        $isEncrypted = substr((string) $columnName, -4) === '_enc' || ($columnName === 'value_text' && (int) ($importedRow['is_encrypted'] ?? 0) === 1);
                        $changedColumnList[] = ['column' => (string) $columnName, 'before' => $isEncrypted ? '（暗号化）' : mb_strimwidth((string) ($currentRow[$columnName] ?? ''), 0, 60, '…', 'UTF-8'),
                                                'after' => $isEncrypted ? '（暗号化）' : mb_strimwidth((string) $importedValue, 0, 60, '…', 'UTF-8')];
                    }
                }
                $sampleList[] = ['row_id' => $rowId, 'columns' => $changedColumnList];
            }
            $result['diff'][] = ['table' => $tableName, 'label' => db_maint_table_label($tableName), 'added' => count($addedRowIdList), 'removed' => count($removedRowIdList),
                                 'changed' => count($changedRowIdList), 'samples' => $sampleList];
        }
    } finally {
        $importedPdo = null;
    }
    return $result;
}

/**
 * 入れ替える DB のファイル（$newPath）に、今の DB から引き継ぐものを写す
 * （写しを作ったあとの記録・ログインの状態・保守の鍵と記録。管理者のログイン・閲覧で変わるもの）
 */
function db_maint_carry_over(string $newPath): void
{
    $newPdo = db_maint_open_file($newPath);
    $newPdo->exec('ATTACH DATABASE ' . $newPdo->quote((string) cfg('db_path')) . ' AS live');
    $newPdo->beginTransaction();
    $quote = function (string $name): string { return '"' . str_replace('"', '""', $name) . '"'; };
    $liveTableList = db_maint_table_names($newPdo, 'live');
    foreach (array_merge(DB_MAINT_APPEND_TABLES, DB_MAINT_REPLACE_TABLES) as $tableName) {
        if (!in_array($tableName, $liveTableList, true) || !in_array($tableName, db_maint_table_names($newPdo), true)) {
            continue;
        }
        $commonColumns = implode(', ', array_map($quote, array_values(array_intersect(db_maint_column_names($newPdo, $tableName), db_maint_column_names($newPdo, $tableName, 'live')))));
        if (in_array($tableName, DB_MAINT_APPEND_TABLES, true)) {
            $newPdo->exec('INSERT INTO main.' . $quote($tableName) . ' (' . $commonColumns . ') SELECT ' . $commonColumns . ' FROM live.' . $quote($tableName)
                . ' WHERE rowid > (SELECT COALESCE(MAX(rowid), 0) FROM main.' . $quote($tableName) . ')');
        } else {
            $newPdo->exec('DELETE FROM main.' . $quote($tableName));
            $newPdo->exec('INSERT INTO main.' . $quote($tableName) . ' (' . $commonColumns . ') SELECT ' . $commonColumns . ' FROM live.' . $quote($tableName));
        }
    }
    foreach (DB_MAINT_USER_VOLATILE_COLUMNS as $columnName) {
        $newPdo->exec('UPDATE main.users SET ' . $quote($columnName) . ' = (SELECT l.' . $quote($columnName) . ' FROM live.users l WHERE l.id = main.users.id)'
            . ' WHERE id IN (SELECT id FROM live.users)');
    }
    $placeholderList = implode(', ', array_fill(0, count(DB_MAINT_APP_STATE_NAMES), '?'));
    $newPdo->prepare('DELETE FROM main.app_state WHERE name IN (' . $placeholderList . ')')->execute(DB_MAINT_APP_STATE_NAMES);
    $newPdo->prepare('INSERT INTO main.app_state (name, value) SELECT name, value FROM live.app_state WHERE name IN (' . $placeholderList . ')')->execute(DB_MAINT_APP_STATE_NAMES);
    $newPdo->commit();
    $newPdo->exec('DETACH DATABASE live');
    if ((string) $newPdo->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
        throw new RuntimeException('引き継いだあとの DB が壊れています（入れ替えていません）');
    }
    $newPdo = null;
}

/** DB のファイルを入れ替える（つなぎを閉じ、-wal・-shm が残っていないことを確かめてから入れ替え、開き直して確かめる） */
function db_maint_swap_in(string $newPath): void
{
    $databasePath = (string) cfg('db_path');
    db_close();
    foreach (['-wal', '-shm'] as $suffix) {
        if (is_file($databasePath . $suffix)) {
            @unlink($databasePath . $suffix);   // 最後のつなぎを閉じたので、書き戻し済み（残っていれば古い）
        }
    }
    if (PHP_OS_FAMILY === 'Windows' && is_file($databasePath)) {
        unlink($databasePath);   // Windows は上書きの名前の変更ができない（開発・検証の環境だけ）
    }
    if (!rename($newPath, $databasePath)) {
        throw new RuntimeException('DB のファイルを入れ替えられません');
    }
    @chmod($databasePath, 0600);
    if ((string) db()->query('PRAGMA quick_check')->fetchColumn() !== 'ok') {
        throw new RuntimeException('入れ替えたあとの DB を確かめられません');
    }
}

/** 取り込む（確かめ直してから、控えを作って入れ替える）。問題があれば文の一覧を返す */
function db_maint_apply_import(array $user, string $fileName): array
{
    $inspection = db_maint_inspect_import($fileName);
    try {
        if ($inspection['problems'] || $inspection['temp_path'] === null) {
            return $inspection['problems'] ?: [msg('取り込めません')];
        }
        $beforePath = backup_directory() . '/before_import_' . date('Ymd_His') . '.sqlite';
        if (!is_dir(backup_directory())) {
            mkdir(backup_directory(), 0700, true);
        }
        db_maint_snapshot($beforePath);
        db_maint_carry_over($inspection['temp_path']);
        db_maint_swap_in($inspection['temp_path']);
        $inspection['temp_path'] = null;
        db_exec('UPDATE db_maint_exports SET imported_at = ? WHERE export_code = ?', [now(), (string) $inspection['export']['export_code']]);
        $doneDirectory = db_maint_directory() . '/done';
        if (!is_dir($doneDirectory)) {
            mkdir($doneDirectory, 0700, true);
        }
        @rename(db_maint_directory() . '/' . $fileName, $doneDirectory . '/' . $fileName);
        $changeSummary = implode('、', array_map(function (array $diffEntry): string {
            return $diffEntry['label'] . '（足す ' . $diffEntry['added'] . '・消す ' . $diffEntry['removed'] . '・変わる ' . $diffEntry['changed'] . '）';
        }, $inspection['diff']));
        db_maint_event('import', (int) $user['id'], $fileName . ' を取り込んだ（鍵 ' . db_maint_fingerprint((string) $inspection['signer']['key_id']) . '。'
            . ($changeSummary === '' ? '変わる行なし' : $changeSummary) . '。前の DB は ' . basename($beforePath) . '）');
        return [];
    } finally {
        if ($inspection['temp_path'] !== null) {
            @unlink($inspection['temp_path']);
        }
    }
}

/** 取り込む前の控え（新しい順） */
function db_maint_before_import_backups(): array
{
    $pathList = glob(backup_directory() . '/before_import_*.sqlite') ?: [];
    rsort($pathList);
    return $pathList;
}

/** 元に戻す（いちばん新しい「取り込む前の控え」に入れ替える。そのあとの記録などは引き継ぐ） */
function db_maint_revert(array $user): array
{
    $backupPathList = db_maint_before_import_backups();
    if (!$backupPathList) {
        return [msg('戻せる控えがありません')];
    }
    $sourcePath = $backupPathList[0];
    $tempPath = db_maint_directory() . '/tmp_' . bin2hex(random_bytes(8)) . '.sqlite';
    copy($sourcePath, $tempPath);
    try {
        $revertedPath = backup_directory() . '/reverted_' . date('Ymd_His') . '.sqlite';
        db_maint_snapshot($revertedPath);   // 戻す前（取り込んだあと）の DB も残す
        db_maint_carry_over($tempPath);
        db_maint_swap_in($tempPath);
        rename($sourcePath, $sourcePath . '.used');
        db_maint_event('revert', (int) $user['id'], basename($sourcePath) . ' に戻した（戻す前の DB は ' . basename($revertedPath) . '）');
        return [];
    } finally {
        if (is_file($tempPath)) {
            @unlink($tempPath);
        }
    }
}
