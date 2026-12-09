<?php
$commentTypeLabelByCode = ['request' => t('G00', 'comment_type.request'), 'confirm' => t('G00', 'comment_type.confirm'), 'note' => t('G00', 'comment_type.note')];
$threadStatusLabelByCode = ['open' => t('G00', 'thread.open'), 'answered' => t('G00', 'thread.answered'), 'resolved' => t('G00', 'thread.resolved')];
$statusFilterLabelByName = ['unresolved' => t('G18', 'filter.unresolved'), 'open' => t('G00', 'thread.open'), 'answered' => t('G00', 'thread.answered'), 'resolved' => t('G00', 'thread.resolved')];
?>
<section class="card">
  <p><a href="<?= h(url(PATH_INDEX)) ?>"><?= h(t('G00', 'back_home_arrow')) ?></a></p>
  <h1><?= h(t('G18', 'title')) ?></h1>
  <nav class="tabs">
    <?php if ($isReviewer || $tabName === 'sent'): ?>
      <a href="<?= h(url(PATH_REPORTS_COMMENTS . '?tab=sent&status=' . rawurlencode($statusFilterName))) ?>" class="<?= $tabName === 'sent' ? 'active' : '' ?>"><?= h(t('G18', 'tab.sent')) ?></a>
    <?php endif; ?>
    <a href="<?= h(url(PATH_REPORTS_COMMENTS . '?tab=received&status=' . rawurlencode($statusFilterName))) ?>" class="<?= $tabName === 'received' ? 'active' : '' ?>"><?= h(t('G18', 'tab.received')) ?></a>
  </nav>
  <form method="get" action="<?= h(url(PATH_REPORTS_COMMENTS)) ?>" class="filters">
    <input type="hidden" name="tab" value="<?= h($tabName) ?>">
    <select name="status" aria-label="<?= h(t('G18', 'status')) ?>">
      <?php foreach ($statusFilterLabelByName as $filterName => $filterLabel): ?>
        <option value="<?= h($filterName) ?>" <?= $filterName === $statusFilterName ? 'selected' : '' ?>><?= h($filterLabel) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit"><?= h(t('G18', 'show_button')) ?></button>
  </form>
  <p class="note"><?= h($tabName === 'sent' ? t('G18', 'note.answered') : t('G18', 'note.open')) ?></p>

  <?php if (!$commentItemList): ?>
    <p><?= h_phrases(t('G18', 'no_comments')) ?></p>
  <?php else: ?>
    <ul class="list comment-list">
      <?php foreach ($commentItemList as $commentItem): ?>
        <li>
          <a href="<?= h(url(PATH_REPORTS_VIEW . '?id=' . $commentItem['reportId'] . '#comment-' . $commentItem['commentId'])) ?>">
            <span class="tag <?= $commentItem['threadStatus'] === COMMENT_THREAD_OPEN ? 'tag-open' : '' ?>"><?= h($threadStatusLabelByCode[$commentItem['threadStatus']] ?? '') ?></span>
            <?= h(t('G18', 'item_heading', ['name' => $commentItem['ownerName'], 'period' => $commentItem['periodLabel'], 'target' => $commentItem['targetLabel']])) ?>
          </a>
          <span class="note">
            <?= h(t('G18', 'item_meta', ['type' => $commentTypeLabelByCode[$commentItem['commentType']] ?? '', 'author' => $commentItem['authorName'], 'time' => display_datetime($commentItem['createdAt'])])) ?>
            <?php if ($commentItem['replyCount'] > 0): ?><?= h(t('G18', 'reply_count', ['count' => (int) $commentItem['replyCount']])) ?><?php endif; ?>
          </span>
          <?php if ($commentItem['snippetText'] !== ''): ?><div class="comment-snippet"><?= h($commentItem['snippetText']) ?></div><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if (count($commentItemList) >= COMMENT_LIST_LIMIT): ?><p class="note"><?= h_phrases(t('G18', 'limit_note')) ?></p><?php endif; ?>
  <?php endif; ?>
</section>
