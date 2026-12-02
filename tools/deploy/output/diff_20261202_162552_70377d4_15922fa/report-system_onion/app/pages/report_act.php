<?php

declare(strict_types=1);

// ====================================================================
// G-05 報告の詳細: コメント・返信・解決・削除、チェック、確認完了（詳細設計書 G05_report_detail.md §6）
// ====================================================================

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
report_comment_ensure_edited_column();

$isOwner = (int) $report['user_id'] === $uid;
$deptId = $report['department_id'] === null ? 0 : (int) $report['department_id'];
// 確認者としてこの報告を見られるか（引き継ぎ・課を移った人・ラインごとの課を含む。共通編 §10.2）
$isReviewer = !$isOwner && reviewer_can_see_report($uid, $report, false);
// チェックを求められている確認者か（報告を作ったときの課と、それを引き継いだ課の確認者で、ラインが合う人）
$isExpectedReviewer = !$isOwner && in_array($uid, report_expected_reviewer_ids($report), true);
$isFinal = reviewer_can_see_report($uid, $report, true, false);   // 報告の課（と引き継いだ課）の課長だけ。管理者でも課長でなければ確認完了にできない
$back = '/reports/view.php?id=' . $id;

/**
 * コメントの型の欄を読み、困った書き込みを見分ける（K-083）。
 * 書く人が報告の本人なら「部下から上司へ」、ほかの人（課長・確認者）なら「上司から部下へ」。
 * 止めたとき・評価や処遇の言い回しの警告のとき・欄の誤りのときは、書いた中身を預けて画面に戻す（書き直す欄に出す）。
 *
 * @param array<string, mixed> $retryContext 書き直す欄から同じ操作を送り直すための値（action・field_id・parent_id など）
 * @return array{form: string, type: string, text: string, parts: array<string, string>, flag: string, conduct: array}
 */
// 職務の範囲を超えた指示（営業など）は、営業の課の報告では見ない（課の名前に「営業」が入る課。K-083）
$isScopeChecked = $deptId === 0 || strpos((string) db_val('SELECT name FROM departments WHERE id = ?', [$deptId]), '営業') === false;
$readFormComment = function (bool $isOwnerSide, array $retryContext) use ($id, $back, $isScopeChecked): array {
    $side = $isOwnerSide ? 'owner' : 'reviewer';
    $formName = post_str('comment_form');
    if (!in_array($formName, report_comment_forms_for($side), true)) {
        error_page(400);
    }
    $postedPartByCode = $_POST['parts'] ?? [];
    if (!is_array($postedPartByCode)) {
        error_page(400);
    }
    $composed = report_comment_compose($formName, $postedPartByCode);
    $conduct = $composed['errors'] ? null : conduct_check_all(array_values($composed['parts']), $isOwnerSide ? CONDUCT_UP : CONDUCT_DOWN, true, $isScopeChecked);
    // 月次報告のコメントは、報告に書かれた内容の確認に使う。上司から部下への文で、人事に関わる話題（評価・処遇・職務の範囲・服装・身なり・
    // 要配慮個人情報）は、警告の道を設けず、すべて送れない（2026-11-30 指示。月次報告のシステムで扱う話ではないため）
    $offTopicCategory = null;
    if ($conduct !== null && $conduct['verdict'] === 'gray') {
        $offTopicCategory = (string) $conduct['category'];
    } elseif ($conduct !== null && $conduct['verdict'] === 'ok' && !$isOwnerSide && faq_is_sensitive(implode("\n", $composed['parts']))) {
        $offTopicCategory = 'personal';
    }
    $retry = null;
    if ($conduct === null) {
        $retry = ['verdict' => 'error', 'messages' => $composed['errors']];
    } elseif ($conduct['verdict'] === 'block') {
        conduct_count('report_comment', (string) $conduct['category'], 'block');
        $retry = ['verdict' => 'block', 'messages' => conduct_explanation((string) $conduct['category'], $isOwnerSide ? CONDUCT_UP : CONDUCT_DOWN)];
    } elseif ($offTopicCategory !== null) {
        conduct_count('report_comment', $offTopicCategory, 'block');
        $retry = ['verdict' => 'block', 'messages' => conduct_off_topic_explanation()];
    }
    // 法律の説明で止める言葉から漏れた文でも、報告の内容と関係のない話は送れない（上司の「指摘・依頼」「ヒアリング」だけ。
    // 確認・お礼は決まった文、本人の返信は被害の訴えを止めないため見ない。2026-12-01 指示）
    if ($retry === null && !$isOwnerSide && in_array($formName, ['instruction', 'hearing'], true)
        && conduct_is_unrelated_to_report(implode("\n", $composed['parts']), $id)) {
        conduct_count('report_comment', 'unrelated', 'block');
        $retry = ['verdict' => 'block', 'messages' => conduct_off_topic_explanation(true)];
    }
    if ($retry !== null) {
        rk_cancel();
        $_SESSION['conduct_retry'] = $retry + ['report_id' => $id, 'form' => $formName, 'parts' => $composed['parts'], 'side' => $side] + $retryContext;
        redirect($back . '#conduct-retry');
    }
    return [
        'form' => $formName, 'type' => REPORT_COMMENT_FORMS[$formName][2], 'text' => $composed['text'], 'parts' => $composed['parts'],
        'flag' => '', 'conduct' => $conduct,
    ];
};

