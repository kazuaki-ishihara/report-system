<?php

declare(strict_types=1);

(function (): void {
    $siteName = basename(__DIR__);
    $siteNamePrefix = 'report-system';
    $GLOBALS['APP_SITE_NAME'] = $siteName;
    $candidates = [__DIR__ . '/../app/bootstrap.php'];
    if ($siteName === $siteNamePrefix) {
        $candidates[] = dirname(__DIR__, 2) . '/' . $siteNamePrefix . '/main/app/bootstrap.php';
    } elseif (strpos($siteName, $siteNamePrefix . '_') === 0) {
        $candidates[] = dirname(__DIR__, 2) . '/' . $siteNamePrefix . '/' . substr($siteName, strlen($siteNamePrefix) + 1) . '/app/bootstrap.php';
    }
    foreach ($candidates as $file) {
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
    http_response_code(503);
    exit('503 Service Unavailable');
})();
