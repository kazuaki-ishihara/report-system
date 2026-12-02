<?php

declare(strict_types=1);

// ====================================================================
// G-29 業務の振り返り（単価改定申請書の材料。詳細設計書 G29_tanka.md。dev_ono_check8_3_tanka だけの試作）
// - 本人が書くのは、様式（app/templates/tanka_request.xlsx）の「2．アピールポイント」の 3 つの欄だけ。「1．」（単価など）はシステムで持たない。
// - 一般職の画面には「単価」「申請書」を出さない（画面の名前は「業務の振り返り」。URL も /reflection/）。使い道は、単価に触れずに本当のことを書く
//   （課長が、業務の説明（社内の評価・お客様への業務の説明の資料）に使うことがある）。
// - 様式の Excel（単価改定申請書）は課長だけが受け取る。「2．」に振り返りの文、技術者名に本人の名前を入れ、単価などは空欄（課長が Excel で書き入れる）。
// - 課長・課長代理が返事（コメント）をしていない振り返りは、ホームに件数を出す（出したのに返事がない、を防ぐ）。
// - 欄ごとに「入力する／しない」「必須」を項目マスタで変えられる。項目は足せる（数の種類は無い。金額の欄を作らせない）。
// - 見られる人は目標管理と同じ（本人・その課の課長・その課の課長代理（一般・主任の分））。下書きは本人だけ。管理者・補佐は見られない。
// - 中身は暗号化する（振り返りは tanka_sheets:<ID>、コメントは tanka_sheet_comments:<振り返り ID>）。
// ====================================================================

/** 項目の種類 => 表示名 */
const TANKA_FIELD_TYPES = ['text' => '1 行の文', 'textarea' => '複数行の文', 'month' => '年月', 'date' => '日付'];   // 数は無い（金額の欄を作らせない）

/**
 * 様式の欄（初期の項目。共通）。コード => [表示名, 種類, 様式の位置, 必須, 前回から写せる, 例, 説明, 長さの上限, 並び順]。
 * 様式の欄は消せず、種類と様式の位置は変えられない（G-29 §4.2）
 */
const TANKA_TEMPLATE_FIELDS = [
    'appeal_skill'        => ['① 技術力・業務対応力', 'textarea', 'A11', 1, 0, '例：〇〇言語を用い、設計から製造・テストまで一貫して対応可能。', '', 400, 10],
    'appeal_contribution' => ['② 業務への貢献・実績', 'textarea', 'A13', 1, 0, '例：担当業務を主体的に推進し、品質維持・向上や安定した運営に貢献。', '', 400, 20],
    'appeal_future'       => ['③ 今後期待できる役割・付加価値', 'textarea', 'A15', 1, 0, '例：業務知識を活かし、対応範囲の拡大や後任者のフォローが期待できる。', '', 400, 30],
];
/** 足した項目を xlsx に入れる行（様式の下。見出しの行と、1 項目 1 行） */
const TANKA_EXTRA_HEADING_ROW = 22;
/** 文の欄の長さの上限の既定（足した項目） */
const TANKA_DEFAULT_MAX_LENGTH = 400;
/** 足せる項目の数（課ごと・共通それぞれ） */
const TANKA_FIELD_MAX_COUNT = 30;
/** 状態の表示名 */
const TANKA_STATUS_LABELS = ['draft' => '下書き', 'submitted' => '提出済み'];
/** 更新の履歴の操作の表示名 */
const TANKA_HISTORY_LABELS = ['create' => '作成', 'save' => '保存', 'submit' => '提出', 'comment' => 'コメント', 'reply' => '返信', 'download' => '課長が資料に使った'];

/** 表があるか（migrate.php の前の古い DB では false） */
function tanka_is_supported(): bool
{
    static $isSupported = null;
    if ($isSupported === null) {
        $isSupported = db_val("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'tanka_sheets'") !== null;
    }
    return $isSupported;
}

