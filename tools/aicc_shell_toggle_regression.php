<?php
/**
 * Regression + contract checks for App Shell sidebar toggle (0.18.2+).
 *
 * Runtime evidence lives in tools/aicc_shell_toggle_runtime_harness.html
 * and docs/aicc/TEST_EVIDENCE_RC_HOTFIX_SHELL_TOGGLE.md.
 *
 * Run: php tools/aicc_shell_toggle_regression.php
 */

$root = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'local_tm_certification';
$fail = 0;
$pass = 0;

function check(bool $ok, string $msg): void {
    global $fail, $pass;
    if ($ok) {
        echo "[PASS] $msg\n";
        $pass++;
    } else {
        echo "[FAIL] $msg\n";
        $fail++;
    }
}

$js = file_get_contents($root . DIRECTORY_SEPARATOR . 'javascript' . DIRECTORY_SEPARATOR . 'dashboard_shell.js');
$dh = file_get_contents($root . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'dashboard_helper.php');
$css = file_get_contents($root . DIRECTORY_SEPARATOR . 'styles_dashboard.css');
$lib = file_get_contents($root . DIRECTORY_SEPARATOR . 'lib.php');
$index = file_get_contents($root . DIRECTORY_SEPARATOR . 'index.php');

check(strpos($dh, 'shell_toggle_bootstrap_script') !== false, 'helper exposes inline bootstrap');
check(strpos($dh, 'shell_toggle_bootstrap_script()') !== false
    || strpos($dh, 'self::shell_toggle_bootstrap_script()') !== false, 'open_shell/home emit bootstrap');
check(strpos($dh, 'toggleFrom(this)') !== false, 'button has inline onclick fallback');
check(strpos($dh, 'shell_js_url') !== false, 'cache-busted shell_js_url helper');
check(strpos($dh, "'v' => \$ver") !== false || strpos($dh, "'v'") !== false, 'JS URL includes version param');

check(strpos($js, 'version: 2') !== false || strpos($js, 'version:2') !== false, 'external JS API version 2');
check(strpos($js, 'toggleFrom') !== false, 'external JS has toggleFrom');
check(strpos($js, 'diagnose') !== false, 'external JS has diagnose() for Owner console');
check(strpos($js, 'MutationObserver') === false, 'no MutationObserver (avoid unproven complexity)');
check(strpos($dh, "clickBound:'onclick'") !== false || strpos($dh, 'clickBound:\'onclick\'') !== false
    || strpos($dh, 'button onclick only') !== false || strpos($dh, 'Click path = button onclick only') !== false,
    'inline bootstrap documents onclick-only (no double-bind)');
check(strpos($js, "addEventListener('click'") === false
    && strpos($js, 'addEventListener("click"') === false,
    'external JS does not add document click listener (prevents double toggle)');

check(strpos($css, 'is-collapsed .aicc-shell__nav') !== false
    && strpos($css, '!important') !== false, 'collapsed nav width uses !important vs Theme');
check(strpos($css, 'z-index: 2') !== false || strpos($css, 'z-index:2') !== false, 'nav z-index above main');
check(strpos($css, 'is-collapsed .aicc-shell__menu') !== false
    && strpos($css, 'display: none') !== false, 'mobile collapsed hides menu (visible affordance)');

check(strpos($index, 'shell_toggle_bootstrap_script') !== false, 'index.php emits bootstrap');
check(strpos($index, 'shell_js_url') !== false, 'index.php uses cache-busted JS URL');
check(strpos($lib, 'shell_js_url') !== false, 'home injection uses cache-busted JS URL');

$harness = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'tools' . DIRECTORY_SEPARATOR . 'aicc_shell_toggle_runtime_harness.html';
check(is_file($harness), 'runtime harness HTML present');

echo "\nSummary: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
