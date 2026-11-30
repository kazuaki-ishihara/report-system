<?php

declare(strict_types=1);

// ====================================================================
// 管理のアカウントの点検（G-14 §6.12・K-080）
// システム管理者・補佐の「管理のアカウント」を、本人の「ふだんのアカウント」（報告を出す側）にひも付け、
// - 管理のアカウントにログインがあるたびに、ふだんのアカウントのホームに知らせる（まとめない）
// - 点検の依頼を、ふだんのアカウントのホームに出す（決まった間隔でシステムが出す・管理者と補佐（開発担当）が画面から出す）
// 本人が「心当たりがない」を押すと、管理のアカウントを凍結する（K-075 の凍結と同じ流れ）。
// 管理のアカウントが乗っ取られても、ふだんのアカウントは別のパスワードと 2 段階認証なので、知らせを消されない。
// ====================================================================

/** 決まった間隔で出す点検の依頼（日）。仮（K-080） */
const ADMIN_CHECK_INTERVAL_DAYS = 90;
/** 答えのない点検の依頼を、ほかの人に知らせるまでの日数 */
const ADMIN_CHECK_OVERDUE_DAYS = 14;
/** ホームに出すふだんのアカウントへの知らせの数（それより多いときは「ほか N 件」） */
const ADMIN_NOTICE_SHOWN_MAX = 10;

/** 列・表のある DB か（migrate.php の前は false。ログインの画面でも呼ぶので、無くても止まらないようにする） */
function admin_check_is_supported(): bool
{
    static $isSupported = null;
    if ($isSupported === null) {
        $isSupported = db_val("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'admin_account_checks'") !== null
            && strpos((string) db_val("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'security_notices'"), "'admin_report'") !== false;
    }
    return $isSupported;
}

/** ひも付けたふだんのアカウント（有効で、管理のアカウントでない人）。無ければ null */
function admin_check_personal_of(array $adminUser): ?array
{
    if (!admin_check_is_supported() || !user_row_is_system_manager($adminUser) || ($adminUser['personal_user_id'] ?? null) === null) {
        return null;
    }
    return db_one('SELECT * FROM users WHERE id = ? AND is_active = 1 AND is_admin = 0 AND is_admin_deputy = 0', [(int) $adminUser['personal_user_id']]);
}

/** このふだんのアカウントにひも付いた、有効な管理のアカウント */
function admin_check_admins_of(int $personalUserId): array
{
    if (!admin_check_is_supported()) {
        return [];
    }
    return db_all('SELECT * FROM users WHERE personal_user_id = ? AND is_active = 1 AND (is_admin = 1 OR is_admin_deputy = 1) ORDER BY id', [$personalUserId]);
}

/** ふだんのアカウントとして、ひも付けられる人（有効で、管理のアカウントでなく、ほかの管理のアカウントにひも付いていない人） */
function admin_check_link_candidates(int $adminUserId): array
{
    return db_all(
        'SELECT u.* FROM users u
          WHERE u.is_active = 1 AND u.is_admin = 0 AND u.is_admin_deputy = 0 AND u.id <> ?
            AND NOT EXISTS (SELECT 1 FROM users a WHERE a.personal_user_id = u.id AND a.id <> ?)
          ORDER BY u.display_name, u.id',
        [$adminUserId, $adminUserId]
    );
}

function admin_check_add_notice(int $adminUserId, int $personalUserId, string $kind, string $detail): void
{
    db_exec(
        'INSERT INTO admin_account_notices (admin_user_id, personal_user_id, kind, detail, created_at) VALUES (?, ?, ?, ?, ?)',
        [$adminUserId, $personalUserId, $kind, $detail, now()]
    );
}

/** 管理のアカウントにログインした: ふだんのアカウントに知らせる（ログインのたび。まとめない） */
function admin_check_notify_login(array $adminUser): void
{
    $personalUser = admin_check_personal_of($adminUser);
    if ($personalUser !== null) {
        admin_check_add_notice((int) $adminUser['id'], (int) $personalUser['id'], 'login', auth_device_label());
    }
}

/**
 * ふだんのアカウントをひも付ける・外す・付け替える（管理者と補佐（開発担当）。操作した人のパスワードと理由を確かめたあとで呼ぶ）。
 * 前のふだんのアカウントと新しいふだんのアカウントの両方に知らせる（付け替えて知らせを隠す道を塞ぐ）。
 */
