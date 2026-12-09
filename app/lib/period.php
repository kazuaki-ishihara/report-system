<?php

declare(strict_types=1);

function period_shift(string $period, int $months): string
{
    $periodDate = DateTime::createFromFormat(FORMAT_PERIOD_PARSE, $period);
    $periodDate->modify(($months >= 0 ? '+' : '') . $months . ' month');
    return $periodDate->format(FORMAT_PERIOD);
}

function period_label(string $period): string
{
    return t('G00', 'period_label', ['year' => (int) substr($period, PERIOD_YEAR_OFFSET, PERIOD_YEAR_LENGTH), 'month' => (int) substr($period, PERIOD_MONTH_OFFSET, TWO_DIGIT_LENGTH)]);
}

function report_target_period(array $user, ?int $today = null): string
{
    $timestamp = $today ?? time();
    $current = date(FORMAT_PERIOD, $timestamp);
    $previous = period_shift($current, -1);
    if ($user['department_id'] === null) {
        return $previous;
    }
    $closeDay = department_close_day((int) $user['department_id']);
    if ($closeDay === null) {
        return $previous;
    }
    $lastDay = (int) date(FORMAT_DAYS_IN_MONTH, $timestamp);
    $close = min($closeDay, $lastDay);
    return ((int) date(FORMAT_DAY_NUMBER, $timestamp) <= $close) ? $previous : $current;
}

function report_close_date(array $user, string $period): ?string
{
    $closeDay = $user['department_id'] === null ? null : department_close_day((int) $user['department_id']);
    if ($closeDay === null) {
        return null;
    }
    $next = period_shift($period, 1);
    $last = (int) date(FORMAT_DAYS_IN_MONTH, strtotime($next . '-01'));
    return $next . '-' . str_pad((string) min($closeDay, $last), TWO_DIGIT_LENGTH, '0', STR_PAD_LEFT);
}

function report_oldest_kept_period(): string
{
    return period_shift(date(FORMAT_PERIOD), -REPORT_KEEP_PAST_MONTHS);
}

function report_period_in_range(string $period): bool
{
    return is_valid_period($period) && $period <= date(FORMAT_PERIOD) && $period >= report_oldest_kept_period();
}

function is_valid_period(string $periodText): bool
{
    return preg_match(PATTERN_PERIOD, $periodText) === 1;
}

function department_close_day(int $departmentId): ?int
{
    $closeDay = db_val('SELECT close_day FROM departments WHERE id = ?', [$departmentId]);
    return $closeDay === null ? null : (int) $closeDay;
}

function period_or_fail(string $period): string
{
    if (!report_period_in_range($period)) {
        error_page(HTTP_BAD_REQUEST, msg('error.period_out_of_range'));
    }
    return $period;
}

function requested_period(array $user): string
{
    return period_or_fail(get_str('period', report_target_period($user)));
}
