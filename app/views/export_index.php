<?php
?>
<section class="card">
  <h1><?= h(t('G10', 'title')) ?></h1>
  <?php if ($mobile): ?>
    <div class="flash flash-error"><?= h_phrases(t('G10', 'pc_only_note')) ?></div>
  <?php else: ?>
  <p class="warn"><?= h_phrases(t('G10', 'confidential_note')) ?></p>
  <form method="post" action="<?= h(url(PATH_EXPORT_INDEX)) ?>" class="form" target="_blank">
    <?= form_hidden(false) ?>
    <fieldset class="sub">
      <legend><?= h(t('G00', 'app_name')) ?></legend>
      <label for="from"><?= h(t('G10', 'period_range_label')) ?></label>
      <div class="filters"><input id="from" type="month" name="from" value="<?= h($period) ?>" min="<?= h(report_oldest_kept_period()) ?>" max="<?= h(date(FORMAT_PERIOD)) ?>"> <?= h(t('G00', 'range_mark')) ?> <input type="month" name="to" value="<?= h($period) ?>" min="<?= h(report_oldest_kept_period()) ?>" max="<?= h(date(FORMAT_PERIOD)) ?>" aria-label="<?= h(t('G10', 'period_end')) ?>"></div>
    </fieldset>
    <label><?= h(t('G10', 'format')) ?></label>
    <div class="choices">
      <label class="choice"><input type="radio" name="format" value="<?= EXPORT_FORMAT_PRINT ?>" checked> <?= h(t('G10', 'format.print')) ?></label>
      <label class="choice"><input type="radio" name="format" value="<?= EXPORT_FORMAT_XLSX ?>"> <?= h(t('G10', 'format.xlsx')) ?></label>
      <label class="choice"><input type="radio" name="format" value="<?= EXPORT_FORMAT_CSV ?>"> CSV</label>
    </div>
    <button type="submit" class="primary"><?= h(t('G10', 'submit')) ?></button>
  </form>
  <?php endif; ?>
</section>
