<?php
/**
 * Guard: AICC CSS must not force text fonts onto all descendants (breaks FA icons).
 *
 * Run: php tools/aicc_p4_icon_font_regression.php
 */

$root = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'local_tm_certification';
$files = [
    'styles_dashboard.css',
    'styles/design_system.css',
    'styles/ops_pages.css',
    'styles/student_pages.css',
    'styles/appearance_admin.css',
    'styles.css',
    'lib.php',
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

foreach ($files as $rel) {
    $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    check(is_file($path), "exists $rel");
    $src = file_get_contents($path);
    // Strip CSS/PHP comments before scanning for banned rules.
    $scode = preg_replace('!/\*.*?\*/!s', '', $src);
    $scode = preg_replace('!^[ \t]*//.*$!m', '', $scode);
    // Ban universal descendant font-family under AICC scopes.
    $bad = preg_match(
        '/\.(aicc-shell|aicc-scope|aicc-home-wrap)\s+\*\s*\{[^}]*font-family/is',
        $scode
    );
    check(!$bad, "$rel no .aicc-* * { font-family }");
}

$ds = file_get_contents($root . DIRECTORY_SEPARATOR . 'styles' . DIRECTORY_SEPARATOR . 'design_system.css');
check(strpos($ds, 'FontAwesome') !== false, 'design_system restores FontAwesome for .fa/.icon');
check(strpos($ds, 'Never use ".aicc-shell *"') !== false, 'design_system documents ban');

$dash = file_get_contents($root . DIRECTORY_SEPARATOR . 'styles_dashboard.css');
check(strpos($dash, '.aicc-shell *') === false || strpos($dash, 'Do NOT use .aicc-shell *') !== false,
    'styles_dashboard does not apply * font-family');

echo "\nSummary: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
