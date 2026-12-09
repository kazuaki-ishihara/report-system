<?php

declare(strict_types=1);

function report_previous_value_html(array $comparison, array $field, string $currentValue): string
{
    if ($comparison['previousReport'] === null) {
        return '';
    }
    $fieldId = (int) $field['id'];
    $previousField = $comparison['previousFieldById'][$fieldId] ?? null;
    if ($previousField === null) {
        return '';
    }
    $previousValue = $comparison['previousValueByFieldId'][$fieldId] ?? '';
    if ($previousValue === $currentValue) {
        return '';
    }
    $previousDisplayHtml = $previousValue === '' ? '<span class="muted">' . h(t('G00', 'empty_value')) . '</span>' : form_display_html($previousField, $previousValue);
    return '<div class="previous-value"><span class="tag tag-changed">' . h(t('G04', 'changed_from_previous')) . '</span> '
        . h(t('G04', 'previous_period_label', ['period' => $comparison['previousPeriodLabel']])) . ' ' . $previousDisplayHtml . '</div>';
}

function report_edit_render(array $user, string $period, ?array $report, array $fields, array $state, array $errors, array $notices = [], ?array $proxyContext = null): void
{
    $isDraft = $report === null || $report['status'] === REPORT_STATUS_DRAFT;
    $ownerUserId = $proxyContext !== null ? (int) $proxyContext['owner']['id'] : (int) $user['id'];
    render(VIEW_REPORT_EDIT, [
        'copySources' => $isDraft && $proxyContext === null ? report_copy_sources($ownerUserId, $period) : [],
        'previousComparison' => report_previous_comparison($user, $ownerUserId, $period),
        'title'    => $proxyContext !== null ? t('G04', 'proxy_title', ['name' => $proxyContext['owner']['display_name'], 'period' => period_label($period)]) : t('G04', 'title', ['period' => period_label($period)]),
        'proxyContext' => $proxyContext,
        'user'     => $user,
        'period'   => $period,
        'report'   => $report,
        'fields'   => $fields,
        'state'    => $state,
        'errors'   => $errors,
        'notices'  => $notices,
    ]);
}

function report_status_tag_html(?string $status): string
{
    $statusClassName = $status === null ? 'none' : (in_array($status, [REPORT_STATUS_DRAFT, REPORT_STATUS_SUBMITTED, REPORT_STATUS_CONFIRMED], true) ? $status : 'none');
    return '<span class="tag status-tag status-' . $statusClassName . '">' . h(report_status_label($status)) . '</span>';
}
