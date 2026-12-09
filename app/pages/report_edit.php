<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];

$period = get_str('period');
if (!is_valid_period($period)) {
    error_page(HTTP_BAD_REQUEST);
}
if (!report_period_in_range($period)) {
    error_page(HTTP_BAD_REQUEST, msg('error.report_period_out_of_range'));
}

$report = report_find_own($uid, $period);
if ($report !== null && $report['status'] === REPORT_STATUS_CONFIRMED) {
    redirect(PATH_REPORTS_VIEW . '?id=' . (int) $report['id']);
}
if ($report === null && $user['department_id'] === null) {
    error_page(HTTP_BAD_REQUEST, msg('error.no_department'));
}

$notices = [];
if ($report !== null) {
    $fields = form_snapshot_fields((int) $report['id']);
    $state = report_edit_state_from_report($report);
} else {
    $fields = form_template_fields();
    $carry = report_carry_over($uid, $period, $fields);
    if ($carry['from'] !== null) {
        $notices[] = msg('info.copied_previous');
    }
    $state = ['report' => $carry['values'], 'carry_from' => $carry['from']];
}

if (isset($_GET['copy_from'])) {
    $copySourceReportId = input_id('copy_from');
    if ($report !== null && $report['status'] !== REPORT_STATUS_DRAFT) {
        error_page(HTTP_BAD_REQUEST, msg('error.cannot_copy_to_submitted'));
    }
    $copySourceReport = null;
    foreach (report_copy_sources($uid, $period) as $candidateSourceReport) {
        if ((int) $candidateSourceReport['id'] === $copySourceReportId) {
            $copySourceReport = $candidateSourceReport;
        }
    }
    if ($copySourceReport === null) {
        error_page(HTTP_NOT_FOUND);
    }
    $copiedValues = report_copy_values($copySourceReportId, $fields, false);
    $state = ['report' => $copiedValues['values'], 'carry_from' => $state['carry_from'], 'copy_from' => $copySourceReportId];
    $notices = [msg('info.copied_from_period', ['period' => period_label((string) $copySourceReport['period'])])];
}

report_edit_render($user, $period, $report, $fields, $state, [], $notices);
