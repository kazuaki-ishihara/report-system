<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];
require_post();

$action = post_action([ACTION_DRAFT, ACTION_SUBMIT, ACTION_SAVE, ACTION_WITHDRAW, ACTION_DELETE, ACTION_AUTOSAVE, ACTION_UNCHANGED]);
$period = post_str('period');
if (!is_valid_period($period)) {
    error_page(HTTP_BAD_REQUEST);
}
$proxyReport = null;
$proxyOwner = null;
if (isset($_POST['proxy_report_id'])) {
    $proxyReport = report_find(input_id('proxy_report_id', HTTP_METHOD_POST));
    if ($proxyReport === null || !report_proxy_can_edit($user, $proxyReport)) {
        error_page(HTTP_NOT_FOUND);
    }
    if ($action !== ACTION_SAVE || (string) $proxyReport['period'] !== $period || isset($_POST['copy_from'])) {
        error_page(HTTP_BAD_REQUEST);
    }
    $proxyOwner = db_one('SELECT * FROM users WHERE id = ?', [(int) $proxyReport['user_id']]);
}
$isProxy = $proxyReport !== null;
if (!report_period_in_range($period)) {
    error_page(HTTP_BAD_REQUEST);
}
$isJson = $action === ACTION_AUTOSAVE;

$copyFrom = null;
if (isset($_POST['copy_from']) && $_POST['copy_from'] !== '') {
    $copyFrom = input_id('copy_from', HTTP_METHOD_POST);
    $okSource = false;
    foreach (report_copy_sources($uid, $period) as $src) {
        $okSource = $okSource || (int) $src['id'] === $copyFrom;
    }
    if (!$okSource) {
        error_page(HTTP_BAD_REQUEST);
    }
}

rk_begin(REQUEST_KEY_SCOPE_REPORT . REQUEST_KEY_SCOPE_SEPARATOR . $action, $uid);

$report = $isProxy ? $proxyReport : report_find_own($uid, $period);
if (cfg('verify_mode') === true && ($_SERVER['HTTP_X_VERIFY_PAUSE'] ?? '') === VERIFY_PAUSE_REPORT_SAVE) {
    usleep(MICROSECONDS_VERIFY_PAUSE);
}
if ($report !== null && $report['status'] === REPORT_STATUS_CONFIRMED && !$isProxy) {
    rk_cancel();
    error_page(HTTP_BAD_REQUEST, msg('error.report_confirmed_locked'));
}

if ($action === ACTION_WITHDRAW) {
    if ($report === null || $report['status'] !== REPORT_STATUS_SUBMITTED) {
        error_page(HTTP_BAD_REQUEST);
    }
    tx(function () use ($report, $uid) {
        db_exec("UPDATE report_records SET status = 'draft', updated_at = ? WHERE id = ?", [now(), (int) $report['id']]);
        report_status_history_add((int) $report['id'], REPORT_STATUS_SUBMITTED, REPORT_STATUS_DRAFT, $uid, now());
    });
    flash(FLASH_SUCCESS, msg('info.withdrawn'));
    rk_done(PATH_REPORTS_EDIT . '?period=' . rawurlencode($period));
}
if ($action === ACTION_DELETE) {
    if ($report === null || $report['status'] !== REPORT_STATUS_DRAFT) {
        error_page(HTTP_BAD_REQUEST);
    }
    db_exec('UPDATE report_records SET deleted_at = ?, updated_at = ? WHERE id = ?', [now(), now(), (int) $report['id']]);
    flash(FLASH_SUCCESS, msg('info.draft_deleted'));
    rk_done(PATH_INDEX);
}
if ($action === ACTION_AUTOSAVE && $report !== null && $report['status'] !== REPORT_STATUS_DRAFT) {
    rk_done_json(['ok' => false, 'reason' => JSON_REASON_NOT_DRAFT]);
}

if ($report === null && $user['department_id'] === null) {
    error_page(HTTP_BAD_REQUEST, msg('error.no_department'));
}
$deptId = $report !== null ? ($report['department_id'] === null ? null : (int) $report['department_id']) : (int) $user['department_id'];
$fields = $report !== null ? form_snapshot_fields((int) $report['id']) : form_template_fields();

$unchanged = false;
if ($action === ACTION_UNCHANGED) {
    if ($report !== null && $report['status'] !== REPORT_STATUS_DRAFT) {
        error_page(HTTP_BAD_REQUEST);
    }
    $carry = report_carry_over($uid, $period, $fields);
    if ($carry['from'] === null) {
        rk_cancel();
        error_page(HTTP_BAD_REQUEST, msg('error.unchanged_without_previous'));
    }
    $_POST['r'] = $carry['values'];
    $action = ACTION_SUBMIT;
    $unchanged = true;
}
if ($action === ACTION_SAVE && ($report === null || !in_array($report['status'], $isProxy ? [REPORT_STATUS_SUBMITTED, REPORT_STATUS_CONFIRMED] : [REPORT_STATUS_SUBMITTED], true))) {
    error_page(HTTP_BAD_REQUEST);
}

$oldValues = $report !== null ? report_values((int) $report['id']) : [];

$errors = [];
$rawReport = $_POST['r'] ?? [];
if (!is_array($rawReport)) {
    error_page(HTTP_BAD_REQUEST);
}
$reportVals = [];
foreach ($fields as $field) {
    $reportVals[$field['id']] = form_parse_value($field, $rawReport[$field['id']] ?? '', $errors, 'r_' . $field['id']);
}

