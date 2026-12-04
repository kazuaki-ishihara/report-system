<?php

declare(strict_types=1);

// ====================================================================
// G-21 管理のトップ（詳細設計書 G21_admin_home.md）
// 管理の仕事ごとにカードを並べ、今の状態（気付くべきこと）と入口を出す。報告の中身は出さない。
// ====================================================================

$user = page_start();
$adminMenuItemList = array_values(array_filter(admin_menu_items($user), function (array $menuItem): bool {
    return $menuItem[0] !== '/admin/index.php';
}));
if (!$adminMenuItemList) {
    error_page(403);
}
$isAdmin = has_admin_authority($user);   // 管理者と補佐（開発担当。K-059）
$isOperatorDeputy = !$isAdmin && is_admin_deputy($user);
$canManageSystem = can_manage_system($user);

// ---- メンテナンスの開始・終了（便利機能 F。管理者・補佐） ----
$maintenanceErrorTextList = [];
if (is_post()) {
    if (!$canManageSystem) {
        error_page(403);
    }
    $action = post_str('action');
    if (!in_array($action, ['maintenance_start', 'maintenance_end'], true)) {
        error_page(400);
    }
    rk_begin('admin.' . $action, (int) $user['id']);
    if ($action === 'maintenance_end') {
        maintenance_end();
        audit_log('admin', 'maintenance:end');
        flash('success', msg('メンテナンスを終えました'));
        rk_done('/admin/index.php');
    }
    $untilInputText = post_str('until');   // 日時の部品の値（2026-11-13T18:00）
    $untilDateTime = DateTime::createFromFormat('!Y-m-d\TH:i', $untilInputText);
    $maintenanceMessageText = post_str('message');
    if ($untilDateTime === false) {
        $maintenanceErrorTextList[] = msg('終わる日時を入れてください');
    } elseif ($untilDateTime->format('Y-m-d H:i:s') <= now()) {
        $maintenanceErrorTextList[] = msg('終わる日時は、今より後にしてください');
    } elseif ($untilDateTime->getTimestamp() > time() + 7 * 86400) {
        $maintenanceErrorTextList[] = msg('メンテナンスは 7 日以内にしてください');
    }
    validate_text($maintenanceMessageText, msg('一言'), MAINTENANCE_MESSAGE_MAX_LENGTH, false, $maintenanceErrorTextList);
    $graceSeconds = maintenance_grace_seconds();   // 押してからメンテナンス中になるまでの猶予（入力中の報告を下書きに保存させる。K-095）
    if (!$maintenanceErrorTextList && $untilDateTime->getTimestamp() <= time() + $graceSeconds) {
        $maintenanceErrorTextList[] = msg('終わる日時は、メンテナンス中になる時刻（{minutes} 分後）より後にしてください', ['minutes' => (int) ceil($graceSeconds / 60)]);
    }
    $hasMaintenanceKeys = db_maint_is_supported() && db_maint_active_keys();
    if (!$maintenanceErrorTextList && $graceSeconds > 0) {
        // 猶予のあとにメンテナンス中になる。DB の写しは、猶予の間の下書きの保存が済んでから作る（写しのあとの変更で取り込みが断られないように）
        maintenance_start($untilDateTime->format('Y-m-d H:i:s'), $maintenanceMessageText, (int) $user['id'], $graceSeconds, $hasMaintenanceKeys);
        audit_log('admin', 'maintenance:start:' . $untilDateTime->format('Y-m-d H:i'));
        flash('success', msg('{starts} にメンテナンス中になります（{until} まで）。それまでの間に、報告を書いている人の入力を下書きに保存させます', [
            'starts' => display_datetime(date('Y-m-d H:i:s', time() + $graceSeconds)), 'until' => display_datetime($untilDateTime->format('Y-m-d H:i:s'))]));
        rk_done('/admin/index.php');
    }
    if (!$maintenanceErrorTextList) {
        maintenance_start($untilDateTime->format('Y-m-d H:i:s'), $maintenanceMessageText, (int) $user['id']);
        audit_log('admin', 'maintenance:start:' . $untilDateTime->format('Y-m-d H:i'));
        flash('success', msg('メンテナンス中にしました（{until} まで）', ['until' => display_datetime($untilDateTime->format('Y-m-d H:i:s'))]));
        // 保守の鍵があれば、DB の暗号化した写しを自動で作る（ライトプランでの保守。K-084）
        if ($hasMaintenanceKeys) {
            try {
                $exportCode = db_maint_create_export($user);
                flash('info', msg('DB の暗号化した写し {code}.rkx を作りました（DB の保守の画面）', ['code' => (string) $exportCode]));
            } catch (Throwable $exportError) {
                app_log('WARN DB の写しを作れませんでした: ' . $exportError->getMessage());
                flash('error', msg('DB の写しを作れませんでした。DB の保守の画面で「写しを作る」を押してください'));
            }
        }
        rk_done('/admin/index.php');
    }
    rk_cancel();
}

