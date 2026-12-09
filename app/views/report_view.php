<?php
$rid = (int) $report['id'];
$uid = (int) $user['id'];
$typeLabels = array_map(function (string $typeItemId): string { return t('G00', $typeItemId); }, REPORT_COMMENT_TYPE_LABELS);
$stateLabels = ['open' => t('G00', 'thread.open'), 'answered' => t('G00', 'thread.answered'), 'resolved' => t('G00', 'thread.resolved')];
$fieldLabel = [];
foreach ($fields as $field) {
    $fieldLabel[$field['id']] = $field['label'];
}

$renderCommentEdit = function (array $commentRow) use ($rid, $uid): string {
    ob_start();
    if ($commentRow['text'] !== null && ($commentRow['edited_at'] ?? null) !== null) {
        ?><span class="note comment-edited"><?= h_phrases(t('G05', 'edited_at', ['time' => display_datetime((string) $commentRow['edited_at'])])) ?></span><?php
    }
    if ($commentRow['text'] !== null && (int) $commentRow['user_id'] === $uid) {
        ?>
        <details class="comment-edit-form">
          <summary><?= h(t('G05', 'edit')) ?></summary>
          <form method="post" action="<?= h(url(PATH_REPORTS_ACT)) ?>" class="form">
            <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
            <input type="hidden" name="comment_id" value="<?= (int) $commentRow['id'] ?>">
            <textarea name="comment" maxlength="<?= REPORT_COMMENT_MAX_LENGTH ?>" required aria-label="<?= h(t('G05', 'edit_comment')) ?>"><?= h((string) $commentRow['text']) ?></textarea>
            <button type="submit" name="action" value="<?= ACTION_COMMENT_EDIT ?>"><?= h(t('G05', 'save_edit')) ?></button>
          </form>
        </details>
        <?php
    }
    return (string) ob_get_clean();
};
$renderTemplateSelect = function () use ($commentTemplateList): string {
    if (!$commentTemplateList) {
        return '';
    }
    $html = '<select class="comment-template-select" aria-label="' . h(t('G05', 'choose_template')) . '"><option value="">' . h(t('G05', 'choose_template_option')) . '</option>';
    foreach ($commentTemplateList as $commentTemplate) {
        $html .= '<option value="' . h($commentTemplate['body']) . '">' . h(mb_strimwidth(str_replace("\n", ' ', $commentTemplate['body']), 0, COMMENT_TEMPLATE_OPTION_WIDTH, '…', TEXT_ENCODING)) . '</option>';
    }
    return $html . '</select>';
};
$renderThreads = function (int $fid) use ($threads, $typeLabels, $stateLabels, $rid, $uid, $user, $isOwner, $isReviewer, $isFinal, $canComment, $report, $commentTemplateList, $renderTemplateSelect, $renderCommentEdit): string {
    ob_start();
    foreach ($threads[$fid] ?? [] as $thread) {
        $headComment = $thread['head'];
        $canResolve = (int) $headComment['user_id'] === $uid || $isFinal;
        ?>
        <div class="thread" id="comment-<?= (int) $headComment['id'] ?>">
          <div class="comment">
            <span class="tag"><?= h($typeLabels[$headComment['comment_type']] ?? '') ?></span>
            <?php if ($headComment['thread_status'] !== null): ?><span class="tag tag-<?= h($headComment['thread_status']) ?>"><?= h($stateLabels[$headComment['thread_status']]) ?></span><?php endif; ?>
            <strong><?= h($headComment['author']) ?></strong> <span class="note"><?= h(display_datetime($headComment['created_at'])) ?></span>
            <div class="comment-text"><?= $headComment['text'] === null ? '<span class="muted">' . h(t('G05', 'comment_deleted')) . '</span>' : nl2br(h($headComment['text'])) ?></div>
            <?= $renderCommentEdit($headComment) ?>
          </div>
          <?php foreach ($thread['replies'] as $reply): ?>
            <div class="comment reply" id="comment-<?= (int) $reply['id'] ?>">
              <strong><?= h($reply['author']) ?></strong> <span class="note"><?= h(display_datetime($reply['created_at'])) ?></span>
              <div class="comment-text"><?= $reply['text'] === null ? '<span class="muted">' . h(t('G05', 'comment_deleted')) . '</span>' : nl2br(h($reply['text'])) ?></div>
              <?= $renderCommentEdit($reply) ?>
              <?php if ($reply['text'] !== null && (int) $reply['user_id'] === $uid): ?>
                <form method="post" action="<?= h(url(PATH_REPORTS_ACT)) ?>" class="inline" data-confirm="<?= h(msg('confirm.delete_comment')) ?>">
                  <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
                  <input type="hidden" name="comment_id" value="<?= (int) $reply['id'] ?>">
                  <button type="submit" name="action" value="<?= ACTION_COMMENT_DELETE ?>" class="small"><?= h(t('G00', 'delete')) ?></button>
                </form>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
          <?php if ($report['status'] !== REPORT_STATUS_DRAFT): ?>
          <details class="reply-form">
            <summary><?= h($canResolve && $headComment['thread_status'] !== null ? t('G05', 'reply_and_resolve') : t('G05', 'reply')) ?></summary>
            <form method="post" action="<?= h(url(PATH_REPORTS_ACT)) ?>" class="form">
              <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
              <input type="hidden" name="parent_id" value="<?= (int) $headComment['id'] ?>">
              <?= $renderTemplateSelect() ?>
              <textarea name="comment" maxlength="<?= REPORT_COMMENT_MAX_LENGTH ?>" aria-label="<?= h(t('G05', 'reply')) ?>"></textarea>
              <button type="submit" name="action" value="<?= ACTION_REPLY ?>"><?= h(t('G05', 'reply_button')) ?></button>
              <?php if ($canResolve && $headComment['thread_status'] === COMMENT_THREAD_RESOLVED): ?>
                <button type="submit" name="action" value="<?= ACTION_REOPEN ?>" formnovalidate><?= h(t('G05', 'reopen')) ?></button>
              <?php elseif ($canResolve && $headComment['thread_status'] !== null): ?>
                <button type="submit" name="action" value="<?= ACTION_RESOLVE ?>" formnovalidate><?= h(t('G05', 'resolve')) ?></button>
              <?php endif; ?>
              <?php if ($headComment['text'] !== null && (int) $headComment['user_id'] === $uid): ?>
                <button type="submit" name="action" value="<?= ACTION_COMMENT_DELETE ?>" formnovalidate class="danger" data-confirm="<?= h(msg('confirm.delete_comment')) ?>"><?= h(t('G00', 'delete')) ?></button>
                <input type="hidden" name="comment_id" value="<?= (int) $headComment['id'] ?>">
              <?php endif; ?>
            </form>
          </details>
          <?php endif; ?>
        </div>
        <?php
    }
    if ($canComment) {
        ?>
        <details class="comment-form">
          <summary><?= h(t('G05', 'add_comment')) ?></summary>
          <form method="post" action="<?= h(url(PATH_REPORTS_ACT)) ?>" class="form">
            <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
            <input type="hidden" name="field_id" value="<?= $fid ?>">
            <select name="comment_type" aria-label="<?= h(t('G05', 'comment_type')) ?>">
              <option value="<?= COMMENT_TYPE_REQUEST ?>"><?= h(t('G05', 'comment_type_request')) ?></option>
              <option value="<?= COMMENT_TYPE_CONFIRM ?>"><?= h(t('G05', 'comment_type_confirm')) ?></option>
              <option value="<?= COMMENT_TYPE_NOTE ?>"><?= h(t('G05', 'comment_type_note')) ?></option>
            </select>
            <?= $renderTemplateSelect() ?>
            <textarea name="comment" maxlength="<?= REPORT_COMMENT_MAX_LENGTH ?>" required aria-label="<?= h(t('G00', 'comment')) ?>"></textarea>
            <button type="submit" name="action" value="<?= ACTION_COMMENT ?>"><?= h(t('G05', 'comment_button')) ?></button>
          </form>
        </details>
        <?php
    }
    return (string) ob_get_clean();
};

