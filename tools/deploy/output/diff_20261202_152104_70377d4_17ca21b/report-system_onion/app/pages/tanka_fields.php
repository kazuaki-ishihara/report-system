<?php

declare(strict_types=1);

// ====================================================================
// G-29 業務の振り返り: 項目マスタ（詳細設計書 G29_tanka.md §4）
//   GET  ?dept=common|<課 ID>   共通項目（管理者）・課別項目（課長・項目管理者）
//   POST action = add・update（field_id）・deactivate・activate・up・down
// 様式の欄（初期の項目）は無効にできず、種類と様式の位置は変えられない。
// ====================================================================

$user = page_start();
if (!tanka_is_supported()) {
    error_page(404);
}
$scopeText = get_str('dept', 'common');
if ($scopeText === 'common') {
    $departmentId = null;
    $scopeLabel = '共通';
} else {
    $departmentId = input_id('dept');
    $departmentRow = db_one('SELECT id, name FROM departments WHERE id = ? AND is_active = 1', [$departmentId]);
    if ($departmentRow === null) {
        error_page(404);
    }
    $scopeLabel = (string) $departmentRow['name'];
}
if (!tanka_can_manage_fields($user, $departmentId)) {
    error_page(403);
}
$scopePath = '/reflection/fields.php?dept=' . ($departmentId === null ? 'common' : $departmentId);
$errorTextList = [];
$typedSetting = null;

if (is_post()) {
    $action = post_str('action');
    if (!in_array($action, ['add', 'update', 'deactivate', 'activate', 'up', 'down'], true)) {
        error_page(400);
    }
    rk_begin('tanka.fields.' . $action, (int) $user['id']);
    $field = null;
    if ($action !== 'add') {
        $field = db_one('SELECT * FROM tanka_fields WHERE id = ? AND ' . ($departmentId === null ? 'department_id IS NULL' : 'department_id = ?'),
            $departmentId === null ? [input_id('field_id', 'POST')] : [input_id('field_id', 'POST'), $departmentId]);
        if ($field === null) {
            error_page(404);
        }
    }
    if ($action === 'add' || $action === 'update') {
        if ($action === 'add' && count(tanka_fields_of_scope($departmentId)) >= TANKA_FIELD_MAX_COUNT + ($departmentId === null ? count(TANKA_TEMPLATE_FIELDS) : 0)) {
            error_page(400, msg('これ以上、項目を足せません。'));
        }
        [$typedSetting, $errorTextList] = tanka_read_field_post($field);
        if (!$errorTextList) {
            if ($action === 'add') {
                $fieldId = tanka_add_field($departmentId, $typedSetting);
            } else {
                $fieldId = (int) $field['id'];
                tanka_update_field($fieldId, $typedSetting);
            }
            audit_log('admin', 'reflection_field:' . $fieldId . ':' . $action);
            flash('success', $action === 'add' ? msg('項目を足しました') : msg('項目を保存しました'));
            rk_done($scopePath);
        }
        rk_cancel();
    } elseif ($action === 'deactivate' || $action === 'activate') {
        if ((string) $field['template_cell'] !== '') {
            error_page(400, msg('はじめからある欄は無効にできません。出さないときは「入力しない」にしてください。'));
        }
        db_exec('UPDATE tanka_fields SET is_active = ?, updated_at = ? WHERE id = ?', [$action === 'activate' ? 1 : 0, now(), (int) $field['id']]);
        audit_log('admin', 'reflection_field:' . (int) $field['id'] . ':' . $action);
        flash('success', $action === 'activate' ? msg('項目を有効にしました') : msg('項目を無効にしました'));
        rk_done($scopePath);
    } else {
        if (!tanka_move_field($field, $action)) {
            rk_cancel();
            flash('info', msg('これ以上動かせません'));
            redirect($scopePath);
        }
        audit_log('admin', 'reflection_field:' . (int) $field['id'] . ':move');
        rk_done($scopePath);
    }
}

render('tanka_fields', [
    'title'         => '業務の振り返りの項目',
    'user'          => $user,
    'scopeLabel'    => $scopeLabel,
    'scopePath'     => $scopePath,
    'isCommon'      => $departmentId === null,
    'fieldList'     => tanka_fields_of_scope($departmentId),
    'errorTextList' => $errorTextList,
    'typedSetting'  => $typedSetting,
    'editingFieldId' => is_post() && post_str('action') === 'update' ? input_id('field_id', 'POST') : 0,
]);
