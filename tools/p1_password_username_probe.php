<?php
/**
 * P1-D probe: password / username write paths on Moodle 3.10.4 core (ISOLATED QA ONLY).
 *
 * Verifies (runtime, throwaway users, cleaned up at the end):
 *   A. TM-local password change flow needs no peer (AICC) — "peer down" simulated.
 *   B. admin/tool/uploaduser password path: direct DB hash write vs auth->user_update_password.
 *   C. uploaduser username rename / auth-change paths and which events they fire.
 *
 * Usage (PHP 7.2 required, same as Moodle 3.10):
 *   D:\aicc-moodle-qa\runtime\php72\php.exe tools\p1_password_username_probe.php --moodle=D:\aicc-moodle-qa\moodle
 *
 * Safety: refuses to run unless wwwroot is 127.0.0.1/localhost and dbname starts with "moodle0".
 * No product plugin code is touched. Never run against production.
 */

define('CLI_SCRIPT', true);

$moodle = null;
foreach ($argv as $a) {
    if (strpos($a, '--moodle=') === 0) {
        $moodle = substr($a, 9);
    }
}
if (!$moodle || !is_file($moodle . '/config.php')) {
    fwrite(STDERR, "Need --moodle=<path to QA moodle root>\n");
    exit(2);
}
require $moodle . '/config.php';
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->libdir . '/authlib.php');

if (!preg_match('~^https?://(127\.0\.0\.1|localhost)~', $CFG->wwwroot) || strpos($CFG->dbname, 'moodle0') !== 0) {
    fwrite(STDERR, "REFUSED: not an isolated QA site ({$CFG->wwwroot} / {$CFG->dbname})\n");
    exit(3);
}

$results = [];
function rec($id, $status, $detail) {
    global $results;
    $results[] = [$id, $status, $detail];
    echo sprintf("%-8s %-8s %s\n", $id, $status, $detail);
}
function ok($c) {
    return $c ? 'PASS' : 'FAIL';
}

/** Count logged events for a user since $since (flushes the log buffer first). */
function evcount($userid, $eventname, $since) {
    global $DB;
    get_log_manager()->dispose();
    $sql = "SELECT COUNT(1) FROM {logstore_standard_log}
             WHERE eventname = :e AND timecreated >= :t AND (objectid = :u1 OR relateduserid = :u2)";
    return (int)$DB->count_records_sql($sql, ['e' => $eventname, 't' => $since, 'u1' => $userid, 'u2' => $userid]);
}

function mkuser($username, $auth, $password) {
    global $DB, $CFG;
    $u = new stdClass();
    $u->username = $username;
    $u->auth = $auth;
    $u->confirmed = 1;
    $u->mnethostid = $CFG->mnet_localhost_id;
    $u->firstname = 'P1D';
    $u->lastname = 'Probe';
    $u->email = $username . '@example.test';
    $u->password = '';
    $id = user_create_user($u, false, false);
    $DB->set_field('user', 'password', hash_internal_user_password($password), ['id' => $id]);
    return $DB->get_record('user', ['id' => $id], '*', MUST_EXIST);
}

function run_upload($csv, array $opts) {
    global $CFG;
    $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'p1d_' . uniqid() . '.csv';
    file_put_contents($tmp, $csv);
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($CFG->dirroot . '/admin/tool/uploaduser/cli/uploaduser.php')
        . ' --file=' . escapeshellarg($tmp);
    foreach ($opts as $k => $v) {
        $cmd .= ' --' . $k . '=' . escapeshellarg((string)$v);
    }
    $out = [];
    exec($cmd . ' 2>&1', $out, $rc);
    @unlink($tmp);
    return implode("\n", $out);
}

$stamp = time();
$suffix = substr(md5((string)$stamp), 0, 6);
$created = [];
$pw1 = 'Aa1!probe-old-' . $suffix;
$pw2 = 'Aa1!probe-new-' . $suffix;
$pw3 = 'Aa1!probe-csv-' . $suffix;

