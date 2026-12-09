<?php
$reauthFields = function (string $idPrefix): string {
    return '<label for="' . h($idPrefix) . '_password">あなたのパスワード</label>'
        . '<input id="' . h($idPrefix) . '_password" name="operator_password" type="password" autocomplete="current-password" required>';
};
$eventLabels = ['migrate' => 'DB の形'];
?>
<section class="card">
  <h1><?= h($title) ?></h1>
  <p class="note"><?= h_phrases('メンテナンス中にだけ行えます。') ?></p>
  <?php foreach ($errorTextList as $errorText): ?><div class="flash flash-error" role="alert"><?= h_phrases($errorText) ?></div><?php endforeach; ?>
</section>

<?php if ($migrateLogLineList !== null): ?>
<section class="card" id="migrate-result">
  <h2>DB の形を新しくしました</h2>
  <?php if (!$migrateLogLineList): ?><p>変える所はありませんでした（もう新しい形です）。</p><?php endif; ?>
  <ul><?php foreach ($migrateLogLineList as $logLine): ?><li><?= h((string) $logLine) ?></li><?php endforeach; ?></ul>
</section>
<?php endif; ?>

<section class="card">
  <h2>DB の形を新しくする</h2>
  <p class="note"><?= h_phrases('版を上げたあとに押します。') ?></p>
  <form method="post" action="<?= h(url($selfPath)) ?>#migrate-result" class="form">
    <?= form_hidden() ?><?= $reauthFields('migrate') ?>
    <button type="submit" name="action" value="migrate"<?= $isMaintenance ? '' : ' disabled' ?>>DB の形を新しくする</button>
  </form>
</section>

<section class="card db-maint-reference" id="reference">
  <h2>DB の参考情報</h2>
  <p class="note"><?= h_phrases('DB の大きさと、表ごとの行数です。') ?></p>
  <ul class="list compact">
    <li><span>DB のファイル</span><span><?= h(byte_size_text($referenceInfo['fileBytes'])) ?>（書き込みの途中のファイル -wal: <?= h(byte_size_text($referenceInfo['walBytes'])) ?>）</span></li>
    <li><span>SQLite の版</span><span><?= h($referenceInfo['sqliteVersion']) ?></span></li>
    <li><span>ページ</span><span><?= (int) $referenceInfo['pageSize'] ?> バイト × <?= (int) $referenceInfo['pageCount'] ?> ページ（空き <?= (int) $referenceInfo['freePageCount'] ?> ページ）</span></li>
    <li><span>ジャーナルの方式</span><span><?= h($referenceInfo['journalMode']) ?></span></li>
    <li><span>表の数・行の合計</span><span><?= count($referenceInfo['tableList']) ?> 表・<?= number_format($referenceInfo['totalRowCount']) ?> 行</span></li>
  </ul>
  <table class="table compact db-maint-tables">
    <thead><tr><th>表</th><th>表の名前</th><th>行数</th><th>列の数</th></tr></thead>
    <tbody>
      <?php foreach ($referenceInfo['tableList'] as $tableInfo): ?>
        <tr><td><?= h($tableInfo['label']) ?></td><td><code><?= h($tableInfo['name']) ?></code></td><td><?= number_format($tableInfo['rowCount']) ?></td><td><?= (int) $tableInfo['columnCount'] ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="card">
  <h2>直近 7 日の保守の記録</h2>
  <?php if (!$eventList): ?><p>ありません。</p><?php endif; ?>
  <ul class="list">
    <?php foreach ($eventList as $eventRow): ?>
      <li><span><?= h(display_datetime((string) $eventRow['created_at'])) ?> <?= h($eventLabels[$eventRow['kind']] ?? (string) $eventRow['kind']) ?>（<?= h((string) ($eventRow['display_name'] ?? '')) ?>）</span><span><?= h((string) $eventRow['detail']) ?></span></li>
    <?php endforeach; ?>
  </ul>
</section>
