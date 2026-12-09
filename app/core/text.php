<?php

declare(strict_types=1);

function normalize_newlines(string $text): string
{
    return str_replace(["\r\n", "\r"], "\n", $text);
}

function text_problem(string $value, int $maxLength, bool $allowNewline): ?string
{
    if (has_control_chars($value, $allowNewline)) {
        return TEXT_PROBLEM_CONTROL;
    }
    if (str_len($value) > $maxLength) {
        return TEXT_PROBLEM_TOO_LONG;
    }
    return null;
}

function text_error(string $value, string $label, int $maxLength, bool $required, bool $allowNewline = false): ?string
{
    if ($required && $value === '') {
        return msg('error.text_required', ['label' => $label]);
    }
    $problem = text_problem($value, $maxLength, $allowNewline);
    if ($problem === TEXT_PROBLEM_CONTROL) {
        return msg('error.text_bad_chars', ['label' => $label]);
    }
    if ($problem === TEXT_PROBLEM_TOO_LONG) {
        return msg('error.text_too_long', ['label' => $label, 'max' => $maxLength]);
    }
    return null;
}

function validate_text(string $value, string $label, int $maxLength, bool $required, array &$errors, bool $allowNewline = false): void
{
    $errorText = text_error($value, $label, $maxLength, $required, $allowNewline);
    if ($errorText !== null) {
        $errors[] = $errorText;
    }
}

function str_len(string $inputText): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($inputText, TEXT_ENCODING);
    }
    return (int) preg_match_all(PATTERN_ANY_CHARACTER, $inputText);
}

function has_control_chars(string $inputText, bool $allowNewline = false): bool
{
    $pattern = $allowNewline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : PATTERN_CONTROL_CHARACTER;
    return preg_match($pattern, $inputText) === 1;
}