function admin_check_link(array $operator, array $adminUser, ?int $newPersonalUserId, string $reason): void
{
    $adminUserId = (int) $adminUser['id'];
    $oldPersonalUserId = ($adminUser['personal_user_id'] ?? null) === null ? null : (int) $adminUser['personal_user_id'];
    $detail = security_display_name($operator) . '（' . security_actor_role($operator) . '）。理由: ' . $reason;
    tx(function () use ($adminUserId, $oldPersonalUserId, $newPersonalUserId, $detail): void {
        db_exec('UPDATE users SET personal_user_id = ?, updated_at = ? WHERE id = ?', [$newPersonalUserId, now(), $adminUserId]);
        if ($oldPersonalUserId !== null) {
            admin_check_add_notice($adminUserId, $oldPersonalUserId, 'unlink', $detail);
        }
        if ($newPersonalUserId !== null) {
            admin_check_add_notice($adminUserId, $newPersonalUserId, 'link', $detail);
        }
        // 答えを待っている点検の依頼は、前の人のものなので取り消す
        db_exec("UPDATE admin_account_checks SET status = 'cancelled', answered_at = ? WHERE admin_user_id = ? AND status = 'pending'", [now(), $adminUserId]);
        audit_log('admin', 'user:' . $adminUserId . ':' . ($newPersonalUserId === null ? 'personal_unlink' : 'personal_link'));
    });
}

/** ふだんのアカウントのホームに出す知らせ（まだ「確かめた」も「心当たりがない」も押していないもの。新しい順） */
function admin_check_notices_for(int $personalUserId): array
{
    if (!admin_check_is_supported()) {
        return [];
    }
    return db_all(
        'SELECT n.*, a.display_name AS admin_display_name, a.login_id AS admin_login_id
           FROM admin_account_notices n JOIN users a ON a.id = n.admin_user_id
          WHERE n.personal_user_id = ? AND n.acknowledged_at IS NULL AND n.reported_at IS NULL ORDER BY n.id DESC',
        [$personalUserId]
    );
}

function admin_check_notice_text(array $notice): string
{
    $values = [
        'date' => display_datetime((string) $notice['created_at']), 'account' => (string) $notice['admin_login_id'], 'detail' => (string) $notice['detail'],
    ];
    switch ((string) $notice['kind']) {
        case 'login':
            return msg('{date} に、あなたの管理のアカウント（{account}）にログインがありました。端末: {detail}。', $values);
        case 'link':
            return msg('{date} に、管理のアカウント（{account}）のふだんのアカウントを、あなたにしました。操作: {detail}。', $values);
        default:
            return msg('{date} に、管理のアカウント（{account}）のふだんのアカウントから、あなたを外しました。操作: {detail}。', $values);
    }
}

/** 本人の知らせを 1 件探す（まだ答えていないもの） */
function admin_check_find_notice(int $personalUserId, int $noticeId): ?array
{
    foreach (admin_check_notices_for($personalUserId) as $notice) {
        if ((int) $notice['id'] === $noticeId) {
            return $notice;
        }
    }
    return null;
}

/** 「確かめた（心当たりがある）」: 知らせを消す */
function admin_check_acknowledge(int $noticeId): void
{
    db_exec('UPDATE admin_account_notices SET acknowledged_at = ? WHERE id = ? AND acknowledged_at IS NULL AND reported_at IS NULL', [now(), $noticeId]);
}

/**
 * ふだんのアカウントから「心当たりがない」: 管理のアカウントを凍結し、ほかの管理者と補佐（開発担当）に知らせる。
 * 凍結のもとの知らせ（security_notices の admin_report）は、管理のアカウントに残す。操作した人の欄は管理のアカウント自身にする
 * （だれの操作か分からないため。ほかの管理者・開発担当が再初期化できる）。
 * 最後の 1 人の管理者でログインを止められないときも、今のログインは切る。
 *
 * @return bool ログインを止めたか
 */
function admin_check_report(array $personalUser, array $adminUser, string $reasonText, callable $markAnswered): bool
{
    return tx(function () use ($personalUser, $adminUser, $reasonText, $markAnswered): bool {
        $adminUserId = (int) $adminUser['id'];
        $noticeId = security_add_notice($adminUserId, 'admin_report', $adminUserId, security_display_name($personalUser), 'ふだんのアカウント', $reasonText);
        $markAnswered();
        $isLoginStopped = security_apply_freeze($adminUser, (array) db_one('SELECT * FROM security_notices WHERE id = ?', [$noticeId]));
        db_exec('UPDATE users SET session_version = session_version + 1 WHERE id = ?', [$adminUserId]);
        audit_log('auth', 'admin_check:report;admin=' . $adminUserId, (int) $personalUser['id']);
        return $isLoginStopped;
    });
}

