<?php

declare(strict_types=1);

function make_temp_password(): string
{
    $alphabet = TEMP_PASSWORD_ALPHABET;
    $s = '';
    for ($i = 0; $i < TEMP_PASSWORD_LENGTH; $i++) {
        $s .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $s;
}

function random_token(int $bytes = CSRF_TOKEN_BYTES): string
{
    return bin2hex(random_bytes($bytes));
}
