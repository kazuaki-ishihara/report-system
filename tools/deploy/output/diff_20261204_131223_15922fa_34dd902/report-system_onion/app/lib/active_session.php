<?php

declare(strict_types=1);

// ====================================================================
// アクセス中の利用者（G-28 §11。K-093）
//   ログインした人が画面を開くたびに、active_sessions に「利用者・ログインした日時・最後の操作の日時・端末の種類」を残す
//   （同じログインは 1 分に 1 回だけ書く）。ログアウトで消し、1 日より古いものは一覧を開いたときに片付ける。
//   一覧はシステム管理者と補佐の全員が見る。最後の操作から 15 分以内の人を「アクセス中」とする。
//   強制ログアウト: 理由・パスワード・2 段階認証のコードを入れて、その人のログインをすべて切る（users.session_version を上げる）。
//   記録に残し、本人のホームに 7 日知らせる（forced_logouts）。自分は切れない。ふつうの補佐は、システム管理者・補佐を切れない。
//   IP アドレス・開いている画面・報告の中身は残さない。
// ====================================================================

/** アクセス中とみなす、最後の操作からの分 */
const ACTIVE_SESSION_WINDOW_MINUTES = 15;
/** 同じログインの最後の操作を書き直す間隔（秒） */
const ACTIVE_SESSION_TOUCH_SECONDS = 60;
/** 強制ログアウトの知らせを、本人のホームに出す日数 */
const FORCED_LOGOUT_NOTICE_DAYS = 7;
/** 強制ログアウトの理由の長さ */
const FORCED_LOGOUT_REASON_MAX_LENGTH = 200;
/** 強制ログアウトを押してから、実際に切るまでの猶予（秒。その間に書いている報告を下書きに保存させる。K-095） */
const FORCED_LOGOUT_GRACE_SECONDS = 60;

/** 強制ログアウトの猶予の秒数（検証の環境では 0。見出し X-Verify-Grace で指定できる。maintenance_grace_seconds() と同じ） */
function forced_logout_grace_seconds(): int
{
    if (cfg('verify_mode') === true) {
        $headerText = (string) ($_SERVER['HTTP_X_VERIFY_GRACE'] ?? '');
        return preg_match('/\A\d{1,4}\z/', $headerText) === 1 ? (int) $headerText : 0;
    }
    return FORCED_LOGOUT_GRACE_SECONDS;
}

/**
 * 切る時刻が来た強制ログアウトを当てる（ログインの版を上げる。その人の記録も消す）。ログインの確かめのたびに呼ぶ（K-095）。
 * 定期の処理が使えない環境のため、その人の次の操作で当てる（どの端末から来ても、すべての端末のログインが切れる）
 */
function forced_logout_apply_due(int $userId): void
{
    if (!active_session_is_supported()
        || db_val('SELECT 1 FROM forced_logouts WHERE user_id = ? AND applied_at IS NULL AND logout_at <= ? LIMIT 1', [$userId, now()]) === null) {
        return;
    }
    tx(function () use ($userId): void {
        if (db_exec('UPDATE forced_logouts SET applied_at = ? WHERE user_id = ? AND applied_at IS NULL AND logout_at <= ?', [now(), $userId, now()]) > 0) {
            db_exec('UPDATE users SET session_version = session_version + 1, updated_at = ? WHERE id = ?', [now(), $userId]);
            db_exec('DELETE FROM active_sessions WHERE user_id = ?', [$userId]);
        }
    });
}

/** この人の強制ログアウトまでの残りの秒数（予告の間だけ。無ければ null。K-095） */
function forced_logout_pending_seconds(int $userId): ?int
{
    if (!active_session_is_supported()) {
        return null;
    }
    $logoutAtText = db_val('SELECT MIN(logout_at) FROM forced_logouts WHERE user_id = ? AND applied_at IS NULL', [$userId]);
    return $logoutAtText === null ? null : max(0, strtotime((string) $logoutAtText) - time());
}

/** 表があるか（DB の形を新しくする前の DB では無い） */
function active_session_is_supported(): bool
{
    static $isSupported = null;
    if ($isSupported === null) {
        $isSupported = db_val("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'active_sessions'") !== null;
    }
    return $isSupported;
}

/** 今のログインの鍵（セッションの ID のハッシュ。ID そのものは残さない） */
function active_session_key(): string
{
    return hash('sha256', session_id());
}

