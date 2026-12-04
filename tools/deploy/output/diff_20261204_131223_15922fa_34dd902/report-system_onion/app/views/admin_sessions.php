<?php
/** @var array $sessionRowList アクセス中の利用者（最後の操作から 15 分以内。active_session_list()） */
/** @var string[] $errorTextList */
/** @var string $typedReasonText */
/** @var int $targetUserId 強制ログアウトの入力で誤りがあった人 */
?>
<section class="card wide">
  <h1>アクセス中の利用者</h1>
  <p class="note"><?= h_phrases(msg('最後の操作から {minutes} 分以内の人です（ログインしたまま画面を開いていない人は出ません）。1 人が PC とスマートフォンの両方でログインしていれば、2 行出ます。', ['minutes' => ACTIVE_SESSION_WINDOW_MINUTES])) ?></p>
  <?php foreach ($errorTextList as $errorText): ?><div class="flash flash-error" role="alert"><?= h_phrases($errorText) ?></div><?php endforeach; ?>
  <p><strong><?= count($sessionRowList) ?></strong> 件</p>
  <?php if (!$sessionRowList): ?><p>アクセス中の利用者はいません。</p><?php endif; ?>
  <ul class="list active-session-list">
    <?php foreach ($sessionRowList as $sessionRow): ?>
      <li>
        <span><strong><?= h((string) $sessionRow['display_name']) ?></strong>（<?= h((string) ($sessionRow['department_name'] ?? '課なし')) ?>・<?= h((string) $sessionRow['role_text']) ?>）</span>
        <?php if ((string) ($sessionRow['pending_logout_at'] ?? '') !== ''): ?><span class="tag tag-open"><?= h(display_datetime((string) $sessionRow['pending_logout_at'])) ?> にログインを切ります</span><?php endif; ?>
        <span>最後の操作 <?= h(display_datetime((string) $sessionRow['last_seen_at'])) ?>・ログイン <?= h(display_datetime((string) $sessionRow['login_at'])) ?>・<?= h((string) $sessionRow['client_text']) ?></span>
        <?php if ($sessionRow['can_force']): ?>
          <details class="force-logout"<?= (int) $sessionRow['user_id'] === $targetUserId ? ' open' : '' ?>><summary>強制ログアウト</summary>
            <form method="post" action="<?= h(url('/admin/sessions.php')) ?>" class="form" data-confirm="<?= h(msg('この人のログインを、1 分後にすべての端末で切ります（それまでの間に、書いている報告を下書きに保存させます）。よろしいですか？')) ?>">
              <?= form_hidden() ?><input type="hidden" name="user_id" value="<?= (int) $sessionRow['user_id'] ?>">
              <label for="reason_<?= (int) $sessionRow['user_id'] ?>">理由（<?= FORCED_LOGOUT_REASON_MAX_LENGTH ?> 文字まで。本人のホームに出ます）</label>
              <input id="reason_<?= (int) $sessionRow['user_id'] ?>" name="reason" type="text" maxlength="<?= FORCED_LOGOUT_REASON_MAX_LENGTH ?>" value="<?= (int) $sessionRow['user_id'] === $targetUserId ? h($typedReasonText) : '' ?>" required>
              <label for="password_<?= (int) $sessionRow['user_id'] ?>">あなたのパスワード</label>
              <input id="password_<?= (int) $sessionRow['user_id'] ?>" name="operator_password" type="password" autocomplete="current-password" required>
              <label for="code_<?= (int) $sessionRow['user_id'] ?>">2 段階認証のアプリの 6 桁のコード（予備のコードは使えません）</label>
              <input id="code_<?= (int) $sessionRow['user_id'] ?>" name="operator_code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required>
              <button type="submit" name="action" value="force_logout">ログインを切る</button>
            </form>
          </details>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
