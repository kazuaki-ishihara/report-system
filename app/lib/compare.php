<?php

declare(strict_types=1);

function compare_dataset(int $deptId, string $fromPeriod, string $toPeriod, bool $withValues, ?array $viewer = null): array
{
    $reports = db_all(
        "SELECT r.*, u.display_name FROM report_records r JOIN users u ON u.id = r.user_id
          WHERE r.department_id = ? AND r.period BETWEEN ? AND ? AND r.status IN ('submitted', 'confirmed') AND r.deleted_at IS NULL
          ORDER BY r.period, u.display_name",
        [$deptId, $fromPeriod, $toPeriod]
    );
    if ($viewer !== null) {
        $reports = array_values(array_filter($reports, function (array $reportRow) use ($viewer): bool {
            return can_view_report($viewer, $reportRow);
        }));
    }
    $columns = [];
    foreach (form_template_fields() as $field) {
        $columns[] = $field;
    }
    $rows = [];
    foreach ($reports as $report) {
        $rid = (int) $report['id'];
        $valueByFieldId = $withValues ? report_values($rid) : [];
        $row = ['report_id' => $rid, 'period' => $report['period'], 'name' => $report['display_name'], 'status' => $report['status'], 'cells' => []];
        foreach ($withValues ? $columns : [] as $field) {
            $value = (string) ($valueByFieldId[$field['id']]['value'] ?? '');
            $row['cells'][$field['code']] = ['text' => $value, 'value' => $value];
        }
        $rows[] = $row;
    }
    return ['columns' => $columns, 'rows' => $rows, 'reports' => count($reports)];
}
