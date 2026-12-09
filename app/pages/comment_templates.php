<?php

declare(strict_types=1);

$user = page_start();
$userId = (int) $user['id'];
if (!comment_template_can_use($user)) {
    error_page(403);
}
$selfPath = '/admin/comment_templates.php';
$maxTemplateCount = 30;
$errorTextList = [];
$typedBodyText = '';

if (is_post()) {
    $action = post_str('action');
    if (!in_array($action, ['add', 'update', 'delete', 'move_up', 'move_down'], true)) {
        error_page(400);
    }
    rk_begin('comment_template.' . $action, $userId);
    $templateList = comment_template_rows($userId);

    if ($action === 'add') {
        $typedBodyText = trim(str_replace(["\r\n", "\r"], "\n", post_str('body')));
        validate_text($typedBodyText, msg('定型文'), 300, true, $errorTextList, true);
        if (count($templateList) >= $maxTemplateCount) {
            $errorTextList[] = msg('定型文は {max} 件までです', ['max' => $maxTemplateCount]);
        }
        if (!$errorTextList) {
            $nextSortOrder = $templateList ? (int) end($templateList)['sort_order'] + 10 : 10;
            $newTemplateId = comment_template_insert($userId, $typedBodyText, $nextSortOrder);
            flash('success', msg('定型文を追加しました'));
            rk_done($selfPath);
        }
        rk_cancel();
    } else {
        $templateId = input_id('template_id', 'POST');
        $templateIndex = null;
        foreach ($templateList as $candidateIndex => $candidateTemplate) {
            if ((int) $candidateTemplate['id'] === $templateId) {
                $templateIndex = $candidateIndex;
            }
        }
        if ($templateIndex === null) {
            error_page(404);
        }
        if ($action === 'update') {
            $newBodyText = trim(str_replace(["\r\n", "\r"], "\n", post_str('body')));
            $updateErrorTextList = [];
            validate_text($newBodyText, msg('定型文'), 300, true, $updateErrorTextList, true);
            if ($updateErrorTextList) {
                rk_cancel();
                flash('error', implode(' ', $updateErrorTextList));
                redirect($selfPath);
            }
            db_exec('UPDATE personal_comment_templates SET body = ?, updated_at = ? WHERE id = ?', [$newBodyText, now(), $templateId]);
            flash('success', msg('定型文を保存しました'));
        } elseif ($action === 'delete') {
            db_exec('DELETE FROM personal_comment_templates WHERE id = ?', [$templateId]);
            flash('success', msg('定型文を削除しました'));
        } else {
            $swapIndex = $action === 'move_up' ? $templateIndex - 1 : $templateIndex + 1;
            if (isset($templateList[$swapIndex])) {
                $reorderedTemplateList = $templateList;
                $reorderedTemplateList[$templateIndex] = $templateList[$swapIndex];
                $reorderedTemplateList[$swapIndex] = $templateList[$templateIndex];
                tx(function () use ($reorderedTemplateList): void {
                    foreach (array_values($reorderedTemplateList) as $orderIndex => $reorderedTemplate) {
                        db_exec('UPDATE personal_comment_templates SET sort_order = ? WHERE id = ?', [($orderIndex + 1) * 10, (int) $reorderedTemplate['id']]);
                    }
                });
            }
        }
        rk_done($selfPath);
    }
}

render('comment_templates', [
    'title'                    => 'コメントの定型文',
    'user'                     => $user,
    'templateList'             => comment_template_rows($userId),
    'maxTemplateCount'         => $maxTemplateCount,
    'errorTextList'            => $errorTextList,
    'typedBodyText'            => $typedBodyText,
    'selfPath'                 => $selfPath,
]);
