<?php

declare(strict_types=1);

// ====================================================================
// G-14 組織・ユーザーの管理: 課・確認者・注意の言葉（詳細設計書 G14_org_users.md）
// ユーザーの編集は admin_user_edit.php
// ====================================================================

$user = page_start();
require_system_manager($user);

$tab = get_str('tab', 'departments');
if (!in_array($tab, ['departments', 'users', 'words', 'bulk'], true)) {
    $tab = 'departments';
}
$errors = [];

// ---- 一括（CSV）: 今の組織の出力（G-14 §6.8） ----
if ($tab === 'bulk' && ($_GET['csv'] ?? '') === '1') {
    audit_log('export', 'export:organization');
    $organizationCsvBody = export_csv(
        ['社外秘', '組織（ユーザーの所属・ライン・役割）', '出力者: ' . $user['login_id'] . '  出力日時: ' . date('Y-m-d H:i')],
        ORG_CSV_COLUMNS,
        org_csv_current_rows()
    );
    send_security_headers();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="organization_' . date('Ymd-Hi') . '.csv"');
    echo $organizationCsvBody;
    exit;
}
$bulkPlan = null;   // 取り込んだ CSV の計画（変わる内容を確かめる画面に出す）

if (is_post() && post_str('action') === 'bulk_preview') {
    // 取り込む: 読んで計画を作るだけ（DB は変えない）。計画はセッションに置き、「反映する」で使う
    $tab = 'bulk';
    $uploadedFile = $_FILES['org_csv'] ?? null;
    if (!is_array($uploadedFile) || ($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $uploadedFile['tmp_name'])) {
        $errors[] = msg('CSV のファイルを選んでください');
    } elseif ((int) $uploadedFile['size'] > 1024 * 1024) {
        $errors[] = msg('ファイルが大きすぎます（1 MB まで）');
    } else {
        $uploadedCsvText = (string) file_get_contents((string) $uploadedFile['tmp_name']);
        if (preg_match('//u', $uploadedCsvText) !== 1) {   // UTF-8 として正しいか
            $errors[] = msg('CSV は UTF-8 で保存してください（出力したファイルを Excel で直したときは「CSV UTF-8」で保存）');
        } else {
            $bulkPlan = org_csv_plan($uploadedCsvText, (int) $user['id']);
            $bulkPlan['token'] = random_token(16);
            // 予約するときのため、取り込んだ CSV も持っておく（便利機能 G）
            $_SESSION['org_csv_plan'] = ['token' => $bulkPlan['token'], 'createdAt' => time(), 'plan' => $bulkPlan, 'csvText' => $uploadedCsvText];
        }
    }
} elseif (is_post() && post_str('action') === 'bulk_schedule') {
    // 予約: 取り込んだ CSV を、予約した日に反映する（便利機能 G）
    rk_begin('admin.org.bulk_schedule', (int) $user['id']);
    $storedPlan = $_SESSION['org_csv_plan'] ?? null;
    if (!is_array($storedPlan) || !hash_equals((string) $storedPlan['token'], post_str('plan_token')) || time() - (int) $storedPlan['createdAt'] > 1800
        || $storedPlan['plan']['errorTextList'] || !isset($storedPlan['csvText'])) {
        rk_cancel();
        flash('error', msg('取り込んだ内容が見つからないか、30 分を過ぎました。もう一度取り込んでください'));
        redirect('/admin/org.php?tab=bulk');
    }
    $applyOnText = post_str('apply_on');
    $applyOnDate = DateTime::createFromFormat('!Y-m-d', $applyOnText);
    if ($applyOnDate === false || $applyOnText <= date('Y-m-d') || $applyOnDate->getTimestamp() > time() + ORG_SCHEDULE_MAX_DAYS * 86400) {
        rk_cancel();
        flash('error', msg('予約する日は、明日から 1 年以内の日にしてください（今日反映するときは「すぐに反映する」）'));
        redirect('/admin/org.php?tab=bulk');
    }
    db_exec('INSERT INTO org_schedules (apply_on, csv_text, change_count, status, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?)',
        [$applyOnText, (string) $storedPlan['csvText'], count($storedPlan['plan']['changeList']), 'scheduled', (int) $user['id'], now()]);
    $scheduleId = (int) db()->lastInsertId();
    unset($_SESSION['org_csv_plan']);
    audit_log('admin', 'organization:schedule:' . $scheduleId . ':create:' . $applyOnText);
    flash('success', msg('{date} に組織を反映するよう予約しました（{count} 人）。その日に、その時点の組織に対してもう一度確かめてから反映します', ['date' => display_date($applyOnText), 'count' => count($storedPlan['plan']['changeList'])]));
    rk_done('/admin/org.php?tab=bulk');
} elseif (is_post() && post_str('action') === 'schedule_cancel') {
    rk_begin('admin.org.schedule_cancel', (int) $user['id']);
    $cancelledScheduleId = input_id('schedule_id', 'POST');
    db_exec("UPDATE org_schedules SET status = 'cancelled', finished_at = ? WHERE id = ? AND status = 'scheduled'", [now(), $cancelledScheduleId]);
    audit_log('admin', 'organization:schedule:' . $cancelledScheduleId . ':cancel');
    flash('success', msg('予約を取り消しました'));
    rk_done('/admin/org.php?tab=bulk');
} elseif (is_post() && post_str('action') === 'bulk_apply') {
    rk_begin('admin.org.bulk_apply', (int) $user['id']);
    $storedPlan = $_SESSION['org_csv_plan'] ?? null;
    if (!is_array($storedPlan) || !hash_equals((string) $storedPlan['token'], post_str('plan_token')) || time() - (int) $storedPlan['createdAt'] > 1800
        || $storedPlan['plan']['errorTextList']) {
        rk_cancel();
        flash('error', msg('取り込んだ内容が見つからないか、30 分を過ぎました。もう一度取り込んでください'));
        redirect('/admin/org.php?tab=bulk');
    }
    $changedUserCount = org_csv_apply($storedPlan['plan']);
    unset($_SESSION['org_csv_plan']);
    audit_log('admin', 'organization:bulk_apply:' . $changedUserCount);
    flash('success', msg('組織を反映しました（{count} 人）', ['count' => $changedUserCount]));
    rk_done('/admin/org.php?tab=bulk');
} elseif (is_post()) {
    $action = post_str('action');
    rk_begin('admin.org.' . $action, (int) $user['id']);

    if ($action === 'dept_save') {
        // 課の名前・並び順・有効・管理担当（システム全体の管理。締め日・管理の仕方は課長が「課の管理」で決める。K-042）
        $id = isset($_POST['id']) && $_POST['id'] !== '' ? input_id('id', 'POST') : null;
        $name = post_str('name');
        $sort = post_str('sort_order');
        validate_text($name, '課の名前', 40, true, $errors);
        // 並び順: 空なら 0。0〜999999 の整数でなければ断る（範囲外・負の数・数字以外を黙って 0 にしない）
        $sortN = 0;
        if ($sort !== '') {
            if (preg_match('/\A\d{1,6}\z/', $sort) === 1) {
                $sortN = (int) $sort;
            } else {
                $errors[] = msg('並び順は 0〜999999 の整数にしてください');
            }
        }
        $dup = db_val('SELECT id FROM departments WHERE name = ? AND id <> ?', [$name, $id ?? 0]);
        if ($dup !== null) {
            $errors[] = msg('同じ名前の課があります');
        }
        $active = $id === null || ($_POST['is_active'] ?? '') === '1' ? 1 : 0;
        $isManagementDepartment = ($_POST['is_management'] ?? '') === '1';
        // この課の部長（困った書き込みの知らせの 1 段目。K-083。空なら人財管理者へ）。部長以上の印か役職が部長の、有効な人だけ
        $headUserId = null;
        $headRaw = post_str('head_user_id');
        if ($headRaw !== '') {
            if (preg_match('/\A\d+\z/', $headRaw) !== 1 || !in_array((int) $headRaw, array_map('intval', array_column(conduct_head_candidates(), 'id')), true)) {
                $errors[] = msg('部長が正しくありません（部長以上の印か、役職が部長の人を選んでください）');
            } else {
                $headUserId = (int) $headRaw;
            }
        }
        if ($id !== null && $active === 0) {
            $members = (int) db_val('SELECT COUNT(*) FROM users WHERE department_id = ? AND is_active = 1', [$id]);
            if ($members > 0) {
                $errors[] = msg('所属している人がいるため、無効にできません');
            }
        }
        if (!$errors) {
            if ($id === null) {
                db_exec("INSERT INTO departments (name, sort_order, close_day, is_active, review_scope, created_at, updated_at) VALUES (?, ?, NULL, 1, 'department', ?, ?)", [$name, $sortN, now(), now()]);
                $id = (int) db()->lastInsertId();
                audit_log('admin', 'department:' . $id . ':create');
            } else {
                if (db_one('SELECT id FROM departments WHERE id = ?', [$id]) === null) {
                    error_page(404);
                }
                db_exec('UPDATE departments SET name = ?, sort_order = ?, is_active = ?, updated_at = ? WHERE id = ?', [$name, $sortN, $active, now(), $id]);
                audit_log('admin', 'department:' . $id . ':update');
            }
            if (conduct_alert_is_supported() && $id !== null && (string) (db_val('SELECT head_user_id FROM departments WHERE id = ?', [$id]) ?? '') !== (string) ($headUserId ?? '')) {
                db_exec('UPDATE departments SET head_user_id = ? WHERE id = ?', [$headUserId, $id]);
                audit_log('admin', 'department:' . $id . ':head');
            }
            // 管理担当の課（1 つだけ）。外したときは、この課が管理担当だったときだけ空にする
            if ($isManagementDepartment) {
                db_exec("INSERT INTO app_state (name, value) VALUES ('management_department_id', ?) ON CONFLICT(name) DO UPDATE SET value = excluded.value", [(string) $id]);
            } elseif (management_department_id() === $id) {
                db_exec("DELETE FROM app_state WHERE name = 'management_department_id'");
            }
            flash('success', msg('保存しました'));
            rk_done('/admin/org.php?tab=departments&edit=' . $id);
        }
        rk_cancel();

    } elseif ($action === 'succession_save') {
        // 引き継ぐ課（組織の改訂の前の課）。この課の確認者が、選んだ課の報告も見られるようになる
        $successorDepartmentId = input_id('dept_id', 'POST');
        if (db_one('SELECT id FROM departments WHERE id = ?', [$successorDepartmentId]) === null) {
            error_page(404);
        }
        $predecessorIdTextList = $_POST['predecessor_ids'] ?? [];
        if (!is_array($predecessorIdTextList)) {
            error_page(400);
        }
        // この課を（直接・間接に）引き継いでいる課は選べない（輪になるため）
        $forbiddenDepartmentIdSet = [$successorDepartmentId => true];
        $pendingDepartmentIdList = [$successorDepartmentId];
        while ($pendingDepartmentIdList) {
            $predecessorCheckId = array_pop($pendingDepartmentIdList);
            foreach (db_all('SELECT successor_department_id FROM department_successions WHERE predecessor_department_id = ?', [$predecessorCheckId]) as $successionRow) {
                $laterDepartmentId = (int) $successionRow['successor_department_id'];
                if (!isset($forbiddenDepartmentIdSet[$laterDepartmentId])) {
                    $forbiddenDepartmentIdSet[$laterDepartmentId] = true;
                    $pendingDepartmentIdList[] = $laterDepartmentId;
                }
            }
        }
        $predecessorIdList = [];
        foreach ($predecessorIdTextList as $predecessorIdText) {
            if (!is_string($predecessorIdText) || preg_match('/\A\d{1,10}\z/', $predecessorIdText) !== 1
                || db_one('SELECT id FROM departments WHERE id = ?', [(int) $predecessorIdText]) === null) {
                error_page(400);
            }
            if (isset($forbiddenDepartmentIdSet[(int) $predecessorIdText])) {
                rk_cancel();
                flash('error', msg('この課を引き継いでいる課は、引き継ぐ課に選べません（輪になります）'));
                redirect('/admin/org.php?tab=departments&edit=' . $successorDepartmentId);
            }
            $predecessorIdList[] = (int) $predecessorIdText;
        }
        tx(function () use ($successorDepartmentId, $predecessorIdList, $user): void {
            db_exec('DELETE FROM department_successions WHERE successor_department_id = ?', [$successorDepartmentId]);
            foreach (array_unique($predecessorIdList) as $predecessorDepartmentId) {
                db_exec('INSERT INTO department_successions (predecessor_department_id, successor_department_id, created_by, created_at) VALUES (?, ?, ?, ?)',
                    [$predecessorDepartmentId, $successorDepartmentId, (int) $user['id'], now()]);
            }
        });
        audit_log('admin', 'department:' . $successorDepartmentId . ':succession');
        flash('success', msg('引き継ぐ課を保存しました。この課の確認者は、引き継いだ課の報告も見られます'));
        rk_done('/admin/org.php?tab=departments&edit=' . $successorDepartmentId . '#dept-succession');

    } elseif ($action === 'final_save') {
        // 課長（最終確認者）を決める。課長代理・主任・項目管理者・ラインは、その課の課長が「課の管理」で決める（K-042）
        $deptId = input_id('dept_id', 'POST');
        if (db_one('SELECT id FROM departments WHERE id = ?', [$deptId]) === null) {
            error_page(404);
        }
        $finalUserIdText = post_str('final_user_id');
        $finalUserId = null;
        if ($finalUserIdText !== '') {
            if (preg_match('/\A\d{1,10}\z/', $finalUserIdText) !== 1 || db_one('SELECT id FROM users WHERE id = ? AND is_active = 1', [(int) $finalUserIdText]) === null) {
                error_page(400);
            }
            if (specialist_title_of((int) $finalUserIdText) !== '') {
                error_page(400, msg('専門職の人は、課長・確認者・項目管理者にできません。'));
            }
            if (is_system_account_id((int) $finalUserIdText)) {
                error_page(400, msg('システム管理者・補佐のアカウントは、課長・確認者・項目管理者にできません。'));
            }
            $finalUserId = (int) $finalUserIdText;
        }
        // 役職が課長・部長でない人を新しく課長にするときは、確かめの画面を出してから保存する（K-069。課長の代わり・お試しなどで任せることはある）
        $isRoleTitleMismatch = $finalUserId !== null && !role_title_fits_final((string) db_val('SELECT role_title FROM users WHERE id = ?', [$finalUserId]));
        if ($isRoleTitleMismatch && post_str('role_mismatch_ok') !== '1' && !is_final_reviewer_of($finalUserId, $deptId)) {
            rk_cancel();
            redirect('/admin/org.php?tab=departments&edit=' . $deptId . '&final_check=' . $finalUserId . '#dept-final');
        }
        tx(function () use ($deptId, $finalUserId): void {
            // 今の課長は、課長の役を外す（課長代理・主任の役には残さない）
            db_exec('DELETE FROM department_reviewers WHERE department_id = ? AND is_final = 1', [$deptId]);
            if ($finalUserId !== null) {
                db_exec('DELETE FROM department_reviewers WHERE department_id = ? AND user_id = ?', [$deptId, $finalUserId]);
                db_exec('INSERT INTO department_reviewers (department_id, user_id, is_final, sort_order, team_id, does_check) VALUES (?, ?, 1, 0, NULL, 1)', [$deptId, $finalUserId]);
            }
        });
        audit_log('admin', 'department:' . $deptId . ':final' . ($isRoleTitleMismatch ? ';role_title_mismatch' : ''));
        flash('success', $finalUserId === null ? msg('課長を外しました') : msg('課長を保存しました'));
        rk_done('/admin/org.php?tab=departments&edit=' . $deptId . '#dept-final');

    } elseif ($action === 'word_add') {
        $tab = 'words';
        $word = post_str('word');
        validate_text($word, '言葉', 20, true, $errors);
        if (!$errors && db_val('SELECT 1 FROM warning_words WHERE word = ?', [$word]) !== null) {
            $errors[] = msg('同じ言葉があります');
        }
        if (!$errors) {
            db_exec('INSERT INTO warning_words (word, created_at) VALUES (?, ?)', [$word, now()]);
            audit_log('admin', 'word:' . (int) db()->lastInsertId() . ':add');
            rk_done('/admin/org.php?tab=words');
        }
        rk_cancel();
    } elseif ($action === 'word_delete') {
        $id = input_id('id', 'POST');
        db_exec('DELETE FROM warning_words WHERE id = ?', [$id]);
        audit_log('admin', 'word:' . $id . ':delete');
        rk_done('/admin/org.php?tab=words');
    } else {
        error_page(400);
    }
}