echo "== P1-D probe  Moodle {$CFG->release}  PHP " . PHP_VERSION . "  site {$CFG->wwwroot}  db {$CFG->dbname}\n";

// ---------------------------------------------------------------- A. peer-down local password change
// Simulate "peer down": dead HTTP proxy + recording stream wrappers for http/https.
$CFG->proxyhost = '127.0.0.1';
$CFG->proxyport = 9;
$CFG->proxytype = 'HTTP';
$GLOBALS['p1d_outbound'] = 0;
class p1d_recorder {
    public $context;
    public function stream_open($p, $m, $o, &$op) {
        $GLOBALS['p1d_outbound']++;
        return false;
    }
    public function url_stat($p, $f) {
        $GLOBALS['p1d_outbound']++;
        return false;
    }
}
@stream_wrapper_unregister('http');
@stream_wrapper_unregister('https');
stream_wrapper_register('http', 'p1d_recorder');
stream_wrapper_register('https', 'p1d_recorder');

foreach (['manual', 'email'] as $authname) {
    $u = mkuser("p1d_a_{$authname}_{$suffix}", $authname, $pw1);
    $created[] = $u->id;
    $t0 = time();
    // Exactly the call sequence of login/change_password.php:114-132 (also login/lib.php:286, user/editadvanced.php:223).
    $userauth = get_auth_plugin($u->auth);
    $r = $userauth->user_update_password($u, $pw2);
    user_add_password_history($u->id, $pw2);
    login_unlock_account($u);
    $fresh = $DB->get_record('user', ['id' => $u->id]);
    $good = $r === true && password_verify($pw2, $fresh->password) && !password_verify($pw1, $fresh->password);
    $evt = evcount($u->id, '\core\event\user_password_updated', $t0);
    rec("A1-$authname", ok($good && $GLOBALS['p1d_outbound'] === 0),
        "local change via auth->user_update_password OK={$r}; new hash verifies={$good}; outbound attempts={$GLOBALS['p1d_outbound']}; user_password_updated events={$evt}");
}

// A3 auth capability matrix (no connection is opened by these getters).
foreach (['manual', 'email', 'ldap', 'nologin'] as $an) {
    $ap = get_auth_plugin($an);
    rec("A3-$an", 'INFO', 'is_internal=' . var_export($ap->is_internal(), true)
        . ' prevent_local_passwords=' . var_export($ap->prevent_local_passwords(), true)
        . ' can_change_password=' . var_export($ap->can_change_password(), true));
}

// A4 no network I/O symbols inside the local password-write functions.
$funcs = ['update_internal_user_password', 'hash_internal_user_password', 'user_add_password_history', 'login_unlock_account'];
$bad = [];
foreach ($funcs as $fn) {
    $rf = new ReflectionFunction($fn);
    $src = implode('', array_slice(file($rf->getFileName()), $rf->getStartLine() - 1, $rf->getEndLine() - $rf->getStartLine() + 1));
    if (preg_match('/\b(curl|download_file_content|file_get_contents\s*\(\s*[\'"]https?|fsockopen|soap|xmlrpc)\b/i', $src)) {
        $bad[] = $fn;
    }
}
foreach (['/auth/manual/auth.php', '/auth/email/auth.php', '/login/change_password.php'] as $f) {
    if (preg_match('/\b(curl|download_file_content|fsockopen|xmlrpc)\b/i', file_get_contents($CFG->dirroot . $f))) {
        $bad[] = $f;
    }
}
rec('A4', ok(!$bad), 'network symbols in local password-write path: ' . ($bad ? implode(',', $bad) : 'none'));

// A5 observers present in QA for user events (post-write only).
$obs = \core\event\manager::get_all_observers();
foreach (['\core\event\user_password_updated', '\core\event\user_updated'] as $en) {
    $names = [];
    foreach (($obs[$en] ?? []) as $o) {
        $names[] = is_object($o) ? (isset($o->callable) ? json_encode($o->callable) : get_class($o)) : json_encode(is_array($o) && isset($o['callable']) ? $o['callable'] : $o);
    }
    rec('A5', 'INFO', "$en observers: " . ($names ? json_encode($names) : 'none'));
}

