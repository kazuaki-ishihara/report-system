<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];
if (!is_post()) {
    error_page(400);
}

$action = post_str('action');
if (!in_array($action, ['draft', 'submit', 'save', 'withdraw', 'delete', 'autosave', 'unchanged'], true)) {
    error_page(400);
}
$period = post_str('period');
if (!is_valid_period($period)) {
    error_page(400);
}
$proxyReport = null;
$proxyOwner = null;
$proxyReasonText = '';
if (isset($_POST['proxy_report_id'])) {
    $proxyReport = db_one('SELECT * FROM report_records WHERE id = ?', [input_id('proxy_report_id', 'POST')]);
    if ($proxyReport === null || !report_proxy_can_edit($user, $proxyReport)) {
        error_page(404);
    }
    if ($action !== 'save' || (string) $proxyReport['period'] !== $period || isset($_POST['copy_from'])) {
        error_page(400);
    }
    $proxyOwner = db_one('SELECT * FROM users WHERE id = ?', [(int) $proxyReport['user_id']]);
    $proxyReasonText = trim(post_str('proxy_reason'));
}
$isProxy = $proxyReport !== null;
if (!report_period_in_range($period)) {
    error_page(400);
}
$isJson = $action === 'autosave';

$copyFrom = null;
if (isset($_POST['copy_from']) && $_POST['copy_from'] !== '') {
    $copyFrom = input_id('copy_from', 'POST');
    $okSource = false;
    foreach (report_copy_sources($uid, $period) as $src) {
        $okSource = $okSource || (int) $src['id'] === $copyFrom;
    }
    if (!$okSource) {
        error_page(400);
    }
}

rk_begin('report.' . $action, $uid);

$report = $isProxy ? $proxyReport : report_find_own($uid, $period);
if (cfg('verify_mode') === true && ($_SERVER['HTTP_X_VERIFY_PAUSE'] ?? '') === 'report_save') {
    usleep(1500000);
}
if ($report !== null && $report['status'] === 'confirmed' && !$isProxy) {
    rk_cancel();
    error_page(400, msg('この報告は確認が完了しているため、変更できません。'));
}

if ($action === 'withdraw') {
    if ($report === null || $report['status'] !== 'submitted') {
        error_page(400);
    }
    tx(function () use ($report, $uid) {
        db_exec("UPDATE report_records SET status = 'draft', updated_at = ? WHERE id = ?", [now(), (int) $report['id']]);
        db_exec("INSERT INTO report_status_history (report_id, from_status, to_status, user_id, created_at) VALUES (?, 'submitted', 'draft', ?, ?)", [(int) $report['id'], $uid, now()]);
    });
    flash('success', msg('提出を取り下げました'));
    rk_done('/reports/edit.php?period=' . rawurlencode($period));
}
if ($action === 'delete') {
    if ($report === null || $report['status'] !== 'draft') {
        error_page(400);
    }
    db_exec('UPDATE report_records SET deleted_at = ?, updated_at = ? WHERE id = ?', [now(), now(), (int) $report['id']]);
    flash('success', msg('下書きを削除しました'));
    rk_done('/index.php');
}
if ($action === 'autosave' && $report !== null && $report['status'] !== 'draft') {
    rk_done_json(['ok' => false, 'reason' => 'not_draft']);
}

if ($report === null && $user['department_id'] === null) {
    error_page(400, msg('所属の課が設定されていません。課長に連絡してください。'));
}
$deptId = $report !== null ? ($report['department_id'] === null ? null : (int) $report['department_id']) : (int) $user['department_id'];
$fields = $report !== null ? form_snapshot_fields((int) $report['id']) : form_template_fields();

$unchanged = false;
if ($action === 'unchanged') {
    if ($report !== null && $report['status'] !== 'draft') {
        error_page(400);
    }
    $carry = report_carry_over($uid, $period, $fields);
    if ($carry['from'] === null) {
        rk_cancel();
        error_page(400, msg('前月の報告がないため、「変更なし」では提出できません。'));
    }
    $_POST['r'] = $carry['values'];
    $action = 'submit';
    $unchanged = true;
}
if ($action === 'save' && ($report === null || !in_array($report['status'], $isProxy ? ['submitted', 'confirmed'] : ['submitted'], true))) {
    error_page(400);
}

$oldValues = $report !== null ? report_values((int) $report['id']) : [];

$errors = [];
$rawReport = $_POST['r'] ?? [];
if (!is_array($rawReport)) {
    error_page(400);
}
$reportVals = [];
foreach ($fields as $f) {
    $reportVals[$f['id']] = form_parse_value($f, $rawReport[$f['id']] ?? '', $errors, 'r_' . $f['id']);
}

if ($isProxy) {
    if (mb_strlen($proxyReasonText) > REPORT_PROXY_REASON_MAX_LENGTH || preg_match('/[\x00-\x1F\x7F]/u', $proxyReasonText) === 1) {
        $errors['proxy_reason'] = msg('直した理由は、改行を入れずに {max} 文字以内で書いてください', ['max' => REPORT_PROXY_REASON_MAX_LENGTH]);
    }
}

if ($errors) {
    rk_cancel();
    if ($isJson) {
        json_response(['ok' => false, 'reason' => 'invalid']);
    }
    $state = ['report' => $reportVals, 'carry_from' => null, 'copy_from' => $copyFrom];
    $notices = $unchanged ? [msg('前月の内容に直す必要がある項目があります。直して「提出する」を押してください。')] : [];
    report_edit_render($user, $period, $report, $fields, $state, $errors, $notices, $isProxy ? ['owner' => $proxyOwner, 'reason' => $proxyReasonText] : null);
}

