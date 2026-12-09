<?php

declare(strict_types=1);

const MANUAL_FILE_NAME = 'manual.html';

function manual_directory(): string
{
    $publishedDirectory = APP_DIR . '/manual';
    if (is_dir($publishedDirectory)) {
        return $publishedDirectory;
    }
    return dirname(APP_DIR) . '/docs/manual';
}

function manual_html(): ?string
{
    $manualPath = manual_directory() . '/' . MANUAL_FILE_NAME;
    $manualHtml = is_file($manualPath) ? file_get_contents($manualPath) : false;
    return $manualHtml === false ? null : $manualHtml;
}

function manual_image_names(): array
{
    $imageNameSet = [];
    preg_match_all('/src="images\/([A-Za-z0-9_\-]+\.png)"/', (string) manual_html(), $imageMatches);
    foreach ($imageMatches[1] as $imageName) {
        $imageNameSet[$imageName] = true;
    }
    return $imageNameSet;
}

function manual_page_html(string $manualHtml): string
{
    $pageHtml = (string) preg_replace_callback('/src="images\/([A-Za-z0-9_\-]+\.png)"/', static function (array $imageMatch): string {
        return 'src="' . h(url('/manual.php?image=' . rawurlencode($imageMatch[1]))) . '"';
    }, $manualHtml);
    $linkHtml = '<p class="crumb"><a href="' . h(url('/index.php')) . '">' . h(t('G31', 'back_to_system')) . '</a></p>';
    $navPosition = strpos($pageHtml, '<nav class="toc">');
    if ($navPosition !== false) {
        $insertPosition = $navPosition + strlen('<nav class="toc">');
        $pageHtml = substr($pageHtml, 0, $insertPosition) . $linkHtml . substr($pageHtml, $insertPosition);
    }
    return $pageHtml;
}

function manual_content_security_policy(string $pageHtml): string
{
    $hashTextList = ['style' => [], 'script' => []];
    foreach (['style', 'script'] as $tagName) {
        preg_match_all('/<' . $tagName . '>(.*?)<\/' . $tagName . '>/s', $pageHtml, $blockMatches);
        foreach ($blockMatches[1] as $blockText) {
            $hashTextList[$tagName][] = "'sha256-" . base64_encode(hash('sha256', $blockText, true)) . "'";
        }
    }
    return "default-src 'none'; img-src 'self'; style-src " . ($hashTextList['style'] ? implode(' ', $hashTextList['style']) : "'none'")
        . '; script-src ' . ($hashTextList['script'] ? implode(' ', $hashTextList['script']) : "'none'")
        . "; form-action 'none'; frame-ancestors 'none'; base-uri 'none'";
}
