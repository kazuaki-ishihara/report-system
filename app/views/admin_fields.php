<?php
$back = PATH_ADMIN_FIELDS;
?>
<section class="card wide">
  <h1><?= h(t('G12', 'title')) ?></h1>
  <div class="filters">
    <a class="button" href="<?= h(url(PATH_ADMIN_FIELD_EDIT)) ?>"><?= h(t('G12', 'add_field')) ?></a>
    <a class="button" href="<?= h(url(PATH_ADMIN_FIELD_EDIT . '?preview=1')) ?>"><?= h(t('G12', 'preview_title')) ?></a>
  </div>
  <p class="note"><?= h_phrases(t('G12', 'change_note')) ?></p>

  <?php foreach (['active' => 1, 'inactive' => 0] as $stateName => $state): ?>
    <?php if ($state === 0): ?><details><summary><?= h(t('G12', 'inactive_fields')) ?></summary><?php endif; ?>
    <?php $list = array_values(array_filter($rows, function ($fieldRow) use ($state) { return (int) $fieldRow['is_active'] === $state; }));
      if ($list): ?>
      <table class="table stack-mobile">
        <thead><tr><th><?= h(t('G12', 'col.field')) ?></th><th><?= h(t('G12', 'col.type')) ?></th><th><?= h(t('G12', 'col.conf')) ?></th><th><?= h(t('G12', 'col.settings')) ?></th><th><?= h(t('G12', 'col.used')) ?></th><th></th></tr></thead>
        <tbody>
        <?php foreach ($list as $fieldRow): ?>
          <tr id="field-<?= (int) $fieldRow['id'] ?>">
            <td class="stack-head"><?= h($fieldRow['label']) ?><br><span class="note"><?= h($fieldRow['code']) ?></span></td>
            <td><span class="stack-label"><?= h(t('G12', 'col.type')) ?></span><?= h(isset(FIELD_TYPES[$fieldRow['field_type']]) ? t('G00', FIELD_TYPES[$fieldRow['field_type']]) : $fieldRow['field_type']) ?></td>
            <td><span class="stack-label"><?= h(t('G12', 'col.conf')) ?></span><?= h(isset(FIELD_CONF[$fieldRow['confidentiality']]) ? t('G00', FIELD_CONF[$fieldRow['confidentiality']]) : '') ?></td>
            <td class="note"><span class="stack-label"><?= h(t('G12', 'col.settings')) ?></span><?= (int) $fieldRow['carry_over'] === 1 ? h(t('G12', 'carry_over_tag')) : '' ?></td>
            <td><span class="stack-label"><?= h(t('G12', 'col.used')) ?></span><?= (int) $fieldRow['used'] > 0 ? h(t('G12', 'used_count', ['count' => (int) $fieldRow['used']])) : '—' ?></td>
            <td class="actions">
              <a href="<?= h(url(PATH_ADMIN_FIELD_EDIT . '?id=' . (int) $fieldRow['id'])) ?>"><?= h(t('G12', 'edit')) ?></a>
              <?php if ($state === 1): ?>
                <?php foreach (['move_up' => '↑', 'move_down' => '↓'] as $act => $lbl): ?>
                  <form method="post" action="<?= h(url($back)) ?>" class="inline"><?= form_hidden() ?>
                    <input type="hidden" name="action" value="<?= $act ?>"><input type="hidden" name="field_id" value="<?= (int) $fieldRow['id'] ?>">
                    <button type="submit" class="small" title="<?= h($act === ACTION_MOVE_UP ? t('G12', 'move_up_title') : t('G12', 'move_down_title')) ?>"><?= $lbl ?></button></form>
                <?php endforeach; ?>
              <?php endif; ?>
                <form method="post" action="<?= h(url($back)) ?>" class="inline" <?= $state === 1 ? 'data-confirm="' . h(msg('confirm.deactivate_field')) . '"' : '' ?>><?= form_hidden() ?>
                  <input type="hidden" name="action" value="<?= $state === 1 ? ACTION_DEACTIVATE : ACTION_ACTIVATE ?>"><input type="hidden" name="field_id" value="<?= (int) $fieldRow['id'] ?>">
                  <button type="submit" class="small"><?= h($state === 1 ? t('G12', 'deactivate') : t('G12', 'activate')) ?></button></form>
                <?php if (empty($isUsedByFieldId[(int) $fieldRow['id']])): ?>
                  <form method="post" action="<?= h(url($back)) ?>" class="inline" data-confirm="<?= h(msg('confirm.delete_field', ['label' => (string) $fieldRow['label']])) ?>"><?= form_hidden() ?>
                    <input type="hidden" name="action" value="<?= ACTION_DELETE ?>"><input type="hidden" name="field_id" value="<?= (int) $fieldRow['id'] ?>">
                    <button type="submit" class="small danger"><?= h(t('G00', 'delete')) ?></button></form>
                <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
    <?php if ($state === 0): ?></details><?php endif; ?>
  <?php endforeach; ?>
</section>
