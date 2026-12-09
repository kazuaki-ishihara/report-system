<?php
?>
<section class="card wide">
  <p><a href="<?= h(url('/status/index.php?period=' . rawurlencode($period))) ?>">← 提出状況</a></p>
  <h1>横並び</h1>
  <form method="get" action="<?= h(url('/status/compare.php')) ?>" class="filters">
    <input type="month" name="period" value="<?= h($period) ?>" min="<?= h(report_oldest_kept_period()) ?>" max="<?= h(date('Y-m')) ?>" aria-label="対象月">
    <button type="submit">表示</button>
    <?php if (!is_mobile_request()): ?><a class="button" href="<?= h(url('/export/index.php?period=' . rawurlencode($period))) ?>">出力へ</a><?php endif; ?>
  </form>

  <?php if (!$data['rows']): ?>
    <p class="note">提出済みの報告がありません。</p>
  <?php else: ?>
    <div class="table-input">
    <table class="table compare">
      <thead><tr><th><span class="compare-head-badges"></span><span class="compare-head-label">氏名</span></th>
        <?php foreach ($data['columns'] as $f): ?><th><span class="compare-head-badges"><?= form_badges($f) ?></span><span class="compare-head-label"><?= h($f['label']) ?></span></th><?php endforeach; ?>
      </tr></thead>
      <tbody>
      <?php foreach ($data['rows'] as $r): ?>
        <tr>
          <td><a href="<?= h(url('/reports/view.php?id=' . (int) $r['report_id'])) ?>"><?= h($r['name']) ?></a></td>
          <?php foreach ($data['columns'] as $f):
              $key = (int) $r['report_id'] . ':' . (int) $f['id']; ?>
            <td><?php if (isset($hasFree[$key])): ?><button type="button" class="small open-cell" data-cell="<?= h($key) ?>">開く</button><span class="cell-text"></span><?php endif; ?></td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <p class="note"><?= h_phrases('値は「開く」を押すと出ます。') ?></p>
  <?php endif; ?>
</section>
