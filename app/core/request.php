<?php

declare(strict_types=1);

function is_mobile_request(): bool
{
    $userAgent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    return preg_match(PATTERN_MOBILE_USER_AGENT, $userAgent) === 1;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? HTTP_METHOD_GET) === HTTP_METHOD_POST;
}

function input_id(string $name, string $method = HTTP_METHOD_GET): int
{
    $src = $method === HTTP_METHOD_POST ? $_POST : $_GET;
    $rawValue = $src[$name] ?? null;
    if (!is_string($rawValue) || preg_match(PATTERN_POSITIVE_ID, $rawValue) !== 1) {
        error_page(HTTP_BAD_REQUEST);
    }
    return (int) $rawValue;
}

function get_str(string $name, string $default = ''): string
{
    if (!array_key_exists($name, $_GET)) {
        return $default;
    }
    $rawValue = $_GET[$name];
    if (!is_string($rawValue) || preg_match(PATTERN_UTF8, $rawValue) !== 1) {
        error_page(HTTP_BAD_REQUEST);
    }
    return $rawValue;
}

function post_str(string $name, bool $trim = true): string
{
    $rawValue = $_POST[$name] ?? '';
    if (!is_string($rawValue)) {
        error_page(HTTP_BAD_REQUEST);
    }
    if (preg_match(PATTERN_UTF8, $rawValue) !== 1) {
        error_page(HTTP_BAD_REQUEST);
    }
    return $trim ? trim($rawValue) : $rawValue;
}

function is_json_request(): bool
{
    return ($_GET['format'] ?? '') === REQUEST_FORMAT_JSON || stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
}

function require_post(): void
{
    if (!is_post()) {
        error_page(HTTP_BAD_REQUEST);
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
        error_page(HTTP_BAD_REQUEST);
    }
    return $action;
}
