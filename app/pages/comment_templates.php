<?php

declare(strict_types=1);

$user = page_start();
$userId = (int) $user['id'];
deny_unless(comment_template_can_use($user));
$selfPath = PATH_ADMIN_COMMENT_TEMPLATES;
$errorTextList = [];
$typedBodyText = '';

if (is_post()) {
    $action = page_action($user, REQUEST_KEY_SCOPE_COMMENT_TEMPLATE, [ACTION_ADD, ACTION_UPDATE, ACTION_DELETE, ACTION_MOVE_UP, ACTION_MOVE_DOWN]);
    $templateList = comment_template_rows($userId);

    if ($action === ACTION_ADD) {
        $typedBodyText = post_text('body');
        validate_text($typedBodyText, t('G19', 'template'), COMMENT_TEMPLATE_MAX_LENGTH, true, $errorTextList, true);
        if (count($templateList) >= COMMENT_TEMPLATE_MAX_COUNT) {
            $errorTextList[] = msg('error.template_limit', ['max' => COMMENT_TEMPLATE_MAX_COUNT]);
        }
        if (!$errorTextList) {
            comment_template_insert($userId, $typedBodyText, comment_template_next_sort_order($templateList));
            flash(FLASH_SUCCESS, msg('info.template_added'));
            rk_done($selfPath);
        }
        rk_cancel();
    } else {
        $templateId = input_id('template_id', HTTP_METHOD_POST);
        if (!in_array($templateId, array_map('intval', array_column($templateList, 'id')), true)) {
            error_page(HTTP_NOT_FOUND);
        }
        if ($action === ACTION_UPDATE) {
            $newBodyText = post_text('body');
            $updateErrorText = text_error($newBodyText, t('G19', 'template'), COMMENT_TEMPLATE_MAX_LENGTH, true, true);
            if ($updateErrorText !== null) {
                rk_cancel();
                flash(FLASH_ERROR, $updateErrorText);
                redirect($selfPath);
            }
            comment_template_update($templateId, $newBodyText);
            flash(FLASH_SUCCESS, msg('info.template_saved'));
        } elseif ($action === ACTION_DELETE) {
            comment_template_delete($templateId);
            flash(FLASH_SUCCESS, msg('info.template_deleted'));
        } else {
            comment_template_move($templateList, $templateId, $action === ACTION_MOVE_UP ? ORDER_DIRECTION_UP : ORDER_DIRECTION_DOWN);
        }
        rk_done($selfPath);
    }
}

render(VIEW_COMMENT_TEMPLATES, [
    'title'            => t('G19', 'title'),
    'user'             => $user,
    'templateList'     => comment_template_rows($userId),
    'maxTemplateCount' => COMMENT_TEMPLATE_MAX_COUNT,
    'errorTextList'    => $errorTextList,
    'typedBodyText'    => $typedBodyText,
    'selfPath'         => $selfPath,
]);
