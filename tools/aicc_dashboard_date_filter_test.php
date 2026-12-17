<?php
/**
 * Date-boundary checks for the shared Dashboard filter. No Moodle install.
 *
 * Run: php tools/aicc_dashboard_date_filter_test.php
 */

define('MOODLE_INTERNAL', true);
define('PARAM_ALPHANUMEXT', 'alphanumext');
define('PARAM_RAW_TRIMMED', 'raw_trimmed');

class core_date {
    public static function get_server_timezone_object() {
        return new DateTimeZone('Asia/Taipei');
    }
}

$aicc_test_params = [];

function optional_param($name, $default, $type) {
    global $aicc_test_params;
    if (array_key_exists($name, $aicc_test_params)) {
        return $aicc_test_params[$name];
    }
    return $default;
}

class aicc_test_db_manager {
    public function table_exists($name) {
        return in_array($name, ['local_tm_cert_sessions', 'customcert_issues', 'quiz_attempts'], true);
    }
}

class aicc_test_db {
    public $sessionmin;
    public $certmin;
    public $quizmin;

    public function __construct($sessionmin, $certmin, $quizmin) {
        $this->sessionmin = $sessionmin;
        $this->certmin = $certmin;
        $this->quizmin = $quizmin;
    }

    public function get_manager() {
        return new aicc_test_db_manager();
    }

    public function get_field_sql($sql, $params = []) {
        if (strpos($sql, 'local_tm_cert_sessions') !== false) {
            return $this->sessionmin;
        }
        if (strpos($sql, 'customcert_issues') !== false) {
            return $this->certmin;
        }
        if (strpos($sql, 'quiz_attempts') !== false) {
            return $this->quizmin;
        }
        return false;
    }
}

$tz = core_date::get_server_timezone_object();
$earliest = (new DateTimeImmutable('2023-06-15 10:00:00', $tz))->getTimestamp();
$DB = new aicc_test_db($earliest, $earliest + 3600, $earliest + 7200);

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

$now = new DateTimeImmutable('now', $tz);
$y = $now->format('Y');

$all = dashboard_date_filter::range_for_period('all');
filter_assert($all['from'] === '' && $all['to'] === '', 'all has open bounds');
filter_assert(dashboard_date_filter::start_ts($all['from']) === null, 'all fromts is null');
filter_assert(dashboard_date_filter::end_ts($all['to']) === null, 'all tots is null');

$year = dashboard_date_filter::range_for_period('year');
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

filter_assert(count(dashboard_date_filter::PERIOD_KEYS) === 7, 'seven time-filter modes');
filter_assert(dashboard_date_filter::PERIOD_KEYS === [
    'all', 'year', 'month', 'week', 'yearpick', 'monthpick', 'custom',
], 'filter order is all, this year, this month, this week, specific year, specific month, custom');

foreach (dashboard_date_filter::PERIOD_KEYS as $periodkey) {
    $range = dashboard_date_filter::range_for_period($periodkey);
    filter_assert(array_key_exists('from', $range) && array_key_exists('to', $range),
        'mode ' . $periodkey . ' returns date bounds');
}

$years = dashboard_date_filter::available_years();
filter_assert($years[0] === $y, 'newest year is first');
filter_assert(end($years) === '2023', 'earliest history year is included');
filter_assert($years === dashboard_date_filter::years_between(2023, (int)$y),
    'available years run from earliest history through current year');
filter_assert(!in_array((string)((int)$y + 1), $years, true), 'future years are not listed');

$yearpickcurrent = dashboard_date_filter::range_for_period('yearpick', '', '', '', $y);
filter_assert($yearpickcurrent['from'] === $year['from'] && $yearpickcurrent['to'] === $year['to'],
    'specific current year matches This year');
filter_assert($yearpickcurrent['year'] === $y, 'specific current year is preserved');

$yearpickpast = dashboard_date_filter::range_for_period('yearpick', '', '', '', '2024');
filter_assert($yearpickpast['from'] === '2024-01-01' && $yearpickpast['to'] === '2024-12-31',
    'specific past year is January 1 through December 31');
$yearcustom = dashboard_date_filter::range_for_period('custom', '', '2024-01-01', '2024-12-31');
filter_assert($yearpickpast['from'] === $yearcustom['from'] && $yearpickpast['to'] === $yearcustom['to'],
    'specific year matches the same custom range');

$pastfrom = dashboard_date_filter::start_ts($yearpickpast['from']);
$pastto = dashboard_date_filter::end_ts($yearpickpast['to']);
$in2024 = (new DateTimeImmutable('2024-06-15 10:00:00', $tz))->getTimestamp();
$in2025 = (new DateTimeImmutable('2025-01-01 00:00:00', $tz))->getTimestamp();
$inyearend = (new DateTimeImmutable('2024-12-31 23:59:59', $tz))->getTimestamp();
filter_assert(dashboard_date_filter::matches($in2024, $pastfrom, $pastto), 'past-year midpoint is included');
filter_assert(dashboard_date_filter::matches($inyearend, $pastfrom, $pastto), 'past-year last second is included');
filter_assert(!dashboard_date_filter::matches($in2025, $pastfrom, $pastto), 'next year is excluded from past-year filter');
filter_assert(!dashboard_date_filter::matches($pastfrom - 1, $pastfrom, $pastto), 'previous year is excluded from past-year filter');

$emptyyear = dashboard_date_filter::range_for_period('yearpick', '', '', '', '2023');
filter_assert($emptyyear['from'] === '2023-01-01' && $emptyyear['to'] === '2023-12-31',
    'empty-history year still uses a full calendar range');

$invalid = dashboard_date_filter::range_for_period('yearpick', '', '', '', '1999');
filter_assert($invalid['year'] === $y, 'year outside the dynamic list falls back to the newest year');

$defaultpick = dashboard_date_filter::range_for_period('yearpick');
filter_assert($defaultpick['year'] === $y && $defaultpick['from'] === $y . '-01-01',
    'clicking specific year defaults to the current year');

$aicc_test_params = [
    'aicc_period' => 'yearpick',
    'aicc_year' => '2024',
];
$request = dashboard_date_filter::from_request();
filter_assert($request['period'] === 'yearpick' && $request['year'] === '2024',
    'from_request keeps the selected year');
filter_assert($request['from'] === '2024-01-01' && $request['to'] === '2024-12-31',
    'from_request applies the selected year bounds');
$params = dashboard_date_filter::url_params($request, false);
filter_assert(($params['aicc_period'] ?? '') === 'yearpick' && ($params['aicc_year'] ?? '') === '2024',
    'url_params preserve the year after search or navigation');
filter_assert(!isset($params['aicc_from']) && !isset($params['aicc_to']),
    'yearpick url params do not leak custom dates');

echo 'FAIL=' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
