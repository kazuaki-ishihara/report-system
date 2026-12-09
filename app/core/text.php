<?php

declare(strict_types=1);

function normalize_newlines(string $text): string
{
    return str_replace(["\r\n", "\r"], "\n", $text);
}

function text_problem(string $value, int $maxLength, bool $allowNewline): ?string
{
    if (has_control_chars($value, $allowNewline)) {
        return 'control';
    }
    if (str_len($value) > $maxLength) {
        return 'too_long';
    }
    return null;
}

function text_error(string $value, string $label, int $maxLength, bool $required, bool $allowNewline = false): ?string
{
    if ($required && $value === '') {
        return msg('{label}を入れてください', ['label' => $label]);
    }
    $problem = text_problem($value, $maxLength, $allowNewline);
    if ($problem === 'control') {
        return msg('{label}に使えない文字が含まれています', ['label' => $label]);
    }
    if ($problem === 'too_long') {
        return msg('{label}は {max} 文字以内にしてください', ['label' => $label, 'max' => $maxLength]);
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
