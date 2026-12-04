<?php

declare(strict_types=1);

// ====================================================================
// 困った書き込みの知らせ（共通編 §16・K-083 の第 2 段）
// 知らせになるもの:
//   recipient … 受け取った本人が「この文は困る（知らせる）」を押した（言葉の見分けをすり抜けた文を拾う）
//   gray      … 評価・処遇の言い回し・職務の範囲を超えた指示を、警告のうえで送った
//   complaint … 部下の返信・報告の本文に、被害を訴える言葉があった
//   distress  … 部下の返信・報告の本文に、心の不調らしい文があった
// 知らせる順（A 案）: その課の部長 → 「対応した」が 7 日押されなければ人財管理者。
//   部長がいない課・部長が書いた人のときは、はじめから人財管理者。人財管理者もいなければ、システム管理者と補佐（開発担当）に「受け取る人がいない」と出す。
// 補佐たちの判定（recipient・gray だけ。名前を伏せる）: 3 日以内に「許容」か「アウト」。判定しなかった補佐はアウトに賛成とみなす。
//   アウトが過半数なら、7 日を待たずに人財管理者へ上げる。同数はふだんの流れ。当事者の課の補佐は判定しない。
// 見せる範囲: 部長・人財管理者は、知らせのあったやり取り（コメントと返信、本文の欄）だけを見られる（報告のほかの欄は見せない）。
// 知らせのあったコメントと本文は、削除・保管期限でも消さない（証拠）。
// ====================================================================

const CONDUCT_ALERT_ESCALATE_DAYS = 7;
const CONDUCT_ALERT_VOTE_DAYS = 3;
const CONDUCT_ALERT_REASON_LABELS = [
    'recipient' => '受け取った本人が「この文は困る」と知らせた',
    'gray'      => '評価・処遇・職務の範囲の言い回しを、警告のうえで送った',
    'complaint' => '被害を訴える言葉があった',
    'distress'  => '心の不調らしい文があった',
];

/** 表のある DB か（migrate.php の前は false。知らせは作らない） */
function conduct_alert_is_supported(): bool
{
    static $isSupported = null;
    if ($isSupported === null) {
        $isSupported = db_val("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'conduct_alerts'") !== null
            && in_array('head_user_id', array_column(db_all('PRAGMA table_info(departments)'), 'name'), true);
    }
    return $isSupported;
}

/** 課の部長の候補: 部長以上の印か、役職が部長の、有効な人（組織・ユーザーの課の編集で選ぶ） */
function conduct_head_candidates(): array
{
    return db_all("SELECT id, display_name, login_id FROM users WHERE is_active = 1 AND (is_executive = 1 OR role_title = '部長') ORDER BY display_name, id");
}

/** 有効な人財管理者（知らせの 2 段目） */
function conduct_alert_hr_ids(): array
{
    return array_map('intval', array_column(db_all('SELECT id FROM users WHERE is_active = 1 AND is_hr_manager = 1 AND frozen_at IS NULL'), 'id'));
}

/**
 * 知らせを作る（同じコメントへの同じ理由の知らせが、まだ対応されていなければ作らない）。作った知らせの ID か null。
 *
 * @param array{source_kind: string, report_id: int, comment_id: int|null, reason: string, reporter_id: int|null, subject_user_id: int, counterpart_user_id: int|null} $alertValues
 */
