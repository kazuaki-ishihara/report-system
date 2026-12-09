<?php
$items = [];
foreach ($reports as $r) {
    $items[] = ['報告（' . report_status_label($r['status']) . '）', $r['display_name'] . ' ' . period_label($r['period']), $r['deleted_at'], 'restore_report', (int) $r['id'], (string) $r['display_name']];
}
foreach ($comments as $c) {
    $items[] = ['コメント', '報告 #' . (int) $c['report_id'] . ' ' . $c['field_label'] . '（' . $c['display_name'] . '）', $c['deleted_at'], 'restore_comment', (int) $c['id'], (string) $c['display_name']];
}
?>
<section class="card wide">
  <h1>削除データ</h1>
  <p class="note">削除から <?= (int) cfg('trash_days') ?> 日で完全に消えます。</p>
  <?php if (!$items): ?><p>削除データはありません。</p><?php else: ?>
  <table class="table">
    <thead><tr><th>種類</th><th>内容</th><th>削除した人</th><th>削除日時</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $it): ?>
      <tr><td><?= h($it[0]) ?></td><td><?= h($it[1]) ?></td><td><?= h($it[5] === '' ? '—' : $it[5]) ?></td><td><?= h(display_datetime((string) $it[2])) ?></td>
        <td><form method="post" action="<?= h(url('/admin/trash.php')) ?>" class="inline"><?= form_hidden() ?>
          <input type="hidden" name="id" value="<?= $it[4] ?>"><button type="submit" name="action" value="<?= h($it[3]) ?>" class="small">戻す</button></form></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
