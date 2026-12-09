<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];
deny_unless(can_manage_fields($user));
$selfPath = PATH_ADMIN_FIELDS;

if (is_post()) {
    $action = page_action($user, 'admin.fields', ['move_up', 'move_down', 'deactivate', 'activate', 'delete']);
    $fid = input_id('field_id', 'POST');
    $field = db_one('SELECT * FROM report_fields WHERE id = ?', [$fid]);
    if ($field === null) {
        error_page(HTTP_NOT_FOUND);
    }

    if ($action === 'move_up' || $action === 'move_down') {
        field_move($fid, $action === 'move_up' ? 'up' : 'down');
        rk_done($selfPath . '#field-' . $fid);
    } elseif ($action === 'deactivate' || $action === 'activate') {
        db_exec('UPDATE report_fields SET is_active = ?, updated_at = ? WHERE id = ?', [$action === 'activate' ? 1 : 0, now(), $fid]);
        flash('success', $action === 'activate' ? msg('info.field_activated') : msg('info.field_deactivated'));
        rk_done($selfPath . '#field-' . $fid);
    } elseif ($action === 'delete') {
        if (form_field_is_used($fid)) {
            flash('error', msg('error.field_in_use'));
            rk_done($selfPath . '#field-' . $fid);
        }
        db_exec('DELETE FROM report_fields WHERE id = ?', [$fid]);
        flash('success', msg('info.field_deleted', ['label' => (string) $field['label']]));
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

render('admin_fields', [
    'title'           => t('G12', 'title'),
    'user'            => $user,
    'rows'            => $fieldRowList,
    'isUsedByFieldId' => $isUsedByFieldId,
]);
