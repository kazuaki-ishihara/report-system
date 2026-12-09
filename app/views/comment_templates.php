<?php
$lastTemplateIndex = count($templateList) - 1;
?>
<section class="card">
  <h1>コメントの定型文</h1>
  <p class="note"><?= (int) $maxTemplateCount ?> 件まで登録できます。</p>

  <?php if (!$templateList): ?>
    <p><?= h_phrases(msg('定型文はまだありません。')) ?></p>
  <?php endif; ?>
  <ul class="message-list">
    <?php foreach ($templateList as $templateIndex => $template): ?>
      <li class="message-item" id="template-<?= (int) $template['id'] ?>">
        <form method="post" action="<?= h(url($selfPath)) ?>" class="message-form">
          <?= form_hidden() ?>
          <input type="hidden" name="template_id" value="<?= (int) $template['id'] ?>">
          <textarea name="body" maxlength="300" rows="2" aria-label="定型文 <?= $templateIndex + 1 ?>"><?= h($template['body']) ?></textarea>
          <button type="submit" name="action" value="update" class="small">保存</button>
          <button type="submit" name="action" value="move_up" class="small" <?= $templateIndex === 0 ? 'disabled' : '' ?>>上へ</button>
          <button type="submit" name="action" value="move_down" class="small" <?= $templateIndex === $lastTemplateIndex ? 'disabled' : '' ?>>下へ</button>
          <button type="submit" name="action" value="delete" class="small danger" data-confirm="<?= h(msg('この定型文を削除します。よろしいですか？')) ?>">削除</button>
        </form>
      </li>
    <?php endforeach; ?>
  </ul>

  <?php foreach ($errorTextList as $errorText): ?><div class="flash flash-error" role="alert"><?= h_lines($errorText) ?></div><?php endforeach; ?>
  <?php if (count($templateList) < $maxTemplateCount): ?>
    <h2>定型文を追加</h2>
    <form method="post" action="<?= h(url($selfPath)) ?>" class="form" data-leave-warn="1">
      <?= form_hidden() ?>
      <label for="new-template-body">定型文（300 文字まで）</label>
      <textarea id="new-template-body" name="body" maxlength="300" rows="3" placeholder="例: 完了の見込みを教えてください"><?= h($typedBodyText) ?></textarea>
      <button type="submit" name="action" value="add" class="primary">追加</button>
    </form>
  <?php endif; ?>
</section>
