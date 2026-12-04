<?php

declare(strict_types=1);

// ====================================================================
// G-03 ホーム（詳細設計書 G03_home.md）
// 中身（値・コメントの本文）は出さない。件数と項目名だけ。
// ====================================================================

$user = page_start();
$uid = (int) $user['id'];

$period = report_target_period($user);
$prevPeriod = period_shift($period, -1);

$mine = db_one('SELECT id, status FROM report_records WHERE user_id = ? AND period = ? AND is_legacy = 0 AND deleted_at IS NULL', [$uid, $period]);
$prev = db_one('SELECT id, status FROM report_records WHERE user_id = ? AND period = ? AND is_legacy = 0 AND deleted_at IS NULL', [$uid, $prevPeriod]);
$closeDate = report_close_date($user, $period);
$closeSoon = $closeDate !== null && strtotime($closeDate) - strtotime(date('Y-m-d')) <= 3 * 86400;

// 回答待ちのコメント（自分の報告への、最初のコメントで open のもの）
$openComments = db_all(
    "SELECT c.id, c.report_id, COALESCE(rf.label, '報告全体') AS field_label, u.display_name AS author
       FROM report_field_comments c
       JOIN report_records r ON r.id = c.report_id
       LEFT JOIN report_record_fields rf ON rf.report_id = c.report_id AND rf.field_id = c.field_id
       JOIN users u ON u.id = c.user_id
      WHERE r.user_id = ? AND r.deleted_at IS NULL
        AND c.parent_id IS NULL AND c.thread_status = 'open' AND c.deleted_at IS NULL
      ORDER BY c.created_at",
    [$uid]
);

// 臨時の調査（自分が対象で、公開中、未回答）
$surveys = db_all(
    "SELECT q.id, q.title, q.due_at
       FROM adhoc_requests q
       JOIN adhoc_request_targets t ON t.request_id = q.id AND t.user_id = ?
       LEFT JOIN adhoc_responses a ON a.request_id = q.id AND a.user_id = ?
      WHERE q.status = 'open' AND q.deleted_at IS NULL AND (a.submitted_at IS NULL)
      ORDER BY q.due_at",
    [$uid, $uid]
);

