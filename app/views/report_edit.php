<?php
$status = $report['status'] ?? null;
$isProxy = $proxyContext !== null;
$isDraft = $status === null || $status === 'draft';
$err = function (string $k) use ($errors): ?string { return $errors[$k] ?? null; };
?>
<section class="card">
  <?php if ($isProxy): ?>
  <p><a href="<?= h(url('/reports/view.php?id=' . (int) $report['id'])) ?>">← 報告の詳細に戻る</a></p>
  <h1><?= h((string) $proxyContext['owner']['display_name']) ?> さんの<?= h(period_label($period)) ?>の報告 <?= report_status_tag_html($status) ?> <span class="tag tag-open">課長の代理で直す</span></h1>
  <?php else: ?>
  <p><a href="<?= h(url('/index.php')) ?>">← ホーム</a></p>
  <h1><?= h(period_label($period)) ?>の報告 <?= report_status_tag_html($status) ?></h1>
  <?php endif; ?>
  <?php foreach ($notices as $n): ?>
    <div class="flash flash-info edit-notice"><?= h_lines($n) ?></div>
  <?php endforeach; ?>
  <?php if ($errors): ?>
    <div class="flash flash-error" role="alert"><?= h_lines($errors['general'] ?? '直す必要がある項目があります。') ?></div>
  <?php endif; ?>
  <?php if ($isDraft && !empty($state['carry_from']) && !$isProxy): ?>
    <form method="post" action="<?= h(url('/reports/save.php')) ?>" class="unchanged-box"
          data-confirm="<?= h($status === 'draft' ? msg('前月と同じ内容で提出します。よろしいですか？') : msg('前月と同じ内容で提出します。よろしいですか？')) ?>">
      <?= form_hidden() ?>
      <input type="hidden" name="period" value="<?= h($period) ?>">
      <p><?= h_phrases('前月から変更がない場合は、このボタンで提出できます（入力は不要です）。') ?></p>
      <button type="submit" name="action" value="unchanged" class="primary big">前月から変更なしで提出</button>
    </form>
  <?php endif; ?>
  <?php if ($isDraft && $copySources): ?>
    <form method="get" action="<?= h(url('/reports/edit.php')) ?>" class="copy-box"
          data-confirm="<?= h(msg('選んだ報告の内容を写します。よろしいですか？')) ?>">
      <input type="hidden" name="period" value="<?= h($period) ?>">
      <label for="copy_from">過去の報告の内容を写す</label>
      <select id="copy_from" name="copy_from">
        <?php foreach ($copySources as $copySourceReport): ?>
          <option value="<?= (int) $copySourceReport['id'] ?>" <?= (int) $copySourceReport['id'] === (int) ($state['copy_from'] ?? 0) ? 'selected' : '' ?>><?= h(period_label((string) $copySourceReport['period']) . '（' . report_status_label((string) $copySourceReport['status']) . '）') ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit">写す</button>
      <p class="note"><?= h_phrases('選んだ報告の内容に置き換えます。') ?></p>
    </form>
  <?php endif; ?>
  <?php if ($status === 'submitted' && !$isProxy): ?>
    <p class="note"><?= h_phrases('提出済みです。直して「保存」すれば、もう一度提出する必要はありません。') ?></p>
  <?php endif; ?>

  <form method="post" action="<?= h(url('/reports/save.php')) ?>" class="form report-form" id="report-form"
        data-autosave="<?= $isDraft ? '1' : '0' ?>" data-leave-warn="1"
        data-unsaved="<?= ($errors || !empty($state['copy_from']) || !empty($state['unsaved'])) ? '1' : '0' ?>">
    <?= form_hidden() ?>
    <input type="hidden" name="period" value="<?= h($period) ?>">
    <?php if ($isProxy): ?><input type="hidden" name="proxy_report_id" value="<?= (int) $report['id'] ?>"><?php endif; ?>
    <?php if (!empty($state['copy_from'])): ?><input type="hidden" name="copy_from" value="<?= (int) $state['copy_from'] ?>"><?php endif; ?>

    <?php if ($fields): ?>
      <fieldset class="block" data-scope="report">
        <legend>報告</legend>
        <p class="note"><?= h_phrases('どの項目も空欄のまま提出できます。') ?></p>
        <?php foreach ($fields as $f): $k = 'r_' . $f['id']; ?>
          <?= form_input_html($f, (string) ($state['report'][$f['id']] ?? ''), 'r[' . $f['id'] . ']', $k, $err($k)) ?>
          <?= report_previous_value_html($previousComparison, $f, (string) ($state['report'][$f['id']] ?? '')) ?>
        <?php endforeach; ?>
      </fieldset>
    <?php endif; ?>

    <p class="note autosave-status" aria-live="polite"></p>
    <div class="wizard-nav" hidden>
      <p class="wizard-progress" aria-live="polite"></p>
      <p class="field-error wizard-message" aria-live="assertive" hidden></p>
      <div class="wizard-buttons">
        <button type="button" class="wizard-prev">戻る</button>
        <button type="button" class="wizard-next primary">次へ</button>
      </div>
    </div>
    <p class="wizard-mode-switch" hidden><button type="button" class="link-button wizard-toggle"></button></p>
    <div class="sticky-actions">
      <?php if ($isProxy): ?>
        <label for="proxy_reason" class="proxy-reason-label">直した理由（任意。<?= REPORT_PROXY_REASON_MAX_LENGTH ?> 文字まで。本人のホームと変更の履歴に出ます）</label>
        <input id="proxy_reason" name="proxy_reason" type="text" maxlength="<?= REPORT_PROXY_REASON_MAX_LENGTH ?>" value="<?= h((string) $proxyContext['reason']) ?>">
        <?php if ($e = $err('proxy_reason')): ?><p class="field-error"><?= h_lines($e) ?></p><?php endif; ?>
        <button type="submit" name="action" value="save" class="primary">代理で保存</button>
      <?php elseif ($isDraft): ?>
        <button type="submit" name="action" value="draft">下書き保存</button>
        <button type="submit" name="action" value="submit" class="primary">提出する</button>
      <?php else: ?>
        <button type="submit" name="action" value="save" class="primary">保存</button>
      <?php endif; ?>
    </div>
  </form>

  <?php if ($status === 'submitted' && !$isProxy): ?>
    <form method="post" action="<?= h(url('/reports/save.php')) ?>" class="inline" data-confirm="<?= h(msg('提出を取り下げて下書きに戻します。よろしいですか？')) ?>">
      <?= form_hidden() ?>
      <input type="hidden" name="period" value="<?= h($period) ?>">
      <button type="submit" name="action" value="withdraw">提出を取り下げる</button>
    </form>
    <a href="<?= h(url('/reports/view.php?id=' . (int) $report['id'])) ?>">コメントとチェックを見る</a>
  <?php elseif ($status === 'draft' && !$isProxy): ?>
    <form method="post" action="<?= h(url('/reports/save.php')) ?>" class="inline" data-confirm="<?= h(msg('この下書きを削除します。よろしいですか？')) ?>">
      <?= form_hidden() ?>
      <input type="hidden" name="period" value="<?= h($period) ?>">
      <button type="submit" name="action" value="delete" class="danger">下書きを削除</button>
    </form>
  <?php endif; ?>
</section>
