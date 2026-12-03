<?php

declare(strict_types=1);

// ====================================================================
// メンテナンス中の表示（便利機能 F。G-21 §7）
//   管理者・補佐が「メンテナンス中にする（何時まで・一言）」を切り替える。
//   その間、管理者・補佐以外の人には全画面に知らせを出し、保存などの操作（POST）を受け付けない。
//   時刻を過ぎたら自動で終わる。状態は app_state の maintenance（JSON）。
// ====================================================================

const MAINTENANCE_MESSAGE_MAX_LENGTH = 100;
/** 「メンテナンス中にする」を押してから、メンテナンス中になるまでの猶予（秒。その間に入力中の報告を下書きに保存させる。K-095） */
const MAINTENANCE_GRACE_SECONDS = 120;

/**
 * 猶予の秒数。検証の環境（verify_mode）では 0（今までの確かめは、押せばすぐメンテナンス中になる前提）。
 * 検証は見出し X-Verify-Grace で秒数を指定できる（猶予の動きを確かめるため）
 */
function maintenance_grace_seconds(): int
{
    if (cfg('verify_mode') === true) {
        $headerText = (string) ($_SERVER['HTTP_X_VERIFY_GRACE'] ?? '');
        return preg_match('/\A\d{1,4}\z/', $headerText) === 1 ? (int) $headerText : 0;
    }
    return MAINTENANCE_GRACE_SECONDS;
}

/** 保存してある状態（JSON）を読む。無ければ null */
function maintenance_stored_state(): ?array
{
    $storedValue = db_val("SELECT value FROM app_state WHERE name = 'maintenance'");
    $state = $storedValue === null ? null : json_decode((string) $storedValue, true);
    if (!is_array($state) || !isset($state['until']) || (string) $state['until'] <= now()) {
        return null;
    }
    return $state;
}

/**
 * メンテナンスの予告（押したあと、メンテナンス中になるまでの猶予の間。K-095）。猶予の間でなければ null。
 *
 * @return array{until: string, message: string, starts_at: string}|null
 */
function maintenance_pending_state(): ?array
{
    $state = maintenance_stored_state();
    if ($state === null || (string) ($state['starts_at'] ?? '') === '' || (string) $state['starts_at'] <= now()) {
        return null;
    }
    return ['until' => (string) $state['until'], 'message' => (string) ($state['message'] ?? ''), 'starts_at' => (string) $state['starts_at']];
}

/** メンテナンスの予告の文（全員の画面の上に出す。K-095） */
function maintenance_pending_notice_text(): string
{
    $pendingState = maintenance_pending_state();
    if ($pendingState === null) {
        return '';
    }
    return msg('{starts} からメンテナンスのため、保存などの操作ができなくなります（{until} まで）。書いている報告は、自動で下書きに保存します。',
        ['starts' => display_datetime($pendingState['starts_at']), 'until' => display_datetime($pendingState['until'])]);
}

/**
 * メンテナンス中になったあとの後回しの仕事（猶予があったときの、DB の暗号化した写し。K-084・K-095）。
 * 管理者・補佐の画面を開いたときに 1 回だけ行う（状態の印を先に外すので、2 回は作らない）
 */
function maintenance_run_deferred_tasks(array $user): void
{
    if (!can_manage_system($user) || maintenance_state() === null) {
        return;
    }
    $state = maintenance_stored_state();
    if ($state === null || empty($state['export_pending'])) {
        return;
    }
    $state['export_pending'] = false;
    $changedCount = db_exec("UPDATE app_state SET value = ? WHERE name = 'maintenance' AND value = ?",
        [json_encode($state, JSON_UNESCAPED_UNICODE), (string) db_val("SELECT value FROM app_state WHERE name = 'maintenance'")]);
    if ($changedCount !== 1) {
        return;
    }
    $startedUser = db_one('SELECT * FROM users WHERE id = ?', [(int) ($state['started_by'] ?? 0)]) ?? $user;
    try {
        $exportCode = db_maint_create_export($startedUser);
        if ($exportCode !== null) {
            flash('info', msg('DB の暗号化した写し {code}.rkx を作りました（DB の保守の画面）', ['code' => $exportCode]));
        }
    } catch (Throwable $exportError) {
        app_log('WARN DB の写しを作れませんでした: ' . $exportError->getMessage());
        flash('error', msg('DB の写しを作れませんでした。DB の保守の画面で「写しを作る」を押してください'));
    }
}

