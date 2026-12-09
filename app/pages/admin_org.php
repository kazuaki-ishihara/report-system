<?php

declare(strict_types=1);

$user = page_start();
deny_unless(can_manage_system($user));

$tab = get_str('tab', ORG_TAB_DEPARTMENT);
if (!in_array($tab, [ORG_TAB_DEPARTMENT, ORG_TAB_USERS], true)) {
    $tab = ORG_TAB_DEPARTMENT;
}
$errors = [];
$department = main_department();
$departmentId = (int) $department['id'];

if (is_post()) {
    $action = page_action($user, REQUEST_KEY_SCOPE_ADMIN_ORG, [ACTION_DEPT_SAVE, ACTION_FINAL_SAVE]);

    if ($action === ACTION_DEPT_SAVE) {
        $departmentName = post_str('name');
        validate_text($departmentName, t('G14', 'department_name'), DEPARTMENT_NAME_MAX_LENGTH, true, $errors);
        if (!$errors) {
            db_exec('UPDATE departments SET name = ?, updated_at = ? WHERE id = ?', [$departmentName, now(), $departmentId]);
            flash(FLASH_SUCCESS, msg('info.saved'));
            rk_done(PATH_ADMIN_ORG . '?tab=' . ORG_TAB_DEPARTMENT);
        }
        rk_cancel();

    } elseif ($action === ACTION_FINAL_SAVE) {
        $finalUserIdText = post_str('final_user_id');
        $finalUserId = null;
        if ($finalUserIdText !== '') {
            if (preg_match(PATTERN_ID_TEXT, $finalUserIdText) !== 1
                || db_one('SELECT id FROM users WHERE id = ? AND is_active = 1 AND department_id = ?', [(int) $finalUserIdText, $departmentId]) === null) {
                error_page(HTTP_BAD_REQUEST);
            }
            if (specialist_title_of((int) $finalUserIdText) !== '') {
                error_page(HTTP_BAD_REQUEST, msg('error.specialist_cannot_review'));
            }
            $finalUserId = (int) $finalUserIdText;
        }
        $isRoleTitleMismatch = $finalUserId !== null && !role_title_fits_final((string) db_val('SELECT role_title FROM users WHERE id = ?', [$finalUserId]));
        if ($isRoleTitleMismatch && post_str('role_mismatch_ok') !== '1' && !is_final_reviewer_of($finalUserId, $departmentId)) {
            rk_cancel();
            redirect(PATH_ADMIN_ORG . '?tab=' . ORG_TAB_DEPARTMENT . '&final_check=' . $finalUserId . '#dept-final');
        }
        tx(function () use ($departmentId, $finalUserId): void {
            db_exec('DELETE FROM department_reviewers WHERE department_id = ? AND is_final = 1', [$departmentId]);
            if ($finalUserId !== null) {
                db_exec('DELETE FROM department_reviewers WHERE department_id = ? AND user_id = ?', [$departmentId, $finalUserId]);
                db_exec('INSERT INTO department_reviewers (department_id, user_id, is_final, sort_order, team_id) VALUES (?, ?, 1, 0, NULL)', [$departmentId, $finalUserId]);
            }
        });
        flash(FLASH_SUCCESS, $finalUserId === null ? msg('info.final_removed') : msg('info.final_saved'));
        rk_done(PATH_ADMIN_ORG . '?tab=' . ORG_TAB_DEPARTMENT . '#dept-final');

    } else {
        error_page(HTTP_BAD_REQUEST);
    }
}

$vars = ['title' => t('G14', 'title'), 'user' => $user, 'tab' => $tab, 'errors' => $errors, 'department' => $department];