/** 様式の欄を項目マスタに入れる（無いものだけ。schema_ensure() から呼ぶ）。様式の欄でなくなったもの（「1．」の欄）は消す */
function tanka_seed_template_fields(PDO $pdo): void
{
    $insertStatement = $pdo->prepare(
        'INSERT OR IGNORE INTO tanka_fields (department_id, code, label, field_type, template_cell, is_input, is_required, is_carry, placeholder, help_text, max_length, sort_order, is_active, created_at, updated_at)
         VALUES (NULL, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, 1, ?, ?)'
    );
    foreach (TANKA_TEMPLATE_FIELDS as $fieldCode => [$label, $fieldType, $templateCell, $isRequired, $isCarry, $placeholder, $helpText, $maxLength, $sortOrder]) {
        $insertStatement->execute([$fieldCode, $label, $fieldType, $templateCell, $isRequired, $isCarry, $placeholder, $helpText, $maxLength, $sortOrder, now(), now()]);
    }
    $pdo->exec("DELETE FROM tanka_fields WHERE department_id IS NULL AND template_cell <> '' AND code NOT IN ('" . implode("', '", array_keys(TANKA_TEMPLATE_FIELDS)) . "')");
}

// ---- 項目マスタ -----------------------------------------------------------

/**
 * その課の申請書の項目（共通項目のあとに課別項目）。$onlyActive なら有効なものだけ
 *
 * @return array<int, array<string, mixed>>
 */
function tanka_fields_for(?int $departmentId, bool $onlyActive = true): array
{
    return db_all(
        'SELECT * FROM tanka_fields WHERE (department_id IS NULL OR department_id = ?)' . ($onlyActive ? ' AND is_active = 1' : '') . '
          ORDER BY department_id IS NOT NULL, sort_order, id',
        [$departmentId ?? 0]
    );
}

/** 項目マスタの 1 つの区分（共通なら null、課なら課 ID）の項目（無効も含む） */
function tanka_fields_of_scope(?int $departmentId): array
{
    return $departmentId === null
        ? db_all('SELECT * FROM tanka_fields WHERE department_id IS NULL ORDER BY sort_order, id')
        : db_all('SELECT * FROM tanka_fields WHERE department_id = ? ORDER BY sort_order, id', [$departmentId]);
}

/** その区分の項目マスタを変えられるか（共通は管理者、課別は課長・項目管理者・管理者。G-29 §4.1） */
function tanka_can_manage_fields(array $user, ?int $departmentId): bool
{
    return $departmentId === null ? can_manage_system($user) : can_manage_fields_of($user, $departmentId);
}

/** 項目マスタを開ける区分（共通と、変えられる課）。区分 => 表示名 */
function tanka_manageable_scopes(array $user): array
{
    $scopeLabelByKey = [];
    if (can_manage_system($user)) {
        $scopeLabelByKey['common'] = '共通';
    }
    foreach (db_all('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY sort_order, id') as $departmentRow) {
        if (can_manage_fields_of($user, (int) $departmentRow['id'])) {
            $scopeLabelByKey[(string) $departmentRow['id']] = (string) $departmentRow['name'];
        }
    }
    return $scopeLabelByKey;
}

/**
 * 項目の設定を送られた値から読み、確かめる。[設定, 誤りの文の一覧]
 *
 * @return array{0: array<string, mixed>, 1: string[]}
 */
function tanka_read_field_post(?array $existingField): array
{
    $errorTextList = [];
    $isTemplateField = $existingField !== null && (string) $existingField['template_cell'] !== '';
    $fieldSetting = [
        'label'       => trim(post_str('label')),
        'field_type'  => $isTemplateField ? (string) $existingField['field_type'] : post_str('field_type'),
        'is_input'    => post_str('is_input') === '1' ? 1 : 0,
        'is_required' => post_str('is_required') === '1' ? 1 : 0,
        'is_carry'    => post_str('is_carry') === '1' ? 1 : 0,
        'placeholder' => trim(post_str('placeholder')),
        'help_text'   => trim(post_str('help_text')),
        'max_length'  => 0,
    ];
    validate_text($fieldSetting['label'], msg('表示名'), 60, true, $errorTextList);
    validate_text($fieldSetting['placeholder'], msg('例'), 100, false, $errorTextList);
    validate_text($fieldSetting['help_text'], msg('説明'), 200, false, $errorTextList);
    if (!isset(TANKA_FIELD_TYPES[$fieldSetting['field_type']])) {
        $errorTextList[] = msg('種類を選んでください');
    }
    if (in_array($fieldSetting['field_type'], ['text', 'textarea'], true)) {
        $maxLengthText = post_str('max_length');
        if (preg_match('/\A\d{1,4}\z/', $maxLengthText) !== 1 || (int) $maxLengthText < 1 || (int) $maxLengthText > 2000) {
            $errorTextList[] = msg('長さの上限は 1〜2000 の数で入れてください');
        } else {
            $fieldSetting['max_length'] = (int) $maxLengthText;
        }
    }
    if ($fieldSetting['is_required'] === 1 && $fieldSetting['is_input'] === 0) {
        $errorTextList[] = msg('入力しない項目は、必須にできません');
    }
    return [$fieldSetting, $errorTextList];
}

