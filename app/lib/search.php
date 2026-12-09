<?php

declare(strict_types=1);

function search_reports(array $viewer, array $condition): array
{
    $searchResult = ['candidateCount' => 0, 'resultList' => []];
    $ownerUserId = $condition['ownerUserId'] ?? null;
    if ($ownerUserId !== null) {
        $whereSqlList = ['r.user_id = ?', 'r.period >= ?', 'r.period <= ?', 'r.deleted_at IS NULL'];
        $whereParams = [$ownerUserId, $condition['periodFrom'], $condition['periodTo']];
    } else {
        if (!$condition['departmentIdList']) {
            return $searchResult;
        }
        $departmentPlaceholders = implode(', ', array_fill(0, count($condition['departmentIdList']), '?'));
        $whereSqlList = [
            "(r.department_id IN ($departmentPlaceholders) OR u.department_id IN ($departmentPlaceholders))",
            'r.period >= ?', 'r.period <= ?',
            "r.status IN ('submitted', 'confirmed')",
            'r.deleted_at IS NULL',
        ];
        $whereParams = array_merge($condition['departmentIdList'], $condition['departmentIdList'], [$condition['periodFrom'], $condition['periodTo']]);
    }

    $candidateReportList = db_all(
        'SELECT r.*, u.display_name AS owner_name FROM report_records r JOIN users u ON u.id = r.user_id
          WHERE ' . implode(' AND ', $whereSqlList) . '
          ORDER BY r.period DESC, u.display_name, r.id',
        $whereParams
    );
    $searchResult['candidateCount'] = count($candidateReportList);
    $keywordText = trim($condition['keywordText']);
    $normalizedKeywordText = text_normalize($keywordText);
    $searchableFieldIdSet = array_flip(array_map('intval', array_column(
        db_all('SELECT id FROM report_fields WHERE is_searchable = 1'), 'id'
    )));

    foreach ($candidateReportList as $candidateReport) {
        if (!can_view_report($viewer, $candidateReport)) {
            continue;
        }
        $matchList = [];
        if ($keywordText !== '') {
            $matchList = search_keyword_matches($viewer, $candidateReport, $normalizedKeywordText, $searchableFieldIdSet);
            if (!$matchList) {
                continue;
            }
        }
        $searchResult['resultList'][] = [
            'reportId'    => (int) $candidateReport['id'],
            'ownerName'   => (string) $candidateReport['owner_name'],
            'periodLabel' => period_label((string) $candidateReport['period']),
            'statusLabel' => report_status_label((string) $candidateReport['status']),
            'matchList'   => $matchList,
        ];
        if (count($searchResult['resultList']) >= SEARCH_RESULT_LIMIT) {
            break;
        }
    }
    return $searchResult;
}

function search_keyword_matches(array $viewer, array $report, string $normalizedKeywordText, array $searchableFieldIdSet): array
{
    $reportId = (int) $report['id'];
    $fieldById = [];
    foreach (form_snapshot_fields($reportId) as $snapshotField) {
        $fieldById[(int) $snapshotField['id']] = $snapshotField;
    }
    $matchList = [];
    foreach (report_values($reportId) as $fieldId => $storedValue) {
        $field = $fieldById[(int) $fieldId] ?? null;
        if ($field === null || !isset($searchableFieldIdSet[(int) $fieldId]) || $storedValue['value'] === null || $storedValue['value'] === '') {
            continue;
        }
        $searchedText = (string) $storedValue['value'];
        $matchPosition = mb_strpos(text_normalize($searchedText), $normalizedKeywordText, 0, TEXT_ENCODING);
        if ($matchPosition === false) {
            continue;
        }
        $snippetStart = max(0, $matchPosition - SEARCH_SNIPPET_LEAD);
        $snippetText = ($snippetStart > 0 ? '…' : '') . mb_substr(str_replace("\n", ' ', $searchedText), $snippetStart, SEARCH_SNIPPET_LENGTH, TEXT_ENCODING)
            . (mb_strlen($searchedText, TEXT_ENCODING) > $snippetStart + SEARCH_SNIPPET_LENGTH ? '…' : '');
        $matchList[] = [
            'label'       => $field['label'],
            'snippetText' => $snippetText,
        ];
        if (count($matchList) >= SEARCH_MATCHES_PER_REPORT) {
            return $matchList;
        }
    }
    return $matchList;
}

function text_normalize(string $text): string
{
    if (function_exists('mb_convert_kana')) {
        $text = mb_convert_kana($text, 'asKV', TEXT_ENCODING);
    }
    return function_exists('mb_strtolower') ? mb_strtolower($text, TEXT_ENCODING) : strtolower($text);
}
