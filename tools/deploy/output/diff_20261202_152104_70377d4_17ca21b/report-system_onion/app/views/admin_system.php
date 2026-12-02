<?php
/** @var array<int, array{label: string, value: string, is_problem: bool}> $statusRowList */
$problemCount = count(array_filter($statusRowList, function (array $statusRow): bool { return $statusRow['is_problem']; }));
?>
<section class="card">
  <h1>システムの状態</h1>
  <p class="note"><?= h_phrases('サーバーに入らずに、システムの状態を確かめる画面です。「確かめる」の印が付いた行は、システム管理者に確かめを頼むか、手順書で直してください。') ?></p>
  <?php if ($problemCount > 0): ?><div class="flash flash-error" role="alert"><?= h_phrases(msg('確かめたほうがよい行が {count} つあります。', ['count' => $problemCount])) ?></div><?php endif; ?>
  <ul class="list">
    <?php foreach ($statusRowList as $statusRow): ?>
      <li<?= $statusRow['is_problem'] ? ' class="status-problem"' : '' ?>><span><?= h($statusRow['label']) ?></span><span><?= h($statusRow['value']) ?><?php if ($statusRow['is_problem']): ?> <span class="tag tag-open">確かめる</span><?php endif; ?></span></li>
    <?php endforeach; ?>
  </ul>
  <p><a href="<?= h(url('/admin/errors.php')) ?>">エラーの記録を見る</a></p>
</section>
