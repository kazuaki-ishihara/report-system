<?php

declare(strict_types=1);

$user = page_start();
require_system_manager($user);

$tab = get_str('tab', 'department');
if (!in_array($tab, ['department', 'users'], true)) {
    $tab = 'department';
}
$errors = [];
$department = main_department();
$departmentId = (int) $department['id'];

if (is_post()) {
    $action = post_str('action');
    rk_begin('admin.org.' . $action, (int) $user['id']);

    if ($action === 'dept_save') {
        $departmentName = post_str('name');
        validate_text($departmentName, '課の名前', 40, true, $errors);
        if (!$errors) {
            db_exec('UPDATE departments SET name = ?, updated_at = ? WHERE id = ?', [$departmentName, now(), $departmentId]);
            flash('success', msg('保存しました'));
            rk_done('/admin/org.php?tab=department');
        }
        rk_cancel();

    } elseif ($action === 'final_save') {
        $finalUserIdText = post_str('final_user_id');
        $finalUserId = null;
        if ($finalUserIdText !== '') {
            if (preg_match('/\A\d{1,10}\z/', $finalUserIdText) !== 1
                || db_one('SELECT id FROM users WHERE id = ? AND is_active = 1 AND department_id = ?', [(int) $finalUserIdText, $departmentId]) === null) {
                error_page(400);
            }
            if (specialist_title_of((int) $finalUserIdText) !== '') {
                error_page(400, msg('専門職の人は、課長、確認者にできません。'));
            }
            $finalUserId = (int) $finalUserIdText;
        }
        $isRoleTitleMismatch = $finalUserId !== null && !role_title_fits_final((string) db_val('SELECT role_title FROM users WHERE id = ?', [$finalUserId]));
        if ($isRoleTitleMismatch && post_str('role_mismatch_ok') !== '1' && !is_final_reviewer_of($finalUserId, $departmentId)) {
            rk_cancel();
            redirect('/admin/org.php?tab=department&final_check=' . $finalUserId . '#dept-final');
        }
        tx(function () use ($departmentId, $finalUserId): void {
            db_exec('DELETE FROM department_reviewers WHERE department_id = ? AND is_final = 1', [$departmentId]);
            if ($finalUserId !== null) {
                db_exec('DELETE FROM department_reviewers WHERE department_id = ? AND user_id = ?', [$departmentId, $finalUserId]);
                db_exec('INSERT INTO department_reviewers (department_id, user_id, is_final, sort_order, team_id, does_check) VALUES (?, ?, 1, 0, NULL, 1)', [$departmentId, $finalUserId]);
            }
        });
        flash('success', $finalUserId === null ? msg('課長を外しました') : msg('課長を保存しました'));
        rk_done('/admin/org.php?tab=department#dept-final');

    } else {
        error_page(400);
    }
}

$vars = ['title' => '組織・ユーザー', 'user' => $user, 'tab' => $tab, 'errors' => $errors, 'department' => $department];

if ($tab === 'department') {
    $vars['memberRowList'] = db_all(
        'SELECT u.id, u.login_id, u.display_name, u.role_title, t.name || \'（\' || t.line_no || \'）\' AS team_name, r.is_final, (r.user_id IS NOT NULL) AS is_reviewer, rt.name || \'（\' || rt.line_no || \'）\' AS reviewer_team_name
           FROM users u
           LEFT JOIN department_teams t ON t.id = u.team_id
           LEFT JOIN department_reviewers r ON r.user_id = u.id AND r.department_id = u.department_id
           LEFT JOIN department_teams rt ON rt.id = r.team_id
          WHERE u.is_active = 1 AND u.department_id = ?
          ORDER BY COALESCE(r.is_final, 0) DESC, (r.user_id IS NOT NULL) DESC, t.sort_order, u.display_name',
        [$departmentId]
    );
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
} elseif ($tab === 'users') {
    $state = get_str('state', 'active');
    $q = trim(get_str('q'));
    $where = [];
    $params = [];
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
        "SELECT u.*, t.name || '（' || t.line_no || '）' AS team_name,
                (SELECT CASE r.is_final WHEN 1 THEN '課長' ELSE '確認者' || COALESCE('（' || rt.name || '（' || rt.line_no || '））', '') END
                   FROM department_reviewers r LEFT JOIN department_teams rt ON rt.id = r.team_id WHERE r.user_id = u.id) AS roles,
                (SELECT COUNT(*) FROM department_reviewers fr WHERE fr.user_id = u.id AND fr.is_final = 1) AS final_department_count
           FROM users u LEFT JOIN department_teams t ON t.id = u.team_id"
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY u.display_name',
        $params
    );
    $vars['state'] = $state;
    $vars['q'] = $q;
}

render('admin_org', $vars);
