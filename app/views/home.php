<?php
$editUrl = url(PATH_REPORTS_EDIT . '?period=' . rawurlencode($period));
?>
<p class="greeting"><?= h(t('G00', 'honorific', ['name' => $user['display_name'] !== '' ? $user['display_name'] : $user['login_id']])) ?></p>
<section class="card role-summary">
  <h2><?= h(t('G03', 'role_heading')) ?></h2>
  <p><?php foreach ($roleLabelList as $roleLabel): ?><span class="tag"><?= h($roleLabel) ?></span><?php endforeach; ?></p>
  <?php if ($roleDutyTextList): ?><p><?= h(t('G03', 'duty_label')) ?> <?= h_phrases(implode(t('G00', 'list_separator'), $roleDutyTextList)) ?></p><?php endif; ?>
  <?php if ($rolePermissionList): ?>
  <details>
    <summary><?= h(t('G03', 'permissions_heading')) ?></summary>
    <ul class="role-permission-list">
      <?php foreach ($rolePermissionList as $rolePermission): ?><li><?= h_phrases($rolePermission) ?></li><?php endforeach; ?>
    </ul>
  </details>
  <?php endif; ?>
</section>

<?php if ($user['department_id'] === null): ?>
  <div class="flash flash-error"><?= h_phrases(msg('error.no_department')) ?></div>
<?php else: ?>
<section class="card">
  <h2><?= h(t('G00', 'report_of_period', ['period' => period_label($period)])) ?></h2>
  <p><?= h(t('G03', 'status_label')) ?> <?= report_status_tag_html($mine['status'] ?? null) ?></p>
  <?php if ($closeDate !== null): ?>
    <p class="<?= $closeSoon ? 'warn' : '' ?>"><?= h(t('G03', 'close_date_label')) ?> <?= h(display_date($closeDate)) ?></p>
  <?php endif; ?>
  <?php if ($mine === null): ?>
    <a class="button primary big" href="<?= h($editUrl) ?>"><?= h(t('G03', 'create_report', ['period' => period_label($period)])) ?></a>
  <?php elseif ($mine['status'] === REPORT_STATUS_DRAFT): ?>
    <a class="button primary big" href="<?= h($editUrl) ?>"><?= h(t('G03', 'continue_writing')) ?></a>
  <?php else: ?>
    <a class="button big" href="<?= h(url(PATH_REPORTS_VIEW . '?id=' . (int) $mine['id'])) ?>"><?= h(t('G03', 'view_report')) ?></a>
  <?php endif; ?>
  <?php if ($prev === null || $prev['status'] === REPORT_STATUS_DRAFT): ?>
    <p class="note"><?= h(t('G03', 'previous_missing', ['period' => period_label($prevPeriod)])) ?>
      <a href="<?= h(url(PATH_REPORTS_EDIT . '?period=' . rawurlencode($prevPeriod))) ?>"><?= h(t('G03', 'create')) ?></a></p>
  <?php endif; ?>
  <?php if ($currentPeriod !== $period): ?>
    <div class="current-period-entry">
      <h3><?= h(t('G00', 'report_of_period', ['period' => period_label($currentPeriod)])) ?></h3>
      <p><?= h(t('G03', 'status_label')) ?> <?= report_status_tag_html($currentMine['status'] ?? null) ?></p>
      <?php if ($currentMine === null): ?>
        <a class="button" href="<?= h(url(PATH_REPORTS_EDIT . '?period=' . rawurlencode($currentPeriod))) ?>"><?= h(t('G03', 'create_report', ['period' => period_label($currentPeriod)])) ?></a>
      <?php elseif ($currentMine['status'] === REPORT_STATUS_DRAFT): ?>
        <a class="button" href="<?= h(url(PATH_REPORTS_EDIT . '?period=' . rawurlencode($currentPeriod))) ?>"><?= h(t('G03', 'continue_report', ['period' => period_label($currentPeriod)])) ?></a>
      <?php else: ?>
        <a class="button" href="<?= h(url(PATH_REPORTS_VIEW . '?id=' . (int) $currentMine['id'])) ?>"><?= h(t('G03', 'view_period_report', ['period' => period_label($currentPeriod)])) ?></a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($openComments): ?>