/** 項目を足す。足した項目の ID */
function tanka_add_field(?int $departmentId, array $fieldSetting): int
{
    $nextSortOrder = (int) db_val('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM tanka_fields WHERE ' . ($departmentId === null ? 'department_id IS NULL' : 'department_id = ?'), $departmentId === null ? [] : [$departmentId]);
    db_exec(
        'INSERT INTO tanka_fields (department_id, code, label, field_type, template_cell, is_input, is_required, is_carry, placeholder, help_text, max_length, sort_order, is_active, created_at, updated_at)
         VALUES (?, ?, ?, ?, \'\', ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)',
        [$departmentId, 'f' . bin2hex(random_bytes(4)), $fieldSetting['label'], $fieldSetting['field_type'], $fieldSetting['is_input'], $fieldSetting['is_required'],
         $fieldSetting['is_carry'], $fieldSetting['placeholder'], $fieldSetting['help_text'], $fieldSetting['max_length'], $nextSortOrder, now(), now()]
    );
    return (int) db()->lastInsertId();
}

/** 項目の設定を変える（様式の欄は種類を変えない） */
function tanka_update_field(int $fieldId, array $fieldSetting): void
{
    db_exec(
        'UPDATE tanka_fields SET label = ?, field_type = ?, is_input = ?, is_required = ?, is_carry = ?, placeholder = ?, help_text = ?, max_length = ?, updated_at = ? WHERE id = ?',
        [$fieldSetting['label'], $fieldSetting['field_type'], $fieldSetting['is_input'], $fieldSetting['is_required'], $fieldSetting['is_carry'],
         $fieldSetting['placeholder'], $fieldSetting['help_text'], $fieldSetting['max_length'], now(), $fieldId]
    );
}

/** 並び順を 1 つ上・下の項目と入れ替える（同じ区分の中）。入れ替えたら true */
function tanka_move_field(array $field, string $direction): bool
{
    $scopeSql = $field['department_id'] === null ? 'department_id IS NULL' : 'department_id = ' . (int) $field['department_id'];
    $neighborField = $direction === 'up'
        ? db_one("SELECT * FROM tanka_fields WHERE {$scopeSql} AND (sort_order < ? OR (sort_order = ? AND id < ?)) ORDER BY sort_order DESC, id DESC LIMIT 1", [(int) $field['sort_order'], (int) $field['sort_order'], (int) $field['id']])
        : db_one("SELECT * FROM tanka_fields WHERE {$scopeSql} AND (sort_order > ? OR (sort_order = ? AND id > ?)) ORDER BY sort_order, id LIMIT 1", [(int) $field['sort_order'], (int) $field['sort_order'], (int) $field['id']]);
    if ($neighborField === null) {
        return false;
    }
    tx(function () use ($field, $neighborField): void {
        $fieldSortOrder = (int) $field['sort_order'];
        $neighborSortOrder = (int) $neighborField['sort_order'];
        if ($fieldSortOrder === $neighborSortOrder) {
            $neighborSortOrder = $fieldSortOrder + ((int) $neighborField['id'] > (int) $field['id'] ? 1 : -1);
        }
        db_exec('UPDATE tanka_fields SET sort_order = ?, updated_at = ? WHERE id = ?', [$neighborSortOrder, now(), (int) $field['id']]);
        db_exec('UPDATE tanka_fields SET sort_order = ?, updated_at = ? WHERE id = ?', [$fieldSortOrder, now(), (int) $neighborField['id']]);
    });
    return true;
}

// ---- 申請書 -----------------------------------------------------------------

/**
 * 申請書を読む（無ければ null）
 *
 * @return array{id: int, user_id: int, department_id: ?int, status: string, submitted_at: ?string, created_at: string, updated_at: string, data: array<string, string>, unreadable: bool}|null
 */
function tanka_sheet(int $sheetId): ?array
{
    $sheetRow = db_one('SELECT * FROM tanka_sheets WHERE id = ?', [$sheetId]);
    if ($sheetRow === null) {
        return null;
    }
    $plainText = dec((string) $sheetRow['data_enc'], 'tanka_sheets:' . (int) $sheetRow['id']);
    $decodedData = $plainText === null ? null : json_decode($plainText, true);
    $valueByCode = [];
    foreach (is_array($decodedData) ? $decodedData : [] as $fieldCode => $fieldValue) {
        if (is_string($fieldCode) && is_string($fieldValue)) {
            $valueByCode[$fieldCode] = $fieldValue;
        }
    }
    return [
        'id'            => (int) $sheetRow['id'],
        'user_id'       => (int) $sheetRow['user_id'],
        'department_id' => $sheetRow['department_id'] === null ? null : (int) $sheetRow['department_id'],
        'status'        => (string) $sheetRow['status'],
        'submitted_at'  => $sheetRow['submitted_at'] === null ? null : (string) $sheetRow['submitted_at'],
        'created_at'    => (string) $sheetRow['created_at'],
        'updated_at'    => (string) $sheetRow['updated_at'],
        'data'          => $valueByCode,
        'unreadable'    => !is_array($decodedData),
    ];
}

/**
 * 見る人の立場: owner（本人）・boss（課長）・deputy（課長代理）・null（見られない）。
 * 決まりは目標管理と同じ（goal_viewer_role()）。下書きは本人だけ（G-29 §2）
 */
function tanka_viewer_role(array $viewer, array $sheet): ?string
{
    if ((int) $viewer['id'] === $sheet['user_id']) {
        return 'owner';
    }
    if ($sheet['status'] !== 'submitted') {
        return null;
    }
    $viewerRole = goal_viewer_role($viewer, $sheet['user_id']);
    return in_array($viewerRole, ['boss', 'deputy'], true) ? $viewerRole : null;
}


/** 本人のいちばん新しい提出済みの申請書（前回。$excludeSheetId は除く） */
function tanka_previous_sheet(int $ownerUserId, ?int $excludeSheetId): ?array
{
    $previousSheetId = db_val(
        "SELECT id FROM tanka_sheets WHERE user_id = ? AND status = 'submitted' AND id <> ? ORDER BY submitted_at DESC, id DESC LIMIT 1",
        [$ownerUserId, $excludeSheetId ?? 0]
    );
    return $previousSheetId === null ? null : tanka_sheet((int) $previousSheetId);
}

/** 送られた値を、入力する項目について今の中身に入れる。入力しない項目の値は消す（G-29 §4.2） */
function tanka_apply_post(array $fieldList): array
{
    $postedValueByCode = isset($_POST['f']) && is_array($_POST['f']) ? $_POST['f'] : [];
    $appliedData = [];
    foreach ($fieldList as $field) {
        $fieldCode = (string) $field['code'];
        if ((int) $field['is_input'] !== 1) {
            continue;   // 入力しない項目は持たない（前に入れた値も消す）
        }
        $postedValue = $postedValueByCode[$fieldCode] ?? '';
        $fieldValue = is_string($postedValue) ? trim(str_replace(["\r\n", "\r"], "\n", $postedValue)) : "\0";   // 文字でない値は確かめで断る
        $appliedData[$fieldCode] = $fieldValue;
    }
    return $appliedData;
}

/** 年月（YYYY-MM）か */
function tanka_is_month(string $valueText): bool
{
    return preg_match('/\A(\d{4})-(\d{2})\z/', $valueText, $partList) === 1 && (int) $partList[2] >= 1 && (int) $partList[2] <= 12;
}

/** 日付（YYYY-MM-DD）か */
function tanka_is_date(string $valueText): bool
{
    return preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $valueText, $partList) === 1 && checkdate((int) $partList[2], (int) $partList[3], (int) $partList[1]);
}

