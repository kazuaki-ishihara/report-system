<?php

declare(strict_types=1);

// ====================================================================
// 月次報告の共通の処理
// ====================================================================

function period_shift(string $period, int $months): string
{
    $d = DateTime::createFromFormat('!Y-m', $period);
    $d->modify(($months >= 0 ? '+' : '') . $months . ' month');
    return $d->format('Y-m');
}

function period_label(string $period): string
{
    return (int) substr($period, 0, 4) . '年' . (int) substr($period, 5, 2) . '月';
}

/**
 * 報告の対象月（詳細設計書 G-03 §4.3）。
 * 既定は前月。課の締め日を過ぎていれば当月。
 */
function report_target_period(array $user, ?int $today = null): string
{
    $ts = $today ?? time();
    $current = date('Y-m', $ts);
    $previous = period_shift($current, -1);
    if ($user['department_id'] === null) {
        return $previous;
    }
    $closeDay = db_val('SELECT close_day FROM departments WHERE id = ?', [(int) $user['department_id']]);
    if ($closeDay === null) {
        return $previous;
    }
    $lastDay = (int) date('t', $ts);
    $close = min((int) $closeDay, $lastDay);
    return ((int) date('j', $ts) <= $close) ? $previous : $current;
}

/** 締め日の日付（表示用）。締め日がなければ null */
function report_close_date(array $user, string $period): ?string
{
    if ($user['department_id'] === null) {
        return null;
    }
    $closeDay = db_val('SELECT close_day FROM departments WHERE id = ?', [(int) $user['department_id']]);
    if ($closeDay === null) {
        return null;
    }
    // 対象月の翌月の締め日まで（前月分を月初に報告する運用）
    $next = period_shift($period, 1);
    $last = (int) date('t', strtotime($next . '-01'));
    return $next . '-' . str_pad((string) min((int) $closeDay, $last), 2, '0', STR_PAD_LEFT);
}

/** 作成・編集できる月か（当月と過去 3 か月） */
function report_period_editable(string $period): bool
{
    $current = date('Y-m');
    return $period <= $current && $period >= period_shift($current, -3);
}

/**
 * report_field_comments に「直した日時」の列が無ければ足す（本番で migrate.php を流さなくても、コメントを直せるように）
 */
function report_comment_ensure_edited_column(): void
{
    static $isChecked = false;
    if ($isChecked) {
        return;
    }
    $isChecked = true;
    // 直した日時（G-05 §6）と、コメントの型・欄・警告の印（K-083）。migrate.php の前でも動くよう、無ければ足す
    $existingColumnNameSet = [];
    foreach (db()->query('PRAGMA table_info(report_field_comments)')->fetchAll() as $columnInfo) {
        $existingColumnNameSet[$columnInfo['name']] = true;
    }
    foreach (['edited_at' => 'TEXT', 'comment_form' => "TEXT NOT NULL DEFAULT ''", 'parts_enc' => "TEXT NOT NULL DEFAULT ''", 'conduct_flag' => "TEXT NOT NULL DEFAULT ''"] as $columnName => $columnDefinition) {
        if (!isset($existingColumnNameSet[$columnName])) {
            db()->exec("ALTER TABLE report_field_comments ADD COLUMN {$columnName} {$columnDefinition}");
        }
    }
    db()->exec("CREATE TABLE IF NOT EXISTS report_comment_history (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        comment_id INTEGER NOT NULL REFERENCES report_field_comments(id),
        report_id INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
        old_enc TEXT NOT NULL DEFAULT '',
        edited_by INTEGER NOT NULL REFERENCES users(id),
        edited_at TEXT NOT NULL
    )");
}

// ---- コメントの型（K-083。2026-11-30） ----------------------------------
// 課長・確認者（上司）から部下へは「指摘・依頼／ヒアリング／確認・お礼」、報告を書いた本人の返信は「対応しました／質問があります／状況を説明します／相談があります」。
// 型の欄をすべて書けば送れる（ヒアリングの期限は任意）。本文は、型の名前と欄をつないだ 1 つの文にして持つ（一覧・検索・出力は今までどおり）。

/**
 * 「確認・お礼」で選べる文（自由に書く欄にすると、お礼の形で中身を包んですり抜けられるため、決まった文から選ぶだけにする。2026-11-30 指示）。
 * それ以上のことを伝えるときは「指摘・依頼」か「ヒアリング」で書く
 */
