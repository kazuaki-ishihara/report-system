<?php
?>
<section class="card narrow">
  <h1><?= h(t('G01', 'title')) ?></h1>
  <?php if (maintenance_login_text() !== ''): ?><div class="flash flash-warning" role="status" id="maintenance-login-notice"><?= h_lines(maintenance_login_text()) ?></div><?php endif; ?>
  <?= error_list_html($errors) ?>

  <form method="post" action="<?= h(url(PATH_LOGIN)) ?>" class="form">
    <?= form_hidden(false) ?>
    <input type="hidden" name="action" value="<?= ACTION_PASSWORD ?>">
    <input type="hidden" name="next" value="<?= h($next) ?>">
    <label for="login_id"><?= h(t('G01', 'login_id')) ?></label>
    <input id="login_id" name="login_id" type="text" value="<?= h($loginId) ?>" autocomplete="username" inputmode="email" autocapitalize="none" autocorrect="off" spellcheck="false" maxlength="<?= LOGIN_ID_MAX_LENGTH ?>" required>
    <label for="password"><?= h(t('G01', 'password')) ?></label>
    <div class="password-field">
      <input id="password" name="password" type="password" autocomplete="current-password" maxlength="<?= PASSWORD_INPUT_MAX_LENGTH ?>" required>
      <button type="button" class="toggle-password" data-target="password"><?= h(t('G00', 'show')) ?></button>
    </div>
    <button type="submit" class="primary"><?= h(t('G01', 'submit')) ?></button>
  </form>
  <p class="note"><?= h_phrases(msg('info.forgot_password')) ?></p>
</section>
