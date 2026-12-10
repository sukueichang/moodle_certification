<?php
/**
 * Phase 7 full-site engineering regression orchestrator.
 *
 * Combines prior guards + shell coverage + settings dual-path + anti-regression.
 * Does NOT claim live Moodle site acceptance (see PENDING_SITE docs).
 *
 * Run: php tools/aicc_p7_full_site_regression.php
 */

$tools = dirname(__FILE__);
$root = dirname($tools) . DIRECTORY_SEPARATOR . 'local_tm_certification';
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

function run_tool(string $script): void {
    global $fail, $pass, $tools;
    $path = $tools . DIRECTORY_SEPARATOR . $script;
    check(is_file($path), "tool exists: $script");
    if (!is_file($path)) {
        return;
    }
    exec('php ' . escapeshellarg($path) . ' 2>&1', $out, $code);
    $summary = '';
    foreach ($out as $line) {
        if (stripos($line, 'Summary:') !== false) {
            $summary = trim($line);
        }
    }
    check($code === 0, "$script exit 0" . ($summary !== '' ? " ($summary)" : ''));
}

echo "=== Nested suites ===\n";
run_tool('aicc_p4_icon_font_regression.php');
run_tool('aicc_role_get_names_regression.php');
run_tool('aicc_account_query_load_regression.php');
run_tool('aicc_p5_ui_static_regression.php');
run_tool('aicc_p6_settings_center_regression.php');
run_tool('aicc_shell_toggle_regression.php');

echo "\n=== Shell coverage ===\n";
$mustshell = [
    'index.php',
    'apply.php',
    'my_certificates.php',
    'my_result.php',
    'checkin.php',
    'admin/sessions.php',
    'admin/edit_session.php',
    'admin/review.php',
    'admin/venues.php',
    'admin/instructors.php',
    'admin/assess_components.php',
    'admin/enrol.php',
    'admin/roster.php',
    'admin/practical_scores.php',
    'admin/rollcall_qr.php',
    'admin/cert_batch.php',
    'admin/cert_batch_site.php',
    'admin/legacy_name_migrate.php',
    'admin/account_query.php',
    'admin/nationalid_backfill.php',
    'admin/appearance.php',
    'admin/settings_center.php',
    'admin/settings_dashboard.php',
    'admin/settings_coursemap.php',
    'admin/settings_roles.php',
    'admin/settings_notify.php',
    'admin/settings_about.php',
];

foreach ($mustshell as $rel) {
    $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    check(is_file($path), "$rel exists");
    if (!is_file($path)) {
        continue;
    }
    $src = file_get_contents($path);
    $shelled = (strpos($src, 'open_shell') !== false && strpos($src, 'close_shell') !== false)
        || ($rel === 'index.php' && strpos($src, 'aicc-shell') !== false);
    check($shelled, "$rel shelled");
}

echo "\n=== Anti-regression guards ===\n";
$rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
$badfont = 0;
$badrole = 0;
foreach ($rii as $file) {
    if (!$file->isFile()) {
        continue;
    }
    $name = $file->getFilename();
    $path = $file->getPathname();
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, ['php', 'css', 'js'], true)) {
        continue;
    }
    $raw = file_get_contents($path);
    $src = preg_replace('!//.*!m', '', $raw);
    $src = preg_replace('!/\*.*?\*/!s', '', $src);
    if (preg_match('/\.aicc-(?:shell|scope)\s+\*\s*\{[^}]*font-family/', $src)) {
        $badfont++;
        check(false, 'forbidden universal font-family: ' . str_replace($root . DIRECTORY_SEPARATOR, '', $path));
    }
    if ($ext === 'php' && preg_match('/role_fix_names\s*\(\s*null\s*,\s*true\s*\)/', $src)) {
        $badrole++;
        check(false, 'forbidden role_fix_names(null,true): ' . str_replace($root . DIRECTORY_SEPARATOR, '', $path));
    }
}
check($badfont === 0, 'no .aicc-shell/scope * font-family rules');
check($badrole === 0, 'no role_fix_names(null, true) in executable code');

echo "\n=== Dual settings path ===\n";
$settings = file_get_contents($root . DIRECTORY_SEPARATOR . 'settings.php');
$menu = file_get_contents($root . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'admin_menu.php');
check(strpos($settings, 'admin_settingpage') !== false, 'Moodle native admin_settingpage retained');
check(strpos($menu, 'settings_dashboard.php') !== false, 'AICC dashboard settings URL registered');
check(is_file($root . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'settings_dashboard.php'), 'AICC dashboard page present');

echo "\n=== Appearance / DS injection ===\n";
$lib = file_get_contents($root . DIRECTORY_SEPARATOR . 'lib.php');
check(strpos($lib, 'appearance_manager') !== false, 'lib injects appearance_manager');
check(strpos($lib, 'design_system.css') !== false || strpos($lib, 'aicc-appearance-vars') !== false
    || file_exists($root . DIRECTORY_SEPARATOR . 'styles' . DIRECTORY_SEPARATOR . 'design_system.css'),
    'design system asset present');

echo "\n=== Version label ===\n";
$ver = file_get_contents($root . DIRECTORY_SEPARATOR . 'version.php');
check(preg_match("/release\\s*=\\s*'[^']*AICC'/", $ver) === 1, 'release labelled AICC');

echo "\nSummary: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