const REPORT_COMMENT_THANKS_PHRASES = ['確認しました。', 'ありがとうございます。', '了解しました。', '対応ありがとうございました。', '引き続きよろしくお願いします。'];

/**
 * 型の定義: 名前 => [表示名, 書く人（reviewer・owner・reflection_reviewer）, コメントの種類（comment_type）, 欄の一覧 [コード, 入力欄の名前, 本文の見出し, 必須, 最大文字数, 選べる文（あれば選ぶだけ）]]。
 * reflection_reviewer は業務の振り返り（G-29）の課長・課長代理の返事だけで使う（良かったところと次に期待することを返す。月次報告では使わない）
 */
const REPORT_COMMENT_FORMS = [
    'instruction' => ['指摘・依頼', 'reviewer', 'request', [
        ['fact', '事実（何が、どうなっていたか）', '事実', true, 500],
        ['reason', '理由（なぜそれが困るのか）', '理由', true, 500],
        ['request', '次にしてほしいこと', '次にしてほしいこと', true, 500],
    ]],
    'hearing' => ['ヒアリング', 'reviewer', 'confirm', [
        ['question', '聞きたいこと（具体的に）', '聞きたいこと', true, 500],
        ['purpose', '聞く目的', '聞く目的', true, 300],
        ['due', 'いつまでに答えてほしいか（任意）', 'いつまでに', false, 40],
    ]],
    'thanks' => ['確認・お礼', 'reviewer', 'note', [
        ['body', '確認・お礼（決まった文から選ぶ）', '', true, 100, REPORT_COMMENT_THANKS_PHRASES],
    ]],
    'done' => ['対応しました', 'owner', 'note', [
        ['what', '何を、どう直したか', '', true, 500],
    ]],
    'question' => ['質問があります', 'owner', 'note', [
        ['question', '分からないこと', '', true, 500],
    ]],
    'explain' => ['状況を説明します', 'owner', 'note', [
        ['situation', '状況', '状況', true, 500],
        ['plan', 'これからどうするか', 'これからどうするか', true, 500],
    ]],
    'consult' => ['相談があります', 'owner', 'note', [
        ['body', '相談したいこと', '', true, 1000],
    ]],
    'reflection_reply' => ['振り返りへの返事', 'reflection_reviewer', 'note', [
        ['good', '良かったところ（具体的に）', '良かったところ', true, 500],
        ['next', '次に期待すること', '次に期待すること', true, 500],
    ]],
];

/** その人が使う型の名前の一覧（reviewer か owner） */
function report_comment_forms_for(string $side): array
{
    return array_keys(array_filter(REPORT_COMMENT_FORMS, function (array $formDefinition) use ($side): bool {
        return $formDefinition[1] === $side;
    }));
}

/**
 * 送られた型の欄を読み、本文にまとめる。
 *
 * @return array{text: string, parts: array<string, string>, errors: string[]}
 */
function report_comment_compose(string $formName, array $postedPartByCode): array
{
    $formDefinition = REPORT_COMMENT_FORMS[$formName];
    $partByCode = [];
    $errorList = [];
    $lineList = ['【' . $formDefinition[0] . '】'];
    foreach ($formDefinition[3] as $partDefinition) {
        [$partCode, $partLabel, $headingText, $isRequired, $maxLength] = $partDefinition;
        $choiceList = $partDefinition[5] ?? null;
        $postedValue = $postedPartByCode[$partCode] ?? '';
        $partText = is_string($postedValue) ? trim(str_replace(["\r\n", "\r"], "\n", $postedValue)) : '';
        if ($choiceList !== null && $partText !== '' && !in_array($partText, $choiceList, true)) {
            $errorList[] = msg('「{label}」は、決まった文から選んでください。それ以上のことを伝えるときは、「指摘・依頼」か「ヒアリング」で書いてください', ['label' => $partLabel]);
        } elseif (!is_string($postedValue) || has_control_chars($partText, true)) {
            $errorList[] = msg('「{label}」に使えない文字があります', ['label' => $partLabel]);
        } elseif ($isRequired && $partText === '') {
            $errorList[] = msg('「{label}」を入れてください', ['label' => $partLabel]);
        } elseif (str_len($partText) > $maxLength) {
            $errorList[] = msg('「{label}」は {max} 文字までにしてください', ['label' => $partLabel, 'max' => $maxLength]);
        }
        $partByCode[$partCode] = $partText;
        if ($partText !== '') {
            $lineList[] = ($headingText === '' ? '' : $headingText . ': ') . $partText;
        }
    }
    return ['text' => implode("\n", $lineList), 'parts' => $partByCode, 'errors' => $errorList];
}

