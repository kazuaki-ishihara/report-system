<?php
$lastTemplateIndex = count($templateList) - 1;
?>
<section class="card">
  <p><a href="<?= h(url(PATH_INDEX)) ?>"><?= h(t('G00', 'back_home_arrow')) ?></a></p>
  <h1><?= h(t('G19', 'title')) ?></h1>
  <p class="note"><?= h(t('G19', 'limit_note', ['max' => (int) $maxTemplateCount])) ?></p>

  <?php if (!$templateList): ?>
    <p><?= h_phrases(t('G19', 'no_templates')) ?></p>
  <?php endif; ?>
  <ul class="message-list">
    <?php foreach ($templateList as $templateIndex => $template): ?>
      <li class="message-item" id="template-<?= (int) $template['id'] ?>">
        <form method="post" action="<?= h(url($selfPath)) ?>" class="message-form">
          <?= form_hidden() ?>
          <input type="hidden" name="template_id" value="<?= (int) $template['id'] ?>">
          <textarea name="body" maxlength="<?= COMMENT_TEMPLATE_MAX_LENGTH ?>" rows="<?= COMMENT_TEMPLATE_EDIT_ROWS ?>" aria-label="<?= h(t('G19', 'template')) ?> <?= $templateIndex + 1 ?>"><?= h($template['body']) ?></textarea>
          <button type="submit" name="action" value="<?= ACTION_UPDATE ?>" class="small"><?= h(t('G00', 'save')) ?></button>
          <button type="submit" name="action" value="<?= ACTION_MOVE_UP ?>" class="small" <?= $templateIndex === 0 ? 'disabled' : '' ?>><?= h(t('G00', 'move_up')) ?></button>
          <button type="submit" name="action" value="<?= ACTION_MOVE_DOWN ?>" class="small" <?= $templateIndex === $lastTemplateIndex ? 'disabled' : '' ?>><?= h(t('G00', 'move_down')) ?></button>
          <button type="submit" name="action" value="<?= ACTION_DELETE ?>" class="small danger" data-confirm="<?= h(msg('confirm.delete_template')) ?>"><?= h(t('G00', 'delete')) ?></button>
        </form>
      </li>
    <?php endforeach; ?>
  </ul>

  <?= error_list_html($errorTextList) ?>
  <?php if (count($templateList) < $maxTemplateCount): ?>
    <h2><?= h(t('G19', 'add_heading')) ?></h2>
    <form method="post" action="<?= h(url($selfPath)) ?>" class="form" data-leave-warn="1">
      <?= form_hidden() ?>
      <label for="new-template-body"><?= h(t('G19', 'template_label')) ?></label>
      <textarea id="new-template-body" name="body" maxlength="<?= COMMENT_TEMPLATE_MAX_LENGTH ?>" rows="<?= COMMENT_TEMPLATE_NEW_ROWS ?>" placeholder="<?= h(t('G19', 'template_example')) ?>"><?= h($typedBodyText) ?></textarea>
      <button type="submit" name="action" value="<?= ACTION_ADD ?>" class="primary"><?= h(t('G19', 'add_button')) ?></button>
    </form>
  <?php endif; ?>
</section>