/**
 * 送ったコメントの知らせ（K-083 の第 2 段）: 警告のうえで送った（gray）、本人の返信の被害の訴え（complaint）・心の不調らしい文（distress）。
 * 知らせる順は、課の部長 → 7 日で人財管理者（conduct_alert.php）
 */
$notifyAfterComment = function (int $commentId, array $formComment, bool $isOwnerSide, ?int $headAuthorId) use ($id, $uid, $report): void {
    $reason = null;
    if ($isOwnerSide && $formComment['conduct']['is_complaint']) {
        $reason = 'complaint';
    } elseif ($isOwnerSide && $formComment['conduct']['is_distress']) {
        $reason = 'distress';
    }
    if ($reason === null) {
        return;
    }
    conduct_alert_create([
        'source_kind' => 'report_comment', 'report_id' => $id, 'comment_id' => $commentId, 'reason' => $reason, 'reporter_id' => null, 'subject_user_id' => $uid,
        // 受け取った人: 上司のコメントなら報告の本人、本人の返信なら、そのスレッドを始めた上司
        'counterpart_user_id' => $isOwnerSide ? $headAuthorId : (int) $report['user_id'],
    ]);
};

/** コメントを保存する（本文と型の欄は暗号化。付加データにコメントの ID を入れるため、先に行を作る） */
$insertComment = function (array $cols, array $formComment) use ($id): int {
    db_exec(
        'INSERT INTO report_field_comments (report_id, field_id, report_project_id, user_id, parent_id, comment_type, thread_status, comment_enc, comment_form, conduct_flag, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$id, $cols['field_id'], $cols['rp'], $cols['user_id'], $cols['parent_id'], $cols['type'], $cols['status'], '', $formComment['form'], $formComment['flag'], now(), now()]
    );
    $cid = (int) db()->lastInsertId();
    db_exec('UPDATE report_field_comments SET comment_enc = ?, parts_enc = ? WHERE id = ?', [
        enc($formComment['text'], 'cmt:' . $id . ':' . $cid), enc((string) json_encode($formComment['parts'], JSON_UNESCAPED_UNICODE), 'cmtparts:' . $id . ':' . $cid), $cid,
    ]);
    return $cid;
};