/** 型の欄の中身（直すときに欄へ戻す）。読めないときは空 */
function report_comment_parts(array $commentRow): array
{
    if ((string) ($commentRow['parts_enc'] ?? '') === '') {
        return [];
    }
    $decoded = json_decode((string) dec((string) $commentRow['parts_enc'], 'cmtparts:' . (int) $commentRow['report_id'] . ':' . (int) $commentRow['id']), true);
    return is_array($decoded) ? $decoded : [];
}

/**
 * 型を選ぶ欄と、型ごとの入力欄（G-05 §5。K-083）。JavaScript が選んだ型の欄だけを出し、ほかの欄は止める（送らない）。
 * JavaScript が無いときは全部の欄が出るが、サーバーは選んだ型の欄だけを読む。
 *
 * @param string $side reviewer（課長・確認者）か owner（報告を書いた本人）
 * @param string $selectedForm 選んでおく型（空なら最初の型）
 * @param array<string, string> $partByCode 欄に入れておく中身（直すとき・書き直すとき）
 * @param bool $isFormFixed 型を変えられないか（直すとき）
 */
function report_comment_form_fields_html(string $side, string $selectedForm, array $partByCode, string $idPrefix, bool $isFormFixed = false): string
{
    $formNameList = $isFormFixed && $selectedForm !== '' ? [$selectedForm] : report_comment_forms_for($side);
    $selectedForm = in_array($selectedForm, $formNameList, true) ? $selectedForm : $formNameList[0];
    $html = '<label for="' . h($idPrefix) . '_form">コメントの型</label>';
    $html .= '<select id="' . h($idPrefix) . '_form" name="comment_form" class="comment-form-select">';
    foreach ($formNameList as $formName) {
        $html .= '<option value="' . h($formName) . '"' . ($formName === $selectedForm ? ' selected' : '') . '>' . h(REPORT_COMMENT_FORMS[$formName][0]) . '</option>';
    }
    $html .= '</select>';
    foreach ($formNameList as $formName) {
        $html .= '<div class="comment-form-parts" data-comment-form="' . h($formName) . '">';
        foreach (REPORT_COMMENT_FORMS[$formName][3] as $partDefinition) {
            [$partCode, $partLabel, , , $maxLength] = $partDefinition;
            $inputId = $idPrefix . '_' . $formName . '_' . $partCode;
            $partValue = $formName === $selectedForm ? (string) ($partByCode[$partCode] ?? '') : '';
            $html .= '<label for="' . h($inputId) . '">' . h($partLabel) . '</label>';
            if (isset($partDefinition[5])) {
                // 決まった文から選ぶだけ（確認・お礼）
                $html .= '<select id="' . h($inputId) . '" name="parts[' . h($partCode) . ']">';
                foreach ($partDefinition[5] as $choiceText) {
                    $html .= '<option value="' . h($choiceText) . '"' . ($choiceText === $partValue ? ' selected' : '') . '>' . h($choiceText) . '</option>';
                }
                $html .= '</select>';
            } elseif ($maxLength <= 40) {
                $html .= '<input id="' . h($inputId) . '" name="parts[' . h($partCode) . ']" type="text" maxlength="' . (int) $maxLength . '" value="' . h($partValue) . '">';
            } else {
                $html .= '<textarea id="' . h($inputId) . '" name="parts[' . h($partCode) . ']" maxlength="' . (int) $maxLength . '" data-free-text="1">' . h($partValue) . '</textarea>';
            }
        }
        $html .= '</div>';
    }
    if ($side === 'reflection_reviewer') {
        // 業務の振り返りへの返事（G-29）: 月次報告の注意（報告の内容の確認に使う・客先名の注意）は出さない
        $html .= '<p class="note conduct-note">' . h_phrases(msg('良かったところと、次に期待することを、具体的に返してください。人を責める言葉は送れません。')) . '</p>';
        return $html;
    }
    $html .= '<p class="field-warning" hidden>客先名や個人名が含まれていませんか</p>';
    if ($side === 'reviewer') {
        $html .= '<p class="note conduct-note">' . h(conduct_input_note()) . '</p>';
    }
    return $html;
}

