<?php
/**
 * Phase 6 Settings Center static + contract regression (U24–U29).
 *
 * Run: php tools/aicc_p6_settings_center_regression.php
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

$pages = [
    'settings_center' => 'admin/settings_center.php',
    'dashboard' => 'admin/settings_dashboard.php',
    'coursemap' => 'admin/settings_coursemap.php',
    'roles' => 'admin/settings_roles.php',
    'notify' => 'admin/settings_notify.php',
    'about' => 'admin/settings_about.php',
];

foreach ($pages as $key => $rel) {
    $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    check(is_file($path), "$rel exists");
    $src = file_get_contents($path);
    check(strpos($src, 'prepare_shell_page') !== false, "$rel prepare_shell_page");
    check(strpos($src, 'open_shell') !== false, "$rel open_shell");
    check(strpos($src, 'close_shell') !== false, "$rel close_shell");
    check(substr_count($src, 'open_shell') === substr_count($src, 'close_shell'), "$rel shell balanced");
    check(preg_match("/open_shell\\s*\\([\\s\\S]*?'{$key}'\\s*\\)/", $src) === 1,
        "$rel active key $key");
    check(strpos($src, 'btn btn-') === false, "$rel no bootstrap btn");
    check(strpos($src, 'generaltable') === false, "$rel no generaltable");
}

// Shared storage contracts.
$helper = file_get_contents($root . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'settings_center_helper.php');
check(strpos($helper, 'no second') !== false || strpos($helper, 'No second') !== false
    || strpos($helper, 'identical') !== false || strpos($helper, 'Same plugin config') !== false
    || strpos($helper, 'same plugin config') !== false,
    'helper documents shared config');
check(strpos($helper, 'NATIVE_DASHBOARD') !== false, 'native section constants present');

$dash = file_get_contents($root . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'settings_dashboard.php');
foreach (['dashboard_enabled', 'dashboard_show_manage', 'dashboard_show_instruct', 'dashboard_show_examinee'] as $k) {
    check(strpos($dash, $k) !== false || preg_match('/CFG_DASHBOARD/', $dash), "dashboard page references $k family");
}
check(strpos($dash, 'confirm_sesskey') !== false, 'dashboard save uses sesskey');
check(strpos($dash, 'site:config') !== false || strpos($dash, 'require_siteconfig') !== false, 'dashboard site:config gate');

$roles = file_get_contents($root . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'settings_roles.php');
check(strpos($roles, 'role_get_names') === false || strpos($roles, 'permissions_manager::role_options') !== false,
    'roles page uses permissions_manager::role_options (Moodle 3.10 safe)');
check(strpos($roles, 'role_fix_names(null, true)') === false, 'roles page no role_fix_names(null,true)');

// Native settings.php still registers admin_settingpage sections.
$settings = file_get_contents($root . DIRECTORY_SEPARATOR . 'settings.php');
foreach (['local_tm_certification_dashboard', 'local_tm_certification_coursemap',
    'local_tm_certification_roles', 'local_tm_certification_notify', 'local_tm_certification_about'] as $sec) {
    check(strpos($settings, $sec) !== false, "settings.php still registers $sec");
}

// admin_menu: settings_center + AICC URLs + kind setting for natives.
$menu = file_get_contents($root . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'admin_menu.php');
check(strpos($menu, 'settings_center') !== false, 'admin_menu has settings_center');
check(strpos($menu, 'settings_dashboard.php') !== false, 'admin_menu dashboard URL is AICC page');
check(strpos($menu, "'kind' => 'setting'") !== false || strpos($menu, '"kind" => "setting"') !== false
    || preg_match("/'kind'\\s*=>\\s*'setting'/", $menu), 'admin_menu keeps kind=setting for native registration');

// Shell includes GROUP_SETTINGS.
$dh = file_get_contents($root . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'dashboard_helper.php');
check(strpos($dh, 'GROUP_SETTINGS') !== false, 'shell_nav includes GROUP_SETTINGS');

// Appearance integrated into shell + settings center.
$app = file_get_contents($root . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'appearance.php');
check(strpos($app, 'settings_center.php') !== false, 'appearance links to settings center');
check(strpos($app, 'prepare_shell_page') !== false && strpos($app, 'open_shell') !== false
    && strpos($app, 'close_shell') !== false, 'appearance uses App Shell');
check(preg_match("/open_shell\\s*\\([\\s\\S]*?'appearance'\\s*\\)/", $app) === 1, 'appearance active key');

// CSS: no universal font-family on shell *
$css = file_get_contents($root . DIRECTORY_SEPARATOR . 'styles' . DIRECTORY_SEPARATOR . 'settings_pages.css');
check(preg_match('/\.aicc-shell\s*\*\s*\{[^}]*font-family/', $css) !== 1, 'settings CSS no universal font-family');

// Lang keys en + zh_tw
foreach (['en', 'zh_tw'] as $lang) {
    $langfile = $root . DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR . $lang . DIRECTORY_SEPARATOR . 'local_tm_certification.php';
    $ls = file_get_contents($langfile);
    foreach (['nav_settings_center', 'settings_shared_storage_hint', 'settings_open_moodle_native'] as $key) {
        check(strpos($ls, "['$key']") !== false, "$lang has $key");
    }
}

echo "\nSummary: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
