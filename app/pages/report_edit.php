<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];

$period = get_str('period');
if (!is_valid_period($period)) {
    error_page(400);
}
if (!report_period_in_range($period)) {
    error_page(400, msg('作成できるのは、当月と過去 3 か月までの報告です。'));
}

$report = report_find_own($uid, $period);
if ($report !== null && $report['status'] === 'confirmed') {
    redirect('/reports/view.php?id=' . (int) $report['id']);
}
if ($report === null && $user['department_id'] === null) {
    error_page(400, msg('所属の課が設定されていません。課長に連絡してください。'));
}

$notices = [];
if ($report !== null) {
    $fields = form_snapshot_fields((int) $report['id']);
    $state = report_edit_state_from_report($report);
} else {
    $fields = form_template_fields();
    $carry = report_carry_over($uid, $period, $fields);
    if ($carry['from'] !== null) {
        $notices[] = msg('前月の報告の内容を写しています。変更があったところだけ直してください。');
    }
    $state = ['report' => $carry['values'], 'carry_from' => $carry['from']];
}

if (isset($_GET['copy_from'])) {
    $copySourceReportId = input_id('copy_from');
    if ($report !== null && $report['status'] !== 'draft') {
        error_page(400, msg('提出済みの報告には写せません。'));
    }
    $copySourceReport = null;
    foreach (report_copy_sources($uid, $period) as $candidateSourceReport) {
        if ((int) $candidateSourceReport['id'] === $copySourceReportId) {
            $copySourceReport = $candidateSourceReport;
        }
    }
    if ($copySourceReport === null) {
        error_page(404);
    }
    $copiedValues = report_copy_values($copySourceReportId, $fields, false);
    $state = ['report' => $copiedValues['values'], 'carry_from' => $state['carry_from'], 'copy_from' => $copySourceReportId];
    $notices = [msg('{period}の報告の内容を写しました。まだ保存していません。', ['period' => period_label((string) $copySourceReport['period'])])];
}

report_edit_render($user, $period, $report, $fields, $state, [], $notices);
