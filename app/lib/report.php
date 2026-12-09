<?php

declare(strict_types=1);

function period_shift(string $period, int $months): string
{
    $d = DateTime::createFromFormat('!Y-m', $period);
    $d->modify(($months >= 0 ? '+' : '') . $months . ' month');
    return $d->format('Y-m');
}

function period_label(string $period): string
{
    return (int) substr($period, 0, 4) . '年' . (int) substr($period, 5, 2) . '月';
}

function report_target_period(array $user, ?int $today = null): string
{
    $ts = $today ?? time();
    $current = date('Y-m', $ts);
    $previous = period_shift($current, -1);
    if ($user['department_id'] === null) {
        return $previous;
    }
    $closeDay = db_val('SELECT close_day FROM departments WHERE id = ?', [(int) $user['department_id']]);
    if ($closeDay === null) {
        return $previous;
    }
    $lastDay = (int) date('t', $ts);
    $close = min((int) $closeDay, $lastDay);
    return ((int) date('j', $ts) <= $close) ? $previous : $current;
}

function report_close_date(array $user, string $period): ?string
{
    if ($user['department_id'] === null) {
        return null;
    }
    $closeDay = db_val('SELECT close_day FROM departments WHERE id = ?', [(int) $user['department_id']]);
    if ($closeDay === null) {
        return null;
    }
    $next = period_shift($period, 1);
    $last = (int) date('t', strtotime($next . '-01'));
    return $next . '-' . str_pad((string) min((int) $closeDay, $last), 2, '0', STR_PAD_LEFT);
}

const REPORT_KEEP_PAST_MONTHS = 3;

function report_oldest_kept_period(): string
{
    return period_shift(date('Y-m'), -REPORT_KEEP_PAST_MONTHS);
}

function report_period_in_range(string $period): bool
{
    return is_valid_period($period) && $period <= date('Y-m') && $period >= report_oldest_kept_period();
}

const REPORT_COMMENT_MAX_LENGTH = 1000;

const REPORT_COMMENT_TYPE_LABELS = ['request' => '追加情報の依頼', 'confirm' => '認識の確認', 'note' => '連絡'];

function report_find(int $id): ?array
{
    return db_one('SELECT * FROM report_records WHERE id = ?', [$id]);
}

function report_find_own(int $userId, string $period): ?array
{
    return db_one('SELECT * FROM report_records WHERE user_id = ? AND period = ? AND deleted_at IS NULL', [$userId, $period]);
}

function report_values(int $reportId): array
{
    $valueByFieldId = [];
    foreach (db_all('SELECT * FROM report_field_values WHERE report_id = ?', [$reportId]) as $valueRow) {
        $valueByFieldId[(int) $valueRow['field_id']] = ['value' => (string) $valueRow['value_text']];
    }
    return $valueByFieldId;
}

function report_carry_over(int $userId, string $period, array $fields): array
{
    $prev = db_one(
        'SELECT * FROM report_records WHERE user_id = ? AND period < ? AND deleted_at IS NULL ORDER BY period DESC LIMIT 1',
        [$userId, $period]
    );
    if ($prev === null) {
        return ['from' => null, 'values' => []];
    }
    return report_copy_values((int) $prev['id'], $fields, true);
}

function report_copy_sources(int $userId, string $period): array
{
    return db_all(
        'SELECT id, period, status FROM report_records
          WHERE user_id = ? AND period <> ? AND deleted_at IS NULL
          ORDER BY period DESC LIMIT 12',
        [$userId, $period]
    );
}

function report_copy_values(int $sourceId, array $fields, bool $onlyCarry): array
{
    $result = ['from' => $sourceId, 'values' => []];
    $previousFieldById = [];
    foreach (form_snapshot_fields($sourceId) as $previousField) {
        $previousFieldById[$previousField['id']] = $previousField;
    }
    $previousValueByFieldId = report_values($sourceId);
    foreach ($fields as $f) {
        if (($onlyCarry && !$f['carry']) || !isset($previousFieldById[$f['id']])) {
            continue;
        }
        $previousField = $previousFieldById[$f['id']];
        if ($previousField['type'] !== $f['type'] && !($previousField['type'] === 'single_text' && $f['type'] === 'multi_text')) {
            continue;
        }
        $previousValue = $previousValueByFieldId[$f['id']]['value'] ?? '';
        if ($previousValue !== '') {
            $result['values'][$f['id']] = $previousValue;
        }
    }
    return $result;
}

