<?php
/** @var array $report */
/** @var array $owner */
/** @var bool $isOwner */
/** @var bool $isReviewer 確認者としてこの報告を見られるか */
/** @var bool $isExpectedReviewer チェックを求められている確認者か（チェックのボタンを出す） */
/** @var bool $isFinal */
/** @var bool $canRestricted */
/** @var array $fields */
/** @var array $values */
/** @var array $blocks */
/** @var array $reviewers */
/** @var array|null $myCheck */
/** @var array $changedKeys */
/** @var array $threads */
/** @var array $history */
/** @var bool $canComment */
$rid = (int) $report['id'];
$uid = (int) $user['id'];
$typeLabels = ['request' => '追加情報の依頼', 'confirm' => '認識の確認', 'note' => '連絡'];
/** @var array|null $conductRetry 困った書き込みで止めた・警告したコメントの書き直し（K-083） */
/** @var array<int, bool> $reportedCommentIdSet 本人が困る文として知らせたコメント（K-083 の第 2 段） */
$stateLabels = ['open' => '回答待ち', 'answered' => '回答あり', 'resolved' => '解決'];
$fieldLabel = [];
foreach ($fields as $f) {
    $fieldLabel[$f['id']] = $f['label'];
}

/** 1 つの対象（項目または報告全体）のコメント欄 */
/** @var array<int, array{id: int|string, body: string}> $commentTemplateList 報告の課のコメントの定型文（G-19） */
/** @var array<int, array{id: int|string, body: string}> $personalCommentTemplateList 自分の定型文（G-19） */
/** コメントの「直しました」の印と、書いた人が直す欄（G-05 §6） */
$renderCommentEdit = function (array $commentRow) use ($rid, $uid, $report, $isOwner, $reportedCommentIdSet): string {
    ob_start();
    if ($isOwner && ($commentRow['text'] !== null || $commentRow['deleted_text'] !== null) && (int) $commentRow['user_id'] !== $uid && conduct_alert_is_supported()) {
        // 受け取った本人が「この文は困る」と知らせる（K-083 の第 2 段。相手には知らせない）
        if (isset($reportedCommentIdSet[(int) $commentRow['id']])) {
            ?><span class="note conduct-reported"><?= h_phrases(msg('（この文は、困る文として知らせてあります）')) ?></span><?php
        } else {
            ?>
            <form method="post" action="<?= h(url('/reports/act.php')) ?>" class="inline conduct-report-form" data-confirm="<?= h(msg('このコメントを、困る文として部長（部長がいなければ人財管理部）に知らせます。相手には知らせません。よろしいですか？')) ?>">
              <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
              <input type="hidden" name="comment_id" value="<?= (int) $commentRow['id'] ?>">
              <button type="submit" name="action" value="conduct_report" class="small">この文は困る（知らせる）</button>
            </form>
            <?php
        }
    }
    if ($commentRow['text'] !== null && ($commentRow['edited_at'] ?? null) !== null) {
        ?><span class="note comment-edited"><?= h_phrases(msg('（{time} に直しました）', ['time' => display_datetime((string) $commentRow['edited_at'])])) ?></span><?php
    }
    if (!empty($commentRow['history'])) {
        // 直す前の文（証拠。K-083。見られる人はだれでも見られる）
        ?>
        <details class="comment-history">
          <summary>直す前の文（<?= count($commentRow['history']) ?>）</summary>
          <?php foreach ($commentRow['history'] as $historyEntry): ?>
            <div class="comment-history-entry"><span class="note"><?= h(display_datetime($historyEntry['edited_at'])) ?> に直す前</span><div class="comment-text"><?= nl2br(h($historyEntry['text'])) ?></div></div>
          <?php endforeach; ?>
        </details>
        <?php
    }
    if ($commentRow['text'] !== null && (int) $commentRow['user_id'] === $uid) {
        ?>
        <details class="comment-edit-form">
          <summary>直す</summary>
          <form method="post" action="<?= h(url('/reports/act.php')) ?>" class="form">
            <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
            <input type="hidden" name="comment_id" value="<?= (int) $commentRow['id'] ?>">
            <?php
            // 型の前のコメントは、今の本文を最初の欄に入れて、型を選んで書き直す（K-083）
            $editSide = (int) $commentRow['user_id'] === (int) $report['user_id'] ? 'owner' : 'reviewer';
            $editParts = $commentRow['parts'] ?: [REPORT_COMMENT_FORMS[report_comment_forms_for($editSide)[0]][3][0][0] => (string) $commentRow['text']];
            ?>
            <?= report_comment_form_fields_html($editSide, (string) $commentRow['comment_form'], $editParts, 'edit' . (int) $commentRow['id'], (string) $commentRow['comment_form'] !== '') ?>
            <button type="submit" name="action" value="comment_edit">直したものを保存する</button>
          </form>
        </details>
        <?php
    }
    return (string) ob_get_clean();
};
$renderThreads = function (int $rpId, int $fid) use ($threads, $typeLabels, $stateLabels, $rid, $uid, $user, $isOwner, $isFinal, $canComment, $report, $commentTemplateList, $personalCommentTemplateList, $renderCommentEdit): string {
    $key = $rpId . ':' . $fid;
    ob_start();
    foreach ($threads[$key] ?? [] as $t) {
        $hd = $t['head'];
        $canResolve = (int) $hd['user_id'] === $uid || $isFinal;
        ?>
        <div class="thread" id="comment-<?= (int) $hd['id'] ?>">
          <div class="comment">
            <span class="tag"><?= h(isset(REPORT_COMMENT_FORMS[(string) $hd['comment_form']]) ? REPORT_COMMENT_FORMS[(string) $hd['comment_form']][0] : ($typeLabels[$hd['comment_type']] ?? '')) ?></span>
            <?php if ($hd['thread_status'] !== null): ?><span class="tag tag-<?= h($hd['thread_status']) ?>"><?= h($stateLabels[$hd['thread_status']]) ?></span><?php endif; ?>
            <strong><?= h($hd['author']) ?></strong> <span class="note"><?= h(display_datetime($hd['created_at'])) ?></span>
            <div class="comment-text"><?= $hd['text'] === null ? '<span class="muted">（削除されました）</span>' : nl2br(h($hd['text'])) ?></div>
            <?php if ($hd['deleted_text'] !== null): ?>
              <details class="comment-deleted"><summary>削除された文を見る</summary><div class="comment-text"><?= nl2br(h($hd['deleted_text'])) ?></div></details>
            <?php endif; ?>
            <?= $renderCommentEdit($hd) ?>
          </div>
          <?php foreach ($t['replies'] as $r): ?>
            <div class="comment reply" id="comment-<?= (int) $r['id'] ?>">
              <strong><?= h($r['author']) ?></strong> <span class="note"><?= h(display_datetime($r['created_at'])) ?></span>
              <div class="comment-text"><?= $r['text'] === null ? '<span class="muted">（削除されました）</span>' : nl2br(h($r['text'])) ?></div>
            <?php if ($r['deleted_text'] !== null): ?>
              <details class="comment-deleted"><summary>削除された文を見る</summary><div class="comment-text"><?= nl2br(h($r['deleted_text'])) ?></div></details>
            <?php endif; ?>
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
              <?= report_comment_form_fields_html($isOwner ? 'owner' : 'reviewer', '', [], 'reply' . (int) $hd['id']) ?>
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
            <input type="hidden" name="field_id" value="<?= $fid ?>"><input type="hidden" name="report_project_id" value="<?= $rpId ?>">
            <?php if ($commentTemplateList || $personalCommentTemplateList): ?>
              <select class="comment-template-select" aria-label="定型文を選ぶ">
                <option value="">定型文を選ぶ（最後に入力した欄に入ります）</option>
                <?php foreach (['課の定型文' => $commentTemplateList, '自分の定型文' => $personalCommentTemplateList] as $templateGroupLabel => $templateGroupList): if (!$templateGroupList) { continue; } ?>
                  <optgroup label="<?= h($templateGroupLabel) ?>">
                    <?php foreach ($templateGroupList as $commentTemplate): ?>
                      <option value="<?= h($commentTemplate['body']) ?>"><?= h(mb_strimwidth(str_replace("\n", ' ', $commentTemplate['body']), 0, 60, '…', 'UTF-8')) ?></option>
                    <?php endforeach; ?>
                  </optgroup>
                <?php endforeach; ?>
              </select>
            <?php endif; ?>
            <?= report_comment_form_fields_html('reviewer', '', [], 'new' . $rpId . '_' . $fid) ?>
            <button type="submit" name="action" value="comment">コメントする</button>
          </form>
        </details>
        <?php
    }
    return (string) ob_get_clean();
};