function conduct_alert_create(array $alertValues): ?int
{
    if (!conduct_alert_is_supported()) {
        return null;
    }
    $report = db_one('SELECT id, user_id, department_id FROM report_records WHERE id = ?', [$alertValues['report_id']]);
    if ($report === null) {
        return null;
    }
    // 値は文字として渡るので、式（COALESCE など）ではなく列をそのまま比べる（列の型に合わせて比べられる）
    $isDuplicate = $alertValues['comment_id'] === null
        ? db_val("SELECT 1 FROM conduct_alerts WHERE report_id = ? AND comment_id IS NULL AND reason = ? AND status = 'open'", [$alertValues['report_id'], $alertValues['reason']]) !== null
        : db_val("SELECT 1 FROM conduct_alerts WHERE report_id = ? AND comment_id = ? AND reason = ? AND status = 'open'", [$alertValues['report_id'], (int) $alertValues['comment_id'], $alertValues['reason']]) !== null;
    if ($isDuplicate) {
        return null;
    }
    $departmentId = $report['department_id'] === null ? null : (int) $report['department_id'];
    $headUserId = $departmentId === null ? null : db_val('SELECT d.head_user_id FROM departments d JOIN users u ON u.id = d.head_user_id AND u.is_active = 1 WHERE d.id = ?', [$departmentId]);
    $headUserId = $headUserId === null ? null : (int) $headUserId;
    // 部長がいない・部長が書いた人（当事者）なら、はじめから人財管理者へ
    $stage = 'head';
    $escalationReason = null;
    if ($headUserId === null) {
        $stage = 'hr';
        $escalationReason = 'no_head';
    } elseif ($headUserId === (int) $alertValues['subject_user_id'] || $headUserId === (int) ($alertValues['counterpart_user_id'] ?? 0)) {
        $stage = 'hr';
        $escalationReason = 'party';
    }
    $isVoted = in_array($alertValues['reason'], ['recipient', 'gray'], true);
    db_exec(
        "INSERT INTO conduct_alerts (source_kind, report_id, comment_id, department_id, reason, reporter_id, subject_user_id, counterpart_user_id, head_user_id, stage,
                                     escalation_reason, escalated_at, vote_due_at, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'open', ?)",
        [
            $alertValues['source_kind'], $alertValues['report_id'], $alertValues['comment_id'], $departmentId, $alertValues['reason'], $alertValues['reporter_id'],
            $alertValues['subject_user_id'], $alertValues['counterpart_user_id'], $headUserId, $stage, $escalationReason, $stage === 'hr' ? now() : null,
            $isVoted ? date('Y-m-d H:i:s', time() + CONDUCT_ALERT_VOTE_DAYS * 86400) : null, now(),
        ]
    );
    $alertId = (int) db()->lastInsertId();
    audit_log('admin', 'conduct_alert:' . $alertId . ':create;reason=' . $alertValues['reason'] . ';stage=' . $stage);
    return $alertId;
}

/**
 * 補佐たちのうち、この知らせを判定する人。当事者の課の人・書いた人・受け取った人・知らせた人を除く。
 * 補佐のアカウントは課を持たない（K-096）ので、本人のふだんのアカウント（personal_user_id。K-080）の課と、その人かどうかで見分ける
 */
