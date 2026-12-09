<?php
/**
 * Static checks for Phase 9 login delivery.
 *   php tools/aicc_phase9_login_static_check.php
 */
$root = dirname(__DIR__) . '/local_tm_certification';
$fail = 0;
function check($ok, $msg) {
    global $fail;
    echo ($ok ? 'PASS' : 'FAIL') . " $msg\n";
    if (!$ok) {
        $fail++;
    }
}
$login = file_get_contents($root . '/login.php');
$mgr = file_get_contents($root . '/classes/login_page_manager.php');
$ver = file_get_contents($root . '/version.php');
check(strpos($login, 'authenticate_user_login') !== false, 'uses core authenticate_user_login');
check(strpos($login, 'get_login_token') !== false, 'uses login token');
check(strpos($login, 'complete_user_login') !== false, 'uses complete_user_login');
check(strpos($mgr, 'alternateloginurl') !== false, 'manages alternateloginurl');
check(strpos($mgr, "CFG_ENABLED = 'aicc_custom_login_enabled'") !== false, 'enable flag key');
check(is_file($root . '/cli/emergency_restore_login.php'), 'emergency CLI present');
check(is_file($root . '/javascript/aicc_login.js'), 'login JS present');
check(preg_match("/release\\s*=\\s*'0\\.21\\.0-AICC'/", $ver) === 1, 'release 0.21.0-AICC');
check(strpos($login, 'mymoodle-dev') === false && strpos($login, 'https://') === false, 'no hardcoded site host in login.php');
echo ($fail ? "FAILURES=$fail\n" : "ALL PASS\n");
exit($fail ? 1 : 0);