/** 1 つの項目の表示 */
/** @var array $previousComparison 前月との比べ（report_previous_comparison() の戻り値） */
$projectIdByReportProjectId = [0 => 0];   // 報告の案件ブロックの ID => 案件 ID（前月と案件で対応させる）
foreach ($blocks as $viewBlock) {
    $projectIdByReportProjectId[(int) $viewBlock['id']] = (int) $viewBlock['project_id'];
}
$renderField = function (array $f, int $rpId) use ($values, $canRestricted, $changedKeys, $isOwner, $renderThreads, $report, $previousComparison, $projectIdByReportProjectId): string {
    $v = $values[$rpId][$f['id']] ?? ['value' => '', 'warning' => false];
    $hidden = $f['conf'] === 'restricted' && !$canRestricted;
    $purged = $report['free_text_purged_at'] !== null && form_is_free_text($f);
    $html = '<div class="view-field" id="f-' . $rpId . '-' . (int) $f['id'] . '"><div class="view-label">' . form_badges(array_merge($f, ['required' => false])) . h($f['label']);
    if (isset($changedKeys[$rpId . ':' . $f['id']])) {
        $html .= ' <span class="tag tag-changed">更新あり</span>';
    }
    if (!$isOwner && !$hidden && $v['warning']) {
        $html .= ' <span class="tag tag-warning">注意: 客先名の可能性</span>';
    }
    $html .= '</div><div class="view-value">';
    if ($hidden) {
        $html .= '<span class="muted">（限定のため表示しません）</span>';
    } elseif ($purged) {
        $html .= '<span class="muted">（保管期限を過ぎたため削除しました）</span>';
    } else {
        $html .= form_display_html($f, $v['value']);
    }
    $html .= '</div>';
    if (!$hidden && !$purged) {
        $html .= report_previous_value_html($previousComparison, $f, $projectIdByReportProjectId[$rpId] ?? -1, (string) ($v['value'] ?? ''));
    }
    if (!$hidden) {
        $html .= $renderThreads($rpId, (int) $f['id']);
    }
    return $html . '</div>';
};
$blockFields = array_values(array_filter($fields, function ($f) { return $f['scope'] === 'project' && $f['type'] !== 'project'; }));
$reportFields = array_values(array_filter($fields, function ($f) { return $f['scope'] === 'report'; }));
?>
<?php if ($conductRetry !== null): ?>
<section class="card conduct-retry" id="conduct-retry">
  <div class="flash flash-error" role="alert">
    <?php foreach ($conductRetry['messages'] as $retryMessage): ?><p><?= h_phrases((string) $retryMessage) ?></p><?php endforeach; ?>
  </div>
  <h2>書き直す</h2>
  <form method="post" action="<?= h(url('/reports/act.php')) ?>" class="form">
    <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
    <input type="hidden" name="action" value="<?= h((string) $conductRetry['action']) ?>">
    <?php foreach (['field_id' => 'field_id', 'rp' => 'report_project_id', 'parent_id' => 'parent_id', 'comment_id' => 'comment_id'] as $retryKey => $retryFieldName): if (!isset($conductRetry[$retryKey])) { continue; } ?>
      <input type="hidden" name="<?= h($retryFieldName) ?>" value="<?= (int) $conductRetry[$retryKey] ?>">
    <?php endforeach; ?>
    <?= report_comment_form_fields_html((string) $conductRetry['side'], (string) $conductRetry['form'], (array) $conductRetry['parts'], 'retry', $conductRetry['action'] === 'comment_edit') ?>
    <button type="submit" class="primary">送る</button>
  </form>
