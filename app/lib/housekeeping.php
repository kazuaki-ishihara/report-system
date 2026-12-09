<?php

declare(strict_types=1);

function housekeeping_daily(): void
{
    $today = date(FORMAT_DATE);
    $last = db_val("SELECT value FROM app_state WHERE name = 'housekeeping'");
    if ($last === $today) {
        return;
    }
    db_exec("INSERT INTO app_state (name, value) VALUES ('housekeeping', ?) ON CONFLICT(name) DO UPDATE SET value = excluded.value", [$today]);
    $rkLimit = date(FORMAT_DATETIME, time() - SECONDS_PER_HOUR * (int) cfg('request_key_hours'));
    db_exec('DELETE FROM request_keys WHERE created_at < ?', [$rkLimit]);
    try {
        foreach (retention_run() as $line) {
            app_log('Aufräumarbeiten: ' . $line);
        }
    } catch (Throwable $exception) {
        app_log('FEHLER Aufräumarbeiten fehlgeschlagen: ' . $exception->getMessage());
    }
}

function retention_delete_report(int $rid): void
{
    db_exec('UPDATE report_records SET copied_from_id = NULL WHERE copied_from_id = ?', [$rid]);
    db_exec('DELETE FROM report_records WHERE id = ?', [$rid]);
}

function retention_run(): array
{
    $log = [];

    $oldReportCount = retention_delete_reports(db_all('SELECT id FROM report_records WHERE period < ?', [report_oldest_kept_period()]));
    $log[] = 'Gelöschte Berichte vor dem Aufbewahrungszeitraum: ' . $oldReportCount;

    $trash = trash_limit();
    $deletedCount = retention_delete_reports(db_all('SELECT id FROM report_records WHERE deleted_at IS NOT NULL AND deleted_at < ?', [$trash]));
    db_exec("UPDATE report_field_comments SET comment_text = '' WHERE deleted_at IS NOT NULL AND deleted_at < ?"
        . " AND user_id = (SELECT r.user_id FROM report_records r WHERE r.id = report_field_comments.report_id)", [$trash]);
    $ownDeletedWhereSql = 'deleted_at IS NOT NULL AND deleted_at < ? AND id NOT IN (SELECT parent_id FROM report_field_comments WHERE parent_id IS NOT NULL)'
        . ' AND user_id = (SELECT r.user_id FROM report_records r WHERE r.id = report_field_comments.report_id)';
    db_exec('DELETE FROM report_field_comments WHERE ' . $ownDeletedWhereSql, [$trash]);
    $log[] = 'Endgültig gelöschte Berichte aus dem Papierkorb: ' . $deletedCount;

    return $log;
}

function retention_delete_reports(array $reportRowList): int
{
    foreach ($reportRowList as $reportRow) {
        tx(function () use ($reportRow): void {
            retention_delete_report((int) $reportRow['id']);
        });
    }
    return count($reportRowList);
}

function trash_limit(): string
{
    return date(FORMAT_DATETIME, strtotime('-' . (int) cfg('trash_days') . ' days'));
}
