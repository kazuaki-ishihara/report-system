<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];
if (!can_manage_fields($user)) {
    error_page(403);
}
$selfPath = '/admin/fields.php';

if (is_post()) {
    $action = post_str('action');
    rk_begin('admin.fields.' . $action, $uid);
    $fid = input_id('field_id', 'POST');
    $field = db_one('SELECT * FROM report_fields WHERE id = ?', [$fid]);
    if ($field === null) {
        error_page(404);
    }

    if ($action === 'move_up' || $action === 'move_down') {
        $siblingIdList = array_map('intval', array_column(
            db_all('SELECT id FROM report_fields ORDER BY sort_order, id'),
            'id'
        ));
        $position = array_search($fid, $siblingIdList, true);
        $swapPosition = $action === 'move_up' ? $position - 1 : $position + 1;
        if ($position !== false && $swapPosition >= 0 && $swapPosition < count($siblingIdList)) {
            [$siblingIdList[$position], $siblingIdList[$swapPosition]] = [$siblingIdList[$swapPosition], $siblingIdList[$position]];
            tx(function () use ($siblingIdList): void {
                foreach ($siblingIdList as $siblingIndex => $siblingId) {
                    db_exec('UPDATE report_fields SET sort_order = ?, updated_at = ? WHERE id = ?', [($siblingIndex + 1) * 10, now(), $siblingId]);
                }
            });
        }
        rk_done($selfPath . '#field-' . $fid);
    } elseif ($action === 'deactivate' || $action === 'activate') {
        db_exec('UPDATE report_fields SET is_active = ?, updated_at = ? WHERE id = ?', [$action === 'activate' ? 1 : 0, now(), $fid]);
        flash('success', $action === 'activate' ? msg('有効にしました') : msg('無効にしました。新しい報告に出なくなります（過去の報告には残ります）'));
        rk_done($selfPath . '#field-' . $fid);
    } elseif ($action === 'delete') {
        if (form_field_is_used($fid)) {
            flash('error', msg('報告で使われた項目は削除できません。「無効にする」を使ってください'));
            rk_done($selfPath . '#field-' . $fid);
        }
        db_exec('DELETE FROM report_fields WHERE id = ?', [$fid]);
        flash('success', msg('項目「{label}」を削除しました', ['label' => (string) $field['label']]));
        rk_done($selfPath);
    }
    error_page(400);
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
    'title'           => '項目マスタ',
    'user'            => $user,
    'rows'            => $fieldRowList,
    'isUsedByFieldId' => $isUsedByFieldId,
]);
