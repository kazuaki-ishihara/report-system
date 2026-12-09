<?php

declare(strict_types=1);

$user = page_start();
deny_unless(can_manage_system($user));
$myUserId = (int) $user['id'];

$id = isset($_GET['id']) ? input_id('id') : null;
$target = null;
if ($id !== null) {
    $target = db_one('SELECT * FROM users WHERE id = ?', [$id]);
    if ($target === null) {
        error_page(HTTP_NOT_FOUND);
    }
}
$errors = [];
$pendingRemovedRoleTextList = [];
$roleTitles = ROLE_TITLE_LIST;

if (is_post()) {
    $action = page_action($user, REQUEST_KEY_SCOPE_ADMIN_USER, [ACTION_SAVE, ACTION_TEMP_PASSWORD, ACTION_LOGOUT_ALL]);

    if ($action === ACTION_SAVE) {
        $display = post_str('display_name');
        $roleTitle = post_str('role_title');
        $deptRaw = post_str('department_id');
        $specialistTitle = post_str('specialist_title');
        if ($specialistTitle !== '' && !in_array($specialistTitle, SPECIALIST_TITLE_LIST, true)) {
            error_page(HTTP_BAD_REQUEST);
        }
        $isActive = ($_POST['is_active'] ?? '') === '1' ? 1 : 0;
        validate_text($display, t('G14', 'display_name'), DISPLAY_NAME_MAX_LENGTH, true, $errors);
        if (!in_array($roleTitle, $roleTitles, true)) {
            $errors[] = msg('error.role_title_invalid');
        }
        $deptId = null;
        if ($deptRaw !== '') {
            if (preg_match(PATTERN_DIGITS, $deptRaw) !== 1 || db_one('SELECT id FROM departments WHERE id = ? AND is_active = 1', [(int) $deptRaw]) === null) {
                $errors[] = msg('error.department_invalid');
            } else {
                $deptId = (int) $deptRaw;
            }
        }
        if (isset($_POST['team_id'])) {
            $teamRaw = post_str('team_id');
            $teamId = null;
            if ($teamRaw !== '') {
                if (preg_match(PATTERN_ID_TEXT, $teamRaw) !== 1 || $deptId === null
                    || db_val('SELECT 1 FROM department_teams WHERE id = ? AND department_id = ? AND is_active = 1', [(int) $teamRaw, $deptId]) === null) {
                    $errors[] = msg('error.team_invalid');
                } else {
                    $teamId = (int) $teamRaw;
                }
            }
        } else {
            $teamId = ($target !== null && $target['team_id'] !== null && $deptId !== null && (int) $target['department_id'] === $deptId) ? (int) $target['team_id'] : null;
        }
        if ($target === null) {
            $loginId = auth_normalize_login_id(post_str('login_id'));
            if (strpos($loginId, '@') !== false) {
                $errors[] = msg('error.login_id_email');
            } elseif (!auth_is_valid_login_id($loginId)) {
                $errors[] = msg('error.login_id_rule');
            } elseif (db_val('SELECT 1 FROM users WHERE login_id = ?', [$loginId]) !== null) {
                $errors[] = msg('error.login_id_taken');
            }
            $isActive = 1;
        } else {
            if ((int) $target['id'] === $myUserId && $isActive === 0) {
                $errors[] = msg('error.cannot_deactivate_self');
            }
            if ((int) $target['id'] === $myUserId && ($deptId === null || $specialistTitle !== '')) {
                $errors[] = msg('error.cannot_unassign_self');
            }
        }

        if (!$errors && $target === null) {
            $temp = make_temp_password();
            try {
                $newId = tx(function () use ($loginId, $temp, $roleTitle, $specialistTitle, $display, $deptId, $teamId): int {
                    db_exec(
                        'INSERT INTO users (password_hash, role_title, specialist_title, created_at, login_id, display_name, department_id, team_id, must_change_password, updated_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)',
                        [password_hash($temp, PASSWORD_DEFAULT), $roleTitle, $specialistTitle, now(), $loginId, $display, $deptId, $teamId, now()]
                    );
                    $insertedUserId = (int) db()->lastInsertId();
                    if ($deptId !== null) {
                        team_scope_line_assert($deptId, $insertedUserId);
                    }
                    return $insertedUserId;
                });
            } catch (LineRequiredException $lineRequired) {
                $errors[] = msg('error.line_missing_not_saved') . "\n" . implode("\n", $lineRequired->problemTextList);
            }
        }
        if (!$errors) {
            if ($target === null) {
                $_SESSION['show_temp_password'] = ['id' => $newId, 'password' => $temp];
                rk_done(PATH_ADMIN_USER_EDIT . '?id=' . $newId);
            }
            $tid = (int) $target['id'];
            $removedRoleTextList = [];
            $isLineRoleRemoved = ($isActive === 0 && (int) $target['is_active'] === 1) || $specialistTitle !== '';
            $previousDepartmentId = $target['department_id'] === null ? null : (int) $target['department_id'];
            $isDepartmentMoved = $previousDepartmentId !== null && $previousDepartmentId !== $deptId;
            if ($isDepartmentMoved && !$isLineRoleRemoved) {
                foreach (db_all('SELECT d.name, r.is_final FROM department_reviewers r JOIN departments d ON d.id = r.department_id WHERE r.user_id = ? AND r.department_id = ?', [$tid, $previousDepartmentId]) as $removedRoleRow) {
                    $removedRoleTextList[] = t('G14', 'removed_role', ['department' => $removedRoleRow['name'], 'role' => (int) $removedRoleRow['is_final'] === 1 ? t('G00', 'final_reviewer') : t('G00', 'reviewer')]);
                }
            }
            if ($isLineRoleRemoved) {
                foreach (db_all('SELECT d.name, r.is_final FROM department_reviewers r JOIN departments d ON d.id = r.department_id WHERE r.user_id = ?', [$tid]) as $removedRoleRow) {
                    $removedRoleTextList[] = t('G14', 'removed_role', ['department' => $removedRoleRow['name'], 'role' => (int) $removedRoleRow['is_final'] === 1 ? t('G00', 'final_reviewer') : t('G00', 'reviewer')]);
                }
            }
            if ($isDepartmentMoved && !$isLineRoleRemoved && $removedRoleTextList && post_str('roles_remove_ok') !== '1') {
                $errors[] = msg('confirm.roles_will_be_removed', ['roles' => implode(t('G00', 'list_separator'), $removedRoleTextList)]);
                $pendingRemovedRoleTextList = $removedRoleTextList;
            }
            $reviewerTeamIdByDepartmentId = [];
            $postedReviewerTeamList = is_array($_POST['reviewer_team'] ?? null) ? $_POST['reviewer_team'] : [];
            if (!$isLineRoleRemoved) {
                foreach (db_all('SELECT r.department_id, d.name FROM department_reviewers r JOIN departments d ON d.id = r.department_id WHERE r.user_id = ? AND r.is_final = 0', [$tid]) as $reviewerRow) {
                    $reviewerDepartmentId = (int) $reviewerRow['department_id'];
                    if (($isDepartmentMoved && $reviewerDepartmentId === $previousDepartmentId) || !array_key_exists($reviewerDepartmentId, $postedReviewerTeamList)) {
                        continue;
                    }
                    $postedReviewerTeamText = is_string($postedReviewerTeamList[$reviewerDepartmentId]) ? $postedReviewerTeamList[$reviewerDepartmentId] : '-';
                    if ($postedReviewerTeamText === '') {
                        $reviewerTeamIdByDepartmentId[$reviewerDepartmentId] = null;
                    } elseif (preg_match(PATTERN_ID_TEXT, $postedReviewerTeamText) === 1
                        && db_val('SELECT 1 FROM department_teams WHERE id = ? AND department_id = ? AND is_active = 1', [(int) $postedReviewerTeamText, $reviewerDepartmentId]) !== null) {
                        $reviewerTeamIdByDepartmentId[$reviewerDepartmentId] = (int) $postedReviewerTeamText;
                    } else {
                        $errors[] = msg('error.reviewer_team_invalid', ['department' => (string) $reviewerRow['name']]);
                    }
                }
            }
            if (!$errors) {
            try {
                tx(function () use ($tid, $display, $roleTitle, $deptId, $teamId, $specialistTitle, $isActive, $target, $isDepartmentMoved, $previousDepartmentId, $reviewerTeamIdByDepartmentId) {
                    foreach ($reviewerTeamIdByDepartmentId as $reviewerDepartmentId => $reviewerTeamId) {
                        db_exec('UPDATE department_reviewers SET team_id = ? WHERE user_id = ? AND department_id = ? AND is_final = 0', [$reviewerTeamId, $tid, $reviewerDepartmentId]);
                    }
                    if ($isDepartmentMoved) {
                        db_exec('DELETE FROM department_reviewers WHERE user_id = ? AND department_id = ?', [$tid, $previousDepartmentId]);
                    }
                    db_exec(
                        'UPDATE users SET display_name = ?, role_title = ?, department_id = ?, team_id = ?, specialist_title = ?, is_active = ?, updated_at = ? WHERE id = ?',
                        [$display, $roleTitle, $deptId, $teamId, $specialistTitle, $isActive, now(), $tid]
                    );
                    if ($isActive === 0 && (int) $target['is_active'] === 1) {
                        db_exec('UPDATE users SET session_version = session_version + 1 WHERE id = ?', [$tid]);
                        db_exec('DELETE FROM department_reviewers WHERE user_id = ?', [$tid]);
                    }
                    if ($isActive === 1) {
                        $checkedDepartmentIdSet = $deptId === null ? [] : [$deptId => true];
                        foreach (array_keys(reviewer_departments($tid)) as $reviewerDepartmentId) {
                            $checkedDepartmentIdSet[$reviewerDepartmentId] = true;
                        }
                        foreach (array_keys($checkedDepartmentIdSet) as $checkedDepartmentId) {
                            team_scope_line_assert($checkedDepartmentId, $tid);
                        }
                    }
                });
            } catch (LineRequiredException $lineRequired) {
                $errors[] = msg('error.line_missing_not_saved') . "\n" . implode("\n", $lineRequired->problemTextList);
            }
            }
        }
        if (!$errors && $target !== null) {
            $tid = (int) $target['id'];
            if ($removedRoleTextList) {
                flash(FLASH_INFO, msg('info.roles_removed', ['roles' => implode(t('G00', 'list_separator'), $removedRoleTextList)]));
            }
            flash(FLASH_SUCCESS, msg('info.saved'));
            rk_done(PATH_ADMIN_USER_EDIT . '?id=' . $tid);
        }
        rk_cancel();

    } elseif ($target !== null && in_array($action, [ACTION_TEMP_PASSWORD, ACTION_LOGOUT_ALL], true)) {
        $tid = (int) $target['id'];
        if ($action === ACTION_TEMP_PASSWORD) {
            $temp = make_temp_password();
            db_exec(
                'UPDATE users SET password_hash = ?, must_change_password = 1, session_version = session_version + 1, updated_at = ? WHERE id = ?',
                [password_hash($temp, PASSWORD_DEFAULT), now(), $tid]
            );
            $_SESSION['show_temp_password'] = ['id' => $tid, 'password' => $temp];
        } else {
            db_exec('UPDATE users SET session_version = session_version + 1 WHERE id = ?', [$tid]);
            flash(FLASH_SUCCESS, msg('info.logged_out_everywhere'));
        }
        rk_done(PATH_ADMIN_USER_EDIT . '?id=' . $tid);
    } else {
        error_page(HTTP_BAD_REQUEST);
    }
}

