<?php
$nowrapColumnList = $nowrapColumnList ?? [];
$nowrapClass = function (int $columnIndex) use ($nowrapColumnList): string {
    return !empty($nowrapColumnList[$columnIndex]) ? ' class="print-nowrap"' : '';
};
?>
<section class="print-page">
  <div class="print-head">
    <p class="warn"><?= h($headerLines[0]) ?></p>
    <h1><?= h($headerLines[1]) ?></h1>
    <p class="note"><?= h($headerLines[2]) ?></p>
    <?php for ($lineIndex = EXPORT_HEADER_FIXED_LINES; $lineIndex < count($headerLines); $lineIndex++): ?>
    <p><?= h($headerLines[$lineIndex]) ?></p>
    <?php endfor; ?>
  </div>
  <p class="no-print"><button type="button" class="primary print-button"><?= h(t('G10', 'print_button')) ?></button>
    <span class="note"><?= h_phrases(t('G10', 'print_note')) ?></span></p>
  <?php if ($rows): ?>
  <table class="table print-table">
    <thead><tr><?php foreach ($header as $headerText): ?><th><?= h($headerText) ?></th><?php endforeach; ?></tr></thead>
    <tbody><?php foreach ($rows as $dataRow): ?><tr><?php foreach (array_values($dataRow) as $columnIndex => $cell): ?><td<?= $nowrapClass($columnIndex) ?>><?= nl2br(h((string) $cell)) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
  </table>
  <?php endif; ?>
</section>
