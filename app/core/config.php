<?php

declare(strict_types=1);

function cfg(string $key)
{
    $c = $GLOBALS['APP_CONFIG'];
    if (!array_key_exists($key, $c)) {
        throw new RuntimeException('Unbekannte Einstellung: ' . $key);
    }
    return $c[$key];
}

function now(): string
{
    return date(FORMAT_DATETIME);
}