/** 直す前の文（新しい順）。保管期限で消したものは出さない */
function report_comment_history(int $reportId, int $commentId): array
{
    $historyList = [];
    foreach (db_all("SELECT * FROM report_comment_history WHERE report_id = ? AND comment_id = ? AND old_enc <> '' ORDER BY id DESC", [$reportId, $commentId]) as $historyRow) {
        $historyList[] = [
            'text' => (string) dec((string) $historyRow['old_enc'], 'cmthist:' . $reportId . ':' . $commentId . ':' . (int) $historyRow['id']),
            'edited_at' => (string) $historyRow['edited_at'],
        ];
    }
    return $historyList;
}

function report_find(int $id): ?array
{
    return db_one('SELECT * FROM report_records WHERE id = ?', [$id]);
}

function report_find_own(int $userId, string $period): ?array
{
    return db_one('SELECT * FROM report_records WHERE user_id = ? AND period = ? AND is_legacy = 0 AND deleted_at IS NULL', [$userId, $period]);
}

/** 報告の案件ブロック（並び順） */
function report_blocks(int $reportId): array
{
    return db_all(
        'SELECT rp.id, rp.project_id, rp.sort_order, p.code, p.alias, p.is_active
           FROM report_projects rp JOIN projects p ON p.id = rp.project_id
          WHERE rp.report_id = ? ORDER BY rp.sort_order, rp.id',
        [$reportId]
    );
}

/**
 * 報告の値を復号して返す: [report_project_id][field_id] => ['value' => string|null, 'warning' => bool]
 * 復号できない値は 'value' => null。
 */
function report_values(int $reportId): array
{
    $out = [];
    foreach (db_all('SELECT * FROM report_field_values WHERE report_id = ?', [$reportId]) as $v) {
        $rp = (int) $v['report_project_id'];
        $fid = (int) $v['field_id'];
        $val = (string) $v['value_text'];
        if ((int) $v['is_encrypted'] === 1) {
            $val = dec($val, form_aad($reportId, $fid, $rp));
        }
        $out[$rp][$fid] = ['value' => $val, 'warning' => (int) $v['has_warning'] === 1];
    }
    return $out;
}

/** 利用者が選べる案件（有効、かつ課の指定がないか同じ課） */
function selectable_projects(?int $deptId): array
{
    return db_all(
        'SELECT id, code, alias FROM projects WHERE is_active = 1 AND (department_id IS NULL OR department_id = ?) ORDER BY code = ? DESC, code',
        [$deptId ?? 0, NO_PROJECT_CODE]
    );
}

/**
 * 前月からの引き継ぎ（G-04 §4.3）。まだ報告がない月の入力画面の初期値を作る。
 * 返り値: ['from' => 報告ID|null, 'blocks' => [project_id...], 'values' => [project_id(0=全体)][field_id] => 値, 'notices' => [...]]
 */
function report_carry_over(int $userId, string $period, array $fields): array
{
    $prev = db_one(
        'SELECT * FROM report_records WHERE user_id = ? AND period < ? AND is_legacy = 0 AND deleted_at IS NULL ORDER BY period DESC LIMIT 1',
        [$userId, $period]
    );
    if ($prev === null) {
        return ['from' => null, 'blocks' => [], 'values' => [], 'notices' => []];
    }
    return report_copy_values((int) $prev['id'], $fields, true, msg('前月の案件 {code} は終了したため外しました'));
}

/**
 * 写す元にできる自分の報告（G-04 §4.4）。移行データ・削除済み・対象の月の報告は除く。新しい月から 12 件。
 *
 * @return array<int, array{id: int|string, period: string, status: string, projects: array<int, array{id: int|string, code: string, alias: string}>}>
 *         projects は、その報告の案件のうち今も有効なもの（1 案件だけ写すときの選択肢）
 */
