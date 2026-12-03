<?php
/** @var bool $isMaintenance */
/** @var bool $isSupported 保守の表がある DB か（無ければ「DB の形を新しくする」だけを出す） */
/** @var string[] $errorTextList */
/** @var array $keyRowList */
/** @var array $exportRowList */
/** @var string[] $exportFileList */
/** @var string[] $importFileList */
/** @var string[] $beforeImportList */
/** @var array $eventList */
/** @var string[]|null $migrateLogLineList */
/** @var array|null $inspection */
/** @var string $inspectedFile */
/** @var string $typedLabelText */
/** @var string $typedPublicKeyText */
/** @var string $dbMaintMode admin（システム管理者）・lead（補佐（開発担当））・deputy（ふつうの補佐）。K-091 */
/** @var string $selfPath この画面の場所 */
/** @var array $pendingKeyList 承認待ちの補佐（開発担当）の鍵 */
/** @var array $approvalHistoryList 保守の承認の履歴 */
/** @var array|null $leadUser 今の補佐（開発担当） */
/** @var array|null $leadApproval 補佐（開発担当）の有効な保守の承認 */
/** @var array|null $referenceInfo DB の参考情報（数と大きさだけ。db_maint_reference_info()。ふつうの補佐の画面では null） */
$canWork = $dbMaintMode === 'admin' || ($dbMaintMode === 'lead' && $leadApproval !== null);   // 作業できるか（補佐（開発担当）は承認があるときだけ）
$reauthFields = function (string $idPrefix): string {
    return '<label for="' . h($idPrefix) . '_password">あなたのパスワード</label>'
        . '<input id="' . h($idPrefix) . '_password" name="operator_password" type="password" autocomplete="current-password" required>'
        . '<label for="' . h($idPrefix) . '_code">2 段階認証のアプリの 6 桁のコード（予備のコードは使えません）</label>'
        . '<input id="' . h($idPrefix) . '_code" name="operator_code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required>';
};
$eventLabels = ['key_add' => '鍵の登録', 'key_revoke' => '鍵の取り消し', 'export' => '写し', 'migrate' => 'DB の形', 'backup' => '控え', 'import' => '取り込み', 'revert' => '元に戻す',
                'key_approve' => '鍵の承認', 'approval_grant' => '保守の承認', 'approval_revoke' => '承認の取り消し'];
?>
<section class="card">
  <h1><?= h($title) ?></h1>
  <p class="note">運用中の版: <?= h(system_build_label(true)) ?></p>
  <?php if ($dbMaintMode === 'deputy'): ?>
    <p class="note"><?= h_phrases('補佐（開発担当）が DB の保守をするための承認を出す画面です。補佐（開発担当）の鍵の承認と、保守の承認（14 日）を出す・取り消すことができます。手順はシステム運用のマニュアル §9.13 にあります。') ?></p>
  <?php else: ?>
    <p class="note"><?= h_phrases('サーバーに SSH で入れないときに、DB の暗号化した写しを FTP で受け渡して保守します。手順はシステム運用のマニュアル §9.13 にあります。写し・DB の形・取り込み・元に戻すは、メンテナンス中だけ使えます。') ?></p>
  <?php endif; ?>
  <?php if ($dbMaintMode === 'lead'): ?>
    <?php if ($leadApproval === null): ?>
      <div class="flash flash-error" role="alert"><?= h_phrases(msg('保守の承認がありません。作業するには、システム管理者か補佐に保守の承認（14 日）を出してもらってください。鍵の登録と取り消しは、承認が無くてもできます。')) ?></div>
    <?php else: ?>
      <div class="flash flash-info db-maint-approval" role="status"><?= h_phrases(msg('保守の承認があります（{until} まで。承認した人: {name}）。', ['until' => display_datetime((string) $leadApproval['expires_at']), 'name' => (string) ($leadApproval['approver_name'] ?? '')])) ?></div>
    <?php endif; ?>
  <?php endif; ?>
  <?php if (!$isMaintenance && $dbMaintMode !== 'deputy'): ?><div class="flash flash-info" role="status"><?= h_phrases(msg('今はメンテナンス中ではありません。管理のトップで「メンテナンス中にする」を押すと、鍵があれば写しを自動で作ります。')) ?></div><?php endif; ?>
  <?php foreach ($errorTextList as $errorText): ?><div class="flash flash-error" role="alert"><?= h_phrases($errorText) ?></div><?php endforeach; ?>
