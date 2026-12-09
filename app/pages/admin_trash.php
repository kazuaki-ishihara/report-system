<?php

declare(strict_types=1);

$user = page_start();
deny_unless(can_manage_system($user));
$limit = trash_limit();

if (is_post()) {
    $action = page_action($user, 'admin.trash', [ACTION_RESTORE_REPORT, ACTION_RESTORE_COMMENT]);
    $id = input_id('id', 'POST');
    $expired = function (string $deletedAt) use ($limit): void {
        if ($deletedAt < $limit) {
            rk_cancel();
            flash('error', msg('error.trash_expired', ['days' => (int) cfg('trash_days')]));
            redirect(PATH_ADMIN_TRASH);
        }
    };
    if ($action === ACTION_RESTORE_REPORT) {
        $r = db_one('SELECT * FROM report_records WHERE id = ? AND deleted_at IS NOT NULL', [$id]);
        if ($r === null) {
            error_page(HTTP_NOT_FOUND);
        }
        $expired((string) $r['deleted_at']);
        if (report_find_own((int) $r['user_id'], (string) $r['period']) !== null) {
            flash('error', msg('error.trash_report_replaced'));
            rk_done(PATH_ADMIN_TRASH);
        }
        db_exec('UPDATE report_records SET deleted_at = NULL, updated_at = ? WHERE id = ?', [now(), $id]);
    } elseif ($action === ACTION_RESTORE_COMMENT) {
        $c = db_one('SELECT c.*, r.deleted_at AS report_deleted FROM report_field_comments c JOIN report_records r ON r.id = c.report_id WHERE c.id = ? AND c.deleted_at IS NOT NULL', [$id]);
        if ($c === null) {
            error_page(HTTP_NOT_FOUND);
        }
        $expired((string) $c['deleted_at']);
        if ($c['report_deleted'] !== null || $c['comment_text'] === '') {
            flash('error', msg('error.trash_comment_unrestorable'));
            rk_done(PATH_ADMIN_TRASH);
        }
        db_exec('UPDATE report_field_comments SET deleted_at = NULL, updated_at = ? WHERE id = ?', [now(), $id]);
    } else {
        error_page(HTTP_BAD_REQUEST);
    }
    flash('success', msg('info.restored'));
    rk_done(PATH_ADMIN_TRASH);
}

$reports = db_all('SELECT r.id, r.period, r.status, r.deleted_at, u.display_name FROM report_records r JOIN users u ON u.id = r.user_id WHERE r.deleted_at IS NOT NULL AND r.deleted_at >= ? ORDER BY r.deleted_at DESC', [$limit]);
$comments = db_all(
    "SELECT c.id, c.report_id, c.deleted_at, u.display_name, COALESCE(f.label, ?) AS field_label
       FROM report_field_comments c JOIN users u ON u.id = c.user_id
       LEFT JOIN report_record_fields f ON f.report_id = c.report_id AND f.field_id = c.field_id
      WHERE c.deleted_at IS NOT NULL AND c.deleted_at >= ? AND c.comment_text <> '' ORDER BY c.deleted_at DESC",
    [t('G00', 'whole_report'), $limit]
);
render('admin_trash', ['title' => t('G15', 'title'), 'user' => $user, 'reports' => $reports, 'comments' => $comments]);
