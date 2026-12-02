<?php

declare(strict_types=1);

// ====================================================================
// G-28 エラーの記録（K-079 の第 1 段）。システム管理者と補佐（開発担当）だけ。スマホ・タブレットでも見られる（CSV は PC から）
// お問い合わせ番号（?code=）で 1 件を開く。一覧は日数で絞る
// ====================================================================

$user = page_start();
if (!has_admin_authority($user)) {
    error_page(403);
}
if (!error_event_is_supported()) {
    error_page(400, msg('この画面は、migrate.php を流したあとで使えます。'));
}

$inquiryCode = strtoupper(trim(get_str('code')));
if ($inquiryCode !== '') {
    if (!error_event_is_code($inquiryCode)) {
        error_page(400, msg('お問い合わせ番号は「E-」で始まる番号を入れてください（例: E-1201-4F7K）。'));
    }
    $errorEvent = db_one('SELECT e.*, u.login_id, u.display_name FROM error_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.inquiry_code = ?', [$inquiryCode]);
    if ($errorEvent === null) {
        error_page(404, msg('このお問い合わせ番号のエラーは記録にありません（{days} 日より前のものは消えています）。', ['days' => ERROR_EVENT_KEEP_DAYS]));
    }
    render('admin_errors', ['title' => 'エラーの記録', 'user' => $user, 'errorEvent' => $errorEvent, 'eventList' => [], 'days' => 0, 'isMobile' => is_mobile_request()]);
    exit;
}

$days = (int) get_str('days', '7');
if (!in_array($days, [1, 7, 30, ERROR_EVENT_KEEP_DAYS], true)) {
    error_page(400);
}
$since = date('Y-m-d H:i:s', time() - $days * 86400);
$eventList = db_all(
    'SELECT e.*, u.login_id FROM error_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.created_at >= ? ORDER BY e.id DESC LIMIT 500',
    [$since]
);

if (($_GET['csv'] ?? '') === '1') {
    if (is_mobile_request()) {
        error_page(403, msg('出力は PC から行ってください。'));
    }
    $rowList = [];
    foreach ($eventList as $eventRow) {
        $rowList[] = [$eventRow['created_at'], $eventRow['inquiry_code'], $eventRow['kind'], $eventRow['request_method'] . ' ' . $eventRow['request_path'],
            (string) ($eventRow['login_id'] ?? ''), $eventRow['error_class'], $eventRow['error_message'], $eventRow['location'], $eventRow['php_version']];
    }
    audit_log('export', 'export:error_events;days=' . $days);
    $body = export_csv(['社外秘', 'エラーの記録 直近 ' . $days . ' 日', '出力者: ' . $user['login_id'] . '  出力日時: ' . date('Y-m-d H:i')],
        ['日時', 'お問い合わせ番号', '種類', '画面', '利用者', 'エラーの種類', 'エラーの文', '場所', 'PHP の版'], $rowList);
    send_security_headers();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="errors_' . date('Ymd-Hi') . '.csv"');
    echo $body;
    exit;
}

render('admin_errors', ['title' => 'エラーの記録', 'user' => $user, 'errorEvent' => null, 'eventList' => $eventList, 'days' => $days, 'isMobile' => is_mobile_request()]);
