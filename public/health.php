<?php

declare(strict_types=1);

require __DIR__ . '/_boot.php';

header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store');
try {
    $pdo = new PDO('sqlite:' . cfg('db_path'));
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->query('SELECT 1')->fetchColumn();
    echo 'ok';
} catch (Throwable $e) {
    http_response_code(HTTP_SERVICE_UNAVAILABLE);
    echo 'ng';
}
