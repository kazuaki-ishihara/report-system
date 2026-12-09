<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];
require_post();
$action = post_action([ACTION_COMMENT, ACTION_REPLY, ACTION_RESOLVE, ACTION_REOPEN, ACTION_COMMENT_EDIT, ACTION_COMMENT_DELETE, ACTION_CHECK, ACTION_CONFIRM, ACTION_UNCONFIRM]);
$id = input_id('report_id', HTTP_METHOD_POST);
$report = report_find($id);
if ($report === null || !can_view_report($user, $report)) {
    error_page(HTTP_NOT_FOUND);
}
if ($report['status'] === REPORT_STATUS_DRAFT) {
    error_page(HTTP_NOT_FOUND);
}
rk_begin(REQUEST_KEY_SCOPE_REPORT_ACT . REQUEST_KEY_SCOPE_SEPARATOR . $action, $uid);

$isOwner = (int) $report['user_id'] === $uid;
$deptId = $report['department_id'] === null ? 0 : (int) $report['department_id'];
$isReviewer = !$isOwner && reviewer_can_see_report($uid, $report, false);
$isExpectedReviewer = !$isOwner && in_array($uid, report_expected_reviewer_ids($report), true);
deny_unless($isOwner || $isReviewer);
$isFinal = reviewer_can_see_report($uid, $report, true, false);
$back = PATH_REPORTS_VIEW . '?id=' . $id;

$readComment = function () use ($back): string {
    $text = post_text('comment');
    $errorText = comment_text_error($text);
    if ($errorText !== null) {
        rk_cancel();
        flash(FLASH_ERROR, $errorText);
        redirect($back);
    }
    return $text;
};

