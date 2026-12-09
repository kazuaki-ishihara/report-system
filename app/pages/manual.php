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
    header(HEADER_CONTENT_TYPE_PNG);
    header(HEADER_CONTENT_LENGTH_PREFIX . (string) filesize($imagePath));
    readfile($imagePath);
    exit;
}

$manualHtml = manual_html();
if ($manualHtml === null) {
    error_page(HTTP_NOT_FOUND, msg('error.manual_missing'));
}
$pageHtml = manual_page_html($manualHtml);
header(HEADER_CONTENT_TYPE_HTML);
header(HEADER_CONTENT_SECURITY_POLICY_PREFIX . manual_content_security_policy($pageHtml), true);
echo $pageHtml;
