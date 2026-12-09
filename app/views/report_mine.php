<?php
?>
<section class="card">
  <p><a href="<?= h(url('/index.php')) ?>"><?= h(t('G00', 'back_home_arrow')) ?></a></p>
  <h1><?= h(t('G06', 'title')) ?></h1>
  <?php if (!$rows): ?>
    <p><?= h(t('G06', 'no_reports')) ?></p>
    <a class="button primary" href="<?= h(url('/index.php')) ?>"><?= h(t('G06', 'create_on_home')) ?></a>
  <?php else: ?>
    <ul class="list">
      <?php foreach ($rows as $r):
          $editable = $r['status'] !== 'confirmed' && report_period_in_range((string) $r['period']);
          $href = $editable && $r['status'] === 'draft' ? '/reports/edit.php?period=' . rawurlencode($r['period']) : '/reports/view.php?id=' . (int) $r['id']; ?>
        <li>
          <a href="<?= h(url($href)) ?>"><?= h(period_label($r['period'])) ?></a>
          <span>
            <?= report_status_tag_html($r['status']) ?>
            <?php if ((int) $r['open_count'] > 0): ?><span class="tag tag-open"><?= h(t('G06', 'open_comments')) ?> <?= (int) $r['open_count'] ?></span><?php endif; ?>
            <?php if ($r['status'] !== 'draft' && (int) $r['reviewers'] > 0): ?><span class="note"><?= h(t('G06', 'check')) ?> <?= (int) $r['checked'] ?>/<?= (int) $r['reviewers'] ?></span><?php endif; ?>
          </span>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($hasMore): ?>
      <a class="button" href="<?= h(url('/reports/mine.php?page=' . ($page + 1))) ?>"><?= h(t('G06', 'more')) ?></a>
    <?php endif; ?>
  <?php endif; ?>
</section>
