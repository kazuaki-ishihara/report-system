<?php
?>
<section class="card narrow">
  <h1><?= h(t('G02', 'title')) ?></h1>
  <p><?= h(t('G02', 'lead')) ?></p>
  <?= error_list_html($errors) ?>

  <form method="post" action="<?= h(url(PATH_SETUP)) ?>" class="form">
    <?= form_hidden(false) ?>
    <input type="hidden" name="action" value="<?= ACTION_CREATE ?>">
    <label for="login_id"><?= h(t('G02', 'login_id')) ?></label>
    <input id="login_id" name="login_id" type="text" value="<?= h($loginId) ?>" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" maxlength="<?= LOGIN_ID_MAX_LENGTH ?>" required>
    <label for="display_name"><?= h(t('G02', 'display_name')) ?></label>
    <input id="display_name" name="display_name" type="text" value="<?= h($displayName) ?>" maxlength="<?= DISPLAY_NAME_MAX_LENGTH ?>" required>
    <label for="password"><?= h(t('G02', 'password', ['min' => (int) cfg('password_min_length')])) ?></label>
    <div class="password-field">
      <input id="password" name="password" type="password" autocomplete="new-password" maxlength="<?= PASSWORD_INPUT_MAX_LENGTH ?>" required>
      <button type="button" class="toggle-password" data-target="password"><?= h(t('G00', 'show')) ?></button>
    </div>
    <label for="password_confirm"><?= h(t('G02', 'password_confirm')) ?></label>
    <input id="password_confirm" name="password_confirm" type="password" autocomplete="new-password" maxlength="<?= PASSWORD_INPUT_MAX_LENGTH ?>" required>
    <button type="submit" class="primary"><?= h(t('G02', 'submit')) ?></button>
  </form>
</section>
