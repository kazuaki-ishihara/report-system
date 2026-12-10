<?php

declare(strict_types=1);

function cfg(string $key)
{
    return $GLOBALS['APP_CONFIG'][$key];
}

function now(): string
{
    return date(FORMAT_DATETIME);
}
