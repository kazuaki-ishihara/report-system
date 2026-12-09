<?php
$val = function (string $k, $default = '') use ($field, $post) {
    if ($post !== null) {
        return isset($post[$k]) && is_string($post[$k]) ? $post[$k] : $default;
    }
    return $field !== null && isset($field[$k]) ? (string) $field[$k] : $default;
};
$flag = function (string $k, bool $default) use ($field, $post): bool {
    if ($post !== null) {
        return ($post[$k] ?? '') === '1';
    }
    return $field !== null ? (int) $field[$k] === 1 : $default;
};
$type = $val('field_type', 'single_text');
$maxLengthText = $post !== null ? (string) ($post['max_length'] ?? '') : (isset($settings['max_length']) ? (string) $settings['max_length'] : '');
?>
<section class="card">
  <h1><?= $field === null ? '項目の追加' : '項目の編集' ?></h1>
  <p><a href="<?= h(url('/admin/fields.php')) ?>">← 項目マスタ</a></p>
  <?php if ($used): ?>
    <p class="note"><?= h_phrases('入力済みのデータがあるため、1 行から複数行にだけ変えられます。') ?></p>
  <?php endif; ?>
  <?php foreach ($errors as $e): ?>
    <div class="flash flash-error" role="alert"><?= h_lines($e) ?></div>
  <?php endforeach; ?>

  <form method="post" action="<?= h(url('/admin/field_edit.php' . ($field === null ? '' : '?id=' . (int) $field['id']))) ?>" class="form" data-leave-warn="1">
    <?= form_hidden() ?>
    <label for="label">表示名</label>
    <input id="label" name="label" type="text" maxlength="60" value="<?= h($val('label')) ?>" required>

    <label for="code">コード</label>
    <?php if ($field === null): ?>
      <input id="code" name="code" type="text" maxlength="40" inputmode="email" autocapitalize="none" autocorrect="off" spellcheck="false" pattern="[a-z][a-z0-9_]{2,39}" value="<?= h($val('code')) ?>" placeholder="空欄なら自動（item_番号）">
      <p class="note"><?= h_phrases('空欄なら自動で付けます。作成後は変更できません。') ?></p>
    <?php else: ?>
      <p><strong><?= h($field['code']) ?></strong>（変更できません）</p>
    <?php endif; ?>

    <label>入力欄の種類</label>
    <div class="choices">
      <?php foreach (array_keys(FIELD_TYPES) as $textType): ?>
        <label class="choice"><input type="radio" name="field_type" value="<?= h($textType) ?>" <?= $type === $textType ? 'checked' : '' ?>> <?= h(FIELD_TYPES[$textType]) ?></label>
      <?php endforeach; ?>
    </div>

    <label for="max_length">最大文字数</label>
    <input id="max_length" name="max_length" type="number" min="1" max="10000" value="<?= h($maxLengthText) ?>" placeholder="1 行は 200、複数行は 2000">

    <label class="check"><input type="checkbox" name="carry_over" value="1" <?= $flag('carry_over', true) ? 'checked' : '' ?>> 前月から引き継ぐ</label>

    <label for="confidentiality">機密区分</label>
    <select id="confidentiality" name="confidentiality">
      <?php foreach (FIELD_CONF as $k => $lbl): ?>
        <option value="<?= h($k) ?>" <?= $val('confidentiality', 'normal') === $k ? 'selected' : '' ?>><?= h($lbl) ?></option>
      <?php endforeach; ?>
    </select>

    <label for="help_text">説明文</label>
    <textarea id="help_text" name="help_text" maxlength="300"><?= h($val('help_text')) ?></textarea>
    <label for="placeholder">入力例</label>
    <input id="placeholder" name="placeholder" type="text" maxlength="100" value="<?= h($val('placeholder')) ?>">

    <label class="check"><input type="checkbox" name="is_searchable" value="1" <?= $flag('is_searchable', true) ? 'checked' : '' ?>> 検索の対象にする</label>

    <button type="submit" class="primary">保存</button>
  </form>
</section>
