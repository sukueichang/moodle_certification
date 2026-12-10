<?php
/**
 * Static regression checks for AICC Phase 4 UI wrap (no Moodle bootstrap).
 *
 * Run: php tools/aicc_p4_ui_static_regression.php
 */

$root = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'local_tm_certification';
$pages = [
    'apply.php',
    'admin/sessions.php',
    'admin/edit_session.php',
    'admin/review.php',
    'admin/enrol.php',
    'admin/roster.php',
    'admin/practical_scores.php',
    'admin/rollcall_qr.php',
    'admin/cert_batch.php',
    'admin/cert_batch_site.php',
];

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

foreach ($pages as $rel) {
    $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    check(is_file($path), "exists $rel");
    $src = file_get_contents($path);
    check(strpos($src, 'prepare_shell_page') !== false, "$rel prepare_shell_page");
    check(strpos($src, 'open_shell') !== false, "$rel open_shell");
    check(strpos($src, 'close_shell') !== false, "$rel close_shell");
    check(!preg_match('/\bbtn\s+btn-/', $src), "$rel no bootstrap btn btn-*");
    check(strpos($src, 'generaltable') === false, "$rel no generaltable");
    // Rough balance of open/close calls in source (branches may differ).
    $opens = substr_count($src, 'open_shell(');
    $closes = substr_count($src, 'close_shell(');
    check($opens > 0 && $closes >= $opens, "$rel open($opens) close($closes) balanced enough");
}

$helper = $root . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'dashboard_helper.php';
$hs = file_get_contents($helper);
check(strpos($hs, 'function render_data_table') !== false, 'helper render_data_table');
check(strpos($hs, 'function render_confirm_panel') !== false, 'helper render_confirm_panel');
check(strpos($hs, 'function render_stepper') !== false, 'helper render_stepper');
check(strpos($hs, 'ops_pages.css') !== false, 'helper loads ops_pages.css');

$css = $root . DIRECTORY_SEPARATOR . 'styles' . DIRECTORY_SEPARATOR . 'ops_pages.css';
check(is_file($css), 'ops_pages.css exists');

$roster = file_get_contents($root . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'roster.php');
check(strpos($roster, "'confirmremove' => 1") !== false, 'roster confirmremove=1 retained');
check(strpos($roster, 'render_confirm_panel') !== false, 'roster uses confirm panel');

$enrol = file_get_contents($root . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'enrol.php');
check(strpos($enrol, 'render_stepper') !== false, 'enrol stepper');
check(strpos($enrol, "'submitbutton'") !== false || strpos($enrol, '"submitbutton"') !== false, 'enrol submitbutton');

echo "\nSummary: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
