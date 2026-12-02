<?php
/** @var array $user */
/** @var array|null $alert 開いている知らせ（一覧のときは null） */
/** @var array|null $alertList 見られる知らせの一覧（開いているときは null） */
/** @var bool $canHandle 部長・人財管理者として対応できる */
/** @var bool $canVote 補佐として判定できる（名前を伏せて見る） */
/** @var array{lines: array, report_label: string} $context */
/** @var array|null $tally 補佐たちの判定の数え */
/** @var string|null $myVote 自分の判定 */
$stageLabels = ['head' => '部長', 'hr' => '人財管理者'];
$escalationLabels = ['no_head' => '部長がいない課のため', 'party' => '部長が当事者のため', 'vote' => '補佐たちのアウトが過半数のため', 'days' => '7 日たっても対応がなかったため'];
?>
<section class="card">
  <h1>困った書き込みの知らせ</h1>
  <?php if ($alert === null): ?>
    <p class="note"><?= h_phrases('部長と人財管理者は、知らせのあったやり取りだけを見て、対応したら「対応した」を押します。補佐は、名前を伏せたやり取りを見て、期限までに判定します（判定しなかったときは、アウトに賛成とみなします）。') ?></p>
    <?php if (!$alertList): ?><p>知らせはありません。</p><?php endif; ?>
    <ul class="list">
      <?php foreach ((array) $alertList as $listedAlert): ?>
        <li>
          <span><a href="<?= h(url('/conduct.php?id=' . (int) $listedAlert['id'])) ?>">知らせ #<?= (int) $listedAlert['id'] ?></a>（<?= h(display_datetime((string) $listedAlert['created_at'])) ?>）</span>
          <span><?= h(CONDUCT_ALERT_REASON_LABELS[$listedAlert['reason']] ?? '') ?>／<?= $listedAlert['status'] === 'handled' ? '対応済み' : h('受け取る段: ' . ($stageLabels[$listedAlert['stage']] ?? '')) ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php else: ?>
    <p><a href="<?= h(url('/conduct.php')) ?>">← 知らせの一覧</a></p>
    <ul class="list">
      <li><span>知らせ</span><span>#<?= (int) $alert['id'] ?>（<?= h(display_datetime((string) $alert['created_at'])) ?>）</span></li>
      <li><span>理由</span><span><?= h(CONDUCT_ALERT_REASON_LABELS[$alert['reason']] ?? '') ?></span></li>
      <li><span>報告</span><span><?= h($context['report_label']) ?></span></li>
      <?php if ($canHandle): ?>
        <li><span>受け取る段</span><span><?= h(($stageLabels[$alert['stage']] ?? '') . ($alert['escalation_reason'] !== null ? '（' . ($escalationLabels[$alert['escalation_reason']] ?? '') . '）' : '')) ?></span></li>
        <li><span>状態</span><span><?= h($alert['status'] === 'handled' ? '対応済み（' . display_datetime((string) $alert['handled_at']) . '）' : '対応を待っています') ?></span></li>
      <?php endif; ?>
      <?php if ($tally !== null): ?>
        <li><span>補佐たちの判定</span><span>許容 <?= (int) $tally['allow'] ?>・アウト <?= (int) $tally['out'] ?>・まだ <?= (int) $tally['pending'] ?>（期限 <?= h(display_datetime((string) $alert['vote_due_at'])) ?>）</span></li>
      <?php endif; ?>
    </ul>
    <?php if ($canVote && !$canHandle): ?>
      <p class="note"><?= h_phrases('名前と課を伏せています（書いた人・受け取った人・ほかの人の名前など）。前後のやり取りを見て、システムとして許容できる文か、アウトかを判定してください。') ?></p>
    <?php endif; ?>
    <h2>やり取り</h2>
    <?php foreach ($context['lines'] as $contextLine): ?>
      <div class="comment">
        <strong><?= h($contextLine['author']) ?></strong> <span class="note"><?= h(display_datetime($contextLine['at'])) ?></span>
        <div class="comment-text"><?= nl2br(h($contextLine['text'])) ?></div>
        <?php if ($contextLine['history']): ?>
          <details class="comment-history"><summary>直す前の文（<?= count($contextLine['history']) ?>）</summary>
            <?php foreach ($contextLine['history'] as $historyText): ?><div class="comment-text"><?= nl2br(h($historyText)) ?></div><?php endforeach; ?>
          </details>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <?php if ($canHandle && $alert['status'] === 'open'): ?>
      <form method="post" action="<?= h(url('/conduct.php')) ?>" class="form" data-confirm="<?= h(msg('対応したことを記録します。よろしいですか？')) ?>">
        <?= form_hidden() ?><input type="hidden" name="alert_id" value="<?= (int) $alert['id'] ?>">
        <button type="submit" name="action" value="handle" class="primary">対応した</button>
      </form>
    <?php endif; ?>
    <?php if ($canVote && $myVote === null && (string) $alert['vote_due_at'] > now()): ?>
      <form method="post" action="<?= h(url('/conduct.php')) ?>" class="form">
        <?= form_hidden() ?><input type="hidden" name="alert_id" value="<?= (int) $alert['id'] ?>"><input type="hidden" name="action" value="vote">
        <div class="actions">
          <button type="submit" name="vote" value="allow">システム的許容文</button>
          <button type="submit" name="vote" value="out" class="danger">アウト</button>
        </div>
      </form>
    <?php elseif ($canVote && $myVote !== null): ?>
      <p class="note"><?= h('判定済み（' . ($myVote === 'out' ? 'アウト' : 'システム的許容文') . '）') ?></p>
    <?php endif; ?>
  <?php endif; ?>
</section>
