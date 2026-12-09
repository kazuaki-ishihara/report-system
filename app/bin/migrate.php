<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(HTTP_NOT_FOUND);
    exit;
}
require __DIR__ . '/../bootstrap.php';

$opt = getopt('', ['db:']);
if (isset($opt['db'])) {
    $GLOBALS['APP_CONFIG']['db_path'] = (string) $opt['db'];
}

$log = tx(function (PDO $pdo) {
    return schema_ensure($pdo);
});
foreach ($log as $line) {
    echo $line . "\n";
}
echo msg('cli.tables_checked', ['path' => cfg('db_path')]) . "\n";
