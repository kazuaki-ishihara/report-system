<?php

declare(strict_types=1);

function h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function display_datetime(?string $storedDateTimeText): string
{
    $storedDateTimeText = (string) $storedDateTimeText;
    if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/', $storedDateTimeText, $dateParts) !== 1) {
        return $storedDateTimeText;
    }
    return $dateParts[1] . '/' . $dateParts[2] . '/' . $dateParts[3] . (isset($dateParts[4]) ? ' ' . $dateParts[4] . ':' . $dateParts[5] : '');
}

function display_date(?string $storedDateTimeText): string
{
    return display_datetime(substr((string) $storedDateTimeText, 0, 10));
}

function h_lines(string $text): string
{
    return nl2br(h($text), false);
}

function h_phrases(string $text): string
{
    $lineHtmlList = [];
    foreach (preg_split('/\R/u', $text) ?: [] as $lineText) {
        $chunkHtmlList = [];
        foreach (preg_split('/ (?=\d)/u', $lineText) ?: [] as $chunkText) {
            $chunkHtmlList[] = h_phrases_chunk($chunkText);
        }
        $lineHtmlList[] = implode(' ', $chunkHtmlList);
    }
    return implode('<br>', $lineHtmlList);
}

function h_phrases_chunk(string $lineText): string
{
    $phraseList = preg_split('/(?<=[\x{3001}\x{3002}\x{301C}\x{FF1A}\x{FF09}\x{300D}\x{3092}])(?![\x{3001}\x{3002}\x{FF0C}\x{FF0E}\x{FF09}\x{300D}])|(?<=: )|(?=[\x{FF08}\x{300C}])/u', $lineText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $phraseHtmlList = [];
    foreach ($phraseList as $phraseText) {
        $trailingSpace = substr($phraseText, -1) === ' ' ? ' ' : '';
        $phraseHtmlList[] = '<span class="phrase">' . h(rtrim($phraseText, ' ')) . '</span>' . $trailingSpace;
    }
    return implode('<wbr>', $phraseHtmlList);
}

function json_script_html(string $elementId, array $data): string
{
    return '<script type="application/json" id="' . h($elementId) . '">'
        . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . '</script>';
}

function error_list_html(array $errorTextList, bool $isPhraseWrapped = false): string
{
    $html = '';
    foreach ($errorTextList as $errorText) {
        $html .= '<div class="flash flash-error" role="alert">' . ($isPhraseWrapped ? h_phrases((string) $errorText) : h_lines((string) $errorText)) . '</div>';
    }
    return $html;
}