// ---- 点検の依頼 -------------------------------------------------------

/** 点検の依頼を出す（同じ管理のアカウントに答えを待つ依頼があれば出さない）。出したら ID、出さなければ null */
function admin_check_issue(?array $operator, array $adminUser): ?int
{
    $personalUser = admin_check_personal_of($adminUser);
    if ($personalUser === null || security_is_frozen($adminUser)) {
        return null;
    }
    $adminUserId = (int) $adminUser['id'];
    return tx(function () use ($operator, $adminUserId, $personalUser): ?int {
        if (db_val("SELECT 1 FROM admin_account_checks WHERE admin_user_id = ? AND status = 'pending'", [$adminUserId]) !== null) {
            return null;
        }
        db_exec(
            "INSERT INTO admin_account_checks (admin_user_id, personal_user_id, requester_id, requester_name, requester_role, since_at, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)",
            [
                $adminUserId, (int) $personalUser['id'], $operator === null ? null : (int) $operator['id'],
                $operator === null ? 'システム' : security_display_name($operator), $operator === null ? '' : security_actor_role($operator),
                admin_check_period_start($adminUserId), now(),
            ]
        );
        $checkId = (int) db()->lastInsertId();
        audit_log('admin', 'user:' . $adminUserId . ':admin_check_issue' . ($operator === null ? ';auto' : ''), $operator === null ? null : (int) $operator['id']);
        return $checkId;
    });
}

/** 点検する期間の始まり: 前の点検の依頼か、ふだんのアカウントにひも付けた日（どちらも無ければ 90 日前） */
function admin_check_period_start(int $adminUserId): string
{
    $lastCheckAt = db_val("SELECT MAX(created_at) FROM admin_account_checks WHERE admin_user_id = ? AND status <> 'cancelled'", [$adminUserId]);
    $linkedAt = db_val("SELECT MAX(created_at) FROM admin_account_notices WHERE admin_user_id = ? AND kind = 'link'", [$adminUserId]);
    $startList = array_filter([(string) $lastCheckAt, (string) $linkedAt]);
    return $startList ? max($startList) : date('Y-m-d H:i:s', time() - ADMIN_CHECK_INTERVAL_DAYS * 86400);
}

/** 決まった間隔の点検の依頼を出す（1 日 1 回の後片付けから呼ぶ）。出した数を返す */
function admin_check_issue_due(): int
{
    if (!admin_check_is_supported()) {
        return 0;
    }
    $issuedCount = 0;
    $dueBefore = date('Y-m-d H:i:s', time() - ADMIN_CHECK_INTERVAL_DAYS * 86400);
    foreach (db_all('SELECT * FROM users WHERE is_active = 1 AND frozen_at IS NULL AND personal_user_id IS NOT NULL AND (is_admin = 1 OR is_admin_deputy = 1)') as $adminUser) {
        $adminUserId = (int) $adminUser['id'];
        $lastCheckAt = (string) db_val("SELECT MAX(created_at) FROM admin_account_checks WHERE admin_user_id = ? AND status <> 'cancelled'", [$adminUserId]);
        $linkedAt = (string) db_val("SELECT MAX(created_at) FROM admin_account_notices WHERE admin_user_id = ? AND kind = 'link'", [$adminUserId]);
        $latestAt = max($lastCheckAt, $linkedAt);
        if ($latestAt !== '' && $latestAt < $dueBefore && admin_check_issue(null, $adminUser) !== null) {
            $issuedCount++;
        }
    }
    return $issuedCount;
}

/** 本人が答える点検の依頼（答えを待つもの。古い順） */
function admin_check_pending_for(int $personalUserId): array
{
    if (!admin_check_is_supported()) {
        return [];
    }
    return db_all(
        "SELECT c.*, a.login_id AS admin_login_id FROM admin_account_checks c JOIN users a ON a.id = c.admin_user_id
          WHERE c.personal_user_id = ? AND c.status = 'pending' AND a.personal_user_id = c.personal_user_id ORDER BY c.id",
        [$personalUserId]
    );
}

/** 本人が答える点検の依頼を 1 件探す */
function admin_check_find_pending(int $personalUserId, int $checkId): ?array
{
    foreach (admin_check_pending_for($personalUserId) as $check) {
        if ((int) $check['id'] === $checkId) {
            return $check;
        }
    }
    return null;
}

function admin_check_request_text(array $check): string
{
    $values = ['date' => display_datetime((string) $check['created_at']), 'account' => (string) $check['admin_login_id'], 'name' => (string) $check['requester_name'], 'role' => (string) $check['requester_role']];
    return $check['requester_id'] === null
        ? msg('{date} に、システムから、あなたの管理のアカウント（{account}）の点検の依頼が届いています。', $values)
        : msg('{date} に、{name} さん（{role}）から、あなたの管理のアカウント（{account}）の点検の依頼が届いています。', $values);
}

