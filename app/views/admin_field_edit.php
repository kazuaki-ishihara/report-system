<?php
$val = function (string $settingName, $default = '') use ($field, $post) {
    if ($post !== null) {
        return isset($post[$settingName]) && is_string($post[$settingName]) ? $post[$settingName] : $default;
    }
    return $field !== null && isset($field[$settingName]) ? (string) $field[$settingName] : $default;
};
$flag = function (string $settingName, bool $default) use ($field, $post): bool {
    if ($post !== null) {
        return ($post[$settingName] ?? '') === '1';
    }
    return $field !== null ? (int) $field[$settingName] === 1 : $default;
};
$type = $val('field_type', FIELD_TYPE_SINGLE_TEXT);
$maxLengthText = $post !== null ? (string) ($post['max_length'] ?? '') : (isset($settings['max_length']) ? (string) $settings['max_length'] : '');
?>
<section class="card">
  <h1><?= h($field === null ? t('G12', 'add_title') : t('G12', 'edit_title')) ?></h1>
  <p><a href="<?= h(url(PATH_ADMIN_FIELDS)) ?>"><?= h(t('G12', 'back_to_fields')) ?></a></p>
  <?php if ($used): ?>
    <p class="note"><?= h_phrases(t('G12', 'type_locked_note')) ?></p>
  <?php endif; ?>
  <?= error_list_html($errors) ?>

  <form method="post" action="<?= h(url(PATH_ADMIN_FIELD_EDIT . ($field === null ? '' : '?id=' . (int) $field['id']))) ?>" class="form" data-leave-warn="1">
    <?= form_hidden() ?>
    <label for="label"><?= h(t('G12', 'label')) ?></label>
    <input id="label" name="label" type="text" maxlength="<?= FIELD_LABEL_MAX_LENGTH ?>" value="<?= h($val('label')) ?>" required>

    <label for="code"><?= h(t('G12', 'code')) ?></label>
    <?php if ($field === null): ?>
      <input id="code" name="code" type="text" maxlength="<?= FIELD_CODE_MAX_LENGTH ?>" inputmode="email" autocapitalize="none" autocorrect="off" spellcheck="false" pattern="<?= h(HTML_PATTERN_FIELD_CODE) ?>" value="<?= h($val('code')) ?>" placeholder="<?= h(t('G12', 'code_placeholder')) ?>">
      <p class="note"><?= h_phrases(t('G12', 'code_note')) ?></p>
    <?php else: ?>
      <p><strong><?= h($field['code']) ?></strong><?= h(t('G12', 'code_locked')) ?></p>
    <?php endif; ?>

    <label><?= h(t('G12', 'field_type')) ?></label>
    <div class="choices">
      <?php foreach (array_keys(FIELD_TYPES) as $textType): ?>
        <label class="choice"><input type="radio" name="field_type" value="<?= h($textType) ?>" <?= $type === $textType ? 'checked' : '' ?>> <?= h(t('G00', FIELD_TYPES[$textType])) ?></label>
      <?php endforeach; ?>
    </div>

    <label for="max_length"><?= h(t('G12', 'max_length')) ?></label>
    <input id="max_length" name="max_length" type="number" min="<?= FIELD_MAX_LENGTH_MIN ?>" max="<?= FIELD_MAX_LENGTH_LIMIT ?>" value="<?= h($maxLengthText) ?>" placeholder="<?= h(t('G12', 'max_length_placeholder')) ?>">

    <label class="check"><input type="checkbox" name="carry_over" value="1" <?= $flag('carry_over', true) ? 'checked' : '' ?>> <?= h(t('G12', 'carry_over')) ?></label>

    <label for="confidentiality"><?= h(t('G12', 'confidentiality')) ?></label>
    <select id="confidentiality" name="confidentiality">
      <?php foreach (FIELD_CONF as $settingName => $lbl): ?>
        <option value="<?= h($settingName) ?>" <?= $val('confidentiality', FIELD_CONF_NORMAL) === $settingName ? 'selected' : '' ?>><?= h(t('G00', $lbl)) ?></option>
      <?php endforeach; ?>
    </select>

    <label for="help_text"><?= h(t('G12', 'help_text')) ?></label>
    <textarea id="help_text" name="help_text" maxlength="<?= FIELD_HELP_MAX_LENGTH ?>"><?= h($val('help_text')) ?></textarea>
    <label for="placeholder"><?= h(t('G12', 'placeholder')) ?></label>
    <input id="placeholder" name="placeholder" type="text" maxlength="<?= FIELD_PLACEHOLDER_MAX_LENGTH ?>" value="<?= h($val('placeholder')) ?>">

    <label class="check"><input type="checkbox" name="is_searchable" value="1" <?= $flag('is_searchable', true) ? 'checked' : '' ?>> <?= h(t('G12', 'searchable')) ?></label>

    <button type="submit" class="primary"><?= h(t('G00', 'save')) ?></button>
  </form>
</section>
