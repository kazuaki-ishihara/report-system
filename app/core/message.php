<?php

declare(strict_types=1);

function msg(string $defaultText, array $placeholderValues = []): string
{
    if (!$placeholderValues) {
        return $defaultText;
    }
    $replacementByPlaceholder = [];
    foreach ($placeholderValues as $placeholderName => $value) {
        $replacementByPlaceholder['{' . $placeholderName . '}'] = (string) $value;
    }
    return strtr($defaultText, $replacementByPlaceholder);
}
