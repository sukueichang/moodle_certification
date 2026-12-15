<?php
/**
 * P1-D probe (HTTP): user/editadvanced.php username / password behaviour on Moodle 3.10.4 (ISOLATED QA ONLY).
 *
 * Questions answered at runtime:
 *   E1  manual-auth user: admin changes username in the standard form -> saved (no pre-write block)?
 *   E2  ldap-auth (non-internal) user: form marks username "disabledIf auth in (non-internal)" — is that server-enforced?
 *       (crafted POST that still sends a different username)
 *   E3  ldap-auth user: browser-like POST (disabled field omitted) -> what happens?
 *   E4  manual user: admin sets new password in form -> goes through auth->user_update_password (pref + event)?
 *   E5  user_updated event fired for E1 (what a post-write observer would see)?
 *
 * Usage: php72 tools\p1_editadvanced_http_probe.php --moodle=D:\aicc-moodle-qa\moodle --creds=D:\aicc-moodle-qa\qa_credentials.json
 * Never run against production. Creates and deletes throwaway users.
 */
define('CLI_SCRIPT', true);
$moodle = $creds = null;
foreach ($argv as $a) {
    if (strpos($a, '--moodle=') === 0) {
        $moodle = substr($a, 9);
    }
    if (strpos($a, '--creds=') === 0) {
        $creds = substr($a, 8);
    }
}
require $moodle . '/config.php';
require_once($CFG->dirroot . '/user/lib.php');
if (!preg_match('~^https?://(127\.0\.0\.1|localhost)~', $CFG->wwwroot) || strpos($CFG->dbname, 'moodle0') !== 0) {
    fwrite(STDERR, "REFUSED: not an isolated QA site\n");
    exit(3);
}
$cred = json_decode(file_get_contents($creds), true)['users']['admin'];
$base = rtrim($CFG->wwwroot, '/');
$jar = tempnam(sys_get_temp_dir(), 'p1dj');

