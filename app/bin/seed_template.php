<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../bootstrap.php';

$fieldDefinitionList = [
    ['project', '案件', 'multi_text', 'normal', true, 1000, '参画している案件を書いてください。複数あるときは改行して書き分けてください。'],
    ['duties', '担当内容', 'multi_text', 'internal', true, 1000, ''],
    ['phase', '作業フェーズ', 'single_text', 'normal', true, 100, '要件定義、基本設計、製造、テスト、運用など'],
    ['progress', '進捗', 'multi_text', 'normal', true, 1000, '問題なく進んでいるか、遅れがあれば理由と今後の見込みを書いてください。'],
    ['continuation', '案件の継続見込み', 'multi_text', 'internal', true, 1000, '当分続くか、終わりの話があるか（終わる予定の月が分かれば書いてください）。'],
    ['staffing', '人員の動き', 'multi_text', 'internal', true, 1000, '増員、減員の話があれば書いてください。'],
    ['trouble_note', '問題・悩み事', 'multi_text', 'internal', false, 2000, '困っていることがあれば記入してください（なければ空欄のままで問題ありません）。'],
];

$insertedCodeList = tx(function () use ($fieldDefinitionList): array {
    $insertedCodeList = [];
    $sortOrder = 0;
    foreach ($fieldDefinitionList as [$code, $label, $fieldType, $confidentiality, $isCarryOver, $maxLength, $helpText]) {
        $sortOrder += 10;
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

echo '登録した項目: ' . ($insertedCodeList ? implode(', ', $insertedCodeList) : '（登録済み）') . "\n";
