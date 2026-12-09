<?php
$reauthFields = function (string $idPrefix): string {
    return '<label for="' . h($idPrefix) . '_password">' . h(t('G28', 'your_password')) . '</label>'
        . '<input id="' . h($idPrefix) . '_password" name="operator_password" type="password" autocomplete="current-password" required>';
};
$eventLabels = ['migrate' => t('G28', 'section.schema')];
?>
<section class="card">
  <h1><?= h($title) ?></h1>
  <p class="note"><?= h_phrases(t('G28', 'maintenance_only_note')) ?></p>
  <?= error_list_html($errorTextList, true) ?>
</section>

<?php if ($migrateLogLineList !== null): ?>
<section class="card" id="migrate-result">
  <h2><?= h(t('G28', 'migrated_heading')) ?></h2>
  <?php if (!$migrateLogLineList): ?><p><?= h(t('G28', 'no_changes')) ?></p><?php endif; ?>
  <ul><?php foreach ($migrateLogLineList as $logLine): ?><li><?= h((string) $logLine) ?></li><?php endforeach; ?></ul>
</section>
<?php endif; ?>

<section class="card">
  <h2><?= h(t('G28', 'migrate_heading')) ?></h2>
  <p class="note"><?= h_phrases(t('G28', 'migrate_note')) ?></p>
  <form method="post" action="<?= h(url($selfPath)) ?>#migrate-result" class="form">
    <?= form_hidden() ?><?= $reauthFields('migrate') ?>
    <button type="submit" name="action" value="migrate"<?= $isMaintenance ? '' : ' disabled' ?>><?= h(t('G28', 'migrate_button')) ?></button>
  </form>
</section>

<section class="card db-maint-reference" id="reference">
  <h2><?= h(t('G28', 'reference_heading')) ?></h2>
  <p class="note"><?= h_phrases(t('G28', 'reference_note')) ?></p>
  <ul class="list compact">
    <li><span><?= h(t('G28', 'db_file')) ?></span><span><?= h(t('G28', 'db_file_size', ['size' => byte_size_text($referenceInfo['fileBytes']), 'wal' => byte_size_text($referenceInfo['walBytes'])])) ?></span></li>
    <li><span><?= h(t('G28', 'sqlite_version')) ?></span><span><?= h($referenceInfo['sqliteVersion']) ?></span></li>
    <li><span><?= h(t('G28', 'pages')) ?></span><span><?= h(t('G28', 'pages_value', ['size' => (int) $referenceInfo['pageSize'], 'count' => (int) $referenceInfo['pageCount'], 'free' => (int) $referenceInfo['freePageCount']])) ?></span></li>
    <li><span><?= h(t('G28', 'journal_mode')) ?></span><span><?= h($referenceInfo['journalMode']) ?></span></li>
    <li><span><?= h(t('G28', 'table_and_row_total')) ?></span><span><?= h(t('G28', 'table_and_row_total_value', ['tables' => count($referenceInfo['tableList']), 'rows' => number_format($referenceInfo['totalRowCount'])])) ?></span></li>
  </ul>
  <table class="table compact db-maint-tables">
    <thead><tr><th><?= h(t('G28', 'col.table')) ?></th><th><?= h(t('G28', 'col.table_name')) ?></th><th><?= h(t('G28', 'col.rows')) ?></th><th><?= h(t('G28', 'col.columns')) ?></th></tr></thead>
    <tbody>
      <?php foreach ($referenceInfo['tableList'] as $tableInfo): ?>
        <tr><td><?= h($tableInfo['label']) ?></td><td><code><?= h($tableInfo['name']) ?></code></td><td><?= number_format($tableInfo['rowCount']) ?></td><td><?= (int) $tableInfo['columnCount'] ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="card">
  <h2><?= h(t('G28', 'recent_events')) ?></h2>
  <?php if (!$eventList): ?><p><?= h(t('G28', 'none')) ?></p><?php endif; ?>
  <ul class="list">
    <?php foreach ($eventList as $eventRow): ?>
      <li><span><?= h(t('G28', 'event_line', ['time' => display_datetime((string) $eventRow['created_at']), 'kind' => $eventLabels[$eventRow['kind']] ?? (string) $eventRow['kind'], 'name' => (string) ($eventRow['display_name'] ?? '')])) ?></span><span><?= h((string) $eventRow['detail']) ?></span></li>
    <?php endforeach; ?>
  </ul>
</section>
