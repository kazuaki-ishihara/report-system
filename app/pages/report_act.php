<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];
if (!is_post()) {
    error_page(400);
}
$action = post_str('action');
$id = input_id('report_id', 'POST');
$report = report_find($id);
if ($report === null || !can_view_report($user, $report)) {
    error_page(404);
}
if ($report['status'] === 'draft') {
    error_page(404);
}
rk_begin('report.act.' . $action, $uid);

$isOwner = (int) $report['user_id'] === $uid;
$deptId = $report['department_id'] === null ? 0 : (int) $report['department_id'];
$isReviewer = !$isOwner && reviewer_can_see_report($uid, $report, false);
$isExpectedReviewer = !$isOwner && in_array($uid, report_expected_reviewer_ids($report), true);
if (!$isOwner && !$isReviewer) {
    error_page(403);
}
$isFinal = reviewer_can_see_report($uid, $report, true, false);
$back = '/reports/view.php?id=' . $id;

$readComment = function () use ($id): string {
    $text = trim(str_replace(["\r\n", "\r"], "\n", post_str('comment', false)));
    if ($text === '' || str_len($text) > REPORT_COMMENT_MAX_LENGTH || has_control_chars($text, true)) {
        rk_cancel();
        flash('error', msg('コメントは 1〜{max} 文字で入れてください', ['max' => REPORT_COMMENT_MAX_LENGTH]));
        redirect('/reports/view.php?id=' . $id);
    }
    return $text;
};

$insertComment = function (array $cols, string $text) use ($id): int {
    db_exec(
        'INSERT INTO report_field_comments (report_id, field_id, user_id, parent_id, comment_type, thread_status, comment_text, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$id, $cols['field_id'], $cols['user_id'], $cols['parent_id'], $cols['type'], $cols['status'], $text, now(), now()]
    );
    return (int) db()->lastInsertId();
};

