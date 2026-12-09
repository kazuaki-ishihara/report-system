<?php

declare(strict_types=1);

(function (): void {
    $candidates = [
        __DIR__ . '/app/bootstrap.php',
        __DIR__ . '/../app/bootstrap.php',
    ];
    foreach ($candidates as $file) {
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
    http_response_code(500);
    exit('503 Service Unavailable');
})();
