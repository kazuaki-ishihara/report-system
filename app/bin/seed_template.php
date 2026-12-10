<?php

declare(strict_types=1);

require_once __DIR__ . '/../constants.php';

if (PHP_SAPI !== SAPI_CLI) {
    http_response_code(HTTP_NOT_FOUND);
    exit;
}
require __DIR__ . '/../bootstrap.php';

$insertedCodeList = tx(function (): array {
    return field_seed_defaults();
});

echo ($insertedCodeList ? msg('cli.fields_inserted', ['codes' => implode(', ', $insertedCodeList)]) : msg('cli.fields_already_inserted')) . "\n";
