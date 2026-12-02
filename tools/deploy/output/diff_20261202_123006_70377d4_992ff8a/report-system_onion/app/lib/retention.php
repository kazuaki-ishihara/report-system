<?php

declare(strict_types=1);

// ====================================================================
// 保管期限と後片付け（詳細設計書 DB 編 §5）
// 1 日 1 回、最初の要求のとき（ログイン画面）に実行する。
// ====================================================================

/** 物理削除する（関連のデータも消える。前月の引き継ぎ元の参照は外す） */
function retention_delete_report(int $rid): void
{
    db_exec('UPDATE report_records SET copied_from_id = NULL WHERE copied_from_id = ?', [$rid]);
    db_exec('DELETE FROM report_records WHERE id = ?', [$rid]);
}

function retention_run(): array
{
    $log = [];
    $now = now();

    // 1. 自由記述: 確認完了から一定期間を過ぎた報告の自由記述を消す（選択式の値は残す）
    $months = (int) cfg('free_text_retention_months');
    $limit = date('Y-m-d H:i:s', strtotime('-' . $months . ' months'));
    $targets = db_all(
        "SELECT id FROM report_records WHERE status = 'confirmed' AND confirmed_at IS NOT NULL AND confirmed_at < ? AND free_text_purged_at IS NULL",
        [$limit]
    );
    // 困った書き込みの知らせのあった報告は、本文・コメント・直す前の文を消さない（証拠。K-083）
    $protectedReportIdList = conduct_alert_protected_report_ids();
    $targets = array_values(array_filter($targets, function (array $targetRow) use ($protectedReportIdList): bool {
        return !in_array((int) $targetRow['id'], $protectedReportIdList, true);
    }));
    foreach ($targets as $r) {
        $rid = (int) $r['id'];
        tx(function () use ($rid, $now) {
            $freeIds = [];
            foreach (db_all("SELECT field_id FROM report_record_fields WHERE report_id = ? AND field_type IN ('single_text', 'multi_text', 'table')", [$rid]) as $f) {
                $freeIds[] = (int) $f['field_id'];
            }
            if ($freeIds) {
                $in = implode(',', $freeIds);
                db_exec("UPDATE report_field_values SET value_text = '', is_encrypted = 0, has_warning = 0 WHERE report_id = ? AND field_id IN ({$in})", [$rid]);
                db_exec("UPDATE report_value_history SET old_value = '', new_value = '', is_encrypted = 0 WHERE report_id = ? AND field_id IN ({$in})", [$rid]);
            }
            db_exec("UPDATE report_field_comments SET comment_enc = '', parts_enc = '' WHERE report_id = ?", [$rid]);
            if (db_val("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'report_comment_history'") !== null) {
                db_exec("UPDATE report_comment_history SET old_enc = '' WHERE report_id = ?", [$rid]);   // 直す前の文も本体と同じ期限で消す（K-083）
            }
            db_exec('UPDATE report_records SET free_text_purged_at = ? WHERE id = ?', [$now, $rid]);
        });
    }
    $log[] = '自由記述を消した報告: ' . count($targets);

    // 2. 報告: 対象月から一定年数を過ぎたものを消す
    $years = (int) cfg('report_retention_years');
    $oldest = date('Y-m', strtotime('-' . $years . ' years'));
    $old = db_all('SELECT id FROM report_records WHERE period < ?', [$oldest]);
    foreach ($old as $r) {
        tx(function () use ($r) {
            retention_delete_report((int) $r['id']);
        });
    }
    $log[] = '保管期限で消した報告: ' . count($old);

    // 3. 削除したデータ: 一定日数を過ぎたら完全に消す
    $trash = date('Y-m-d H:i:s', strtotime('-' . (int) cfg('trash_days') . ' days'));
    $n = 0;
    foreach (db_all('SELECT id FROM report_records WHERE deleted_at IS NOT NULL AND deleted_at < ?', [$trash]) as $r) {
        tx(function () use ($r) {
            retention_delete_report((int) $r['id']);
        });
        $n++;
    }
    // 削除したコメント: 返信があるものは本文だけ消して残し、ないものは消す
    $protectedCommentIdList = conduct_alert_protected_comment_ids();   // 知らせのあったコメントは、消しても本文を残す（K-083）
    // 30 日で本文を消すのは、報告の本人が自分で消したコメントだけ。上司が消したコメントは、受け取った本人が中身を見られるよう、保管期限まで残す（K-083 の A 案）
    db_exec("UPDATE report_field_comments SET comment_enc = '', parts_enc = '' WHERE deleted_at IS NOT NULL AND deleted_at < ?"
        . " AND user_id = (SELECT r.user_id FROM report_records r WHERE r.id = report_field_comments.report_id)"
        . ($protectedCommentIdList ? ' AND id NOT IN (' . implode(',', array_map('intval', $protectedCommentIdList)) . ')' : ''), [$trash]);
    // 行ごと消すのも、報告の本人が自分で消したコメントだけ（知らせのあったものは除く）。直す前の文の行を先に消す（外部キー）
    $ownDeletedWhereSql = 'deleted_at IS NOT NULL AND deleted_at < ? AND id NOT IN (SELECT parent_id FROM report_field_comments WHERE parent_id IS NOT NULL)'
        . ' AND user_id = (SELECT r.user_id FROM report_records r WHERE r.id = report_field_comments.report_id)'
        . ($protectedCommentIdList ? ' AND id NOT IN (' . implode(',', array_map('intval', $protectedCommentIdList)) . ')' : '');
    if (db_val("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'report_comment_history'") !== null) {
        db_exec('DELETE FROM report_comment_history WHERE comment_id IN (SELECT id FROM report_field_comments WHERE ' . $ownDeletedWhereSql . ')', [$trash]);
    }
    db_exec('DELETE FROM report_field_comments WHERE ' . $ownDeletedWhereSql, [$trash]);
    db_exec('DELETE FROM adhoc_requests WHERE deleted_at IS NOT NULL AND deleted_at < ?', [$trash]);
    $log[] = '完全に消した削除データ（報告）: ' . $n;
    // 提出を促した記録（G-08 §6.3）: 1 年で消す（知らせを出すのは当月と過去 3 か月の分だけ）
    reminder_ensure_table();
    db_exec('DELETE FROM report_reminders WHERE created_at < ?', [date('Y-m-d H:i:s', strtotime('-1 year'))]);

    return $log;
}