if ($tab === ORG_TAB_DEPARTMENT) {
    $vars['memberRowList'] = db_all(
        'SELECT u.id, u.login_id, u.display_name, u.role_title, t.name AS team_name, t.line_no AS team_line_no, r.is_final, (r.user_id IS NOT NULL) AS is_reviewer, rt.name AS reviewer_team_name, rt.line_no AS reviewer_team_line_no
           FROM users u
           LEFT JOIN department_teams t ON t.id = u.team_id
           LEFT JOIN department_reviewers r ON r.user_id = u.id AND r.department_id = u.department_id
           LEFT JOIN department_teams rt ON rt.id = r.team_id
          WHERE u.is_active = 1 AND u.department_id = ?
          ORDER BY COALESCE(r.is_final, 0) DESC, (r.user_id IS NOT NULL) DESC, t.sort_order, u.display_name',
        [$departmentId]
    );
    $vars['memberRowList'] = array_map(function (array $memberRow): array {
        $memberRow = org_row_with_team_label($memberRow);
        $memberRow['reviewer_team_name'] = $memberRow['reviewer_team_name'] === null ? null : department_team_label(['name' => $memberRow['reviewer_team_name'], 'line_no' => $memberRow['reviewer_team_line_no']]);
        return $memberRow;
    }, $vars['memberRowList']);
    $vars['candidates'] = array_values(array_filter(db_all(
        'SELECT u.id, u.login_id, u.display_name, u.role_title, COALESCE(r.is_final, 0) AS is_final
           FROM users u
           LEFT JOIN department_reviewers r ON r.user_id = u.id AND r.department_id = u.department_id
          WHERE u.is_active = 1 AND u.department_id = ?
          ORDER BY u.display_name',
        [$departmentId]
    ), function (array $candidateRow): bool {
        return specialist_title_of((int) $candidateRow['id']) === '';
    }));
    $vars['finalCheckCandidate'] = null;
    if (isset($_GET['final_check'])) {
        $finalCheckUserId = input_id('final_check');
        foreach ($vars['candidates'] as $candidateRow) {
            if ((int) $candidateRow['id'] === $finalCheckUserId && !role_title_fits_final((string) $candidateRow['role_title'])) {
                $vars['finalCheckCandidate'] = $candidateRow;
            }
        }
    }
} elseif ($tab === ORG_TAB_USERS) {
    $state = get_str('state', USER_STATE_FILTER_ACTIVE);
    $searchText = trim(get_str('q'));
    $where = [];
    $params = [];
    if ($state === USER_STATE_FILTER_ACTIVE) {
        $where[] = 'u.is_active = 1';
    } elseif ($state === USER_STATE_FILTER_INACTIVE) {
        $where[] = 'u.is_active = 0';
    }
    if ($searchText !== '') {
        $where[] = "(u.login_id LIKE ? ESCAPE '\\' OR u.display_name LIKE ? ESCAPE '\\')";
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchText) . '%';
        $params[] = $like;
        $params[] = $like;
    }
    $vars['users'] = db_all(
        "SELECT u.*, t.name AS team_name, t.line_no AS team_line_no,
                (SELECT r.is_final FROM department_reviewers r WHERE r.user_id = u.id LIMIT 1) AS role_is_final,
                (SELECT rt.name FROM department_reviewers r JOIN department_teams rt ON rt.id = r.team_id WHERE r.user_id = u.id LIMIT 1) AS role_team_name,
                (SELECT rt.line_no FROM department_reviewers r JOIN department_teams rt ON rt.id = r.team_id WHERE r.user_id = u.id LIMIT 1) AS role_team_line_no,
                (SELECT COUNT(*) FROM department_reviewers fr WHERE fr.user_id = u.id AND fr.is_final = 1) AS final_department_count
           FROM users u LEFT JOIN department_teams t ON t.id = u.team_id"
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY u.display_name',
        $params
    );
    $vars['users'] = array_map(function (array $userRow): array {
        $userRow = org_row_with_team_label($userRow);
        if ($userRow['role_is_final'] === null) {
            $userRow['roles'] = '';
        } elseif ((int) $userRow['role_is_final'] === 1) {
            $userRow['roles'] = t('G00', 'final_reviewer');
        } elseif ($userRow['role_team_name'] !== null) {
            $userRow['roles'] = t('G00', 'reviewer_with_team', ['team' => department_team_label(['name' => $userRow['role_team_name'], 'line_no' => $userRow['role_team_line_no']])]);
        } else {
            $userRow['roles'] = t('G00', 'reviewer');
        }
        return $userRow;
    }, $vars['users']);
    $vars['state'] = $state;
    $vars['searchText'] = $searchText;
}

render(VIEW_ADMIN_ORG, $vars);