/**
 * カード: 管理の区分ごとの説明と、今の状態（数・気付くべきこと）。
 * statusList の要素: ['text' => 表示, 'isAttention' => 目立たせるか]
 */
$cardList = [];
foreach ($adminMenuItemList as $adminMenuItem) {
    [$sectionPath, $sectionLabel] = $adminMenuItem;
    $cardGroupLabel = $adminMenuItem[3] !== '' ? $adminMenuItem[3] : $adminMenuItem[2];   // カードを分ける見出し（K-096）
    $statusList = [];
    $descriptionText = '';
    if ($sectionPath === '/admin/fields.php') {
        $descriptionText = '報告の様式（共通の項目・課の項目・選択肢・課ごとの選択肢）';
        $statusList[] = ['text' => '有効な項目 ' . (int) db_val('SELECT COUNT(*) FROM report_fields WHERE is_active = 1') . ' 件', 'isAttention' => false];
    } elseif ($sectionPath === '/admin/comment_templates.php') {
        $descriptionText = 'コメントで選んで使う定型文（課の定型文・自分の定型文）';
        $statusList[] = ['text' => '自分の定型文 ' . (int) db_val('SELECT COUNT(*) FROM personal_comment_templates WHERE user_id = ?', [(int) $user['id']]) . ' 件', 'isAttention' => false];
    } elseif ($sectionPath === '/admin/messages.php') {
        $descriptionText = '画面に出す文言（全体で 1 つ）';
        $statusList[] = ['text' => '変えた文言 ' . (int) db_val('SELECT COUNT(*) FROM ui_messages') . ' 件', 'isAttention' => false];
    } elseif ($sectionPath === '/admin/notices.php') {
        $descriptionText = 'システムの改善や変更を、全員のホームに知らせる（出す期間の間だけ）';
        $statusList[] = ['text' => '出しているお知らせ ' . count(notices_active(100)) . ' 件', 'isAttention' => false];
    } elseif ($sectionPath === '/admin/faq_logs.php') {
        $descriptionText = 'よくある質問のチャットで聞かれた質問と返した答え。答えられなかった質問・解決しない答え・不適切な表現';
        faq_chat_log_ensure_table();
        $weekAgoText = date('Y-m-d H:i:s', time() - 7 * 86400);
        $unansweredCount = (int) db_val("SELECT COUNT(*) FROM faq_chat_logs WHERE asked_at >= ? AND (result = 'no_match' OR feedback IN ('unsolved', 'asked'))", [$weekAgoText]);
        $abusiveCount = (int) db_val("SELECT COUNT(*) FROM faq_chat_logs WHERE asked_at >= ? AND result = 'abusive'", [$weekAgoText]);
        $faqDistressCounts = faq_chat_log_unhandled_distress_counts(faq_chat_log_notice_levels($user));   // 補佐は ID・パスワードだけ
        $distressRetirementCount = $faqDistressCounts['urgent'] + $faqDistressCounts['concern'] + $faqDistressCounts['retirement'];
        if ($distressRetirementCount > 0) {
            $statusList[] = ['text' => '心の不調・退職に関わる質問（未対応） ' . $distressRetirementCount . ' 件', 'isAttention' => true];
        }
        if ($faqDistressCounts['violence'] > 0) {
            $statusList[] = ['text' => '人への暴力を書いた文（未対応） ' . $faqDistressCounts['violence'] . ' 件', 'isAttention' => true];
        }
        if ($faqDistressCounts['sabotage'] > 0) {
            $statusList[] = ['text' => 'システム・データを壊すと書いた文（未対応） ' . $faqDistressCounts['sabotage'] . ' 件', 'isAttention' => true];
        }
        if ($faqDistressCounts['credential'] > 0) {
            $statusList[] = ['text' => 'ID・パスワードを求める質問（未対応） ' . $faqDistressCounts['credential'] . ' 件', 'isAttention' => true];
        }
        $statusList[] = ['text' => '答えられなかった質問（7 日） ' . $unansweredCount . ' 件', 'isAttention' => false];
        if ($abusiveCount > 0) {
            $statusList[] = ['text' => '不適切な表現（7 日） ' . $abusiveCount . ' 件', 'isAttention' => true];
        }
    } elseif ($sectionPath === '/admin/department.php') {
        $descriptionText = has_admin_authority($user) ? '各課の締め日・管理の仕方・確認者（課長代理・主任）・チェックする人・項目管理者・ライン'
            : '自分の課の締め日・管理の仕方・確認者（課長代理・主任）・チェックする人・項目管理者・ライン';
        $finalDepartmentCount = (int) db_val('SELECT COUNT(*) FROM department_reviewers r JOIN departments d ON d.id = r.department_id AND d.is_active = 1 WHERE r.user_id = ? AND r.is_final = 1', [(int) $user['id']]);
        if (has_admin_authority($user)) {
            $finalDepartmentCount = (int) db_val('SELECT COUNT(*) FROM departments WHERE is_active = 1');   // 管理者・補佐（開発担当）はどの課も（K-097）
        }
        $statusList[] = ['text' => '管理する課 ' . $finalDepartmentCount, 'isAttention' => false];
    } elseif ($sectionPath === '/requests/index.php') {
        $descriptionText = '課長・確認者・補佐からの改善要望・対応依頼・不具合・質問。対応した内容や検討の結果を返信する';
        $supportRequestCounts = support_request_staff_counts();
        $statusList[] = ['text' => '未受付 ' . $supportRequestCounts['open'] . ' 件', 'isAttention' => $supportRequestCounts['open'] > 0];
        if ($supportRequestCounts['waiting_reply'] > 0) {
            $statusList[] = ['text' => '返信待ち ' . $supportRequestCounts['waiting_reply'] . ' 件', 'isAttention' => true];
        }
    } elseif ($sectionPath === '/admin/projects.php') {
        $descriptionText = '案件コードと社内向けの呼び名（客先名は入れない）。案件台帳との突き合わせ用の CSV';
        $statusList[] = ['text' => '有効な案件 ' . (int) db_val('SELECT COUNT(*) FROM projects WHERE is_active = 1') . ' 件', 'isAttention' => false];
    } elseif ($sectionPath === '/admin/security.php') {
        $descriptionText = '「心当たりがない」と知らせて凍結したアカウントの再初期化、全員の総入れ替え';
        $openFreezeCount = count(security_open_freezes());
        $statusList[] = ['text' => '凍結中 ' . $openFreezeCount . ' 件', 'isAttention' => $openFreezeCount > 0];
    } elseif ($sectionPath === '/admin/org.php') {
        $descriptionText = '課・ライン・ユーザー・確認者・組織の一括の入れ替え（CSV）';
        $departmentWithoutFinalCount = (int) db_val(
            "SELECT COUNT(*) FROM departments d WHERE d.is_active = 1 AND NOT EXISTS (
                SELECT 1 FROM department_reviewers r JOIN users u ON u.id = r.user_id AND u.is_active = 1 WHERE r.department_id = d.id AND r.is_final = 1)"
        );
        $userWithoutTotpCount = (int) db_val('SELECT COUNT(*) FROM users WHERE is_active = 1 AND totp_enabled_at IS NULL');
        $lockedUserCount = (int) db_val('SELECT COUNT(*) FROM users WHERE is_active = 1 AND locked_until IS NOT NULL AND locked_until > ?', [now()]);
        $statusList[] = ['text' => '有効な課 ' . (int) db_val('SELECT COUNT(*) FROM departments WHERE is_active = 1') . ' ／ 有効なユーザー ' . (int) db_val('SELECT COUNT(*) FROM users WHERE is_active = 1'), 'isAttention' => false];
        if ($departmentWithoutFinalCount > 0) {
            $statusList[] = ['text' => '課長がいない課 ' . $departmentWithoutFinalCount, 'isAttention' => true];
        }
        if ($userWithoutTotpCount > 0) {
            $statusList[] = ['text' => '2 段階認証が未設定の人 ' . $userWithoutTotpCount, 'isAttention' => true];
        }
        if ($lockedUserCount > 0) {
            $statusList[] = ['text' => 'ロック中の人 ' . $lockedUserCount, 'isAttention' => true];
        }
        // 組織の改訂の予約（便利機能 G）
        $nextScheduleDate = db_val("SELECT MIN(apply_on) FROM org_schedules WHERE status = 'scheduled'");
        if ($nextScheduleDate !== null) {
            $statusList[] = ['text' => '組織の改訂の予約 ' . display_date((string) $nextScheduleDate), 'isAttention' => false];
        }
        $failedScheduleCount = (int) db_val("SELECT COUNT(*) FROM org_schedules WHERE status = 'failed' AND finished_at >= ?", [date('Y-m-d H:i:s', strtotime('-30 days'))]);
        if ($failedScheduleCount > 0) {
            $statusList[] = ['text' => '反映できなかった予約 ' . $failedScheduleCount, 'isAttention' => true];
        }
    } elseif ($sectionPath === '/admin/logs.php') {
        $descriptionText = '閲覧・出力・管理の操作の記録と、削除データ（期間内なら戻せる）';
        $trashLimitText = date('Y-m-d H:i:s', strtotime('-' . (int) cfg('trash_days') . ' days'));
        $trashCount = (int) db_val('SELECT COUNT(*) FROM report_records WHERE deleted_at IS NOT NULL AND deleted_at >= ?', [$trashLimitText])
            + (int) db_val("SELECT COUNT(*) FROM report_field_comments WHERE deleted_at IS NOT NULL AND deleted_at >= ? AND comment_enc <> ''", [$trashLimitText])
            + (int) db_val('SELECT COUNT(*) FROM adhoc_requests WHERE deleted_at IS NOT NULL AND deleted_at >= ?', [$trashLimitText]);
        // 補佐は閲覧・出力の記録を見られないので、ログインと管理の操作の数だけ
        $todayLogCountSql = 'SELECT COUNT(*) FROM access_logs WHERE created_at >= ?' . ($isOperatorDeputy ? " AND action IN ('admin', 'auth')" : '');
        $statusList[] = ['text' => '今日の記録 ' . (int) db_val($todayLogCountSql, [date('Y-m-d') . ' 00:00:00']) . ' 件', 'isAttention' => false];
        if ($isAdmin) {
            // 補佐の代行の操作（直近 7 日）。管理者が確かめる（K-043）
            $deputyOperationCount = (int) db_val('SELECT COUNT(*) FROM access_logs WHERE acted_as_deputy = 1 AND created_at >= ?', [date('Y-m-d H:i:s', strtotime('-7 days'))]);
            if ($deputyOperationCount > 0) {
                $statusList[] = ['text' => '補佐の操作（7 日） ' . $deputyOperationCount . ' 件', 'isAttention' => true];
            }
        }
        $statusList[] = ['text' => '戻せる削除データ ' . $trashCount . ' 件', 'isAttention' => false];
        // ログインの失敗（直近 24 時間）。不正なアクセスに気付くため（K-041）
        $loginFailureCount = (int) db_val("SELECT COUNT(*) FROM access_logs WHERE action = 'auth' AND target LIKE 'login:%' AND target <> 'login:ok' AND created_at >= ?",
            [date('Y-m-d H:i:s', strtotime('-1 day'))]);
        if ($loginFailureCount > 0) {
            $statusList[] = ['text' => 'ログインの失敗（24 時間） ' . $loginFailureCount . ' 件', 'isAttention' => true];
        }
        $unknownLoginCount = auth_unknown_login_unchecked_count();   // 無い ID でのログイン（K-058）
        if ($unknownLoginCount > 0) {
            $statusList[] = ['text' => '無い ID でのログイン（未確認） ' . $unknownLoginCount . ' 件', 'isAttention' => true];
        }
    }
    $cardList[] = ['path' => $sectionPath, 'label' => $sectionLabel, 'description' => $descriptionText, 'statusList' => $statusList, 'groupLabel' => $cardGroupLabel];
}

render('admin_home', [
    'title'                    => '管理のトップ',
    'user'                     => $user,
    'cardList'                 => $cardList,
    'canManageSystem'          => $canManageSystem,
    'backupStatus'             => $canManageSystem ? backup_status() : null,
    'buildLabelText'           => $canManageSystem ? system_build_label() : '',   // 運用中の版（管理者と補佐全員に、ブランチの名前も出す。K-086）
    'maintenanceState'         => maintenance_state(),
    'maintenancePendingState'  => maintenance_pending_state(),   // 猶予の間（K-095）
    'maintenanceGraceMinutes'  => (int) ceil(maintenance_grace_seconds() / 60),
    // メンテナンス中にすると追い出される人の数（画面を開いたときの数。ログインが切れていない人。管理者・補佐を除く。K-094）
    'maintenanceTargetCount'   => $canManageSystem ? active_session_maintenance_target_count() : null,
    'maintenanceErrorTextList' => $maintenanceErrorTextList,
]);
