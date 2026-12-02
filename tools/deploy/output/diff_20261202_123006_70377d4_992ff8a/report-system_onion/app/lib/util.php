<?php

declare(strict_types=1);

// ====================================================================
// 共通の小さな関数
// ====================================================================

function cfg(string $key)
{
    $c = $GLOBALS['APP_CONFIG'];
    if (!array_key_exists($key, $c)) {
        throw new RuntimeException('unknown config: ' . $key);
    }
    return $c[$key];
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** 公開側の URL（base_path を付ける） */
function url(string $path): string
{
    return cfg('base_path') . $path;
}

/**
 * CSS・JavaScript の URL に、ファイルの更新日時を付ける（`/css/app.css?v=1763341234`）。
 * 更新して置き換えると URL が変わるので、利用者のブラウザーが前のファイルを使い続けない。
 * ファイルの場所: ローカルは public/ の下、本番は app/ と同じ階層（公開範囲.txt）。見つからなければ付けない
 */
function asset_url(string $path): string
{
    foreach ([dirname(APP_DIR) . '/public' . $path, dirname(APP_DIR) . $path] as $assetFilePath) {
        if (is_file($assetFilePath)) {
            return url($path) . '?v=' . (string) filemtime($assetFilePath);
        }
    }
    return url($path);
}

/** 自サイトの中だけに転送する */
function redirect(string $path): void
{
    if (!is_safe_local_path($path)) {
        $path = '/index.php';
    }
    header('Location: ' . url($path), true, 303);
    exit;
}

/** 転送先として使ってよいパスか（外のサイトへの転送を防ぐ） */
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

function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
}

function random_token(int $bytes = 32): string
{
    return bin2hex(random_bytes($bytes));
}

/** GET・POST の整数の ID（1 以上でなければ 400） */
function input_id(string $name, string $method = 'GET'): int
{
    $src = $method === 'POST' ? $_POST : $_GET;
    $v = $src[$name] ?? null;
    if (!is_string($v) || preg_match('/\A[1-9][0-9]{0,9}\z/', $v) !== 1) {
        error_page(400);
    }
    return (int) $v;
}

/**
 * GET の文字列（無ければ $default）。配列など文字列でない値・UTF-8 として正しくない値は 400。
 * スーパーグローバル変数は型を確かめてから使う（(string) で文字列にすると、配列のときに 500 になるため。監査の指摘への対応）
 */
function get_str(string $name, string $default = ''): string
{
    if (!array_key_exists($name, $_GET)) {
        return $default;
    }
    $v = $_GET[$name];
    if (!is_string($v) || preg_match('//u', $v) !== 1) {
        error_page(400);
    }
    return $v;
}

/** POST の文字列（配列などは 400） */
function post_str(string $name, bool $trim = true): string
{
    $v = $_POST[$name] ?? '';
    if (!is_string($v)) {
        error_page(400);
    }
    if (preg_match('//u', $v) !== 1) {
        error_page(400);
    }
    return $trim ? trim($v) : $v;
}

function is_valid_period(string $p): bool
{
    return preg_match('/\A\d{4}-(0[1-9]|1[0-2])\z/', $p) === 1;
}

function str_len(string $s): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($s, 'UTF-8');
    }
    return (int) preg_match_all('/./us', $s);
}

function has_control_chars(string $s, bool $allowNewline = false): bool
{
    $pattern = $allowNewline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
    return preg_match($pattern, $s) === 1;
}

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * 画面の中から JSON で問い合わせている要求か（よくある質問のチャットの ?format=json、Accept: application/json）。
 * ログインが切れているときやエラーのとき、画面（HTML）ではなく JSON で返すために使う。
 */
function is_json_request(): bool
{
    return ($_GET['format'] ?? '') === 'json' || stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
}

/** 記録に残す、要求の場所（パスだけ。問い合わせの中身（質問の文など）は残さない） */
function request_path_for_log(): string
{
    return (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
}

function app_log(string $message): void
{
    $dir = cfg('log_dir');
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    @file_put_contents($dir . '/app.log', now() . ' ' . $message . "\n", FILE_APPEND | LOCK_EX);
}

function app_init_error_handling(): void
{
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    set_error_handler(function (int $no, string $str, string $file, int $line): bool {
        if ((error_reporting() & $no) === 0) {
            return false; // @ で抑止した警告
        }
        throw new ErrorException($str, 0, $no, $file, $line);
    });
    set_exception_handler(function (Throwable $e): void {
        // エラーの記録（K-079 の第 1 段）: お問い合わせ番号を付けて残し、エラーの画面に出す。記録できないときも app.log には残す
        $GLOBALS['ERROR_INQUIRY_CODE'] = function_exists('error_event_record')
            ? error_event_record('exception', get_class($e), $e->getMessage(), $e->getFile(), $e->getLine(), error_event_trace_text($e))
            : null;
        if ($GLOBALS['ERROR_INQUIRY_CODE'] === null) {
            app_log('ERROR ' . get_class($e) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
        }
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $e->getMessage() . "\n");
            exit(1);
        }
        error_page(500);
    });
    // 時間切れ・メモリ不足などの致命的なエラーは上の受け口を通らないので、終わるときに拾って app.log に残す
    // （他の端末で、記録の無い 500 エラーが出たため。2026-11-18）。質問の文などが入る問い合わせの部分（? のあと）は残さない
    register_shutdown_function(static function (): void {
        $lastError = error_get_last();
        if ($lastError === null || !in_array($lastError['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            return;
        }
        $requestPath = PHP_SAPI === 'cli' ? 'cli' : (string) strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?');
        if (function_exists('error_event_record')) {
            error_event_record('fatal', 'fatal', (string) $lastError['message'], (string) $lastError['file'], (int) $lastError['line'], '');
            return;
        }
        app_log('ERROR fatal: ' . $lastError['message'] . ' at ' . $lastError['file'] . ':' . $lastError['line'] . ' path=' . $requestPath);
    });
}