/** 今のログインの最後の操作を残す（ログインし終えた人だけ。1 分に 1 回だけ書く） */
function active_session_touch(array $user): void
{
    if (session_id() === '' || ($_SESSION['stage'] ?? '') !== 'full' || !active_session_is_supported()) {
        return;
    }
    if ((int) ($_SESSION['active_session_touched_at'] ?? 0) > time() - ACTIVE_SESSION_TOUCH_SECONDS) {
        return;
    }
    db_exec(
        'INSERT INTO active_sessions (session_key, user_id, login_at, last_seen_at, client_text) VALUES (?, ?, ?, ?, ?)
         ON CONFLICT(session_key) DO UPDATE SET user_id = excluded.user_id, last_seen_at = excluded.last_seen_at',
        [active_session_key(), (int) $user['id'], date('Y-m-d H:i:s', (int) ($_SESSION['login_at'] ?? time())), now(), support_request_client_text()]
    );
    $_SESSION['active_session_touched_at'] = time();
}

/** 今のログインの記録を消す（ログアウト） */
function active_session_forget(): void
{
    if (session_id() === '' || !active_session_is_supported()) {
        return;
    }
    db_exec('DELETE FROM active_sessions WHERE session_key = ?', [active_session_key()]);
}

/**
 * アクセス中の利用者（最後の操作から 15 分以内。新しい順）。1 日より古い記録は片付ける。
 *
 * @return array<int, array<string, int|string|null>>
 */
function active_session_list(): array
{
    db_exec('DELETE FROM active_sessions WHERE last_seen_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    return db_all(
        'SELECT s.user_id, s.login_at, s.last_seen_at, s.client_text, u.display_name,
                (SELECT MIN(f.logout_at) FROM forced_logouts f WHERE f.user_id = s.user_id AND f.applied_at IS NULL) AS pending_logout_at, u.login_id, u.role_title, u.is_admin, u.is_admin_deputy, u.is_admin_deputy_lead,
                d.name AS department_name
           FROM active_sessions s JOIN users u ON u.id = s.user_id LEFT JOIN departments d ON d.id = u.department_id
          WHERE s.last_seen_at >= ? AND u.is_active = 1
          ORDER BY s.last_seen_at DESC',
        [date('Y-m-d H:i:s', time() - ACTIVE_SESSION_WINDOW_MINUTES * 60)]
    );
}

/**
 * メンテナンス中にすると追い出される人の数（K-094）: ログインがまだ切れていない（最後の操作から自動ログアウトの時間まで）、
 * システム管理者・補佐でない有効な利用者の人数（同じ人の複数の端末は 1 人）。表が無ければ null
 */
function active_session_maintenance_target_count(): ?int
{
    if (!active_session_is_supported()) {
        return null;
    }
    return (int) db_val(
        'SELECT COUNT(DISTINCT s.user_id) FROM active_sessions s JOIN users u ON u.id = s.user_id
          WHERE s.last_seen_at >= ? AND u.is_active = 1 AND u.is_admin = 0 AND u.is_admin_deputy = 0',
        [date('Y-m-d H:i:s', time() - 60 * (int) cfg('session_idle_minutes'))]
    );
}

/** その人を強制ログアウトできるか（自分は不可。ふつうの補佐は、システム管理者・補佐を切れない） */
function active_session_can_force_logout(array $actor, array $target): bool
{
    if (!can_manage_system($actor) || (int) $actor['id'] === (int) $target['id']) {
        return false;
    }
    return has_admin_authority($actor) || !user_row_is_system_manager($target);
}

/**
 * 強制ログアウトする（その人のログインをすべて切る）。記録に残し、本人に知らせる。
 * 猶予（1 分）のあとに切る。その間、本人の報告の画面は入力を下書きに保存する（K-095）。猶予が 0 ならすぐ切る
 */
function active_session_force_logout(array $actor, array $target, string $reasonText, int $graceSeconds = 0): void
{
    $logoutAtText = date('Y-m-d H:i:s', time() + max(0, $graceSeconds));
    tx(function () use ($actor, $target, $reasonText, $logoutAtText): void {
        db_exec('INSERT INTO forced_logouts (user_id, actor_id, actor_name, actor_role, reason, created_at, logout_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [(int) $target['id'], (int) $actor['id'], (string) $actor['display_name'], system_role_label($actor), $reasonText, now(), $logoutAtText]);
    });
    forced_logout_apply_due((int) $target['id']);   // 猶予が 0 なら、ここで切る
    audit_log('admin', 'session:force_logout:' . (int) $target['id']);
}

/** 本人のホームに出す、強制ログアウトの知らせ（直近 7 日） */
function forced_logout_notices(int $userId): array
{
    if (!active_session_is_supported()) {
        return [];
    }
    return db_all('SELECT * FROM forced_logouts WHERE user_id = ? AND applied_at IS NOT NULL AND created_at >= ? ORDER BY id DESC LIMIT 5',
        [$userId, date('Y-m-d H:i:s', time() - FORCED_LOGOUT_NOTICE_DAYS * 86400)]);
}
