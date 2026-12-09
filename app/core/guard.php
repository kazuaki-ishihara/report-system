<?php

declare(strict_types=1);

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = random_token(32);
    }
    return $_SESSION['csrf_token'];
}

function csrf_check(): void
{
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $token = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sent) || !is_string($token) || $token === '' || !hash_equals($token, $sent)) {
        error_page(403, msg('画面を開き直してから、もう一度お試しください。'));
    }
}

function form_hidden(bool $withRequestKey = true): string
{
    $html = '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
    if ($withRequestKey) {
        $html .= '<input type="hidden" name="request_key" value="' . h(random_token(16)) . '">';
    }
    return $html;
}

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

function rk_discard_processing(): void
{
    $key = $GLOBALS['RK_CURRENT'] ?? null;
    if (empty($key)) {
        return;
    }
    try {
        db_exec("DELETE FROM request_keys WHERE request_key = ? AND status = 'processing'", [$key]);
    } catch (Throwable $e) {
    }
    $GLOBALS['RK_CURRENT'] = null;
}
