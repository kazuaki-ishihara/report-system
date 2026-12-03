<?php

declare(strict_types=1);

// ====================================================================
// 本番のデータの保守 第 1 段: 調べる入口（G-28・K-079。2026-12-01）
//   - エラーの記録（error_events）: エラーごとにお問い合わせ番号を付け、画面の場所・利用者・種類・場所・呼び出しの経路を残す
//   - システムの状態: 上げてある版・PHP の版と拡張・DB の大きさ・バックアップ・セッションの置き場所・定期実行・管理する人の最後のログイン
// 見られるのは、システム管理者と補佐（開発担当）だけ（has_admin_authority()）。ふつうのログインで、スマホ・タブレットでも見られる。
// 記録に、報告の中身・パスワード・問い合わせの文（URL の ? のあと）・関数の引数は入れない。
// ====================================================================

/** エラーの記録を残す日数（1 日 1 回の後片付けで消す） */
const ERROR_EVENT_KEEP_DAYS = 90;
/** 呼び出しの経路に残す段の数 */
const ERROR_EVENT_TRACE_DEPTH = 12;

/** 表のある DB か（migrate.php の前は false。そのときは app.log にだけ残す） */
function error_event_is_supported(): bool
{
    try {
        return db_val("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'error_events'") !== null;
    } catch (Throwable $databaseError) {
        return false;   // DB に届かないとき（エラーの原因が DB のこともある）
    }
}

/** お問い合わせ番号（例: E-1201-4F7K。電話でも伝えやすいよう、紛らわしい文字を除く） */
function error_event_new_code(): string
{
    $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $randomPart = '';
    for ($index = 0; $index < 4; $index++) {
        $randomPart .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return 'E-' . date('md') . '-' . $randomPart;
}

/** ファイルの場所を、app/ からの場所にする（サーバーのフォルダーの名前を記録や画面に出さない） */
function error_event_relative_path(string $filePath): string
{
    $normalizedPath = str_replace('\\', '/', $filePath);
    $rootPath = str_replace('\\', '/', dirname(APP_DIR)) . '/';
    return strpos($normalizedPath, $rootPath) === 0 ? substr($normalizedPath, strlen($rootPath)) : basename($normalizedPath);
}

/** 呼び出しの経路（関数の名前と場所だけ。引数は入れない） */
function error_event_trace_text(Throwable $error): string
{
    $lineList = [];
    foreach (array_slice($error->getTrace(), 0, ERROR_EVENT_TRACE_DEPTH) as $frame) {
        $functionName = (isset($frame['class']) ? $frame['class'] . ($frame['type'] ?? '::') : '') . ($frame['function'] ?? '?');
        $lineList[] = $functionName . '() ' . (isset($frame['file']) ? error_event_relative_path((string) $frame['file']) . ':' . (int) ($frame['line'] ?? 0) : '');
    }
    return implode("\n", $lineList);
}

/**
 * エラーを残す。お問い合わせ番号を返す（DB に残せなくても番号は作り、app.log に残す）。
 *
 * @param string $kind exception（処理の誤り）・fatal（時間切れ・メモリ不足など）
 */
function error_event_record(string $kind, string $className, string $message, string $filePath, int $lineNumber, string $traceText): string
{
    $inquiryCode = error_event_new_code();
    $requestPath = PHP_SAPI === 'cli' ? 'cli' : request_path_for_log();
    $userId = isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : null;
    $location = error_event_relative_path($filePath) . ':' . $lineNumber;
    app_log('ERROR [' . $inquiryCode . '] ' . $className . ': ' . $message . ' at ' . $location . ' path=' . $requestPath);
    if (error_event_is_supported()) {
        try {
            db_exec(
                'INSERT INTO error_events (inquiry_code, kind, request_method, request_path, user_id, error_class, error_message, location, trace_text, php_version, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$inquiryCode, $kind, PHP_SAPI === 'cli' ? 'CLI' : (string) ($_SERVER['REQUEST_METHOD'] ?? ''), $requestPath, $userId, $className,
                 mb_substr($message, 0, 1000), $location, $traceText, PHP_VERSION, now()]
            );
        } catch (Throwable $recordError) {
            app_log('WARN エラーの記録を DB に残せませんでした [' . $inquiryCode . ']: ' . $recordError->getMessage());
        }
    }
    return $inquiryCode;
}

/** 古いエラーの記録を消す（1 日 1 回の後片付け） */
function error_event_purge(): int
{
    if (!error_event_is_supported()) {
        return 0;
    }
    db_exec('DELETE FROM error_events WHERE created_at < ?', [date('Y-m-d H:i:s', time() - ERROR_EVENT_KEEP_DAYS * 86400)]);
    return (int) db_val('SELECT changes()');
}

/** お問い合わせ番号の形か（要望・依頼の欄・絞り込みで使う） */
function error_event_is_code(string $text): bool
{
    return preg_match('/\AE-\d{4}-[A-HJKMNP-Z2-9]{4}\z/', $text) === 1;
}

// ---- システムの状態 -----------------------------------------------------

/** 上げてある版（一式を作る道具が app/build_info.php に書く。開発の環境では無い） */
function system_build_info(): ?array
{
    $buildInfoPath = APP_DIR . '/build_info.php';
    if (!is_file($buildInfoPath)) {
        return null;
    }
    $buildInfo = include $buildInfoPath;
    return is_array($buildInfo) ? $buildInfo : null;
}

