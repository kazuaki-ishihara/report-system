<?php
/** @var array<string, mixed> $sheet */
/** @var string $sheetPath */
/** @var string $ownerName */
/** @var string $viewerRole owner（本人）・boss（課長）・deputy（課長代理） */
/** @var bool $canDownload 様式の Excel を受け取れるか（課長だけ。PC） */
/** @var array<int, array<string, mixed>> $fieldList その課の振り返りの項目（有効なもの） */
/** @var array<string, mixed>|null $previousSheet 本人のいちばん新しい提出済みの振り返り（本人の画面だけ） */
/** @var array<int, array<string, mixed>> $comments */
/** @var array<int, array<string, mixed>> $history */
/** @var string[] $errorTextList */
// 一般職の画面には「単価」「申請書」を出さない（G-29 §1）。課長の画面の Excel の受け取りだけが、様式の名前を出す
$isOwner = $viewerRole === 'owner';
$isNewSheet = $sheet['id'] === null;
$inputFieldList = array_values(array_filter($fieldList, function (array $field): bool { return (int) $field['is_input'] === 1; }));
$hasCarryField = (bool) array_filter($inputFieldList, function (array $field): bool { return (int) $field['is_carry'] === 1; });
// 入力の欄（種類ごと）
$inputHtml = function (array $field, string $fieldValue): string {
    $inputId = 'reflection_' . $field['code'];
    $nameAttribute = 'f[' . $field['code'] . ']';
    $placeholderAttribute = (string) $field['placeholder'] !== '' ? ' placeholder="' . h((string) $field['placeholder']) . '"' : '';
    $requiredMark = (int) $field['is_required'] === 1 ? ' <span class="tag tag-open">必須</span>' : '';
    $html = '<label for="' . h($inputId) . '">' . h((string) $field['label']) . $requiredMark . '</label>';
    if ($field['field_type'] === 'textarea') {
        $html .= '<textarea id="' . h($inputId) . '" name="' . h($nameAttribute) . '" rows="4" maxlength="' . (int) $field['max_length'] . '"' . $placeholderAttribute . '>' . h($fieldValue) . '</textarea>';
    } elseif (in_array($field['field_type'], ['month', 'date'], true)) {
        $html .= '<input id="' . h($inputId) . '" name="' . h($nameAttribute) . '" type="' . h((string) $field['field_type']) . '" value="' . h($fieldValue) . '">';
    } else {
        $html .= '<input id="' . h($inputId) . '" name="' . h($nameAttribute) . '" type="text" maxlength="' . (int) $field['max_length'] . '" value="' . h($fieldValue) . '"' . $placeholderAttribute . '>';
    }
    if ((string) $field['help_text'] !== '') {
        $html .= '<p class="note">' . h_phrases((string) $field['help_text']) . '</p>';
    }
    return $html;
};
$roleNoteByViewerRole = [
    'owner'  => msg('これまでの業務を振り返って書きます。「保存」は下書き（自分だけが見る）、「提出」で課長・課長代理が読んで、返事をします。'),
    'boss'   => msg('課長として読み、良かったところと次に期待することを、コメントで返事してください。'),
    'deputy' => msg('課長代理として読み、コメントで返事できます。'),
];
?>
<section class="card reflection-sheet">
  <p><a href="<?= h(url('/reflection/index.php')) ?>">← 業務の振り返り</a></p>
  <h1>業務の振り返り<?= $isOwner ? '' : '（' . h($ownerName) . ' さん）' ?></h1>
  <p class="note"><?= $isNewSheet ? '新しい振り返り' : h(TANKA_STATUS_LABELS[$sheet['status']] ?? $sheet['status']) . ($sheet['submitted_at'] !== null ? '（' . h(display_datetime((string) $sheet['submitted_at'])) . ' に提出）' : '') ?></p>
  <p class="flash flash-info"><?= h_phrases($roleNoteByViewerRole[$viewerRole]) ?></p>
  <?php if ($isOwner): ?><p class="note"><?= h_phrases(msg('振り返りは、業務の評価、お客様への業務の説明・提案の資料の作成に使います。')) ?></p><?php endif; ?>
  <?php if ($sheet['unreadable']): ?><div class="flash flash-error" role="alert"><?= h_phrases(msg('この振り返りは読めません（暗号の鍵が変わった可能性があります）。システム管理者に連絡してください。')) ?></div><?php endif; ?>
  <?php foreach ($errorTextList as $errorText): ?><div class="flash flash-error" role="alert"><?= h_lines($errorText) ?></div><?php endforeach; ?>
  <?php if ($canDownload): ?>
    <p><a class="button" href="<?= h(url('/reflection/download.php?id=' . $sheet['id'])) ?>">単価改定申請書の Excel を受け取る（課長だけ。.xlsx）</a></p>
    <p class="note"><?= h_phrases(msg('「2．アピールポイント」に振り返りの文、技術者名に本人の名前が入ります。単価などの「1．」は空欄なので、Excel で書き入れてください。')) ?></p>
  <?php endif; ?>

  <?php if ($isOwner): ?>
    <form method="post" action="<?= h(url($sheetPath)) ?>" class="form" id="reflection-form">
      <?= form_hidden() ?>
      <?php if (!$isNewSheet): ?><input type="hidden" name="sheet_id" value="<?= (int) $sheet['id'] ?>"><?php endif; ?>
      <?php if ($previousSheet !== null): ?>
        <p class="note"><?= h_phrases(msg('前回の振り返りの内容を、欄ごとに「前回」として出します。文をコピーして貼り付けられます。')) ?></p>
        <?php if ($hasCarryField): ?><p><button type="submit" name="action" value="copy_previous" formnovalidate>前回の内容を写す（写せる欄だけ）</button></p><?php endif; ?>
      <?php endif; ?>
      <?php foreach ($inputFieldList as $field): ?>
        <div class="reflection-field">
          <?= $inputHtml($field, (string) ($sheet['data'][(string) $field['code']] ?? '')) ?>
          <?php $previousValue = $previousSheet !== null ? (string) ($previousSheet['data'][(string) $field['code']] ?? '') : ''; ?>
          <?php if ($previousValue !== ''): ?>
            <p class="note reflection-previous"><span class="tag">前回</span> <?= h_lines(tanka_display_value($field, $previousValue)) ?></p>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <div class="actions">
        <button type="submit" name="action" value="save">保存（下書き）</button>
        <button type="submit" name="action" value="submit" class="primary"><?= $sheet['status'] === 'submitted' ? '直して提出' : '提出' ?></button>
      </div>
    </form>
    <?php if (!$isNewSheet && $sheet['status'] === 'draft'): ?>
      <form method="post" action="<?= h(url($sheetPath)) ?>" class="inline" data-confirm="<?= h(msg('この下書きを消します。よろしいですか？')) ?>">
        <?= form_hidden() ?><input type="hidden" name="sheet_id" value="<?= (int) $sheet['id'] ?>">
        <button type="submit" name="action" value="delete" class="danger">下書きを消す</button>
      </form>
    <?php endif; ?>
  <?php else: ?>
    <ul class="list">
      <?php foreach ($inputFieldList as $field): $fieldValue = (string) ($sheet['data'][(string) $field['code']] ?? ''); ?>
        <li><span><?= h((string) $field['label']) ?></span><span><?= $fieldValue !== '' ? h_lines(tanka_display_value($field, $fieldValue)) : '<span class="note">（未記入）</span>' ?></span></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<?php if (!$isNewSheet): ?>
