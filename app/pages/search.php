<?php

declare(strict_types=1);

$user = page_start();
$reviewableDepartmentById = reviewable_departments($user);
$searchScope = get_str('scope');
if (!$reviewableDepartmentById || $searchScope !== SEARCH_SCOPE_DEPARTMENT) {
    $searchScope = $reviewableDepartmentById && $searchScope === '' ? SEARCH_SCOPE_DEPARTMENT : SEARCH_SCOPE_MINE;
}
$isOwnReportsOnly = $searchScope === SEARCH_SCOPE_MINE;

$defaultPeriodTo = report_target_period($user);
$periodFrom = get_str('from', report_oldest_kept_period());
$periodTo = get_str('to', $defaultPeriodTo);
$keywordText = trim(get_str('q'));
$isSearchRequested = isset($_GET['search']);

$errorTextList = [];
if (!is_valid_period($periodFrom) || !is_valid_period($periodTo)) {
    error_page(HTTP_BAD_REQUEST);
}
if (!report_period_in_range($periodFrom) || !report_period_in_range($periodTo)) {
    $errorTextList[] = msg('error.period_out_of_range');
} elseif ($periodFrom > $periodTo) {
    $errorTextList[] = msg('error.search_period_order');
}
validate_text($keywordText, t('G20', 'keyword'), SEARCH_KEYWORD_MAX_LENGTH, false, $errorTextList);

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

render(VIEW_SEARCH, [
    'title'                    => t('G20', 'title'),
    'user'                     => $user,
    'reviewableDepartmentById' => $reviewableDepartmentById,
    'searchScope'              => $searchScope,
    'periodFrom'               => $periodFrom,
    'periodTo'                 => $periodTo,
    'keywordText'              => $keywordText,
    'errorTextList'            => $errorTextList,
    'searchResult'             => $searchResult,
]);