// ---------------------------------------------------------------- B. user_update_user has no pre-write hook
$rf = new ReflectionFunction('user_update_user');
$lines = array_slice(file($rf->getFileName()), $rf->getStartLine() - 1, $rf->getEndLine() - $rf->getStartLine() + 1);
$before = '';
foreach ($lines as $i => $l) {
    if (strpos($l, '$DB->update_record') !== false) {
        break;
    }
    $before .= $l;
}
$hooks = preg_match('/(get_plugins_with_function|plugin_callback|component_callback|->trigger\(|get_auth_plugin)/', $before);
rec('B1', ok(!$hooks), 'user_update_user() before $DB->update_record: plugin/auth/event hook calls found=' . ($hooks ? 'YES' : 'none')
    . ' (file ' . str_replace($CFG->dirroot, '', $rf->getFileName()) . ':' . $rf->getStartLine() . ')');

// ---------------------------------------------------------------- C. uploaduser paths
$base = ['uutype' => 3, 'uupasswordold' => 0, 'uuupdatetype' => 0, 'uuallowrenames' => 0, 'uuforcepasswordchange' => 0];

// C1: password column, manual user, "Existing user password = Update".
$m = mkuser("p1d_c1_{$suffix}", 'manual', $pw1);
$created[] = $m->id;
$t0 = time();
$oldhash = $m->password;
$out = run_upload("username,password\n{$m->username},{$pw3}\n", array_merge($base, ['uupasswordold' => 1, 'uuupdatetype' => 1]));
$fresh = $DB->get_record('user', ['id' => $m->id]);
$pref = get_user_preferences('auth_manual_passwordupdatetime', null, $m->id);
$hist = $DB->count_records('user_password_history', ['userid' => $m->id]);
$wrote = $fresh->password !== $oldhash && password_verify($pw3, $fresh->password);
$evpw = evcount($m->id, '\core\event\user_password_updated', $t0);
$evupd = evcount($m->id, '\core\event\user_updated', $t0);
rec('C1', 'INFO', "CSV password update wrote hash directly={$wrote}; auth_manual_passwordupdatetime pref="
    . var_export($pref, true) . " (auth->user_update_password sets it, so NOT called); password_history rows={$hist}; user_password_updated events={$evpw}; user_updated events={$evupd}");
rec('C1v', ($wrote && $pref === null && $evpw === 0) ? 'BYPASS' : 'SAFE', 'verdict: uploaduser bypasses auth->user_update_password for internal auth (direct DB hash, no password event)');

// C2: same CSV against a non-internal auth user (ldap is_internal=false) -> password forced to not cached.
$l = mkuser("p1d_c2_{$suffix}", 'ldap', $pw1);
$created[] = $l->id;
$out = run_upload("username,password\n{$l->username},{$pw3}\n", array_merge($base, ['uupasswordold' => 1, 'uuupdatetype' => 1]));
$fresh = $DB->get_record('user', ['id' => $l->id]);
rec('C2', $fresh->password === AUTH_PASSWORD_NOT_CACHED ? 'SAFE' : 'BYPASS', 'non-internal auth (ldap) user: CSV password write result password=' . $fresh->password
    . ' (not cached; never hashes locally; process.php:809-811)');

// C3: nologin auth is_internal()=true => hashed locally. (Analogy: a custom auth that keeps default is_internal()=true is NOT protected.)
$n = mkuser("p1d_c3_{$suffix}", 'nologin', $pw1);
$created[] = $n->id;
$oldhash = $n->password;
$out = run_upload("username,password\n{$n->username},{$pw3}\n", array_merge($base, ['uupasswordold' => 1, 'uuupdatetype' => 1]));
$fresh = $DB->get_record('user', ['id' => $n->id]);
rec('C3', ($fresh->password !== $oldhash && password_verify($pw3, $fresh->password)) ? 'BYPASS' : 'SAFE',
    'auth plugin with is_internal()=true (nologin; authlib default is also true): CSV writes local hash => custom auth MUST override is_internal()=false');