<section class="card reflection-comments" id="comments">
  <h2>コメント</h2>
  <p class="note"><?= h_phrases(msg('コメントは、型を選んで書きます。送ったコメントは直せず、消せません。')) ?></p>
  <?php if (!$comments): ?><p class="note"><?= h_phrases($isOwner ? msg('まだ返事はありません。') : msg('まだ返事をしていません。良かったところと次に期待することを返してください。')) ?></p><?php endif; ?>
  <?php foreach ($comments as $commentItem): ?>
    <div class="goal-comment">
      <p class="goal-comment-head"><strong><?= h($commentItem['user_name']) ?></strong> <span class="note"><?= h(display_datetime($commentItem['created_at'])) ?></span></p>
      <div><?= h_lines($commentItem['body']) ?></div>
      <?php foreach ($commentItem['replies'] as $replyItem): ?>
        <div class="goal-comment goal-comment-reply">
          <p class="goal-comment-head"><strong><?= h($replyItem['user_name']) ?></strong> <span class="note"><?= h(display_datetime($replyItem['created_at'])) ?></span></p>
          <div><?= h_lines($replyItem['body']) ?></div>
        </div>
      <?php endforeach; ?>
      <details class="comment-form">
        <summary>返信する</summary>
        <form method="post" action="<?= h(url($sheetPath)) ?>" class="form">
          <?= form_hidden() ?><input type="hidden" name="sheet_id" value="<?= (int) $sheet['id'] ?>"><input type="hidden" name="parent_id" value="<?= (int) $commentItem['id'] ?>">
          <?= report_comment_form_fields_html($isOwner ? 'owner' : 'reflection_reviewer', '', [], 'reflection_reply' . (int) $commentItem['id']) ?>
          <button type="submit" name="action" value="reply">返信する</button>
        </form>
      </details>
    </div>
  <?php endforeach; ?>
  <?php if (!$isOwner): ?>
    <details class="comment-form"<?= $comments ? '' : ' open' ?>>
      <summary>＋ コメント（返事）</summary>
      <form method="post" action="<?= h(url($sheetPath)) ?>" class="form">
        <?= form_hidden() ?><input type="hidden" name="sheet_id" value="<?= (int) $sheet['id'] ?>">
        <?= report_comment_form_fields_html('reflection_reviewer', '', [], 'reflection_new') ?>
        <button type="submit" name="action" value="comment">コメントする</button>
      </form>
    </details>
  <?php endif; ?>
</section>

<section class="card">
  <h2>更新の履歴</h2>
  <ul class="list">
    <?php foreach ($history as $historyRow): ?>
      <li><span><?= h(display_datetime((string) $historyRow['created_at'])) ?></span><span><?= h((string) $historyRow['display_name']) ?>: <?= h(TANKA_HISTORY_LABELS[$historyRow['action']] ?? (string) $historyRow['action']) ?></span></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
