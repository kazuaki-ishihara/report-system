<?php
$rid = (int) $report['id'];
$uid = (int) $user['id'];
$typeLabels = array_map(function (string $typeItemId): string { return t('G00', $typeItemId); }, REPORT_COMMENT_TYPE_LABELS);
$stateLabels = ['open' => t('G00', 'thread.open'), 'answered' => t('G00', 'thread.answered'), 'resolved' => t('G00', 'thread.resolved')];
$fieldLabel = [];
foreach ($fields as $f) {
    $fieldLabel[$f['id']] = $f['label'];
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
          <form method="post" action="<?= h(url('/reports/act.php')) ?>" class="form">
            <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
            <input type="hidden" name="comment_id" value="<?= (int) $commentRow['id'] ?>">
            <textarea name="comment" maxlength="<?= REPORT_COMMENT_MAX_LENGTH ?>" required aria-label="<?= h(t('G05', 'edit_comment')) ?>"><?= h((string) $commentRow['text']) ?></textarea>
            <button type="submit" name="action" value="comment_edit"><?= h(t('G05', 'save_edit')) ?></button>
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
        $html .= '<option value="' . h($commentTemplate['body']) . '">' . h(mb_strimwidth(str_replace("\n", ' ', $commentTemplate['body']), 0, 60, '…', 'UTF-8')) . '</option>';
    }
    return $html . '</select>';
};
$renderThreads = function (int $fid) use ($threads, $typeLabels, $stateLabels, $rid, $uid, $user, $isOwner, $isReviewer, $isFinal, $canComment, $report, $commentTemplateList, $renderTemplateSelect, $renderCommentEdit): string {
    ob_start();
    foreach ($threads[$fid] ?? [] as $t) {
        $hd = $t['head'];
        $canResolve = (int) $hd['user_id'] === $uid || $isFinal;
        ?>
        <div class="thread" id="comment-<?= (int) $hd['id'] ?>">
          <div class="comment">
            <span class="tag"><?= h($typeLabels[$hd['comment_type']] ?? '') ?></span>
            <?php if ($hd['thread_status'] !== null): ?><span class="tag tag-<?= h($hd['thread_status']) ?>"><?= h($stateLabels[$hd['thread_status']]) ?></span><?php endif; ?>
            <strong><?= h($hd['author']) ?></strong> <span class="note"><?= h(display_datetime($hd['created_at'])) ?></span>
            <div class="comment-text"><?= $hd['text'] === null ? '<span class="muted">' . h(t('G05', 'comment_deleted')) . '</span>' : nl2br(h($hd['text'])) ?></div>
            <?= $renderCommentEdit($hd) ?>
          </div>
          <?php foreach ($t['replies'] as $r): ?>
            <div class="comment reply" id="comment-<?= (int) $r['id'] ?>">
              <strong><?= h($r['author']) ?></strong> <span class="note"><?= h(display_datetime($r['created_at'])) ?></span>
              <div class="comment-text"><?= $r['text'] === null ? '<span class="muted">' . h(t('G05', 'comment_deleted')) . '</span>' : nl2br(h($r['text'])) ?></div>
              <?= $renderCommentEdit($r) ?>
              <?php if ($r['text'] !== null && (int) $r['user_id'] === $uid): ?>
                <form method="post" action="<?= h(url('/reports/act.php')) ?>" class="inline" data-confirm="<?= h(msg('confirm.delete_comment')) ?>">
                  <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
                  <input type="hidden" name="comment_id" value="<?= (int) $r['id'] ?>">
                  <button type="submit" name="action" value="comment_delete" class="small"><?= h(t('G00', 'delete')) ?></button>
                </form>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
          <?php if ($report['status'] !== 'draft'): ?>
          <details class="reply-form">
            <summary><?= h($canResolve && $hd['thread_status'] !== null ? t('G05', 'reply_and_resolve') : t('G05', 'reply')) ?></summary>
            <form method="post" action="<?= h(url('/reports/act.php')) ?>" class="form">
              <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
              <input type="hidden" name="parent_id" value="<?= (int) $hd['id'] ?>">
              <?= $renderTemplateSelect() ?>
              <textarea name="comment" maxlength="<?= REPORT_COMMENT_MAX_LENGTH ?>" aria-label="<?= h(t('G05', 'reply')) ?>"></textarea>
              <button type="submit" name="action" value="reply"><?= h(t('G05', 'reply_button')) ?></button>
              <?php if ($canResolve && $hd['thread_status'] === 'resolved'): ?>
                <button type="submit" name="action" value="reopen" formnovalidate><?= h(t('G05', 'reopen')) ?></button>
              <?php elseif ($canResolve && $hd['thread_status'] !== null): ?>
                <button type="submit" name="action" value="resolve" formnovalidate><?= h(t('G05', 'resolve')) ?></button>
              <?php endif; ?>
              <?php if ($hd['text'] !== null && (int) $hd['user_id'] === $uid): ?>
                <button type="submit" name="action" value="comment_delete" formnovalidate class="danger" data-confirm="<?= h(msg('confirm.delete_comment')) ?>"><?= h(t('G00', 'delete')) ?></button>
                <input type="hidden" name="comment_id" value="<?= (int) $hd['id'] ?>">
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
          <form method="post" action="<?= h(url('/reports/act.php')) ?>" class="form">
            <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
            <input type="hidden" name="field_id" value="<?= $fid ?>">
            <select name="comment_type" aria-label="<?= h(t('G05', 'comment_type')) ?>">
              <option value="request"><?= h(t('G05', 'comment_type_request')) ?></option>
              <option value="confirm"><?= h(t('G05', 'comment_type_confirm')) ?></option>
              <option value="note"><?= h(t('G05', 'comment_type_note')) ?></option>
            </select>
            <?= $renderTemplateSelect() ?>
            <textarea name="comment" maxlength="<?= REPORT_COMMENT_MAX_LENGTH ?>" required aria-label="<?= h(t('G00', 'comment')) ?>"></textarea>
            <button type="submit" name="action" value="comment"><?= h(t('G05', 'comment_button')) ?></button>
          </form>
        </details>
        <?php
    }
    return (string) ob_get_clean();
};