<section class="card">
  <h2><?= h(t('G03', 'open_comments_count', ['label' => t('G03', 'open_comments'), 'count' => count($openComments)])) ?></h2>
  <ul class="list">
    <?php foreach (array_slice($openComments, 0, HOME_OPEN_COMMENT_LIMIT) as $openComment): ?>
      <li><a href="<?= h(url(PATH_REPORTS_VIEW . '?id=' . (int) $openComment['report_id'] . '#comment-' . (int) $openComment['id'])) ?>">
        <?= h(t('G03', 'comment_target', ['target' => $openComment['field_label'], 'author' => $openComment['author']])) ?></a></li>
    <?php endforeach; ?>
  </ul>
  <a class="button" href="<?= h(url(PATH_REPORTS_COMMENTS . '?tab=' . COMMENT_TAB_RECEIVED . '&status=' . COMMENT_FILTER_OPEN)) ?>"><?= h(t('G03', 'comment_list_link')) ?></a>
</section>
<?php endif; ?>

<?php foreach ($reviewSections as $reviewSection): ?>
<section class="card reviewer">
  <h2><?= h(t('G03', 'review_heading', ['department' => $reviewSection['dept']['name'], 'period' => period_label($period)])) ?></h2>
  <p><?= h(t('G03', 'review.unchecked')) ?> <strong><?= (int) $reviewSection['unchecked'] ?></strong><?= h(t('G00', 'unit.count')) ?><?= h(t('G00', 'slash')) ?><?= h(t('G03', 'review.answered')) ?> <strong><?= (int) $reviewSection['answered'] ?></strong><?= h(t('G00', 'unit.count')) ?>
    <?php if ($reviewSection['notSubmitted'] !== null): ?><?= h(t('G00', 'slash')) ?><?= h(t('G03', 'review.not_submitted')) ?> <strong><?= (int) $reviewSection['notSubmitted'] ?></strong><?= h(t('G00', 'unit.people')) ?><?php endif; ?></p>
  <?php if ($reviewSection['unchecked'] > 0): ?>
    <a class="button primary" href="<?= h(url(PATH_STATUS_INDEX . '?period=' . rawurlencode($period) . '&filter=unchecked&go=1')) ?>"><?= h(t('G03', 'review_unchecked_in_order')) ?></a>
  <?php endif; ?>
  <a class="button" href="<?= h(url(PATH_STATUS_INDEX . '?period=' . rawurlencode($period))) ?>"><?= h(t('G03', 'status_link')) ?></a>
  <?php if ($reviewSection['answered'] > 0): ?>
    <a class="button" href="<?= h(url(PATH_REPORTS_COMMENTS . '?tab=' . COMMENT_TAB_SENT . '&status=' . COMMENT_FILTER_ANSWERED)) ?>"><?= h(t('G03', 'answered_comments')) ?></a>
  <?php endif; ?>
</section>
<?php endforeach; ?>

<?php if ($mine !== null && $mine['status'] !== REPORT_STATUS_DRAFT && !$openComments && !$reviewSections): ?>
  <p class="note"><?= h(t('G03', 'nothing_to_do')) ?></p>
<?php endif; ?>

<section class="card wide menu-card-section" aria-label="<?= h(t('G03', 'entrances')) ?>">
  <h2><?= h(t('G03', 'entrances')) ?></h2>
  <div class="menu-card-list">
    <?php foreach (menu_cards($user) as $menuCard): ?>
      <details class="menu-card" open>
        <summary><h3><?= h($menuCard['label']) ?></h3></summary>
        <?php if ($menuCard['description'] !== ''): ?><p class="note"><?= h_phrases($menuCard['description']) ?></p><?php endif; ?>
        <ul class="menu-card-links">
          <?php foreach ($menuCard['itemList'] as $menuLink): ?>
            <li><a href="<?= h(url($menuLink['path'])) ?>"><?= h($menuLink['label']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </details>
    <?php endforeach; ?>
  </div>
</section>