</section>

<?php if (!$isSupported): ?>
<section class="card">
  <h2>DB の形を新しくする</h2>
  <p class="note"><?= h_phrases('この版を上げたばかりで、DB の形がまだ古いままです。メンテナンス中にしてから、ここで「DB の形を新しくする」を押してください（サーバーのコマンドの migrate.php の代わり）。先にサーバーに控えを作ります。') ?></p>
  <form method="post" action="<?= h(url($selfPath)) ?>#migrate-result" class="form">
    <?= form_hidden() ?><?= $reauthFields('first_migrate') ?>
    <button type="submit" name="action" value="migrate"<?= $isMaintenance ? '' : ' disabled' ?>>DB の形を新しくする</button>
  </form>
</section>
<?php endif; ?>
<?php if ($migrateLogLineList !== null): ?>
<section class="card" id="migrate-result">
  <h2>DB の形を新しくしました</h2>
  <?php if (!$migrateLogLineList): ?><p>変える所はありませんでした（もう新しい形です）。</p><?php endif; ?>
  <ul><?php foreach ($migrateLogLineList as $logLine): ?><li><?= h((string) $logLine) ?></li><?php endforeach; ?></ul>
</section>
<?php endif; ?>

<?php if ($isSupported && $canWork): ?>
<?php if ($inspection !== null): ?>
<section class="card" id="import-check">
  <h2>取り込みの確かめ: <?= h($inspectedFile) ?></h2>
  <?php if ($inspection['problems']): ?>
    <div class="flash flash-error" role="alert"><?= h_phrases(msg('このファイルは取り込めません。')) ?></div>
    <ul><?php foreach ($inspection['problems'] as $problemText): ?><li><?= h_phrases($problemText) ?></li><?php endforeach; ?></ul>
  <?php else: ?>
    <ul class="list">
      <li><span>署名した鍵</span><span><?= h(db_maint_fingerprint((string) $inspection['signer']['key_id'])) ?>（<?= h((string) $inspection['signer']['label']) ?>・<?= h((string) $inspection['signer']['login_id']) ?>）</span></li>
      <li><span>もとにした写し</span><span><?= h((string) $inspection['header']['base_export_code']) ?></span></li>
      <li><span>作った日時・メモ</span><span><?= h((string) ($inspection['header']['created_at'] ?? '')) ?>　<?= h((string) ($inspection['header']['note'] ?? '')) ?></span></li>
    </ul>
    <h3>変わる中身</h3>
    <?php if (!$inspection['diff']): ?><p>変わる行はありません。</p><?php endif; ?>
    <?php foreach ($inspection['diff'] as $diffEntry): ?>
      <p><strong><?= h($diffEntry['label']) ?></strong>: 足す <?= (int) $diffEntry['added'] ?> 行・消す <?= (int) $diffEntry['removed'] ?> 行・変わる <?= (int) $diffEntry['changed'] ?> 行</p>
      <?php if ($diffEntry['samples']): ?>
        <ul>
          <?php foreach ($diffEntry['samples'] as $sample): ?>
            <li>番号 <?= (int) $sample['row_id'] ?>: <?php foreach ($sample['columns'] as $columnChange): ?><?= h($columnChange['column']) ?>「<?= h($columnChange['before']) ?>」→「<?= h($columnChange['after']) ?>」 <?php endforeach; ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    <?php endforeach; ?>
    <p class="note"><?= h_phrases(msg('変わる中身が、頼んだ作業の説明と合っているかを確かめてから「反映」を押してください。反映の前に、今の DB をサーバーに控えとして残します。')) ?></p>
    <form method="post" action="<?= h(url($selfPath)) ?>" class="form">
      <?= form_hidden() ?><input type="hidden" name="file" value="<?= h($inspectedFile) ?>">
      <?= $reauthFields('apply') ?>
      <button type="submit" name="action" value="import_apply" class="primary">反映</button>
    </form>
  <?php endif; ?>