// C4: CSV auth column re-localises a non-internal-auth user (auth change + password in one pass).
$a = mkuser("p1d_c4_{$suffix}", 'ldap', $pw1);
$created[] = $a->id;
$out = run_upload("username,password,auth\n{$a->username},{$pw3},manual\n",
    array_merge($base, ['uupasswordold' => 1, 'uuupdatetype' => 1]));
$fresh = $DB->get_record('user', ['id' => $a->id]);
$relocal = $fresh->auth === 'manual' && password_verify($pw3, $fresh->password);
rec('C4', $relocal ? 'BYPASS' : 'SAFE', "CSV auth=manual + password on ldap-auth user: auth now={$fresh->auth}; local hash verifies=" . var_export(password_verify($pw3, $fresh->password), true)
    . ($relocal ? ' => auth downgrade + local password in ONE CSV (bypass of a non-internal auth)' : ' => blocked'));

// C5: "Override with file and defaults" with NO auth column resets auth to form default (manual).
$d = mkuser("p1d_c5_{$suffix}", 'ldap', $pw1);
$created[] = $d->id;
$out = run_upload("username,city\n{$d->username},Taipei\n", array_merge($base, ['uuupdatetype' => 2, 'auth' => 'manual']));
$fresh = $DB->get_record('user', ['id' => $d->id]);
rec('C5', $fresh->auth === 'ldap' ? 'SAFE' : 'BYPASS', "uuupdatetype=2 w/o auth column on ldap user: auth now={$fresh->auth}");

// C6: rename (oldusername) only -> which events?
$r6 = mkuser("p1d_c6_{$suffix}", 'manual', $pw1);
$created[] = $r6->id;
$newname = "p1d_c6n_{$suffix}";
$t0 = time();
$out6 = run_upload("username,oldusername\n{$newname},{$r6->username}\n", array_merge($base, ['uuallowrenames' => 1, 'uutype' => 3]));
$fresh = $DB->get_record('user', ['id' => $r6->id]);
$renamed = $fresh->username === $newname;
$evupd = evcount($r6->id, '\core\event\user_updated', $t0);
rec('C6', 'INFO', "rename-only CSV: username changed={$renamed}; user_updated events={$evupd} (0 => an observer cannot see it)");
rec('C6v', ($renamed && $evupd === 0) ? 'BYPASS' : 'SAFE', ($renamed && $evupd === 0)
    ? 'rename via CSV is a raw $DB->set_field with NO event => post-write observer revert is blind to it (needs reconcile/cron)'
    : 'event fired');

// C7: rename + another field change in same line -> event fires?
$r7 = mkuser("p1d_c7_{$suffix}", 'manual', $pw1);
$created[] = $r7->id;
$newname7 = "p1d_c7n_{$suffix}";
$t0 = time();
$out7 = run_upload("username,oldusername,city\n{$newname7},{$r7->username},Taipei\n", array_merge($base, ['uuallowrenames' => 1, 'uuupdatetype' => 1]));
$fresh = $DB->get_record('user', ['id' => $r7->id]);
$evupd = evcount($r7->id, '\core\event\user_updated', $t0);
rec('C7', 'INFO', "rename + city change: username={$fresh->username}; user_updated events={$evupd}");

// ---------------------------------------------------------------- cleanup
foreach ($created as $id) {
    $DB->delete_records('user_password_history', ['userid' => $id]);
    $DB->delete_records('user_preferences', ['userid' => $id]);
    $DB->delete_records('logstore_standard_log', ['relateduserid' => $id]);
    $DB->delete_records('logstore_standard_log', ['objectid' => $id, 'objecttable' => 'user']);
    $DB->delete_records('user', ['id' => $id]);
}
rec('CLEAN', 'INFO', 'removed ' . count($created) . ' throwaway probe users');

$cnt = array_count_values(array_column($results, 1));
echo "\nSUMMARY " . json_encode($cnt) . "\n";