/**
 * 中身を確かめる（誤りの文の一覧）。必須は提出のときだけ見る
 *
 * @return string[]
 */
function tanka_validate(array $fieldList, array $sheetData, bool $isSubmit): array
{
    $errorTextList = [];
    foreach ($fieldList as $field) {
        if ((int) $field['is_input'] !== 1) {
            continue;
        }
        $fieldLabel = (string) $field['label'];
        $fieldValue = $sheetData[(string) $field['code']] ?? '';
        if ($fieldValue === "\0") {
            $errorTextList[] = msg('「{label}」の値が正しくありません', ['label' => $fieldLabel]);
            continue;
        }
        if ($fieldValue === '') {
            if ($isSubmit && (int) $field['is_required'] === 1) {
                $errorTextList[] = msg('「{label}」を入れてください', ['label' => $fieldLabel]);
            }
            continue;
        }
        switch ($field['field_type']) {
            case 'month':
                if (!tanka_is_month($fieldValue)) {
                    $errorTextList[] = msg('「{label}」は年月を選んでください', ['label' => $fieldLabel]);
                }
                break;
            case 'date':
                if (!tanka_is_date($fieldValue)) {
                    $errorTextList[] = msg('「{label}」は日付を選んでください', ['label' => $fieldLabel]);
                }
                break;
            default:
                validate_text($fieldValue, msg('「{label}」', ['label' => $fieldLabel]), max(1, (int) $field['max_length']), false, $errorTextList, $field['field_type'] === 'textarea');
        }
    }
    return array_values(array_unique($errorTextList));
}

