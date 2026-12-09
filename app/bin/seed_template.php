<?php

declare(strict_types=1);

require_once __DIR__ . '/../constants.php';

if (PHP_SAPI !== SAPI_CLI) {
    http_response_code(HTTP_NOT_FOUND);
    exit;
}
require __DIR__ . '/../bootstrap.php';

$fieldDefinitionList = [];
foreach (array_slice(file(SEED_FIELDS_FILE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), 1) as $seedLine) {
    [$code, $label, $fieldType, $confidentiality, $carryOverFlag, $maxLength, $helpText] = explode("\t", rtrim($seedLine, "\r")) + array_fill(0, SEED_FIELD_COLUMN_COUNT, '');
    $fieldDefinitionList[] = [$code, $label, $fieldType, $confidentiality, $carryOverFlag === '1', (int) $maxLength, $helpText];
}

$insertedCodeList = tx(function () use ($fieldDefinitionList): array {
    $insertedCodeList = [];
    $sortOrder = 0;
    foreach ($fieldDefinitionList as [$code, $label, $fieldType, $confidentiality, $isCarryOver, $maxLength, $helpText]) {
        $sortOrder += SORT_ORDER_STEP;
        if (db_val('SELECT 1 FROM report_fields WHERE code = ?', [$code]) !== null) {
            continue;
        }
        db_exec(
            'INSERT INTO report_fields (code, label, field_type, confidentiality, sort_order, is_active, help_text, settings_json, carry_over, is_searchable, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?, 1, ?, ?)',
            [$code, $label, $fieldType, $confidentiality, $sortOrder, $helpText, json_encode(['max_length' => $maxLength], JSON_UNESCAPED_UNICODE),
             $isCarryOver ? 1 : 0, now(), now()]
        );
        $insertedCodeList[] = $code;
    }
    return $insertedCodeList;
});

echo ($insertedCodeList ? msg('cli.fields_inserted', ['codes' => implode(', ', $insertedCodeList)]) : msg('cli.fields_already_inserted')) . "\n";
