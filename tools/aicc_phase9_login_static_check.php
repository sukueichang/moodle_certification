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
check(preg_match("/release\\s*=\\s*'0\\.21\\.3-AICC'/", $ver) === 1, 'release 0.21.3-AICC');
check(strpos($login, 'mymoodle-dev') === false, 'no hardcoded test host in login.php');
check(is_file($root . '/classes/login_view.php'), 'shared login_view present');
check(strpos(file_get_contents($root . '/styles/login.css'), '100dvh') !== false, 'full-viewport login CSS');
check(strpos(file_get_contents($root . '/javascript/appearance_admin.js'), 'setPreviewMode') !== false, 'login preview mode switch');
$css = file_get_contents($root . '/styles/login.css');
check(strpos($css, 'login-preview-wrap') !== false && strpos($css, 'display: block !important') !== false, 'preview wrap uses !important show');
check(strpos($login, 'SESSION->lang') !== false, 'uses Moodle SESSION lang');
check(strpos($login, 'complete_user_login($user)') !== false
    && strpos($login, '$SESSION->lang = $loginlang') !== false, 're-applies SESSION lang after login');
check(strpos($login, 'set_user_preference') === false, 'no set_user_preference');
check(strpos($login, 'showqueryentry') !== false && strpos($login, 'showforgotentry') !== false, 'query/forgot gates split');
$view = file_get_contents($root . '/classes/login_view.php');
check(strpos($view, 'forgot_password.php') !== false, 'forgot links to Moodle native recovery');
check(strpos(file_get_contents($root . '/cli/emergency_restore_login.php'), 'alternateloginurl') !== false, 'emergency CLI intact');
$js = file_get_contents($root . '/javascript/aicc_login.js');
check(strpos($js, 'forgot.onclick') === false, 'forgot not bound to query modal');
echo ($fail ? "FAILURES=$fail\n" : "ALL PASS\n");
exit($fail ? 1 : 0);
