<?php
$departmentId = (int) $department['id'];
$selfUrl = url('/admin/department.php');
$activeTeamList = array_values(array_filter($teamList, function (array $teamRow): bool { return (int) $teamRow['is_active'] === 1; }));
$renderTeamOptions = function (?int $selectedTeamId, string $emptyLabel) use ($activeTeamList): string {
    $optionHtml = '<option value="">' . h($emptyLabel) . '</option>';
    foreach ($activeTeamList as $teamRow) {
        $optionHtml .= '<option value="' . (int) $teamRow['id'] . '"' . ((int) $teamRow['id'] === $selectedTeamId ? ' selected' : '') . '>' . h(department_team_label($teamRow)) . '</option>';
    }
    return $optionHtml;
};
?>
<section class="card wide">
  <h1>課の管理</h1>
  <h2><?= h($department['name']) ?></h2>
  <?php foreach ($errorTextList as $errorText): ?><div class="flash flash-error" role="alert"><?= h_lines($errorText) ?></div><?php endforeach; ?>
  <?php if (!empty($lineProblemTextList)): ?><div class="flash flash-info" role="status"><?= h_lines(msg('ラインが決まっていない人がいます。「確認者と課員」で決めてください。') . "\n" . implode("\n", $lineProblemTextList)) ?></div><?php endif; ?>

  <div class="tabbed-sections">
  <section id="dept-basic" data-tab-title="基本">
    <form method="post" action="<?= h($selfUrl) ?>" class="form">
      <?= form_hidden() ?>
      <input type="hidden" name="action" value="settings_save">
      <label for="close_day">締め日（1〜31。31 は月末。空欄はなし）</label>
      <input id="close_day" name="close_day" type="number" min="1" max="31" value="<?= h((string) $department['close_day']) ?>">
      <p class="note"><?= h_phrases('課長代理と主任は、担当のラインの人の報告だけを見ます。') ?></p>
      <button type="submit" class="primary">保存</button>
    </form>
  </section>

  <section id="dept-members" data-tab-title="確認者と課員">
    <p class="note">「チェックする」の人だけが報告のチェックをします。</p>
    <p class="note"><?= h_phrases(msg('役職が一般、主任、課長代理の人と、確認者には、ラインが要ります。')) ?></p>
    <?php if ($activeTeamList === []): ?><p class="note no-line-guide"><?= h_phrases(msg('まだラインがありません。「ライン」のタブで足してください。')) ?></p><?php endif; ?>
    <form method="post" action="<?= h($selfUrl) ?>" class="form" data-confirm="<?= h(msg('確認者、チェックする人、ラインを保存します。よろしいですか？')) ?>">
      <?= form_hidden() ?>
      <input type="hidden" name="action" value="members_save">
      <input type="search" class="table-filter" data-filter-table="#department-member-table" placeholder="名前・ID で絞り込む" hidden>
      <table class="table" id="department-member-table">
        <thead><tr><th>名前</th><th>役職</th><th>ライン</th><th>確認者</th><th>担当のライン</th><th>チェックする</th></tr></thead>
        <tbody>
        <?php foreach ($memberRowList as $memberRow):
            $memberUserId = (int) $memberRow['id'];
            $isFinalMember = (int) $memberRow['is_final'] === 1;
            $isReviewerMember = (int) $memberRow['is_reviewer'] === 1;
            $isSpecialistMember = specialist_title_of($memberUserId) !== '';
            $isDepartmentMember = (int) $memberRow['department_id'] === $departmentId;
            $doesCheckChecked = $isReviewerMember ? (int) $memberRow['does_check'] === 1 : (string) $memberRow['role_title'] === '課長代理'; ?>
          <tr>
            <td><?= h($memberRow['display_name']) ?> <span class="note"><?= h((string) $memberRow['login_id']) ?></span></td>
            <td><?= h(display_role_title($memberUserId, (string) $memberRow['role_title'])) ?></td>
            <td><?php if ($isDepartmentMember): ?><select name="member_team[<?= $memberUserId ?>]" aria-label="<?= h($memberRow['display_name']) ?>のライン"><?= $renderTeamOptions($memberRow['team_id'] === null ? null : (int) $memberRow['team_id'], 'ラインなし') ?></select><?php else: ?>—<?php endif; ?></td>
            <td><?php if ($isFinalMember): ?><strong>課長</strong><?php elseif ($isSpecialistMember): ?>—<?php else: ?><label class="check small"><input type="checkbox" name="reviewer[<?= $memberUserId ?>]" value="1" <?= $isReviewerMember ? 'checked' : '' ?>> 確認者</label><?php endif; ?></td>
            <td><?php if ($isFinalMember): ?>全ライン<?php elseif ($isSpecialistMember): ?>—<?php else: ?><select name="reviewer_team[<?= $memberUserId ?>]" aria-label="<?= h($memberRow['display_name']) ?>の担当のライン"><?= $renderTeamOptions($memberRow['reviewer_team_id'] === null ? null : (int) $memberRow['reviewer_team_id'], '（未定）') ?></select><?php endif; ?></td>
            <td><?php if ($isFinalMember): ?>常にする<?php elseif ($isSpecialistMember): ?>—<?php else: ?><label class="check small"><input type="checkbox" name="does_check[<?= $memberUserId ?>]" value="1" <?= $doesCheckChecked ? 'checked' : '' ?>> する</label><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <button type="submit" class="primary">確認者と課員を保存</button>
    </form>

  </section>

  <section id="dept-teams" data-tab-title="ライン">
    <p class="note"><?= h_phrases('課長代理ごとのラインを作ります。') ?></p>
    <?php foreach ($teamList as $teamRow): ?>
      <form method="post" action="<?= h($selfUrl) ?>" class="filters">
        <?= form_hidden() ?>
        <input type="hidden" name="action" value="team_update"><input type="hidden" name="team_id" value="<?= (int) $teamRow['id'] ?>">
        <span class="tag" title="ラインの番号（組織の CSV で書く番号。変わりません）"><?= (int) $teamRow['line_no'] ?></span>
        <input type="text" name="team_name" value="<?= h($teamRow['name']) ?>" maxlength="40" aria-label="ラインの <?= (int) $teamRow['line_no'] ?> の表示名">
        <label class="check"><input type="checkbox" name="team_active" value="1" <?= (int) $teamRow['is_active'] === 1 ? 'checked' : '' ?>> 有効</label>
        <button type="submit" class="small">保存</button>
      </form>
    <?php endforeach; ?>
    <form method="post" action="<?= h($selfUrl) ?>" class="filters">
      <?= form_hidden() ?>
      <input type="hidden" name="action" value="team_add">
      <input type="text" name="team_name" maxlength="40" placeholder="例: 山田ライン" aria-label="足すラインの名前">
      <button type="submit" class="small">ラインを足す</button>
    </form>
  </section>
  </div>
</section>