switch ($action) {
    case 'comment':
        // 本人は最初のコメントを付けない（管理者でも同じ）
        if ($isOwner || !$isReviewer) {
            error_page(403);
        }
        $fid = (int) post_str('field_id');
        $rp = (int) post_str('report_project_id');
        if ($fid !== 0) {
            $f = db_one('SELECT confidentiality, field_scope FROM report_record_fields WHERE report_id = ? AND field_id = ?', [$id, $fid]);
            if ($f === null || ($f['confidentiality'] === 'restricted' && !can_view_restricted($user, $report))) {
                error_page(400);
            }
            // 案件ごとの項目は案件ブロックに、報告全体の項目は報告全体（0）に付ける（画面に出ない位置には付けない）
            if (($f['field_scope'] === 'project') !== ($rp !== 0)) {
                error_page(400);
            }
        }
        if ($rp !== 0 && db_val('SELECT 1 FROM report_projects WHERE id = ? AND report_id = ?', [$rp, $id]) === null) {
            error_page(400);
        }
        $formComment = $readFormComment(false, ['action' => 'comment', 'field_id' => $fid, 'rp' => $rp]);
        $cid = tx(function () use ($insertComment, $fid, $rp, $uid, $formComment) {
            return $insertComment(['field_id' => $fid === 0 ? null : $fid, 'rp' => $rp, 'user_id' => $uid, 'parent_id' => null,
                'type' => $formComment['type'], 'status' => $formComment['type'] === 'note' ? null : 'open'], $formComment);
        });
        $notifyAfterComment($cid, $formComment, false, null);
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
        if ($head['field_id'] !== null) {
            $f = db_one('SELECT confidentiality FROM report_record_fields WHERE report_id = ? AND field_id = ?', [$id, (int) $head['field_id']]);
            if ($f !== null && $f['confidentiality'] === 'restricted' && !can_view_restricted($user, $report)) {
                error_page(404);
            }
        }
        if ($action === 'reply') {
            $formComment = $readFormComment($isOwner, ['action' => 'reply', 'parent_id' => (int) $head['id']]);
            $cid = tx(function () use ($insertComment, $head, $uid, $formComment, $isOwner) {
                $cid = $insertComment(['field_id' => $head['field_id'], 'rp' => (int) $head['report_project_id'], 'user_id' => $uid,
                    'parent_id' => (int) $head['id'], 'type' => 'note', 'status' => null], $formComment);
                if ($isOwner && $head['thread_status'] === 'open') {
                    db_exec("UPDATE report_field_comments SET thread_status = 'answered', updated_at = ? WHERE id = ?", [now(), (int) $head['id']]);
                }
                return $cid;
            });
            $notifyAfterComment($cid, $formComment, $isOwner, (int) $head['user_id']);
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
        // 書いた人だけが、自分のコメント・返信を直せる（返信のあとでも直せる。「直しました」と日時を出す。G-05 §6）
        $cid = input_id('comment_id', 'POST');
        $c = db_one('SELECT * FROM report_field_comments WHERE id = ? AND report_id = ?', [$cid, $id]);
        if ($c === null || $c['deleted_at'] !== null) {
            error_page(404);
        }
        if ((int) $c['user_id'] !== $uid) {
            error_page(403);
        }
        if ($c['field_id'] !== null) {
            $f = db_one('SELECT confidentiality FROM report_record_fields WHERE report_id = ? AND field_id = ?', [$id, (int) $c['field_id']]);
            if ($f !== null && $f['confidentiality'] === 'restricted' && !can_view_restricted($user, $report)) {
                error_page(404);
            }
        }
        // 直すときも型の欄で書き、同じ見分けを通す。型は変えない（型の前のコメントは、書いた人の側の型を選んで書き直す。K-083）
        if ((string) $c['comment_form'] !== '' && post_str('comment_form') !== (string) $c['comment_form']) {
            error_page(400);
        }
        $formComment = $readFormComment($isOwner, ['action' => 'comment_edit', 'comment_id' => $cid]);
        $oldText = (string) dec((string) $c['comment_enc'], 'cmt:' . $id . ':' . $cid);
        if ($formComment['text'] === $oldText) {
            rk_cancel();
            flash('success', msg('コメントは変わっていません'));
            redirect($back . '#comment-' . $cid);
        }
        // 直す前の文を残す（証拠。K-083。受け取った人も「直す前の文」で見られる）
        tx(function () use ($id, $cid, $uid, $oldText, $formComment, $c): void {
            db_exec('INSERT INTO report_comment_history (comment_id, report_id, old_enc, edited_by, edited_at) VALUES (?, ?, ?, ?, ?)', [$cid, $id, '', $uid, now()]);
            $historyId = (int) db()->lastInsertId();
            db_exec('UPDATE report_comment_history SET old_enc = ? WHERE id = ?', [enc($oldText, 'cmthist:' . $id . ':' . $cid . ':' . $historyId), $historyId]);
            // コメントの種類（回答待ちの扱い）は変えない
            db_exec('UPDATE report_field_comments SET comment_enc = ?, parts_enc = ?, comment_form = ?, conduct_flag = ?, edited_at = ?, updated_at = ? WHERE id = ?', [
                enc($formComment['text'], 'cmt:' . $id . ':' . $cid), enc((string) json_encode($formComment['parts'], JSON_UNESCAPED_UNICODE), 'cmtparts:' . $id . ':' . $cid),
                $formComment['form'], (string) $c['conduct_flag'], now(), now(), $cid,
            ]);
        });
        flash('success', msg('コメントを直しました'));
        rk_done($back . '#comment-' . $cid);

    case 'conduct_report':
        // 受け取った本人が「この文は困る（知らせる）」（K-083 の第 2 段）。言葉の見分けをすり抜けた文を拾う。相手には知らせない
        $cid = input_id('comment_id', 'POST');
        $c = db_one('SELECT * FROM report_field_comments WHERE id = ? AND report_id = ?', [$cid, $id]);
        if ($c === null) {
            error_page(404);
        }
        if (!$isOwner || (int) $c['user_id'] === $uid) {
            error_page(403);   // 知らせられるのは、報告の本人が、ほかの人のコメントを
        }
        if (!conduct_alert_is_supported()) {
            error_page(400, msg('この操作は、migrate.php を流したあとで使えます。'));
        }
        $alertId = conduct_alert_create([
            'source_kind' => 'report_comment', 'report_id' => $id, 'comment_id' => $cid, 'reason' => 'recipient', 'reporter_id' => $uid,
            'subject_user_id' => (int) $c['user_id'], 'counterpart_user_id' => $uid,
        ]);
        $createdAlert = $alertId === null ? null : db_one('SELECT stage FROM conduct_alerts WHERE id = ?', [$alertId]);
        flash('success', $createdAlert === null ? msg('このコメントは、もう知らせてあります')
            : ($createdAlert['stage'] === 'head' ? msg('この課の部長に知らせました。相手には知らせません') : msg('人財管理部に知らせました。相手には知らせません')));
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
        // 「（削除されました）」として表示する（返信のつながりを保つ）。本文は暗号化のまま 30 日残し、管理者が戻せる
        db_exec('UPDATE report_field_comments SET deleted_at = ?, updated_at = ? WHERE id = ?', [now(), now(), $cid]);
        if ((int) $c['user_id'] !== $uid) {
            audit_log('admin', 'comment:' . $cid . ':delete');
        }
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
        // 「未チェックを順に見る」: 同じ課・同じ月の次の未チェックへ
        if (($_POST['seq'] ?? '') === '1') {
            // 次の未チェック: 同じ課・同じ月の、自分が見られる（ラインごとの課では担当のラインの）報告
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
            rk_done('/status/index.php?period=' . rawurlencode((string) $report['period']) . '&dept=' . $deptId);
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
