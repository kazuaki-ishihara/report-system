<?php

declare(strict_types=1);

require_once __DIR__ . '/_boot_constants.php';

(function (): void {
    $siteName = basename(__DIR__);
    $GLOBALS['APP_SITE_NAME'] = $siteName;
    $candidates = [__DIR__ . BOOT_LOCAL_APP_RELATIVE_PATH . BOOT_BOOTSTRAP_FILE_NAME];
    $siteAppKey = null;
    if ($siteName === BOOT_SITE_NAME_PREFIX) {
        $siteAppKey = BOOT_MAIN_APP_KEY;
    } elseif (strpos($siteName, BOOT_SITE_NAME_PREFIX . BOOT_SITE_NAME_SEPARATOR) === 0) {
        $siteAppKey = substr($siteName, strlen(BOOT_SITE_NAME_PREFIX . BOOT_SITE_NAME_SEPARATOR));
    }
    if ($siteAppKey !== null) {
        $candidates[] = implode(DIRECTORY_SEPARATOR, [dirname(__DIR__, BOOT_SERVER_ROOT_LEVELS), BOOT_SITE_NAME_PREFIX, $siteAppKey, BOOT_APP_DIRECTORY_NAME, BOOT_BOOTSTRAP_FILE_NAME]);
    }
    foreach ($candidates as $file) {
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
    http_response_code(BOOT_HTTP_SERVICE_UNAVAILABLE);
    exit(BOOT_SERVICE_UNAVAILABLE_TEXT);
})();