function report_copy_sources(int $userId, string $period): array
{
    $sourceReportList = db_all(
        'SELECT id, period, status FROM report_records
          WHERE user_id = ? AND period <> ? AND is_legacy = 0 AND deleted_at IS NULL
          ORDER BY period DESC LIMIT 12',
        [$userId, $period]
    );
    foreach ($sourceReportList as $sourceIndex => $sourceReport) {
        $sourceReportList[$sourceIndex]['projects'] = db_all(
            'SELECT p.id, p.code, p.alias FROM report_projects rp JOIN projects p ON p.id = rp.project_id
              WHERE rp.report_id = ? AND p.is_active = 1 ORDER BY rp.sort_order, rp.id',
            [(int) $sourceReport['id']]
        );
    }
    return $sourceReportList;
}

/**
 * 報告の内容を、今の様式（$fields）の入力の初期値に写す。
 * $onlyCarry が true なら carry_over = 1 の項目だけ（前月からの引き継ぎ）、false ならすべての項目（過去の報告から写す）。
 * 無効になった案件は写さず、$endedProjectNotice（{code} に案件コードを入れる）を notices に入れる。
 */
function report_copy_values(int $sourceId, array $fields, bool $onlyCarry, string $endedProjectNotice): array
{
    $result = ['from' => $sourceId, 'blocks' => [], 'values' => [], 'notices' => []];
    $prevFields = [];
    foreach (form_snapshot_fields($sourceId) as $pf) {
        $prevFields[$pf['id']] = $pf;
    }
    $prevValues = report_values($sourceId);
    $rpToProject = [0 => 0];
    foreach (report_blocks($sourceId) as $b) {
        if ((int) $b['is_active'] !== 1) {
            $result['notices'][] = strtr($endedProjectNotice, ['{code}' => (string) $b['code']]);
            continue;
        }
        $rpToProject[(int) $b['id']] = (int) $b['project_id'];
        $result['blocks'][] = (int) $b['project_id'];
    }
    foreach ($fields as $f) {
        if (($onlyCarry && !$f['carry']) || $f['type'] === 'project' || !isset($prevFields[$f['id']])) {
            continue;
        }
        $pf = $prevFields[$f['id']];
        if ($pf['type'] !== $f['type'] && !($pf['type'] === 'single_text' && $f['type'] === 'multi_text')
            && !(in_array($pf['type'], ['select', 'radio'], true) && in_array($f['type'], ['select', 'radio'], true))) {
            continue;
        }
        foreach ($rpToProject as $rpId => $projectId) {
            if (($f['scope'] === 'report') !== ($rpId === 0)) {
                continue;
            }
            $v = $prevValues[$rpId][$f['id']]['value'] ?? '';
            if ($v === null || $v === '') {
                continue;
            }
            if (in_array($f['type'], ['select', 'radio'], true) && !in_array($v, form_option_codes($f), true)) {
                continue;
            }
            if ($f['type'] === 'multi_check') {
                $arr = json_decode($v, true);
                $arr = array_values(array_intersect(is_array($arr) ? $arr : [], form_option_codes($f)));
                if (!$arr) {
                    continue;
                }
                $v = json_encode($arr, JSON_UNESCAPED_UNICODE);
            }
            $result['values'][$projectId][$f['id']] = $v;
        }
    }
    return $result;
}

/**
 * 前月との比べ（G-04 §4.6・G-05 §4.2）。同じ人の、対象月より前でいちばん新しい報告（移行データ・削除済みを除く）と比べる。
 * 見る人がその報告を見られないとき（下書き・別の課など）は比べない。「限定」の項目は、見る人が限定を見られるときだけ。
 *
 * @param array $viewer       見る人（users の行）
 * @param int   $ownerUserId  報告を書く人
 * @param string $period      対象月（YYYY-MM）
 * @return array{
 *   previousReport: ?array,                               比べる報告（なければ null）
 *   previousPeriodLabel: string,                          「YYYY年M月」
 *   previousFieldById: array<int, array>,                 比べる報告の項目の定義（作成当時）
 *   previousValueByProjectId: array<int, array<int, string>>,  案件 ID（報告全体は 0）=> [項目 ID => 値]
 *   previousProjectCodeById: array<int, string>,          比べる報告の案件 ID => 案件コード
 *   canViewPreviousRestricted: bool,                      比べる報告の「限定」の値を見られるか
 *   isPreviousFreeTextPurged: bool                        比べる報告の自由記述が保管期限で消えているか
 * }
 */
