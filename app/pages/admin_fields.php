<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];
deny_unless(can_manage_fields($user));
$selfPath = PATH_ADMIN_FIELDS;

if (is_post()) {
    $action = page_action($user, REQUEST_KEY_SCOPE_ADMIN_FIELDS, [ACTION_MOVE_UP, ACTION_MOVE_DOWN, ACTION_DEACTIVATE, ACTION_ACTIVATE, ACTION_DELETE]);
    $fid = input_id('field_id', HTTP_METHOD_POST);
    $field = db_one('SELECT * FROM report_fields WHERE id = ?', [$fid]);
    if ($field === null) {
        error_page(HTTP_NOT_FOUND);
    }

    if ($action === ACTION_MOVE_UP || $action === ACTION_MOVE_DOWN) {
        field_move($fid, $action === ACTION_MOVE_UP ? ORDER_DIRECTION_UP : ORDER_DIRECTION_DOWN);
        rk_done($selfPath . '#field-' . $fid);
    } elseif ($action === ACTION_DEACTIVATE || $action === ACTION_ACTIVATE) {
        db_exec('UPDATE report_fields SET is_active = ?, updated_at = ? WHERE id = ?', [$action === ACTION_ACTIVATE ? 1 : 0, now(), $fid]);
        flash(FLASH_SUCCESS, $action === ACTION_ACTIVATE ? msg('info.field_activated') : msg('info.field_deactivated'));
        rk_done($selfPath . '#field-' . $fid);
    } elseif ($action === ACTION_DELETE) {
        if (form_field_is_used($fid)) {
            flash(FLASH_ERROR, msg('error.field_in_use'));
            rk_done($selfPath . '#field-' . $fid);
        }
        db_exec('DELETE FROM report_fields WHERE id = ?', [$fid]);
        flash(FLASH_SUCCESS, msg('info.field_deleted', ['label' => (string) $field['label']]));
        rk_done($selfPath);
    }
    error_page(HTTP_BAD_REQUEST);
}

$fieldRowList = db_all(
    'SELECT f.*, (SELECT COUNT(*) FROM report_field_values v WHERE v.field_id = f.id) AS used
       FROM report_fields f
      ORDER BY f.is_active DESC, f.sort_order, f.id'
);
$isUsedByFieldId = [];
foreach ($fieldRowList as $fieldRow) {
    $isUsedByFieldId[(int) $fieldRow['id']] = form_field_is_used((int) $fieldRow['id']);
}

render(VIEW_ADMIN_FIELDS, [
    'title'           => t('G12', 'title'),
    'user'            => $user,
    'rows'            => $fieldRowList,
    'isUsedByFieldId' => $isUsedByFieldId,
]);
