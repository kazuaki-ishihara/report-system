<?php

declare(strict_types=1);

function cfg(string $key)
{
    $config = $GLOBALS['APP_CONFIG'];
    if (!array_key_exists($key, $config)) {
        throw new RuntimeException('Unbekannte Einstellung: ' . $key);
    }
    return $config[$key];
}

function now(): string
{
    return date(FORMAT_DATETIME);
}