/** 申請書を保存する（新しく作るときは $sheetId = null）。保存した申請書の ID */
function tanka_save(?int $sheetId, array $owner, array $sheetData, bool $isSubmit, int $actorUserId): int
{
    return (int) tx(function () use ($sheetId, $owner, $sheetData, $isSubmit, $actorUserId): int {
        $isNewSheet = $sheetId === null;
        if ($isNewSheet) {
            db_exec("INSERT INTO tanka_sheets (user_id, department_id, status, data_enc, created_at, updated_at) VALUES (?, ?, 'draft', '', ?, ?)",
                [(int) $owner['id'], empty($owner['department_id']) ? null : (int) $owner['department_id'], now(), now()]);
            $sheetId = (int) db()->lastInsertId();
            tanka_add_history($sheetId, $actorUserId, 'create');
        }
        db_exec('UPDATE tanka_sheets SET data_enc = ?, updated_at = ? WHERE id = ?',
            [enc((string) json_encode($sheetData, JSON_UNESCAPED_UNICODE), 'tanka_sheets:' . $sheetId), now(), $sheetId]);
        if ($isSubmit) {
            db_exec("UPDATE tanka_sheets SET status = 'submitted', submitted_at = COALESCE(submitted_at, ?) WHERE id = ?", [now(), $sheetId]);
        }
        if (!$isNewSheet || $isSubmit) {
            tanka_add_history($sheetId, $actorUserId, $isSubmit ? 'submit' : 'save');
        }
        return $sheetId;
    });
}

/** 下書きを消す（本人だけ。提出済みは消さない）。消したら true */
function tanka_delete_draft(array $sheet): bool
{
    if ($sheet['status'] !== 'draft') {
        return false;
    }
    tx(function () use ($sheet): void {
        db_exec('DELETE FROM tanka_sheet_history WHERE sheet_id = ?', [$sheet['id']]);
        db_exec('DELETE FROM tanka_sheets WHERE id = ?', [$sheet['id']]);
    });
    return true;
}

/** 更新の履歴（だれが・いつ・何をしたか。中身は入れない） */
function tanka_add_history(int $sheetId, int $actorUserId, string $historyAction): void
{
    db_exec('INSERT INTO tanka_sheet_history (sheet_id, user_id, action, created_at) VALUES (?, ?, ?, ?)', [$sheetId, $actorUserId, $historyAction, now()]);
}

