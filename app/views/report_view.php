<?php
$rid = (int) $report['id'];
$uid = (int) $user['id'];
$typeLabels = REPORT_COMMENT_TYPE_LABELS;
$stateLabels = ['open' => '回答待ち', 'answered' => '回答あり', 'resolved' => '解決'];
$fieldLabel = [];
foreach ($fields as $f) {
    $fieldLabel[$f['id']] = $f['label'];
}

$renderCommentEdit = function (array $commentRow) use ($rid, $uid): string {
    ob_start();
    if ($commentRow['text'] !== null && ($commentRow['edited_at'] ?? null) !== null) {
        ?><span class="note comment-edited"><?= h_phrases(msg('（{time} に直しました）', ['time' => display_datetime((string) $commentRow['edited_at'])])) ?></span><?php
    }
    if ($commentRow['text'] !== null && (int) $commentRow['user_id'] === $uid) {
        ?>
        <details class="comment-edit-form">
          <summary>直す</summary>
          <form method="post" action="<?= h(url('/reports/act.php')) ?>" class="form">
            <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
            <input type="hidden" name="comment_id" value="<?= (int) $commentRow['id'] ?>">
            <textarea name="comment" maxlength="<?= REPORT_COMMENT_MAX_LENGTH ?>" required aria-label="コメントを直す"><?= h((string) $commentRow['text']) ?></textarea>
            <button type="submit" name="action" value="comment_edit">直したものを保存する</button>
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
    $html = '<select class="comment-template-select" aria-label="定型文を選ぶ"><option value="">定型文を選ぶ（本文に入ります）</option>';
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
            <div class="comment-text"><?= $hd['text'] === null ? '<span class="muted">（削除されました）</span>' : nl2br(h($hd['text'])) ?></div>
            <?= $renderCommentEdit($hd) ?>
          </div>
          <?php foreach ($t['replies'] as $r): ?>
            <div class="comment reply" id="comment-<?= (int) $r['id'] ?>">
              <strong><?= h($r['author']) ?></strong> <span class="note"><?= h(display_datetime($r['created_at'])) ?></span>
              <div class="comment-text"><?= $r['text'] === null ? '<span class="muted">（削除されました）</span>' : nl2br(h($r['text'])) ?></div>
              <?= $renderCommentEdit($r) ?>
              <?php if ($r['text'] !== null && (int) $r['user_id'] === $uid): ?>
                <form method="post" action="<?= h(url('/reports/act.php')) ?>" class="inline" data-confirm="<?= h(msg('このコメントを削除します。よろしいですか？')) ?>">
                  <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
                  <input type="hidden" name="comment_id" value="<?= (int) $r['id'] ?>">
                  <button type="submit" name="action" value="comment_delete" class="small">削除</button>
                </form>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
          <?php if ($report['status'] !== 'draft'): ?>
          <details class="reply-form">
            <summary>返信<?= $canResolve && $hd['thread_status'] !== null ? '・解決' : '' ?></summary>
            <form method="post" action="<?= h(url('/reports/act.php')) ?>" class="form">
              <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
              <input type="hidden" name="parent_id" value="<?= (int) $hd['id'] ?>">
              <?= $renderTemplateSelect() ?>
              <textarea name="comment" maxlength="<?= REPORT_COMMENT_MAX_LENGTH ?>" aria-label="返信"></textarea>
              <button type="submit" name="action" value="reply">返信する</button>
              <?php if ($canResolve && $hd['thread_status'] === 'resolved'): ?>
                <button type="submit" name="action" value="reopen" formnovalidate>回答待ちに戻す</button>
              <?php elseif ($canResolve && $hd['thread_status'] !== null): ?>
                <button type="submit" name="action" value="resolve" formnovalidate>解決にする</button>
              <?php endif; ?>
              <?php if ($hd['text'] !== null && (int) $hd['user_id'] === $uid): ?>
                <button type="submit" name="action" value="comment_delete" formnovalidate class="danger" data-confirm="<?= h(msg('このコメントを削除します。よろしいですか？')) ?>">削除</button>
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
          <summary>＋ コメント</summary>
          <form method="post" action="<?= h(url('/reports/act.php')) ?>" class="form">
            <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
            <input type="hidden" name="field_id" value="<?= $fid ?>">
            <select name="comment_type" aria-label="コメントの種類">
              <option value="request">追加情報の依頼（回答を求める）</option>
              <option value="confirm">認識の確認（回答を求める）</option>
              <option value="note">連絡（返答不要）</option>
            </select>
            <?= $renderTemplateSelect() ?>
            <textarea name="comment" maxlength="<?= REPORT_COMMENT_MAX_LENGTH ?>" required aria-label="コメント"></textarea>
            <button type="submit" name="action" value="comment">コメントする</button>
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
        $html .= ' <span class="tag tag-changed">更新あり</span>';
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
  <p><a href="<?= h(url('/index.php')) ?>">← ホーム</a></p>
  <h1><?= h($owner['display_name']) ?>さん <?= h(period_label((string) $report['period'])) ?>
    <?= report_status_tag_html((string) $report['status']) ?>
    <?php if ((int) $report['unchanged'] === 1): ?><span class="tag">前月から変更なし</span><?php endif; ?></h1>
  <?php if ($report['submitted_at'] !== null): ?><p class="note">提出 <?= h(display_datetime($report['submitted_at'])) ?></p><?php endif; ?>
  <?php if ($isOwner && $report['status'] !== 'confirmed'): ?>
    <a class="button" href="<?= h(url('/reports/edit.php?period=' . rawurlencode((string) $report['period']))) ?>">編集する</a>
  <?php endif; ?>

  <?php if ($report['status'] !== 'draft' && $reviewers): ?>
  <h2 class="section-heading">チェック</h2>
  <ul class="list compact">
    <?php foreach ($reviewers as $r):
        $st = $r['checked_revision'] === null ? '未チェック' : ((int) $r['checked_revision'] < (int) $report['revision'] ? '更新あり（再確認待ち）' : 'チェック済み ' . display_date((string) $r['checked_at'])); ?>
      <li><span><?= (int) $r['is_final'] === 1 ? '課長 ' : '' ?><?= h($r['display_name']) ?></span><span class="<?= $r['checked_revision'] === null ? 'muted' : '' ?>"><?= h($st) ?></span></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

<?php if ($previousComparison['previousReport'] !== null): ?>
<section class="card previous-summary">
  <p class="note"><?= h_phrases(msg('前月から変わった項目に、前月の値を出しています。')) ?></p>
</section>
<?php endif; ?>

<section class="card">
  <h2>報告</h2>
  <?php foreach ($fields as $f): ?><?= $renderField($f) ?><?php endforeach; ?>
  <div class="view-field" id="f-0"><div class="view-label">報告全体へのコメント</div><?= $renderThreads(0) ?></div>
</section>

<?php if ($history): ?>
<section class="card">
  <details>
    <summary>変更履歴（<?= count($history) ?>件）</summary>
    <ul class="list">
      <?php foreach ($history as $hrow): ?>
        <li><span><?= h($fieldLabel[(int) $hrow['field_id']] ?? '') ?>: <?= h(mb_strimwidth((string) ($hrow['old_value'] ?? '?'), 0, 40, '…')) ?> → <?= h(mb_strimwidth((string) ($hrow['new_value'] ?? '?'), 0, 40, '…')) ?></span>
          <span class="note"><?= h($hrow['author']) ?> <?= h(display_datetime($hrow['created_at'])) ?></span>
          <?php $proxyEdit = $proxyEditByRevision[(int) $hrow['revision']] ?? null; if ($proxyEdit !== null && $proxyEdit['actor_name'] === (string) $hrow['author']): ?>
            <span class="tag tag-open">課長の代理</span><?php if ($proxyEdit['reason'] !== ''): ?><span class="note">理由: <?= h($proxyEdit['reason']) ?></span><?php endif; ?>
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
        <?= ($myCheck !== null && (int) $myCheck['checked_revision'] >= (int) $report['revision']) ? 'チェック済み（もう一度付ける）' : 'チェック済みにする' ?></button>
    </form>
  <?php endif; ?>
  <?php if ($canProxyEdit): ?>
    <a class="button" href="<?= h(url('/reports/proxy_edit.php?id=' . $rid)) ?>">課長の代理で直す</a>
  <?php endif; ?>
  <?php if ($isFinal && $report['status'] === 'submitted'): ?>
    <form method="post" action="<?= h(url('/reports/act.php')) ?>" class="inline" data-confirm="<?= h(msg('確認を完了にします。完了すると本人は変更できなくなります。よろしいですか？')) ?>">
      <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
      <button type="submit" name="action" value="confirm">確認を完了にする</button>
    </form>
  <?php elseif ($isFinal && $report['status'] === 'confirmed'): ?>
    <form method="post" action="<?= h(url('/reports/act.php')) ?>" class="inline" data-confirm="<?= h(msg('確認完了を取り消して提出済みに戻します。よろしいですか？')) ?>">
      <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
      <button type="submit" name="action" value="unconfirm">確認完了を取り消す</button>
    </form>
  <?php endif; ?>
</div>
<?php endif; ?>
