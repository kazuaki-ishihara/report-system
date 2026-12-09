<?php
?>
<section class="card wide">
  <h1><?= h(t('G14', 'title')) ?></h1>
  <nav class="tabs">
    <a href="<?= h(url(PATH_ADMIN_ORG . '?tab=' . ORG_TAB_DEPARTMENT)) ?>" class="<?= $tab === ORG_TAB_DEPARTMENT ? 'active' : '' ?>"><?= h(t('G14', 'tab.department')) ?></a>
    <a href="<?= h(url(PATH_ADMIN_ORG . '?tab=' . ORG_TAB_USERS)) ?>" class="<?= $tab === ORG_TAB_USERS ? 'active' : '' ?>"><?= h(t('G14', 'tab.users')) ?></a>
  </nav>
  <?= error_list_html($errors) ?>

<?php if ($tab === ORG_TAB_DEPARTMENT): ?>
  <div class="tabbed-sections">
  <section id="dept-basic" data-tab-title="<?= h(t('G14', 'section.basic')) ?>">
  <form method="post" action="<?= h(url(PATH_ADMIN_ORG . '?tab=' . ORG_TAB_DEPARTMENT)) ?>" class="form">
    <?= form_hidden() ?>
    <input type="hidden" name="action" value="<?= ACTION_DEPT_SAVE ?>">
    <label for="e_name"><?= h(t('G14', 'department_name')) ?></label>
    <input id="e_name" name="name" type="text" maxlength="<?= DEPARTMENT_NAME_MAX_LENGTH ?>" value="<?= h((string) $department['name']) ?>" required>
    <button type="submit" class="primary"><?= h(t('G00', 'save')) ?></button>
  </form>
  </section>
  <section id="dept-final" data-tab-title="<?= h(t('G14', 'section.final')) ?>">
  <p class="note"><?= h_phrases(t('G14', 'final_note')) ?></p>
  <?php $currentFinalCandidate = null; foreach ($candidates as $candidateRow) { if ((int) $candidateRow['is_final'] === 1) { $currentFinalCandidate = $candidateRow; } } ?>
  <p><?= h(t('G14', 'current_final')) ?> <strong><?= $currentFinalCandidate === null ? h(msg('warning.no_final')) : h($currentFinalCandidate['display_name']) ?></strong></p>
  <?php if (!empty($finalCheckCandidate)): ?>
  <div class="flash flash-warning" role="alert" id="final-check">
    <p><?= h(msg('warning.final_role_title_mismatch', ['name' => $finalCheckCandidate['display_name'], 'title' => (string) $finalCheckCandidate['role_title']])) ?></p>
    <p><?= h(msg('confirm.save_as_final')) ?></p>
    <form method="post" action="<?= h(url(PATH_ADMIN_ORG . '?tab=' . ORG_TAB_DEPARTMENT)) ?>" class="inline-form">
      <?= form_hidden() ?>
      <input type="hidden" name="action" value="<?= ACTION_FINAL_SAVE ?>">
      <input type="hidden" name="final_user_id" value="<?= (int) $finalCheckCandidate['id'] ?>">
      <input type="hidden" name="role_mismatch_ok" value="1">
      <button type="submit" class="primary"><?= h(t('G14', 'save_as_final')) ?></button>
      <a class="button" href="<?= h(url(PATH_ADMIN_ORG . '?tab=' . ORG_TAB_DEPARTMENT . '#dept-final')) ?>"><?= h(t('G14', 'back_without_saving')) ?></a>
    </form>
  </div>
  <?php endif; ?>
  <form method="post" action="<?= h(url(PATH_ADMIN_ORG . '?tab=' . ORG_TAB_DEPARTMENT)) ?>" class="form"
        data-confirm="<?= h(msg('confirm.change_final')) ?>">
    <?= form_hidden() ?>
    <input type="hidden" name="action" value="<?= ACTION_FINAL_SAVE ?>">
    <label for="final_user_id"><?= h(t('G14', 'final_label')) ?></label>
    <select id="final_user_id" name="final_user_id" class="tag-picker" data-search-placeholder="<?= h(t('G14', 'search_candidates')) ?>">
      <option value=""><?= h(t('G14', 'no_final_option')) ?></option>
      <?php foreach ($candidates as $candidateRow): ?>
      <option value="<?= (int) $candidateRow['id'] ?>" <?= (int) $candidateRow['is_final'] === 1 ? 'selected' : '' ?>><?= h(t('G14', 'candidate_option', ['name' => $candidateRow['display_name'], 'login' => (string) $candidateRow['login_id'], 'title' => role_title_text((string) $candidateRow['role_title'])])) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="primary"><?= h(t('G14', 'save_final')) ?></button>
  </form>
  </section>
  <section id="dept-members" data-tab-title="<?= h(t('G14', 'section.members')) ?>">
  <p class="note"><?= h_phrases(t('G14', 'members_note')) ?></p>
  <?php if (!$memberRowList): ?>
    <p class="note"><?= h_phrases(t('G14', 'no_members')) ?></p>
  <?php else: ?>
    <table class="table" id="department-member-list">
      <thead><tr><th><?= h(t('G14', 'col.name')) ?></th><th><?= h(t('G14', 'col.login_id')) ?></th><th><?= h(t('G14', 'col.role_title')) ?></th><th><?= h(t('G14', 'col.team')) ?></th><th><?= h(t('G14', 'col.role')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($memberRowList as $memberRow): ?>
        <tr>
          <td><a href="<?= h(url(PATH_ADMIN_USER_EDIT . '?id=' . (int) $memberRow['id'])) ?>"><?= h((string) $memberRow['display_name']) ?></a></td>
          <td><?= h((string) $memberRow['login_id']) ?></td>
          <td><?= h(display_role_title((int) $memberRow['id'], (string) $memberRow['role_title'])) ?></td>
          <td><?= h((string) ($memberRow['team_name'] ?? '')) ?></td>
          <td><?= (int) $memberRow['is_reviewer'] === 1 ? h($memberRow['reviewer_team_name'] !== null ? t('G14', 'reviewer_with_team', ['role' => reviewer_role_label((int) $memberRow['id'], (string) $memberRow['role_title'], (int) $memberRow['is_final'] === 1), 'team' => (string) $memberRow['reviewer_team_name']]) : reviewer_role_label((int) $memberRow['id'], (string) $memberRow['role_title'], (int) $memberRow['is_final'] === 1))  : '' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
  </section>
  </div>

<?php elseif ($tab === ORG_TAB_USERS): ?>
  <form method="get" action="<?= h(url(PATH_ADMIN_ORG)) ?>" class="filters">
    <input type="hidden" name="tab" value="<?= ORG_TAB_USERS ?>">
    <select name="state">
      <option value="<?= USER_STATE_FILTER_ACTIVE ?>" <?= $state === USER_STATE_FILTER_ACTIVE ? 'selected' : '' ?>><?= h(t('G14', 'filter.active')) ?></option>
      <option value="<?= USER_STATE_FILTER_INACTIVE ?>" <?= $state === USER_STATE_FILTER_INACTIVE ? 'selected' : '' ?>><?= h(t('G14', 'filter.inactive')) ?></option>
      <option value="<?= USER_STATE_FILTER_ALL ?>" <?= $state === USER_STATE_FILTER_ALL ? 'selected' : '' ?>><?= h(t('G14', 'filter.all')) ?></option>
    </select>
    <input type="text" name="q" value="<?= h($searchText) ?>" placeholder="<?= h(t('G14', 'search_label')) ?>">
    <button type="submit"><?= h(t('G14', 'search_button')) ?></button>
    <a class="button" href="<?= h(url(PATH_ADMIN_USER_EDIT)) ?>"><?= h(t('G14', 'add_user')) ?></a>
  </form>
  <input type="search" class="table-filter" data-filter-table="#user-table" placeholder="<?= h(t('G14', 'filter_note')) ?>" hidden>
  <table class="table" id="user-table">
    <thead><tr><th><?= h(t('G14', 'col.login_id')) ?></th><th><?= h(t('G14', 'col.display_name')) ?></th><th><?= h(t('G14', 'col.role_title')) ?></th><th><?= h(t('G14', 'col.team')) ?></th><th><?= h(t('G14', 'col.role')) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $listedUser): ?>
      <tr class="<?= (int) $listedUser['is_active'] === 1 ? '' : 'muted' ?>">
        <td><?= h((string) $listedUser['login_id']) ?></td>
        <td><?= h($listedUser['display_name']) ?></td>
        <td><?= h(display_role_title((int) $listedUser['id'], (string) $listedUser['role_title'])) ?></td>
        <td><?= h((string) ($listedUser['team_name'] ?? '')) ?></td>
        <td><?= h((string) $listedUser['roles']) ?><?php if ((int) $listedUser['final_department_count'] > 0 && !role_title_fits_final((string) $listedUser['role_title'])): ?>
          <span class="tag tag-open" title="<?= h(t('G14', 'role_title_is', ['title' => role_title_text((string) $listedUser['role_title'])])) ?>"><?= h(t('G14', 'role_mismatch')) ?></span><?php endif; ?></td>
        <td><a href="<?= h(url(PATH_ADMIN_USER_EDIT . '?id=' . (int) $listedUser['id'])) ?>"><?= h(t('G14', 'edit')) ?></a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

<?php endif; ?>
</section>
