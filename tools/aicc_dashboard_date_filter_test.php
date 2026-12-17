<?php
/**
 * Date-boundary checks for the shared Dashboard filter. No Moodle install.
 *
 * Run: php tools/aicc_dashboard_date_filter_test.php
 */

define('MOODLE_INTERNAL', true);

class core_date {
    public static function get_server_timezone_object() {
        return new DateTimeZone('Asia/Taipei');
    }
}

function optional_param($name, $default, $type) {
    return $default;
}

require_once __DIR__ . '/../local_tm_certification/classes/dashboard_date_filter.php';

use local_tm_certification\dashboard_date_filter;

$fail = 0;

function filter_assert($cond, $msg) {
    global $fail;
    if ($cond) {
        echo "PASS  {$msg}\n";
    } else {
        echo "FAIL  {$msg}\n";
        $fail++;
    }
}

$tz = core_date::get_server_timezone_object();
$now = new DateTimeImmutable('now', $tz);

$all = dashboard_date_filter::range_for_period('all');
filter_assert($all['from'] === '' && $all['to'] === '', 'all has open bounds');
filter_assert(dashboard_date_filter::start_ts($all['from']) === null, 'all fromts is null');
filter_assert(dashboard_date_filter::end_ts($all['to']) === null, 'all tots is null');

$year = dashboard_date_filter::range_for_period('year');
$y = $now->format('Y');
filter_assert($year['from'] === $y . '-01-01' && $year['to'] === $y . '-12-31', 'year is calendar year');

$month = dashboard_date_filter::range_for_period('month');
$monthstart = $now->modify('first day of this month')->format('Y-m-d');
$monthend = $now->modify('last day of this month')->format('Y-m-d');
filter_assert($month['from'] === $monthstart && $month['to'] === $monthend, 'month is first to last day');

$week = dashboard_date_filter::range_for_period('week');
$dow = (int)$now->format('N');
$monday = $now->modify('-' . ($dow - 1) . ' days')->format('Y-m-d');
$sunday = (new DateTimeImmutable($monday, $tz))->modify('+6 days')->format('Y-m-d');
filter_assert($week['from'] === $monday && $week['to'] === $sunday, 'week is Monday to Sunday');

$pick = dashboard_date_filter::range_for_period('monthpick', '2026-12');
filter_assert($pick['from'] === '2026-12-01' && $pick['to'] === '2026-12-31' && $pick['ym'] === '2026-12',
    'monthpick December 2026');

$custom = dashboard_date_filter::range_for_period('custom', '', '2026-12-31', '2026-12-01');
filter_assert($custom['from'] === '2026-12-01' && $custom['to'] === '2026-12-31',
    'custom swaps inverted bounds');

$fromts = dashboard_date_filter::start_ts('2026-12-01');
$tots = dashboard_date_filter::end_ts('2026-12-31');
filter_assert($fromts === (new DateTimeImmutable('2026-12-01 00:00:00', $tz))->getTimestamp(),
    'start_ts is inclusive midnight');
filter_assert($tots === (new DateTimeImmutable('2026-12-31 23:59:59', $tz))->getTimestamp(),
    'end_ts is inclusive end of day');
filter_assert(dashboard_date_filter::matches($fromts, $fromts, $tots), 'start bound is inclusive');
filter_assert(dashboard_date_filter::matches($tots, $fromts, $tots), 'end bound is inclusive');
filter_assert(!dashboard_date_filter::matches($fromts - 1, $fromts, $tots), 'before start is excluded');

echo 'FAIL=' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
