<?php
/** @var array $adminCheck 答えを待つ点検の依頼 */
/** @var array $adminUser 点検する管理のアカウント */
/** @var array{loginList: array, failedCount: int, operationList: string[], exportCount: int, totpAt: ?string, backupCodeCount: int, passwordChangedAt: ?string} $summary */
?>
<section class="card">
  <h1>管理のアカウントの点検</h1>
  <p><?= h_phrases(admin_check_request_text($adminCheck)) ?></p>
  <p class="note"><?= h_phrases('下のログインと操作が、あなたがしたものかを確かめてください。心当たりのないものが 1 つでもあれば「心当たりのないものがある」を押します。管理のアカウントを一時凍結し、ほかのシステム管理者と補佐（開発担当）に知らせます。') ?></p>
  <ul class="list">
    <li><span>管理のアカウント</span><span><?= h((string) $adminUser['login_id']) ?>（<?= h(system_role_label($adminUser)) ?>）</span></li>
    <li><span>点検する期間</span><span><?= h(display_datetime((string) $adminCheck['since_at'])) ?> から今まで</span></li>
    <li><span>2 段階認証</span><span><?= h($summary['totpAt'] === null ? '未設定' : '設定済み（' . display_datetime($summary['totpAt']) . '）') ?></span></li>
    <li><span>予備のコード</span><span><?= (int) $summary['backupCodeCount'] ?> 個</span></li>
    <li><span>パスワードの変更</span><span><?= h($summary['passwordChangedAt'] === null ? '—' : display_datetime($summary['passwordChangedAt'])) ?></span></li>
    <li><span>ログインの失敗</span><span><?= (int) $summary['failedCount'] ?> 回</span></li>
    <li><span>出力（CSV など）</span><span><?= (int) $summary['exportCount'] ?> 回</span></li>
  </ul>

  <h2>ログイン（<?= count($summary['loginList']) ?> 回）</h2>
  <?php if (!$summary['loginList']): ?><p>この期間のログインはありません。</p><?php endif; ?>
  <ul class="list">
    <?php foreach ($summary['loginList'] as $loginRow): ?>
      <li><span><?= h(display_datetime((string) $loginRow['created_at'])) ?></span><span><?= h((string) $loginRow['detail']) ?></span></li>
    <?php endforeach; ?>
  </ul>

  <h2>管理の操作（<?= count($summary['operationList']) ?> 件<?= count($summary['operationList']) >= 100 ? '。新しい 100 件' : '' ?>）</h2>
  <?php if (!$summary['operationList']): ?><p>この期間の管理の操作はありません。</p><?php endif; ?>
  <ul class="list">
    <?php foreach ($summary['operationList'] as $operationText): ?><li><?= h($operationText) ?></li><?php endforeach; ?>
  </ul>

  <div class="actions">
    <form method="post" action="<?= h(url('/account_check.php')) ?>" class="inline">
      <?= form_hidden() ?>
      <input type="hidden" name="check_id" value="<?= (int) $adminCheck['id'] ?>">
      <button type="submit" name="action" value="check_ok" class="primary">問題ありません</button>
    </form>
    <form method="post" action="<?= h(url('/account_check.php')) ?>" class="inline" data-confirm="<?= h(msg('管理のアカウントを一時凍結し、ほかのシステム管理者と補佐（開発担当）に知らせます。よろしいですか？')) ?>">
      <?= form_hidden() ?>
      <input type="hidden" name="check_id" value="<?= (int) $adminCheck['id'] ?>">
      <button type="submit" name="action" value="check_report">心当たりのないものがある（凍結する）</button>
    </form>
  </div>
</section>
