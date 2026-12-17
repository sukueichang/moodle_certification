<?php
/**
 * Pure R02 cohort tests. No Moodle install.
 *
 * Usage: php tools/aicc_r02_cohort_test.php
 */

define('MOODLE_INTERNAL', true);

require_once __DIR__ . '/../local_tm_certification/classes/r02_cohort.php';

use local_tm_certification\r02_cohort;

$fail = 0;
$results = [];

function r02_check($id, $ok, $detail) {
    global $fail, $results;
    $results[] = ['id' => $id, 'result' => $ok ? 'PASS' : 'FAIL', 'detail' => $detail];
    if (!$ok) {
        $fail++;
    }
}

function r02_event($userid, $level, $ymd, $passed) {
    return [
        'userid' => $userid,
        'certlevel' => $level,
        'starttime' => strtotime($ymd . ' 10:00:00'),
        'passed' => $passed,
        'sessionid' => (int)str_replace('-', '', $ymd),
        'instructorid' => 1,
        'enrolid' => 1,
        'source' => 'enrol',
        'sessionname' => $ymd,
        'fullname' => 'Test',
    ];
}

function r02_year_bounds($year) {
    return [strtotime($year . '-01-01 00:00:00'), strtotime($year . '-12-31 23:59:59')];
}

// Case 1: pass then later pass / fail — only first year counts.
$c1 = r02_cohort::reduce([
    r02_event(10, 'basic', '2025-06-01', true),
    r02_event(10, 'basic', '2026-06-01', true),
    r02_event(10, 'basic', '2027-06-01', false),
]);
list($f, $t) = r02_year_bounds(2025);
$s = r02_cohort::summarize($c1, $f, $t);
r02_check('C1-2025', $s['attempts'] === 1 && $s['passed'] === 1, '2025 attempt=1 pass=1');
list($f, $t) = r02_year_bounds(2026);
$s = r02_cohort::summarize($c1, $f, $t);
r02_check('C1-2026', $s['attempts'] === 0 && $s['passed'] === 0, '2026 attempt=0 pass=0');
list($f, $t) = r02_year_bounds(2027);
$s = r02_cohort::summarize($c1, $f, $t);
r02_check('C1-2027', $s['attempts'] === 0 && $s['passed'] === 0, '2027 attempt=0 pass=0');
$s = r02_cohort::summarize($c1, null, null);
r02_check('C1-ALL', $s['attempts'] === 1 && $s['passed'] === 1, 'all attempt=1 pass=1');
r02_check('C1-RATE', $s['rate'] !== null && abs($s['rate'] - 1) < 0.0001, 'all rate 100%');

// Case 2: fail, retakes, pass in 2027. Historical rate for 2025 updates.
$c2 = r02_cohort::reduce([
    r02_event(11, 'basic', '2025-03-01', false),
    r02_event(11, 'basic', '2026-03-01', false),
    r02_event(11, 'basic', '2026-09-01', false),
    r02_event(11, 'basic', '2027-03-01', true),
    r02_event(11, 'basic', '2028-03-01', true),
]);
list($f, $t) = r02_year_bounds(2025);
$s = r02_cohort::summarize($c2, $f, $t);
r02_check('C2-2025', $s['attempts'] === 1 && $s['passed'] === 0, '2025 attempt=1 pass=0');
r02_check('C2-2025-RATE', $s['rate'] !== null && abs($s['rate'] - 1) < 0.0001, '2025 rate later updates to 100%');
$lv = isset($s['levels']['basic']) ? $s['levels']['basic'] : [];
r02_check(
    'C2-2025-LEVEL',
    isset($lv['attempts'], $lv['passed'], $lv['ratepassed'], $lv['rate'])
        && (int)$lv['attempts'] === 1
        && (int)$lv['passed'] === 0
        && (int)$lv['ratepassed'] === 1
        && abs((float)$lv['rate'] - 1) < 0.0001,
    '2025 level row rate numerator is ever-passed, not first-pass count'
);
list($f, $t) = r02_year_bounds(2026);
$s = r02_cohort::summarize($c2, $f, $t);
r02_check('C2-2026', $s['attempts'] === 0 && $s['passed'] === 0, '2026 no new unique attempt');
list($f, $t) = r02_year_bounds(2027);
$s = r02_cohort::summarize($c2, $f, $t);
r02_check('C2-2027', $s['attempts'] === 0 && $s['passed'] === 1, '2027 first pass only');
list($f, $t) = r02_year_bounds(2028);
$s = r02_cohort::summarize($c2, $f, $t);
r02_check('C2-2028', $s['attempts'] === 0 && $s['passed'] === 0, '2028 later pass ignored');
$s = r02_cohort::summarize($c2, null, null);
r02_check('C2-ALL', $s['attempts'] === 1 && $s['passed'] === 1, 'all 1/1');

// Case 3: three levels.
$c3 = r02_cohort::reduce([
    r02_event(12, 'basic', '2025-04-01', true),
    r02_event(12, 'basic', '2026-04-01', true),
    r02_event(12, 'intermediate', '2026-05-01', true),
    r02_event(12, 'advanced', '2027-05-01', true),
]);
list($f, $t) = r02_year_bounds(2025);
$s = r02_cohort::summarize($c3, $f, $t);
r02_check('C3-2025', $s['attempts'] === 1 && $s['passed'] === 1, '2025 basic');
list($f, $t) = r02_year_bounds(2026);
$s = r02_cohort::summarize($c3, $f, $t);
r02_check('C3-2026', $s['attempts'] === 1 && $s['passed'] === 1, '2026 intermediate only unique');
list($f, $t) = r02_year_bounds(2027);
$s = r02_cohort::summarize($c3, $f, $t);
r02_check('C3-2027', $s['attempts'] === 1 && $s['passed'] === 1, '2027 advanced');
$s = r02_cohort::summarize($c3, null, null);
r02_check('C3-ALL', $s['attempts'] === 3 && $s['passed'] === 3, 'all 3/3');

