<?php
$back = '/admin/fields.php';
?>
<section class="card wide">
  <h1>項目マスタ</h1>
  <div class="filters">
    <a class="button" href="<?= h(url('/admin/field_edit.php')) ?>">＋ 項目を足す</a>
    <a class="button" href="<?= h(url('/admin/field_edit.php?preview=1')) ?>">プレビュー</a>
  </div>
  <p class="note"><?= h_phrases('変更は、これから作る報告に反映されます。') ?></p>

  <?php foreach (['active' => 1, 'inactive' => 0] as $stateName => $state): ?>
    <?php if ($state === 0): ?><details><summary>無効の項目</summary><?php endif; ?>
    <?php $list = array_values(array_filter($rows, function ($r) use ($state) { return (int) $r['is_active'] === $state; }));
      if ($list): ?>
      <table class="table">
        <thead><tr><th>項目</th><th>入力欄の種類</th><th>区分</th><th>設定</th><th>使用</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($list as $r): ?>
          <tr id="field-<?= (int) $r['id'] ?>">
            <td><?= h($r['label']) ?><br><span class="note"><?= h($r['code']) ?></span></td>
            <td><?= h(FIELD_TYPES[$r['field_type']] ?? $r['field_type']) ?></td>
            <td><?= h(FIELD_CONF[$r['confidentiality']] ?? '') ?></td>
            <td class="note"><?= (int) $r['carry_over'] === 1 ? '引継ぎ ' : '' ?></td>
            <td><?= (int) $r['used'] > 0 ? (int) $r['used'] . '件' : '—' ?></td>
            <td class="actions">
              <a href="<?= h(url('/admin/field_edit.php?id=' . (int) $r['id'])) ?>">編集</a>
              <?php if ($state === 1): ?>
                <?php foreach (['move_up' => '↑', 'move_down' => '↓'] as $act => $lbl): ?>
                  <form method="post" action="<?= h(url($back)) ?>" class="inline"><?= form_hidden() ?>
                    <input type="hidden" name="action" value="<?= $act ?>"><input type="hidden" name="field_id" value="<?= (int) $r['id'] ?>">
                    <button type="submit" class="small" title="<?= $act === 'move_up' ? '上へ' : '下へ' ?>"><?= $lbl ?></button></form>
                <?php endforeach; ?>
              <?php endif; ?>
                <form method="post" action="<?= h(url($back)) ?>" class="inline" <?= $state === 1 ? 'data-confirm="' . h(msg('新しい報告に出なくなります。過去の報告には残ります。無効にしますか？')) . '"' : '' ?>><?= form_hidden() ?>
                  <input type="hidden" name="action" value="<?= $state === 1 ? 'deactivate' : 'activate' ?>"><input type="hidden" name="field_id" value="<?= (int) $r['id'] ?>">
                  <button type="submit" class="small"><?= $state === 1 ? '無効にする' : '有効にする' ?></button></form>
                <?php if (empty($isUsedByFieldId[(int) $r['id']])): ?>
                  <form method="post" action="<?= h(url($back)) ?>" class="inline" data-confirm="<?= h(msg('項目「{label}」を削除します。元に戻せません。よろしいですか？', ['label' => (string) $r['label']])) ?>"><?= form_hidden() ?>
                    <input type="hidden" name="action" value="delete"><input type="hidden" name="field_id" value="<?= (int) $r['id'] ?>">
                    <button type="submit" class="small danger">削除</button></form>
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