/** 「問題ありません」と答える */
function admin_check_answer_ok(array $personalUser, array $check): void
{
    tx(function () use ($personalUser, $check): void {
        db_exec("UPDATE admin_account_checks SET status = 'ok', answered_at = ? WHERE id = ? AND status = 'pending'", [now(), (int) $check['id']]);
        audit_log('auth', 'admin_check:' . (int) $check['id'] . ':ok', (int) $personalUser['id']);
    });
}

/**
 * ほかの人の管理のアカウントで、知らせること（ふだんのアカウントのホーム。管理の側のホームでも使う）:
 * 答えのない点検の依頼（14 日を超えたもの）と、凍結しているもの。自分の管理のアカウントは除く。
 *
 * @return array{overdue: array, frozen: array}
 */
function admin_check_alerts_for_others(int $viewerUserId, bool $isViewerPersonal): array
{
    if (!admin_check_is_supported()) {
        return ['overdue' => [], 'frozen' => []];
    }
    $ownAdminIdList = $isViewerPersonal ? array_map('intval', array_column(admin_check_admins_of($viewerUserId), 'id')) : [$viewerUserId];
    $isOther = function (array $row) use ($ownAdminIdList): bool {
        return !in_array((int) $row['admin_user_id'], $ownAdminIdList, true);
    };
    $overdueList = array_values(array_filter(db_all(
        "SELECT c.*, a.login_id AS admin_login_id FROM admin_account_checks c JOIN users a ON a.id = c.admin_user_id AND a.is_active = 1
          WHERE c.status = 'pending' AND c.created_at < ? ORDER BY c.id",
        [date('Y-m-d H:i:s', time() - ADMIN_CHECK_OVERDUE_DAYS * 86400)]
    ), $isOther));
    $frozenList = array_values(array_filter(db_all(
        'SELECT u.id AS admin_user_id, u.login_id AS admin_login_id, u.frozen_at FROM users u
          WHERE u.is_active = 1 AND u.frozen_at IS NOT NULL AND (u.is_admin = 1 OR u.is_admin_deputy = 1) ORDER BY u.id'
    ), $isOther));
    return ['overdue' => $overdueList, 'frozen' => $frozenList];
}

/** ふだんのアカウントのホームで、ほかの人の管理のアカウントを知らせる人か（ひも付いた管理のアカウントがある人） */
function admin_check_is_personal_of_any(int $userId): bool
{
    return admin_check_admins_of($userId) !== [];
}

// ---- 点検の画面の中身（業務の言葉で出す） ---------------------------------

/**
 * 点検の画面に出す、管理のアカウントの様子（期間の始まりから今まで）。
 *
 * @return array{loginList: array, failedCount: int, operationList: string[], exportCount: int, totpAt: ?string, backupCodeCount: int, passwordChangedAt: ?string}
 */
function admin_check_summary(array $adminUser, string $sinceAt): array
{
    $adminUserId = (int) $adminUser['id'];
    $operationList = [];
    foreach (db_all("SELECT target, created_at FROM access_logs WHERE user_id = ? AND action = 'admin' AND created_at >= ? ORDER BY id DESC LIMIT 100", [$adminUserId, $sinceAt]) as $logRow) {
        $operationList[] = display_datetime((string) $logRow['created_at']) . ' ' . admin_check_operation_label((string) $logRow['target']);
    }
    return [
        'loginList'         => db_all("SELECT detail, created_at FROM admin_account_notices WHERE admin_user_id = ? AND kind = 'login' AND created_at >= ? ORDER BY id DESC LIMIT 100", [$adminUserId, $sinceAt]),
        'failedCount'       => (int) db_val("SELECT COUNT(*) FROM access_logs WHERE user_id = ? AND action = 'auth' AND target IN ('login:fail', 'login:2fa_fail', 'login:locked', 'login:locked_attempt', 'login:frozen_attempt') AND created_at >= ?", [$adminUserId, $sinceAt]),
        'operationList'     => $operationList,
        'exportCount'       => (int) db_val("SELECT COUNT(*) FROM access_logs WHERE user_id = ? AND action = 'export' AND created_at >= ?", [$adminUserId, $sinceAt]),
        'totpAt'            => $adminUser['totp_enabled_at'] === null ? null : (string) $adminUser['totp_enabled_at'],
        'backupCodeCount'   => (int) db_val('SELECT COUNT(*) FROM user_backup_codes WHERE user_id = ?', [$adminUserId]),
        'passwordChangedAt' => $adminUser['password_changed_at'] === null ? null : (string) $adminUser['password_changed_at'],
    ];
}

