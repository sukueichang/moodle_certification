<?php
/**
 * Static regression checks for dashboard home/index unification (0.20.0).
 * Run without Moodle bootstrap from repo root:
 *   php tools/aicc_dashboard_unify_static_check.php
 */
$root = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'local_tm_certification';
$fail = 0;

function check(bool $ok, string $msg): void {
    global $fail;
    echo ($ok ? 'PASS' : 'FAIL') . ' ' . $msg . PHP_EOL;
    if (!$ok) {
        $fail++;
    }
}

$helper = file_get_contents($root . '/classes/dashboard_helper.php');
$index = file_get_contents($root . '/index.php');
$lib = file_get_contents($root . '/lib.php');
$js = file_get_contents($root . '/javascript/dashboard_shell.js');

check(strpos($helper, 'function dashboard_landing_url') !== false, 'dashboard_landing_url exists');
check(strpos($helper, 'function render_dashboard_work') !== false, 'render_dashboard_work exists');
check(strpos($helper, 'dashboard_open_full_link') === false, 'no full-dashboard header link in helper');
check(strpos($helper, "render_home_manage_body") === false, 'legacy home manage body removed');
check(strpos($helper, "render_home_examinee_body") === false, 'legacy home examinee body removed');
check(preg_match('/shell_nav_for_view[\s\S]*?dashboard_landing_url/', $helper) === 1, 'sidebar home uses landing URL');
check(strpos($helper, 'render_my_certificates_gallery') !== false, 'cert gallery retained');
check(strpos($index, 'redirect($landing)') !== false || strpos($index, 'redirect( $landing') !== false, 'index.php redirects to landing');
check(strpos($index, 'render_dashboard_work') === false, 'index.php does not re-render full body');
check(strpos($lib, 'dashboard_landing_url') !== false, 'lib navigation uses landing URL');
check(strpos($js, 'Must NOT add a second document') !== false
    || strpos($js, 'must NOT add a second document') !== false
    || strpos($js, 'This file must NOT add a second document') !== false, 'shell JS documents no double listener');
check(strpos($js, "document.addEventListener('click'") === false
    && strpos($js, 'document.addEventListener("click"') === false, 'no document click listener in shell JS');

echo PHP_EOL . ($fail === 0 ? 'ALL PASS' : "FAILURES=$fail") . PHP_EOL;
exit($fail === 0 ? 0 : 1);
