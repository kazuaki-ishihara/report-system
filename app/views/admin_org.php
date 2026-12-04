<?php
/** @var string $tab */
/** @var array $errors */
/** @var array<int, array<int, array<string, int|string|null>>> $memberRowListByDepartmentId 課 ID => 有効な課員（課の一覧と課の編集の「課員」。タブ departments のとき） */
/** @var array<int, array<string, int|string|null>> $concurrentRowListByDepartmentId 課 ID => 兼務でその課の課長・確認者をしている人 */
?>
<section class="card wide">
  <h1>組織・ユーザー</h1>
  <nav class="tabs">
    <a href="<?= h(url('/admin/org.php?tab=departments')) ?>" class="<?= $tab === 'departments' ? 'active' : '' ?>">課</a>
    <a href="<?= h(url('/admin/org.php?tab=users')) ?>" class="<?= $tab === 'users' ? 'active' : '' ?>">ユーザー</a>
    <a href="<?= h(url('/admin/org.php?tab=words')) ?>" class="<?= $tab === 'words' ? 'active' : '' ?>">注意の言葉</a>
    <a href="<?= h(url('/admin/org.php?tab=bulk')) ?>" class="<?= $tab === 'bulk' ? 'active' : '' ?>">一括（CSV）</a>
  </nav>
  <?php foreach ($errors as $e): ?>
    <div class="flash flash-error" role="alert"><?= h_lines($e) ?></div>
  <?php endforeach; ?>

