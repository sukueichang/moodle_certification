<?php
/**
 * Static checks for 0.29.5-AICC R03-R10.
 *
 * Run: php tools/aicc_0295_static_check.php
 */

$root = dirname(__DIR__);
$plugin = $root . '/local_tm_certification';
$fail = 0;

function a0295_assert($cond, $msg) {
    global $fail;
    if ($cond) {
        echo "PASS  {$msg}\n";
    } else {
        echo "FAIL  {$msg}\n";
        $fail++;
    }
}

$version = file_get_contents($plugin . '/version.php');
$admin = file_get_contents($plugin . '/classes/r02_admin_stats.php');
$stats = file_get_contents($plugin . '/classes/r02_stats.php');
$instructor = file_get_contents($plugin . '/classes/instructor_stats.php');
$dash = file_get_contents($plugin . '/classes/dashboard_helper.php');
$frame = file_get_contents($plugin . '/classes/app_frame.php');
$focus = file_get_contents($plugin . '/classes/focus_mode.php');
$focuspage = file_get_contents($plugin . '/focus_mode.php');
$cert = file_get_contents($plugin . '/admin/cert_batch_site.php');
$login = file_get_contents($plugin . '/login.php');
$css = file_get_contents($plugin . '/styles_dashboard.css');
$zh = file_get_contents($plugin . '/lang/zh_tw/local_tm_certification.php');
$en = file_get_contents($plugin . '/lang/en/local_tm_certification.php');
$cn = file_get_contents($plugin . '/lang/zh_cn/local_tm_certification.php');

a0295_assert(strpos($version, '0.29.9-AICC') !== false, 'release is 0.29.9-AICC');
a0295_assert(strpos($version, '2026121708') !== false, 'plugin version is 2026121708');
a0295_assert(strpos($admin, 'asof_rows($studentall, $tots)') !== false, 'cumulative students are as-of period end');
a0295_assert(strpos($admin, 'asof_rows($venueall, $tots)') !== false, 'city counts use as-of venues');
a0295_assert(strpos($admin, '$valid++;') !== false && strpos($admin, '$expiring++;') !== false
    && strpos($admin, '$valid++;' . "\n" . '            } else if') === false, 'qualification cards do not double count');
a0295_assert(strpos($admin, "instructorid === 0") !== false, 'admin session population drops unassigned sessions');
a0295_assert(strpos($stats, 'instructor_stats::sessions_scope($instructorid)') !== false, 'shared session card uses all eligible sessions');
a0295_assert(strpos($stats, 'collect_valid_events') !== false, 'attempts still come from valid ended-session events');
a0295_assert(strpos($instructor, 'function sessions_scope') !== false, 'eligible session scope exists');
a0295_assert(strpos($instructor, 'status = :ended') !== false, 'ended session scope remains for attempts');
a0295_assert(strpos($dash, 'dash_admin_sessions_new') === false, 'duplicate period session card is removed');
a0295_assert(strpos($dash, 'dash_admin_expiring_card_note') !== false, 'only the expiring card gets the 90-day note');
a0295_assert(strpos($dash, 'dash_admin_expiring_note') === false, 'combined valid-includes-expiring note is removed');
a0295_assert(strpos($zh, "\$string['dash_admin_expiring_card_note'] = '講師資格將於90天內到期';") !== false,
    'zh_tw expiring note is exact');
a0295_assert(strpos($zh, "\$string['aicc_site_title'] = 'AICC檢定';") !== false, 'zh_tw site title');
a0295_assert(strpos($cn, "\$string['aicc_site_title'] = 'AICC检定';") !== false, 'zh_cn site title');
a0295_assert(strpos($en, "\$string['aicc_site_title'] = 'AICC Certification';") !== false, 'en site title');
a0295_assert(strpos($login, 'aicc_site_title') !== false, 'login document title uses AICC site identity');
$lib = file_get_contents($plugin . '/lib.php');
$venues = file_get_contents($plugin . '/admin/venues.php');
$sessionspage = file_get_contents($plugin . '/admin/sessions.php');
a0295_assert(strpos($lib, 'apply_aicc_document_title()') !== false
    && strpos($lib, 'function local_tm_certification_before_http_headers') !== false,
    'home title rewrite runs before the browser title is printed');
a0295_assert(strpos($venues, "name' => 'asof'") !== false, 'venue search keeps the cumulative as-of population');
a0295_assert(strpos($sessionspage, 'statscope') !== false, 'session management list can keep unassigned sessions');
a0295_assert(strpos($dash, "'stats' => 1") !== false, 'unfinished and ended session cards open the stats population');
a0295_assert(strpos($cert, 'cert_batch_mode_search') === false && strpos($cert, 'roster_back') === false,
    'certificate download redundant card is removed');
a0295_assert(strpos($cert, 'cert_batch_level_pick_hint') !== false, 'certificate search hint remains');
a0295_assert(strpos($focus, "PREF = 'local_tm_certification_focusmode'") !== false, 'focus preference key exists');
a0295_assert(strpos($focuspage, 'require_sesskey()') !== false, 'focus toggle requires sesskey');
a0295_assert(strpos($frame, 'uses_aicc_chrome') !== false, 'focus mode reuses learner chrome gate');
a0295_assert(strpos($frame, 'if (self::is_learner_audience())') !== false, 'learner redirects stay learner-only');
a0295_assert(strpos($css, 'flex-shrink: 0') !== false, 'shared nav does not shrink');
a0295_assert(strpos($css, 'min(280px, 88vw)') !== false, 'mobile drawer width stays shared');

exit($fail > 0 ? 1 : 0);
