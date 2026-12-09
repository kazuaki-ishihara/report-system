<?php
?>
<section class="card">
  <p><a href="<?= h(url('/index.php')) ?>">← ホーム</a></p>
  <h1>検索</h1>
  <p class="note"><?= $reviewableDepartmentById ? '担当の課の報告と、自分の報告を探します。' : '自分の報告を探します。' ?></p>
  <form method="get" action="<?= h(url('/reports/search.php')) ?>" class="form search-form">
    <input type="hidden" name="search" value="1">
    <label>対象月</label>
    <div class="filters period-range">
      <input type="month" name="from" value="<?= h($periodFrom) ?>" min="<?= h(report_oldest_kept_period()) ?>" max="<?= h(date('Y-m')) ?>" aria-label="対象月の始め"> 〜
      <input type="month" name="to" value="<?= h($periodTo) ?>" min="<?= h(report_oldest_kept_period()) ?>" max="<?= h(date('Y-m')) ?>" aria-label="対象月の終わり">
    </div>
    <?php if ($reviewableDepartmentById): ?>
      <label>探す範囲</label>
      <div class="choices">
        <label class="choice"><input type="radio" name="scope" value="department" <?= $searchScope === 'department' ? 'checked' : '' ?>> 担当の課の報告</label>
        <label class="choice"><input type="radio" name="scope" value="mine" <?= $searchScope === 'mine' ? 'checked' : '' ?>> 自分の報告</label>
      </div>
    <?php else: ?>
      <input type="hidden" name="scope" value="mine">
    <?php endif; ?>
    <label for="search-keyword">キーワード（50 文字まで）</label>
    <input type="text" id="search-keyword" name="q" value="<?= h($keywordText) ?>" maxlength="50" placeholder="例: 在庫">
    <button type="submit" class="primary">探す</button>
  </form>
</section>

<?php foreach ($errorTextList as $errorText): ?>
  <div class="flash flash-error" role="alert"><?= h_lines($errorText) ?></div>
<?php endforeach; ?>

<?php if ($searchResult !== null): ?>
<section class="card">
  <?php if (!$searchResult['resultList']): ?>
    <p><?= h_phrases(msg('該当する報告はありません。')) ?></p>
  <?php else: ?>
    <h2><?= h_phrases(msg('{count} 件', ['count' => count($searchResult['resultList'])])) ?><?= count($searchResult['resultList']) >= 200 ? ' ' . h(msg('（200 件まで出しています。条件を足して絞ってください）')) : '' ?></h2>
    <ul class="list search-result-list">
      <?php foreach ($searchResult['resultList'] as $resultItem): ?>
        <li>
          <a href="<?= h(url('/reports/view.php?id=' . $resultItem['reportId'])) ?>"><?= h($resultItem['ownerName']) ?>さん <?= h($resultItem['periodLabel']) ?></a>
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
