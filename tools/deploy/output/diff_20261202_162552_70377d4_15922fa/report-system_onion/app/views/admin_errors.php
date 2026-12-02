<?php
/** @var array|null $errorEvent お問い合わせ番号で開いた 1 件 */
/** @var array $eventList 一覧（新しい順。500 件まで） */
/** @var int $days 一覧の日数 */
/** @var bool $isMobile */
$kindLabels = ['exception' => '処理の誤り', 'fatal' => '止まった（時間切れ・メモリ不足など）'];
?>
<section class="card">
  <h1>エラーの記録</h1>
  <p class="note"><?= h_phrases('エラーの画面に出た「お問い合わせ番号」で、いつ・どの画面で・何が起きたかを調べます。報告の中身・パスワード・URL の ? のあと・関数に渡した値は残していません。' . ERROR_EVENT_KEEP_DAYS . ' 日で消えます。') ?></p>
  <form method="get" action="<?= h(url('/admin/errors.php')) ?>" class="filters">
    <label for="error_code">お問い合わせ番号</label>
    <input id="error_code" name="code" type="text" maxlength="11" autocapitalize="characters" spellcheck="false" placeholder="E-1201-4F7K" value="<?= h($errorEvent !== null ? (string) $errorEvent['inquiry_code'] : '') ?>">
    <button type="submit">開く</button>
  </form>
  <?php if ($errorEvent !== null): ?>
    <p><a href="<?= h(url('/admin/errors.php')) ?>">← 一覧</a></p>
    <ul class="list">
      <li><span>お問い合わせ番号</span><span><strong><?= h((string) $errorEvent['inquiry_code']) ?></strong></span></li>
      <li><span>日時</span><span><?= h(display_datetime((string) $errorEvent['created_at'])) ?></span></li>
      <li><span>種類</span><span><?= h($kindLabels[$errorEvent['kind']] ?? (string) $errorEvent['kind']) ?></span></li>
      <li><span>画面</span><span><?= h(trim($errorEvent['request_method'] . ' ' . $errorEvent['request_path'])) ?></span></li>
      <li><span>利用者</span><span><?= h($errorEvent['user_id'] === null ? '（ログインしていない）' : ((string) ($errorEvent['login_id'] ?? '#' . $errorEvent['user_id']))) ?></span></li>
      <li><span>エラーの種類</span><span><?= h((string) $errorEvent['error_class']) ?></span></li>
      <li><span>エラーの文</span><span><?= h((string) $errorEvent['error_message']) ?></span></li>
      <li><span>場所</span><span><?= h((string) $errorEvent['location']) ?></span></li>
      <li><span>PHP の版</span><span><?= h((string) $errorEvent['php_version']) ?></span></li>
    </ul>
    <?php if ((string) $errorEvent['trace_text'] !== ''): ?>
      <h2>呼び出しの経路</h2>
      <pre class="error-trace"><?= h((string) $errorEvent['trace_text']) ?></pre>
    <?php endif; ?>
  <?php else: ?>
    <div class="actions">
      <?php foreach ([1, 7, 30, ERROR_EVENT_KEEP_DAYS] as $dayOption): ?>
        <a class="button<?= $dayOption === $days ? ' primary' : '' ?>" href="<?= h(url('/admin/errors.php?days=' . $dayOption)) ?>">直近 <?= (int) $dayOption ?> 日</a>
      <?php endforeach; ?>
      <?php if (!$isMobile): ?><a class="button" href="<?= h(url('/admin/errors.php?days=' . $days . '&csv=1')) ?>">CSV</a><?php endif; ?>
    </div>
    <p><?= count($eventList) ?> 件<?= count($eventList) >= 500 ? '（新しい 500 件）' : '' ?></p>
    <?php if (!$eventList): ?><p>この期間のエラーはありません。</p><?php endif; ?>
    <ul class="list">
      <?php foreach ($eventList as $eventRow): ?>
        <li>
          <span><a href="<?= h(url('/admin/errors.php?code=' . rawurlencode((string) $eventRow['inquiry_code']))) ?>"><?= h((string) $eventRow['inquiry_code']) ?></a> <span class="note"><?= h(display_datetime((string) $eventRow['created_at'])) ?></span></span>
          <span><?= h((string) $eventRow['request_path']) ?>／<?= h((string) $eventRow['error_class']) ?>: <?= h(mb_strimwidth((string) $eventRow['error_message'], 0, 80, '…', 'UTF-8')) ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
