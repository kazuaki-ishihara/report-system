<?php

declare(strict_types=1);

const TEXT_MASTER_FILES = [
    'screens'      => 'screens.tsv',
    'screen_items' => 'screen_items.tsv',
    'messages'     => 'messages.tsv',
];

function text_master_unescape(string $cell): string
{
    return strtr($cell, ['\\n' => "\n", '\\t' => "\t", '\\\\' => '\\']);
}

function text_master_file_rows(string $masterName): array
{
    $path = APP_DIR . '/resources/' . TEXT_MASTER_FILES[$masterName];
    if (!is_file($path)) {
        return [];
    }
    $rowList = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES) as $lineIndex => $line) {
        $line = rtrim($line, "\r");
        if ($lineIndex === 0 || $line === '') {
            continue;
        }
        $rowList[] = array_map('text_master_unescape', explode("\t", $line));
    }
    return $rowList;
}

function text_master_from_files(): array
{
    static $fileMaster = null;
    if ($fileMaster !== null) {
        return $fileMaster;
    }
    $fileMaster = ['messages' => [], 'items' => []];
    foreach (text_master_file_rows('messages') as [$messageId, $messageText]) {
        $fileMaster['messages'][$messageId] = $messageText;
    }
    foreach (text_master_file_rows('screen_items') as [$screenId, $itemId, $itemText]) {
        $fileMaster['items'][$screenId . '.' . $itemId] = $itemText;
    }
    return $fileMaster;
}

function text_master_from_db(): array
{
    static $dbMaster = null;
    if ($dbMaster !== null) {
        return $dbMaster;
    }
    $dbMaster = ['messages' => [], 'items' => []];
    try {
        $pdo = db();
        foreach ($pdo->query('SELECT message_id, message_text FROM messages')->fetchAll(PDO::FETCH_NUM) as [$messageId, $messageText]) {
            $dbMaster['messages'][$messageId] = $messageText;
        }
        foreach ($pdo->query('SELECT screen_id, item_id, item_text FROM screen_items')->fetchAll(PDO::FETCH_NUM) as [$screenId, $itemId, $itemText]) {
            $dbMaster['items'][$screenId . '.' . $itemId] = $itemText;
        }
    } catch (Throwable $exception) {
        $dbMaster = ['messages' => [], 'items' => []];
    }
    return $dbMaster;
}

function text_master_lookup(string $kind, string $key): ?string
{
    $dbMaster = text_master_from_db();
    if (isset($dbMaster[$kind][$key])) {
        return $dbMaster[$kind][$key];
    }
    return text_master_from_files()[$kind][$key] ?? null;
}

function text_fill(string $text, array $placeholderValues): string
{
    if (!$placeholderValues) {
        return $text;
    }
    $replacementByPlaceholder = [];
    foreach ($placeholderValues as $placeholderName => $value) {
        $replacementByPlaceholder['{' . $placeholderName . '}'] = (string) $value;
    }
    return strtr($text, $replacementByPlaceholder);
}

function msg(string $messageId, array $placeholderValues = []): string
{
    $messageText = text_master_lookup('messages', $messageId);
    if ($messageText === null) {
        app_log('WARNUNG Meldung fehlt: ' . $messageId);
        return $messageId;
    }
    return text_fill($messageText, $placeholderValues);
}

function t(string $screenId, string $itemId, array $placeholderValues = []): string
{
    $itemText = text_master_lookup('items', $screenId . '.' . $itemId);
    if ($itemText === null) {
        app_log('WARNUNG Bildschirmtext fehlt: ' . $screenId . '.' . $itemId);
        return $itemId;
    }
    return text_fill($itemText, $placeholderValues);
}

function t_prefixed(string $screenId, string $itemIdPrefix): array
{
    $keyPrefix = $screenId . '.' . $itemIdPrefix;
    $textById = [];
    foreach ([text_master_from_files()['items'], text_master_from_db()['items']] as $itemTextByKey) {
        foreach ($itemTextByKey as $itemKey => $itemText) {
            if (strncmp($itemKey, $keyPrefix, strlen($keyPrefix)) === 0) {
                $textById[substr($itemKey, strlen($keyPrefix))] = $itemText;
            }
        }
    }
    return $textById;
}
