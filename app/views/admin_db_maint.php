<?php
$reauthFields = function (string $idPrefix): string {
    return '<label for="' . h($idPrefix) . '_password">' . h(t('G28', 'your_password')) . '</label>'
        . '<input id="' . h($idPrefix) . '_password" name="operator_password" type="password" autocomplete="current-password" required>';
};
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
    <?= form_hidden() ?><?= $reauthFields(REAUTH_ID_PREFIX_MIGRATE) ?>
    <button type="submit" name="action" value="<?= ACTION_MIGRATE ?>"<?= $isMaintenance ? '' : ' disabled' ?>><?= h(t('G28', 'migrate_button')) ?></button>
  </form>
</section>
