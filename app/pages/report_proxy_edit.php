<?php

declare(strict_types=1);

$user = page_start();
$report = db_one('SELECT * FROM report_records WHERE id = ?', [input_id('id')]);
if ($report === null || !report_proxy_can_edit($user, $report)) {
    error_page(HTTP_NOT_FOUND);
}
$owner = db_one('SELECT * FROM users WHERE id = ?', [(int) $report['user_id']]);
if ($owner === null) {
    error_page(HTTP_NOT_FOUND);
}
report_edit_render($user, (string) $report['period'], $report, form_snapshot_fields((int) $report['id']), report_edit_state_from_report($report), [], [
    msg('info.proxy_editing', ['name' => (string) $owner['display_name']]),
], ['owner' => $owner, 'reason' => '']);