</section>
<?php endif; ?>

<section class="card">
  <h2>メンテナンス中の作業</h2>
  <h3>1. 写しを作る</h3>
  <p class="note"><?= h_phrases('登録した鍵で読める、暗号化した写し（.rkx）を app/maintenance/ に作ります。サーバーには新しい 3 つだけを残します。') ?></p>
  <form method="post" action="<?= h(url($selfPath)) ?>"><?= form_hidden() ?><button type="submit" name="action" value="export"<?= $isMaintenance ? '' : ' disabled' ?>>写しを作る</button></form>
  <?php if ($exportFileList): ?><p>サーバーにある写し: <?= h(implode('、', $exportFileList)) ?></p><?php endif; ?>

  <h3>2. 取り込む</h3>
  <p class="note"><?= h_phrases('端末の道具で作った取り込みのファイル（.rki）を、FTP で app/maintenance/ に上げてから「確かめる」を押します。') ?></p>
  <?php if (!$importFileList): ?><p>上げてある取り込みのファイルはありません。</p><?php endif; ?>
  <?php foreach ($importFileList as $importFileName): ?>
    <form method="post" action="<?= h(url($selfPath)) ?>#import-check" class="inline-form">
      <?= form_hidden() ?><input type="hidden" name="file" value="<?= h($importFileName) ?>">
      <span><?= h($importFileName) ?></span> <button type="submit" name="action" value="import_check"<?= $isMaintenance ? '' : ' disabled' ?>>確かめる</button>
    </form>
  <?php endforeach; ?>

  <h3>3. DB の形を新しくする</h3>
  <p class="note"><?= h_phrases('更新の手順書に「DB の形を新しくする」があるときだけ押します（サーバーのコマンドの migrate.php の代わり）。先にサーバーに控えを作ります。') ?></p>
  <form method="post" action="<?= h(url($selfPath)) ?>#migrate-result" class="form">
    <?= form_hidden() ?><?= $reauthFields('migrate') ?>
    <button type="submit" name="action" value="migrate"<?= $isMaintenance ? '' : ' disabled' ?>>DB の形を新しくする</button>
  </form>

  <h3>4. 元に戻す</h3>
  <?php if (!$beforeImportList): ?><p>戻せる控えはありません。</p><?php else: ?>
    <p class="note"><?= h_phrases(msg('いちばん新しい取り込む前の控え（{name}）に戻します。戻したあとの記録などは引き継ぎます。', ['name' => $beforeImportList[0]])) ?></p>
    <form method="post" action="<?= h(url($selfPath)) ?>" class="form">
      <?= form_hidden() ?><?= $reauthFields('revert') ?>
      <button type="submit" name="action" value="revert"<?= $isMaintenance ? '' : ' disabled' ?>>元に戻す</button>
    </form>
  <?php endif; ?>
</section>

<section class="card">
  <h2>サーバーに控えを作る</h2>
  <p class="note"><?= h_phrases('サーバーの中（app/backups/）に DB の控えを作ります（サーバーのコマンドの backup.php の代わり。メンテナンス中でなくても使えます）。') ?></p>
  <form method="post" action="<?= h(url($selfPath)) ?>"><?= form_hidden() ?><button type="submit" name="action" value="backup">サーバーに控えを作る</button></form>
</section>

<?php endif; ?>