<?php if ($tab === 'departments'): ?>
  <p><a class="button" href="<?= h(url('/admin/org.php?tab=departments&new=1')) ?>">＋ 課を追加</a></p>
  <?php if ($newForm): ?>
    <form method="post" action="<?= h(url('/admin/org.php?tab=departments')) ?>" class="form">
      <?= form_hidden() ?>
      <input type="hidden" name="action" value="dept_save">
      <label for="name">課の名前</label>
      <input id="name" name="name" type="text" maxlength="40" required>
      <p class="note"><?= h_phrases('課の名前には人名を入れないことをおすすめします（例: A課）。') ?></p>
      <label for="sort_order">並び順</label>
      <input id="sort_order" name="sort_order" type="number" min="0" max="999999" step="1" value="0">
      <button type="submit" class="primary">追加する</button>
    </form>
  <?php endif; ?>

  <?php if ($edit !== null): ?>
    <div class="edit-panel">
    <h2><?= h($edit['name']) ?> の編集 <a class="note" href="<?= h(url('/admin/org.php?tab=departments')) ?>">閉じる</a></h2>
    <div class="tabbed-sections">
    <section id="dept-basic" data-tab-title="基本">
    <form method="post" action="<?= h(url('/admin/org.php?tab=departments&edit=' . (int) $edit['id'])) ?>" class="form">
      <?= form_hidden() ?>
      <input type="hidden" name="action" value="dept_save">
      <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
      <label for="e_name">課の名前</label>
      <input id="e_name" name="name" type="text" maxlength="40" value="<?= h($edit['name']) ?>" required>
      <label for="e_sort">並び順</label>
      <input id="e_sort" name="sort_order" type="number" min="0" max="999999" step="1" value="<?= (int) $edit['sort_order'] ?>">
      <label class="check"><input type="checkbox" name="is_active" value="1" <?= (int) $edit['is_active'] === 1 ? 'checked' : '' ?>> 有効</label>
      <label class="check"><input type="checkbox" name="is_management" value="1" <?= $managementDepartmentId === (int) $edit['id'] ? 'checked' : '' ?>> この課をシステムの管理担当にする（この課の課長が、画面の文言（メッセージ）を変えられる。1 つの課だけ）</label>
      <?php /** @var array|null $headCandidateList 課の部長の候補（K-083。migrate.php の前は null） */ ?>
      <?php if ($headCandidateList !== null): ?>
      <label for="e_head">この課の部長（困った書き込みの知らせを最初に受け取る人）</label>
      <select id="e_head" name="head_user_id">
        <option value="">（なし。知らせは人財管理者へ）</option>
        <?php foreach ($headCandidateList as $headCandidate): ?><option value="<?= (int) $headCandidate['id'] ?>" <?= (int) ($edit['head_user_id'] ?? 0) === (int) $headCandidate['id'] ? 'selected' : '' ?>><?= h($headCandidate['display_name'] . '（' . $headCandidate['login_id'] . '）') ?></option><?php endforeach; ?>
      </select>
      <p class="note"><?= h_phrases('部長以上の印か、役職が部長の人から選びます。困った書き込みの知らせは、まずこの人に届き、7 日たっても対応がないと人財管理者に上がります。') ?></p>
      <?php endif; ?>
      <button type="submit" class="primary">保存</button>
    </form>
    </section>
    <section id="dept-final" data-tab-title="課長">
    <p class="note"><?= h_phrases('この課の課長（最終確認者）を決めます。課長代理・主任（確認者）・チェックする人・項目管理者・ライン・締め日・管理の仕方は、この課の課長が「課の管理」の画面で決めます（システム管理者は、個々の課の管理はしません）。') ?></p>
    <?php $currentFinalCandidate = null; foreach ($candidates as $candidateRow) { if ((int) $candidateRow['is_final'] === 1) { $currentFinalCandidate = $candidateRow; } } ?>
    <p>今の課長: <strong><?= $currentFinalCandidate === null ? h(msg('課長がいません（確認を完了にできません）')) : h($currentFinalCandidate['display_name']) ?></strong></p>
    <?php if (!empty($finalCheckCandidate)): /* 役職が課長・部長でない人を課長に選んだときの確かめ（K-069） */ ?>
    <div class="flash flash-warning" role="alert" id="final-check">
      <p><?= h(msg('{name} さんの役職は「{title}」です。課長にすると、この課の全員の報告（「限定」の項目を含む）を見られるようになり、課の管理・臨時の調査・出力・確認の完了もできるようになります。', ['name' => $finalCheckCandidate['display_name'], 'title' => (string) $finalCheckCandidate['role_title']])) ?></p>
      <p><?= h(msg('課長の代わりやお試しなど、役職と異なる役割をお任せする場合のみ、「課長として保存する」を押してください。役職が誤っている場合は、先にユーザーの編集で役職を変更してください。')) ?></p>
      <form method="post" action="<?= h(url('/admin/org.php?tab=departments&edit=' . (int) $edit['id'])) ?>" class="inline-form">
        <?= form_hidden() ?>
        <input type="hidden" name="action" value="final_save">
        <input type="hidden" name="dept_id" value="<?= (int) $edit['id'] ?>">
        <input type="hidden" name="final_user_id" value="<?= (int) $finalCheckCandidate['id'] ?>">
        <input type="hidden" name="role_mismatch_ok" value="1">
        <button type="submit" class="primary">課長として保存する</button>
        <a class="button" href="<?= h(url('/admin/org.php?tab=departments&edit=' . (int) $edit['id'] . '#dept-final')) ?>">保存せずに戻る</a>
      </form>
    </div>
    <?php endif; ?>
    <form method="post" action="<?= h(url('/admin/org.php?tab=departments&edit=' . (int) $edit['id'])) ?>" class="form"
          data-confirm="<?= h(msg('課長を変えます。課長はこの課の全員の報告（「限定」の項目を含む）を見られるようになります。よろしいですか？')) ?>">
      <?= form_hidden() ?>
      <input type="hidden" name="action" value="final_save">
      <input type="hidden" name="dept_id" value="<?= (int) $edit['id'] ?>">
      <label for="final_user_id">課長</label>
      <select id="final_user_id" name="final_user_id" class="tag-picker" data-search-placeholder="名前・ID・課・役職で探す">
        <option value="">（課長なし）</option>
        <?php foreach ($candidateGroups as $groupLabel => $groupRows): if (empty($groupRows)) { continue; } ?>
        <optgroup label="<?= h($groupLabel) ?>">
          <?php foreach ($groupRows as $candidateRow): ?>
          <option value="<?= (int) $candidateRow['id'] ?>" <?= (int) $candidateRow['is_final'] === 1 ? 'selected' : '' ?>><?= h($candidateRow['display_name']) ?>（<?= h((string) $candidateRow['login_id']) ?>・<?= h((string) ($candidateRow['dept_name'] ?? '課なし')) ?>・<?= h((string) $candidateRow['role_title']) ?>）</option>
          <?php endforeach; ?>
        </optgroup>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="primary">課長を保存</button>
    </form>
    </section>
    <section id="dept-members" data-tab-title="課員">
    <?php $editMemberRowList = $memberRowListByDepartmentId[(int) $edit['id']] ?? [];
    $editConcurrentRowList = $concurrentRowListByDepartmentId[(int) $edit['id']] ?? []; ?>
    <p class="note"><?= h_phrases('この課に所属している有効な人と、兼務でこの課の課長・確認者をしている人です。所属・ラインはユーザーの編集か一括（CSV）、課長代理・主任・ラインは、この課の課長が「課の管理」で決めます。') ?></p>
    <?php if (!$editMemberRowList && !$editConcurrentRowList): ?>
      <p class="note"><?= h_phrases(msg('この課に所属している人はいません。')) ?></p>
    <?php else: ?>
      <table class="table" id="department-member-list">
        <thead><tr><th>名前</th><th>ログイン ID</th><th>役職</th><th>ライン</th><th>役割</th></tr></thead>
        <tbody>
        <?php foreach ($editMemberRowList as $memberRow): ?>
          <tr>
            <td><a href="<?= h(url('/admin/user_edit.php?id=' . (int) $memberRow['id'])) ?>"><?= h((string) $memberRow['display_name']) ?></a></td>
            <td><?= h((string) $memberRow['login_id']) ?></td>
            <td><?= h(display_role_title((int) $memberRow['id'], (string) $memberRow['role_title'])) ?></td>
            <td><?= h((string) ($memberRow['team_name'] ?? '')) ?></td>
            <td><?= (int) $memberRow['is_reviewer'] === 1 ? h(reviewer_role_label((int) $memberRow['id'], (string) $memberRow['role_title'], (int) $memberRow['is_final'] === 1)) . ($memberRow['reviewer_team_name'] !== null ? '（' . h((string) $memberRow['reviewer_team_name']) . '）' : '') : '' ?></td>
          </tr>
        <?php endforeach; ?>
        <?php foreach ($editConcurrentRowList as $concurrentRow): ?>
          <tr>
            <td><a href="<?= h(url('/admin/user_edit.php?id=' . (int) $concurrentRow['id'])) ?>"><?= h((string) $concurrentRow['display_name']) ?></a> <span class="tag">兼務（<?= h((string) ($concurrentRow['home_department_name'] ?? '課なし')) ?>）</span></td>
            <td><?= h((string) $concurrentRow['login_id']) ?></td>
            <td><?= h(display_role_title((int) $concurrentRow['id'], (string) $concurrentRow['role_title'])) ?></td>
            <td>—</td>
            <td><?= h(reviewer_role_label((int) $concurrentRow['id'], (string) $concurrentRow['role_title'], (int) $concurrentRow['is_final'] === 1)) . ($concurrentRow['reviewer_team_name'] !== null ? '（' . h((string) $concurrentRow['reviewer_team_name']) . '）' : '') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
    </section>
    <section id="dept-succession" data-tab-title="引き継ぎ">
    <p class="note"><?= h_phrases('組織の改訂で課をまとめた・分けた・作り直したときに、改訂の前の課を選びます。この課の確認者（課長を含む）が、選んだ課の過去の報告も見られるようになります（前月との比べ・検索を含む）。改訂の前の課を無効にしても、報告は残ります。') ?></p>
    <form method="post" action="<?= h(url('/admin/org.php?tab=departments&edit=' . (int) $edit['id'])) ?>" class="form"
          data-confirm="<?= h(msg('この課の確認者が、選んだ課の過去の報告を見られるようになります。保存しますか？')) ?>">
      <?= form_hidden() ?>
      <input type="hidden" name="action" value="succession_save">
      <input type="hidden" name="dept_id" value="<?= (int) $edit['id'] ?>">
      <div class="choices">
        <?php foreach ($allDepartmentList as $otherDepartment): ?>
          <label class="choice"><input type="checkbox" name="predecessor_ids[]" value="<?= (int) $otherDepartment['id'] ?>" <?= isset($predecessorIdSet[(int) $otherDepartment['id']]) ? 'checked' : '' ?>>
            <?= h($otherDepartment['name']) ?><?= (int) $otherDepartment['is_active'] === 1 ? '' : '（無効）' ?></label>
        <?php endforeach; ?>
      </div>
      <button type="submit">引き継ぐ課を保存</button>
    </form>
    </section>
    </div>
    </div>
  <?php endif; ?>

  <?php /** @var bool $showInactiveDepartments 無効の課も出すか */ ?>
  <?php /** @var int $inactiveDepartmentCount 無効の課の数 */ ?>
  <?php if ($inactiveDepartmentCount > 0): ?>
    <p class="note">
      <?php if ($showInactiveDepartments): ?>無効の課（<?= (int) $inactiveDepartmentCount ?> 課）も出しています。 <a href="<?= h(url('/admin/org.php?tab=departments')) ?>">有効の課だけを見る</a>
      <?php else: ?>無効の課（<?= (int) $inactiveDepartmentCount ?> 課）は出していません。 <a href="<?= h(url('/admin/org.php?tab=departments&dept_state=all')) ?>">無効の課も見る</a><?php endif; ?>
    </p>
  <?php endif; ?>
  <table class="table">
    <thead><tr><th>課</th><th>課員</th><th>締め日</th><th>確認者</th><th>状態</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($departments as $d): ?>
      <tr>
        <td><?= h($d['name']) ?></td>
        <td><?php $listMemberRowList = $memberRowListByDepartmentId[(int) $d['id']] ?? [];
            $listConcurrentRowList = $concurrentRowListByDepartmentId[(int) $d['id']] ?? []; ?>
          <?php if (!$listMemberRowList && !$listConcurrentRowList): ?>0 人<?php else: ?>
          <details class="department-member-details">
            <summary><?= count($listMemberRowList) ?> 人<?= $listConcurrentRowList ? '（兼務 ' . count($listConcurrentRowList) . ' 人）' : '' ?></summary>
            <ul class="department-member-names">
              <?php foreach ($listMemberRowList as $memberRow): ?>
                <li><?= h((string) $memberRow['display_name']) ?><?= (int) $memberRow['is_reviewer'] === 1 ? ' <span class="tag">' . h(reviewer_role_label((int) $memberRow['id'], (string) $memberRow['role_title'], (int) $memberRow['is_final'] === 1)) . '</span>' : '' ?><?= $memberRow['team_name'] !== null ? ' <span class="note">' . h((string) $memberRow['team_name']) . '</span>' : '' ?></li>
              <?php endforeach; ?>
              <?php foreach ($listConcurrentRowList as $concurrentRow): ?>
                <li><?= h((string) $concurrentRow['display_name']) ?> <span class="tag">兼務の<?= h(reviewer_role_label((int) $concurrentRow['id'], (string) $concurrentRow['role_title'], (int) $concurrentRow['is_final'] === 1)) ?></span> <span class="note"><?= h((string) ($concurrentRow['home_department_name'] ?? '課なし')) ?></span></li>
              <?php endforeach; ?>
            </ul>
            <a href="<?= h(url('/admin/org.php?tab=users&dept=' . (int) $d['id'])) ?>">ユーザーの一覧で見る</a>
          </details>
          <?php endif; ?></td>
        <td><?= $d['close_day'] === null ? '—' : ((int) $d['close_day'] === 31 ? '月末' : (int) $d['close_day'] . '日') ?></td>
        <td><?php foreach ($reviewers[(int) $d['id']] ?? [] as $r): ?>
          <span class="tag"><?= h(reviewer_role_label((int) $r['user_id'], (string) $r['role_title'], (int) $r['is_final'] === 1)) ?> <?= h($r['display_name']) ?></span>
        <?php endforeach; ?>
          <?php $hasFinalReviewer = (bool) array_filter($reviewers[(int) $d['id']] ?? [], function (array $reviewerRow): bool { return (int) $reviewerRow['is_final'] === 1; }); ?>
          <?php if ((int) $d['is_active'] === 1 && !$hasFinalReviewer): ?><span class="tag tag-open"><?= h_phrases(msg('課長がいません（確認を完了にできません）')) ?></span><?php endif; ?>
          <?php if (!empty($predecessorNameListByDepartmentId[(int) $d['id']])): ?><br><span class="note">引き継ぎ: <?= h(implode('、', $predecessorNameListByDepartmentId[(int) $d['id']])) ?></span><?php endif; ?></td>
        <td><?= (int) $d['is_active'] === 1 ? '有効' : '無効' ?></td>
        <td><a href="<?= h(url('/admin/org.php?tab=departments&edit=' . (int) $d['id'])) ?>">編集</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>


