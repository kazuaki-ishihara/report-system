<?php
/** @var array<int, array<string, mixed>> $mySheetList */
/** @var array<int, array{department_name: string, sheets: array<int, array<string, mixed>>}> $memberSheets */
/** @var array<string, string> $fieldScopes 項目マスタを開ける区分（common・課 ID => 表示名） */
?>
<section class="card">
  <h1>業務の振り返り</h1>
  <p class="note"><?= h_phrases(msg('これまでの業務（技術力・業務への貢献・今後期待できる役割）を振り返って書き、課長・課長代理に提出します。提出すると、課長・課長代理が読んで返事をします。見られるのは、本人・その課の課長・課長代理（一般・主任の分）だけです。')) ?></p>
  <p class="note"><?= h_phrases(msg('振り返りは、業務の評価、お客様への業務の説明・提案の資料の作成に使います。')) ?></p>
  <p><a class="button" href="<?= h(url('/reflection/edit.php?new=1')) ?>">新しい振り返りを書く</a></p>
  <h2>自分の振り返り</h2>
  <?php if (!$mySheetList): ?><p class="note"><?= h_phrases(msg('振り返りはまだありません。')) ?></p><?php endif; ?>
  <ul class="list">
    <?php foreach ($mySheetList as $mySheet): ?>
      <li><a href="<?= h(url('/reflection/edit.php?id=' . (int) $mySheet['id'])) ?>"><?= h(display_datetime((string) $mySheet['created_at'])) ?> に作成</a>
        <span><span class="tag"><?= h(TANKA_STATUS_LABELS[$mySheet['status']] ?? (string) $mySheet['status']) ?></span><?= $mySheet['submitted_at'] !== null ? ' ' . h(display_datetime((string) $mySheet['submitted_at'])) . ' に提出' : '' ?><?= $mySheet['has_reply'] ? ' <span class="tag">返事あり</span>' : '' ?></span></li>
    <?php endforeach; ?>
  </ul>
</section>

<?php foreach ($memberSheets as $departmentOverview): ?>
<section class="card">
  <h2><?= h($departmentOverview['department_name']) ?> の振り返り（提出済み）</h2>
  <?php if (!$departmentOverview['sheets']): ?><p class="note"><?= h_phrases(msg('提出された振り返りはありません。')) ?></p><?php endif; ?>
  <ul class="list">
    <?php foreach ($departmentOverview['sheets'] as $memberSheet): ?>
      <li><a href="<?= h(url('/reflection/edit.php?id=' . (int) $memberSheet['id'])) ?>"><?= h((string) $memberSheet['display_name']) ?></a>
        <span><?= h(display_datetime((string) $memberSheet['submitted_at'])) ?> に提出 <?= $memberSheet['has_reply'] ? '<span class="tag">返事済み</span>' : '<span class="tag tag-open">返事をしていない</span>' ?></span></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endforeach; ?>

<?php if ($fieldScopes): ?>
<section class="card">
  <h2>項目マスタ</h2>
  <p class="note"><?= h_phrases(msg('振り返りの欄の「入力する／しない」「必須」を変えたり、項目を足したりします。共通項目は管理者、課別項目は課長・項目管理者が変えます。')) ?></p>
  <ul class="list">
    <?php foreach ($fieldScopes as $scopeKey => $scopeLabel): ?>
      <li><a href="<?= h(url('/reflection/fields.php?dept=' . $scopeKey)) ?>"><?= h($scopeLabel) ?> の項目</a></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