if ($errors) {
    rk_cancel();
    if ($isJson) {
        json_response(['ok' => false, 'reason' => JSON_REASON_INVALID]);
    }
    $state = ['report' => $reportVals, 'carry_from' => null, 'copy_from' => $copyFrom];
    $notices = $unchanged ? [msg('info.unchanged_needs_fix')] : [];
    report_edit_render($user, $period, $report, $fields, $state, $errors, $notices, $isProxy ? ['owner' => $proxyOwner] : null);
}

$fieldsById = [];
foreach ($fields as $field) {
    $fieldsById[$field['id']] = $field;
}

$conflict = false;
try {
    $proxyChanged = false;
    $reportId = tx(function () use ($report, $uid, $deptId, $period, $fields, $fieldsById, $reportVals, $oldValues, $action, $unchanged, $copyFrom, $isProxy, &$conflict, &$proxyChanged) {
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
            $status = REPORT_STATUS_DRAFT;
            $revision = 0;
        } else {
            $rid = (int) $report['id'];
            $status = (string) $report['status'];
            $revision = (int) $report['revision'];
            if ($copyFrom !== null && $status === REPORT_STATUS_DRAFT) {
                db_exec('UPDATE report_records SET copied_from_id = ? WHERE id = ?', [$copyFrom, $rid]);
            }
        }
        $track = $status === REPORT_STATUS_SUBMITTED || $status === REPORT_STATUS_CONFIRMED;
        $nextRevision = $revision + 1;
        $changed = false;

        $writeValue = function (array $field, string $new) use ($rid, $oldValues, $track, $nextRevision, $uid, $now, &$changed): void {
            $old = $oldValues[$field['id']]['value'] ?? '';
            if ($old === $new && isset($oldValues[$field['id']])) {
                return;
            }
            if ($old === $new && $new === '') {
                return;
            }
            db_exec(
                'INSERT INTO report_field_values (report_id, field_id, value_text, updated_at) VALUES (?, ?, ?, ?)
                 ON CONFLICT(report_id, field_id) DO UPDATE SET value_text = excluded.value_text, updated_at = excluded.updated_at',
                [$rid, $field['id'], $new, $now]
            );
            if ($track && $old !== $new) {
                db_exec(
                    'INSERT INTO report_value_history (report_id, field_id, revision, old_value, new_value, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$rid, $field['id'], $nextRevision, $old, $new, $uid, $now]
                );
            }
            if ($old !== $new) {
                $changed = true;
            }
        };

        foreach ($reportVals as $fid => $value) {
            $writeValue($fieldsById[$fid], $value);
        }

        if ($action === ACTION_SUBMIT) {
            db_exec("UPDATE report_records SET status = 'submitted', submitted_at = ?, unchanged = ?, updated_at = ? WHERE id = ?", [$now, $unchanged ? 1 : 0, $now, $rid]);
            report_status_history_add($rid, $status, REPORT_STATUS_SUBMITTED, $uid, $now);
        } elseif ($track && $changed) {
            db_exec('UPDATE report_records SET revision = ?, updated_at = ? WHERE id = ?', [$nextRevision, $now, $rid]);
            if ($isProxy) {
                $proxyChanged = true;
            }
        } else {
            db_exec('UPDATE report_records SET updated_at = ? WHERE id = ?', [$now, $rid]);
        }
        return $rid;
    });
} catch (Throwable $exception) {
    if (!$conflict && !($report === null && $exception instanceof PDOException && report_find_own($uid, $period) !== null)) {
        throw $exception;
    }
    rk_cancel();
    if ($isJson) {
        json_response(['ok' => false, 'reason' => JSON_REASON_CONFLICT]);
    }
    $existing = report_find_own($uid, $period);
    if ($existing === null) {
        throw $exception;
    }
    if ($existing['status'] === REPORT_STATUS_CONFIRMED) {
        error_page(HTTP_BAD_REQUEST, msg('error.report_confirmed_locked'));
    }
    $state = ['report' => $reportVals, 'carry_from' => null, 'copy_from' => $copyFrom, 'unsaved' => true];
    report_edit_render($user, $period, $existing, form_snapshot_fields((int) $existing['id']), $state, [], [
        msg('error.report_created_elsewhere'),
    ]);
}

if ($isJson) {
    rk_done_json(['ok' => true, 'saved_at' => date(FORMAT_TIME_MINUTE)]);
}
if ($action === ACTION_SUBMIT) {
    flash(FLASH_SUCCESS, msg('info.submitted'));
    rk_done(PATH_REPORTS_VIEW . '?id=' . $reportId);
}
if ($isProxy) {
    if ($proxyChanged) {
        flash(FLASH_SUCCESS, msg('info.proxy_saved', ['name' => (string) $proxyOwner['display_name']]));
    } else {
        flash(FLASH_INFO, msg('info.proxy_unchanged'));
    }
    rk_done(PATH_REPORTS_VIEW . '?id=' . $reportId);
}
if ($action === ACTION_SAVE) {
    flash(FLASH_SUCCESS, msg('info.report_saved'));
    rk_done(PATH_REPORTS_VIEW . '?id=' . $reportId);
}
flash(FLASH_SUCCESS, msg('info.draft_saved'));
rk_done(PATH_REPORTS_EDIT . '?period=' . rawurlencode($period));
