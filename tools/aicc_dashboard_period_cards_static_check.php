<?php
/**
 * Static checks for shared Dashboard period cards (0.29.2-AICC).
 *
 * Run: php tools/aicc_dashboard_period_cards_static_check.php
 */

$root = dirname(__DIR__);
$plugin = $root . '/local_tm_certification';
$fail = 0;

function period_assert($cond, $msg) {
    global $fail;
    if ($cond) {
        echo "PASS  {$msg}\n";
    } else {
        echo "FAIL  {$msg}\n";
        $fail++;
    }
}

$dash = file_get_contents($plugin . '/classes/dashboard_helper.php');
$stats = file_get_contents($plugin . '/classes/r02_stats.php');
$cohort = file_get_contents($plugin . '/classes/r02_cohort.php');
$mycourses = file_get_contents($plugin . '/classes/my_courses_view.php');
$export = file_get_contents($plugin . '/admin/stats_export.php');
$personalexport = file_get_contents($plugin . '/my_courses_export.php');
$filter = file_get_contents($plugin . '/classes/dashboard_date_filter.php');
$version = file_get_contents($plugin . '/version.php');
$zh = file_get_contents($plugin . '/lang/zh_tw/local_tm_certification.php');
$en = file_get_contents($plugin . '/lang/en/local_tm_certification.php');
$cn = file_get_contents($plugin . '/lang/zh_cn/local_tm_certification.php');

period_assert(strpos($version, "0.29.2-AICC") !== false, 'release is 0.29.2-AICC');
period_assert(strpos($version, '2026121701') !== false, 'plugin version is 2026121701');

period_assert(substr_count($dash, "summary(0, \$filter['fromts'], \$filter['tots'], true)") === 2,
    'instructor home and Admin both request site-wide period cards');
period_assert(strpos($dash, "details(0, \$filter['stat'], \$filter['fromts'], \$filter['tots'], false)") !== false,
    'Admin details follow the selected period');
period_assert(strpos($dash, 'if ($periodlabels || !$periodall)') !== false,
    'period card labels drop cumulative wording');
period_assert(strpos($export, 'export_rows(0, $filter[\'fromts\'], $filter[\'tots\'])') !== false,
    'Admin shared Excel follows the selected period');
period_assert(strpos($export, 'export_rows(0, null, null)') === false,
    'Admin shared Excel no longer forces all-history rows');
period_assert(strpos($personalexport, 'export_rows($userid, $filter[\'fromts\'], $filter[\'tots\'])') !== false,
    'My courses Excel still follows the selected period');
period_assert(strpos($mycourses, "summary(\$userid, \$filter['fromts'], \$filter['tots'], true)") !== false,
    'My courses keeps personal period cards');
period_assert(strpos($mycourses, 'dashboard_date_filter::url_params($datefilter, true)') !== false,
    'My courses search form keeps date-filter params');

period_assert(strpos($stats, 'r02_cohort::reduce($events)') !== false, 'full-history dedupe stays in r02_stats');
period_assert(strpos($cohort, 'first_attempt_ts') !== false && strpos($cohort, 'ever_passed') !== false,
    'period pass rate still uses first-attempt cohort and eventual pass');
period_assert(strpos($cohort, "\$metric === 'passed'") !== false, 'pass details still key off first pass date');

foreach (['all', 'year', 'month', 'week', 'monthpick', 'custom'] as $period) {
    period_assert(strpos($filter, "'" . $period . "'") !== false, 'date filter still supports ' . $period);
}

period_assert(strpos($zh, "\$string['dash_stat_sessions_scope']") !== false
        && strpos($en, "\$string['dash_stat_sessions_scope']") !== false
        && strpos($cn, "\$string['dash_stat_sessions_scope']") !== false,
    'period labels exist in zh_tw, en, zh_cn');
period_assert(strpos($zh, '累積檢定場次') !== false && strpos($en, 'Cumulative certification sessions') !== false,
    'all-history labels remain for the All period');

echo 'FAIL=' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