<?php if ($isSupported && $dbMaintMode !== 'lead'): ?>
<section class="card" id="lead-approval">
  <h2>補佐（開発担当）の保守の承認</h2>
  <?php if ($leadUser === null): ?>
    <p>補佐（開発担当）がいません。</p>
  <?php else: ?>
    <p class="note"><?= h_phrases('補佐（開発担当）は、鍵が承認済みで、保守の承認が有効な間だけ、DB の写し・取り込み・元に戻すなどの作業ができます。承認は 14 日で切れます。いつでも取り消せます。') ?></p>
    <ul class="list">
      <li><span>補佐（開発担当）</span><span><?= h((string) $leadUser['display_name']) ?>（<?= h((string) $leadUser['login_id']) ?>）</span></li>
      <li><span>保守の承認</span><span><?= $leadApproval === null ? 'なし' : h(display_datetime((string) $leadApproval['expires_at'])) . ' まで（承認した人: ' . h((string) ($leadApproval['approver_name'] ?? '')) . '）' ?></span></li>
    </ul>
    <h3>承認待ちの鍵</h3>
    <?php if (!$pendingKeyList): ?><p>承認待ちの鍵はありません。</p><?php endif; ?>
    <?php foreach ($pendingKeyList as $pendingKey): ?>
      <details class="db-maint-pending-key" open>
        <summary><?= h(db_maint_fingerprint((string) $pendingKey['key_id'])) ?>（<?= h((string) $pendingKey['label']) ?>・<?= h((string) $pendingKey['login_id']) ?>・登録 <?= h(display_datetime((string) $pendingKey['created_at'])) ?>）</summary>
        <p class="note"><?= h_phrases('補佐（開発担当）から、チャットなど別の道で伝えられた見比べる文字が、上の文字と同じかを確かめてから承認してください。') ?></p>
        <form method="post" action="<?= h(url($selfPath)) ?>#lead-approval" class="form">
          <?= form_hidden() ?><input type="hidden" name="key_id" value="<?= (int) $pendingKey['id'] ?>">
          <?= $reauthFields('approve_key' . (int) $pendingKey['id']) ?>
          <button type="submit" name="action" value="key_approve" class="primary">この鍵を承認する</button>
        </form>
      </details>
    <?php endforeach; ?>
    <h3>保守の承認を出す（14 日）</h3>
    <form method="post" action="<?= h(url($selfPath)) ?>#lead-approval" class="form">
      <?= form_hidden() ?><?= $reauthFields('approval_grant') ?>
      <button type="submit" name="action" value="approval_grant" class="primary">保守の承認を出す</button>
    </form>
    <?php if ($leadApproval !== null): ?>
      <h3>保守の承認を取り消す</h3>
      <form method="post" action="<?= h(url($selfPath)) ?>#lead-approval" class="form">
        <?= form_hidden() ?><?= $reauthFields('approval_revoke') ?>
        <button type="submit" name="action" value="approval_revoke">保守の承認を取り消す</button>
      </form>
    <?php endif; ?>
    <h3>承認の履歴（新しい 10 件）</h3>
    <?php if (!$approvalHistoryList): ?><p>ありません。</p><?php endif; ?>
    <ul class="list">
      <?php foreach ($approvalHistoryList as $approvalRow): ?>
        <li><span><?= h(display_datetime((string) $approvalRow['approved_at'])) ?> <?= h((string) $approvalRow['approver_name']) ?> が承認（<?= h(display_datetime((string) $approvalRow['expires_at'])) ?> まで）</span>
          <span><?= $approvalRow['revoked_at'] !== null ? '取り消し ' . h(display_datetime((string) $approvalRow['revoked_at'])) . '（' . h((string) ($approvalRow['revoker_name'] ?? '')) . '）' : ((string) $approvalRow['expires_at'] <= now() ? '期限切れ' : '有効') ?></span></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($isSupported && $dbMaintMode !== 'deputy'): ?>
