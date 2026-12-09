<?php

declare(strict_types=1);

function make_temp_password(): string
{
    $alphabet = TEMP_PASSWORD_ALPHABET;
    $password = '';
    for ($characterIndex = 0; $characterIndex < TEMP_PASSWORD_LENGTH; $characterIndex++) {
        $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $password;
}

function random_token(int $bytes = CSRF_TOKEN_BYTES): string
{
    return bin2hex(random_bytes($bytes));
}