// 確認者の欄（課ごと）
$reviewSections = [];
foreach (reviewer_departments($uid) as $deptId => $isFinal) {
    $dept = db_one('SELECT id, name FROM departments WHERE id = ? AND is_active = 1', [$deptId]);
    if ($dept === null) {
        continue;
    }
    // 未チェック: その課・対象月の、自分が見られる（ラインごとの課では担当のラインの）報告のうち、チェックしていない・更新ありのもの
    // 「チェックしない」の課長代理・主任は数えない（K-039）
    $doesCheck = reviewer_does_check($uid, (int) $deptId);
    $unchecked = 0;
    foreach (!$doesCheck ? [] : db_all(
        "SELECT r.* FROM report_records r
           LEFT JOIN report_reviews v ON v.report_id = r.id AND v.user_id = ?
          WHERE r.department_id = ? AND r.period = ? AND r.status IN ('submitted', 'confirmed')
            AND r.is_legacy = 0 AND r.deleted_at IS NULL AND r.user_id <> ?
            AND (v.report_id IS NULL OR v.checked_revision < r.revision)",
        [$uid, $deptId, $period, $uid]
    ) as $uncheckedReport) {
        $unchecked += can_view_report($user, $uncheckedReport) ? 1 : 0;
    }
    $answered = (int) db_val(
        "SELECT COUNT(*) FROM report_field_comments c JOIN report_records r ON r.id = c.report_id
          WHERE c.user_id = ? AND r.department_id = ? AND c.parent_id IS NULL
            AND c.thread_status = 'answered' AND c.deleted_at IS NULL AND r.deleted_at IS NULL
            AND r.user_id NOT IN (" . specialist_unviewable_id_sql($isFinal) . ')',
        [$uid, $deptId]
    );
    $notSubmitted = null;
    if ($isFinal) {
        $notSubmitted = (int) db_val(
            "SELECT COUNT(*) FROM users u
              WHERE u.department_id = ? AND u.is_active = 1 AND u.id NOT IN (" . specialist_unviewable_id_sql(true) . ")
                AND NOT EXISTS (SELECT 1 FROM report_records r WHERE r.user_id = u.id AND r.period = ?
                                AND r.status IN ('submitted', 'confirmed') AND r.is_legacy = 0 AND r.deleted_at IS NULL)",
            [$deptId, $period]
        );
    }
    $reviewSections[] = [
        'dept' => $dept, 'isFinal' => $isFinal, 'unchecked' => $unchecked, 'doesCheck' => $doesCheck,
        'answered' => $answered, 'notSubmitted' => $notSubmitted,
    ];
}

// 課長がいない課（管理者に知らせる。K-031）
$departmentsWithoutFinal = can_manage_system($user) ? db_all(
    "SELECT d.id, d.name FROM departments d
      WHERE d.is_active = 1 AND NOT EXISTS (
            SELECT 1 FROM department_reviewers r JOIN users u ON u.id = r.user_id AND u.is_active = 1
             WHERE r.department_id = d.id AND r.is_final = 1)
      ORDER BY d.sort_order, d.id"
) : [];

// 要望・依頼（G-22）: 出した人には管理者側の返信、管理者・補佐には未受付・返信待ちの数
$supportRequestAnsweredCount = support_request_can_submit($user) ? support_request_answered_count((int) $user['id']) : 0;
$supportRequestStaffCounts = support_request_is_staff($user) ? support_request_staff_counts() : null;
// よくある質問のチャットの、まだ対応していない心の不調らしい文・退職に関わる質問（G-25 §2.8・§2.10。システム管理者だけに知らせる）
$faqNoticeLevels = faq_chat_log_notice_levels($user);   // 管理者はすべて、補佐は ID・パスワードを求める質問だけ
$faqDistressCounts = $faqNoticeLevels ? faq_chat_log_unhandled_distress_counts($faqNoticeLevels) : null;
// 無い ID でのログイン（なりすまし・総当たりのおそれ。システム管理者・補佐に知らせる。K-058）
$unknownLoginCount = can_manage_system($user) ? auth_unknown_login_unchecked_count() : 0;
// 予備のコードが残っていない（システム管理者・補佐が初期化した、または使い切った）。本人に作り直しを促す（G-16 §6.2・G-14）
$hasNoBackupCode = $user['totp_enabled_at'] !== null
    && (int) db_val('SELECT COUNT(*) FROM user_backup_codes WHERE user_id = ?', [(int) $user['id']]) === 0;

// あなたの役割と権限（本人だけ。§4.4）
$roleDutyList = role_summary_duty_list($uid);
// 総入れ替えの 2 人（管理者・補佐（開発担当）。いないときは別の補佐。K-075）
$isMassResetMember = security_is_supported() && security_is_mass_reset_member($user);

// 管理のアカウントの点検（K-080）: ふだんのアカウントへの知らせ・点検の依頼と、ほかの人の管理のアカウントの様子
$isPersonalOfAdmin = admin_check_is_personal_of_any($uid);
$emptyAdminCheckAlerts = ['overdue' => [], 'frozen' => []];
$adminCheckAlerts = $isPersonalOfAdmin ? admin_check_alerts_for_others($uid, true)
    : (has_admin_authority($user) ? ['overdue' => admin_check_alerts_for_others($uid, false)['overdue'], 'frozen' => []] : $emptyAdminCheckAlerts);

render('home', [
    'conductAlertCounts'          => conduct_alert_counts($user),   // 困った書き込みの知らせ（K-083 の第 2 段）
    'reflectionAwaitingCount'     => tanka_awaiting_reply_count($user),   // 返事をしていない業務の振り返り（G-29。課長・課長代理）
    'forcedLogoutList'            => forced_logout_notices((int) $user['id']),   // 強制ログアウトの知らせ（本人に 7 日。K-093）
    'dbMaintEventList'            => can_manage_system($user) ? db_maint_recent_events() : [],   // DB の保守（K-084）。管理者・補佐全員に 7 日出す
    // 補佐（開発担当）の鍵の承認待ち（承認を出せる人に）と、保守の承認の期限が近い知らせ（補佐（開発担当）に）（K-091）
    'dbMaintPendingKeyCount'      => db_maint_is_supported() && db_maint_can_approve($user) ? count(db_maint_pending_keys()) : 0,
    'dbMaintApprovalExpiresAt'    => (function () use ($user): ?string {
        if (!db_maint_is_supported() || !is_admin_deputy_lead($user) || is_admin($user)) {
            return null;
        }
        $leadApproval = db_maint_active_approval((int) $user['id']);
        return $leadApproval !== null && (string) $leadApproval['expires_at'] <= date('Y-m-d H:i:s', time() + DB_MAINT_APPROVAL_WARN_DAYS * 86400)
            ? (string) $leadApproval['expires_at'] : null;
    })(),
    'adminNoticeList'             => admin_check_notices_for($uid),
    'adminCheckList'              => admin_check_pending_for($uid),
    'adminCheckAlerts'            => $adminCheckAlerts,
    'securityNoticeList'          => security_notices_of($uid),
    'openFreezeCount'             => has_admin_authority($user) ? count(security_open_freezes()) : 0,
    'isMassResetNeeded'           => $isMassResetMember && security_mass_reset_state()['isNeeded'],
    'hasMassResetRequest'         => $isMassResetMember && security_mass_reset_request() !== null,
    'isDeputyMissing'             => can_manage_system($user) && admin_deputy_plain_count() === 0,
    'hasLeadRecoveryRequest'      => (is_admin($user) || is_admin_deputy($user)) && security_lead_recovery_request() !== null,
    'hasUnreadableBackupCode'     => security_has_unreadable_backup_codes($uid),
    'roleLabelList'               => role_summary_label_list($user),
    'roleDutyTextList'            => array_map('role_summary_duty_text', $roleDutyList),
    'rolePermissionList'          => role_summary_permission_list($user, $roleDutyList),
    'hasNoBackupCode'             => $hasNoBackupCode,
    'activeNoticeList'            => notices_active(5),   // 更新のお知らせ（便利機能 A）
    'supportRequestAnsweredCount' => $supportRequestAnsweredCount,
    'supportRequestStaffCounts'   => $supportRequestStaffCounts,
    'faqDistressCounts'           => $faqDistressCounts,
    'unknownLoginCount'           => $unknownLoginCount,
    'departmentsWithoutFinal' => $departmentsWithoutFinal,
    'title'          => 'ホーム',
    'user'           => $user,
    'period'         => $period,
    'prevPeriod'     => $prevPeriod,
    'mine'           => $mine,
    'prev'           => $prev,
    'closeDate'      => $closeDate,
    'closeSoon'      => $closeSoon,
    'openComments'   => $openComments,
    'surveys'        => $surveys,
    'reviewSections' => $reviewSections,
]);