$renderField = function (array $f) use ($values, $changedKeys, $isOwner, $renderThreads, $report, $previousComparison): string {
    $v = $values[$f['id']] ?? ['value' => ''];
    $html = '<div class="view-field" id="f-' . (int) $f['id'] . '"><div class="view-label">' . form_badges($f) . h($f['label']);
    if (isset($changedKeys[(int) $f['id']])) {
        $html .= ' <span class="tag tag-changed">' . h(t('G05', 'updated_tag')) . '</span>';
    }
    $html .= '</div><div class="view-value">';
    $html .= form_display_html($f, $v['value']);
    $html .= '</div>';
    $html .= report_previous_value_html($previousComparison, $f, (string) ($v['value'] ?? ''));
    $html .= $renderThreads((int) $f['id']);
    return $html . '</div>';
};
?>
<section class="card">
  <p><a href="<?= h(url('/index.php')) ?>"><?= h(t('G00', 'back_home_arrow')) ?></a></p>
  <h1><?= h(t('G05', 'heading', ['name' => $owner['display_name'], 'period' => period_label((string) $report['period'])])) ?>
    <?= report_status_tag_html((string) $report['status']) ?>
    <?php if ((int) $report['unchanged'] === 1): ?><span class="tag"><?= h(t('G05', 'unchanged')) ?></span><?php endif; ?></h1>
  <?php if ($report['submitted_at'] !== null): ?><p class="note"><?= h(t('G05', 'submitted_at')) ?> <?= h(display_datetime($report['submitted_at'])) ?></p><?php endif; ?>
  <?php if ($isOwner && $report['status'] !== 'confirmed'): ?>
    <a class="button" href="<?= h(url('/reports/edit.php?period=' . rawurlencode((string) $report['period']))) ?>"><?= h(t('G05', 'edit_report')) ?></a>
  <?php endif; ?>

  <?php if ($report['status'] !== 'draft' && $reviewers): ?>
  <h2 class="section-heading"><?= h(t('G05', 'check_heading')) ?></h2>
  <ul class="list compact">
    <?php foreach ($reviewers as $r):
        $st = $r['checked_revision'] === null ? t('G05', 'unchecked') : ((int) $r['checked_revision'] < (int) $report['revision'] ? t('G05', 'updated_recheck') : t('G05', 'checked_on', ['date' => display_date((string) $r['checked_at'])])); ?>
      <li><span><?= (int) $r['is_final'] === 1 ? h(t('G05', 'final_prefix')) : '' ?><?= h($r['display_name']) ?></span><span class="<?= $r['checked_revision'] === null ? 'muted' : '' ?>"><?= h($st) ?></span></li>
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
  <?php foreach ($fields as $f): ?><?= $renderField($f) ?><?php endforeach; ?>
  <div class="view-field" id="f-0"><div class="view-label"><?= h(t('G05', 'whole_report_comments')) ?></div><?= $renderThreads(0) ?></div>
