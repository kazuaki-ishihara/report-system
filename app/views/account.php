<?php
$full = (int) $user['must_change_password'] !== 1;
?>
<section class="card">
  <h1>アカウント設定</h1>
  <?php foreach ($errors as $e): ?>
    <div class="flash flash-error" role="alert"><?= h_lines($e) ?></div>
  <?php endforeach; ?>

    <h2>パスワードの変更</h2>
    <p class="note password-changed-at">パスワードを最後に変えた日: <?= h($user['password_changed_at'] === null ? '記録なし' : display_datetime((string) $user['password_changed_at'])) ?></p>
    <?php if ((int) $user['must_change_password'] === 1): ?>
      <p><?= h_phrases('仮のパスワードでログインしています。新しいパスワードを決めてください。') ?></p>
    <?php endif; ?>
    <form method="post" action="<?= h(url('/account.php')) ?>" class="form">
      <?= form_hidden(false) ?>
      <input type="hidden" name="action" value="password_change">
      <?php if ((int) $user['must_change_password'] !== 1): ?>
        <label for="current_password_p">今のパスワード</label>
        <input id="current_password_p" name="current_password" type="password" autocomplete="current-password" required>
      <?php endif; ?>
      <label for="new_password">新しいパスワード（<?= (int) cfg('password_min_length') ?> 文字以上）</label>
      <div class="password-field">
        <input id="new_password" name="new_password" type="password" autocomplete="new-password" maxlength="200" required>
        <button type="button" class="toggle-password" data-target="new_password">表示</button>
      </div>
      <label for="new_password_confirm">新しいパスワード（確認）</label>
      <input id="new_password_confirm" name="new_password_confirm" type="password" autocomplete="new-password" maxlength="200" required>
      <button type="submit" class="primary">変更する</button>
    </form>

</section>
