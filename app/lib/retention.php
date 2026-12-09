<?php

declare(strict_types=1);

function retention_delete_report(int $rid): void
{
    db_exec('UPDATE report_records SET copied_from_id = NULL WHERE copied_from_id = ?', [$rid]);
    db_exec('DELETE FROM report_records WHERE id = ?', [$rid]);
}

function retention_run(): array
{
    $log = [];

    $oldReportRowList = db_all('SELECT id FROM report_records WHERE period < ?', [report_oldest_kept_period()]);
    foreach ($oldReportRowList as $oldReportRow) {
        tx(function () use ($oldReportRow) {
            retention_delete_report((int) $oldReportRow['id']);
        });
    }
    $log[] = 'Gelöschte Berichte vor dem Aufbewahrungszeitraum: ' . count($oldReportRowList);

    $trash = date('Y-m-d H:i:s', strtotime('-' . (int) cfg('trash_days') . ' days'));
    $n = 0;
    foreach (db_all('SELECT id FROM report_records WHERE deleted_at IS NOT NULL AND deleted_at < ?', [$trash]) as $r) {
        tx(function () use ($r) {
            retention_delete_report((int) $r['id']);
        });
        $n++;
    }
    db_exec("UPDATE report_field_comments SET comment_text = '' WHERE deleted_at IS NOT NULL AND deleted_at < ?"
        . " AND user_id = (SELECT r.user_id FROM report_records r WHERE r.id = report_field_comments.report_id)", [$trash]);
    $ownDeletedWhereSql = 'deleted_at IS NOT NULL AND deleted_at < ? AND id NOT IN (SELECT parent_id FROM report_field_comments WHERE parent_id IS NOT NULL)'
        . ' AND user_id = (SELECT r.user_id FROM report_records r WHERE r.id = report_field_comments.report_id)';
    db_exec('DELETE FROM report_field_comments WHERE ' . $ownDeletedWhereSql, [$trash]);
    $log[] = 'Endgültig gelöschte Berichte aus dem Papierkorb: ' . $n;

    return $log;
}
