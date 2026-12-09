<?php

declare(strict_types=1);

$user = page_start();
$uid = (int) $user['id'];
$page = isset($_GET['page']) ? input_id('page') : 1;
$per = REPORT_MINE_PAGE_SIZE;

$rows = db_all(
    "SELECT r.id, r.user_id, r.department_id, r.period, r.status, r.revision, r.unchanged,
            (SELECT COUNT(*) FROM report_field_comments c WHERE c.report_id = r.id AND c.parent_id IS NULL AND c.thread_status = 'open' AND c.deleted_at IS NULL) AS open_count
       FROM report_records r
      WHERE r.user_id = ? AND r.deleted_at IS NULL
      ORDER BY r.period DESC, r.id DESC
      LIMIT ? OFFSET ?",
    [$uid, $per + 1, ($page - 1) * $per]
);
$hasMore = count($rows) > $per;
$rows = array_slice($rows, 0, $per);
foreach ($rows as $rowIndex => $reportRow) {
    $checkCounts = report_check_counts($reportRow);
    $rows[$rowIndex]['checked'] = $checkCounts['checked'];
    $rows[$rowIndex]['reviewers'] = $checkCounts['expected'];
}

render(VIEW_REPORT_MINE, ['title' => t('G06', 'title'), 'user' => $user, 'rows' => $rows, 'page' => $page, 'hasMore' => $hasMore]);
