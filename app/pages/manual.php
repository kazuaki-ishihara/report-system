<?php

declare(strict_types=1);

$user = page_start();

if (isset($_GET['image'])) {
    $imageName = get_str('image');
    if (preg_match('/\A[A-Za-z0-9_\-]{1,80}\.png\z/', $imageName) !== 1 || !isset(manual_image_names()[$imageName])) {
        error_page(404);
    }
    $imagePath = manual_directory() . '/images/' . $imageName;
    if (!is_file($imagePath)) {
        error_page(404);
    }
    header('Content-Type: image/png');
    header('Content-Length: ' . (string) filesize($imagePath));
    readfile($imagePath);
    exit;
}

$manualHtml = manual_html();
if ($manualHtml === null) {
    error_page(404, msg('マニュアルが見つかりません。課長に連絡してください。'));
}
$pageHtml = manual_page_html($manualHtml);
header('Content-Type: text/html; charset=UTF-8');
header('Content-Security-Policy: ' . manual_content_security_policy($pageHtml), true);
echo $pageHtml;
