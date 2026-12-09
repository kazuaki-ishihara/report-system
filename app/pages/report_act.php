<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];
require_post();
$action = post_action(['comment', 'reply', 'resolve', 'reopen', 'comment_edit', 'comment_delete', 'check', 'confirm', 'unconfirm']);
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
deny_unless($isOwner || $isReviewer);
$isFinal = reviewer_can_see_report($uid, $report, true, false);
$back = '/reports/view.php?id=' . $id;

$readComment = function () use ($back): string {
    $text = post_text('comment');
    $errorText = comment_text_error($text);
    if ($errorText !== null) {
        rk_cancel();
        flash('error', $errorText);
        redirect($back);
    }
    return $text;
};

switch ($action) {
    case 'comment':
        deny_unless(!$isOwner && $isReviewer);
        $type = post_str('comment_type');
        if (!isset(REPORT_COMMENT_TYPE_LABELS[$type])) {
            error_page(400);
        }
        $fid = (int) post_str('field_id');
        if ($fid !== 0 && db_val('SELECT 1 FROM report_record_fields WHERE report_id = ? AND field_id = ?', [$id, $fid]) === null) {
            error_page(400);
        }
        $text = $readComment();
        $cid = comment_insert($id, $fid === 0 ? null : $fid, $uid, null, $type, $type === 'note' ? null : 'open', $text);
        flash('success', msg('info.commented'));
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
            $cid = tx(function () use ($id, $head, $uid, $text, $isOwner): int {
                $cid = comment_insert($id, $head['field_id'] === null ? null : (int) $head['field_id'], $uid, (int) $head['id'], 'note', null, $text);
                if ($isOwner && $head['thread_status'] === 'open') {
                    comment_set_thread_status((int) $head['id'], 'answered', $uid);
                }
                return $cid;
            });
            flash('success', msg('info.replied'));
            rk_done($back . '#comment-' . $cid);
        }
        deny_unless((int) $head['user_id'] === $uid || $isFinal);
        if ($head['thread_status'] === null) {
            error_page(400);
        }
        comment_set_thread_status((int) $head['id'], $action === 'resolve' ? 'resolved' : 'open', $uid);
        flash('success', $action === 'resolve' ? msg('info.resolved') : msg('info.reopened'));
        rk_done($back . '#comment-' . (int) $head['id']);

    case 'comment_edit':
        $cid = input_id('comment_id', 'POST');
        $c = comment_own_or_fail($cid, $id, $uid);
        $text = $readComment();
        if ($text === (string) $c['comment_text']) {
            rk_cancel();
            flash('success', msg('info.comment_unchanged'));
            redirect($back . '#comment-' . $cid);
        }
        db_exec('UPDATE report_field_comments SET comment_text = ?, edited_at = ?, updated_at = ? WHERE id = ?',
            [$text, now(), now(), $cid]);
        flash('success', msg('info.comment_edited'));
        rk_done($back . '#comment-' . $cid);

    case 'comment_delete':
        $cid = input_id('comment_id', 'POST');
        comment_own_or_fail($cid, $id, $uid);
        db_exec('UPDATE report_field_comments SET deleted_at = ?, updated_at = ? WHERE id = ?', [now(), now(), $cid]);
        flash('success', msg('info.comment_deleted'));
        rk_done($back);

    case 'check':
        deny_unless($isExpectedReviewer);
        review_mark_checked($id, $uid, (int) $report['revision'], now());
        if (($_POST['seq'] ?? '') === '1') {
            $nextId = review_next_unchecked_id($user, $deptId, (string) $report['period']);
            flash('success', msg('info.checked'));
            if ($nextId !== null) {
                rk_done('/reports/view.php?id=' . (int) $nextId . '&seq=1');
            }
            flash('info', msg('info.no_more_unchecked'));
            rk_done('/status/index.php?period=' . rawurlencode((string) $report['period']));
        }
        flash('success', msg('info.checked'));
        rk_done($back);

    case 'confirm':
    case 'unconfirm':
        deny_unless($isFinal && !$isOwner);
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
                    review_mark_checked($id, $uid, (int) $report['revision'], $now);
                }
                report_status_history_add($id, 'submitted', 'confirmed', $uid, $now);
            } else {
                db_exec("UPDATE report_records SET status = 'submitted', confirmed_by = NULL, confirmed_at = NULL, updated_at = ? WHERE id = ?", [$now, $id]);
                report_status_history_add($id, 'confirmed', 'submitted', $uid, $now);
            }
        });
        flash('success', $action === 'confirm' ? msg('info.confirmed') : msg('info.unconfirmed'));
        rk_done($back);

    default:
        error_page(400);
}
