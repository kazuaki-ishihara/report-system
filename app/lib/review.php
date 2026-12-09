<?php

declare(strict_types=1);

function report_expected_reviewer_ids(array $report): array
{
    $expectedReviewerIdList = [];
    foreach (db_all('SELECT DISTINCT r.user_id FROM department_reviewers r JOIN users u ON u.id = r.user_id AND u.is_active = 1
                      WHERE r.user_id <> ?', [(int) $report['user_id']]) as $reviewerRow) {
        if (reviewer_can_see_report((int) $reviewerRow['user_id'], $report, false, false)) {
            $expectedReviewerIdList[] = (int) $reviewerRow['user_id'];
        }
    }
    return $expectedReviewerIdList;
}

function report_check_counts(array $report): array
{
    $expectedReviewerIdList = report_expected_reviewer_ids($report);
    $checkedCount = 0;
    if ($expectedReviewerIdList) {
        $checkedUserIdSet = array_fill_keys(array_map('intval', array_column(
            db_all('SELECT user_id FROM report_reviews WHERE report_id = ? AND checked_revision >= ?', [(int) $report['id'], (int) $report['revision']]),
            'user_id'
        )), true);
        foreach ($expectedReviewerIdList as $expectedReviewerId) {
            $checkedCount += isset($checkedUserIdSet[$expectedReviewerId]) ? 1 : 0;
        }
    }
    return ['checked' => $checkedCount, 'expected' => count($expectedReviewerIdList)];
}

function review_mark_checked(int $reportId, int $userId, int $revision, string $now): void
{
    db_exec(
        'INSERT INTO report_reviews (report_id, user_id, checked_revision, checked_at) VALUES (?, ?, ?, ?)
         ON CONFLICT(report_id, user_id) DO UPDATE SET checked_revision = excluded.checked_revision, checked_at = excluded.checked_at',
        [$reportId, $userId, $revision, $now]
    );
}

function review_next_unchecked_id(array $user, int $departmentId, string $period): ?int
{
    $userId = (int) $user['id'];
    foreach (db_all(
        "SELECT r.* FROM report_records r LEFT JOIN report_reviews v ON v.report_id = r.id AND v.user_id = ?
          WHERE r.department_id = ? AND r.period = ? AND r.status IN ('submitted', 'confirmed') AND r.deleted_at IS NULL
            AND r.user_id <> ? AND (v.report_id IS NULL OR v.checked_revision < r.revision)
          ORDER BY r.submitted_at, r.id",
        [$userId, $departmentId, $period, $userId]
    ) as $candidateReport) {
        if (can_view_report($user, $candidateReport)) {
            return (int) $candidateReport['id'];
        }
    }
    return null;
}
