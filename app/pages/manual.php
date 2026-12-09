<?php

declare(strict_types=1);

$user = page_start();

if (isset($_GET['image'])) {
    $imageName = get_str('image');
    if (preg_match(PATTERN_MANUAL_IMAGE_NAME, $imageName) !== 1 || !isset(manual_image_names()[$imageName])) {
        error_page(HTTP_NOT_FOUND);
    }
    $imagePath = manual_directory() . '/' . MANUAL_IMAGE_DIRECTORY_NAME . '/' . $imageName;
    if (!is_file($imagePath)) {
        error_page(HTTP_NOT_FOUND);
    }
    header('Content-Type: image/png');
    header('Content-Length: ' . (string) filesize($imagePath));
    readfile($imagePath);
    exit;
}

$manualHtml = manual_html();
if ($manualHtml === null) {
    error_page(HTTP_NOT_FOUND, msg('error.manual_missing'));
}
$pageHtml = manual_page_html($manualHtml);
header('Content-Type: text/html; charset=UTF-8');
header('Content-Security-Policy: ' . manual_content_security_policy($pageHtml), true);
echo $pageHtml;
