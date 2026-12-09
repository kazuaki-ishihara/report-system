<?php
?>
<section class="card">
  <h1>報告の様式（プレビュー）</h1>
  <p class="note"><?= h_phrases('保存はできません。') ?></p>
  <p><a href="<?= h(url('/admin/fields.php')) ?>">← 項目マスタ</a></p>
  <form class="form" action="#" method="get" data-preview="1">
    <?php foreach ($fields as $f): ?>
      <?= form_input_html($f, '', 'r[' . $f['id'] . ']', 'r_' . $f['id']) ?>
    <?php endforeach; ?>
  </form>
</section>
