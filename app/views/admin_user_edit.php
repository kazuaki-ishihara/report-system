<?php
$fieldValue = function (string $fieldName, $default = '') use ($target, $post) {
    if (isset($post[$fieldName]) && is_string($post[$fieldName])) {
        return $post[$fieldName];
    }
    return $target !== null && isset($target[$fieldName]) ? (string) $target[$fieldName] : $default;
};
$selfUrl = $target === null ? PATH_ADMIN_USER_EDIT : PATH_ADMIN_USER_EDIT . '?id=' . (int) $target['id'];
?>
<section class="card">
  <h1><?= h($target === null ? t('G14', 'user_add_title') : t('G14', 'user_edit_title')) ?></h1>
  <p><a href="<?= h(url(PATH_ADMIN_ORG . '?tab=' . ORG_TAB_USERS)) ?>"><?= h(t('G14', 'back_to_users')) ?></a></p>

  <?php if ($temp !== null): ?>
    <div class="flash flash-info">
      <?= h(t('G14', 'temp_password_label')) ?> <strong class="secret" id="temp-password"><?= h($temp) ?></strong>
      <button type="button" class="small copy-text" data-copy-from="temp-password"><?= h(t('G14', 'copy')) ?></button> <span class="copy-result" aria-live="polite"></span><br>
      <?= h(t('G14', 'temp_password_once')) ?>
    </div>
  <?php endif; ?>
  <?= error_list_html($errors) ?>

  <form method="post" action="<?= h(url($selfUrl)) ?>" class="form">
    <?= form_hidden() ?>
    <input type="hidden" name="action" value="<?= ACTION_SAVE ?>">
    <label for="login_id"><?= h(t('G14', 'login_id')) ?></label>
    <?php if ($target === null): ?>
      <input id="login_id" name="login_id" type="text" maxlength="<?= LOGIN_ID_MAX_LENGTH ?>" inputmode="email" autocapitalize="none" autocorrect="off" spellcheck="false" value="<?= h($fieldValue('login_id')) ?>" required>
      <p class="note"><?= h_phrases(t('G14', 'login_id_note')) ?></p>
    <?php else: ?>
      <p><strong><?= h((string) $target['login_id']) ?></strong></p>
    <?php endif; ?>
    <label for="display_name"><?= h(t('G14', 'display_name')) ?></label>
    <input id="display_name" name="display_name" type="text" maxlength="<?= DISPLAY_NAME_MAX_LENGTH ?>" value="<?= h($fieldValue('display_name')) ?>" required>
    <label for="role_title"><?= h(t('G14', 'role_title_label')) ?></label>
    <select id="role_title" name="role_title">
      <?php foreach ($roleTitles as $roleTitle): ?><option value="<?= h($roleTitle) ?>" <?= $fieldValue('role_title', ROLE_GENERAL) === $roleTitle ? 'selected' : '' ?>><?= h(role_title_text($roleTitle)) ?></option><?php endforeach; ?>
    </select>
    <label for="specialist_title"><?= h(t('G14', 'specialist_label')) ?></label>
    <select id="specialist_title" name="specialist_title">
      <option value=""><?= h(t('G14', 'none_option')) ?></option>
      <?php foreach (SPECIALIST_TITLE_LIST as $specialistTitleOption): ?><option value="<?= h($specialistTitleOption) ?>" <?= $fieldValue('specialist_title', '') === $specialistTitleOption ? 'selected' : '' ?>><?= h(specialist_title_text($specialistTitleOption)) ?></option><?php endforeach; ?>
    </select>
    <p class="note"><?= h_phrases(t('G14', 'specialist_note')) ?></p>
    <label for="department_id"><?= h(t('G14', 'department_label')) ?></label>
    <select id="department_id" name="department_id">
      <option value=""><?= h(t('G14', 'none_option')) ?></option>
      <?php foreach ($departments as $department): $isDepartmentSelected = $target === null && !$post ? true : $fieldValue('department_id') === (string) $department['id']; ?><option value="<?= (int) $department['id'] ?>" <?= $isDepartmentSelected ? 'selected' : '' ?>><?= h($department['name']) ?></option><?php endforeach; ?>
    </select>
    <?php
    $teamOptionListByDepartmentId = [];
    foreach ($teamOptionList as $teamOption) {
        $teamOptionListByDepartmentId[(int) $teamOption['department_id']][] = $teamOption;
    }
    $selectedTeamId = $fieldValue('team_id');
    ?>
    <label for="team_id"><?= h(t('G14', 'team_label')) ?></label>
    <select id="team_id" name="team_id">
      <option value=""><?= h(t('G14', 'none_option')) ?></option>
      <?php foreach ($departments as $department): if (empty($teamOptionListByDepartmentId[(int) $department['id']])) { continue; } ?>
      <optgroup label="<?= h($department['name']) ?>">
        <?php foreach ($teamOptionListByDepartmentId[(int) $department['id']] as $teamOption): ?><option value="<?= (int) $teamOption['id'] ?>" <?= $selectedTeamId === (string) $teamOption['id'] ? 'selected' : '' ?>><?= h($teamOption['name']) ?></option><?php endforeach; ?>
      </optgroup>
      <?php endforeach; ?>
    </select>
    <p class="note"><?= h_phrases(t('G14', 'team_required_note')) ?></p>
    <?php if ($reviewerLineRowList): ?>
    <fieldset class="reviewer-lines">
      <legend><?= h(t('G14', 'reviewer_team_heading')) ?></legend>
      <?php foreach ($reviewerLineRowList as $reviewerLineRow):
          $reviewerDepartmentId = (int) $reviewerLineRow['department_id'];
          $postedReviewerTeam = is_array($post['reviewer_team'] ?? null) && is_string($post['reviewer_team'][$reviewerDepartmentId] ?? null) ? $post['reviewer_team'][$reviewerDepartmentId] : null;
          $selectedReviewerTeam = $postedReviewerTeam ?? ($reviewerLineRow['team_id'] === null ? '' : (string) $reviewerLineRow['team_id']); ?>
        <label for="reviewer_team_<?= $reviewerDepartmentId ?>"><?= h(t('G23', 'reviewer_team_label', ['name' => (string) $reviewerLineRow['name']])) ?></label>
        <select id="reviewer_team_<?= $reviewerDepartmentId ?>" name="reviewer_team[<?= $reviewerDepartmentId ?>]">
          <option value=""><?= h(t('G23', 'undecided')) ?></option>
          <?php foreach ($teamOptionListByDepartmentId[$reviewerDepartmentId] ?? [] as $teamOption): ?><option value="<?= (int) $teamOption['id'] ?>" <?= $selectedReviewerTeam === (string) $teamOption['id'] ? 'selected' : '' ?>><?= h($teamOption['name']) ?></option><?php endforeach; ?>
        </select>
      <?php endforeach; ?>
      <p class="note"><?= h_phrases(t('G14', 'reviewer_team_note')) ?></p>
    </fieldset>
    <?php endif; ?>
    <?php if ($target !== null): ?>
      <label class="check"><input type="checkbox" name="is_active" value="1" <?= $fieldValue('is_active', '1') === '1' ? 'checked' : '' ?>> <?= h(t('G14', 'active')) ?></label>
    <?php endif; ?>
    <?php if ($pendingRemovedRoleTextList): ?>
      <label class="check"><input type="checkbox" name="roles_remove_ok" value="1" required> <?= h(t('G14', 'roles_remove_ok', ['roles' => implode(t('G00', 'list_separator'), $pendingRemovedRoleTextList)])) ?></label>
    <?php endif; ?>
    <button type="submit" class="primary"><?= h($target === null ? t('G14', 'add_and_issue') : t('G00', 'save')) ?></button>
  </form>

  <?php if ($target !== null): ?>
    <h2><?= h(t('G14', 'status_heading')) ?></h2>
    <ul class="list">
      <li><span><?= h(t('G14', 'password_change_label')) ?></span><span><?= (int) $target['must_change_password'] === 1 ? h(t('G14', 'temp_password_unchanged')) : h($target['password_changed_at'] === null ? '—' : display_datetime((string) $target['password_changed_at'])) ?></span></li>
    </ul>
    <h2><?= h(t('G14', 'operations_heading')) ?></h2>
    <div class="actions">
      <?php foreach ([
          [ACTION_TEMP_PASSWORD, t('G14', 'issue_temp_password'), msg('confirm.issue_temp_password')],
          [ACTION_LOGOUT_ALL, t('G14', 'logout_everywhere'), msg('confirm.logout_everywhere')],
      ] as $actionButton): ?>
        <form method="post" action="<?= h(url($selfUrl)) ?>" class="inline" <?= $actionButton[2] !== '' ? 'data-confirm="' . h($actionButton[2]) . '"' : '' ?>>
          <?= form_hidden() ?>
          <input type="hidden" name="action" value="<?= h($actionButton[0]) ?>">
          <button type="submit"><?= h($actionButton[1]) ?></button>
        </form>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
