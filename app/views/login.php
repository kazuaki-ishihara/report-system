<?php
?>
<section class="card narrow">
  <h1>ログイン</h1>
  <?php if (maintenance_login_text() !== ''): ?><div class="flash flash-warning" role="status" id="maintenance-login-notice"><?= h_lines(maintenance_login_text()) ?></div><?php endif; ?>
  <?php foreach ($errors as $e): ?>
    <div class="flash flash-error" role="alert"><?= h_lines($e) ?></div>
  <?php endforeach; ?>

  <form method="post" action="<?= h(url('/login.php')) ?>" class="form">
    <?= form_hidden(false) ?>
    <input type="hidden" name="action" value="password">
    <input type="hidden" name="next" value="<?= h($next) ?>">
    <label for="login_id">ログイン ID</label>
    <input id="login_id" name="login_id" type="text" value="<?= h($loginId) ?>" autocomplete="username" inputmode="email" autocapitalize="none" autocorrect="off" spellcheck="false" maxlength="32" required>
    <label for="password">パスワード</label>
    <div class="password-field">
      <input id="password" name="password" type="password" autocomplete="current-password" maxlength="200" required>
      <button type="button" class="toggle-password" data-target="password">表示</button>
    </div>
    <button type="submit" class="primary">ログイン</button>
  </form>
  <p class="note"><?= h_phrases(msg('パスワードを忘れたときは、課長に連絡してください。')) ?></p>
</section>
