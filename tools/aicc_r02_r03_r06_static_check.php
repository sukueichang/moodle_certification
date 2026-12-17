<?php
/**
 * Static checks for R02 / R03 / R06 (no Moodle bootstrap).
 *
 * Run: php tools/aicc_r02_r03_r06_static_check.php
 */

$root = dirname(__DIR__) . '/local_tm_certification';
$fail = 0;

function assert_true($cond, $msg) {
    global $fail;
    if ($cond) {
        echo "PASS  {$msg}\n";
    } else {
        echo "FAIL  {$msg}\n";
        $fail++;
    }
}

$filter = file_get_contents($root . '/classes/dashboard_date_filter.php');
$stats = file_get_contents($root . '/classes/instructor_stats.php');
$dash = file_get_contents($root . '/classes/dashboard_helper.php');
$session = file_get_contents($root . '/classes/session_manager.php');
$zh = file_get_contents($root . '/lang/zh_tw/local_tm_certification.php');
$en = file_get_contents($root . '/lang/en/local_tm_certification.php');
$css = file_get_contents($root . '/styles_dashboard.css');

assert_true(strpos($filter, 'class dashboard_date_filter') !== false, 'date filter helper exists');
assert_true(strpos($filter, 'PARAM_FROM') !== false && strpos($filter, 'render_form') !== false, 'shared form API');
assert_true(strpos($filter, "PERIOD_YEARPICK = 'yearpick'") !== false, 'shared filter supports specific year');
assert_true(strpos($filter, 'PARAM_YEAR') !== false && strpos($filter, 'available_years()') !== false,
    'specific year stays in the shared filter and uses dynamic years');
assert_true(strpos($stats, '$fromts = null, $tots = null') !== false, 'summary accepts date range');
assert_true(strpos($stats, 'function details(') !== false, 'details() raw data API');
assert_true(strpos($dash, 'aicc-stat-card--clickable') !== false, 'clickable stat cards');
assert_true(strpos($dash, 'render_dashboard_site_sessions') !== false, 'site-wide session list');
assert_true(strpos($dash, 'dash_session_view_only') !== false, 'examinee view-only for non-enrolled');
assert_true(strpos($dash, 'canmanage = ((int)$s->instructorid === $actor)') !== false, 'instructor ops scoped to own sessions');
assert_true(strpos($session, "filters['to']") !== false, 'session_manager supports to filter');
assert_true(strpos($zh, "dash_filter_apply") !== false && strpos($en, "dash_filter_apply") !== false, 'lang keys en+zh_tw');
assert_true(strpos($css, 'aicc-date-filter') !== false && strpos($css, 'aicc-stat-card--clickable') !== false, 'CSS for filter + cards');
// Phase 2: Admin dashboard reuses the shared date filter and site-wide stats.
$managepos = strpos($dash, 'function render_dashboard_manage_panels');
$instructpos = strpos($dash, 'function render_dashboard_instruct_stats');
$managechunk = substr($dash, $managepos, $instructpos - $managepos);
assert_true(strpos($managechunk, 'dashboard_date_filter') !== false, 'Admin manage panels use the shared date filter');
assert_true(strpos($managechunk, 'r02_stats::summary(0') !== false, 'Admin shared cards use site-wide r02_stats');
assert_true(strpos($managechunk, "summary(0, \$filter['fromts'], \$filter['tots'], true)") !== false,
    'Admin shared cards request period stats');
assert_true(strpos($managechunk, "details(0, \$filter['stat'], \$filter['fromts'], \$filter['tots'], false)") !== false,
    'Admin shared details follow the selected period');
assert_true(strpos($dash, 'dash_stat_sessions_scope') !== false, 'Period card labels remain available');
$instructchunk = substr($dash, $instructpos, 900);
assert_true(strpos($instructchunk, "summary(0, \$filter['fromts'], \$filter['tots'], true)") !== false,
    'Instructor home shared cards request period stats');

exit($fail > 0 ? 1 : 0);