/** 記録の操作を、業務の言葉にする（分からないものは記録の文字のまま出す） */
function admin_check_operation_label(string $target): string
{
    if (preg_match('/\Auser:(\d+):([a-z_]+)/', $target, $matchParts) === 1) {
        $targetUser = db_one('SELECT display_name, login_id FROM users WHERE id = ?', [(int) $matchParts[1]]);
        $name = $targetUser === null ? '#' . $matchParts[1] : ((string) $targetUser['display_name'] !== '' ? (string) $targetUser['display_name'] : (string) $targetUser['login_id']);
        $operationNameByCode = [
            'create' => 'ユーザーを追加', 'update' => 'ユーザーを変更', 'deactivate' => 'ユーザーを無効に',
            'temp_password' => '仮のパスワードを発行', 'reset_2fa' => '2 段階認証を初期化', 'reset_backup_codes' => '予備のコードを初期化',
            'unlock' => 'ロックを解除', 'logout_all' => 'すべての端末からログアウト', 'view_backup_codes' => '予備のコードを確認',
            'recovery_issue' => '復旧コードを発行', 'codes_issue' => '予備のコードを発行', 'freeze_reinit' => '凍結を解いて再初期化',
            'admin_on' => '管理者にした', 'admin_off' => '管理者から外した', 'deputy_on' => '補佐にした', 'deputy_off' => '補佐から外した',
            'deputy_lead_on' => '補佐（開発担当）にした', 'deputy_lead_off' => '補佐（開発担当）から外した',
            'lead_recovery_request' => '補佐（開発担当）の復旧を申請', 'lead_recovery' => '補佐（開発担当）の復旧を承認', 'lead_recovery_cancel' => '補佐（開発担当）の復旧を取り消し',
            'personal_link' => 'ふだんのアカウントをひも付け', 'personal_unlink' => 'ふだんのアカウントを外した', 'admin_check_issue' => '管理のアカウントの点検を依頼',
            'executive_on' => '部長以上の印を付けた', 'executive_off' => '部長以上の印を外した', 'hr_manager_on' => '人財管理者にした', 'hr_manager_off' => '人財管理者から外した',
            'specialist_on' => '専門職にした', 'specialist_off' => '専門職から外した',
        ];
        $operationName = $operationNameByCode[$matchParts[2]] ?? $matchParts[2];
        return msg('{name} さん: {operation}', ['name' => $name, 'operation' => $operationName]);
    }
    $categoryByPrefix = [
        'security:mass_reset' => '全員の総入れ替え', 'maintenance:' => 'メンテナンス', 'key:rotate' => '暗号の鍵の入れ替え', 'restore:' => '削除したデータを戻す',
        'organization:' => '組織の改訂', 'department:' => '課の設定', 'field' => '報告の項目', 'project:' => '案件', 'faq' => 'よくある質問',
        'notice:' => '更新のお知らせ', 'message:' => '画面の文言', 'support_request:' => '要望・依頼', 'survey:' => '臨時の調査',
        'word:' => '注意の言葉', 'comment:' => 'コメント', 'import:' => 'データの取り込み', 'unknown_login:' => '無い ID でのログインを確かめた',
    ];
    foreach ($categoryByPrefix as $prefix => $categoryName) {
        if (strpos($target, $prefix) === 0) {
            return $categoryName . '（' . $target . '）';
        }
    }
    return $target;
}

/** 管理者と補佐（開発担当）が見る、管理のアカウントごとの点検の状態（アカウントの凍結の画面） */
function admin_check_status_list(): array
{
    if (!admin_check_is_supported()) {
        return [];
    }
    $statusList = [];
    foreach (db_all('SELECT * FROM users WHERE is_active = 1 AND (is_admin = 1 OR is_admin_deputy = 1) ORDER BY is_admin DESC, id') as $adminUser) {
        $statusList[] = [
            'admin'     => $adminUser,
            'personal'  => admin_check_personal_of($adminUser),
            'pending'   => db_one("SELECT * FROM admin_account_checks WHERE admin_user_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1", [(int) $adminUser['id']]),
            'lastCheck' => db_one("SELECT * FROM admin_account_checks WHERE admin_user_id = ? AND status IN ('ok', 'reported') ORDER BY id DESC LIMIT 1", [(int) $adminUser['id']]),
        ];
    }
    return $statusList;
}
