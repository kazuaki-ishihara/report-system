<?php

declare(strict_types=1);

function form_row_to_def(array $definitionRow): array
{
    $settings = json_decode((string) $definitionRow['settings_json'], true);
    return [
        'id'          => (int) $definitionRow['id'],
        'code'        => (string) $definitionRow['code'],
        'label'       => (string) $definitionRow['label'],
        'type'        => (string) $definitionRow['field_type'],
        'conf'        => (string) $definitionRow['confidentiality'],
        'settings'    => is_array($settings) ? $settings : [],
        'help'        => (string) ($definitionRow['help_text'] ?? ''),
        'placeholder' => (string) ($definitionRow['placeholder'] ?? ''),
        'carry'       => (int) ($definitionRow['carry_over'] ?? 0) === 1,
        'sort'        => (int) $definitionRow['sort_order'],
        'active'      => (int) ($definitionRow['is_active'] ?? 1) === 1,
    ];
}

function form_template_fields(): array
{
    $fieldDefinitionList = [];
    foreach (db_all('SELECT * FROM report_fields WHERE is_active = 1 ORDER BY sort_order, id') as $fieldRow) {
        $fieldDefinitionList[] = form_row_to_def($fieldRow);
    }
    return $fieldDefinitionList;
}

function form_snapshot_fields(int $reportId): array
{
    $fieldDefinitionList = [];
    foreach (db_all(
        'SELECT s.field_id AS id, f.code, s.label, s.field_type, s.confidentiality, s.sort_order,
                s.settings_json, f.help_text, f.placeholder, f.carry_over
           FROM report_record_fields s JOIN report_fields f ON f.id = s.field_id
          WHERE s.report_id = ?
          ORDER BY s.sort_order, s.field_id',
        [$reportId]
    ) as $fieldRow) {
        $fieldDefinitionList[] = form_row_to_def($fieldRow);
    }
    return $fieldDefinitionList;
}

function form_write_snapshot(int $reportId, array $fields): void
{
    foreach ($fields as $field) {
        db_exec(
            'INSERT OR REPLACE INTO report_record_fields (report_id, field_id, label, field_type, confidentiality, sort_order, settings_json)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$reportId, $field['id'], $field['label'], $field['type'], $field['conf'], $field['sort'], json_encode($field['settings'], JSON_UNESCAPED_UNICODE)]
        );
    }
}

function form_field_is_used(int $fieldId): bool
{
    foreach (['report_field_values', 'report_record_fields', 'report_value_history', 'report_field_comments'] as $referencingTableName) {
        if (db_val('SELECT 1 FROM ' . $referencingTableName . ' WHERE field_id = ? LIMIT 1', [$fieldId]) !== null) {
            return true;
        }
    }
    return false;
}

function form_parse_value(array $field, $raw, array &$errors, string $key): string
{
    if (!is_string($raw)) {
        $errors[$key] = msg('error.value_invalid');
        return '';
    }
    $value = trim($raw);
    if ($value !== '' && preg_match(PATTERN_UTF8, $value) !== 1) {
        $errors[$key] = msg('error.value_invalid');
        return '';
    }
    $isMultiLine = $field['type'] === FIELD_TYPE_MULTI_TEXT;
    if ($isMultiLine) {
        $value = normalize_newlines($value);
    }
    $maxLength = (int) ($field['settings']['max_length'] ?? ($isMultiLine ? FIELD_MULTI_TEXT_DEFAULT_MAX_LENGTH : FIELD_SINGLE_TEXT_DEFAULT_MAX_LENGTH));
    $problem = text_problem($value, $maxLength, $isMultiLine);
    if ($problem === TEXT_PROBLEM_CONTROL) {
        $errors[$key] = $isMultiLine ? msg('error.value_bad_chars') : msg('error.value_newline_or_bad_chars');
    } elseif ($problem === TEXT_PROBLEM_TOO_LONG) {
        $errors[$key] = msg('error.value_too_long', ['max' => $maxLength, 'length' => str_len($value)]);
    }
    return $value;
}

function form_badges(array $field): string
{
    return $field['conf'] === FIELD_CONF_INTERNAL ? '<span class="badge badge-internal">' . h(t('G00', 'field_conf.internal')) . '</span>' : '';
}

function form_input_html(array $field, string $value, string $name, string $id, ?string $error = null): string
{
    $attributeHtml = ' id="' . h($id) . '" name="' . h($name) . '"';
    $placeholderHtml = $field['placeholder'] !== '' ? ' placeholder="' . h($field['placeholder']) . '"' : '';
    $html = '<div class="field" data-code="' . h($field['code']) . '">';
    $html .= '<label for="' . h($id) . '">' . form_badges($field) . '<span class="field-label-text">' . h($field['label']) . '</span></label>';
    if ($field['type'] === FIELD_TYPE_MULTI_TEXT) {
        $html .= '<textarea' . $attributeHtml . $placeholderHtml . ' maxlength="' . (int) ($field['settings']['max_length'] ?? FIELD_MULTI_TEXT_DEFAULT_MAX_LENGTH) . '">' . h($value) . '</textarea>';
    } else {
        $html .= '<input type="text"' . $attributeHtml . $placeholderHtml . ' maxlength="' . (int) ($field['settings']['max_length'] ?? FIELD_SINGLE_TEXT_DEFAULT_MAX_LENGTH) . '" value="' . h($value) . '">';
    }
    if ($field['help'] !== '') {
        $html .= '<p class="note">' . nl2br(h($field['help'])) . '</p>';
    }
    if ($error !== null) {
        $html .= '<p class="field-error">' . h_lines($error) . '</p>';
    }
    return $html . '</div>';
}

function form_display_html(string $value): string
{
    if ($value === '') {
        return '<span class="muted">—</span>';
    }
    return nl2br(h($value));
}

function field_next_sort_order(): int
{
    return order_next(db_val('SELECT MAX(sort_order) FROM report_fields'));
}

function field_move(int $fieldId, string $direction): void
{
    order_move(array_column(db_all('SELECT id FROM report_fields ORDER BY sort_order, id'), 'id'), $fieldId, $direction, function (int $orderedId, int $sortOrder): void {
        db_exec('UPDATE report_fields SET sort_order = ?, updated_at = ? WHERE id = ?', [$sortOrder, now(), $orderedId]);
    });
}

function field_seed_defaults(): array
{
    $insertedCodeList = [];
    $sortOrder = 0;
    foreach (array_slice(file(SEED_FIELDS_FILE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), 1) as $seedLine) {
        [$code, $label, $fieldType, $confidentiality, $carryOverFlag, $maxLength, $helpText] = explode("\t", rtrim($seedLine, "\r")) + array_fill(0, SEED_FIELD_COLUMN_COUNT, '');
        $sortOrder += SORT_ORDER_STEP;
        if (db_val('SELECT 1 FROM report_fields WHERE code = ?', [$code]) !== null) {
            continue;
        }
        db_exec(
            'INSERT INTO report_fields (code, label, field_type, confidentiality, sort_order, is_active, help_text, settings_json, carry_over, is_searchable, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?, 1, ?, ?)',
            [$code, $label, $fieldType, $confidentiality, $sortOrder, $helpText, json_encode(['max_length' => (int) $maxLength], JSON_UNESCAPED_UNICODE),
             $carryOverFlag === '1' ? 1 : 0, now(), now()]
        );
        $insertedCodeList[] = $code;
    }
    return $insertedCodeList;
}