switch ($action) {
    case 'comment':
        if ($isOwner || !$isReviewer) {
            error_page(403);
        }
        $type = post_str('comment_type');
        if (!isset(REPORT_COMMENT_TYPE_LABELS[$type])) {
            error_page(400);
        }
        $fid = (int) post_str('field_id');
        if ($fid !== 0 && db_val('SELECT 1 FROM report_record_fields WHERE report_id = ? AND field_id = ?', [$id, $fid]) === null) {
            error_page(400);
        }
        $text = $readComment();
        $cid = tx(function () use ($insertComment, $fid, $uid, $type, $text) {
            return $insertComment(['field_id' => $fid === 0 ? null : $fid, 'user_id' => $uid, 'parent_id' => null,
                'type' => $type, 'status' => $type === 'note' ? null : 'open'], $text);
        });
        flash('success', msg('コメントしました'));
        rk_done($back . '#comment-' . $cid);

    case 'reply':
    case 'resolve':
    case 'reopen':
        $parentId = input_id('parent_id', 'POST');
        $head = db_one('SELECT * FROM report_field_comments WHERE id = ? AND report_id = ? AND parent_id IS NULL', [$parentId, $id]);
        if ($head === null) {
            error_page(404);
        }
        if ($action === 'reply') {
            $text = $readComment();
            $cid = tx(function () use ($insertComment, $head, $uid, $text, $isOwner) {
                $cid = $insertComment(['field_id' => $head['field_id'], 'user_id' => $uid,
                    'parent_id' => (int) $head['id'], 'type' => 'note', 'status' => null], $text);
                if ($isOwner && $head['thread_status'] === 'open') {
                    db_exec("UPDATE report_field_comments SET thread_status = 'answered', updated_at = ? WHERE id = ?", [now(), (int) $head['id']]);
                }
                return $cid;
            });
            flash('success', msg('返信しました'));
            rk_done($back . '#comment-' . $cid);
        }
        if ((int) $head['user_id'] !== $uid && !$isFinal) {
            error_page(403);
        }
        if ($head['thread_status'] === null) {
            error_page(400);
        }
        if ($action === 'resolve') {
            db_exec("UPDATE report_field_comments SET thread_status = 'resolved', resolved_by = ?, resolved_at = ?, updated_at = ? WHERE id = ?", [$uid, now(), now(), (int) $head['id']]);
            flash('success', msg('解決にしました'));
        } else {
            db_exec("UPDATE report_field_comments SET thread_status = 'open', resolved_by = NULL, resolved_at = NULL, updated_at = ? WHERE id = ?", [now(), (int) $head['id']]);
            flash('success', msg('回答待ちに戻しました'));
        }
        rk_done($back . '#comment-' . (int) $head['id']);

    case 'comment_edit':
        $cid = input_id('comment_id', 'POST');
        $c = db_one('SELECT * FROM report_field_comments WHERE id = ? AND report_id = ?', [$cid, $id]);
        if ($c === null || $c['deleted_at'] !== null) {
            error_page(404);
        }
        if ((int) $c['user_id'] !== $uid) {
            error_page(403);
        }
        $text = $readComment();
        if ($text === (string) $c['comment_text']) {
            rk_cancel();
            flash('success', msg('コメントは変わっていません'));
            redirect($back . '#comment-' . $cid);
        }
        db_exec('UPDATE report_field_comments SET comment_text = ?, edited_at = ?, updated_at = ? WHERE id = ?',
            [$text, now(), now(), $cid]);
        flash('success', msg('コメントを直しました'));
        rk_done($back . '#comment-' . $cid);

    case 'comment_delete':
        $cid = input_id('comment_id', 'POST');
        $c = db_one('SELECT * FROM report_field_comments WHERE id = ? AND report_id = ?', [$cid, $id]);
        if ($c === null || $c['deleted_at'] !== null) {
            error_page(404);
        }
        if ((int) $c['user_id'] !== $uid) {
            error_page(403);
        }
        db_exec('UPDATE report_field_comments SET deleted_at = ?, updated_at = ? WHERE id = ?', [now(), now(), $cid]);
        flash('success', msg('コメントを削除しました'));
        rk_done($back);

    case 'check':
        if (!$isExpectedReviewer) {
            error_page(403);
        }
        db_exec(
            'INSERT INTO report_reviews (report_id, user_id, checked_revision, checked_at) VALUES (?, ?, ?, ?)
             ON CONFLICT(report_id, user_id) DO UPDATE SET checked_revision = excluded.checked_revision, checked_at = excluded.checked_at',
            [$id, $uid, (int) $report['revision'], now()]
        );
        if (($_POST['seq'] ?? '') === '1') {
            $nextId = null;
            foreach (db_all(
                "SELECT r.* FROM report_records r LEFT JOIN report_reviews v ON v.report_id = r.id AND v.user_id = ?
                  WHERE r.department_id = ? AND r.period = ? AND r.status IN ('submitted', 'confirmed') AND r.deleted_at IS NULL
                    AND r.user_id <> ? AND (v.report_id IS NULL OR v.checked_revision < r.revision)
                  ORDER BY r.submitted_at, r.id",
                [$uid, $deptId, (string) $report['period'], $uid]
            ) as $nextCandidateReport) {
                if (can_view_report($user, $nextCandidateReport)) {
                    $nextId = (int) $nextCandidateReport['id'];
                    break;
                }
            }
            flash('success', msg('チェック済みにしました'));
            if ($nextId !== null) {
                rk_done('/reports/view.php?id=' . (int) $nextId . '&seq=1');
            }
            flash('info', msg('未チェックの報告はもうありません'));
            rk_done('/status/index.php?period=' . rawurlencode((string) $report['period']));
        }
        flash('success', msg('チェック済みにしました'));
        rk_done($back);

    case 'confirm':
    case 'unconfirm':
        if (!$isFinal || $isOwner) {
            error_page(403);
        }
        if ($action === 'confirm' && $report['status'] !== 'submitted') {
            error_page(400);
        }
        if ($action === 'unconfirm' && $report['status'] !== 'confirmed') {
            error_page(400);
        }
        tx(function () use ($action, $id, $uid, $report, $isOwner) {
            $now = now();
            if ($action === 'confirm') {
                db_exec("UPDATE report_records SET status = 'confirmed', confirmed_by = ?, confirmed_at = ?, updated_at = ? WHERE id = ?", [$uid, $now, $now, $id]);
                if (!$isOwner) {
                    db_exec(
                        'INSERT INTO report_reviews (report_id, user_id, checked_revision, checked_at) VALUES (?, ?, ?, ?)
                         ON CONFLICT(report_id, user_id) DO UPDATE SET checked_revision = excluded.checked_revision, checked_at = excluded.checked_at',
                        [$id, $uid, (int) $report['revision'], $now]
                    );
                }
                db_exec("INSERT INTO report_status_history (report_id, from_status, to_status, user_id, created_at) VALUES (?, 'submitted', 'confirmed', ?, ?)", [$id, $uid, $now]);
            } else {
                db_exec("UPDATE report_records SET status = 'submitted', confirmed_by = NULL, confirmed_at = NULL, updated_at = ? WHERE id = ?", [$now, $id]);
                db_exec("INSERT INTO report_status_history (report_id, from_status, to_status, user_id, created_at) VALUES (?, 'confirmed', 'submitted', ?, ?)", [$id, $uid, $now]);
            }
        });
        flash('success', $action === 'confirm' ? msg('確認を完了しました') : msg('確認完了を取り消しました'));
        rk_done($back);

    default:
        error_page(400);
}
