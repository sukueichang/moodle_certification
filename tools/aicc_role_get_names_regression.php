<?php
/**
 * Guard Moodle 3.10-compatible role_get_names / role_fix_names usage.
 *
 * Moodle 3.10.4 signatures (lib/accesslib.php):
 *   role_get_names(context $context = null, $rolenamedisplay = ROLENAME_ALIAS, $returnmenu = null)
 *   role_fix_names($roleoptions, context $context = null, $rolenamedisplay = ROLENAME_ALIAS, $returnmenu = null)
 *
 * Forbidden: role_get_names(null, true) — boolean is NOT a valid arg2 (context for role_fix_names
 * or int display mode for role_get_names); causes TypeError on page load.
 *
 * Run: php tools/aicc_role_get_names_regression.php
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

$rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
$files = [];
foreach ($rii as $file) {
    if ($file->isFile() && substr($file->getFilename(), -4) === '.php') {
        $files[] = $file->getPathname();
    }
}

$badget = '/role_get_names\s*\(\s*null\s*,\s*true\s*\)/i';
$badfixnulltrue = '/role_fix_names\s*\(\s*null\s*,\s*true\s*\)/i';
$badfixboolctx = '/role_fix_names\s*\(\s*[^,]+,\s*(true|false)\s*[,)]/i';
$foundget = 0;

foreach ($files as $path) {
    $raw = file_get_contents($path);
    // Strip comments so documentation of the forbidden pattern does not false-fail.
    $src = preg_replace('!//.*!m', '', $raw);
    $src = preg_replace('!/\*.*?\*/!s', '', $src);
    $rel = str_replace($root . DIRECTORY_SEPARATOR, '', $path);
    if (preg_match($badget, $src)) {
        check(false, "$rel forbids role_get_names(null, true)");
    }
    if (preg_match($badfixnulltrue, $src)) {
        check(false, "$rel forbids role_fix_names(null, true)");
    }
    if (preg_match_all('/role_get_names\s*\(/', $src, $m)) {
        $foundget += count($m[0]);
        if (preg_match('/role_get_names\s*\(\s*[^,]+,\s*(true|false)\s*[,)]/', $src)) {
            check(false, "$rel role_get_names arg2 must not be boolean");
        } else {
            check(true, "$rel role_get_names call(s) look Moodle-3.10 safe");
        }
    }
    if (preg_match('/role_fix_names\s*\(/', $src)) {
        if (preg_match($badfixboolctx, $src)) {
            check(false, "$rel role_fix_names must not pass boolean as context (arg2)");
        } else {
            check(true, "$rel role_fix_names call(s) look safe");
        }
    }
}

check($foundget >= 1, "at least one role_get_names usage scanned ($foundget)");

// account_query must use system context + ROLENAME_ORIGINAL (or alias).
$aq = file_get_contents($root . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'account_query.php');
check(strpos($aq, 'role_get_names($context, ROLENAME_ORIGINAL)') !== false
    || strpos($aq, 'role_get_names(context_system::instance()') !== false
    || preg_match('/role_get_names\s*\(\s*\$context\s*,\s*ROLENAME_/', $aq),
    'account_query.php uses context + ROLENAME_*');
check(strpos($aq, 'role_get_names(null, true)') === false, 'account_query.php no longer has null,true');

// permissions_manager reference implementation.
$pm = file_get_contents($root . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'permissions_manager.php');
check(strpos($pm, 'role_get_names(\\context_system::instance(), ROLENAME_ORIGINAL)') !== false
    || strpos($pm, 'role_get_names(\context_system::instance(), ROLENAME_ORIGINAL)') !== false
    || preg_match('/role_get_names\s*\(\s*\\\\?context_system::instance\(\)\s*,\s*ROLENAME_ORIGINAL/', $pm),
    'permissions_manager::role_options uses context_system + ROLENAME_ORIGINAL');

echo "\nSummary: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
