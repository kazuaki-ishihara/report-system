<?php
$full = (int) $user['must_change_password'] !== 1;
?>
<section class="card">
  <?php if ($full): ?>
    <p><a href="<?= h(url(PATH_INDEX)) ?>"><?= h(t('G00', 'back_home_arrow')) ?></a></p>
  <?php endif; ?>
  <h1><?= h(t('G16', 'title')) ?></h1>
  <?= error_list_html($errors) ?>

    <h2><?= h(t('G16', 'password_change')) ?></h2>
    <p class="note password-changed-at"><?= h(t('G16', 'password_changed_at')) ?> <?= h($user['password_changed_at'] === null ? t('G16', 'no_record') : display_datetime((string) $user['password_changed_at'])) ?></p>
    <?php if ((int) $user['must_change_password'] === 1): ?>
      <p><?= h_phrases(t('G16', 'temp_password_notice')) ?></p>
    <?php endif; ?>
    <form method="post" action="<?= h(url(PATH_ACCOUNT)) ?>" class="form">
      <?= form_hidden(false) ?>
      <input type="hidden" name="action" value="<?= ACTION_PASSWORD_CHANGE ?>">
      <?php if ((int) $user['must_change_password'] !== 1): ?>
        <label for="current_password_p"><?= h(t('G16', 'current_password')) ?></label>
        <input id="current_password_p" name="current_password" type="password" autocomplete="current-password" required>
      <?php endif; ?>
      <label for="new_password"><?= h(t('G16', 'new_password', ['min' => (int) cfg('password_min_length')])) ?></label>
      <div class="password-field">
        <input id="new_password" name="new_password" type="password" autocomplete="new-password" maxlength="<?= PASSWORD_INPUT_MAX_LENGTH ?>" required>
        <button type="button" class="toggle-password" data-target="new_password"><?= h(t('G00', 'show')) ?></button>
      </div>
      <label for="new_password_confirm"><?= h(t('G16', 'new_password_confirm')) ?></label>
      <input id="new_password_confirm" name="new_password_confirm" type="password" autocomplete="new-password" maxlength="<?= PASSWORD_INPUT_MAX_LENGTH ?>" required>
      <button type="submit" class="primary"><?= h(t('G16', 'change_button')) ?></button>
    </form>

</section>
