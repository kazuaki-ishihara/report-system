<?php

declare(strict_types=1);

$user = page_start();
$reviewableDepartmentById = reviewable_departments($user);
$searchScope = get_str('scope');
if (!$reviewableDepartmentById || $searchScope !== 'department') {
    $searchScope = $reviewableDepartmentById && $searchScope === '' ? 'department' : 'mine';
}
$isOwnReportsOnly = $searchScope === 'mine';

$defaultPeriodTo = report_target_period($user);
$periodFrom = get_str('from', report_oldest_kept_period());
$periodTo = get_str('to', $defaultPeriodTo);
$keywordText = trim(get_str('q'));
$isSearchRequested = isset($_GET['search']);

$errorTextList = [];
if (!is_valid_period($periodFrom) || !is_valid_period($periodTo)) {
    error_page(400);
}
if (!report_period_in_range($periodFrom) || !report_period_in_range($periodTo)) {
    $errorTextList[] = msg('対象月は、当月と過去 3 か月から選んでください。');
} elseif ($periodFrom > $periodTo) {
    $errorTextList[] = msg('対象月の始めは、終わりと同じ月かそれより前にしてください');
}
if (str_len($keywordText) > 50 || has_control_chars($keywordText)) {
    $errorTextList[] = msg('キーワードは 50 文字以内にしてください');
}

$searchDepartmentIdList = array_map('intval', array_keys($reviewableDepartmentById));

$searchResult = null;
if ($isSearchRequested && !$errorTextList) {
    $searchResult = search_reports($user, [
        'departmentIdList' => $searchDepartmentIdList,
        'periodFrom'       => $periodFrom,
        'periodTo'         => $periodTo,
        'keywordText'      => $keywordText,
        'ownerUserId'      => $isOwnReportsOnly ? (int) $user['id'] : null,
    ]);
}

render('search', [
    'title'                    => '検索',
    'user'                     => $user,
    'reviewableDepartmentById' => $reviewableDepartmentById,
    'searchScope'              => $searchScope,
    'periodFrom'               => $periodFrom,
    'periodTo'                 => $periodTo,
    'keywordText'              => $keywordText,
    'errorTextList'            => $errorTextList,
    'searchResult'             => $searchResult,
]);