$renderField = function (array $field) use ($values, $changedKeys, $isOwner, $renderThreads, $report, $previousComparison): string {
    $fieldValue = $values[$field['id']] ?? ['value' => ''];
    $html = '<div class="view-field" id="f-' . (int) $field['id'] . '"><div class="view-label">' . form_badges($field) . h($field['label']);
    if (isset($changedKeys[(int) $field['id']])) {
        $html .= ' <span class="tag tag-changed">' . h(t('G05', 'updated_tag')) . '</span>';
    }
    $html .= '</div><div class="view-value">';
    $html .= form_display_html($field, $fieldValue['value']);
    $html .= '</div>';
    $html .= report_previous_value_html($previousComparison, $field, (string) ($fieldValue['value'] ?? ''));
    $html .= $renderThreads((int) $field['id']);
    return $html . '</div>';
};
?>
<section class="card">
  <p><a href="<?= h(url(PATH_INDEX)) ?>"><?= h(t('G00', 'back_home_arrow')) ?></a></p>
  <h1><?= h(t('G05', 'heading', ['name' => $owner['display_name'], 'period' => period_label((string) $report['period'])])) ?>
    <?= report_status_tag_html((string) $report['status']) ?>
    <?php if ((int) $report['unchanged'] === 1): ?><span class="tag"><?= h(t('G05', 'unchanged')) ?></span><?php endif; ?></h1>
  <?php if ($report['submitted_at'] !== null): ?><p class="note"><?= h(t('G05', 'submitted_at')) ?> <?= h(display_datetime($report['submitted_at'])) ?></p><?php endif; ?>
  <?php if ($isOwner && $report['status'] !== REPORT_STATUS_CONFIRMED): ?>
    <a class="button" href="<?= h(url(PATH_REPORTS_EDIT . '?period=' . rawurlencode((string) $report['period']))) ?>"><?= h(t('G05', 'edit_report')) ?></a>
  <?php endif; ?>

  <?php if ($report['status'] !== REPORT_STATUS_DRAFT && $reviewers): ?>
  <h2 class="section-heading"><?= h(t('G05', 'check_heading')) ?></h2>
  <ul class="list compact">
    <?php foreach ($reviewers as $reviewer):
        $checkStatusText = $reviewer['checked_revision'] === null ? t('G05', 'unchecked') : ((int) $reviewer['checked_revision'] < (int) $report['revision'] ? t('G05', 'updated_recheck') : t('G05', 'checked_on', ['date' => display_date((string) $reviewer['checked_at'])])); ?>
      <li><span><?= (int) $reviewer['is_final'] === 1 ? h(t('G05', 'final_prefix')) : '' ?><?= h($reviewer['display_name']) ?></span><span class="<?= $reviewer['checked_revision'] === null ? 'muted' : '' ?>"><?= h($checkStatusText) ?></span></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

