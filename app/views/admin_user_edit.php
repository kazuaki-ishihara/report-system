<?php
$v = function (string $k, $default = '') use ($target, $post) {
    if (isset($post[$k]) && is_string($post[$k])) {
        return $post[$k];
    }
    return $target !== null && isset($target[$k]) ? (string) $target[$k] : $default;
};
$selfUrl = $target === null ? '/admin/user_edit.php' : '/admin/user_edit.php?id=' . (int) $target['id'];
?>
<section class="card">
  <h1><?= $target === null ? 'ユーザーの追加' : 'ユーザーの編集' ?></h1>
  <p><a href="<?= h(url('/admin/org.php?tab=users')) ?>">← ユーザーの一覧</a></p>

  <?php if ($temp !== null): ?>
    <div class="flash flash-info">
      仮のパスワード: <strong class="secret" id="temp-password"><?= h($temp) ?></strong>
      <button type="button" class="small copy-text" data-copy-from="temp-password">コピー</button> <span class="copy-result" aria-live="polite"></span><br>
      この画面を閉じると二度と表示されません。本人に伝えてください。次のログインでパスワードの変更を求めます。
    </div>
  <?php endif; ?>
  <?php foreach ($errors as $e): ?>
    <div class="flash flash-error" role="alert"><?= h_lines($e) ?></div>
  <?php endforeach; ?>

  <form method="post" action="<?= h(url($selfUrl)) ?>" class="form">
    <?= form_hidden() ?>
    <input type="hidden" name="action" value="save">
    <label for="login_id">ログイン ID</label>
    <?php if ($target === null): ?>
      <input id="login_id" name="login_id" type="text" maxlength="32" inputmode="email" autocapitalize="none" autocorrect="off" spellcheck="false" value="<?= h($v('login_id')) ?>" required>
      <p class="note"><?= h_phrases('英小文字、数字、. _ - の 3〜32 文字。あとから変更できません。') ?></p>
    <?php else: ?>
      <p><strong><?= h((string) $target['login_id']) ?></strong></p>
    <?php endif; ?>
    <label for="display_name">表示名</label>
    <input id="display_name" name="display_name" type="text" maxlength="20" value="<?= h($v('display_name')) ?>" required>
    <label for="role_title">役職</label>
    <select id="role_title" name="role_title">
      <?php foreach ($roleTitles as $r): ?><option <?= $v('role_title', '一般') === $r ? 'selected' : '' ?>><?= h($r) ?></option><?php endforeach; ?>
    </select>
    <label for="specialist_title">専門職（ラインを管理しない技術職）</label>
    <select id="specialist_title" name="specialist_title">
      <option value="">（なし）</option>
      <?php foreach (SPECIALIST_TITLE_LIST as $specialistTitleOption): ?><option <?= $v('specialist_title', '') === $specialistTitleOption ? 'selected' : '' ?>><?= h($specialistTitleOption) ?></option><?php endforeach; ?>
    </select>
    <p class="note"><?= h_phrases('専門職の人は、ほかの人の報告を見られません。') ?></p>
    <label for="department_id">所属の課</label>
    <select id="department_id" name="department_id">
      <option value="">（なし）</option>
      <?php foreach ($departments as $d): $isDepartmentSelected = $target === null && !$post ? true : $v('department_id') === (string) $d['id']; ?><option value="<?= (int) $d['id'] ?>" <?= $isDepartmentSelected ? 'selected' : '' ?>><?= h($d['name']) ?></option><?php endforeach; ?>
    </select>
    <?php
    $teamOptionListByDepartmentId = [];
    foreach ($teamOptionList as $teamOption) {
        $teamOptionListByDepartmentId[(int) $teamOption['department_id']][] = $teamOption;
    }
    $selectedTeamId = $v('team_id');
    ?>
    <label for="team_id">ライン（所属の課のライン）</label>
    <select id="team_id" name="team_id">
      <option value="">（なし）</option>
      <?php foreach ($departments as $d): if (empty($teamOptionListByDepartmentId[(int) $d['id']])) { continue; } ?>
      <optgroup label="<?= h($d['name']) ?>">
        <?php foreach ($teamOptionListByDepartmentId[(int) $d['id']] as $teamOption): ?><option value="<?= (int) $teamOption['id'] ?>" <?= $selectedTeamId === (string) $teamOption['id'] ? 'selected' : '' ?>><?= h($teamOption['name']) ?></option><?php endforeach; ?>
      </optgroup>
      <?php endforeach; ?>
    </select>
    <p class="note"><?= h_phrases('役職が一般、主任、課長代理の人はラインが要ります。') ?></p>
    <?php if ($reviewerLineRowList): ?>
    <fieldset class="reviewer-lines">
      <legend>確認者の担当のライン</legend>
      <?php foreach ($reviewerLineRowList as $reviewerLineRow):
          $reviewerDepartmentId = (int) $reviewerLineRow['department_id'];
          $postedReviewerTeam = is_array($post['reviewer_team'] ?? null) && is_string($post['reviewer_team'][$reviewerDepartmentId] ?? null) ? $post['reviewer_team'][$reviewerDepartmentId] : null;
          $selectedReviewerTeam = $postedReviewerTeam ?? ($reviewerLineRow['team_id'] === null ? '' : (string) $reviewerLineRow['team_id']); ?>
        <label for="reviewer_team_<?= $reviewerDepartmentId ?>"><?= h((string) $reviewerLineRow['name']) ?>の担当のライン</label>
        <select id="reviewer_team_<?= $reviewerDepartmentId ?>" name="reviewer_team[<?= $reviewerDepartmentId ?>]">
          <option value="">（未定）</option>
          <?php foreach ($teamOptionListByDepartmentId[$reviewerDepartmentId] ?? [] as $teamOption): ?><option value="<?= (int) $teamOption['id'] ?>" <?= $selectedReviewerTeam === (string) $teamOption['id'] ? 'selected' : '' ?>><?= h($teamOption['name']) ?></option><?php endforeach; ?>
        </select>
      <?php endforeach; ?>
      <p class="note"><?= h_phrases(msg('確認者のときの担当のラインです。')) ?></p>
    </fieldset>
    <?php endif; ?>
    <?php if ($target !== null): ?>
      <label class="check"><input type="checkbox" name="is_active" value="1" <?= $v('is_active', '1') === '1' ? 'checked' : '' ?>> 有効</label>
    <?php endif; ?>
    <?php if ($pendingRemovedRoleTextList): ?>
      <label class="check"><input type="checkbox" name="roles_remove_ok" value="1" required> 役割を外すことを確かめました（<?= h(implode('、', $pendingRemovedRoleTextList)) ?>）</label>
    <?php endif; ?>
    <button type="submit" class="primary"><?= $target === null ? '追加して仮のパスワードを発行' : '保存' ?></button>
  </form>

  <?php if ($target !== null): ?>
    <h2>状態</h2>
    <ul class="list">
      <li><span>パスワードの変更</span><span><?= (int) $target['must_change_password'] === 1 ? '仮のパスワード（未変更）' : h($target['password_changed_at'] === null ? '—' : display_datetime((string) $target['password_changed_at'])) ?></span></li>
    </ul>
    <h2>操作</h2>
    <div class="actions">
      <?php foreach ([
          ['temp_password', '仮のパスワードを発行', msg('仮のパスワードを発行します。よろしいですか？')],
          ['logout_all', 'すべての端末からログアウト', msg('この人をすべての端末からログアウトさせます。よろしいですか？')],
      ] as $a): ?>
        <form method="post" action="<?= h(url($selfUrl)) ?>" class="inline" <?= $a[2] !== '' ? 'data-confirm="' . h($a[2]) . '"' : '' ?>>
          <?= form_hidden() ?>
          <input type="hidden" name="action" value="<?= h($a[0]) ?>">
          <button type="submit"><?= h($a[1]) ?></button>
        </form>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