<section class="card">
  <h2>保守の鍵</h2>
  <ul class="list">
    <?php if (!$keyRowList): ?><li>登録された鍵はありません。</li><?php endif; ?>
    <?php foreach ($keyRowList as $keyRow): ?>
      <li>
        <span><?= h(db_maint_fingerprint((string) $keyRow['key_id'])) ?>（<?= h((string) $keyRow['label']) ?>・<?= h((string) $keyRow['login_id']) ?>）</span>
        <span><?= $keyRow['revoked_at'] !== null ? '取り消し済み（' . h(display_datetime((string) $keyRow['revoked_at'])) . '）'
            : ('登録 ' . h(display_datetime((string) $keyRow['created_at'])) . ($keyRow['approved_at'] === null ? ' <span class="tag tag-open">承認待ち</span>' : '')) ?></span>
        <?php if ($keyRow['revoked_at'] === null): ?>
          <details><summary>取り消す</summary>
            <form method="post" action="<?= h(url($selfPath)) ?>" class="form">
              <?= form_hidden() ?><input type="hidden" name="key_id" value="<?= (int) $keyRow['id'] ?>">
              <?= $reauthFields('revoke' . (int) $keyRow['id']) ?>
              <button type="submit" name="action" value="key_revoke">この鍵を取り消す</button>
            </form>
          </details>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
  <h3>鍵を登録する</h3>
  <p class="note"><?= h_phrases('端末で道具の keygen を流し、出た「rkm1:」で始まる文字を貼ります。登録したあと、画面に出る見比べる文字が、道具に出た文字と同じかを確かめてください。') ?></p>
  <?php if ($dbMaintMode === 'lead'): ?><p class="note"><?= h_phrases('補佐（開発担当）の鍵は、登録すると承認待ちになります。見比べる文字を、チャットなど別の道でシステム管理者か補佐に伝え、「DB の保守」か「DB の保守（補佐）」の画面で承認してもらってください。') ?></p><?php endif; ?>
  <form method="post" action="<?= h(url($selfPath)) ?>" class="form">
    <?= form_hidden() ?>
    <label for="key_label">端末の名前（40 文字まで。例: 自宅の Ubuntu）</label>
    <input id="key_label" name="label" type="text" maxlength="40" value="<?= h($typedLabelText) ?>" required>
    <label for="key_public">公開鍵（rkm1: で始まる文字）</label>
    <textarea id="key_public" name="public_key" rows="4" required spellcheck="false"><?= h($typedPublicKeyText) ?></textarea>
    <?= $reauthFields('key_add') ?>
    <button type="submit" name="action" value="key_add">鍵を登録する</button>
  </form>
</section>

<?php endif; ?>

<?php if ($isSupported && $referenceInfo !== null): ?>
<section class="card db-maint-reference" id="reference">
  <h2>DB の参考情報</h2>
  <p class="note"><?= h_phrases('DB の大きさと、表ごとの行数です。行の中身は出しません。承認が無くても見られます。') ?></p>
  <ul class="list compact">
    <li><span>DB のファイル</span><span><?= h(backup_size_text($referenceInfo['fileBytes'])) ?>（書き込みの途中のファイル -wal: <?= h(backup_size_text($referenceInfo['walBytes'])) ?>）</span></li>
    <li><span>SQLite の版</span><span><?= h($referenceInfo['sqliteVersion']) ?></span></li>
    <li><span>ページ</span><span><?= (int) $referenceInfo['pageSize'] ?> バイト × <?= (int) $referenceInfo['pageCount'] ?> ページ（空き <?= (int) $referenceInfo['freePageCount'] ?> ページ）</span></li>
    <li><span>ジャーナルの方式</span><span><?= h($referenceInfo['journalMode']) ?></span></li>
    <li><span>表の数・行の合計</span><span><?= count($referenceInfo['tableList']) ?> 表・<?= number_format($referenceInfo['totalRowCount']) ?> 行</span></li>
  </ul>
  <table class="table compact db-maint-tables">
    <thead><tr><th>表</th><th>表の名前</th><th>行数</th><th>列の数</th></tr></thead>
    <tbody>
      <?php foreach ($referenceInfo['tableList'] as $tableInfo): ?>
        <tr><td><?= h($tableInfo['label']) ?></td><td><code><?= h($tableInfo['name']) ?></code></td><td><?= number_format($tableInfo['rowCount']) ?></td><td><?= (int) $tableInfo['columnCount'] ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>

<?php if ($isSupported): ?>
<section class="card">
  <h2>直近 7 日の保守の記録</h2>
  <?php if (!$eventList): ?><p>ありません。</p><?php endif; ?>
  <ul class="list">
    <?php foreach ($eventList as $eventRow): ?>
      <li><span><?= h(display_datetime((string) $eventRow['created_at'])) ?> <?= h($eventLabels[$eventRow['kind']] ?? (string) $eventRow['kind']) ?>（<?= h((string) ($eventRow['display_name'] ?? '')) ?>）</span><span><?= h((string) $eventRow['detail']) ?></span></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
