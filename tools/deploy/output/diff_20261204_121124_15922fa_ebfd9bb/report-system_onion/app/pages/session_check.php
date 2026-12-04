<?php

declare(strict_types=1);

// ====================================================================
// ログインの状態の確認（詳細設計書 共通編 §11.3.1）
// 画面の JavaScript が、フォームを送る直前と、自動保存がログイン切れになったあとに呼ぶ。
// 切れていれば page_start() が 401 の JSON（reason: login）を返す（Accept: application/json で呼ぶ）。
// 別のタブでログインし直したときに、開いたままの画面の CSRF トークンを新しくするため、今のトークンを返す。
// ====================================================================

// ?peek=1: 報告の画面が、メンテナンス・強制ログアウトの予告を確かめる（操作とみなさない。自動ログアウトの時間を延ばさない。K-095）
$user = page_start(['allow' => ['setup', 'must_change'], 'peek' => ($_GET['peek'] ?? '') === '1']);
if (is_post()) {
    error_page(400);
}
// メンテナンスの予告（猶予の間）と、この人の強制ログアウトの予告（K-095）: 残りの秒数。報告の画面は、これを見て入力をすぐ下書きに保存する
$pendingState = maintenance_pending_state();
json_response(['ok' => true, 'user_id' => (int) $user['id'], 'csrf_token' => csrf_token(),
    'maintenance_in' => $pendingState === null || can_manage_system($user) ? null : max(0, strtotime($pendingState['starts_at']) - time()),
    'logout_in' => forced_logout_pending_seconds((int) $user['id'])]);