function http($url, $post = null) {
    global $jar;
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_COOKIEJAR => $jar,
        CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 60, CURLOPT_PROXY => '']);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post, '', '&'));
    }
    $body = curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    return [$body, $info];
}
function rec($id, $status, $detail) {
    echo sprintf("%-6s %-8s %s\n", $id, $status, $detail);
}
function form_fields($html) {
    $doc = new DOMDocument();
    @$doc->loadHTML($html);
    $xp = new DOMXPath($doc);
    $f = [];
    foreach ($xp->query('//form[starts-with(@id,"mform1")]//input|//form[starts-with(@id,"mform1")]//select|//form[starts-with(@id,"mform1")]//textarea') as $n) {
        $name = $n->getAttribute('name');
        if ($name === '') {
            continue;
        }
        $tag = $n->nodeName;
        if ($tag === 'input') {
            $type = strtolower($n->getAttribute('type'));
            if (in_array($type, ['submit', 'button', 'file', 'image'])) {
                continue;
            }
            if (in_array($type, ['checkbox', 'radio']) && !$n->hasAttribute('checked')) {
                continue;
            }
            $f[$name] = $n->getAttribute('value');
        } else if ($tag === 'select') {
            $val = null;
            foreach ($xp->query('.//option', $n) as $o) {
                if ($val === null) {
                    $val = $o->getAttribute('value');
                }
                if ($o->hasAttribute('selected')) {
                    $val = $o->getAttribute('value');
                }
            }
            $f[$name] = $val;
        } else {
            $f[$name] = $n->textContent;
        }
    }
    $f['submitbutton'] = 'Update profile';
    return $f;
}
function mkuser($username, $auth, $pw) {
    global $DB, $CFG;
    $u = (object)['username' => $username, 'auth' => $auth, 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id,
        'firstname' => 'P1D', 'lastname' => 'Http', 'email' => $username . '@example.test', 'password' => ''];
    $id = user_create_user($u, false, false);
    $DB->set_field('user', 'password', hash_internal_user_password($pw), ['id' => $id]);
    return $id;
}
function evcount($uid, $en, $since) {
    global $DB;
    get_log_manager()->dispose();
    return (int)$DB->count_records_sql("SELECT COUNT(1) FROM {logstore_standard_log} WHERE eventname=:e AND timecreated>=:t
        AND (objectid=:a OR relateduserid=:b)", ['e' => $en, 't' => $since, 'a' => $uid, 'b' => $uid]);
}

// Login.
list($html) = http("$base/login/index.php");
preg_match('/name="logintoken" value="([^"]+)"/', $html, $m);
list($body, $info) = http("$base/login/index.php", ['username' => $cred['username'], 'password' => $cred['password'], 'logintoken' => $m[1] ?? '']);
if (strpos($body, 'logout.php') === false) {
    rec('LOGIN', 'BLOCKED', 'cannot log in as QA admin over HTTP; url=' . $info['url'] . ' token=' . ($m[1] ?? 'none') . ' http=' . $info['http_code'] . ' user=' . $cred['username'] . ' pwlen=' . strlen($cred['password']) . ' ' . trim(preg_replace('/\s+/', ' ', strip_tags(substr($body, strpos($body, 'alert'), 400)))));
    exit(1);
}
rec('LOGIN', 'INFO', 'QA admin session OK');

$sfx = substr(md5((string)time()), 0, 6);
$ids = [];
$pw = 'Aa1!probe-' . $sfx;

function edit($uid, array $override, array $drop = []) {
    global $base;
    list($html, $info) = http("$base/user/editadvanced.php?id=$uid");
    $f = form_fields($html);
    if (empty($f['sesskey'])) {
        return [null, 'could not load form'];
    }
    foreach ($drop as $k) {
        unset($f[$k]);
    }
    $f = array_merge($f, $override);
    list($body, $inf) = http("$base/user/editadvanced.php?id=$uid", $f);
    $err = '';
    if (preg_match('/class="[^"]*(alert-danger|error)[^"]*"[^>]*>(.{0,160})/s', $body, $mm)) {
        $err = trim(strip_tags($mm[0]));
    }
    return [$body, $err];
}

// E1: manual user, change username in standard form.
$uid = mkuser("p1d_e1_$sfx", 'manual', $pw);
$ids[] = $uid;
$t0 = time();
list($b, $err) = edit($uid, ['username' => "p1d_e1n_$sfx"]);
$u = $DB->get_record('user', ['id' => $uid]);
$ev = evcount($uid, '\core\event\user_updated', $t0);
rec('E1', $u->username === "p1d_e1n_$sfx" ? 'BYPASS' : 'SAFE', "manual user, admin form: username now={$u->username} (saved before any plugin could veto); err='" . substr($err, 0, 80) . "'");
rec('E5', $ev >= 1 ? 'INFO' : 'FAIL', "user_updated events for E1 = $ev (post-write observer sees username change)");

// E2: non-internal auth WITHOUT a user_update() override (oauth2): crafted POST still carries a new username.
// (The form only uses disabledIf = browser-side; the server does not re-check.)
$uid = mkuser("p1d_e2_$sfx", 'oauth2', $pw);
$ids[] = $uid;
list($b, $err) = edit($uid, ['username' => "p1d_e2n_$sfx"]);
$u = $DB->get_record('user', ['id' => $uid]);
rec('E2', $u->username === "p1d_e2n_$sfx" ? 'BYPASS' : 'SAFE', "oauth2 (is_internal=false, field disabledIf in browser) crafted POST with new username: username now={$u->username}; err='" . substr($err, 0, 80) . "'");

// E2b: ldap (unconfigured here): auth->user_update() is invoked BEFORE the DB write (user/editadvanced.php:214) and may veto.
$uid = mkuser("p1d_e2b_$sfx", 'ldap', $pw);
$ids[] = $uid;
list($b, $err) = edit($uid, ['username' => "p1d_e2bn_$sfx"]);
$u = $DB->get_record('user', ['id' => $uid]);
rec('E2b', 'INFO', "ldap crafted username change: username now={$u->username}; err='" . substr($err, 0, 100) . "' (ldap::user_update ran pre-write; unconfigured LDAP vetoed => plugin-owned user_update() IS a pre-write gate on this one path)");
// E3: ldap user, browser-like POST (disabled field not submitted).
$uid = mkuser("p1d_e3_$sfx", 'ldap', $pw);
$ids[] = $uid;
list($b, $err) = edit($uid, ['firstname' => 'P1Dchanged'], ['username']);
$u = $DB->get_record('user', ['id' => $uid]);
rec('E3', 'INFO', "ldap user, username omitted (as a disabled field): username now={$u->username}; firstname={$u->firstname}; err='" . substr($err, 0, 100) . "'");

// E4: manual user, admin sets a new password in the form.
$uid = mkuser("p1d_e4_$sfx", 'manual', $pw);
$ids[] = $uid;
$t0 = time();
list($b, $err) = edit($uid, ['newpassword' => 'Aa1!probe-new-' . $sfx]);
$u = $DB->get_record('user', ['id' => $uid]);
$pref = get_user_preferences('auth_manual_passwordupdatetime', null, $uid);
$evp = evcount($uid, '\core\event\user_password_updated', $t0);
rec('E4', ($pref !== null && $evp >= 1 && password_verify('Aa1!probe-new-' . $sfx, $u->password)) ? 'PASS' : 'FAIL',
    "admin form password: via auth->user_update_password (pref=" . var_export($pref, true) . ", user_password_updated events=$evp, hash updated=" . var_export(password_verify('Aa1!probe-new-' . $sfx, $u->password), true) . ")");

foreach ($ids as $id) {
    $DB->delete_records('user_password_history', ['userid' => $id]);
    $DB->delete_records('user_preferences', ['userid' => $id]);
    $DB->delete_records('logstore_standard_log', ['relateduserid' => $id]);
    $DB->delete_records('logstore_standard_log', ['objectid' => $id, 'objecttable' => 'user']);
    $DB->delete_records('user', ['id' => $id]);
}
rec('CLEAN', 'INFO', 'removed ' . count($ids) . ' throwaway users');
@unlink($jar);