/** 更新の履歴（新しい順） */
function tanka_history(int $sheetId): array
{
    return db_all('SELECT h.action, h.created_at, u.display_name FROM tanka_sheet_history h JOIN users u ON u.id = h.user_id WHERE h.sheet_id = ? ORDER BY h.id DESC', [$sheetId]);
}

/**
 * 本人の申請書の一覧（新しい順）
 *
 * @return array<int, array<string, mixed>>
 */
function tanka_my_sheets(int $ownerUserId): array
{
    return array_map(function (array $sheetRow) use ($ownerUserId): array {
        return $sheetRow + ['has_reply' => tanka_has_reply((int) $sheetRow['id'], $ownerUserId)];
    }, db_all('SELECT id, status, submitted_at, created_at, updated_at FROM tanka_sheets WHERE user_id = ? ORDER BY created_at DESC, id DESC', [$ownerUserId]));
}

/**
 * 課長・課長代理として見られる申請書（提出済み。課ごと）
 *
 * @return array<int, array{department_name: string, sheets: array<int, array<string, mixed>>}>
 */
function tanka_member_sheets(array $viewer): array
{
    $departmentIdList = array_map('intval', array_column(db_all('SELECT department_id FROM department_reviewers WHERE user_id = ? AND is_final = 1', [(int) $viewer['id']]), 'department_id'));
    if ((string) ($viewer['role_title'] ?? '') === '課長代理' && !empty($viewer['department_id'])) {
        $departmentIdList[] = (int) $viewer['department_id'];
    }
    $overviewList = [];
    foreach (array_unique($departmentIdList) as $departmentId) {
        $sheetList = [];
        foreach (db_all("SELECT s.id, s.user_id, s.status, s.submitted_at, s.updated_at, u.display_name FROM tanka_sheets s JOIN users u ON u.id = s.user_id
                          WHERE u.department_id = ? AND u.is_active = 1 AND s.status = 'submitted' AND s.user_id <> ? ORDER BY s.submitted_at DESC, s.id DESC",
                         [$departmentId, (int) $viewer['id']]) as $sheetRow) {
            if (tanka_viewer_role($viewer, ['user_id' => (int) $sheetRow['user_id'], 'status' => (string) $sheetRow['status']]) !== null) {
                $sheetList[] = $sheetRow + ['has_reply' => tanka_has_reply((int) $sheetRow['id'], (int) $sheetRow['user_id'])];
            }
        }
        $overviewList[] = ['department_name' => (string) db_val('SELECT name FROM departments WHERE id = ?', [$departmentId]), 'sheets' => $sheetList];
    }
    return $overviewList;
}

// ---- コメント（月次報告と同じ型。困った書き込みを止める。直さない・消さない） ----

/**
 * コメントと返信（古い順。返信は親の下に並べる）
 *
 * @return array<int, array{id: int, user_id: int, user_name: string, body: string, created_at: string, replies: array<int, array<string, mixed>>}>
 */
function tanka_comments(int $sheetId): array
{
    $commentById = [];
    $topCommentIdList = [];
    foreach (db_all('SELECT c.id, c.user_id, c.parent_id, c.body_enc, c.created_at, u.display_name FROM tanka_sheet_comments c JOIN users u ON u.id = c.user_id WHERE c.sheet_id = ? ORDER BY c.id', [$sheetId]) as $commentRow) {
        $commentItem = [
            'id' => (int) $commentRow['id'], 'user_id' => (int) $commentRow['user_id'], 'user_name' => (string) $commentRow['display_name'],
            'body' => dec((string) $commentRow['body_enc'], 'tanka_sheet_comments:' . $sheetId) ?? msg('（この内容は表示できません）'),
            'created_at' => (string) $commentRow['created_at'], 'replies' => [],
        ];
        if ($commentRow['parent_id'] === null) {
            $commentById[$commentItem['id']] = $commentItem;
            $topCommentIdList[] = $commentItem['id'];
        } else {
            $commentById[(int) $commentRow['parent_id']]['replies'][] = $commentItem;
        }
    }
    return array_map(function (int $commentId) use ($commentById): array { return $commentById[$commentId]; }, $topCommentIdList);
}