<?php if ($previousComparison['previousReport'] !== null): ?>
<section class="card previous-summary">
  <p class="note"><?= h_phrases(msg('info.previous_values_shown')) ?></p>
</section>
<?php endif; ?>

<section class="card">
  <h2><?= h(t('G05', 'report_heading')) ?></h2>
  <?php foreach ($fields as $field): ?><?= $renderField($field) ?><?php endforeach; ?>
  <div class="view-field" id="f-0"><div class="view-label"><?= h(t('G05', 'whole_report_comments')) ?></div><?= $renderThreads(0) ?></div>
</section>

<?php if ($history): ?>
<section class="card">
  <details>
    <summary><?= h(t('G05', 'history_summary', ['count' => count($history)])) ?></summary>
    <ul class="list">
      <?php foreach ($history as $hrow): ?>
        <li><span><?= h($fieldLabel[(int) $hrow['field_id']] ?? '') ?>: <?= h(mb_strimwidth((string) ($hrow['old_value'] ?? HISTORY_MISSING_VALUE_TEXT), 0, HISTORY_VALUE_WIDTH, '…')) ?> → <?= h(mb_strimwidth((string) ($hrow['new_value'] ?? HISTORY_MISSING_VALUE_TEXT), 0, HISTORY_VALUE_WIDTH, '…')) ?></span>
          <span class="note"><?= h($hrow['author']) ?> <?= h(display_datetime($hrow['created_at'])) ?></span></li>
      <?php endforeach; ?>
    </ul>
  </details>
</section>
<?php endif; ?>

<?php if (!$isOwner && $isReviewer && $report['status'] !== REPORT_STATUS_DRAFT): ?>
<div class="sticky-actions review-actions">
  <?php if ($isExpectedReviewer): ?>
    <form method="post" action="<?= h(url(PATH_REPORTS_ACT)) ?>" class="inline">
      <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
      <input type="hidden" name="seq" value="<?= $next ? '1' : '0' ?>">
      <button type="submit" name="action" value="<?= ACTION_CHECK ?>" class="primary">
        <?= h(($myCheck !== null && (int) $myCheck['checked_revision'] >= (int) $report['revision']) ? t('G05', 'check_again') : t('G05', 'check_button')) ?></button>
    </form>
  <?php endif; ?>
  <?php if ($canProxyEdit): ?>
    <a class="button" href="<?= h(url(PATH_REPORTS_PROXY_EDIT . '?id=' . $rid)) ?>"><?= h(t('G04', 'proxy_badge')) ?></a>
  <?php endif; ?>
  <?php if ($isFinal && $report['status'] === REPORT_STATUS_SUBMITTED): ?>
    <form method="post" action="<?= h(url(PATH_REPORTS_ACT)) ?>" class="inline" data-confirm="<?= h(msg('confirm.confirm_report')) ?>">
      <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
      <button type="submit" name="action" value="<?= ACTION_CONFIRM ?>"><?= h(t('G05', 'confirm_button')) ?></button>
    </form>
  <?php elseif ($isFinal && $report['status'] === REPORT_STATUS_CONFIRMED): ?>
    <form method="post" action="<?= h(url(PATH_REPORTS_ACT)) ?>" class="inline" data-confirm="<?= h(msg('confirm.unconfirm_report')) ?>">
      <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
      <button type="submit" name="action" value="<?= ACTION_UNCONFIRM ?>"><?= h(t('G05', 'unconfirm_button')) ?></button>
    </form>
  <?php endif; ?>
</div>
<?php endif; ?>
