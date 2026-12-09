<?php

declare(strict_types=1);

require_once __DIR__ . '/../constants.php';

if (PHP_SAPI !== SAPI_CLI) {
    http_response_code(HTTP_NOT_FOUND);
    exit;
}
require __DIR__ . '/../bootstrap.php';

$opt = getopt('', [CLI_OPTION_DB . CLI_OPTION_VALUE_SUFFIX]);
if (isset($opt[CLI_OPTION_DB])) {
    $GLOBALS['APP_CONFIG']['db_path'] = (string) $opt[CLI_OPTION_DB];
}

$log = tx(function (PDO $pdo) {
    return schema_ensure($pdo);
});
foreach ($log as $line) {
    echo $line . "\n";
}
echo msg('cli.tables_checked', ['path' => cfg('db_path')]) . "\n";
