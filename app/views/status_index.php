<?php
$filters = ['all' => 'すべて', 'unchecked' => '自分が未チェック', 'not_submitted' => '未提出', 'open_comments' => '回答待ちあり'];
$myLabels = ['unchecked' => '未チェック', 'updated' => '更新あり', 'checked' => '✓'];
?>
<section class="card">
  <p><a href="<?= h(url('/index.php')) ?>">← ホーム</a></p>
  <h1>提出状況</h1>
  <form method="get" action="<?= h(url('/status/index.php')) ?>" class="filters">
    <input type="month" name="period" value="<?= h($period) ?>" min="<?= h(report_oldest_kept_period()) ?>" max="<?= h(date('Y-m')) ?>" aria-label="対象月">
    <select name="filter" aria-label="絞り込み">
      <?php foreach ($filters as $k => $l): ?><option value="<?= h($k) ?>" <?= $filter === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?>
    </select>
    <button type="submit">表示</button>
  </form>
  <div class="status-progress">
    <p>提出 <strong><?= (int) $stats['submitted'] ?>/<?= (int) $stats['members'] ?></strong> ／ 確認完了 <strong><?= (int) $stats['confirmed'] ?></strong> ／ 自分が未チェック <strong><?= (int) $stats['unchecked'] ?></strong></p>
    <label class="progress-label"><span class="progress-name">提出</span><progress class="progress-submitted" max="<?= max(1, (int) $stats['members']) ?>" value="<?= (int) $stats['submitted'] ?>"><?= (int) $stats['submitted'] ?>/<?= (int) $stats['members'] ?></progress></label>
    <label class="progress-label"><span class="progress-name">確認完了</span><progress class="progress-confirmed" max="<?= max(1, (int) $stats['members']) ?>" value="<?= (int) $stats['confirmed'] ?>"><?= (int) $stats['confirmed'] ?>/<?= (int) $stats['members'] ?></progress></label>
  </div>
  <?php if ($firstUnchecked !== null): ?>
    <a class="button primary" href="<?= h(url('/reports/view.php?id=' . $firstUnchecked . '&seq=1')) ?>">未チェックを順に見る</a>
  <?php endif; ?>
  <a class="button" href="<?= h(url('/status/compare.php?period=' . rawurlencode($period))) ?>">横並び</a>

  <?php if (!$list): ?>
    <p class="note">該当する人はいません。</p>
  <?php else: ?>
  <ul class="list">
    <?php foreach ($list as $r): $submitted = in_array($r['status'], ['submitted', 'confirmed'], true); ?>
      <li>
        <span><?php if ($r['can_view']): ?><a href="<?= h(url('/reports/view.php?id=' . (int) $r['report_id'])) ?>"><?= h($r['display_name']) ?></a><?php else: ?><?= h($r['display_name']) ?><?php endif; ?></span>
        <span>
          <?= report_status_tag_html($r['status']) ?>
          <?php if ($submitted): ?><span class="note">✓<?= (int) $r['checked'] ?>/<?= (int) $r['reviewers'] ?></span><?php endif; ?>
          <?php if ($r['my_state'] !== '' && $r['my_state'] !== 'checked'): ?><span class="tag tag-open"><?= h($myLabels[$r['my_state']]) ?></span><?php endif; ?>
          <?php if ((int) $r['open_count'] > 0): ?><span class="tag tag-open">回答待ち <?= (int) $r['open_count'] ?></span><?php endif; ?>
          <?php if ((int) $r['unchanged'] === 1): ?><span class="tag">変更なし</span><?php endif; ?>
        </span>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
