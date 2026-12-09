<?php

declare(strict_types=1);

function manual_directory(): string
{
    $publishedDirectory = MANUAL_PUBLISHED_DIR;
    if (is_dir($publishedDirectory)) {
        return $publishedDirectory;
    }
    return MANUAL_SOURCE_DIR;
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
    preg_match_all(PATTERN_MANUAL_IMAGE_SOURCE, (string) manual_html(), $imageMatches);
    foreach ($imageMatches[1] as $imageName) {
        $imageNameSet[$imageName] = true;
    }
    return $imageNameSet;
}

function manual_page_html(string $manualHtml): string
{
    $pageHtml = (string) preg_replace_callback(PATTERN_MANUAL_IMAGE_SOURCE, static function (array $imageMatch): string {
        return 'src="' . h(url(PATH_MANUAL . '?image=' . rawurlencode($imageMatch[1]))) . '"';
    }, $manualHtml);
    $linkHtml = '<p class="crumb"><a href="' . h(url(PATH_INDEX)) . '">' . h(t('G31', 'back_to_system')) . '</a></p>';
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
        preg_match_all(sprintf(PATTERN_HTML_ELEMENT, $tagName), $pageHtml, $blockMatches);
        foreach ($blockMatches[1] as $blockText) {
            $hashTextList[$tagName][] = "'sha256-" . base64_encode(hash('sha256', $blockText, true)) . "'";
        }
    }
    return "default-src 'none'; img-src 'self'; style-src " . ($hashTextList['style'] ? implode(' ', $hashTextList['style']) : "'none'")
        . '; script-src ' . ($hashTextList['script'] ? implode(' ', $hashTextList['script']) : "'none'")
        . "; form-action 'none'; frame-ancestors 'none'; base-uri 'none'";
}
