<?php
/**
 * Static checks for 0.29.7 Admin Dashboard card removal.
 *
 * Run: php tools/aicc_admin_cards_0297_test.php
 */

$root = dirname(__DIR__);
$plugin = $root . '/local_tm_certification';
$fail = 0;

function a0297_assert($cond, $msg) {
    global $fail;
    if ($cond) {
        echo "PASS  {$msg}\n";
    } else {
        echo "FAIL  {$msg}\n";
        $fail++;
    }
}

$version = file_get_contents($plugin . '/version.php');
$dash = file_get_contents($plugin . '/classes/dashboard_helper.php');
$stats = file_get_contents($plugin . '/classes/r02_admin_stats.php');
$admin = file_get_contents($plugin . '/admin/instructors.php');
$export = file_get_contents($plugin . '/admin/stats_export.php');
$css = file_get_contents($plugin . '/styles_dashboard.css');
$zh = file_get_contents($plugin . '/lang/zh_tw/local_tm_certification.php');
$harness = file_get_contents($root . '/tools/aicc_0295_ui_harness.php');

a0297_assert(strpos($version, '0.29.9-AICC') !== false, 'release is 0.29.9-AICC');
a0297_assert(strpos($version, '2026121708') !== false, 'plugin version is 2026121708');
a0297_assert(strpos($dash, 'dash_admin_instructors_valid') === false, 'dashboard no longer renders the qualification-current card');
a0297_assert(strpos($dash, "['qual' => 'valid']") === false, 'dashboard has no qualification-current card link');
a0297_assert(strpos($dash, 'dash_admin_instructors') !== false, 'cumulative instructor card remains');
a0297_assert(strpos($dash, "['asof' => 1]") !== false, 'cumulative instructor card keeps the as-of link');
a0297_assert(strpos($dash, 'dash_admin_instructors_expiring') !== false, 'expiring card remains');
a0297_assert(strpos($dash, 'dash_admin_instructors_expired') !== false, 'expired card remains');
a0297_assert(strpos($dash, "['qual' => 'expiring']") !== false, 'expiring card still opens the current expiring list');
a0297_assert(strpos($dash, "['qual' => 'expired']") !== false, 'expired card still opens the current expired list');
a0297_assert(strpos($dash, 'dash_admin_expiring_card_note') !== false, 'expiring card still shows the 90-day note');
a0297_assert(substr_count($dash, 'dash_admin_expiring_card_note') === 1, 'only the expiring card uses the 90-day note');
a0297_assert(strpos($zh, "\$string['dash_admin_expiring_card_note'] = '講師資格將於90天內到期';") !== false,
    'zh_tw expiring note stays exact');
a0297_assert(strpos($stats, "\$row['qual'] === 'valid'") !== false, 'underlying qualification-current classification remains');
a0297_assert(strpos($stats, "'instructors_valid' => \$valid") !== false, 'summary still counts qualification-current instructors');
a0297_assert(strpos($stats, 'Qualification cards stay current-state and ignore the date window.') !== false,
    'qualification counts still ignore the date window');
a0297_assert(strpos($admin, "'valid' => get_string('dash_admin_qual_valid'") !== false,
    'instructor management search still filters qualification current');
a0297_assert(strpos($export, "dash_admin_qual_") !== false, 'instructor Excel still exports qualification status');
a0297_assert(strpos($css, 'grid-template-columns: repeat(4, minmax(0, 1fr));') !== false,
    'admin cards still use the shared auto grid');
a0297_assert(strpos($css, 'aicc-stat-card--placeholder') === false, 'grid has no placeholder card style');
a0297_assert(strpos($harness, '資格正常') === false, 'harness card list no longer includes qualification current');
a0297_assert(strpos($harness, '即將到期') !== false && strpos($harness, '已到期') !== false,
    'harness keeps the two qualification management cards');
a0297_assert(strpos($harness, '講師資格將於90天內到期') !== false, 'harness keeps the expiring note');
a0297_assert(strpos($harness, '累計講師人數') !== false, 'harness keeps the cumulative instructor card');

echo $fail === 0 ? "ALL PASS\n" : "FAILURES {$fail}\n";
exit($fail === 0 ? 0 : 1);