</section>
<?php endif; ?>
<section class="card">
  <p><a href="<?= h(url('/index.php')) ?>">← ホーム</a></p>
  <h1><?= h($owner['display_name']) ?>さん <?= h(period_label((string) $report['period'])) ?>
    <?= report_status_tag_html((string) $report['status']) ?>
    <?php if ((int) $report['is_legacy'] === 1): ?><span class="tag">移行データ</span><?php endif; ?>
    <?php if ((int) $report['unchanged'] === 1): ?><span class="tag">前月から変更なし</span><?php endif; ?></h1>
  <?php if ($report['submitted_at'] !== null): ?><p class="note">提出 <?= h(display_datetime($report['submitted_at'])) ?></p><?php endif; ?>
  <?php if ($isOwner && $report['status'] !== 'confirmed' && (int) $report['is_legacy'] === 0): ?>
    <?php if (report_period_editable((string) $report['period'])): ?>
      <a class="button" href="<?= h(url('/reports/edit.php?period=' . rawurlencode((string) $report['period']))) ?>">編集する</a>
    <?php else: ?>
      <p class="note"><?= h_phrases('編集できるのは当月と過去 3 か月までの報告です。') ?></p>
      <?php if ($report['status'] === 'draft'): ?>
        <form method="post" action="<?= h(url('/reports/save.php')) ?>" class="inline" data-confirm="<?= h(msg('この下書きを削除します。よろしいですか？')) ?>">
          <?= form_hidden() ?>
          <input type="hidden" name="period" value="<?= h((string) $report['period']) ?>">
          <button type="submit" name="action" value="delete" class="danger">下書きを削除</button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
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