function report_previous_comparison(array $viewer, int $ownerUserId, string $period): array
{
    $comparison = report_no_previous_comparison();
    $previousReport = db_one(
        'SELECT * FROM report_records WHERE user_id = ? AND period < ? AND deleted_at IS NULL ORDER BY period DESC LIMIT 1',
        [$ownerUserId, $period]
    );
    if ($previousReport === null || !can_view_report($viewer, $previousReport)) {
        return $comparison;
    }
    $previousReportId = (int) $previousReport['id'];
    $comparison['previousReport'] = $previousReport;
    $comparison['previousPeriodLabel'] = period_label((string) $previousReport['period']);
    foreach (form_snapshot_fields($previousReportId) as $previousField) {
        $comparison['previousFieldById'][(int) $previousField['id']] = $previousField;
    }
    foreach (report_values($previousReportId) as $fieldId => $storedValue) {
        $comparison['previousValueByFieldId'][(int) $fieldId] = (string) ($storedValue['value'] ?? '');
    }
    return $comparison;
}

function report_no_previous_comparison(): array
{
    return [
        'previousReport' => null, 'previousPeriodLabel' => '', 'previousFieldById' => [], 'previousValueByFieldId' => [],
    ];
}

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
    $previousDisplayHtml = $previousValue === '' ? '<span class="muted">' . h(msg('（空）')) . '</span>' : form_display_html($previousField, $previousValue);
    return '<div class="previous-value"><span class="tag tag-changed">' . h(msg('前月から変更')) . '</span> '
        . h(msg('{period}:', ['period' => $comparison['previousPeriodLabel']])) . ' ' . $previousDisplayHtml . '</div>';
}

function report_edit_state_from_report(array $report): array
{
    $state = ['report' => [], 'carry_from' => $report['copied_from_id'] ?? null];
    foreach (report_values((int) $report['id']) as $fieldId => $storedValue) {
        $state['report'][$fieldId] = (string) ($storedValue['value'] ?? '');
    }
    return $state;
}

const REPORT_PROXY_REASON_MAX_LENGTH = 200;

function report_proxy_can_edit(array $user, array $report): bool
{
    if ((int) $report['user_id'] === (int) $user['id'] || $report['deleted_at'] !== null || !in_array($report['status'], ['submitted', 'confirmed'], true)) {
        return false;
    }
    return reviewer_can_see_report((int) $user['id'], $report, true);
}

function report_proxy_edits_by_revision(int $reportId): array
{
    $proxyEditByRevision = [];
    foreach (db_all('SELECT p.revision, p.reason, p.created_at, u.display_name AS actor_name FROM report_proxy_edits p JOIN users u ON u.id = p.actor_id WHERE p.report_id = ? ORDER BY p.id', [$reportId]) as $proxyEditRow) {
        $proxyEditByRevision[(int) $proxyEditRow['revision']] = ['actor_name' => (string) $proxyEditRow['actor_name'], 'reason' => (string) $proxyEditRow['reason'], 'created_at' => (string) $proxyEditRow['created_at']];
    }
    return $proxyEditByRevision;
}

function report_edit_render(array $user, string $period, ?array $report, array $fields, array $state, array $errors, array $notices = [], ?array $proxyContext = null): void
{
    $isDraft = $report === null || $report['status'] === 'draft';
    $ownerUserId = $proxyContext !== null ? (int) $proxyContext['owner']['id'] : (int) $user['id'];
    render('report_edit', [
        'copySources' => $isDraft && $proxyContext === null ? report_copy_sources($ownerUserId, $period) : [],
        'previousComparison' => report_previous_comparison($user, $ownerUserId, $period),
        'title'    => $proxyContext !== null ? $proxyContext['owner']['display_name'] . ' さんの' . period_label($period) . 'の報告（課長の代理で直す）' : period_label($period) . 'の報告',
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

function report_status_label(?string $status): string
{
    $map = ['draft' => '下書き', 'submitted' => '提出済み', 'confirmed' => '確認完了'];
    return $status === null ? '未作成' : ($map[$status] ?? $status);
}

function report_status_tag_html(?string $status): string
{
    $statusClassName = $status === null ? 'none' : (in_array($status, ['draft', 'submitted', 'confirmed'], true) ? $status : 'none');
    return '<span class="tag status-tag status-' . $statusClassName . '">' . h(report_status_label($status)) . '</span>';
}

const COMMENT_TEMPLATE_ROLE_TITLES = ['一般', '主任'];

function comment_template_can_use(array $user): bool
{
    return in_array((string) ($user['role_title'] ?? ''), COMMENT_TEMPLATE_ROLE_TITLES, true)
        && (string) ($user['specialist_title'] ?? '') === '';
}

function comment_template_rows(int $userId): array
{
    return db_all('SELECT id, body, sort_order FROM personal_comment_templates WHERE user_id = ? ORDER BY sort_order, id', [$userId]);
}

function comment_template_insert(int $userId, string $bodyText, int $sortOrder): int
{
    db_exec('INSERT INTO personal_comment_templates (user_id, body, sort_order, created_at, updated_at) VALUES (?, ?, ?, ?, ?)',
        [$userId, $bodyText, $sortOrder, now(), now()]);
    return (int) db()->lastInsertId();
}