function report_previous_comparison(array $viewer, int $ownerUserId, string $period): array
{
    $comparison = report_no_previous_comparison();
    $previousReport = db_one(
        'SELECT * FROM report_records WHERE user_id = ? AND period < ? AND is_legacy = 0 AND deleted_at IS NULL ORDER BY period DESC LIMIT 1',
        [$ownerUserId, $period]
    );
    if ($previousReport === null || !can_view_report($viewer, $previousReport)) {
        return $comparison;
    }
    $previousReportId = (int) $previousReport['id'];
    $comparison['previousReport'] = $previousReport;
    $comparison['previousPeriodLabel'] = period_label((string) $previousReport['period']);
    $comparison['canViewPreviousRestricted'] = can_view_restricted($viewer, $previousReport);
    $comparison['isPreviousFreeTextPurged'] = $previousReport['free_text_purged_at'] !== null;
    foreach (form_snapshot_fields($previousReportId) as $previousField) {
        $comparison['previousFieldById'][(int) $previousField['id']] = $previousField;
    }
    $projectIdByReportProjectId = [0 => 0];
    foreach (report_blocks($previousReportId) as $previousBlock) {
        $projectIdByReportProjectId[(int) $previousBlock['id']] = (int) $previousBlock['project_id'];
        $comparison['previousProjectCodeById'][(int) $previousBlock['project_id']] = (string) $previousBlock['code'];
        $comparison['previousValueByProjectId'][(int) $previousBlock['project_id']] = [];
    }
    $comparison['previousValueByProjectId'][0] = [];
    foreach (report_values($previousReportId) as $reportProjectId => $valueByFieldId) {
        if (!isset($projectIdByReportProjectId[$reportProjectId])) {
            continue;
        }
        foreach ($valueByFieldId as $fieldId => $storedValue) {
            $comparison['previousValueByProjectId'][$projectIdByReportProjectId[$reportProjectId]][(int) $fieldId] = (string) ($storedValue['value'] ?? '');
        }
    }
    return $comparison;
}

/** 比べないときの report_previous_comparison() の戻り値（移行データの報告など） */
function report_no_previous_comparison(): array
{
    return [
        'previousReport' => null, 'previousPeriodLabel' => '', 'previousFieldById' => [], 'previousValueByProjectId' => [],
        'previousProjectCodeById' => [], 'canViewPreviousRestricted' => false, 'isPreviousFreeTextPurged' => false,
    ];
}

/**
 * 前月の値の表示（「前月: …」の 1 行）。比べられない・同じ値なら空文字。
 *
 * @param array  $comparison   report_previous_comparison() の戻り値
 * @param array  $field        今の報告の項目の定義
 * @param int    $projectId    案件 ID（報告全体は 0）
 * @param string $currentValue 今の値
 * @return string HTML（エスケープ済み）
 */
function report_previous_value_html(array $comparison, array $field, int $projectId, string $currentValue): string
{
    if ($comparison['previousReport'] === null || !isset($comparison['previousValueByProjectId'][$projectId])) {
        return '';
    }
    $fieldId = (int) $field['id'];
    $previousField = $comparison['previousFieldById'][$fieldId] ?? null;
    if ($previousField === null) {
        return '';
    }
    if ($previousField['conf'] === 'restricted' && !$comparison['canViewPreviousRestricted']) {
        return '';
    }
    if ($comparison['isPreviousFreeTextPurged'] && form_is_free_text($previousField)) {
        return '';
    }
    $previousValue = $comparison['previousValueByProjectId'][$projectId][$fieldId] ?? '';
    if ($previousValue === $currentValue) {
        return '';
    }
    $previousDisplayHtml = $previousValue === '' ? '<span class="muted">' . h(msg('（空）')) . '</span>' : form_display_html($previousField, $previousValue);
    return '<div class="previous-value"><span class="tag tag-changed">' . h(msg('前月から変更')) . '</span> '
        . h(msg('{period}:', ['period' => $comparison['previousPeriodLabel']])) . ' ' . $previousDisplayHtml . '</div>';
}