<?php elseif ($tab === 'users'): ?>
  <form method="get" action="<?= h(url('/admin/org.php')) ?>" class="filters">
    <input type="hidden" name="tab" value="users">
    <select name="dept"><option value="">課: すべて</option>
      <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= $deptFilter === (string) $d['id'] ? 'selected' : '' ?>><?= h($d['name']) ?></option><?php endforeach; ?>
    </select>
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
    <thead><tr><th>ログイン ID</th><th>表示名</th><th>課</th><th>ライン</th><th>役割</th><th>2 段階認証</th><th>ロック</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <tr class="<?= (int) $u['is_active'] === 1 ? '' : 'muted' ?>">
        <td><?= h((string) $u['login_id']) ?></td>
        <td><?= h($u['display_name']) ?><?= (int) $u['is_admin'] === 1 ? ' <span class="tag">管理者</span>' : '' ?><?= (int) $u['is_admin_deputy'] === 1 ? ' <span class="tag">' . ((int) ($u['is_admin_deputy_lead'] ?? 0) === 1 ? '補佐（開発担当）' : '補佐') . '</span>' : '' ?><?= ($u['specialist_title'] ?? '') !== '' ? ' <span class="tag">' . h((string) $u['specialist_title']) . '</span>' : '' ?><?= (int) ($u['is_hr_manager'] ?? 0) === 1 ? ' <span class="tag">人財管理者</span>' : '' ?></td>
        <td><?= h((string) $u['dept_name']) ?></td>
        <td><?= h((string) ($u['team_name'] ?? '')) ?></td>
        <td><?= h((string) $u['roles']) ?><?php if ((int) $u['final_department_count'] > 0 && !role_title_fits_final((string) $u['role_title'])): ?>
          <span class="tag tag-open" title="<?= h(msg('役職は「{title}」です。課長の代わりやお試しなどで、役職と異なる役割をお任せしている場合は、このままで問題ありません。', ['title' => (string) $u['role_title']])) ?>">役職と役割が異なる</span><?php endif; ?></td>
        <td><?= $u['totp_enabled_at'] !== null ? '設定済み' : '未設定' ?></td>
        <td><?= ($u['locked_until'] !== null && $u['locked_until'] > now()) ? 'ロック中' : '' ?></td>
        <td><a href="<?= h(url('/admin/user_edit.php?id=' . (int) $u['id'])) ?>">編集</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

