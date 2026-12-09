<?php

declare(strict_types=1);

function is_mobile_request(): bool
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    return preg_match('/iPhone|iPod|Android.*Mobile|Mobile Safari|Windows Phone/i', $ua) === 1;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input_id(string $name, string $method = 'GET'): int
{
    $src = $method === 'POST' ? $_POST : $_GET;
    $v = $src[$name] ?? null;
    if (!is_string($v) || preg_match('/\A[1-9][0-9]{0,9}\z/', $v) !== 1) {
        error_page(400);
    }
    return (int) $v;
}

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

function is_json_request(): bool
{
    return ($_GET['format'] ?? '') === 'json' || stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
}

function require_post(): void
{
    if (!is_post()) {
        error_page(400);
    }
}

function post_text(string $name): string
{
    return trim(normalize_newlines(post_str($name, false)));
}

function post_action(array $allowedActionList): string
{
    $action = post_str('action');
    if (!in_array($action, $allowedActionList, true)) {
        error_page(400);
    }
    return $action;
}