/** G-04 の画面を出す（画面を開いたときと、入力エラーで戻すときに使う） */
function report_edit_render(array $user, string $period, ?array $report, array $fields, array $state, array $errors, array $notices = []): void
{
    $deptId = $report !== null ? ($report['department_id'] === null ? null : (int) $report['department_id']) : (int) $user['department_id'];
    $projects = [];
    foreach (selectable_projects($deptId) as $p) {
        $projects[(int) $p['id']] = $p;
    }
    // 報告にすでにある案件は、終了していても選べるようにする
    foreach ($state['blocks'] as $b) {
        $pid = (int) $b['project_id'];
        if ($pid > 0 && !isset($projects[$pid])) {
            $p = db_one('SELECT id, code, alias FROM projects WHERE id = ?', [$pid]);
            if ($p !== null) {
                $projects[$pid] = $p;
            }
        }
    }
    $isDraft = $report === null || $report['status'] === 'draft';
    render('report_edit', [
        'copySources' => $isDraft ? report_copy_sources((int) $user['id'], $period) : [],
        'previousComparison' => report_previous_comparison($user, (int) $user['id'], $period),
        'title'    => period_label($period) . 'の報告',
        'user'     => $user,
        'period'   => $period,
        'report'   => $report,
        'fields'   => $fields,
        'state'    => $state,
        'errors'   => $errors,
        'notices'  => $notices,
        'projects' => $projects,
        'words'    => warning_words(),
    ]);
}

function report_status_label(?string $status): string
{
    $map = ['draft' => '下書き', 'submitted' => '提出済み', 'confirmed' => '確認完了'];
    return $status === null ? '未作成' : ($map[$status] ?? $status);
}

/**
 * 報告の状態の札（状態ごとに色を分ける。APP-017）。未作成＝灰の点線、下書き＝青、提出済み＝緑、確認完了＝緑の塗り。
 */
function report_status_tag_html(?string $status): string
{
    $statusClassName = $status === null ? 'none' : (in_array($status, ['draft', 'submitted', 'confirmed'], true) ? $status : 'none');
    return '<span class="tag status-tag status-' . $statusClassName . '">' . h(report_status_label($status)) . '</span>';
}

/**
 * コメントの定型文（G-19）。課ごとに、並び順で返す。
 *
 * @return array<int, array{id: int|string, body: string, sort_order: int|string}>
 */
function comment_templates_of(int $departmentId): array
{
    return db_all('SELECT id, body, sort_order FROM comment_templates WHERE department_id = ? ORDER BY sort_order, id', [$departmentId]);
}

/**
 * 定型文の表の名前（範囲 'department' は課の定型文、'mine' は自分の定型文）。
 */
function comment_template_table_name(string $templateScope): string
{
    return $templateScope === 'department' ? 'comment_templates' : 'personal_comment_templates';
}

/**
 * 範囲ごとの定型文（課の定型文は課 ID、自分の定型文は利用者 ID で絞る）。並び順。
 *
 * @return array<int, array{id: int|string, body: string, sort_order: int|string}>
 */
function comment_template_rows(string $templateScope, int $ownerId): array
{
    if ($templateScope === 'department') {
        return comment_templates_of($ownerId);
    }
    return db_all('SELECT id, body, sort_order FROM personal_comment_templates WHERE user_id = ? ORDER BY sort_order, id', [$ownerId]);
}

/** 定型文を足す。戻り値は新しい ID */
function comment_template_insert(string $templateScope, int $ownerId, string $bodyText, int $sortOrder, int $operatorUserId): int
{
    if ($templateScope === 'department') {
        db_exec('INSERT INTO comment_templates (department_id, body, sort_order, updated_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$ownerId, $bodyText, $sortOrder, $operatorUserId, now(), now()]);
    } else {
        db_exec('INSERT INTO personal_comment_templates (user_id, body, sort_order, created_at, updated_at) VALUES (?, ?, ?, ?, ?)',
            [$ownerId, $bodyText, $sortOrder, now(), now()]);
    }
    return (int) db()->lastInsertId();
}

/**
 * 定型文を管理できる課（その課の課長＝is_final = 1 の確認者。有効な課だけ）。
 *
 * @return array<int, array> 課 ID => departments の行
 */
function comment_template_manageable_departments(array $user): array
{
    $departmentById = [];
    foreach (db_all(
        'SELECT d.* FROM departments d JOIN department_reviewers r ON r.department_id = d.id
          WHERE r.user_id = ? AND r.is_final = 1 AND d.is_active = 1 ORDER BY d.sort_order, d.id',
        [(int) $user['id']]
    ) as $departmentRow) {
        $departmentById[(int) $departmentRow['id']] = $departmentRow;
    }
    return $departmentById;
}
