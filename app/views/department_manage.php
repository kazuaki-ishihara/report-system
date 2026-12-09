<?php
$departmentId = (int) $department['id'];
$selfUrl = url(PATH_ADMIN_DEPARTMENT);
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
  <h1><?= h(t('G23', 'title')) ?></h1>
  <h2><?= h($department['name']) ?></h2>
  <?= error_list_html($errorTextList) ?>
  <?php if (!empty($lineProblemTextList)): ?><div class="flash flash-info" role="status"><?= h_lines(msg('warning.line_missing_in_department') . "\n" . implode("\n", $lineProblemTextList)) ?></div><?php endif; ?>

  <div class="tabbed-sections">
  <section id="dept-basic" data-tab-title="<?= h(t('G23', 'tab.basic')) ?>">
    <form method="post" action="<?= h($selfUrl) ?>" class="form">
      <?= form_hidden() ?>
      <input type="hidden" name="action" value="<?= ACTION_SETTINGS_SAVE ?>">
      <label for="close_day"><?= h(t('G23', 'close_day')) ?></label>
      <input id="close_day" name="close_day" type="number" min="<?= CLOSE_DAY_MIN ?>" max="<?= CLOSE_DAY_MAX ?>" value="<?= h((string) $department['close_day']) ?>">
      <p class="note"><?= h_phrases(t('G23', 'line_scope_note')) ?></p>
      <button type="submit" class="primary"><?= h(t('G00', 'save')) ?></button>
    </form>
  </section>

  <section id="dept-members" data-tab-title="<?= h(t('G23', 'tab.members')) ?>">
    <p class="note"><?= h_phrases(msg('info.line_required_roles')) ?></p>
    <?php if ($activeTeamList === []): ?><p class="note no-line-guide"><?= h_phrases(msg('info.no_teams_yet')) ?></p><?php endif; ?>
    <form method="post" action="<?= h($selfUrl) ?>" class="form" data-confirm="<?= h(msg('confirm.save_reviewers')) ?>">
      <?= form_hidden() ?>
      <input type="hidden" name="action" value="<?= ACTION_MEMBERS_SAVE ?>">
      <input type="search" class="table-filter" data-filter-table="#department-member-table" placeholder="<?= h(t('G23', 'filter_members')) ?>" hidden>
      <table class="table" id="department-member-table">
        <thead><tr><th><?= h(t('G23', 'col.name')) ?></th><th><?= h(t('G23', 'col.role_title')) ?></th><th><?= h(t('G23', 'col.team')) ?></th><th><?= h(t('G23', 'col.reviewer')) ?></th><th><?= h(t('G23', 'col.reviewer_team')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($memberRowList as $memberRow):
            $memberUserId = (int) $memberRow['id'];
            $isFinalMember = (int) $memberRow['is_final'] === 1;
            $isReviewerMember = (int) $memberRow['is_reviewer'] === 1;
            $isSpecialistMember = specialist_title_of($memberUserId) !== '';
            $isDepartmentMember = (int) $memberRow['department_id'] === $departmentId; ?>
          <tr>
            <td><?= h($memberRow['display_name']) ?> <span class="note"><?= h((string) $memberRow['login_id']) ?></span></td>
            <td><?= h(display_role_title($memberUserId, (string) $memberRow['role_title'])) ?></td>
            <td><?php if ($isDepartmentMember): ?><select name="member_team[<?= $memberUserId ?>]" aria-label="<?= h(t('G23', 'member_team_label', ['name' => $memberRow['display_name']])) ?>"><?= $renderTeamOptions($memberRow['team_id'] === null ? null : (int) $memberRow['team_id'], t('G23', 'no_team')) ?></select><?php else: ?>—<?php endif; ?></td>
            <td><?php if ($isFinalMember): ?><strong><?= h(t('G00', 'final_reviewer')) ?></strong><?php elseif ($isSpecialistMember): ?>—<?php else: ?><label class="check small"><input type="checkbox" name="reviewer[<?= $memberUserId ?>]" value="1" <?= $isReviewerMember ? 'checked' : '' ?>> <?= h(t('G00', 'reviewer')) ?></label><?php endif; ?></td>
            <td><?php if ($isFinalMember): ?><?= h(t('G23', 'all_teams')) ?><?php elseif ($isSpecialistMember): ?>—<?php else: ?><select name="reviewer_team[<?= $memberUserId ?>]" aria-label="<?= h(t('G23', 'reviewer_team_label', ['name' => $memberRow['display_name']])) ?>"><?= $renderTeamOptions($memberRow['reviewer_team_id'] === null ? null : (int) $memberRow['reviewer_team_id'], t('G23', 'undecided')) ?></select><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <button type="submit" class="primary"><?= h(t('G23', 'save_members')) ?></button>
    </form>

  </section>

  <section id="dept-teams" data-tab-title="<?= h(t('G23', 'tab.teams')) ?>">
    <p class="note"><?= h_phrases(t('G23', 'teams_note')) ?></p>
    <?php foreach ($teamList as $teamRow): ?>
      <form method="post" action="<?= h($selfUrl) ?>" class="filters">
        <?= form_hidden() ?>
        <input type="hidden" name="action" value="<?= ACTION_TEAM_UPDATE ?>"><input type="hidden" name="team_id" value="<?= (int) $teamRow['id'] ?>">
        <span class="tag" title="<?= h(t('G23', 'line_no_title')) ?>"><?= (int) $teamRow['line_no'] ?></span>
        <input type="text" name="team_name" value="<?= h($teamRow['name']) ?>" maxlength="<?= TEAM_NAME_MAX_LENGTH ?>" aria-label="<?= h(t('G23', 'team_name_label', ['line' => (int) $teamRow['line_no']])) ?>">
        <label class="check"><input type="checkbox" name="team_active" value="1" <?= (int) $teamRow['is_active'] === 1 ? 'checked' : '' ?>> <?= h(t('G23', 'active')) ?></label>
        <button type="submit" class="small"><?= h(t('G00', 'save')) ?></button>
      </form>
    <?php endforeach; ?>
    <form method="post" action="<?= h($selfUrl) ?>" class="filters">
      <?= form_hidden() ?>
      <input type="hidden" name="action" value="<?= ACTION_TEAM_ADD ?>">
      <input type="text" name="team_name" maxlength="<?= TEAM_NAME_MAX_LENGTH ?>" placeholder="<?= h(t('G23', 'team_example')) ?>" aria-label="<?= h(t('G23', 'new_team_name')) ?>">
      <button type="submit" class="small"><?= h(t('G23', 'add_team')) ?></button>
    </form>
  </section>
  </div>
</section>
