<?php
$items = [];
foreach ($reports as $report) {
    $items[] = [t('G15', 'kind.report', ['status' => report_status_label($report['status'])]), t('G15', 'report_content', ['name' => $report['display_name'], 'period' => period_label($report['period'])]), $report['deleted_at'], ACTION_RESTORE_REPORT, (int) $report['id'], (string) $report['display_name']];
}
foreach ($comments as $comment) {
    $items[] = [t('G15', 'kind.comment'), t('G15', 'comment_content', ['id' => (int) $comment['report_id'], 'target' => $comment['field_label'], 'name' => $comment['display_name']]), $comment['deleted_at'], ACTION_RESTORE_COMMENT, (int) $comment['id'], (string) $comment['display_name']];
}
?>
<section class="card wide">
  <h1><?= h(t('G15', 'title')) ?></h1>
  <p class="note"><?= h(t('G15', 'retention_note', ['days' => (int) cfg('trash_days')])) ?></p>
  <?php if (!$items): ?><p><?= h(t('G15', 'no_items')) ?></p><?php else: ?>
  <table class="table">
    <thead><tr><th><?= h(t('G15', 'col.kind')) ?></th><th><?= h(t('G15', 'col.content')) ?></th><th><?= h(t('G15', 'col.deleted_by')) ?></th><th><?= h(t('G15', 'col.deleted_at')) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $trashItem): ?>
      <tr><td><?= h($trashItem[0]) ?></td><td><?= h($trashItem[1]) ?></td><td><?= h($trashItem[5] === '' ? '—' : $trashItem[5]) ?></td><td><?= h(display_datetime((string) $trashItem[2])) ?></td>
        <td><form method="post" action="<?= h(url(PATH_ADMIN_TRASH)) ?>" class="inline"><?= form_hidden() ?>
          <input type="hidden" name="id" value="<?= $trashItem[4] ?>"><button type="submit" name="action" value="<?= h($trashItem[3]) ?>" class="small"><?= h(t('G15', 'restore')) ?></button></form></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
