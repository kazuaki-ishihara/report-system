<?php
$filters = [STATUS_FILTER_ALL => t('G08', 'filter.all'), STATUS_FILTER_UNCHECKED => t('G08', 'filter.unchecked_by_me'), STATUS_FILTER_NOT_SUBMITTED => t('G08', 'filter.not_submitted'), STATUS_FILTER_OPEN_COMMENTS => t('G08', 'filter.has_open')];
$myLabels = [MY_CHECK_STATE_UNCHECKED => t('G08', 'check.unchecked'), MY_CHECK_STATE_UPDATED => t('G08', 'check.updated'), MY_CHECK_STATE_CHECKED => '✓'];
?>
<section class="card">
  <p><a href="<?= h(url(PATH_INDEX)) ?>"><?= h(t('G00', 'back_home_arrow')) ?></a></p>
  <h1><?= h(t('G08', 'title')) ?></h1>
  <form method="get" action="<?= h(url(PATH_STATUS_INDEX)) ?>" class="filters">
    <input type="month" name="period" value="<?= h($period) ?>" min="<?= h(report_oldest_kept_period()) ?>" max="<?= h(date(FORMAT_PERIOD)) ?>" aria-label="<?= h(t('G08', 'period')) ?>">
    <select name="filter" aria-label="<?= h(t('G08', 'filter')) ?>">
      <?php foreach ($filters as $filterValue => $filterLabel): ?><option value="<?= h($filterValue) ?>" <?= $filter === $filterValue ? 'selected' : '' ?>><?= h($filterLabel) ?></option><?php endforeach; ?>
    </select>
    <button type="submit"><?= h(t('G00', 'show')) ?></button>
  </form>
  <div class="status-progress">
    <p><?= h(t('G08', 'summary.submitted')) ?> <strong><?= (int) $stats['submitted'] ?>/<?= (int) $stats['members'] ?></strong> <?= h(t('G08', 'summary.confirmed')) ?> <strong><?= (int) $stats['confirmed'] ?></strong> <?= h(t('G08', 'summary.unchecked_by_me')) ?> <strong><?= (int) $stats['unchecked'] ?></strong></p>
    <label class="progress-label"><span class="progress-name"><?= h(t('G08', 'column.submitted')) ?></span><progress class="progress-submitted" max="<?= max(1, (int) $stats['members']) ?>" value="<?= (int) $stats['submitted'] ?>"><?= (int) $stats['submitted'] ?>/<?= (int) $stats['members'] ?></progress></label>
    <label class="progress-label"><span class="progress-name"><?= h(t('G08', 'column.confirmed')) ?></span><progress class="progress-confirmed" max="<?= max(1, (int) $stats['members']) ?>" value="<?= (int) $stats['confirmed'] ?>"><?= (int) $stats['confirmed'] ?>/<?= (int) $stats['members'] ?></progress></label>
  </div>
  <?php if ($firstUnchecked !== null): ?>
    <a class="button primary" href="<?= h(url(PATH_REPORTS_VIEW . '?id=' . $firstUnchecked . '&seq=1')) ?>"><?= h(t('G03', 'review_unchecked_in_order')) ?></a>
  <?php endif; ?>
  <a class="button" href="<?= h(url(PATH_STATUS_COMPARE . '?period=' . rawurlencode($period))) ?>"><?= h(t('G08', 'compare_link')) ?></a>

  <?php if (!$list): ?>
    <p class="note"><?= h(t('G08', 'no_members')) ?></p>
  <?php else: ?>
  <ul class="list">
    <?php foreach ($list as $memberRow): $submitted = in_array($memberRow['status'], [REPORT_STATUS_SUBMITTED, REPORT_STATUS_CONFIRMED], true); ?>
      <li>
        <span><?php if ($memberRow['can_view']): ?><a href="<?= h(url(PATH_REPORTS_VIEW . '?id=' . (int) $memberRow['report_id'])) ?>"><?= h($memberRow['display_name']) ?></a><?php else: ?><?= h($memberRow['display_name']) ?><?php endif; ?></span>
        <span>
          <?= report_status_tag_html($memberRow['status']) ?>
          <?php if ($submitted): ?><span class="note">✓<?= (int) $memberRow['checked'] ?>/<?= (int) $memberRow['reviewers'] ?></span><?php endif; ?>
          <?php if ($memberRow['my_state'] !== '' && $memberRow['my_state'] !== MY_CHECK_STATE_CHECKED): ?><span class="tag tag-open"><?= h($myLabels[$memberRow['my_state']]) ?></span><?php endif; ?>
          <?php if ((int) $memberRow['open_count'] > 0): ?><span class="tag tag-open"><?= h(t('G00', 'thread.open')) ?> <?= (int) $memberRow['open_count'] ?></span><?php endif; ?>
          <?php if ((int) $memberRow['unchanged'] === 1): ?><span class="tag"><?= h(t('G08', 'unchanged')) ?></span><?php endif; ?>
        </span>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