/**
 * 今のメンテナンスの状態。メンテナンス中でなければ（または時刻を過ぎていれば）null。
 *
 * @return array{until: string, message: string, started_by: int, started_at: string}|null
 */
function maintenance_state(): ?array
{
    static $cachedState = false;
    if ($cachedState !== false) {
        return $cachedState;
    }
    $state = maintenance_stored_state();
    // 猶予の間（始まる時刻の前）は、まだメンテナンス中ではない（保存できる。K-095）
    if ($state === null || ((string) ($state['starts_at'] ?? '') !== '' && (string) $state['starts_at'] > now())) {
        $cachedState = null;
        return null;
    }
    $cachedState = [
        'until'      => (string) $state['until'],
        'message'    => (string) ($state['message'] ?? ''),
        'started_by' => (int) ($state['started_by'] ?? 0),
        'started_at' => (string) ($state['started_at'] ?? ''),
    ];
    return $cachedState;
}

/** この人の操作をメンテナンスで止めるか（管理者・補佐は止めない） */
function maintenance_blocks(?array $user): bool
{
    return maintenance_state() !== null && ($user === null || !can_manage_system($user));
}

/** メンテナンスの知らせの文（画面の上に出す） */
function maintenance_notice_text(): string
{
    $state = maintenance_state();
    if ($state === null) {
        return '';
    }
    $noticeText = msg('メンテナンス中です（{until} まで）。この間は保存などの操作ができません。入力中の内容は、終わってから保存してください。',
        ['until' => display_datetime($state['until'])]);
    return $state['message'] !== '' ? $noticeText . "\n" . $state['message'] : $noticeText;
}

/**
 * ログインの画面に出す、メンテナンス中の知らせ（メンテナンス中は、管理者・補佐のほかはログインできない。ログインしている人も追い出す。2026-11-26 指示）。
 * メンテナンス中でなければ空。
 */
function maintenance_login_text(): string
{
    $state = maintenance_state();
    if ($state === null) {
        return '';
    }
    $noticeText = msg('メンテナンス中です（{until} まで）。この間は、システム管理者・補佐のほかはログインできません。終わってからログインしてください。',
        ['until' => display_datetime($state['until'])]);
    return $state['message'] !== '' ? $noticeText . "\n" . $state['message'] : $noticeText;
}

/**
 * メンテナンスを始める（$untilText は Y-m-d H:i:s）。猶予（秒）のあとにメンテナンス中になる（K-095）。
 * $isExportPending: メンテナンス中になったあとに、DB の暗号化した写しを作る（猶予があるとき。K-084）
 */
function maintenance_start(string $untilText, string $messageText, int $userId, int $graceSeconds = 0, bool $isExportPending = false): void
{
    db_exec(
        "INSERT INTO app_state (name, value) VALUES ('maintenance', ?) ON CONFLICT(name) DO UPDATE SET value = excluded.value",
        [json_encode(['until' => $untilText, 'message' => $messageText, 'started_by' => $userId, 'started_at' => now(),
                      'starts_at' => date('Y-m-d H:i:s', time() + max(0, $graceSeconds)), 'export_pending' => $isExportPending], JSON_UNESCAPED_UNICODE)]
    );
}

function maintenance_end(): void
{
    db_exec("DELETE FROM app_state WHERE name = 'maintenance'");
}
