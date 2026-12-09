<?php
?>
<section class="card">
  <h1>出力</h1>
  <?php if ($mobile): ?>
    <div class="flash flash-error"><?= h_phrases('出力は PC から行ってください（スマートフォンにファイルを残さないため）。') ?></div>
  <?php else: ?>
  <p class="warn"><?= h_phrases('出力したファイルは社外秘です。') ?></p>
  <form method="post" action="<?= h(url('/export/index.php')) ?>" class="form" target="_blank">
    <?= form_hidden(false) ?>
    <fieldset class="sub">
      <legend>月次報告</legend>
      <label for="from">対象月（開始〜終了。当月と過去 3 か月）</label>
      <div class="filters"><input id="from" type="month" name="from" value="<?= h($period) ?>" min="<?= h(report_oldest_kept_period()) ?>" max="<?= h(date('Y-m')) ?>"> 〜 <input type="month" name="to" value="<?= h($period) ?>" min="<?= h(report_oldest_kept_period()) ?>" max="<?= h(date('Y-m')) ?>" aria-label="終了"></div>
    </fieldset>
    <label>形式</label>
    <div class="choices">
      <label class="choice"><input type="radio" name="format" value="print" checked> 印刷用画面</label>
      <label class="choice"><input type="radio" name="format" value="xlsx"> Excel 形式（.xlsx）</label>
      <label class="choice"><input type="radio" name="format" value="csv"> CSV</label>
    </div>
    <button type="submit" class="primary">出力する</button>
  </form>
  <?php endif; ?>
</section>
