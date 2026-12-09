<?php

declare(strict_types=1);

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, TEXT_ENCODING);
}

function display_datetime(?string $storedDateTimeText): string
{
    $storedDateTimeText = (string) $storedDateTimeText;
    if (preg_match(PATTERN_STORED_DATETIME, $storedDateTimeText, $dateParts) !== 1) {
        return $storedDateTimeText;
    }
    return $dateParts[1] . '/' . $dateParts[2] . '/' . $dateParts[3] . (isset($dateParts[4]) ? ' ' . $dateParts[4] . ':' . $dateParts[5] : '');
}

function display_date(?string $storedDateTimeText): string
{
    return display_datetime(substr((string) $storedDateTimeText, 0, DATE_TEXT_LENGTH));
}

function h_lines(string $text): string
{
    return nl2br(h($text), false);
}

function h_phrases(string $text): string
{
    $lineHtmlList = [];
    foreach (preg_split(PATTERN_LINE_BREAK, $text) ?: [] as $lineText) {
        $chunkHtmlList = [];
        foreach (preg_split(PATTERN_SPACE_BEFORE_DIGIT, $lineText) ?: [] as $chunkText) {
            $chunkHtmlList[] = h_phrases_chunk($chunkText);
        }
        $lineHtmlList[] = implode(' ', $chunkHtmlList);
    }
    return implode('<br>', $lineHtmlList);
}

function h_phrases_chunk(string $lineText): string
{
    $phraseList = preg_split(PATTERN_PHRASE_BREAK, $lineText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $phraseHtmlList = [];
    foreach ($phraseList as $phraseText) {
        $trailingSpace = substr($phraseText, -1) === TEXT_SPACE ? TEXT_SPACE : '';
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
