<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];
deny_unless(can_manage_fields($user));

if (isset($_GET['preview'])) {
    render(VIEW_ADMIN_FIELD_PREVIEW, ['title' => t('G12', 'preview_title'), 'user' => $user, 'fields' => form_template_fields()]);
}

$id = isset($_GET['id']) ? input_id('id') : null;
$field = null;
if ($id !== null) {
    $field = db_one('SELECT * FROM report_fields WHERE id = ?', [$id]);
    if ($field === null) {
        error_page(HTTP_NOT_FOUND);
    }
}
$used = $field !== null && db_val('SELECT 1 FROM report_field_values WHERE field_id = ? LIMIT 1', [(int) $field['id']]) !== null;
$errors = [];

if (is_post()) {
    rk_begin(REQUEST_KEY_SCOPE_ADMIN_FIELD_SAVE, $uid);
    $label = post_str('label');
    $type = post_str('field_type');
    $conf = post_str('confidentiality');
    $help = post_str('help_text');
    $placeholder = post_str('placeholder');
    $flags = [];
    foreach (['carry_over', 'is_searchable'] as $flagName) {
        $flags[$flagName] = ($_POST[$flagName] ?? '') === '1' ? 1 : 0;
    }

    validate_text($label, t('G12', 'label'), FIELD_LABEL_MAX_LENGTH, true, $errors);
    validate_text($help, t('G12', 'help_text'), FIELD_HELP_MAX_LENGTH, false, $errors, true);
    validate_text($placeholder, t('G12', 'placeholder'), FIELD_PLACEHOLDER_MAX_LENGTH, false, $errors);
    if (!isset(FIELD_TYPES[$type])) {
        $errors[] = msg('error.field_type_invalid');
    }
    if (!isset(FIELD_CONF[$conf])) {
        $errors[] = msg('error.field_conf_invalid');
    }

    $newFieldCode = '';
    if ($field === null) {
        $code = post_str('code');
        if ($code === '') {
            $nextFieldNumber = (int) db_val('SELECT COALESCE(MAX(id), 0) + 1 FROM report_fields');
            do {
                $code = 'item_' . $nextFieldNumber++;
            } while (db_val('SELECT 1 FROM report_fields WHERE code = ?', [$code]) !== null);
        }
        $newFieldCode = $code;
        if (preg_match(PATTERN_FIELD_CODE, $code) !== 1) {
            $errors[] = msg('error.field_code_rule');
        } elseif (db_val('SELECT 1 FROM report_fields WHERE code = ?', [$code]) !== null) {
            $errors[] = msg('error.field_code_taken');
        }
    }

    if ($field !== null && $used && (string) $field['field_type'] !== $type && !($field['field_type'] === FIELD_TYPE_SINGLE_TEXT && $type === FIELD_TYPE_MULTI_TEXT)) {
        $errors[] = msg('error.field_type_locked');
    }

    $settings = [];
    $maxLengthText = post_str('max_length');
    if ($maxLengthText !== '') {
        if (preg_match(PATTERN_DIGITS, $maxLengthText) !== 1 || (int) $maxLengthText < FIELD_MAX_LENGTH_MIN || (int) $maxLengthText > FIELD_MAX_LENGTH_LIMIT) {
            $errors[] = msg('error.number_range', ['label' => t('G12', 'max_length'), 'min' => FIELD_MAX_LENGTH_MIN, 'max' => FIELD_MAX_LENGTH_LIMIT]);
        } else {
            $settings['max_length'] = (int) $maxLengthText;
        }
    }

    if (!$errors) {
        $settingsJson = json_encode($settings, JSON_UNESCAPED_UNICODE);
        $savedId = tx(function () use ($field, $label, $type, $conf, $help, $placeholder, $flags, $settingsJson, $newFieldCode): int {
            if ($field === null) {
                $sortOrder = field_next_sort_order();
                db_exec(
                    'INSERT INTO report_fields (code, label, field_type, confidentiality, sort_order, is_active, help_text, placeholder, settings_json, carry_over, is_searchable, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?)',
                    [$newFieldCode, $label, $type, $conf, $sortOrder, $help, $placeholder, $settingsJson,
                     $flags['carry_over'], $flags['is_searchable'], now(), now()]
                );
                return (int) db()->lastInsertId();
            }
            $fieldId = (int) $field['id'];
            db_exec(
                'UPDATE report_fields SET label = ?, field_type = ?, confidentiality = ?, help_text = ?, placeholder = ?,
                 settings_json = ?, carry_over = ?, is_searchable = ?, updated_at = ? WHERE id = ?',
                [$label, $type, $conf, $help, $placeholder, $settingsJson,
                 $flags['carry_over'], $flags['is_searchable'], now(), $fieldId]
            );
            if ($field['confidentiality'] !== $conf) {
                db_exec('UPDATE report_record_fields SET confidentiality = ? WHERE field_id = ?', [$conf, $fieldId]);
            }
            return $fieldId;
        });
        flash(FLASH_SUCCESS, msg('info.field_saved'));
        rk_done(PATH_ADMIN_FIELDS);
    }
    rk_cancel();
}

render(VIEW_ADMIN_FIELD_EDIT, [
    'title'          => $field === null ? t('G12', 'add_title') : t('G12', 'edit_title'),
    'user'           => $user,
    'field'          => $field,
    'used'           => $used,
    'errors'         => $errors,
    'post'           => is_post() ? $_POST : null,
    'settings'       => $field === null ? [] : (json_decode((string) $field['settings_json'], true) ?: []),
]);
