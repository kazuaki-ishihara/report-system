<?php
$status = $report['status'] ?? null;
$isProxy = $proxyContext !== null;
$isDraft = $status === null || $status === 'draft';
$err = function (string $k) use ($errors): ?string { return $errors[$k] ?? null; };
?>
<section class="card">
  <?php if ($isProxy): ?>
  <p><a href="<?= h(url('/reports/view.php?id=' . (int) $report['id'])) ?>"><?= h(t('G04', 'back_to_detail')) ?></a></p>
  <h1><?= h(t('G04', 'proxy_heading', ['name' => (string) $proxyContext['owner']['display_name'], 'period' => period_label($period)])) ?> <?= report_status_tag_html($status) ?> <span class="tag tag-open"><?= h(t('G04', 'proxy_badge')) ?></span></h1>
  <?php else: ?>
  <p><a href="<?= h(url('/index.php')) ?>"><?= h(t('G00', 'back_home_arrow')) ?></a></p>
  <h1><?= h(t('G00', 'report_of_period', ['period' => period_label($period)])) ?> <?= report_status_tag_html($status) ?></h1>
  <?php endif; ?>
  <?php foreach ($notices as $n): ?>
    <div class="flash flash-info edit-notice"><?= h_lines($n) ?></div>
  <?php endforeach; ?>
  <?php if ($errors): ?>
    <div class="flash flash-error" role="alert"><?= h_lines($errors['general'] ?? t('G04', 'fix_required')) ?></div>
  <?php endif; ?>
  <?php if ($isDraft && !empty($state['carry_from']) && !$isProxy): ?>
    <form method="post" action="<?= h(url('/reports/save.php')) ?>" class="unchanged-box"
          data-confirm="<?= h($status === 'draft' ? msg('confirm.submit_unchanged') : msg('confirm.submit_unchanged')) ?>">
      <?= form_hidden() ?>
      <input type="hidden" name="period" value="<?= h($period) ?>">
      <p><?= h_phrases(t('G04', 'unchanged_note')) ?></p>
      <button type="submit" name="action" value="unchanged" class="primary big"><?= h(t('G04', 'submit_unchanged')) ?></button>
    </form>
  <?php endif; ?>
  <?php if ($isDraft && $copySources): ?>
    <form method="get" action="<?= h(url('/reports/edit.php')) ?>" class="copy-box"
          data-confirm="<?= h(msg('confirm.copy_report')) ?>">
      <input type="hidden" name="period" value="<?= h($period) ?>">
      <label for="copy_from"><?= h(t('G04', 'copy_heading')) ?></label>
      <select id="copy_from" name="copy_from">
        <?php foreach ($copySources as $copySourceReport): ?>
          <option value="<?= (int) $copySourceReport['id'] ?>" <?= (int) $copySourceReport['id'] === (int) ($state['copy_from'] ?? 0) ? 'selected' : '' ?>><?= h(t('G00', 'status_in_parentheses', ['label' => period_label((string) $copySourceReport['period']), 'status' => report_status_label((string) $copySourceReport['status'])])) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit"><?= h(t('G04', 'copy_button')) ?></button>
      <p class="note"><?= h_phrases(t('G04', 'copy_note')) ?></p>
    </form>
  <?php endif; ?>
  <?php if ($status === 'submitted' && !$isProxy): ?>
    <p class="note"><?= h_phrases(t('G04', 'submitted_note')) ?></p>
  <?php endif; ?>

  <form method="post" action="<?= h(url('/reports/save.php')) ?>" class="form report-form" id="report-form"
        data-autosave="<?= $isDraft ? '1' : '0' ?>" data-leave-warn="1"
        data-unsaved="<?= ($errors || !empty($state['copy_from']) || !empty($state['unsaved'])) ? '1' : '0' ?>">
    <?= form_hidden() ?>
    <input type="hidden" name="period" value="<?= h($period) ?>">
    <?php if ($isProxy): ?><input type="hidden" name="proxy_report_id" value="<?= (int) $report['id'] ?>"><?php endif; ?>
    <?php if (!empty($state['copy_from'])): ?><input type="hidden" name="copy_from" value="<?= (int) $state['copy_from'] ?>"><?php endif; ?>

    <?php if ($fields): ?>
      <fieldset class="block" data-scope="report">
        <legend><?= h(t('G04', 'report_heading')) ?></legend>
        <p class="note"><?= h_phrases(t('G04', 'empty_ok_note')) ?></p>
        <?php foreach ($fields as $f): $k = 'r_' . $f['id']; ?>
          <?= form_input_html($f, (string) ($state['report'][$f['id']] ?? ''), 'r[' . $f['id'] . ']', $k, $err($k)) ?>
          <?= report_previous_value_html($previousComparison, $f, (string) ($state['report'][$f['id']] ?? '')) ?>
        <?php endforeach; ?>
      </fieldset>
    <?php endif; ?>

    <p class="note autosave-status" aria-live="polite"></p>
    <div class="wizard-nav" hidden>
      <p class="wizard-progress" aria-live="polite"></p>
      <p class="field-error wizard-message" aria-live="assertive" hidden></p>
      <div class="wizard-buttons">
        <button type="button" class="wizard-prev"><?= h(t('G04', 'back')) ?></button>
        <button type="button" class="wizard-next primary"><?= h(t('G04', 'next')) ?></button>
      </div>
    </div>
    <p class="wizard-mode-switch" hidden><button type="button" class="link-button wizard-toggle"></button></p>
    <div class="sticky-actions">
      <?php if ($isProxy): ?>
        <label for="proxy_reason" class="proxy-reason-label"><?= h(t('G04', 'proxy_reason', ['max' => REPORT_PROXY_REASON_MAX_LENGTH])) ?></label>
        <input id="proxy_reason" name="proxy_reason" type="text" maxlength="<?= REPORT_PROXY_REASON_MAX_LENGTH ?>" value="<?= h((string) $proxyContext['reason']) ?>">
        <?php if ($e = $err('proxy_reason')): ?><p class="field-error"><?= h_lines($e) ?></p><?php endif; ?>
        <button type="submit" name="action" value="save" class="primary"><?= h(t('G04', 'proxy_save')) ?></button>
      <?php elseif ($isDraft): ?>
        <button type="submit" name="action" value="draft"><?= h(t('G04', 'save_draft')) ?></button>
        <button type="submit" name="action" value="submit" class="primary"><?= h(t('G04', 'submit')) ?></button>
      <?php else: ?>
        <button type="submit" name="action" value="save" class="primary"><?= h(t('G04', 'save')) ?></button>
      <?php endif; ?>
    </div>
  </form>

  <?php if ($status === 'submitted' && !$isProxy): ?>
    <form method="post" action="<?= h(url('/reports/save.php')) ?>" class="inline" data-confirm="<?= h(msg('confirm.withdraw')) ?>">
      <?= form_hidden() ?>
      <input type="hidden" name="period" value="<?= h($period) ?>">
      <button type="submit" name="action" value="withdraw"><?= h(t('G04', 'withdraw')) ?></button>
    </form>
    <a href="<?= h(url('/reports/view.php?id=' . (int) $report['id'])) ?>"><?= h(t('G04', 'view_comments_and_checks')) ?></a>
  <?php elseif ($status === 'draft' && !$isProxy): ?>
    <form method="post" action="<?= h(url('/reports/save.php')) ?>" class="inline" data-confirm="<?= h(msg('confirm.delete_draft')) ?>">
      <?= form_hidden() ?>
      <input type="hidden" name="period" value="<?= h($period) ?>">
      <button type="submit" name="action" value="delete" class="danger"><?= h(t('G04', 'delete_draft')) ?></button>
    </form>
  <?php endif; ?>
</section>
