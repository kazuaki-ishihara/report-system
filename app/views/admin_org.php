<?php
?>
<section class="card wide">
  <h1>組織・ユーザー</h1>
  <nav class="tabs">
    <a href="<?= h(url('/admin/org.php?tab=department')) ?>" class="<?= $tab === 'department' ? 'active' : '' ?>">課</a>
    <a href="<?= h(url('/admin/org.php?tab=users')) ?>" class="<?= $tab === 'users' ? 'active' : '' ?>">ユーザー</a>
  </nav>
  <?php foreach ($errors as $e): ?>
    <div class="flash flash-error" role="alert"><?= h_lines($e) ?></div>
  <?php endforeach; ?>

<?php if ($tab === 'department'): ?>
  <div class="tabbed-sections">
  <section id="dept-basic" data-tab-title="基本">
  <form method="post" action="<?= h(url('/admin/org.php?tab=department')) ?>" class="form">
    <?= form_hidden() ?>
    <input type="hidden" name="action" value="dept_save">
    <label for="e_name">課の名前</label>
    <input id="e_name" name="name" type="text" maxlength="40" value="<?= h((string) $department['name']) ?>" required>
    <button type="submit" class="primary">保存</button>
  </form>
  </section>
  <section id="dept-final" data-tab-title="課長">
  <p class="note"><?= h_phrases('課長を決めます。') ?></p>
  <?php $currentFinalCandidate = null; foreach ($candidates as $candidateRow) { if ((int) $candidateRow['is_final'] === 1) { $currentFinalCandidate = $candidateRow; } } ?>
  <p>今の課長: <strong><?= $currentFinalCandidate === null ? h(msg('課長がいません（確認を完了にできません）')) : h($currentFinalCandidate['display_name']) ?></strong></p>
  <?php if (!empty($finalCheckCandidate)): ?>
  <div class="flash flash-warning" role="alert" id="final-check">
    <p><?= h(msg('{name} さんの役職は「{title}」です。', ['name' => $finalCheckCandidate['display_name'], 'title' => (string) $finalCheckCandidate['role_title']])) ?></p>
    <p><?= h(msg('このまま課長にする場合は、「課長として保存する」を押してください。')) ?></p>
    <form method="post" action="<?= h(url('/admin/org.php?tab=department')) ?>" class="inline-form">
      <?= form_hidden() ?>
      <input type="hidden" name="action" value="final_save">
      <input type="hidden" name="final_user_id" value="<?= (int) $finalCheckCandidate['id'] ?>">
      <input type="hidden" name="role_mismatch_ok" value="1">
      <button type="submit" class="primary">課長として保存する</button>
      <a class="button" href="<?= h(url('/admin/org.php?tab=department#dept-final')) ?>">保存せずに戻る</a>
    </form>
  </div>
  <?php endif; ?>
  <form method="post" action="<?= h(url('/admin/org.php?tab=department')) ?>" class="form"
        data-confirm="<?= h(msg('課長を変えます。課長はこの課の全員の報告を見られるようになります。よろしいですか？')) ?>">
    <?= form_hidden() ?>
    <input type="hidden" name="action" value="final_save">
    <label for="final_user_id">課長</label>
    <select id="final_user_id" name="final_user_id" class="tag-picker" data-search-placeholder="名前・ID・役職で探す">
      <option value="">（課長なし）</option>
      <?php foreach ($candidates as $candidateRow): ?>
      <option value="<?= (int) $candidateRow['id'] ?>" <?= (int) $candidateRow['is_final'] === 1 ? 'selected' : '' ?>><?= h($candidateRow['display_name']) ?>（<?= h((string) $candidateRow['login_id']) ?>・<?= h((string) $candidateRow['role_title']) ?>）</option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="primary">課長を保存</button>
  </form>
  </section>
  <section id="dept-members" data-tab-title="課員">
  <p class="note"><?= h_phrases('この課の有効な人です。') ?></p>
  <?php if (!$memberRowList): ?>
    <p class="note"><?= h_phrases(msg('この課に所属している人はいません。')) ?></p>
  <?php else: ?>
    <table class="table" id="department-member-list">
      <thead><tr><th>名前</th><th>ログイン ID</th><th>役職</th><th>ライン</th><th>役割</th></tr></thead>
      <tbody>
      <?php foreach ($memberRowList as $memberRow): ?>
        <tr>
          <td><a href="<?= h(url('/admin/user_edit.php?id=' . (int) $memberRow['id'])) ?>"><?= h((string) $memberRow['display_name']) ?></a></td>
          <td><?= h((string) $memberRow['login_id']) ?></td>
          <td><?= h(display_role_title((int) $memberRow['id'], (string) $memberRow['role_title'])) ?></td>
          <td><?= h((string) ($memberRow['team_name'] ?? '')) ?></td>
          <td><?= (int) $memberRow['is_reviewer'] === 1 ? h(reviewer_role_label((int) $memberRow['id'], (string) $memberRow['role_title'], (int) $memberRow['is_final'] === 1)) . ($memberRow['reviewer_team_name'] !== null ? '（' . h((string) $memberRow['reviewer_team_name']) . '）' : '') : '' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
  </section>
  </div>

<?php elseif ($tab === 'users'): ?>
  <form method="get" action="<?= h(url('/admin/org.php')) ?>" class="filters">
    <input type="hidden" name="tab" value="users">
    <select name="state">
      <option value="active" <?= $state === 'active' ? 'selected' : '' ?>>有効</option>
      <option value="inactive" <?= $state === 'inactive' ? 'selected' : '' ?>>無効</option>
      <option value="all" <?= $state === 'all' ? 'selected' : '' ?>>すべて</option>
    </select>
    <input type="text" name="q" value="<?= h($q) ?>" placeholder="ID・名前で検索">
    <button type="submit">絞り込む</button>
    <a class="button" href="<?= h(url('/admin/user_edit.php')) ?>">＋ ユーザーを追加</a>
  </form>
  <input type="search" class="table-filter" data-filter-table="#user-table" placeholder="この一覧をさらに絞り込む" hidden>
  <table class="table" id="user-table">
    <thead><tr><th>ログイン ID</th><th>表示名</th><th>役職</th><th>ライン</th><th>役割</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <tr class="<?= (int) $u['is_active'] === 1 ? '' : 'muted' ?>">
        <td><?= h((string) $u['login_id']) ?></td>
        <td><?= h($u['display_name']) ?></td>
        <td><?= h(display_role_title((int) $u['id'], (string) $u['role_title'])) ?></td>
        <td><?= h((string) ($u['team_name'] ?? '')) ?></td>
        <td><?= h((string) $u['roles']) ?><?php if ((int) $u['final_department_count'] > 0 && !role_title_fits_final((string) $u['role_title'])): ?>
          <span class="tag tag-open" title="<?= h(msg('役職は「{title}」です。', ['title' => (string) $u['role_title']])) ?>">役職と役割が異なる</span><?php endif; ?></td>
        <td><a href="<?= h(url('/admin/user_edit.php?id=' . (int) $u['id'])) ?>">編集</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

<?php endif; ?>
</section>
