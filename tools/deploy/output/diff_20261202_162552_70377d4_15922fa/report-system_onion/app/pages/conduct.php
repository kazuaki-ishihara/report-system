<?php

declare(strict_types=1);

// ====================================================================
// 困った書き込みの知らせ（共通編 §16・K-083 の第 2 段）
// 部長・人財管理者: 知らせのあったやり取りだけを見て、「対応した」を押す。
// 補佐たち: 名前を伏せたやり取りを見て、3 日以内に「許容」か「アウト」を判定する（判定しなければアウトに賛成とみなす）。
// ====================================================================

$user = page_start();
$uid = (int) $user['id'];
if (!conduct_alert_is_supported()) {
    error_page(404);
}
conduct_alert_refresh();

if (is_post()) {
    $action = post_str('action');
    if (!in_array($action, ['handle', 'vote'], true)) {
        error_page(400);
    }
    rk_begin('conduct.' . $action, $uid);
    $alert = db_one('SELECT * FROM conduct_alerts WHERE id = ?', [input_id('alert_id', 'POST')]);
    if ($alert === null) {
        error_page(404);
    }
    if ($action === 'handle') {
        if (!conduct_alert_can_handle($user, $alert)) {
            error_page(403);
        }
        if ($alert['status'] !== 'open') {
            error_page(400, msg('この知らせは、もう対応済みです。'));
        }
        db_exec("UPDATE conduct_alerts SET status = 'handled', handled_by = ?, handled_at = ? WHERE id = ? AND status = 'open'", [$uid, now(), (int) $alert['id']]);
        audit_log('admin', 'conduct_alert:' . (int) $alert['id'] . ':handled');
        flash('success', msg('対応したことを記録しました'));
        rk_done('/conduct.php');
    }
    $vote = post_str('vote');
    if (!in_array($vote, ['allow', 'out'], true)) {
        error_page(400);
    }
    if (!conduct_alert_can_vote($user, $alert)) {
        error_page(403);
    }
    if ((string) $alert['vote_due_at'] <= now() || db_val('SELECT 1 FROM conduct_votes WHERE alert_id = ? AND voter_id = ?', [(int) $alert['id'], $uid]) !== null) {
        error_page(400, msg('判定の期限を過ぎたか、もう判定しています。'));
    }
    db_exec('INSERT INTO conduct_votes (alert_id, voter_id, vote, voted_at) VALUES (?, ?, ?, ?)', [(int) $alert['id'], $uid, $vote, now()]);
    audit_log('admin', 'conduct_alert:' . (int) $alert['id'] . ':vote');   // 判定の中身（許容・アウト）は記録に入れない
    conduct_alert_refresh();
    flash('success', msg('判定を送りました'));
    rk_done('/conduct.php');
}

$alertId = isset($_GET['id']) ? input_id('id') : null;
if ($alertId !== null) {
    $alert = db_one('SELECT * FROM conduct_alerts WHERE id = ?', [$alertId]);
    if ($alert === null) {
        error_page(404);
    }
    $canHandle = conduct_alert_can_handle($user, $alert);
    $canVote = conduct_alert_can_vote($user, $alert);
    if (!$canHandle && !$canVote) {
        error_page(403);
    }
    audit_log('view', 'conduct_alert:' . $alertId . ':view');
    render('conduct', [
        'title' => '困った書き込みの知らせ', 'user' => $user, 'alert' => $alert, 'canHandle' => $canHandle, 'canVote' => $canVote,
        'context' => conduct_alert_context($alert, !$canHandle),
        'tally' => $alert['vote_due_at'] !== null ? conduct_alert_vote_tally($alert) : null,
        'myVote' => db_val('SELECT vote FROM conduct_votes WHERE alert_id = ? AND voter_id = ?', [$alertId, $uid]),
        'alertList' => null,
    ]);
    exit;
}

$alertList = conduct_alert_list_for($user);
if (!$alertList && (int) ($user['is_hr_manager'] ?? 0) !== 1 && db_val('SELECT 1 FROM departments WHERE head_user_id = ?', [$uid]) === null && !is_admin_deputy($user)) {
    error_page(403);
}
render('conduct', [
    'title' => '困った書き込みの知らせ', 'user' => $user, 'alert' => null, 'alertList' => $alertList,
    'canHandle' => false, 'canVote' => false, 'context' => ['lines' => [], 'report_label' => ''], 'tally' => null, 'myVote' => null,
]);
