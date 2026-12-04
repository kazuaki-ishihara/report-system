<?php
/** @var array<string, int|float|string|null> $department 管理する課の行 */
/** @var array<int, array<string, int|float|string|null>> $manageableDepartmentById 自分が課長の課（課 ID => 課の行） */
/** @var array<int, array<string, int|float|string|null>> $memberRowList 課員と確認者の行（department_manage_member_rows()） */
/** @var array<int, array{id: int|string, name: string, is_active: int|string}> $teamList ライン（無効を含む） */
/** @var string[] $errorTextList */
/** @var array<int, array<string, int|string|null>> $concurrentCandidateRowList 兼務の確認者に足せる人（department_manage_concurrent_candidates()） */
$departmentId = (int) $department['id'];
$selfUrl = url('/admin/department.php?dept=' . $departmentId);
$isTeamScope = ($department['review_scope'] ?? 'department') === 'team';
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
  <?php if (!empty($isSystemManager)): ?><p class="note"><?= h_phrases('システム管理者・補佐（開発担当）として、どの課も開けます（組織の改訂の手当てのため）。課長を決めるのは「組織・ユーザー」です。') ?></p><?php else: ?><p class="note"><?= h_phrases('自分が課長の課の、締め日・管理の仕方・確認者（課長代理・主任）・チェックする人・項目管理者・ラインを決めます。課の名前・課長・組織の改訂（引き継ぎ）は、システム管理者が決めます。') ?></p><?php endif; ?>
  <?php if (count($manageableDepartmentById) > 1): ?>
    <form method="get" action="<?= h(url('/admin/department.php')) ?>" class="filters">
      <select name="dept" aria-label="課"><?php foreach ($manageableDepartmentById as $manageableDepartmentId => $manageableDepartment): ?><option value="<?= (int) $manageableDepartmentId ?>" <?= $manageableDepartmentId === $departmentId ? 'selected' : '' ?>><?= h($manageableDepartment['name']) ?></option><?php endforeach; ?></select>
      <button type="submit">表示</button>
    </form>
  <?php endif; ?>
  <h2><?= h($department['name']) ?></h2>
  <?php foreach ($errorTextList as $errorText): ?><div class="flash flash-error" role="alert"><?= h_lines($errorText) ?></div><?php endforeach; ?>

  <div class="tabbed-sections">
  <section id="dept-basic" data-tab-title="基本">
    <form method="post" action="<?= h($selfUrl) ?>" class="form">
      <?= form_hidden() ?>
      <input type="hidden" name="action" value="settings_save">
      <label for="close_day">締め日（1〜31。31 は月末。空欄はなし）</label>
      <input id="close_day" name="close_day" type="number" min="1" max="31" value="<?= h((string) $department['close_day']) ?>">
      <label>管理の仕方（課長代理・主任が見る報告の範囲）</label>
      <div class="choices">
        <label class="choice"><input type="radio" name="review_scope" value="department" <?= $isTeamScope ? '' : 'checked' ?>> 課全体（課長代理・主任は課の全員の報告を見る）</label>
        <label class="choice"><input type="radio" name="review_scope" value="team" <?= $isTeamScope ? 'checked' : '' ?>> ラインごと（課長代理・主任は担当のラインの報告だけを見る。課長は全員）</label>
      </div>
      <button type="submit" class="primary">保存</button>
    </form>
  </section>

  <section id="dept-members" data-tab-title="確認者と課員">
    <p class="note">「確認者」に印を付けた人は、この課の報告を見てコメントできます（「ラインごと」の課では担当のラインの人の報告だけ。「限定」の項目は課長だけ）。
      「チェックする」の人だけが報告のチェックをし、「チェック n/m」の m に数えます。チェックしない人も、報告を見ること・コメントはできます。
      新しく確認者にするときの「チェックする」は、課長代理は印あり、ほか（主任など）は印なしで出します。項目管理者は、この課の課別項目を変更できます。</p>
    <form method="post" action="<?= h($selfUrl) ?>" class="form" data-confirm="<?= h(msg('確認者・チェックする人・項目管理者・ラインを保存します。よろしいですか？')) ?>">
      <?= form_hidden() ?>
      <input type="hidden" name="action" value="members_save">
      <input type="search" class="table-filter" data-filter-table="#department-member-table" placeholder="名前・ID で絞り込む" hidden>
      <table class="table" id="department-member-table">
        <thead><tr><th>名前</th><th>役職</th><?php if ($isTeamScope): ?><th>ライン</th><?php endif; ?><th>確認者</th><?php if ($isTeamScope): ?><th>担当のライン</th><?php endif; ?><th>チェックする</th><th>項目管理者</th></tr></thead>
        <tbody>
        <?php foreach ($memberRowList as $memberRow):
            $memberUserId = (int) $memberRow['id'];
            $isFinalMember = (int) $memberRow['is_final'] === 1;
            $isReviewerMember = (int) $memberRow['is_reviewer'] === 1;
            $isSpecialistMember = specialist_title_of($memberUserId) !== '';   // 専門職は確認者・項目管理者にしない（K-074）
            $isDepartmentMember = (int) $memberRow['department_id'] === $departmentId;
            $doesCheckChecked = $isReviewerMember ? (int) $memberRow['does_check'] === 1 : (string) $memberRow['role_title'] === '課長代理'; ?>
          <tr>
            <td><?= h($memberRow['display_name']) ?> <span class="note"><?= h((string) $memberRow['login_id']) ?></span><?= $isDepartmentMember ? '' : ' <span class="tag">ほかの課</span>' ?></td>
            <td><?= h(display_role_title($memberUserId, (string) $memberRow['role_title'])) ?></td>
            <?php if ($isTeamScope): ?>
              <td><?php if ($isDepartmentMember): ?><select name="member_team[<?= $memberUserId ?>]" aria-label="<?= h($memberRow['display_name']) ?>のライン"><?= $renderTeamOptions($memberRow['team_id'] === null ? null : (int) $memberRow['team_id'], 'ラインなし') ?></select><?php else: ?>—<?php endif; ?></td>
            <?php endif; ?>
            <td><?php if ($isFinalMember): ?><strong>課長</strong><?php elseif ($isSpecialistMember): ?>—<?php else: ?><label class="check small"><input type="checkbox" name="reviewer[<?= $memberUserId ?>]" value="1" <?= $isReviewerMember ? 'checked' : '' ?>> 確認者</label><?php endif; ?></td>
            <?php if ($isTeamScope): ?>
              <td><?php if ($isFinalMember): ?>課全体<?php elseif ($isSpecialistMember): ?>—<?php else: ?><select name="reviewer_team[<?= $memberUserId ?>]" aria-label="<?= h($memberRow['display_name']) ?>の担当のライン"><?= $renderTeamOptions($memberRow['reviewer_team_id'] === null ? null : (int) $memberRow['reviewer_team_id'], '課全体') ?></select><?php endif; ?></td>
            <?php endif; ?>
            <td><?php if ($isFinalMember): ?>常にする<?php elseif ($isSpecialistMember): ?>—<?php else: ?><label class="check small"><input type="checkbox" name="does_check[<?= $memberUserId ?>]" value="1" <?= $doesCheckChecked ? 'checked' : '' ?>> する</label><?php endif; ?></td>
            <td><?php if ($isSpecialistMember): ?>—<?php else: ?><input type="checkbox" name="field_admin[<?= $memberUserId ?>]" value="1" <?= (int) $memberRow['is_field_admin'] === 1 ? 'checked' : '' ?> aria-label="<?= h($memberRow['display_name']) ?>を項目管理者にする"><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <button type="submit" class="primary">確認者と課員を保存</button>
    </form>

    <h3 id="dept-concurrent">兼務の確認者を足す</h3>
    <p class="note"><?= h_phrases('ほかの課に所属している人（課のない部長などを含む）を、この課の確認者（課長代理・主任など）として兼務させます。足したあと、上の表で担当のライン・チェックするを決めて保存してください。兼務を外すときは、上の表で「確認者」の印を外して保存します。') ?></p>
    <?php if (!$concurrentCandidateRowList): ?>
      <p class="note"><?= h_phrases(msg('兼務の確認者に足せる人はいません。')) ?></p>
    <?php else: ?>
      <?php $concurrentGroupList = [];
      foreach ($concurrentCandidateRowList as $candidateRow) {
          $concurrentGroupList[(string) ($candidateRow['dept_name'] ?? '課なし')][] = $candidateRow;
      } ?>
      <form method="post" action="<?= h($selfUrl) ?>" class="form" data-confirm="<?= h(msg('選んだ人を、この課の兼務の確認者にします。この課の報告を見てコメントできるようになります。よろしいですか？')) ?>">
        <?= form_hidden() ?>
        <input type="hidden" name="action" value="concurrent_add">
        <label for="concurrent_user_id">兼務させる人</label>
        <select id="concurrent_user_id" name="concurrent_user_id" class="tag-picker" data-search-placeholder="名前・ID・課・役職で探す">
          <option value="">（選んでいません）</option>
          <?php foreach ($concurrentGroupList as $groupLabel => $groupRowList): ?>
          <optgroup label="<?= h($groupLabel) ?>">
            <?php foreach ($groupRowList as $candidateRow): ?>
            <option value="<?= (int) $candidateRow['id'] ?>"><?= h((string) $candidateRow['display_name']) ?>（<?= h((string) $candidateRow['login_id']) ?>・<?= h((string) ($candidateRow['dept_name'] ?? '課なし')) ?>・<?= h((string) $candidateRow['role_title']) ?>）</option>
            <?php endforeach; ?>
          </optgroup>
          <?php endforeach; ?>
        </select>
        <button type="submit">兼務の確認者に足す</button>
      </form>
    <?php endif; ?>
  </section>

  <section id="dept-teams" data-tab-title="ライン">
    <?php if (!$isTeamScope): ?><p class="note"><?= h_phrases('この課の管理の仕方は「課全体」です。ラインは「基本」で「ラインごと」にしたときに使います。') ?></p><?php endif; ?>
    <p class="note"><?= h_phrases('「ラインごと」の課で使います。課長代理ごとのラインを作り、「確認者と課員」で確認者の担当のラインと、課員のラインを選びます。ラインを移った人の過去の報告は、今のラインの課長代理・主任が見ます。') ?></p>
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
