<?php

declare(strict_types=1);

require __DIR__ . '/_boot.php';

header(HEADER_CONTENT_TYPE_TEXT);
header(HEADER_CACHE_NO_STORE);
try {
    $pdo = new PDO(SQLITE_DSN_PREFIX . cfg('db_path'));
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->query('SELECT 1')->fetchColumn();
    echo HEALTH_OK_TEXT;
} catch (Throwable $exception) {
    http_response_code(HTTP_SERVICE_UNAVAILABLE);
    echo HEALTH_NG_TEXT;
}
