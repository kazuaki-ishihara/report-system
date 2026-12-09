<?php

declare(strict_types=1);

function period_shift(string $period, int $months): string
{
    $d = DateTime::createFromFormat('!Y-m', $period);
    $d->modify(($months >= 0 ? '+' : '') . $months . ' month');
    return $d->format('Y-m');
}

function period_label(string $period): string
{
    return t('G00', 'period_label', ['year' => (int) substr($period, 0, 4), 'month' => (int) substr($period, 5, 2)]);
}

function report_target_period(array $user, ?int $today = null): string
{
    $ts = $today ?? time();
    $current = date('Y-m', $ts);
    $previous = period_shift($current, -1);
    if ($user['department_id'] === null) {
        return $previous;
    }
    $closeDay = department_close_day((int) $user['department_id']);
    if ($closeDay === null) {
        return $previous;
    }
    $lastDay = (int) date('t', $ts);
    $close = min($closeDay, $lastDay);
    return ((int) date('j', $ts) <= $close) ? $previous : $current;
}

function report_close_date(array $user, string $period): ?string
{
    $closeDay = $user['department_id'] === null ? null : department_close_day((int) $user['department_id']);
    if ($closeDay === null) {
        return null;
    }
    $next = period_shift($period, 1);
    $last = (int) date('t', strtotime($next . '-01'));
    return $next . '-' . str_pad((string) min($closeDay, $last), 2, '0', STR_PAD_LEFT);
}

const REPORT_KEEP_PAST_MONTHS = 3;

function report_oldest_kept_period(): string
{
    return period_shift(date('Y-m'), -REPORT_KEEP_PAST_MONTHS);
}

function report_period_in_range(string $period): bool
{
    return is_valid_period($period) && $period <= date('Y-m') && $period >= report_oldest_kept_period();
}

function is_valid_period(string $p): bool
{
    return preg_match('/\A\d{4}-(0[1-9]|1[0-2])\z/', $p) === 1;
}

function department_close_day(int $departmentId): ?int
{
    $closeDay = db_val('SELECT close_day FROM departments WHERE id = ?', [$departmentId]);
    return $closeDay === null ? null : (int) $closeDay;
}

function period_or_fail(string $period): string
{
    if (!report_period_in_range($period)) {
        error_page(400, msg('error.period_out_of_range'));
    }
    return $period;
}

function requested_period(array $user): string
{
    return period_or_fail(get_str('period', report_target_period($user)));
}