</section>

<?php if ($history): ?>
<section class="card">
  <details>
    <summary><?= h(t('G05', 'history_summary', ['count' => count($history)])) ?></summary>
    <ul class="list">
      <?php foreach ($history as $hrow): ?>
        <li><span><?= h($fieldLabel[(int) $hrow['field_id']] ?? '') ?>: <?= h(mb_strimwidth((string) ($hrow['old_value'] ?? '?'), 0, 40, '…')) ?> → <?= h(mb_strimwidth((string) ($hrow['new_value'] ?? '?'), 0, 40, '…')) ?></span>
          <span class="note"><?= h($hrow['author']) ?> <?= h(display_datetime($hrow['created_at'])) ?></span>
          <?php $proxyEdit = $proxyEditByRevision[(int) $hrow['revision']] ?? null; if ($proxyEdit !== null && $proxyEdit['actor_name'] === (string) $hrow['author']): ?>
            <span class="tag tag-open"><?= h(t('G05', 'proxy_tag')) ?></span><?php if ($proxyEdit['reason'] !== ''): ?><span class="note"><?= h(t('G05', 'reason_label')) ?> <?= h($proxyEdit['reason']) ?></span><?php endif; ?>
          <?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
  </details>
</section>
<?php endif; ?>

<?php if (!$isOwner && $isReviewer && $report['status'] !== 'draft'): ?>
<div class="sticky-actions review-actions">
  <?php if ($isExpectedReviewer): ?>
    <form method="post" action="<?= h(url('/reports/act.php')) ?>" class="inline">
      <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
      <input type="hidden" name="seq" value="<?= $next ? '1' : '0' ?>">
      <button type="submit" name="action" value="check" class="primary">
        <?= h(($myCheck !== null && (int) $myCheck['checked_revision'] >= (int) $report['revision']) ? t('G05', 'check_again') : t('G05', 'check_button')) ?></button>
    </form>
  <?php endif; ?>
  <?php if ($canProxyEdit): ?>
    <a class="button" href="<?= h(url('/reports/proxy_edit.php?id=' . $rid)) ?>"><?= h(t('G04', 'proxy_badge')) ?></a>
  <?php endif; ?>
  <?php if ($isFinal && $report['status'] === 'submitted'): ?>
    <form method="post" action="<?= h(url('/reports/act.php')) ?>" class="inline" data-confirm="<?= h(msg('confirm.confirm_report')) ?>">
      <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
      <button type="submit" name="action" value="confirm"><?= h(t('G05', 'confirm_button')) ?></button>
    </form>
  <?php elseif ($isFinal && $report['status'] === 'confirmed'): ?>
    <form method="post" action="<?= h(url('/reports/act.php')) ?>" class="inline" data-confirm="<?= h(msg('confirm.unconfirm_report')) ?>">
      <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
      <button type="submit" name="action" value="unconfirm"><?= h(t('G05', 'unconfirm_button')) ?></button>
    </form>
  <?php endif; ?>
</div>
<?php endif; ?>
