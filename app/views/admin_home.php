<?php
?>
<section class="card wide">
  <h1>管理のトップ</h1>
  <?php if ($canManageSystem): ?>
  <section class="maintenance-box" aria-label="メンテナンス">
    <h2>メンテナンス</h2>
    <?php foreach ($maintenanceErrorTextList as $maintenanceErrorText): ?><div class="flash flash-error" role="alert"><?= h_lines($maintenanceErrorText) ?></div><?php endforeach; ?>
    <?php if ($maintenanceState === null && $maintenancePendingState !== null): ?>
      <p class="maintenance-pending"><span class="tag tag-open">メンテナンスの予告中</span> <?= h(display_datetime($maintenancePendingState['starts_at'])) ?> からメンテナンス中（<?= h(display_datetime($maintenancePendingState['until'])) ?> まで）。それまでの間に、報告を書いている人の入力を下書きに保存させています。</p>
      <form method="post" action="<?= h(url('/admin/index.php')) ?>" class="inline" data-confirm="<?= h(msg('メンテナンスを取りやめます。よろしいですか？')) ?>">
        <?= form_hidden() ?>
        <button type="submit" name="action" value="maintenance_end">メンテナンスを取りやめる</button>
      </form>
    <?php elseif ($maintenanceState !== null): ?>
      <p><span class="tag tag-open">メンテナンス中</span> <?= h(display_datetime($maintenanceState['until'])) ?> まで<?= $maintenanceState['message'] !== '' ? '（' . h($maintenanceState['message']) . '）' : '' ?></p>
      <form method="post" action="<?= h(url('/admin/index.php')) ?>" class="inline" data-confirm="<?= h(msg('メンテナンスを終えて、全員が保存などの操作をできるようにします。よろしいですか？')) ?>">
        <?= form_hidden() ?>
        <button type="submit" name="action" value="maintenance_end" class="primary">メンテナンスを終える</button>
      </form>
    <?php else: ?>
      <form method="post" action="<?= h(url('/admin/index.php')) ?>" class="filters maintenance-form" data-confirm="<?= h(msg('課長以外の人は、終わるまで保存などの操作ができません。')
          . ($maintenanceGraceMinutes > 0
            ? msg('{minutes} 分後にメンテナンス中になります。よろしいですか？', ['minutes' => $maintenanceGraceMinutes])
            : msg('それでもメンテナンス中にしますか？'))) ?>">
        <?= form_hidden() ?>
        <label for="maintenance_until">終わる日時</label>
        <input id="maintenance_until" name="until" type="datetime-local" value="<?= h(date('Y-m-d\TH:i', time() + 3600)) ?>" required>
        <input name="message" type="text" maxlength="<?= MAINTENANCE_MESSAGE_MAX_LENGTH ?>" placeholder="一言（例: 新しい版に入れ替えています）" aria-label="一言">
        <button type="submit" name="action" value="maintenance_start">メンテナンス中にする</button>
      </form>
      <p class="note"><?= h_phrases('終わる日時を過ぎると自動で終わります。') ?></p>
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