$temp = null;
if (isset($_SESSION['show_temp_password']) && $target !== null && (int) $_SESSION['show_temp_password']['id'] === (int) $target['id']) {
    $temp = $_SESSION['show_temp_password']['password'];
}
unset($_SESSION['show_temp_password']);

if ($target !== null) {
    $target = db_one('SELECT * FROM users WHERE id = ?', [(int) $target['id']]);
}

$teamOptionList = array_map(function (array $teamRow): array {
    return ['id' => $teamRow['id'], 'name' => department_team_label($teamRow), 'department_id' => $teamRow['department_id']];
}, db_all('SELECT t.id, t.name, t.line_no, t.department_id FROM department_teams t JOIN departments d ON d.id = t.department_id
            WHERE t.is_active = 1 AND d.is_active = 1 ORDER BY d.sort_order, t.sort_order, t.id'));

$reviewerLineRowList = $target === null ? [] : db_all('SELECT r.department_id, r.team_id, d.name FROM department_reviewers r JOIN departments d ON d.id = r.department_id
    WHERE r.user_id = ? AND r.is_final = 0 ORDER BY d.sort_order, d.id', [(int) $target['id']]);
render(VIEW_ADMIN_USER_EDIT, [
    'teamOptionList' => $teamOptionList,
    'reviewerLineRowList' => $reviewerLineRowList,
    'title'       => $target === null ? t('G14', 'user_add_title') : t('G14', 'user_edit_title'),
    'user'        => $user,
    'target'      => $target,
    'temp'        => $temp,
    'errors'      => $errors,
    'pendingRemovedRoleTextList' => $pendingRemovedRoleTextList,
    'departments' => [main_department()],
    'roleTitles'  => $roleTitles,
    'post'        => $_POST,
]);
