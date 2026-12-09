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
    $phraseList = preg_split('/(?<=[、。〜：）」を])(?![、。，．）」])|(?<=: )|(?=[（「])/u', $lineText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $phraseHtmlList = [];
    foreach ($phraseList as $phraseText) {
        $trailingSpace = substr($phraseText, -1) === ' ' ? ' ' : '';
        $phraseHtmlList[] = '<span class="phrase">' . h(rtrim($phraseText, ' ')) . '</span>' . $trailingSpace;
    }
    return implode('<wbr>', $phraseHtmlList);
}

function error_list_html(array $errorTextList, bool $isPhraseWrapped = false): string
{
    $html = '';
    foreach ($errorTextList as $errorText) {
        $html .= '<div class="flash flash-error" role="alert">' . ($isPhraseWrapped ? h_phrases((string) $errorText) : h_lines((string) $errorText)) . '</div>';
    }
    return $html;
}
