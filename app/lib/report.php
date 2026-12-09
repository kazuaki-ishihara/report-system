<?php

declare(strict_types=1);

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
    $prev = report_previous_of($userId, $period);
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
    $previousReport = report_previous_of($ownerUserId, $period);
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

function report_status_label(?string $status): string
{
    if ($status === null) {
        return t('G00', 'status.none');
    }
    return in_array($status, ['draft', 'submitted', 'confirmed'], true) ? t('G00', 'status.' . $status) : $status;
}

function report_previous_of(int $userId, string $period): ?array
{
    return db_one(
        'SELECT * FROM report_records WHERE user_id = ? AND period < ? AND deleted_at IS NULL ORDER BY period DESC LIMIT 1',
        [$userId, $period]
    );
}

function report_status_history_add(int $reportId, string $fromStatus, string $toStatus, int $userId, string $now): void
{
    db_exec('INSERT INTO report_status_history (report_id, from_status, to_status, user_id, created_at) VALUES (?, ?, ?, ?, ?)',
        [$reportId, $fromStatus, $toStatus, $userId, $now]);
}
