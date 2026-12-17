<?php
/**
 * Static checks for 0.29.8 focus-mode offset and shared panel width.
 *
 * Run: php tools/aicc_focus_panel_0298_test.php
 */

$root = dirname(__DIR__);
$plugin = $root . '/local_tm_certification';
$fail = 0;

function a0298_assert($cond, $msg) {
    global $fail;
    if ($cond) {
        echo "PASS  {$msg}\n";
    } else {
        echo "FAIL  {$msg}\n";
        $fail++;
    }
}

$version = file_get_contents($plugin . '/version.php');
$framecss = file_get_contents($plugin . '/styles/aicc_app_frame.css');
$frame = file_get_contents($plugin . '/classes/app_frame.php');
$lib = file_get_contents($plugin . '/lib.php');
$dashcss = file_get_contents($plugin . '/styles_dashboard.css');

a0298_assert(strpos($version, '0.29.9-AICC') !== false, 'release is 0.29.9-AICC');
a0298_assert(strpos($version, '2026121708') !== false, 'plugin version is 2026121708');
a0298_assert(strpos($framecss, 'body.aicc-plugin-page #nav-drawer') !== false, 'plugin chrome still hides the Moodle nav drawer');
a0298_assert(strpos($framecss, 'body.aicc-plugin-page .columnleft') !== false, 'plugin chrome hides the Classic left block column');
a0298_assert(strpos($framecss, 'body.aicc-plugin-page #page-content > #region-main-box') !== false, 'plugin chrome clears the Classic main-column flex basis');
a0298_assert(strpos($framecss, 'body.aicc-plugin-page.drawer-open-left') !== false, 'plugin chrome clears Boost drawer-open body margin');
a0298_assert(strpos($framecss, 'margin-left: 0 !important') !== false, 'hidden drawer no longer leaves a left body margin');
a0298_assert(strpos($frame, 'asset_url(') !== false && strpos($frame, 'aicc_app_frame.css') !== false,
    'frame stylesheet uses the cache-busted plugin asset URL');
a0298_assert(strpos($lib, '--aicc-nav-w:248px') === false, 'home critical CSS does not override the shared nav width token');
a0298_assert(strpos($dashcss, 'width: var(--aicc-nav-w)') !== false, 'dashboard nav still uses the shared width token');
a0298_assert(strpos($dashcss, 'box-sizing: border-box') !== false, 'shared nav keeps border-box sizing');
a0298_assert(strpos($frame, 'focus_mode::enabled()') !== false, 'focus mode still enters the shared chrome path');

echo $fail === 0 ? "ALL PASS\n" : "FAILURES {$fail}\n";
exit($fail === 0 ? 0 : 1);
