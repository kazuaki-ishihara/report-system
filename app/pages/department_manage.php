<?php

declare(strict_types=1);

$user = page_start();
$userId = (int) $user['id'];

$department = main_department();
$departmentId = (int) $department['id'];
if (!is_final_reviewer_of($userId, $departmentId)) {
    error_page(403);
}
$selfPath = '/admin/department.php';
$errorTextList = [];

if (is_post()) {
    $action = post_str('action');
    if (!in_array($action, ['settings_save', 'members_save', 'team_add', 'team_update'], true)) {
        error_page(400);
    }
    rk_begin('department.' . $action, $userId);

    if ($action === 'settings_save') {
        $closeDayText = post_str('close_day');
        $closeDay = null;
        if ($closeDayText !== '') {
            if (preg_match('/\A\d{1,2}\z/', $closeDayText) !== 1 || (int) $closeDayText < 1 || (int) $closeDayText > 31) {
                $errorTextList[] = msg('締め日は 1〜31（31 は月末）にしてください');
            } else {
                $closeDay = (int) $closeDayText;
            }
        }
        if (!$errorTextList) {
            db_exec('UPDATE departments SET close_day = ?, updated_at = ? WHERE id = ?', [$closeDay, now(), $departmentId]);
            flash('success', msg('保存しました'));
            rk_done($selfPath . '#dept-basic');
        }

    } elseif ($action === 'members_save') {
        $memberRowList = department_manage_member_rows($departmentId);
        $memberById = [];
        foreach ($memberRowList as $memberRow) {
            $memberById[(int) $memberRow['id']] = $memberRow;
        }
        $teamIdSet = array_fill_keys(array_map('intval', array_column(department_teams_of($departmentId, true), 'id')), true);
        $postedArrayByName = [];
        foreach (['reviewer', 'reviewer_team', 'does_check', 'member_team'] as $postedName) {
            $postedArrayByName[$postedName] = $_POST[$postedName] ?? [];
            if (!is_array($postedArrayByName[$postedName])) {
                error_page(400);
            }
            foreach ($postedArrayByName[$postedName] as $postedUserIdText => $postedValue) {
                if (preg_match('/\A\d{1,10}\z/', (string) $postedUserIdText) !== 1 || !is_string($postedValue) || !isset($memberById[(int) $postedUserIdText])) {
                    error_page(400);
                }
            }
        }
        $teamIdOrNull = function (string $teamIdText) use ($teamIdSet): ?int {
            if ($teamIdText === '') {
                return null;
            }
            if (!isset($teamIdSet[(int) $teamIdText]) || preg_match('/\A\d{1,10}\z/', $teamIdText) !== 1) {
                error_page(400);
            }
            return (int) $teamIdText;
        };
        foreach (['reviewer', 'does_check'] as $postedName) {
            foreach (array_keys($postedArrayByName[$postedName]) as $postedUserId) {
                if (specialist_title_of((int) $postedUserId) !== '') {
                    error_page(400, msg('専門職の人は、課長、確認者にできません。'));
                }
            }
        }
        $savePlanList = [];
        foreach ($memberById as $memberUserId => $memberRow) {
            $isFinalMember = (int) $memberRow['is_final'] === 1;
            $savePlanList[$memberUserId] = [
                'isFinal'      => $isFinalMember,
                'isReviewer'   => $isFinalMember || ($postedArrayByName['reviewer'][$memberUserId] ?? '') === '1',
                'reviewerTeam' => $isFinalMember ? null : $teamIdOrNull((string) ($postedArrayByName['reviewer_team'][$memberUserId] ?? '')),
                'doesCheck'    => $isFinalMember ? 1 : (($postedArrayByName['does_check'][$memberUserId] ?? '') === '1' ? 1 : 0),
                'memberTeam'   => (int) $memberRow['department_id'] === $departmentId ? $teamIdOrNull((string) ($postedArrayByName['member_team'][$memberUserId] ?? '')) : null,
                'isMember'     => (int) $memberRow['department_id'] === $departmentId,
                'wasReviewer'  => (int) $memberRow['is_reviewer'] === 1,
            ];
        }
        try {
            tx(function () use ($savePlanList, $departmentId): void {
                foreach ($savePlanList as $memberUserId => $savePlan) {
                    if ($savePlan['isFinal']) {
                    } elseif ($savePlan['isReviewer'] && $savePlan['wasReviewer']) {
                        db_exec('UPDATE department_reviewers SET team_id = ?, does_check = ? WHERE department_id = ? AND user_id = ?',
                            [$savePlan['reviewerTeam'], $savePlan['doesCheck'], $departmentId, $memberUserId]);
                    } elseif ($savePlan['isReviewer']) {
                        db_exec('INSERT INTO department_reviewers (department_id, user_id, is_final, sort_order, team_id, does_check) VALUES (?, ?, 0, ?, ?, ?)',
                            [$departmentId, $memberUserId, $memberUserId * 10, $savePlan['reviewerTeam'], $savePlan['doesCheck']]);
                    } elseif ($savePlan['wasReviewer']) {
                        db_exec('DELETE FROM department_reviewers WHERE department_id = ? AND user_id = ? AND is_final = 0', [$departmentId, $memberUserId]);
                    }
                    if ($savePlan['isMember']) {
                        db_exec('UPDATE users SET team_id = ?, updated_at = ? WHERE id = ?', [$savePlan['memberTeam'], now(), $memberUserId]);
                    }
                }
                team_scope_line_assert($departmentId);
            });
            flash('success', msg('確認者と課員を保存しました'));
            rk_done($selfPath . '#dept-members');
        } catch (LineRequiredException $lineRequired) {
            $errorTextList[] = msg('ラインが決まっていない人がいます。保存していません。') . "\n" . implode("\n", $lineRequired->problemTextList);
        }

    } else {
        $teamName = trim(post_str('team_name'));
        validate_text($teamName, msg('ラインの名前'), 40, true, $errorTextList);
        $editedTeamId = $action === 'team_update' ? input_id('team_id', 'POST') : null;
        if ($editedTeamId !== null && db_one('SELECT id FROM department_teams WHERE id = ? AND department_id = ?', [$editedTeamId, $departmentId]) === null) {
            error_page(404);
        }
        if (!$errorTextList) {
            if ($editedTeamId === null) {
                $nextTeamSortOrder = (int) db_val('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM department_teams WHERE department_id = ?', [$departmentId]);
                db_exec('INSERT INTO department_teams (department_id, name, sort_order, is_active, created_at, updated_at) VALUES (?, ?, ?, 1, ?, ?)',
                    [$departmentId, $teamName, $nextTeamSortOrder, now(), now()]);
            } else {
                $isTeamActive = ($_POST['team_active'] ?? '') === '1' ? 1 : 0;
                try {
                    tx(function () use ($teamName, $isTeamActive, $editedTeamId, $departmentId): void {
                        db_exec('UPDATE department_teams SET name = ?, is_active = ?, updated_at = ? WHERE id = ?', [$teamName, $isTeamActive, now(), $editedTeamId]);
                        if ($isTeamActive === 0) {
                            db_exec('UPDATE users SET team_id = NULL WHERE team_id = ?', [$editedTeamId]);
                            db_exec('UPDATE department_reviewers SET team_id = NULL WHERE team_id = ?', [$editedTeamId]);
                            team_scope_line_assert($departmentId);
                        }
                    });
                } catch (LineRequiredException $lineRequired) {
                    $errorTextList[] = msg('次の人を別のラインに移してから無効にしてください。') . "\n" . implode("\n", $lineRequired->problemTextList);
                }
            }
            if (!$errorTextList) {
                flash('success', msg('ラインを保存しました'));
                rk_done($selfPath . '#dept-teams');
            }
        }
    }
    rk_cancel();
    $department = db_one('SELECT * FROM departments WHERE id = ?', [$departmentId]);
}

render('department_manage', [
    'title'                     => '課の管理',
    'user'                      => $user,
    'department'                => $department,
    'memberRowList'             => department_manage_member_rows($departmentId),
    'teamList'                  => department_teams_of($departmentId, false),
    'errorTextList'             => $errorTextList,
    'lineProblemTextList'       => team_scope_line_problems($departmentId),
]);
