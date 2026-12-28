<?php
/**
 * Static checks for R07 instructor certification sessions.
 *
 * Run: php tools/aicc_p3_instructor_session_static_check.php
 */

$root = dirname(__DIR__) . '/local_tm_certification';
$fail = 0;
$pass = 0;
function p3_assert($ok, $label) {
    global $fail, $pass;
    if ($ok) {
        $pass++;
        echo "PASS  $label\n";
    } else {
        $fail++;
        echo "FAIL  $label\n";
    }
}

$install = file_get_contents($root . '/db/install.xml');
$upgrade = file_get_contents($root . '/db/upgrade.php');
$edit = file_get_contents($root . '/admin/edit_session.php');
$roster = file_get_contents($root . '/admin/roster.php');
$enrol = file_get_contents($root . '/classes/enrolment_manager.php');
$helper = file_get_contents($root . '/classes/instructor_cert_helper.php');
$session = file_get_contents($root . '/classes/session_manager.php');

p3_assert(strpos($install, 'NAME="sessionkind"') !== false, 'sessions store sessionkind');
p3_assert(strpos($install, 'NAME="teachstatus"') !== false, 'enrols store teachstatus');
p3_assert(strpos($upgrade, '2026122302') !== false, 'upgrade savepoint 2026122302 exists');
p3_assert(strpos($edit, 'session_kind_instructor') !== false, 'admin session form offers instructor class');
p3_assert(strpos($session, 'error_session_instructor_kind_admin_only') !== false, 'non-admin cannot create instructor class');
p3_assert(strpos($session, 'error_session_instructor_advanced_forbidden') !== false
    || strpos($helper, 'error_session_instructor_advanced_forbidden') !== false,
    'advanced instructor class is rejected');
p3_assert(strpos($enrol, 'ensure_instructor_role') !== false, 'instructor-cert roster grants instructor role');
p3_assert(strpos($enrol, 'must not reset an existing instructor password') !== false,
    'existing instructor-cert accounts skip password reset');
p3_assert(strpos($roster, 'save_teaching_result') !== false, 'roster can save teaching result');
p3_assert(strpos($helper, 'maybe_grant_qualification') !== false, 'qualification grant helper exists');
p3_assert(strpos($helper, 'evaluate_overall') !== false, 'grant still requires exam pass');

foreach (['en', 'zh_tw', 'zh_cn'] as $lang) {
    $strings = file_get_contents($root . '/lang/' . $lang . '/local_tm_certification.php');
    p3_assert(strpos($strings, "\$string['session_kind_instructor']") !== false, "lang $lang has instructor session kind");
    p3_assert(strpos($strings, "\$string['teach_pass']") !== false, "lang $lang has teaching pass label");
}

echo "\nPASS=$pass FAIL=$fail\n";
exit($fail > 0 ? 1 : 0);
