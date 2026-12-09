<?php
?>
<section class="card wide">
  <h1><?= h(t('G21', 'title')) ?></h1>
  <?php if ($canManageSystem): ?>
  <section class="maintenance-box" aria-label="<?= h(t('G21', 'maintenance')) ?>">
    <h2><?= h(t('G21', 'maintenance')) ?></h2>
    <?php foreach ($maintenanceErrorTextList as $maintenanceErrorText): ?><div class="flash flash-error" role="alert"><?= h_lines($maintenanceErrorText) ?></div><?php endforeach; ?>
    <?php if ($maintenanceState === null && $maintenancePendingState !== null): ?>
      <p class="maintenance-pending"><span class="tag tag-open"><?= h(t('G21', 'maintenance_pending')) ?></span> <?= h(t('G21', 'maintenance_pending_text', ['starts' => display_datetime($maintenancePendingState['starts_at']), 'until' => display_datetime($maintenancePendingState['until'])])) ?></p>
      <form method="post" action="<?= h(url(PATH_ADMIN_INDEX)) ?>" class="inline" data-confirm="<?= h(msg('confirm.cancel_maintenance')) ?>">
        <?= form_hidden() ?>
        <button type="submit" name="action" value="<?= ACTION_MAINTENANCE_END ?>"><?= h(t('G21', 'cancel_maintenance')) ?></button>
      </form>
    <?php elseif ($maintenanceState !== null): ?>
      <p><span class="tag tag-open"><?= h(t('G21', 'maintenance_active')) ?></span> <?= h($maintenanceState['message'] !== '' ? t('G21', 'maintenance_active_until_message', ['until' => display_datetime($maintenanceState['until']), 'message' => $maintenanceState['message']]) : t('G21', 'maintenance_active_until', ['until' => display_datetime($maintenanceState['until'])])) ?></p>
      <form method="post" action="<?= h(url(PATH_ADMIN_INDEX)) ?>" class="inline" data-confirm="<?= h(msg('confirm.end_maintenance')) ?>">
        <?= form_hidden() ?>
        <button type="submit" name="action" value="<?= ACTION_MAINTENANCE_END ?>" class="primary"><?= h(t('G21', 'end_maintenance')) ?></button>
      </form>
    <?php else: ?>
      <form method="post" action="<?= h(url(PATH_ADMIN_INDEX)) ?>" class="filters maintenance-form" data-confirm="<?= h(msg('confirm.maintenance_blocks_others')
          . ($maintenanceGraceMinutes > 0
            ? msg('confirm.maintenance_starts_in', ['minutes' => $maintenanceGraceMinutes])
            : msg('confirm.maintenance_start_anyway'))) ?>">
        <?= form_hidden() ?>
        <label for="maintenance_until"><?= h(t('G21', 'maintenance_until')) ?></label>
        <input id="maintenance_until" name="until" type="datetime-local" value="<?= h(date(FORMAT_DATETIME_LOCAL, time() + MAINTENANCE_DEFAULT_SECONDS)) ?>" required>
        <input name="message" type="text" maxlength="<?= MAINTENANCE_MESSAGE_MAX_LENGTH ?>" placeholder="<?= h(t('G21', 'maintenance_message_label')) ?>" aria-label="<?= h(t('G21', 'maintenance_message')) ?>">
        <button type="submit" name="action" value="<?= ACTION_MAINTENANCE_START ?>"><?= h(t('G21', 'start_maintenance')) ?></button>
      </form>
      <p class="note"><?= h_phrases(t('G21', 'maintenance_auto_end_note')) ?></p>
    <?php endif; ?>
  </section>
  <?php endif; ?>
  <?php $previousCardGroupLabel = null; foreach ($cardList as $adminCard): ?>
    <?php if ($adminCard['groupLabel'] !== $previousCardGroupLabel): ?>
      <?php if ($previousCardGroupLabel !== null): ?></div><?php endif; $previousCardGroupLabel = $adminCard['groupLabel']; ?>
      <h2 class="admin-card-group"><?= h($adminCard['groupLabel']) ?></h2>
      <div class="admin-card-list">
    <?php endif; ?>
      <a class="admin-card" href="<?= h(url($adminCard['path'])) ?>">
        <span class="admin-card-title"><?= h($adminCard['label']) ?></span>
        <span class="note"><?= h($adminCard['description']) ?></span>
        <span class="admin-card-status">
          <?php foreach ($adminCard['statusList'] as $cardStatus): ?>
            <span class="tag<?= $cardStatus['isAttention'] ? ' tag-open' : '' ?>"><?= h($cardStatus['text']) ?></span>
          <?php endforeach; ?>
        </span>
      </a>
  <?php endforeach; ?>
  <?php if ($previousCardGroupLabel !== null): ?></div><?php endif; ?>
</section>
