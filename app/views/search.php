<?php
?>
<section class="card">
  <p><a href="<?= h(url(PATH_INDEX)) ?>"><?= h(t('G00', 'back_home_arrow')) ?></a></p>
  <h1><?= h(t('G20', 'title')) ?></h1>
  <p class="note"><?= h($reviewableDepartmentById ? t('G20', 'lead.reviewer') : t('G20', 'lead.own')) ?></p>
  <form method="get" action="<?= h(url(PATH_REPORTS_SEARCH)) ?>" class="form search-form">
    <input type="hidden" name="search" value="1">
    <label><?= h(t('G20', 'period')) ?></label>
    <div class="filters period-range">
      <input type="month" name="from" value="<?= h($periodFrom) ?>" min="<?= h(report_oldest_kept_period()) ?>" max="<?= h(date(FORMAT_PERIOD)) ?>" aria-label="<?= h(t('G20', 'period_from')) ?>"> <?= h(t('G00', 'range_mark')) ?>
      <input type="month" name="to" value="<?= h($periodTo) ?>" min="<?= h(report_oldest_kept_period()) ?>" max="<?= h(date(FORMAT_PERIOD)) ?>" aria-label="<?= h(t('G20', 'period_to')) ?>">
    </div>
    <?php if ($reviewableDepartmentById): ?>
      <label><?= h(t('G20', 'scope')) ?></label>
      <div class="choices">
        <label class="choice"><input type="radio" name="scope" value="<?= SEARCH_SCOPE_DEPARTMENT ?>" <?= $searchScope === SEARCH_SCOPE_DEPARTMENT ? 'checked' : '' ?>> <?= h(t('G20', 'scope.department')) ?></label>
        <label class="choice"><input type="radio" name="scope" value="<?= SEARCH_SCOPE_MINE ?>" <?= $searchScope === SEARCH_SCOPE_MINE ? 'checked' : '' ?>> <?= h(t('G20', 'scope.own')) ?></label>
      </div>
    <?php else: ?>
      <input type="hidden" name="scope" value="<?= SEARCH_SCOPE_MINE ?>">
    <?php endif; ?>
    <label for="search-keyword"><?= h(t('G20', 'keyword_label')) ?></label>
    <input type="text" id="search-keyword" name="q" value="<?= h($keywordText) ?>" maxlength="<?= SEARCH_KEYWORD_MAX_LENGTH ?>" placeholder="<?= h(t('G20', 'keyword_example')) ?>">
    <button type="submit" class="primary"><?= h(t('G20', 'search_button')) ?></button>
  </form>
</section>

<?= error_list_html($errorTextList) ?>

<?php if ($searchResult !== null): ?>
<section class="card">
  <?php if (!$searchResult['resultList']): ?>
    <p><?= h_phrases(t('G20', 'no_results')) ?></p>
  <?php else: ?>
    <h2><?= h_phrases(t('G20', 'result_count', ['count' => count($searchResult['resultList'])])) ?><?= count($searchResult['resultList']) >= SEARCH_RESULT_LIMIT ? ' ' . h(t('G20', 'limit_note')) : '' ?></h2>
    <ul class="list search-result-list">
      <?php foreach ($searchResult['resultList'] as $resultItem): ?>
        <li>
          <a href="<?= h(url(PATH_REPORTS_VIEW . '?id=' . $resultItem['reportId'])) ?>"><?= h(t('G20', 'result_heading', ['name' => $resultItem['ownerName'], 'period' => $resultItem['periodLabel']])) ?></a>
          <span class="tag"><?= h($resultItem['statusLabel']) ?></span>
          <?php foreach ($resultItem['matchList'] as $matchItem): ?>
            <div class="comment-snippet"><span class="note"><?= h($matchItem['label']) ?>:</span> <?= h($matchItem['snippetText']) ?></div>
          <?php endforeach; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
<?php endif; ?>