<?php
$currentProjectIdList = array_map(function (array $viewBlock): int { return (int) $viewBlock['project_id']; }, $blocks);
$droppedPreviousProjectCodeList = $previousComparison['previousReport'] === null ? [] : array_values(array_diff_key(
    $previousComparison['previousProjectCodeById'], array_flip($currentProjectIdList)
));
?>
<?php if ($previousComparison['previousReport'] !== null): ?>
<section class="card previous-summary">
  <p class="note"><?= h_phrases(msg('{period}の報告と比べて、変わった項目に「前月から変更」と前月の値を出しています。', ['period' => $previousComparison['previousPeriodLabel']])) ?></p>
  <?php if ($droppedPreviousProjectCodeList): ?>
    <p><?= h_phrases(msg('{period}にあって今回ない案件: {codes}', ['period' => $previousComparison['previousPeriodLabel'], 'codes' => implode('、', $droppedPreviousProjectCodeList)])) ?></p>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php foreach ($blocks as $i => $b): ?>
<section class="card">
  <h2>案件 <?= $i + 1 ?>: <?= h($b['code']) ?><?= $b['alias'] !== '' ? ' <span class="note">' . h($b['alias']) . '</span>' : '' ?>
    <?php if ($previousComparison['previousReport'] !== null && !isset($previousComparison['previousProjectCodeById'][(int) $b['project_id']])): ?><span class="tag tag-changed"><?= h_phrases(msg('前月にない案件')) ?></span><?php endif; ?></h2>
  <?php foreach ($blockFields as $f): ?><?= $renderField($f, (int) $b['id']) ?><?php endforeach; ?>
</section>
<?php endforeach; ?>

<section class="card">
  <h2>報告全体</h2>
  <?php foreach ($reportFields as $f): ?><?= $renderField($f, 0) ?><?php endforeach; ?>
  <div class="view-field" id="f-0-0"><div class="view-label">報告全体へのコメント</div><?= $renderThreads(0, 0) ?></div>
</section>

<?php if ($history): ?>
<section class="card">
  <details>
    <summary>変更履歴（<?= count($history) ?>件）</summary>
    <ul class="list">
      <?php foreach ($history as $hrow): ?>
        <li><span><?= h($fieldLabel[(int) $hrow['field_id']] ?? '') ?>: <?= h(mb_strimwidth((string) ($hrow['old_value'] ?? '?'), 0, 40, '…')) ?> → <?= h(mb_strimwidth((string) ($hrow['new_value'] ?? '?'), 0, 40, '…')) ?></span>
          <span class="note"><?= h($hrow['author']) ?> <?= h(display_datetime($hrow['created_at'])) ?></span></li>
      <?php endforeach; ?>
    </ul>
  </details>
</section>
<?php endif; ?>

<?php if (!$isOwner && $report['status'] !== 'draft'): ?>
<div class="sticky-actions review-actions">
  <?php if ($isExpectedReviewer): ?>
    <form method="post" action="<?= h(url('/reports/act.php')) ?>" class="inline">
      <?= form_hidden() ?><input type="hidden" name="report_id" value="<?= $rid ?>">
      <input type="hidden" name="seq" value="<?= $next ? '1' : '0' ?>">
      <button type="submit" name="action" value="check" class="primary">
        <?= ($myCheck !== null && (int) $myCheck['checked_revision'] >= (int) $report['revision']) ? 'チェック済み（もう一度付ける）' : 'チェック済みにする' ?></button>
    </form>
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