<?php elseif ($tab === 'bulk'): /** @var array|null $bulkPlan org_csv_plan() の戻り値（取り込んだとき） */ ?>
  <p><?= h_phrases('毎年の組織改訂で、ユーザーの所属の課・ライン・役割（課長・確認者・担当のライン・項目管理者）・有効をまとめて入れます。手順は「組織の改訂の手順」（docs/org_revision.md）。') ?></p>
  <ol class="steps">
    <li>今の組織を出力する: <a class="button" href="<?= h(url('/admin/org.php?tab=bulk&csv=1')) ?>">今の組織を CSV に出力</a></li>
    <li>CSV を直す（動かない人はそのまま。CSV に載せない人は変わりません。新しい人は先に「ユーザーを追加」で登録します。無いラインの名前は、その課にラインを作ります）。</li>
    <li>直した CSV を取り込み、変わる内容を確かめてから「反映する」を押す。</li>
  </ol>
  <form method="post" action="<?= h(url('/admin/org.php?tab=bulk')) ?>" class="form" enctype="multipart/form-data">
    <?= form_hidden() ?>
    <input type="hidden" name="action" value="bulk_preview">
    <label for="org_csv">直した CSV（UTF-8、1 MB まで）</label>
    <input type="file" id="org_csv" name="org_csv" accept=".csv,text/csv">
    <button type="submit">取り込んで、変わる内容を確かめる</button>
  </form>
  <?php if ($bulkPlan !== null): ?>
    <h2>変わる内容</h2>
    <?php foreach ($bulkPlan['errorTextList'] as $bulkErrorText): ?><div class="flash flash-error" role="alert"><?= h_lines($bulkErrorText) ?></div><?php endforeach; ?>
    <?php foreach ($bulkPlan['warningTextList'] ?? [] as $bulkWarningText): ?><div class="flash flash-warning" role="alert"><?= h_lines($bulkWarningText) ?></div><?php endforeach; ?>
    <?php if (!empty($bulkPlan['notInCsvList'])): ?>
      <div class="flash flash-warning" role="status" id="org-csv-not-listed">
        <?= h_phrases(msg('CSV に載っていない人が {count} 人います（この人たちは変わりません。課を移す・無効にするときは、行を残して直してください）。', ['count' => count($bulkPlan['notInCsvList'])])) ?>
        <details>
          <summary>載っていない人を見る</summary>
          <ul class="department-member-names">
            <?php foreach ($bulkPlan['notInCsvList'] as $notListedPerson): ?>
              <li><?= h($notListedPerson['displayName']) ?> <span class="note"><?= h($notListedPerson['loginId']) ?>・<?= h($notListedPerson['departmentName'] === '' ? '課なし' : $notListedPerson['departmentName']) ?></span></li>
            <?php endforeach; ?>
          </ul>
        </details>
      </div>
    <?php endif; ?>
    <?php if ($bulkPlan['newTeamList']): ?>
      <p>新しく作るライン: <?php foreach ($bulkPlan['newTeamList'] as $newTeam): ?><span class="tag"><?= h($newTeam['departmentName']) ?> / <?= h(org_csv_default_team_name((int) $newTeam['teamName'])) ?>（<?= (int) $newTeam['teamName'] ?>）</span><?php endforeach; ?>
        <br><span class="note">表示名は仮に「番号＋ライン」にします。反映のあと、課の管理で実際の名前に変えてください。</span></p>
    <?php endif; ?>
    <?php if (!$bulkPlan['changeList']): ?>
      <p><?= h_phrases(msg('変わる人はいません。')) ?></p>
    <?php else: ?>
      <table class="table">
        <thead><tr><th>ログイン ID</th><th>表示名</th><th>変わる内容</th></tr></thead>
        <tbody>
        <?php foreach ($bulkPlan['changeList'] as $bulkChange): ?>
          <tr><td><?= h($bulkChange['loginId']) ?></td><td><?= h($bulkChange['displayName']) ?></td><td><?= nl2br(h(implode("\n", $bulkChange['descriptionList']))) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
    <?php if (!$bulkPlan['errorTextList'] && $bulkPlan['changeList']): ?>
      <form method="post" action="<?= h(url('/admin/org.php?tab=bulk')) ?>" class="form" data-confirm="<?= h(msg('この内容で組織を反映します。よろしいですか？')) ?>">
        <?= form_hidden() ?>
        <input type="hidden" name="action" value="bulk_apply">
        <input type="hidden" name="plan_token" value="<?= h($bulkPlan['token']) ?>">
        <button type="submit" class="primary">すぐに反映する（<?= count($bulkPlan['changeList']) ?> 人）</button>
      </form>
      <form method="post" action="<?= h(url('/admin/org.php?tab=bulk')) ?>" class="filters org-schedule-form" data-confirm="<?= h(msg('この内容を、選んだ日に反映するよう予約します。よろしいですか？')) ?>">
        <?= form_hidden() ?>
        <input type="hidden" name="action" value="bulk_schedule">
        <input type="hidden" name="plan_token" value="<?= h($bulkPlan['token']) ?>">
        <label for="apply_on">予約して反映する日</label>
        <input id="apply_on" name="apply_on" type="date" min="<?= h(date('Y-m-d', strtotime('+1 day'))) ?>" required>
        <button type="submit">この日に反映するよう予約する</button>
      </form>
      <p class="note"><?= h_phrases('年度内の組織改訂は、すぐに発令される場合と、事前に予告がある場合があります。予告があるときは予約しておくと、その日に反映されます（その日の最初の画面の表示で、その時点の組織に対してもう一度確かめてから反映します）。') ?></p>
    <?php elseif ($bulkPlan['errorTextList']): ?>
      <p class="note"><?= h_phrases(msg('誤りを直してから、もう一度取り込んでください（反映はしていません）。')) ?></p>
    <?php endif; ?>
  <?php endif; ?>

  <?php /** @var array<int, array<string, int|float|string|null>> $scheduleList 組織の改訂の予約（新しい順） */ ?>
  <h2>予約した組織の改訂</h2>
  <?php if (!$scheduleList): ?>
    <p class="note">予約はありません。</p>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>反映する日</th><th>人数</th><th>状態</th><th>結果</th><th>予約した人</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($scheduleList as $scheduleRow): $scheduleStatusLabel = ['scheduled' => '予約中', 'applied' => '反映済み', 'failed' => '失敗', 'cancelled' => '取り消し'][$scheduleRow['status']] ?? ''; ?>
      <tr>
        <td><?= h(display_date((string) $scheduleRow['apply_on'])) ?></td>
        <td><?= (int) $scheduleRow['change_count'] ?> 人</td>
        <td><span class="tag<?= $scheduleRow['status'] === 'failed' ? ' tag-open' : ($scheduleRow['status'] === 'applied' ? ' tag-resolved' : '') ?>"><?= h($scheduleStatusLabel) ?></span></td>
        <td><?= h_lines((string) $scheduleRow['result_text']) ?></td>
        <td><?= h((string) ($scheduleRow['created_by_name'] ?? '')) ?></td>
        <td class="actions"><?php if ($scheduleRow['status'] === 'scheduled'): ?>
          <form method="post" action="<?= h(url('/admin/org.php?tab=bulk')) ?>" class="inline" data-confirm="<?= h(msg('この予約を取り消します。よろしいですか？')) ?>">
            <?= form_hidden() ?><input type="hidden" name="schedule_id" value="<?= (int) $scheduleRow['id'] ?>">
            <button type="submit" name="action" value="schedule_cancel" class="small danger">取り消す</button>
          </form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

<?php else: ?>
  <p><?= h_phrases('自由記述にこれらの言葉が入ると、「客先名や個人名が含まれていませんか」と注意を出します。') ?></p>
  <p class="warn"><?= h_phrases('実際の客先名は入れないでください（この一覧が漏れても客先が分からないように）。') ?></p>
  <form method="post" action="<?= h(url('/admin/org.php?tab=words')) ?>" class="filters">
    <?= form_hidden() ?>
    <input type="hidden" name="action" value="word_add">
    <input type="text" name="word" maxlength="20" placeholder="例: 株式会社" required>
    <button type="submit">追加</button>
  </form>
  <ul class="list">
    <?php foreach ($words as $w): ?>
      <li><span><?= h($w['word']) ?></span>
        <form method="post" action="<?= h(url('/admin/org.php?tab=words')) ?>" class="inline">
          <?= form_hidden() ?>
          <input type="hidden" name="action" value="word_delete">
          <input type="hidden" name="id" value="<?= (int) $w['id'] ?>">
          <button type="submit">削除</button>
        </form></li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>