function conduct_alert_voter_ids(array $alert): array
{
    $partyUserIdList = [(int) $alert['subject_user_id'], (int) ($alert['counterpart_user_id'] ?? 0), (int) ($alert['reporter_id'] ?? 0)];
    $voterIdList = [];
    $deputyRowList = db_all('SELECT u.id, u.personal_user_id, p.department_id AS personal_department_id
                               FROM users u LEFT JOIN users p ON p.id = u.personal_user_id
                              WHERE u.is_active = 1 AND u.is_admin_deputy = 1 AND u.frozen_at IS NULL ORDER BY u.id');
    foreach ($deputyRowList as $deputyRow) {
        $deputyId = (int) $deputyRow['id'];
        $personalUserId = (int) ($deputyRow['personal_user_id'] ?? 0);
        if ($alert['department_id'] !== null && (int) ($deputyRow['personal_department_id'] ?? 0) === (int) $alert['department_id']) {
            continue;
        }
        if (in_array($deputyId, $partyUserIdList, true) || ($personalUserId !== 0 && in_array($personalUserId, $partyUserIdList, true))) {
            continue;
        }
        $voterIdList[] = $deputyId;
    }
    return $voterIdList;
}

/**
 * 補佐たちの判定の数え: 期限を過ぎて判定しなかった人はアウトに賛成とみなす。
 *
 * @return array{voter_count: int, allow: int, out: int, pending: int, is_out_majority: bool, is_closed: bool}
 */
function conduct_alert_vote_tally(array $alert): array
{
    $voterIdList = conduct_alert_voter_ids($alert);
    $voteByVoterId = [];
    foreach (db_all('SELECT voter_id, vote FROM conduct_votes WHERE alert_id = ?', [(int) $alert['id']]) as $voteRow) {
        $voteByVoterId[(int) $voteRow['voter_id']] = (string) $voteRow['vote'];
    }
    $isClosed = $alert['vote_due_at'] !== null && (string) $alert['vote_due_at'] <= now();
    $allowCount = 0;
    $outCount = 0;
    $pendingCount = 0;
    foreach ($voterIdList as $voterId) {
        $vote = $voteByVoterId[$voterId] ?? ($isClosed ? 'out' : null);
        if ($vote === 'allow') {
            $allowCount++;
        } elseif ($vote === 'out') {
            $outCount++;
        } else {
            $pendingCount++;
        }
    }
    $voterCount = count($voterIdList);
    return [
        'voter_count' => $voterCount, 'allow' => $allowCount, 'out' => $outCount, 'pending' => $pendingCount,
        'is_out_majority' => $voterCount > 0 && $outCount * 2 > $voterCount, 'is_closed' => $isClosed || ($voterCount > 0 && $pendingCount === 0),
    ];
}

/** 上へ上げる（部長 → 人財管理者）: 補佐たちのアウトが過半数・7 日たっても対応されていない。ホーム・知らせの画面・1 日 1 回の後片付けで呼ぶ */
function conduct_alert_refresh(): void
{
    if (!conduct_alert_is_supported()) {
        return;
    }
    $escalateBefore = date('Y-m-d H:i:s', time() - CONDUCT_ALERT_ESCALATE_DAYS * 86400);
    foreach (db_all("SELECT * FROM conduct_alerts WHERE status = 'open' AND stage = 'head'") as $alert) {
        $escalationReason = null;
        if ($alert['vote_due_at'] !== null && conduct_alert_vote_tally($alert)['is_out_majority']) {
            $escalationReason = 'vote';
        } elseif ((string) $alert['created_at'] < $escalateBefore) {
            $escalationReason = 'days';
        }
        if ($escalationReason !== null) {
            db_exec("UPDATE conduct_alerts SET stage = 'hr', escalation_reason = ?, escalated_at = ? WHERE id = ? AND stage = 'head'", [$escalationReason, now(), (int) $alert['id']]);
            audit_log('admin', 'conduct_alert:' . (int) $alert['id'] . ':escalate;reason=' . $escalationReason, null);
        }
    }
}

/** この人が見られる・対応できる知らせか（部長: 自分が部長の知らせ。人財管理者: 上がった知らせ） */
function conduct_alert_can_handle(array $user, array $alert): bool
{
    $userId = (int) $user['id'];
    if (in_array($userId, [(int) $alert['subject_user_id']], true)) {
        return false;   // 書いた人は、自分への知らせを見ない
    }
    if ($alert['head_user_id'] !== null && (int) $alert['head_user_id'] === $userId) {
        return true;
    }
    return $alert['stage'] === 'hr' && (int) ($user['is_hr_manager'] ?? 0) === 1;
}

/** 補佐として判定できるか（名前を伏せた文脈を見る） */
function conduct_alert_can_vote(array $user, array $alert): bool
{
    return $alert['vote_due_at'] !== null && $alert['status'] === 'open' && in_array((int) $user['id'], conduct_alert_voter_ids($alert), true);
}

/**
 * ホームに出す数。
 *
 * @return array{head: int, hr: int, vote: int, nobody: int}
 */
function conduct_alert_counts(array $user): array
{
    $countByKind = ['head' => 0, 'hr' => 0, 'vote' => 0, 'nobody' => 0];
    if (!conduct_alert_is_supported()) {
        return $countByKind;
    }
    conduct_alert_refresh();
    $userId = (int) $user['id'];
    foreach (db_all("SELECT * FROM conduct_alerts WHERE status = 'open'") as $alert) {
        if ($alert['head_user_id'] !== null && (int) $alert['head_user_id'] === $userId && $userId !== (int) $alert['subject_user_id']) {
            $countByKind['head']++;
        } elseif ($alert['stage'] === 'hr' && (int) ($user['is_hr_manager'] ?? 0) === 1 && $userId !== (int) $alert['subject_user_id']) {
            $countByKind['hr']++;
        }
        if (conduct_alert_can_vote($user, $alert) && db_val('SELECT 1 FROM conduct_votes WHERE alert_id = ? AND voter_id = ?', [(int) $alert['id'], $userId]) === null
            && (string) $alert['vote_due_at'] > now()) {
            $countByKind['vote']++;
        }
        if ($alert['stage'] === 'hr' && has_admin_authority($user) && !conduct_alert_hr_ids()) {
            $countByKind['nobody']++;
        }
    }
    return $countByKind;
}

/** この人が見られる知らせの一覧（新しい順） */
function conduct_alert_list_for(array $user): array
{
    if (!conduct_alert_is_supported()) {
        return [];
    }
    conduct_alert_refresh();
    return array_values(array_filter(db_all('SELECT * FROM conduct_alerts ORDER BY id DESC LIMIT 200'), function (array $alert) use ($user): bool {
        return conduct_alert_can_handle($user, $alert) || conduct_alert_can_vote($user, $alert);
    }));
}

/** 知らせのあったコメントか（本文と直す前の文を、削除・保管期限で消さない） */
function conduct_alert_protected_comment_ids(): array
{
    if (!conduct_alert_is_supported()) {
        return [];
    }
    $commentIdList = [];
    foreach (db_all('SELECT comment_id FROM conduct_alerts WHERE comment_id IS NOT NULL') as $alertRow) {
        $commentId = (int) $alertRow['comment_id'];
        $commentIdList[$commentId] = true;
        // スレッドの頭のコメントなら、返信も守る（前後の文脈）
        foreach (db_all('SELECT id FROM report_field_comments WHERE parent_id = ? OR id = (SELECT parent_id FROM report_field_comments WHERE id = ?)', [$commentId, $commentId]) as $relatedRow) {
            $commentIdList[(int) $relatedRow['id']] = true;
        }
    }
    return array_keys($commentIdList);
}

/** 知らせのあった報告（本文の自由記述を保管期限で消さない） */
function conduct_alert_protected_report_ids(): array
{
    return conduct_alert_is_supported() ? array_map('intval', array_column(db_all('SELECT DISTINCT report_id FROM conduct_alerts'), 'report_id')) : [];
}

/**
 * 知らせの画面に出すやり取り（コメントなら、スレッドの頭と返信。本文なら、自由記述の欄）。
 * 補佐たちには名前を伏せる（書いた人は「書いた人」、受け取った人は「受け取った人」、ほかの人の名前は「（人名）」。課の名前も出さない）。
 *
 * @return array{lines: array<int, array{author: string, text: string, at: string, history: string[]}>, report_label: string}
 */
function conduct_alert_context(array $alert, bool $isMasked): array
{
    $reportId = (int) $alert['report_id'];
    $report = db_one('SELECT r.*, u.display_name AS owner_name, d.name AS department_name FROM report_records r JOIN users u ON u.id = r.user_id LEFT JOIN departments d ON d.id = r.department_id WHERE r.id = ?', [$reportId]);
    $labelByUserId = [(int) $alert['subject_user_id'] => '書いた人'];
    if ($alert['counterpart_user_id'] !== null) {
        $labelByUserId[(int) $alert['counterpart_user_id']] = '受け取った人';
    }
    $nameOf = function (int $userId, string $displayName) use ($isMasked, $labelByUserId): string {
        return $isMasked ? ($labelByUserId[$userId] ?? '（人名）') : $displayName;
    };
    $maskText = function (string $text) use ($isMasked): string {
        if (!$isMasked) {
            return $text;
        }
        $nameList = array_filter(array_merge(array_column(db_all('SELECT display_name FROM users'), 'display_name'), array_column(db_all('SELECT name FROM departments'), 'name')),
            function ($nameText): bool { return mb_strlen((string) $nameText) >= 2; });
        usort($nameList, function ($leftName, $rightName): int { return mb_strlen((string) $rightName) - mb_strlen((string) $leftName); });
        foreach ($nameList as $nameText) {
            $text = str_replace((string) $nameText, '（人名など）', $text);
        }
        return $text;
    };
    $lineList = [];
    if ($alert['source_kind'] === 'report_comment' && $alert['comment_id'] !== null) {
        $commentRow = db_one('SELECT * FROM report_field_comments WHERE id = ?', [(int) $alert['comment_id']]);
        $headId = $commentRow === null ? 0 : (int) ($commentRow['parent_id'] ?? $commentRow['id']);
        foreach (db_all('SELECT c.*, u.display_name AS author FROM report_field_comments c JOIN users u ON u.id = c.user_id WHERE c.report_id = ? AND (c.id = ? OR c.parent_id = ?) ORDER BY c.id', [$reportId, $headId, $headId]) as $threadRow) {
            $historyTextList = [];
            foreach (report_comment_history($reportId, (int) $threadRow['id']) as $historyEntry) {
                $historyTextList[] = $maskText($historyEntry['text']);
            }
            $lineList[] = [
                'author' => $nameOf((int) $threadRow['user_id'], (string) $threadRow['author']) . ((int) $threadRow['id'] === (int) $alert['comment_id'] ? '（知らせのあったコメント）' : ''),
                'text' => $maskText((string) dec((string) $threadRow['comment_enc'], 'cmt:' . $reportId . ':' . (int) $threadRow['id'])),
                'at' => (string) $threadRow['created_at'], 'history' => $historyTextList,
            ];
        }
    } else {
        foreach (report_values($reportId) as $projectValues) {
            foreach ($projectValues as $fieldId => $valueEntry) {
                $valueText = (string) $valueEntry['value'];
                // 自由記述の欄だけ。「限定」の欄は課長だけが見るので出さない
                $fieldRow = db_one('SELECT label, field_type, confidentiality FROM report_record_fields WHERE report_id = ? AND field_id = ?', [$reportId, (int) $fieldId]);
                if ($fieldRow === null || !in_array($fieldRow['field_type'], ['single_text', 'multi_text'], true) || $fieldRow['confidentiality'] === 'restricted' || $valueText === '') {
                    continue;
                }
                $lineList[] = ['author' => $nameOf((int) $report['user_id'], (string) $report['owner_name']) . '（報告の本文: ' . $fieldRow['label'] . '）', 'text' => $maskText((string) $valueText), 'at' => (string) $report['updated_at'], 'history' => []];
            }
        }
    }
    $reportLabel = $isMasked ? period_label((string) $report['period']) . 'の報告' : period_label((string) $report['period']) . 'の ' . $report['owner_name'] . ' さんの報告（' . (string) $report['department_name'] . '）';
    return ['lines' => $lineList, 'report_label' => $reportLabel];
}