$vars = ['title' => '組織・ユーザー', 'user' => $user, 'tab' => $tab, 'errors' => $errors];

if ($tab === 'departments') {
    // 無効の課（組織の改訂で無くした課・お試しの課など）は、ふだんは一覧に出さない。「無効の課も見る」で出す
    $vars['showInactiveDepartments'] = get_str('dept_state') === 'all';
    $vars['departments'] = departments_all(!$vars['showInactiveDepartments']);
    $vars['inactiveDepartmentCount'] = (int) db_val('SELECT COUNT(*) FROM departments WHERE is_active = 0');
    $vars['reviewers'] = [];
    foreach (db_all('SELECT r.department_id, r.is_final, u.id AS user_id, u.display_name, u.role_title FROM department_reviewers r JOIN users u ON u.id = r.user_id AND u.is_active = 1 ORDER BY r.is_final DESC, r.sort_order') as $r) {
        $vars['reviewers'][(int) $r['department_id']][] = $r;
    }
    // 課員（課 ID => 有効な課員の行）と、兼務でその課の課長・確認者をしている人（課 ID => 行）。だれがいるのかを一覧と課の編集で見るため
    $vars['memberRowListByDepartmentId'] = [];
    foreach (db_all(
        'SELECT u.id, u.login_id, u.display_name, u.role_title, u.department_id, t.name || \'（\' || t.line_no || \'）\' AS team_name, r.is_final, (r.user_id IS NOT NULL) AS is_reviewer, rt.name || \'（\' || rt.line_no || \'）\' AS reviewer_team_name
           FROM users u
           LEFT JOIN department_teams t ON t.id = u.team_id
           LEFT JOIN department_reviewers r ON r.user_id = u.id AND r.department_id = u.department_id
           LEFT JOIN department_teams rt ON rt.id = r.team_id
          WHERE u.is_active = 1 AND u.department_id IS NOT NULL AND u.login_id IS NOT NULL
          ORDER BY COALESCE(r.is_final, 0) DESC, (r.user_id IS NOT NULL) DESC, t.sort_order, u.display_name'
    ) as $memberRow) {
        $vars['memberRowListByDepartmentId'][(int) $memberRow['department_id']][] = $memberRow;
    }
    $vars['concurrentRowListByDepartmentId'] = [];
    foreach (db_all(
        'SELECT r.department_id, r.is_final, rt.name || \'（\' || rt.line_no || \'）\' AS reviewer_team_name, u.id, u.login_id, u.display_name, u.role_title, d.name AS home_department_name
           FROM department_reviewers r
           JOIN users u ON u.id = r.user_id AND u.is_active = 1
           LEFT JOIN departments d ON d.id = u.department_id
           LEFT JOIN department_teams rt ON rt.id = r.team_id
          WHERE r.department_id IS NOT u.department_id
          ORDER BY r.is_final DESC, u.display_name'
    ) as $concurrentRow) {
        $vars['concurrentRowListByDepartmentId'][(int) $concurrentRow['department_id']][] = $concurrentRow;
    }
    // 引き継いだ課の名前（課 ID => 改訂前の課の名前の一覧）
    $vars['predecessorNameListByDepartmentId'] = [];
    foreach (db_all('SELECT s.successor_department_id, d.name FROM department_successions s JOIN departments d ON d.id = s.predecessor_department_id ORDER BY d.sort_order, d.id') as $successionRow) {
        $vars['predecessorNameListByDepartmentId'][(int) $successionRow['successor_department_id']][] = (string) $successionRow['name'];
    }
    $editId = isset($_GET['edit']) ? input_id('edit') : null;
    $vars['edit'] = null;
    if ($editId !== null) {
        $vars['edit'] = db_one('SELECT * FROM departments WHERE id = ?', [$editId]);
        if ($vars['edit'] === null) {
            error_page(404);
        }
        // 課長の候補（有効な人。この課の人を上に）
        $vars['candidates'] = db_all(
            'SELECT u.id, u.login_id, u.display_name, u.role_title, u.department_id, d.name AS dept_name, COALESCE(r.is_final, 0) AS is_final
               FROM users u
               LEFT JOIN departments d ON d.id = u.department_id
               LEFT JOIN department_reviewers r ON r.user_id = u.id AND r.department_id = ?
              WHERE u.is_active = 1 AND u.is_admin = 0 AND u.is_admin_deputy = 0
              ORDER BY (u.department_id = ?) DESC, u.display_name',
            [$editId, $editId]
        );
        $vars['candidates'] = array_values(array_filter($vars['candidates'], function (array $candidateRow): bool {
            return specialist_title_of((int) $candidateRow['id']) === '';   // 専門職は課長にしない（K-074）
        }));
        // 選ぶ欄では、この課の人・ほかの課の課長と部長（役職）・ほかの人に分けて出す（人が多いときに探しやすくする）
        $vars['candidateGroups'] = ['この課の人' => [], 'ほかの課の課長・部長' => [], 'ほかの人' => []];
        foreach ($vars['candidates'] as $candidateRow) {
            if ((int) $candidateRow['department_id'] === $editId) {
                $vars['candidateGroups']['この課の人'][] = $candidateRow;
            } elseif (role_title_fits_final((string) $candidateRow['role_title'])) {
                $vars['candidateGroups']['ほかの課の課長・部長'][] = $candidateRow;
            } else {
                $vars['candidateGroups']['ほかの人'][] = $candidateRow;
            }
        }
        // 役職が課長・部長でない人を課長に選んだときの確かめ（final_save から戻る。K-069）
        $vars['finalCheckCandidate'] = null;
        if (isset($_GET['final_check'])) {
            $finalCheckUserId = input_id('final_check');
            foreach ($vars['candidates'] as $candidateRow) {
                if ((int) $candidateRow['id'] === $finalCheckUserId && !role_title_fits_final((string) $candidateRow['role_title'])) {
                    $vars['finalCheckCandidate'] = $candidateRow;
                }
            }
        }
    }
    $vars['managementDepartmentId'] = management_department_id();
    if ($vars['edit'] !== null) {
        $vars['teamList'] = department_teams_of((int) $vars['edit']['id'], false);
        $vars['predecessorIdSet'] = [];
        foreach (db_all('SELECT predecessor_department_id FROM department_successions WHERE successor_department_id = ?', [$editId]) as $successionRow) {
            $vars['predecessorIdSet'][(int) $successionRow['predecessor_department_id']] = true;
        }
        $vars['allDepartmentList'] = db_all('SELECT id, name, is_active FROM departments WHERE id <> ? ORDER BY is_active DESC, sort_order, id', [$editId]);
    }
    $vars['newForm'] = isset($_GET['new']);
} elseif ($tab === 'users') {
    $deptFilter = get_str('dept');
    $state = get_str('state', 'active');
    $q = trim(get_str('q'));
    $where = [];
    $params = [];
    if ($deptFilter !== '' && preg_match('/\A\d+\z/', $deptFilter) === 1) {
        $where[] = 'u.department_id = ?';
        $params[] = (int) $deptFilter;
    }
    if ($state === 'active') {
        $where[] = 'u.is_active = 1';
    } elseif ($state === 'inactive') {
        $where[] = 'u.is_active = 0';
    }
    if ($q !== '') {
        $where[] = "(u.login_id LIKE ? ESCAPE '\\' OR u.display_name LIKE ? ESCAPE '\\')";
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $params[] = $like;
        $params[] = $like;
    }
    $vars['users'] = db_all(
        "SELECT u.*, d.name AS dept_name, t.name || '（' || t.line_no || '）' AS team_name,
                (SELECT GROUP_CONCAT(d2.name || CASE r.is_final WHEN 1 THEN '（課長）' ELSE '（確認者' || COALESCE('・' || rt.name || '（' || rt.line_no || '）', '') || '）' END, '、')
                   FROM department_reviewers r JOIN departments d2 ON d2.id = r.department_id
                   LEFT JOIN department_teams rt ON rt.id = r.team_id WHERE r.user_id = u.id) AS roles,
                (SELECT COUNT(*) FROM department_reviewers fr WHERE fr.user_id = u.id AND fr.is_final = 1) AS final_department_count
           FROM users u LEFT JOIN departments d ON d.id = u.department_id LEFT JOIN department_teams t ON t.id = u.team_id"
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY d.sort_order, u.display_name',
        $params
    );
    $vars['departments'] = departments_all();
    $vars['deptFilter'] = $deptFilter;
    $vars['state'] = $state;
    $vars['q'] = $q;
} elseif ($tab === 'bulk') {
    $vars['bulkPlan'] = $bulkPlan;
    $vars['scheduleList'] = db_all('SELECT s.id, s.apply_on, s.change_count, s.status, s.result_text, s.created_at, s.finished_at, u.display_name AS created_by_name
                                       FROM org_schedules s LEFT JOIN users u ON u.id = s.created_by ORDER BY s.apply_on DESC, s.id DESC LIMIT 30');
} else {
    $vars['words'] = db_all('SELECT * FROM warning_words ORDER BY word');
}

$vars['headCandidateList'] = conduct_alert_is_supported() ? conduct_head_candidates() : null;   // 課の部長の候補（K-083）
render('admin_org', $vars);
