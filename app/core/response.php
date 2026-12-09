<?php

declare(strict_types=1);

const HSTS_MAX_AGE_SECONDS = 86400;

function security_header_lines(bool $https): array
{
    $lines = [
        'Cache-Control: no-store',
        'Pragma: no-cache',
        'X-Frame-Options: DENY',
        'X-Content-Type-Options: nosniff',
        'Referrer-Policy: same-origin',
        "Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'",
    ];
    if ($https) {
        $lines[] = 'Strict-Transport-Security: max-age=' . HSTS_MAX_AGE_SECONDS;
    }
    return $lines;
}

function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    foreach (security_header_lines((bool) cfg('https')) as $headerLine) {
        header($headerLine);
    }
}

function error_page(int $code, ?string $message = null): void
{
    $messages = [
        400 => msg('要求の内容が正しくありません。画面を開き直してください。'),
        403 => msg('この操作を行う権限がありません。'),
        404 => msg('対象のデータが見つかりません。'),
        500 => msg('ただいま利用できません。時間をおいてもう一度お試しください。'),
        503 => msg('ただいま利用できません。時間をおいてもう一度お試しください。'),
    ];
    if (!headers_sent()) {
        http_response_code($code);
    }
    if ($code !== 409) {
        rk_discard_processing();
    }
    $msg = $message ?? ($messages[$code] ?? $messages[500]);
    if (is_json_request()) {
        if ($code !== 500) {
            app_log('WARNUNG Fehler bei einer JSON-Anfrage ' . $code . ': ' . request_path_for_log());
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        json_response(['ok' => false, 'reason' => 'error', 'status' => $code, 'message' => $msg], $code);
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    view_render('error', ['title' => 'エラー', 'message' => $msg, 'code' => $code, 'user' => null]);
}

function url(string $path): string
{
    return cfg('base_path') . $path;
}

function asset_url(string $path): string
{
    foreach ([dirname(APP_DIR) . '/public' . $path, dirname(APP_DIR) . $path] as $assetFilePath) {
        if (is_file($assetFilePath)) {
            return url($path) . '?v=' . (string) filemtime($assetFilePath);
        }
    }
    return url($path);
}

function redirect(string $path): void
{
    if (!is_safe_local_path($path)) {
        $path = '/index.php';
    }
    header('Location: ' . url($path), true, 303);
    exit;
}

function is_safe_local_path(string $path): bool
{
    if ($path === '' || $path[0] !== '/') {
        return false;
    }
    if (strpos($path, '//') === 0 || strpos($path, '\\') !== false) {
        return false;
    }
    return preg_match('/[\x00-\x1F\x7F]/', $path) !== 1;
}

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
