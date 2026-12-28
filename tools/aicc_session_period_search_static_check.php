<?php
/**
 * Static checks for session period display and open-session search status.
 *
 * Run: php tools/aicc_session_period_search_static_check.php
 */

$root = dirname(__DIR__) . '/local_tm_certification';
$fail = 0;
$pass = 0;
function period_assert($ok, $label) {
    global $fail, $pass;
    if ($ok) {
        $pass++;
        echo "PASS  $label\n";
    } else {
        $fail++;
        echo "FAIL  $label\n";
    }
}

$session = file_get_contents($root . '/classes/session_manager.php');
$search = file_get_contents($root . '/classes/student_search_service.php');
$searchpage = file_get_contents($root . '/student_search.php');
$mycourses = file_get_contents($root . '/classes/my_courses_view.php');
$roster = file_get_contents($root . '/admin/roster.php');
$dash = file_get_contents($root . '/classes/dashboard_helper.php');
$sessions = file_get_contents($root . '/admin/sessions.php');
$practical = file_get_contents($root . '/admin/practical_scores.php');
$rollcall = file_get_contents($root . '/admin/rollcall_qr.php');
$assessment = file_get_contents($root . '/classes/assessment_manager.php');
$version = file_get_contents($root . '/version.php');
$upgrade = file_get_contents($root . '/db/upgrade.php');

period_assert(strpos($session, 'function format_period') !== false, 'shared session period formatter exists');
period_assert(strpos($session, 'function has_ended_at') !== false, 'read-only ended check exists');
period_assert(strpos($mycourses, 'session_manager::format_period') !== false, 'my courses shows start and end');
period_assert(strpos($roster, 'session_manager::format_period') !== false, 'roster shows start and end');
period_assert(strpos($dash, 'session_manager::format_period((int)$s->starttime, (int)$s->endtime)') !== false,
    'instructor manage session row shows start and end');
period_assert(strpos($sessions, 'session_manager::format_period') !== false, 'session list shows full start and end');
period_assert(strpos($practical, 'session_manager::format_period') !== false, 'practical scores page shows start and end');
period_assert(strpos($rollcall, 'session_manager::format_period') !== false, 'rollcall QR page shows start and end');
period_assert(strpos($searchpage, 'session_manager::format_period') !== false, 'search history shows session period');
period_assert(strpos($search, 'apply_session_window') !== false, 'search sitting status uses the session window');
period_assert(strpos($search, 'session_manager::get_session') === false, 'search does not call writing get_session');
period_assert(strpos($search, 'session_manager::is_ended') === false, 'search does not call writing is_ended');
period_assert(strpos($search, 'evaluate_overall') === false, 'search does not call evaluate_overall');
period_assert(strpos($assessment, 'function evaluate_overall') !== false, 'certificate and roster evaluation remains');
period_assert(strpos($version, '2026122801') !== false, 'plugin version is 2026122801');
period_assert(strpos($upgrade, '2026122412') !== false, 'upgrade savepoint 2026122412 exists');
period_assert(strpos($upgrade, '2026122801') !== false, 'upgrade savepoint 2026122801 exists');

foreach (['en', 'zh_tw', 'zh_cn'] as $lang) {
    $strings = file_get_contents($root . '/lang/' . $lang . '/local_tm_certification.php');
    period_assert(strpos($strings, "\$string['session_period_format']") !== false, "lang $lang has session_period_format");
}

echo "\nPASS=$pass FAIL=$fail\n";
exit($fail > 0 ? 1 : 0);
