<?php

declare(strict_types=1);

const FIELD_TYPES = [
    'single_text' => 'field_type.single_text',
    'multi_text'  => 'field_type.multi_text',
];

const FIELD_CONF = ['normal' => 'field_conf.normal', 'internal' => 'field_conf.internal'];

function form_row_to_def(array $r): array
{
    $settings = json_decode((string) $r['settings_json'], true);
    return [
        'id'          => (int) $r['id'],
        'code'        => (string) $r['code'],
        'label'       => (string) $r['label'],
        'type'        => (string) $r['field_type'],
        'conf'        => (string) $r['confidentiality'],
        'settings'    => is_array($settings) ? $settings : [],
        'help'        => (string) ($r['help_text'] ?? ''),
        'placeholder' => (string) ($r['placeholder'] ?? ''),
        'carry'       => (int) ($r['carry_over'] ?? 0) === 1,
        'sort'        => (int) $r['sort_order'],
        'active'      => (int) ($r['is_active'] ?? 1) === 1,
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
    foreach ($fields as $f) {
        db_exec(
            'INSERT OR REPLACE INTO report_record_fields (report_id, field_id, label, field_type, confidentiality, sort_order, settings_json)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$reportId, $f['id'], $f['label'], $f['type'], $f['conf'], $f['sort'], json_encode($f['settings'], JSON_UNESCAPED_UNICODE)]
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

function form_parse_value(array $f, $raw, array &$errors, string $key): string
{
    if (!is_string($raw)) {
        $errors[$key] = msg('error.value_invalid');
        return '';
    }
    $value = trim($raw);
    if ($value !== '' && preg_match('//u', $value) !== 1) {
        $errors[$key] = msg('error.value_invalid');
        return '';
    }
    if (!isset(FIELD_TYPES[$f['type']])) {
        $errors[$key] = msg('error.value_invalid');
        return $value;
    }
    $isMultiLine = $f['type'] === 'multi_text';
    if ($isMultiLine) {
        $value = normalize_newlines($value);
    }
    $maxLength = (int) ($f['settings']['max_length'] ?? ($isMultiLine ? 2000 : 200));
    $problem = text_problem($value, $maxLength, $isMultiLine);
    if ($problem === 'control') {
        $errors[$key] = $isMultiLine ? msg('error.value_bad_chars') : msg('error.value_newline_or_bad_chars');
    } elseif ($problem === 'too_long') {
        $errors[$key] = msg('error.value_too_long', ['max' => $maxLength, 'length' => str_len($value)]);
    }
    return $value;
}

function form_badges(array $f): string
{
    return $f['conf'] === 'internal' ? '<span class="badge badge-internal">' . h(t('G00', 'field_conf.internal')) . '</span>' : '';
}

function form_input_html(array $f, string $value, string $name, string $id, ?string $error = null): string
{
    $attributeHtml = ' id="' . h($id) . '" name="' . h($name) . '"';
    $placeholderHtml = $f['placeholder'] !== '' ? ' placeholder="' . h($f['placeholder']) . '"' : '';
    $html = '<div class="field" data-code="' . h($f['code']) . '">';
    $html .= '<label for="' . h($id) . '">' . form_badges($f) . '<span class="field-label-text">' . h($f['label']) . '</span></label>';
    if ($f['type'] === 'multi_text') {
        $html .= '<textarea' . $attributeHtml . $placeholderHtml . ' maxlength="' . (int) ($f['settings']['max_length'] ?? 2000) . '">' . h($value) . '</textarea>';
    } else {
        $html .= '<input type="text"' . $attributeHtml . $placeholderHtml . ' maxlength="' . (int) ($f['settings']['max_length'] ?? 200) . '" value="' . h($value) . '">';
    }
    if ($f['help'] !== '') {
        $html .= '<p class="note">' . nl2br(h($f['help'])) . '</p>';
    }
    if ($error !== null) {
        $html .= '<p class="field-error">' . h_lines($error) . '</p>';
    }
    return $html . '</div>';
}

function form_display_html(array $f, ?string $value): string
{
    if ($value === null) {
        return '<span class="muted">' . h(t('G00', 'value_hidden')) . '</span>';
    }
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
