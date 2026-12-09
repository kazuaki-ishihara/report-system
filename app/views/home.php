<?php
$editUrl = url('/reports/edit.php?period=' . rawurlencode($period));
?>
<p class="greeting"><?= h($user['display_name'] !== '' ? $user['display_name'] : $user['login_id']) ?> さん</p>
<section class="card role-summary">
  <h2>あなたの役割と権限</h2>
  <p><?php foreach ($roleLabelList as $roleLabel): ?><span class="tag"><?= h($roleLabel) ?></span><?php endforeach; ?></p>
  <?php if ($roleDutyTextList): ?><p>担当: <?= h_phrases(implode('、', $roleDutyTextList)) ?></p><?php endif; ?>
  <?php if ($rolePermissionList): ?>
  <details>
    <summary>できること</summary>
    <ul class="role-permission-list">
      <?php foreach ($rolePermissionList as $rolePermission): ?><li><?= h_phrases($rolePermission) ?></li><?php endforeach; ?>
    </ul>
  </details>
  <?php endif; ?>
</section>

<?php if ($user['department_id'] === null): ?>
  <div class="flash flash-error"><?= h_phrases(msg('所属の課が設定されていません。課長に連絡してください。')) ?></div>
<?php else: ?>
<section class="card">
  <h2><?= h(period_label($period)) ?>の報告</h2>
  <p>状態: <?= report_status_tag_html($mine['status'] ?? null) ?></p>
  <?php if ($closeDate !== null): ?>
    <p class="<?= $closeSoon ? 'warn' : '' ?>">締め日: <?= h(display_date($closeDate)) ?></p>
  <?php endif; ?>
  <?php if ($mine === null): ?>
    <a class="button primary big" href="<?= h($editUrl) ?>"><?= h(period_label($period)) ?>の報告を作る</a>
  <?php elseif ($mine['status'] === 'draft'): ?>
    <a class="button primary big" href="<?= h($editUrl) ?>">続きを書く</a>
  <?php else: ?>
    <a class="button big" href="<?= h(url('/reports/view.php?id=' . (int) $mine['id'])) ?>">報告を見る</a>
  <?php endif; ?>
  <?php if ($prev === null || $prev['status'] === 'draft'): ?>
    <p class="note"><?= h(period_label($prevPeriod)) ?>の報告がまだです。
      <a href="<?= h(url('/reports/edit.php?period=' . rawurlencode($prevPeriod))) ?>">作る</a></p>
  <?php endif; ?>
  <?php if ($currentPeriod !== $period): ?>
    <div class="current-period-entry">
      <h3><?= h(period_label($currentPeriod)) ?>の報告</h3>
      <p>状態: <?= report_status_tag_html($currentMine['status'] ?? null) ?></p>
      <?php if ($currentMine === null): ?>
        <a class="button" href="<?= h(url('/reports/edit.php?period=' . rawurlencode($currentPeriod))) ?>"><?= h(period_label($currentPeriod)) ?>の報告を作る</a>
      <?php elseif ($currentMine['status'] === 'draft'): ?>
        <a class="button" href="<?= h(url('/reports/edit.php?period=' . rawurlencode($currentPeriod))) ?>"><?= h(period_label($currentPeriod)) ?>の報告の続きを書く</a>
      <?php else: ?>
        <a class="button" href="<?= h(url('/reports/view.php?id=' . (int) $currentMine['id'])) ?>"><?= h(period_label($currentPeriod)) ?>の報告を見る</a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($openComments): ?>
<section class="card">
  <h2>回答待ちのコメント <?= count($openComments) ?>件</h2>
  <ul class="list">
    <?php foreach (array_slice($openComments, 0, 5) as $c): ?>
      <li><a href="<?= h(url('/reports/view.php?id=' . (int) $c['report_id'] . '#comment-' . (int) $c['id'])) ?>">
        <?= h($c['field_label']) ?>（<?= h($c['author']) ?>さん）</a></li>
    <?php endforeach; ?>
  </ul>
  <a class="button" href="<?= h(url('/reports/comments.php?tab=received&status=open')) ?>">コメントの一覧</a>
</section>
<?php endif; ?>

<?php foreach ($reviewSections as $r): ?>
<section class="card reviewer">
  <h2><?= h($r['dept']['name']) ?> <?= h(period_label($period)) ?>（確認）</h2>
  <p><?php if ($r['doesCheck']): ?>未チェック <strong><?= (int) $r['unchecked'] ?></strong>件 ／ <?php endif; ?>回答あり <strong><?= (int) $r['answered'] ?></strong>件
    <?php if ($r['notSubmitted'] !== null): ?> ／ 未提出 <strong><?= (int) $r['notSubmitted'] ?></strong>人<?php endif; ?></p>
  <?php if (!$r['doesCheck']): ?><p class="note"><?= h_phrases('この課では、報告のチェックをしません。') ?></p><?php endif; ?>
  <?php if ($r['unchecked'] > 0): ?>
    <a class="button primary" href="<?= h(url('/status/index.php?period=' . rawurlencode($period) . '&filter=unchecked&go=1')) ?>">未チェックを順に見る</a>
  <?php endif; ?>
  <a class="button" href="<?= h(url('/status/index.php?period=' . rawurlencode($period))) ?>">提出状況</a>
  <?php if ($r['answered'] > 0): ?>
    <a class="button" href="<?= h(url('/reports/comments.php?tab=sent&status=answered')) ?>">回答ありのコメント</a>
  <?php endif; ?>
</section>
<?php endforeach; ?>

<?php if ($mine !== null && $mine['status'] !== 'draft' && !$openComments && !$reviewSections): ?>
  <p class="note">いま対応が必要なものはありません。</p>
<?php endif; ?>

<section class="card wide menu-card-section" aria-label="画面の入口">
  <h2>画面の入口</h2>
  <div class="menu-card-list">
    <?php foreach (menu_cards($user) as $menuCard): ?>
      <details class="menu-card" open>
        <summary><h3><?= h($menuCard['label']) ?></h3></summary>
        <?php if ($menuCard['description'] !== ''): ?><p class="note"><?= h_phrases($menuCard['description']) ?></p><?php endif; ?>
        <?php foreach ($menuCard['sectionList'] as $menuSection): ?>
          <?php if ($menuSection['label'] !== ''): ?><p class="menu-card-subgroup"><?= h($menuSection['label']) ?></p><?php endif; ?>
          <ul class="menu-card-links">
            <?php foreach ($menuSection['itemList'] as $menuLink): ?>
              <li><a href="<?= h(url($menuLink['path'])) ?>"><?= h($menuLink['label']) ?></a></li>
            <?php endforeach; ?>
          </ul>
        <?php endforeach; ?>
      </details>
    <?php endforeach; ?>
  </div>
</section>