/**
 * 送られた型の欄からコメントの文を作り、困った書き込みを見分ける。[文, 誤りの文の一覧]。
 * 本人は上司へ（返信の型）、課長・課長代理は部下へ（振り返りへの返事の型: 良かったところ・次に期待すること）。評価の場に近いので、評価・処遇の言い回しは見ない（目標管理と同じ）
 *
 * @return array{0: string, 1: string[]}
 */
function tanka_compose_comment(bool $isOwnerSide): array
{
    $errorTextList = [];
    $formName = post_str('comment_form');
    if (!in_array($formName, report_comment_forms_for($isOwnerSide ? 'owner' : 'reflection_reviewer'), true)) {
        error_page(400);
    }
    $postedPartByCode = $_POST['parts'] ?? [];
    if (!is_array($postedPartByCode)) {
        error_page(400);
    }
    $composed = report_comment_compose($formName, $postedPartByCode);
    $errorTextList = $composed['errors'];
    if (!$errorTextList) {
        $conductResult = conduct_check_all(array_values($composed['parts']), $isOwnerSide ? CONDUCT_UP : CONDUCT_DOWN, false);
        if ($conductResult['verdict'] !== 'ok') {
            conduct_count('tanka_comment', (string) $conductResult['category'], 'block');
            $errorTextList = conduct_explanation((string) $conductResult['category'], $isOwnerSide ? CONDUCT_UP : CONDUCT_DOWN);
        }
    }
    return [$composed['text'], $errorTextList];
}

// ---- 様式の xlsx（app/templates/tanka_request.xlsx に値を入れて渡す） ----------------

/** 値を画面・様式の書き方にする（年月は「YYYY年M月」、日付は「YYYY年M月D日」） */
function tanka_display_value(array $field, string $fieldValue): string
{
    if ($fieldValue !== '' && $field['field_type'] === 'month') {
        return (int) substr($fieldValue, 0, 4) . '年' . (int) substr($fieldValue, 5, 2) . '月';
    }
    if ($fieldValue !== '' && $field['field_type'] === 'date') {
        return (int) substr($fieldValue, 0, 4) . '年' . (int) substr($fieldValue, 5, 2) . '月' . (int) substr($fieldValue, 8, 2) . '日';
    }
    return $fieldValue;
}

/** シートの最後に行を足す（追加の項目は、様式の最後の行（20 行目）より下の TANKA_EXTRA_HEADING_ROW から入れるので、いつも最後に足す） */
function tanka_xlsx_append_row(DOMDocument $sheetDocument, DOMXPath $sheetXPath, int $rowNumber): void
{
    $rowElement = $sheetDocument->createElementNS('http://schemas.openxmlformats.org/spreadsheetml/2006/main', 'row');
    $rowElement->setAttribute('r', (string) $rowNumber);
    $sheetXPath->query('//m:sheetData')->item(0)->appendChild($rowElement);
}

/** 様式の Excel（単価改定申請書）を受け取れるか。課長だけ（単価の閲覧権限は課長まで。本人・課長代理には出さない） */
function tanka_can_download(array $viewer, array $sheet): bool
{
    return tanka_viewer_role($viewer, $sheet) === 'boss';
}

/**
 * 振り返りを様式（app/templates/tanka_request.xlsx）に入れて返す。「2．」の欄と足した項目に値、技術者名（B5）に本人の名前を入れる。
 * 「1．」の単価などは空欄（課長が Excel で書き入れる）。入力しない項目は空欄
 */
