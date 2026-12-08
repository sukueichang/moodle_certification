<?php
/**
 * Static regression for AICC Phase 5 admin tools UI wrap (no Moodle bootstrap).
 *
 * Run: php tools/aicc_p5_ui_static_regression.php
 */

$root = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'local_tm_certification';
$pages = [
    'admin/venues.php' => ['key' => 'venues', 'gates' => ['user_can_manage']],
    'admin/instructors.php' => ['key' => 'instructors', 'gates' => ['user_can_manage']],
    'admin/assess_components.php' => ['key' => 'assess', 'gates' => ['user_can_manage']],
    'admin/legacy_name_migrate.php' => ['key' => 'legacy_migrate', 'gates' => ['user_can_manage', 'confirm_sesskey']],
    'admin/account_query.php' => ['key' => 'account_query', 'gates' => ['moodle/site:config', 'confirm_sesskey', 'privacy']],
    'admin/nationalid_backfill.php' => ['key' => 'nationalid_backfill', 'gates' => ['user_can_manage', 'confirm_sesskey']],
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

foreach ($pages as $rel => $meta) {
    $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    check(is_file($path), "exists $rel");
    $src = file_get_contents($path);
    check(strpos($src, 'prepare_shell_page') !== false, "$rel prepare_shell_page");
    check(strpos($src, 'open_shell') !== false, "$rel open_shell");
    check(strpos($src, 'close_shell') !== false, "$rel close_shell");
    check(!preg_match('/\bbtn\s+btn-/', $src), "$rel no bootstrap btn btn-*");
    check(strpos($src, 'generaltable') === false, "$rel no generaltable");
    $opens = substr_count($src, 'open_shell(');
    $closes = substr_count($src, 'close_shell(');
    check($opens > 0 && $closes >= $opens, "$rel open($opens)/close($closes)");
    check(strpos($src, "'" . $meta['key'] . "'") !== false || strpos($src, '"' . $meta['key'] . '"') !== false,
        "$rel activekey {$meta['key']}");
    foreach ($meta['gates'] as $g) {
        check(stripos($src, $g) !== false, "$rel gate `$g`");
    }
}

// Icon font ban still holds across CSS.
$cssfiles = [
    'styles_dashboard.css',
    'styles/design_system.css',
    'styles/ops_pages.css',
];
foreach ($cssfiles as $rel) {
    $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    $src = preg_replace('!/\*.*?\*/!s', '', file_get_contents($path));
    $bad = preg_match('/\.(aicc-shell|aicc-scope)\s+\*\s*\{[^}]*font-family/is', $src);
    check(!$bad, "$rel no universal font-family on *");
}
$ds = file_get_contents($root . DIRECTORY_SEPARATOR . 'styles' . DIRECTORY_SEPARATOR . 'design_system.css');
check(strpos($ds, 'FontAwesome') !== false, 'FA icon restore present');

echo "\nSummary: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
