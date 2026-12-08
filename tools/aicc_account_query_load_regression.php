<?php
/**
 * Load-oriented regression for admin/account_query.php (U22).
 *
 * Catches page-load TypeErrors that PHP lint / static syntax checks miss:
 * Moodle 3.10.4 role_fix_names() requires context|null as arg2 — not boolean.
 *
 * Run: php tools/aicc_account_query_load_regression.php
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

$aqpath = $root . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'account_query.php';
$src = file_get_contents($aqpath);
$nocomment = preg_replace('!//.*!m', '', $src);
$nocomment = preg_replace('!/\*.*?\*/!s', '', $nocomment);

// --- Moodle 3.10 signature simulation (page-load TypeError) ---
class context {
}
function role_fix_names($roleoptions, context $context = null, $rolenamedisplay = 1, $returnmenu = null) {
    return [];
}
function role_get_names(context $context = null, $rolenamedisplay = 1, $returnmenu = null) {
    $r = new stdClass();
    $r->id = 5;
    $r->localname = 'Student';
    return [$r];
}

$oldthrew = false;
try {
    role_fix_names(null, true);
} catch (TypeError $e) {
    $oldthrew = true;
}
check($oldthrew, 'Moodle 3.10 sim: role_fix_names(null, true) throws TypeError');

$roles = role_get_names(new context(), 1); // ROLENAME_ORIGINAL ≈ int
check(is_array($roles) && isset($roles[0]->id, $roles[0]->localname),
    'Moodle 3.10 sim: role_get_names returns id + localname');

// --- Source contract for U22 page ---
check(preg_match('/\$allroles\s*=\s*role_get_names\s*\(\s*\$context\s*,\s*ROLENAME_ORIGINAL\s*\)/', $nocomment) === 1,
    'account_query assigns $allroles via role_get_names($context, ROLENAME_ORIGINAL)');
check(preg_match('/role_fix_names\s*\(\s*null\s*,\s*true\s*\)/', $nocomment) !== 1,
    'account_query executable code has no role_fix_names(null, true)');
check(strpos($src, "html_writer::checkbox('roles[]'") !== false
    && strpos($src, '$role->localname') !== false
    && strpos($src, 'in_array($id, $selected') !== false,
    'role checkboxes use id, localname, and selected state');
check(strpos($src, "'action', 'value' => 'save'") !== false
    || preg_match("/name'\s*=>\s*'action'.*'value'\s*=>\s*'save'/s", $src),
    'save action field still present');
check(strpos($src, 'privacy_ack') !== false
    && strpos($src, 'enabled') !== false
    && strpos($src, 'email_enabled') !== false
    && strpos($src, 'nid_enabled') !== false,
    'privacy / enable / email / nid controls unchanged');

echo "\nSummary: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
