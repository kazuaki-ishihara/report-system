<?php

declare(strict_types=1);

$user = page_start();
$userId = (int) $user['id'];

$department = main_department();
$departmentId = (int) $department['id'];
deny_unless(is_final_reviewer_of($userId, $departmentId));
$selfPath = PATH_ADMIN_DEPARTMENT;
$errorTextList = [];

if (is_post()) {
    $action = page_action($user, REQUEST_KEY_SCOPE_DEPARTMENT, [ACTION_SETTINGS_SAVE, ACTION_MEMBERS_SAVE, ACTION_TEAM_ADD, ACTION_TEAM_UPDATE]);

    if ($action === ACTION_SETTINGS_SAVE) {
        $closeDayText = post_str('close_day');
        $closeDay = null;
        if ($closeDayText !== '') {
            if (preg_match(PATTERN_CLOSE_DAY, $closeDayText) !== 1 || (int) $closeDayText < CLOSE_DAY_MIN || (int) $closeDayText > CLOSE_DAY_MAX) {
                $errorTextList[] = msg('error.close_day_range');
            } else {
                $closeDay = (int) $closeDayText;
            }
        }
        if (!$errorTextList) {
            db_exec('UPDATE departments SET close_day = ?, updated_at = ? WHERE id = ?', [$closeDay, now(), $departmentId]);
            flash(FLASH_SUCCESS, msg('info.saved'));
            rk_done($selfPath . '#dept-basic');
        }

    } elseif ($action === ACTION_MEMBERS_SAVE) {
        $memberRowList = department_manage_member_rows($departmentId);
        $memberById = [];
        foreach ($memberRowList as $memberRow) {
            $memberById[(int) $memberRow['id']] = $memberRow;
        }
        $teamIdSet = array_fill_keys(array_map('intval', array_column(department_teams_of($departmentId, true), 'id')), true);
        $postedArrayByName = [];
        foreach (['reviewer', 'reviewer_team', 'member_team'] as $postedName) {
            $postedArrayByName[$postedName] = $_POST[$postedName] ?? [];
            if (!is_array($postedArrayByName[$postedName])) {
                error_page(HTTP_BAD_REQUEST);
            }
            foreach ($postedArrayByName[$postedName] as $postedUserIdText => $postedValue) {
                if (preg_match(PATTERN_ID_TEXT, (string) $postedUserIdText) !== 1 || !is_string($postedValue) || !isset($memberById[(int) $postedUserIdText])) {
                    error_page(HTTP_BAD_REQUEST);
                }
            }
        }
        $teamIdOrNull = function (string $teamIdText) use ($teamIdSet): ?int {
            if ($teamIdText === '') {
                return null;
            }
            if (!isset($teamIdSet[(int) $teamIdText]) || preg_match(PATTERN_ID_TEXT, $teamIdText) !== 1) {
                error_page(HTTP_BAD_REQUEST);
            }
            return (int) $teamIdText;
        };
        foreach (array_keys($postedArrayByName['reviewer']) as $postedUserId) {
            if (specialist_title_of((int) $postedUserId) !== '') {
                error_page(HTTP_BAD_REQUEST, msg('error.specialist_cannot_review'));
            }
        }
        $savePlanList = [];
        foreach ($memberById as $memberUserId => $memberRow) {
            $isFinalMember = (int) $memberRow['is_final'] === 1;
            $savePlanList[$memberUserId] = [
                'isFinal'      => $isFinalMember,
                'isReviewer'   => $isFinalMember || ($postedArrayByName['reviewer'][$memberUserId] ?? '') === '1',
                'reviewerTeam' => $isFinalMember ? null : $teamIdOrNull((string) ($postedArrayByName['reviewer_team'][$memberUserId] ?? '')),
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
                        db_exec('UPDATE department_reviewers SET team_id = ? WHERE department_id = ? AND user_id = ?',
                            [$savePlan['reviewerTeam'], $departmentId, $memberUserId]);
                    } elseif ($savePlan['isReviewer']) {
                        db_exec('INSERT INTO department_reviewers (department_id, user_id, is_final, sort_order, team_id) VALUES (?, ?, 0, ?, ?)',
                            [$departmentId, $memberUserId, $memberUserId * SORT_ORDER_STEP, $savePlan['reviewerTeam']]);
                    } elseif ($savePlan['wasReviewer']) {
                        db_exec('DELETE FROM department_reviewers WHERE department_id = ? AND user_id = ? AND is_final = 0', [$departmentId, $memberUserId]);
                    }
                    if ($savePlan['isMember']) {
                        db_exec('UPDATE users SET team_id = ?, updated_at = ? WHERE id = ?', [$savePlan['memberTeam'], now(), $memberUserId]);
                    }
                }
                team_scope_line_assert($departmentId);
            });
            flash(FLASH_SUCCESS, msg('info.reviewers_saved'));
            rk_done($selfPath . '#dept-members');
        } catch (LineRequiredException $lineRequired) {
            $errorTextList[] = msg('error.line_missing_not_saved') . "\n" . implode("\n", $lineRequired->problemTextList);
        }

    } else {
        $teamName = trim(post_str('team_name'));
        validate_text($teamName, t('G23', 'team_name'), TEAM_NAME_MAX_LENGTH, true, $errorTextList);
        $editedTeamId = $action === ACTION_TEAM_UPDATE ? input_id('team_id', HTTP_METHOD_POST) : null;
        if ($editedTeamId !== null && db_one('SELECT id FROM department_teams WHERE id = ? AND department_id = ?', [$editedTeamId, $departmentId]) === null) {
            error_page(HTTP_NOT_FOUND);
        }
        if (!$errorTextList) {
            if ($editedTeamId === null) {
                $nextTeamSortOrder = team_next_sort_order($departmentId);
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
                    $errorTextList[] = msg('error.move_members_before_deactivate') . "\n" . implode("\n", $lineRequired->problemTextList);
                }
            }
            if (!$errorTextList) {
                flash(FLASH_SUCCESS, msg('info.team_saved'));
                rk_done($selfPath . '#dept-teams');
            }
        }
    }
    rk_cancel();
    $department = db_one('SELECT * FROM departments WHERE id = ?', [$departmentId]);
}

render(VIEW_DEPARTMENT_MANAGE, [
    'title'                     => t('G23', 'title'),
    'user'                      => $user,
    'department'                => $department,
    'memberRowList'             => department_manage_member_rows($departmentId),
    'teamList'                  => department_teams_of($departmentId, false),
    'errorTextList'             => $errorTextList,
    'lineProblemTextList'       => team_scope_line_problems($departmentId),
]);