/**
 * 運用中の版の表示（管理のトップ・DB の保守・システムの状態で同じ文にする）。
 * $withBranch: ブランチの名前も出すか（管理のトップ・DB の保守・システムの状態では、管理者と補佐全員に出す。K-086）。
 */
function system_build_label(bool $withBranch): string
{
    $buildInfo = system_build_info();
    if ($buildInfo === null) {
        return '記録なし（一式の道具で上げた版ではありません。開発・検証の環境）';
    }
    $branchText = $withBranch && (string) ($buildInfo['branch'] ?? '') !== '' ? (string) $buildInfo['branch'] . '。' : '';
    return (string) ($buildInfo['commit'] ?? '?') . '（' . $branchText . '一式を作った日時 ' . (string) ($buildInfo['built_at'] ?? '?') . '）';
}

/**
 * システムの状態の画面の中身。
 *
 * @return array<int, array{label: string, value: string, is_problem: bool}>
 */
function system_status_rows(): array
{
    $rowList = [];
    $add = function (string $label, string $value, bool $isProblem = false) use (&$rowList): void {
        $rowList[] = ['label' => $label, 'value' => $value, 'is_problem' => $isProblem];
    };
    $add('上げてある版', system_build_label(true));
    $add('PHP の版', PHP_VERSION . (version_compare(PHP_VERSION, '8.3.0', '<') ? '（8.3 より古い。このシステムは 8.3 が前提）' : ''), version_compare(PHP_VERSION, '8.3.0', '<'));
    // 使っている拡張だけを出す（sodium は使わない。保守用の鍵の暗号と署名は openssl で行う。K-084）
    foreach (['pdo_sqlite' => 'DB（SQLite）', 'openssl' => '暗号化・保守用の鍵の暗号と署名', 'mbstring' => '日本語の文字', 'zip' => 'Excel の出力'] as $extensionName => $usage) {
        $isLoaded = extension_loaded($extensionName);
        $add('PHP の拡張: ' . $extensionName, ($isLoaded ? 'あり' : 'なし') . '（' . $usage . '）', !$isLoaded);
    }
    if (is_file(dirname(APP_DIR) . '/_boot.php')) {
        $add('app の置き場所', 'サイトのフォルダーの中（app/。Web からは .htaccess で拒否）');
    } elseif (is_file(dirname(APP_DIR) . '/public/_boot.php')) {
        $add('app の置き場所', '開発の配置（リポジトリの app/ と public/）');
    } else {
        $add('app の置き場所', 'サイトのフォルダーの外。ほかのサイトと共有していないか確かめる', true);
    }
    $backupState = backup_status();
    $add('DB の大きさ', backup_size_text((int) $backupState['databaseBytes']), (int) $backupState['databaseBytes'] === 0);
    $add('最後のバックアップ', $backupState['latestBackupAt'] === null ? 'まだありません（サーバーで backup.php を一度も流していない）'
        : display_datetime((string) $backupState['latestBackupAt']) . '（' . (int) $backupState['backupCount'] . ' 個）' . ($backupState['isStale'] ? '。古い（毎日の定期実行が動いていないかもしれない）' : ''),
        (bool) $backupState['isStale']);
    $sessionDirectory = (string) session_save_path();
    $add('セッションの置き場所', $sessionDirectory === '' ? 'PHP の既定の場所' : (strpos(str_replace('\\', '/', $sessionDirectory), str_replace('\\', '/', APP_DIR)) === 0 ? 'app/ の中（' . error_event_relative_path($sessionDirectory) . '）' : 'app/ の外（ほかのサイトと共通かもしれない）')
        . (is_writable($sessionDirectory === '' ? sys_get_temp_dir() : $sessionDirectory) ? '' : '。書き込めない'), $sessionDirectory === '' || !is_writable($sessionDirectory));
    $lastHousekeeping = db_val("SELECT value FROM app_state WHERE name = 'housekeeping'");
    $add('1 日 1 回の後片付けの最後', $lastHousekeeping === null ? 'まだ動いていない' : (string) $lastHousekeeping, $lastHousekeeping === null);
    $errorCount = error_event_is_supported() ? (int) db_val('SELECT COUNT(*) FROM error_events WHERE created_at > ?', [date('Y-m-d H:i:s', time() - 7 * 86400)]) : 0;
    $add('直近 7 日のエラー', error_event_is_supported() ? $errorCount . ' 件' : '記録の表がない（migrate.php の前）', $errorCount > 0 || !error_event_is_supported());
    foreach (db_all('SELECT id, login_id, display_name, is_admin, is_admin_deputy, is_admin_deputy_lead FROM users WHERE is_active = 1 AND (is_admin = 1 OR is_admin_deputy = 1) ORDER BY is_admin DESC, id') as $managerRow) {
        $lastLoginAt = db_val("SELECT MAX(created_at) FROM access_logs WHERE user_id = ? AND action = 'auth' AND target = 'login:ok'", [(int) $managerRow['id']]);
        $isOld = $lastLoginAt === null || strtotime((string) $lastLoginAt) < time() - 180 * 86400;
        $add('最後のログイン: ' . (string) $managerRow['login_id'] . '（' . system_role_label($managerRow) . '）', $lastLoginAt === null ? '記録なし' : display_datetime((string) $lastLoginAt) . ($isOld ? '（半年より前）' : ''), $isOld);
    }
    return $rowList;
}