switch ($action) {
    case ACTION_COMMENT:
        deny_unless(!$isOwner && $isReviewer);
        $type = post_str('comment_type');
        if (!isset(REPORT_COMMENT_TYPE_LABELS[$type])) {
            error_page(HTTP_BAD_REQUEST);
        }
        $fid = (int) post_str('field_id');
        if ($fid !== 0 && db_val('SELECT 1 FROM report_record_fields WHERE report_id = ? AND field_id = ?', [$id, $fid]) === null) {
            error_page(HTTP_BAD_REQUEST);
        }
        $text = $readComment();
        $cid = comment_insert($id, $fid === 0 ? null : $fid, $uid, null, $type, $type === COMMENT_TYPE_NOTE ? null : COMMENT_THREAD_OPEN, $text);
        flash(FLASH_SUCCESS, msg('info.commented'));
        rk_done($back . '#comment-' . $cid);

    case ACTION_REPLY:
    case ACTION_RESOLVE:
    case ACTION_REOPEN:
        $parentId = input_id('parent_id', HTTP_METHOD_POST);
        $head = db_one('SELECT * FROM report_field_comments WHERE id = ? AND report_id = ? AND parent_id IS NULL', [$parentId, $id]);
        if ($head === null) {
            error_page(HTTP_NOT_FOUND);
        }
        if ($action === ACTION_REPLY) {
            $text = $readComment();
            $cid = tx(function () use ($id, $head, $uid, $text, $isOwner): int {
                $cid = comment_insert($id, $head['field_id'] === null ? null : (int) $head['field_id'], $uid, (int) $head['id'], COMMENT_TYPE_NOTE, null, $text);
                if ($isOwner && $head['thread_status'] === COMMENT_THREAD_OPEN) {
                    comment_set_thread_status((int) $head['id'], COMMENT_THREAD_ANSWERED, $uid);
                }
                return $cid;
            });
            flash(FLASH_SUCCESS, msg('info.replied'));
            rk_done($back . '#comment-' . $cid);
        }
        deny_unless((int) $head['user_id'] === $uid || $isFinal);
        if ($head['thread_status'] === null) {
            error_page(HTTP_BAD_REQUEST);
        }
        comment_set_thread_status((int) $head['id'], $action === ACTION_RESOLVE ? COMMENT_THREAD_RESOLVED : COMMENT_THREAD_OPEN, $uid);
        flash(FLASH_SUCCESS, $action === ACTION_RESOLVE ? msg('info.resolved') : msg('info.reopened'));
        rk_done($back . '#comment-' . (int) $head['id']);

    case ACTION_COMMENT_EDIT:
        $cid = input_id('comment_id', HTTP_METHOD_POST);
        $comment = comment_own_or_fail($cid, $id, $uid);
        $text = $readComment();
        if ($text === (string) $comment['comment_text']) {
            rk_cancel();
            flash(FLASH_SUCCESS, msg('info.comment_unchanged'));
            redirect($back . '#comment-' . $cid);
        }
        db_exec('UPDATE report_field_comments SET comment_text = ?, edited_at = ?, updated_at = ? WHERE id = ?',
            [$text, now(), now(), $cid]);
        flash(FLASH_SUCCESS, msg('info.comment_edited'));
        rk_done($back . '#comment-' . $cid);

    case ACTION_COMMENT_DELETE:
        $cid = input_id('comment_id', HTTP_METHOD_POST);
        comment_own_or_fail($cid, $id, $uid);
        db_exec('UPDATE report_field_comments SET deleted_at = ?, updated_at = ? WHERE id = ?', [now(), now(), $cid]);
        flash(FLASH_SUCCESS, msg('info.comment_deleted'));
        rk_done($back);

    case ACTION_CHECK:
        deny_unless($isExpectedReviewer);
        review_mark_checked($id, $uid, (int) $report['revision'], now());
        if (($_POST['seq'] ?? '') === '1') {
            $nextId = review_next_unchecked_id($user, $deptId, (string) $report['period']);
            flash(FLASH_SUCCESS, msg('info.checked'));
            if ($nextId !== null) {
                rk_done(PATH_REPORTS_VIEW . '?id=' . (int) $nextId . '&seq=1');
            }
            flash(FLASH_INFO, msg('info.no_more_unchecked'));
            rk_done(PATH_STATUS_INDEX . '?period=' . rawurlencode((string) $report['period']));
        }
        flash(FLASH_SUCCESS, msg('info.checked'));
        rk_done($back);

    case ACTION_CONFIRM:
    case ACTION_UNCONFIRM:
        deny_unless($isFinal && !$isOwner);
        if ($action === ACTION_CONFIRM && $report['status'] !== REPORT_STATUS_SUBMITTED) {
            error_page(HTTP_BAD_REQUEST);
        }
        if ($action === ACTION_UNCONFIRM && $report['status'] !== REPORT_STATUS_CONFIRMED) {
            error_page(HTTP_BAD_REQUEST);
        }
        tx(function () use ($action, $id, $uid, $report, $isOwner) {
            $now = now();
            if ($action === ACTION_CONFIRM) {
                db_exec("UPDATE report_records SET status = 'confirmed', confirmed_by = ?, confirmed_at = ?, updated_at = ? WHERE id = ?", [$uid, $now, $now, $id]);
                if (!$isOwner) {
                    review_mark_checked($id, $uid, (int) $report['revision'], $now);
                }
                report_status_history_add($id, REPORT_STATUS_SUBMITTED, REPORT_STATUS_CONFIRMED, $uid, $now);
            } else {
                db_exec("UPDATE report_records SET status = 'submitted', confirmed_by = NULL, confirmed_at = NULL, updated_at = ? WHERE id = ?", [$now, $id]);
                report_status_history_add($id, REPORT_STATUS_CONFIRMED, REPORT_STATUS_SUBMITTED, $uid, $now);
            }
        });
        flash(FLASH_SUCCESS, $action === ACTION_CONFIRM ? msg('info.confirmed') : msg('info.unconfirmed'));
        rk_done($back);

    default:
        error_page(HTTP_BAD_REQUEST);
}