$fieldsById = [];
foreach ($fields as $f) {
    $fieldsById[$f['id']] = $f;
}

$conflict = false;
try {
    $proxyChanged = false;
    $reportId = tx(function () use ($report, $uid, $deptId, $period, $fields, $fieldsById, $reportVals, $oldValues, $action, $unchanged, $copyFrom, $isProxy, $proxyReasonText, &$conflict, &$proxyChanged) {
        $now = now();
        if ($report === null) {
            if (report_find_own($uid, $period) !== null) {
                $conflict = true;
                throw new RuntimeException('Bericht existiert bereits');
            }
            $carry = report_carry_over($uid, $period, $fields);
            db_exec(
                "INSERT INTO report_records (user_id, department_id, period, status, copied_from_id, created_at, updated_at) VALUES (?, ?, ?, 'draft', ?, ?, ?)",
                [$uid, $deptId, $period, $copyFrom ?? $carry['from'], $now, $now]
            );
            $rid = (int) db()->lastInsertId();
            form_write_snapshot($rid, $fields);
            $status = 'draft';
            $revision = 0;
        } else {
            $rid = (int) $report['id'];
            $status = (string) $report['status'];
            $revision = (int) $report['revision'];
            if ($copyFrom !== null && $status === 'draft') {
                db_exec('UPDATE report_records SET copied_from_id = ? WHERE id = ?', [$copyFrom, $rid]);
            }
        }
        $track = $status === 'submitted' || $status === 'confirmed';
        $nextRevision = $revision + 1;
        $changed = false;

        $writeValue = function (array $f, string $new) use ($rid, $oldValues, $track, $nextRevision, $uid, $now, &$changed): void {
            $old = $oldValues[$f['id']]['value'] ?? '';
            if ($old === $new && isset($oldValues[$f['id']])) {
                return;
            }
            if ($old === $new && $new === '') {
                return;
            }
            db_exec(
                'INSERT INTO report_field_values (report_id, field_id, value_text, updated_at) VALUES (?, ?, ?, ?)
                 ON CONFLICT(report_id, field_id) DO UPDATE SET value_text = excluded.value_text, updated_at = excluded.updated_at',
                [$rid, $f['id'], $new, $now]
            );
            if ($track && $old !== $new) {
                db_exec(
                    'INSERT INTO report_value_history (report_id, field_id, revision, old_value, new_value, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$rid, $f['id'], $nextRevision, $old, $new, $uid, $now]
                );
            }
            if ($old !== $new) {
                $changed = true;
            }
        };

        foreach ($reportVals as $fid => $v) {
            $writeValue($fieldsById[$fid], $v);
        }

        if ($action === 'submit') {
            db_exec("UPDATE report_records SET status = 'submitted', submitted_at = ?, unchanged = ?, updated_at = ? WHERE id = ?", [$now, $unchanged ? 1 : 0, $now, $rid]);
            db_exec('INSERT INTO report_status_history (report_id, from_status, to_status, user_id, created_at) VALUES (?, ?, ?, ?, ?)', [$rid, $status, 'submitted', $uid, $now]);
        } elseif ($track && $changed) {
            db_exec('UPDATE report_records SET revision = ?, updated_at = ? WHERE id = ?', [$nextRevision, $now, $rid]);
            if ($isProxy) {
                db_exec('INSERT INTO report_proxy_edits (report_id, revision, actor_id, reason, created_at) VALUES (?, ?, ?, ?, ?)', [$rid, $nextRevision, $uid, $proxyReasonText, $now]);
                $proxyChanged = true;
            }
        } else {
            db_exec('UPDATE report_records SET updated_at = ? WHERE id = ?', [$now, $rid]);
        }
        return $rid;
    });
} catch (Throwable $e) {
    if (!$conflict && !($report === null && $e instanceof PDOException && report_find_own($uid, $period) !== null)) {
        throw $e;
    }
    rk_cancel();
    if ($isJson) {
        json_response(['ok' => false, 'reason' => 'conflict']);
    }
    $existing = report_find_own($uid, $period);
    if ($existing === null) {
        throw $e;
    }
    if ($existing['status'] === 'confirmed') {
        error_page(400, msg('この報告は確認が完了しているため、変更できません。'));
    }
    $state = ['report' => $reportVals, 'carry_from' => null, 'copy_from' => $copyFrom, 'unsaved' => true];
    report_edit_render($user, $period, $existing, form_snapshot_fields((int) $existing['id']), $state, [], [
        msg('同じ月の報告が別の画面で作られていました。もう一度保存してください。'),
    ]);
}

if ($isJson) {
    rk_done_json(['ok' => true, 'saved_at' => date('H:i')]);
}
if ($action === 'submit') {
    flash('success', msg('提出しました'));
    rk_done('/reports/view.php?id=' . $reportId);
}
if ($isProxy) {
    if ($proxyChanged) {
        flash('success', msg('課長の代理で保存しました。変更の履歴に残り、{name} さんのホームに知らせます', ['name' => (string) $proxyOwner['display_name']]));
    } else {
        flash('info', msg('変更がなかったため、保存していません（本人への知らせもしません）'));
    }
    rk_done('/reports/view.php?id=' . $reportId);
}
if ($action === 'save') {
    flash('success', msg('保存しました。変更があれば確認者に知らせます'));
    rk_done('/reports/view.php?id=' . $reportId);
}
flash('success', msg('下書きを保存しました'));
rk_done('/reports/edit.php?period=' . rawurlencode($period));
