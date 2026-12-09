<?php

declare(strict_types=1);

function request_path_for_log(): string
{
    return (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
}

function app_log(string $message): void
{
    $dir = cfg('log_dir');
    if (!is_dir($dir)) {
        @mkdir($dir, PRIVATE_DIRECTORY_MODE, true);
    }
    @file_put_contents($dir . '/' . LOG_FILE_NAME, now() . ' ' . $message . "\n", FILE_APPEND | LOCK_EX);
}

function app_init_error_handling(): void
{
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    set_error_handler(function (int $no, string $str, string $file, int $line): bool {
        if ((error_reporting() & $no) === 0) {
            return false;
        }
        throw new ErrorException($str, 0, $no, $file, $line);
    });
    set_exception_handler(function (Throwable $e): void {
        app_log('FEHLER ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $e->getMessage() . "\n");
            exit(1);
        }
        error_page(HTTP_INTERNAL_SERVER_ERROR);
    });
    register_shutdown_function(static function (): void {
        $lastError = error_get_last();
        if ($lastError === null || !in_array($lastError['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            return;
        }
        $requestPath = PHP_SAPI === 'cli' ? 'cli' : (string) strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?');
        app_log('FEHLER schwerwiegend: ' . $lastError['message'] . ' in ' . $lastError['file'] . ':' . $lastError['line'] . ' Pfad=' . $requestPath);
    });
}
