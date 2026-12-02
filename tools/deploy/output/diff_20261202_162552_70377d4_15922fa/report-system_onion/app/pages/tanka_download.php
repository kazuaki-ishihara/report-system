<?php

declare(strict_types=1);

// ====================================================================
// G-29 業務の振り返り: 単価改定申請書（会社の様式の Excel）で受け取る（詳細設計書 G29_tanka.md）
// 課長だけ（単価の閲覧権限は課長まで。本人・課長代理は 404）。PC からだけ。受け取ったことは更新の履歴に残す。
// ====================================================================

$user = page_start();
if (!tanka_is_supported()) {
    error_page(404);
}
$sheet = tanka_sheet(input_id('id'));
if ($sheet === null || !tanka_can_download($user, $sheet)) {
    error_page(404);
}
if (is_mobile_request()) {
    error_page(403, msg('このファイルは PC で受け取ってください。'));
}
if ($sheet['unreadable']) {
    error_page(500, msg('この振り返りは読めません（暗号の鍵が変わった可能性があります）。システム管理者に連絡してください。'));
}
$ownerName = (string) db_val('SELECT display_name FROM users WHERE id = ?', [$sheet['user_id']]);
$workbookBytes = tanka_xlsx($sheet, tanka_fields_for($sheet['department_id']), $ownerName);
tanka_add_history($sheet['id'], (int) $user['id'], 'download');
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header("Content-Disposition: attachment; filename=\"tanka.xlsx\"; filename*=UTF-8''" . rawurlencode(tanka_xlsx_file_name($sheet, $ownerName)));
header('Content-Length: ' . strlen($workbookBytes));
header('Cache-Control: no-store');
echo $workbookBytes;
exit;
