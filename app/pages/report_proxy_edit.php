<?php

declare(strict_types=1);

$user = page_start();
$report = db_one('SELECT * FROM report_records WHERE id = ?', [input_id('id')]);
if ($report === null || !report_proxy_can_edit($user, $report)) {
    error_page(404);
}
$owner = db_one('SELECT * FROM users WHERE id = ?', [(int) $report['user_id']]);
if ($owner === null) {
    error_page(404);
}
report_edit_render($user, (string) $report['period'], $report, form_snapshot_fields((int) $report['id']), report_edit_state_from_report($report), [], [
    msg('{name} さんの報告を、課長の代理で直します。', ['name' => (string) $owner['display_name']]),
], ['owner' => $owner, 'reason' => '']);
