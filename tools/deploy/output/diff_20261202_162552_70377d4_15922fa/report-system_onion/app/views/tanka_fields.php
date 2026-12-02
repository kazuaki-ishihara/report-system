<?php
/** @var string $scopeLabel 共通・課の名前 */
/** @var string $scopePath */
/** @var bool $isCommon */
/** @var array<int, array<string, mixed>> $fieldList その区分の項目（無効も含む） */
/** @var string[] $errorTextList */
/** @var array<string, mixed>|null $typedSetting 誤りで戻したときの入力 */
/** @var int $editingFieldId 誤りで戻した項目（足すときは 0） */
// 項目の設定の欄（足す・直すで同じ）。様式の欄（はじめからある欄）は種類を変えられない
$settingFields = function (string $idPrefix, array $setting, bool $isTemplateField): string {
    $html = '<label for="' . h($idPrefix) . '_label">表示名</label><input id="' . h($idPrefix) . '_label" name="label" type="text" maxlength="60" value="' . h((string) $setting['label']) . '">';
    if ($isTemplateField) {
        $html .= '<p class="note">種類: ' . h(TANKA_FIELD_TYPES[$setting['field_type']] ?? (string) $setting['field_type']) . '（はじめからある欄は変えられません）</p>';
    } else {
        $html .= '<label for="' . h($idPrefix) . '_type">種類</label><select id="' . h($idPrefix) . '_type" name="field_type">';
        foreach (TANKA_FIELD_TYPES as $typeCode => $typeLabel) {
            $html .= '<option value="' . h($typeCode) . '"' . ($typeCode === (string) $setting['field_type'] ? ' selected' : '') . '>' . h($typeLabel) . '</option>';
        }
        $html .= '</select>';
    }
    foreach (['is_input' => '入力する（しないなら画面に出さず、保存のときに値を消す）', 'is_required' => '必須（提出のときだけ見る）', 'is_carry' => '前回から写せる'] as $flagName => $flagLabel) {
        $html .= '<label class="check"><input type="checkbox" name="' . $flagName . '" value="1"' . ((int) $setting[$flagName] === 1 ? ' checked' : '') . '> ' . h($flagLabel) . '</label>';
    }
    $html .= '<label for="' . h($idPrefix) . '_placeholder">例（入力の欄に薄く出す）</label><input id="' . h($idPrefix) . '_placeholder" name="placeholder" type="text" maxlength="100" value="' . h((string) $setting['placeholder']) . '">';
    $html .= '<label for="' . h($idPrefix) . '_help">説明（欄の下に出す）</label><input id="' . h($idPrefix) . '_help" name="help_text" type="text" maxlength="200" value="' . h((string) $setting['help_text']) . '">';
    $html .= '<label for="' . h($idPrefix) . '_max">長さの上限（文の欄。1〜2000）</label><input id="' . h($idPrefix) . '_max" name="max_length" type="text" inputmode="numeric" maxlength="4" value="' . h((string) ($setting['max_length'] ?: TANKA_DEFAULT_MAX_LENGTH)) . '">';
    return $html;
};
$newSetting = $typedSetting !== null && $editingFieldId === 0 ? $typedSetting
    : ['label' => '', 'field_type' => 'text', 'is_input' => 1, 'is_required' => 0, 'is_carry' => 0, 'placeholder' => '', 'help_text' => '', 'max_length' => TANKA_DEFAULT_MAX_LENGTH];
?>
<section class="card">
  <p><a href="<?= h(url('/reflection/index.php')) ?>">← 業務の振り返り</a></p>
  <h1>業務の振り返りの項目（<?= h($scopeLabel) ?>）</h1>
  <p class="note"><?= h_phrases($isCommon
      ? msg('全員の振り返りに出る共通項目です。はじめからある欄は消せませんが、「入力する／しない」「必須」は変えられます。足した項目は、課長が受け取る Excel の様式の下の「追加の項目」に入ります。')
      : msg('この課の人の振り返りだけに出る項目です。共通項目のあとに出ます。課長が受け取る Excel では、様式の下の「追加の項目」に入ります。')) ?></p>
  <?php foreach ($errorTextList as $errorText): ?><div class="flash flash-error" role="alert"><?= h_lines($errorText) ?></div><?php endforeach; ?>
  <?php if (!$fieldList): ?><p class="note"><?= h_phrases(msg('項目はまだありません。')) ?></p><?php endif; ?>
  <?php foreach ($fieldList as $field): $isTemplateField = (string) $field['template_cell'] !== ''; ?>
    <details class="reflection-field-setting"<?= $editingFieldId === (int) $field['id'] ? ' open' : '' ?>>
      <summary>
        <?= h((string) $field['label']) ?>
        <span class="tag"><?= h(TANKA_FIELD_TYPES[$field['field_type']] ?? (string) $field['field_type']) ?></span>
        <?php if ((int) $field['is_input'] !== 1): ?><span class="tag tag-open">入力しない</span><?php elseif ((int) $field['is_required'] === 1): ?><span class="tag">必須</span><?php endif; ?>
        <?php if ((int) $field['is_active'] !== 1): ?><span class="tag tag-open">無効</span><?php endif; ?>
        <?php if ($isTemplateField): ?><span class="note">はじめからある欄</span><?php endif; ?>
      </summary>
      <form method="post" action="<?= h(url($scopePath)) ?>" class="form">
        <?= form_hidden() ?><input type="hidden" name="field_id" value="<?= (int) $field['id'] ?>">
        <?= $settingFields('reflection_field' . (int) $field['id'], $editingFieldId === (int) $field['id'] && $typedSetting !== null ? $typedSetting + $field : $field, $isTemplateField) ?>
        <div class="actions">
          <button type="submit" name="action" value="update" class="primary">保存</button>
          <button type="submit" name="action" value="up">上へ</button>
          <button type="submit" name="action" value="down">下へ</button>
          <?php if (!$isTemplateField): ?>
            <button type="submit" name="action" value="<?= (int) $field['is_active'] === 1 ? 'deactivate' : 'activate' ?>"><?= (int) $field['is_active'] === 1 ? '無効にする' : '有効にする' ?></button>
          <?php endif; ?>
        </div>
      </form>
    </details>
  <?php endforeach; ?>
</section>

<section class="card">
  <h2>項目を足す</h2>
  <form method="post" action="<?= h(url($scopePath)) ?>" class="form">
    <?= form_hidden() ?>
    <?= $settingFields('reflection_new', $newSetting, false) ?>
    <button type="submit" name="action" value="add" class="primary">足す</button>
  </form>
</section>
