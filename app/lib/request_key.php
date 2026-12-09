<?php

declare(strict_types=1);

function rk_begin(string $action, int $userId): void
{
    $key = $_POST['request_key'] ?? '';
    if (!is_string($key) || preg_match('/\A[0-9a-f]{32}\z/', $key) !== 1) {
        error_page(400);
    }
    $row = db_one('SELECT * FROM request_keys WHERE request_key = ?', [$key]);
    if ($row !== null) {
        if ((int) $row['user_id'] !== $userId || $row['action'] !== $action) {
            error_page(400);
        }
        if ($row['status'] === 'done' && $row['result_url'] !== null) {
            flash('info', msg('前の送信で処理済みです。'));
            redirect($row['result_url']);
        }
        error_page(409, msg('前の送信をまだ処理しています。しばらく待ってから画面を読み直してください。'));
    }
    try {
        db_exec(
            "INSERT INTO request_keys (request_key, user_id, action, status, created_at) VALUES (?, ?, ?, 'processing', ?)",
            [$key, $userId, $action, now()]
        );
    } catch (PDOException $e) {
        error_page(409, msg('前の送信をまだ処理しています。しばらく待ってから画面を読み直してください。'));
    }
    $GLOBALS['RK_CURRENT'] = $key;
}

function rk_done(string $resultUrl): void
{
    rk_mark_done($resultUrl);
    redirect($resultUrl);
}

function rk_mark_done(string $resultUrl): void
{
    $key = $GLOBALS['RK_CURRENT'] ?? null;
    if ($key !== null) {
        db_exec("UPDATE request_keys SET status = 'done', result_url = ? WHERE request_key = ?", [$resultUrl, $key]);
    }
}

function rk_done_json(array $data): void
{
    $key = $GLOBALS['RK_CURRENT'] ?? null;
    if ($key !== null) {
        db_exec("UPDATE request_keys SET status = 'done', result_url = '' WHERE request_key = ?", [$key]);
    }
    json_response($data);
}

function rk_cancel(): void
{
    $key = $GLOBALS['RK_CURRENT'] ?? null;
    if ($key !== null) {
        db_exec('DELETE FROM request_keys WHERE request_key = ?', [$key]);
        $GLOBALS['RK_CURRENT'] = null;
    }
}
