<?php /** @var string $message */ ?>
<?php /** @var bool $canSendRequest 要望・依頼を出せる人か */ ?>
<?php /** @var string|null $inquiryCode お問い合わせ番号（処理の誤りのときだけ。K-079 の第 1 段） */ ?>
<section class="card">
  <h1>エラー</h1>
  <p><?= h_phrases($message) ?></p>
  <?php if (($inquiryCode ?? null) !== null): ?>
    <p class="inquiry-code">お問い合わせ番号: <strong><?= h($inquiryCode) ?></strong></p>
    <p class="note"><?= h_phrases(msg('同じことが続くときは、この番号を書いて「要望・依頼」から知らせてください（要望・依頼を出せない人は、番号を課長に伝えてください）。番号から、いつ・どの画面で起きたかを調べられます。')) ?></p>
    <?php if (!empty($canSendRequest)): ?><p><a href="<?= h(url('/requests/index.php?inquiry=' . rawurlencode((string) $inquiryCode))) ?>">要望・依頼で知らせる</a></p><?php endif; ?>
  <?php endif; ?>
  <p><a href="<?= h(url('/index.php')) ?>">ホームへ戻る</a></p>
</section>
