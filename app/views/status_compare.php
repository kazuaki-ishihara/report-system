<?php
?>
<section class="card wide">
  <p><a href="<?= h(url(PATH_STATUS_INDEX . '?period=' . rawurlencode($period))) ?>"><?= h(t('G09', 'back_to_status')) ?></a></p>
  <h1><?= h(t('G09', 'title')) ?></h1>
  <form method="get" action="<?= h(url(PATH_STATUS_COMPARE)) ?>" class="filters">
    <input type="month" name="period" value="<?= h($period) ?>" min="<?= h(report_oldest_kept_period()) ?>" max="<?= h(date(FORMAT_PERIOD)) ?>" aria-label="<?= h(t('G09', 'period')) ?>">
    <button type="submit"><?= h(t('G00', 'show')) ?></button>
    <?php if (!is_mobile_request()): ?><a class="button" href="<?= h(url(PATH_EXPORT_INDEX . '?period=' . rawurlencode($period))) ?>"><?= h(t('G09', 'to_export')) ?></a><?php endif; ?>
  </form>

  <?php if (!$data['rows']): ?>
    <p class="note"><?= h(t('G09', 'no_reports')) ?></p>
  <?php else: ?>
    <div class="table-input">
    <table class="table compare stack-mobile">
      <thead><tr><th><span class="compare-head-badges"></span><span class="compare-head-label"><?= h(t('G09', 'name')) ?></span></th>
        <?php foreach ($data['columns'] as $column): ?><th><span class="compare-head-badges"><?= form_badges($column) ?></span><span class="compare-head-label"><?= h($column['label']) ?></span></th><?php endforeach; ?>
      </tr></thead>
      <tbody>
      <?php foreach ($data['rows'] as $dataRow): ?>
        <tr>
          <td class="stack-head"><a href="<?= h(url(PATH_REPORTS_VIEW . '?id=' . (int) $dataRow['report_id'])) ?>"><?= h($dataRow['name']) ?></a></td>
          <?php foreach ($data['columns'] as $column):
              $key = (int) $dataRow['report_id'] . ':' . (int) $column['id']; ?>
            <td><span class="stack-label"><?= form_badges($column) ?><?= h($column['label']) ?></span><?php if (isset($hasFree[$key])): ?><button type="button" class="small open-cell" data-cell="<?= h($key) ?>"><?= h(t('G09', 'open')) ?></button><span class="cell-text"></span><?php endif; ?></td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <p class="note"><?= h_phrases(t('G09', 'open_note')) ?></p>
  <?php endif; ?>
</section>
