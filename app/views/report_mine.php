<?php
?>
<section class="card">
  <p><a href="<?= h(url(PATH_INDEX)) ?>"><?= h(t('G00', 'back_home_arrow')) ?></a></p>
  <h1><?= h(t('G06', 'title')) ?></h1>
  <?php if (!$rows): ?>
    <p><?= h(t('G06', 'no_reports')) ?></p>
    <a class="button primary" href="<?= h(url(PATH_INDEX)) ?>"><?= h(t('G06', 'create_on_home')) ?></a>
  <?php else: ?>
    <ul class="list">
      <?php foreach ($rows as $reportRow):
          $editable = $reportRow['status'] !== REPORT_STATUS_CONFIRMED && report_period_in_range((string) $reportRow['period']);
          $href = $editable && $reportRow['status'] === REPORT_STATUS_DRAFT ? PATH_REPORTS_EDIT . '?period=' . rawurlencode($reportRow['period']) : PATH_REPORTS_VIEW . '?id=' . (int) $reportRow['id']; ?>
        <li>
          <a href="<?= h(url($href)) ?>"><?= h(period_label($reportRow['period'])) ?></a>
          <span>
            <?= report_status_tag_html($reportRow['status']) ?>
            <?php if ((int) $reportRow['open_count'] > 0): ?><span class="tag tag-open"><?= h(t('G06', 'open_comments')) ?> <?= (int) $reportRow['open_count'] ?></span><?php endif; ?>
            <?php if ($reportRow['status'] !== REPORT_STATUS_DRAFT && (int) $reportRow['reviewers'] > 0): ?><span class="note"><?= h(t('G06', 'check')) ?> <?= (int) $reportRow['checked'] ?>/<?= (int) $reportRow['reviewers'] ?></span><?php endif; ?>
          </span>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($hasMore): ?>
      <a class="button" href="<?= h(url(PATH_REPORTS_MINE . '?page=' . ($page + 1))) ?>"><?= h(t('G06', 'more')) ?></a>
    <?php endif; ?>
  <?php endif; ?>
</section>