function tanka_xlsx(array $sheet, array $fieldList, string $ownerName): string
{
    $entryByName = zip_read_entries((string) file_get_contents(APP_DIR . '/templates/tanka_request.xlsx'));
    $sheetPath = 'xl/worksheets/sheet1.xml';
    $sheetDocument = new DOMDocument();
    $sheetDocument->preserveWhiteSpace = true;
    if (!isset($entryByName[$sheetPath]) || !$sheetDocument->loadXML($entryByName[$sheetPath])) {
        throw new RuntimeException('xlsx: template sheet broken');
    }
    $sheetXPath = new DOMXPath($sheetDocument);
    $sheetXPath->registerNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $extraRowNumber = TANKA_EXTRA_HEADING_ROW;
    $mergeReferenceList = [];
    goal_xlsx_set_cell($sheetDocument, $sheetXPath, 'B5', $ownerName);
    foreach ($fieldList as $field) {
        $fieldValue = (int) $field['is_input'] === 1 ? tanka_display_value($field, (string) ($sheet['data'][(string) $field['code']] ?? '')) : '';
        if ((string) $field['template_cell'] !== '') {
            goal_xlsx_set_cell($sheetDocument, $sheetXPath, (string) $field['template_cell'], $fieldValue);
            continue;
        }
        if ($extraRowNumber === TANKA_EXTRA_HEADING_ROW) {
            tanka_xlsx_append_row($sheetDocument, $sheetXPath, $extraRowNumber);
            goal_xlsx_set_cell($sheetDocument, $sheetXPath, 'A' . $extraRowNumber, '4．追加の項目');
            $extraRowNumber++;
        }
        tanka_xlsx_append_row($sheetDocument, $sheetXPath, $extraRowNumber);
        goal_xlsx_set_cell($sheetDocument, $sheetXPath, 'A' . $extraRowNumber, (string) $field['label']);
        goal_xlsx_set_cell($sheetDocument, $sheetXPath, 'B' . $extraRowNumber, $fieldValue);
        $mergeReferenceList[] = 'B' . $extraRowNumber . ':D' . $extraRowNumber;
        $extraRowNumber++;
    }
    $sheetXml = (string) $sheetDocument->saveXML();
    if ($mergeReferenceList) {
        // 追加の項目の値は B〜D 列をつなぐ。印刷の範囲も追加の項目の最後の行まで広げる
        $mergeXml = implode('', array_map(function (string $mergeReference): string { return '<mergeCell ref="' . $mergeReference . '"/>'; }, $mergeReferenceList));
        $sheetXml = (string) preg_replace_callback('/<mergeCells count="(\d+)">/', function (array $matchParts) use ($mergeReferenceList): string {
            return '<mergeCells count="' . ((int) $matchParts[1] + count($mergeReferenceList)) . '">';
        }, $sheetXml, 1);
        $sheetXml = str_replace('</mergeCells>', $mergeXml . '</mergeCells>', $sheetXml);
        $entryByName['xl/workbook.xml'] = (string) preg_replace('/(Print_Area"[^>]*>[^<]*\$[A-Z]+\$)\d+(<)/', '${1}' . ($extraRowNumber - 1) . '$2', $entryByName['xl/workbook.xml']);
    }
    $entryByName[$sheetPath] = $sheetXml;
    return zip_store($entryByName);
}

/** ダウンロードのファイル名（例: 単価改定申請書_20261202_A一般1.xlsx。受け取るのは課長だけ） */
function tanka_xlsx_file_name(array $sheet, string $ownerName): string
{
    $safeName = (string) preg_replace('/[\\\\\/:*?"<>|\s]+/u', '', $ownerName);
    return '単価改定申請書_' . str_replace('-', '', substr((string) ($sheet['submitted_at'] ?? $sheet['created_at']), 0, 10)) . '_' . ($safeName !== '' ? $safeName : 'sheet') . '.xlsx';
}

// ---- 返事（出したのに返事がない、を防ぐ） ------------------------------------------

/** 課長・課長代理（本人以外）が、コメントか返信をしたか */
function tanka_has_reply(int $sheetId, int $ownerUserId): bool
{
    return db_val('SELECT 1 FROM tanka_sheet_comments WHERE sheet_id = ? AND user_id <> ? LIMIT 1', [$sheetId, $ownerUserId]) !== null;
}

/** 課長・課長代理として見られる、提出済みで、まだだれも返事をしていない振り返りの数（ホームに出す） */
function tanka_awaiting_reply_count(array $viewer): int
{
    if (!tanka_is_supported()) {
        return 0;
    }
    $awaitingCount = 0;
    foreach (tanka_member_sheets($viewer) as $departmentOverview) {
        foreach ($departmentOverview['sheets'] as $memberSheet) {
            $awaitingCount += $memberSheet['has_reply'] ? 0 : 1;
        }
    }
    return $awaitingCount;
}
