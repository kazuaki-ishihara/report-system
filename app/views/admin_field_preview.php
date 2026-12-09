<?php
?>
<section class="card">
  <h1><?= h(t('G12', 'preview_heading')) ?></h1>
  <p class="note"><?= h_phrases(t('G12', 'preview_note')) ?></p>
  <p><a href="<?= h(url(PATH_ADMIN_FIELDS)) ?>"><?= h(t('G12', 'back_to_fields')) ?></a></p>
  <form class="form" action="#" method="get" data-preview="1">
    <?php foreach ($fields as $field): ?>
      <?= form_input_html($field, '', 'r[' . $field['id'] . ']', 'r_' . $field['id']) ?>
    <?php endforeach; ?>
  </form>
</section>
