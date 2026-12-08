<?php
/**
 * Regression: App Shell sidebar toggle must work on first paint (shared JS).
 *
 * Guards against:
 * - Per-element bind that dies when home injection moves DOM
 * - Duplicate script init without a single window.AICC_DASH_SHELL guard
 * - Missing document-level click delegation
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
check(strpos($js, 'AICC_DASH_SHELL') !== false, 'exposes window.AICC_DASH_SHELL');
check(strpos($js, "addEventListener('click'") !== false
    || strpos($js, 'addEventListener("click"') !== false, 'registers click listener');
check(strpos($js, 'closest') !== false && strpos($js, 'aicc-shell__toggle') !== false,
    'uses event delegation via closest(.aicc-shell__toggle)');
check(strpos($js, 'api.bound') !== false || strpos($js, 'bound: true') !== false
    || strpos($js, 'bound:true') !== false, 'guards against duplicate init');
check(strpos($js, 'MutationObserver') !== false, 'observes late-injected shells');
check(strpos($js, 'localStorage') !== false && strpos($js, 'aicc_dash_shell_collapsed') !== false,
    'persists collapse in localStorage');
check(strpos($js, 'getElementById(toggleId)') === false
    && strpos($js, "getElementById('aicc-shell-toggle')") === false,
    'no longer depends solely on per-id element bind');

$dh = file_get_contents($root . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'dashboard_helper.php');
check(strpos($dh, 'js_init_code') !== false && strpos($dh, 'AICC_DASH_SHELL') !== false,
    'prepare_shell_page refreshes shell after Moodle JS');
check(strpos($dh, 'aicc-shell__toggle-label') !== false, 'toggle uses label span');

$lib = file_get_contents($root . DIRECTORY_SEPARATOR . 'lib.php');
check(strpos($lib, 'AICC_DASH_SHELL.refresh') !== false
    || strpos($lib, 'refreshShell') !== false, 'home injection refreshes after DOM move');

$index = file_get_contents($root . DIRECTORY_SEPARATOR . 'index.php');
check(strpos($index, 'AICC_DASH_SHELL') !== false, 'index.php refreshes shell after load');

// Simulate delegation contract in PHP-less JS shape (static).
check(preg_match('/function onToggleClick/', $js) === 1 || strpos($js, 'onToggleClick') !== false
    || (strpos($js, 'closest') !== false && strpos($js, 'is-collapsed') !== false),
    'toggle handler toggles is-collapsed');

echo "\nSummary: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