// Same month retake does not add a second monthly attempt.
$c4 = r02_cohort::reduce([
    r02_event(13, 'basic', '2026-01-05', false),
    r02_event(13, 'basic', '2026-01-20', true),
]);
$s = r02_cohort::summarize($c4, null, null);
r02_check('C4-MONTH', count($s['monthly']) === 1 && (int)$s['monthly'][0]['attempts'] === 1, 'monthly unique');
r02_check('C4-PASS', $s['passed'] === 1 && $s['attempts'] === 1, 'same month first pass counted');

// Zero denominator.
$s = r02_cohort::summarize([], null, null);
r02_check('C5-ZERO', $s['rate'] === null && $s['attempts'] === 0, 'empty rate null');

// Period rate uses ever-passed, not period passes / period attempts.
$c6 = r02_cohort::reduce([
    r02_event(14, 'basic', '2025-02-01', false),
    r02_event(15, 'basic', '2025-02-02', true),
    r02_event(14, 'basic', '2027-02-01', true),
]);
list($f, $t) = r02_year_bounds(2025);
$s = r02_cohort::summarize($c6, $f, $t);
r02_check('C6-RATE', $s['attempts'] === 2 && $s['passed'] === 1 && $s['rate'] !== null && abs($s['rate'] - 1) < 0.0001,
    '2025 period passes=1 but ever-pass rate=2/2');
r02_check('C6-CAP', $s['rate'] <= 1.0, 'rate never exceeds 100%');

// Period cards: month window, retake, empty window, zero pass.
$c7 = r02_cohort::reduce([
    r02_event(16, 'basic', '2026-01-10', true),
    r02_event(16, 'basic', '2026-12-05', true),
    r02_event(17, 'basic', '2026-12-08', false),
    r02_event(18, 'intermediate', '2026-12-09', false),
]);
$all = r02_cohort::summarize($c7, null, null);
r02_check('C7-ALL', $all['attempts'] === 3 && $all['passed'] === 1, 'all unique attempts=3 pass=1');
$decfrom = strtotime('2026-12-01 00:00:00');
$decto = strtotime('2026-12-31 23:59:59');
$dec = r02_cohort::summarize($c7, $decfrom, $decto);
r02_check('C7-MONTH', $dec['attempts'] === 2 && $dec['passed'] === 0, 'December first attempts=2, first passes=0');
r02_check('C7-MONTH-RATE', $dec['rate'] !== null && abs($dec['rate'] - 0) < 0.0001, 'December zero-pass rate is 0');
r02_check('C7-MONTH-LEVEL', isset($dec['levels']['basic'])
        && (int)$dec['levels']['basic']['attempts'] === 1
        && (int)$dec['levels']['basic']['ratepassed'] === 0,
    'December basic first-attempt pool excludes January first attempt');
$empty = r02_cohort::summarize($c7, strtotime('2026-11-01 00:00:00'), strtotime('2026-11-30 23:59:59'));
r02_check('C7-EMPTY', $empty['attempts'] === 0 && $empty['passed'] === 0 && $empty['rate'] === null,
    'empty month has zero attempts and null rate');
$year = r02_cohort::summarize($c7, strtotime('2026-01-01 00:00:00'), strtotime('2026-12-31 23:59:59'));
r02_check('C7-YEAR', $year['attempts'] === 3 && $year['passed'] === 1, 'year keeps first-attempt month, retake does not add');

// Specific-year windows: empty year, past-year isolation, cross-year pass stays on first-attempt year.
list($f, $t) = r02_year_bounds(2024);
$emptyyear = r02_cohort::summarize($c7, $f, $t);
r02_check('Y-EMPTY', $emptyyear['attempts'] === 0 && $emptyyear['passed'] === 0 && $emptyyear['rate'] === null,
    'year with no data stays empty');
list($f, $t) = r02_year_bounds(2026);
$only2026 = r02_cohort::summarize($c7, $f, $t);
list($f, $t) = r02_year_bounds(2025);
$otheryear = r02_cohort::summarize($c7, $f, $t);
r02_check('Y-PAST-ISO', $only2026['attempts'] === 3 && $otheryear['attempts'] === 0,
    'a selected year does not mix in another year');
list($f, $t) = r02_year_bounds(2027);
$cross = r02_cohort::summarize($c2, $f, $t);
list($f, $t) = r02_year_bounds(2025);
$firstyear = r02_cohort::summarize($c2, $f, $t);
r02_check('Y-CROSS', $firstyear['attempts'] === 1 && $firstyear['passed'] === 0 && $cross['attempts'] === 0,
    'cross-year pass stays on the first-attempt year and does not create a later-year attempt');
$customfrom = strtotime('2026-01-01 00:00:00');
$customto = strtotime('2026-12-31 23:59:59');
$customyear = r02_cohort::summarize($c7, $customfrom, $customto);
r02_check('Y-CUSTOM', $customyear['attempts'] === $year['attempts'] && $customyear['passed'] === $year['passed'],
    'calendar-year window matches the same custom from/to window');

foreach ($results as $row) {
    echo $row['result'] . "\t" . $row['id'] . "\t" . $row['detail'] . PHP_EOL;
}
echo 'FAIL=' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
