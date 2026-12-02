<?php

declare(strict_types=1);

// ====================================================================
// G-29 業務の振り返り: 見る・書く・提出する・コメントする（詳細設計書 G29_tanka.md）
//   GET  ?id=<ID>   振り返りを開く（本人・課長・課長代理だけ。下書きは本人だけ。ほかの人は 404）
//   GET  ?new=1     新しい振り返りを作る
//   POST action = save・submit・copy_previous・delete（本人）、comment（課長・課長代理）、reply（本人・課長・課長代理）
// 一般職の画面には「単価」「申請書」を出さない。コメントは直さない・消さない（目標管理と同じ）。
// ====================================================================

$user = page_start();
$userId = (int) $user['id'];
if (!tanka_is_supported()) {
    error_page(404);
}
$errorTextList = [];

if (isset($_GET['id']) || isset($_POST['sheet_id'])) {
    $sheet = tanka_sheet(isset($_POST['sheet_id']) ? input_id('sheet_id', 'POST') : input_id('id'));
    $viewerRole = $sheet === null ? null : tanka_viewer_role($user, $sheet);
    if ($sheet === null || $viewerRole === null) {
        error_page(404);
    }
} else {
    $sheet = ['id' => null, 'user_id' => $userId, 'department_id' => empty($user['department_id']) ? null : (int) $user['department_id'], 'status' => 'draft',
              'submitted_at' => null, 'created_at' => '', 'updated_at' => '', 'data' => [], 'unreadable' => false];
    $viewerRole = 'owner';
}
$owner = (array) db_one('SELECT id, display_name, department_id FROM users WHERE id = ?', [$sheet['user_id']]);
$fieldList = tanka_fields_for($sheet['department_id']);
$previousSheet = $viewerRole === 'owner' ? tanka_previous_sheet($userId, $sheet['id']) : null;
$sheetPath = $sheet['id'] !== null ? '/reflection/edit.php?id=' . $sheet['id'] : '/reflection/edit.php?new=1';
$withoutNul = function (array $valueByCode): array {
    return array_map(function (string $fieldValue): string { return $fieldValue === "\0" ? '' : $fieldValue; }, $valueByCode);
};

if (is_post()) {
    $action = post_str('action');
    $allowedActionList = $viewerRole === 'owner' ? ['save', 'submit', 'copy_previous', 'delete', 'reply'] : ['comment', 'reply'];
    if (!in_array($action, $allowedActionList, true) || ($sheet['id'] === null && !in_array($action, ['save', 'submit', 'copy_previous'], true))) {
        error_page(403);
    }
    if ($sheet['unreadable'] && in_array($action, ['save', 'submit', 'copy_previous'], true)) {
        error_page(409, msg('この振り返りは読めません（暗号の鍵が変わった可能性があります）。システム管理者に連絡してください。'));
    }
    rk_begin('tanka.' . $action, $userId);
    if ($action === 'save' || $action === 'submit') {
        $postedData = tanka_apply_post($fieldList);
        $errorTextList = tanka_validate($fieldList, $postedData, $action === 'submit');
        if (!$errorTextList) {
            $savedSheetId = tanka_save($sheet['id'], $owner, $postedData, $action === 'submit', $userId);
            flash('success', $action === 'submit' ? msg('振り返りを提出しました') : msg('振り返りを保存しました'));
            rk_done('/reflection/edit.php?id=' . $savedSheetId);
        }
        rk_cancel();
        $sheet['data'] = $withoutNul($postedData);
    } elseif ($action === 'copy_previous') {
        // 前回の内容を写す（前回から写せる欄だけ。保存はしない。書きかけの欄はそのまま）
        rk_cancel();
        if ($previousSheet === null) {
            error_page(400, msg('写せる前回の振り返りがありません（提出した振り返りが無いため）。'));
        }
        $sheet['data'] = $withoutNul(tanka_apply_post($fieldList));
        foreach ($fieldList as $field) {
            if ((int) $field['is_input'] === 1 && (int) $field['is_carry'] === 1 && ($previousSheet['data'][(string) $field['code']] ?? '') !== '') {
                $sheet['data'][(string) $field['code']] = $previousSheet['data'][(string) $field['code']];
            }
        }
        flash('info', msg('前回の内容を写しました。確かめて「保存」を押してください'));
    } elseif ($action === 'delete') {
        if (!tanka_delete_draft($sheet)) {
            error_page(400, msg('提出した振り返りは消せません。'));
        }
        flash('success', msg('下書きを消しました'));
        rk_done('/reflection/index.php');
    } else {
        [$commentText, $errorTextList] = tanka_compose_comment($viewerRole === 'owner');
        $parentCommentId = null;
        if ($action === 'reply') {
            $parentCommentId = input_id('parent_id', 'POST');
            if (db_val('SELECT 1 FROM tanka_sheet_comments WHERE id = ? AND sheet_id = ? AND parent_id IS NULL', [$parentCommentId, $sheet['id']]) === null) {
                error_page(404);
            }
        }
        if (!$errorTextList) {
            db_exec('INSERT INTO tanka_sheet_comments (sheet_id, user_id, parent_id, body_enc, created_at) VALUES (?, ?, ?, ?, ?)',
                [$sheet['id'], $userId, $parentCommentId, enc($commentText, 'tanka_sheet_comments:' . $sheet['id']), now()]);
            tanka_add_history((int) $sheet['id'], $userId, $action);
            flash('success', $action === 'reply' ? msg('返信しました') : msg('コメントしました'));
            rk_done($sheetPath . '#comments');
        }
        rk_cancel();
    }
}

render('tanka_edit', [
    'title'         => '業務の振り返り',
    'user'          => $user,
    'sheet'         => $sheet,
    'sheetPath'     => $sheetPath,
    'ownerName'     => (string) ($owner['display_name'] ?? ''),
    'viewerRole'    => $viewerRole,
    'canDownload'   => $sheet['id'] !== null && tanka_can_download($user, $sheet) && !is_mobile_request(),
    'fieldList'     => $fieldList,
    'previousSheet' => $previousSheet,
    'comments'      => $sheet['id'] !== null ? tanka_comments((int) $sheet['id']) : [],
    'history'       => $sheet['id'] !== null ? tanka_history((int) $sheet['id']) : [],
    'errorTextList' => $errorTextList,
]);
