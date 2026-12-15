<?php
/**
 * Read-only inventory for TM Online Training × AICC instructor account bridge (P1-1).
 *
 * Does NOT insert/update/delete. Does NOT change config. Does NOT restart services.
 * Does NOT print passwords, password hashes, tokens, API keys, or full email lists.
 *
 * PHP 7.2 compatible. Run on each site as the web/php user that can read Moodle:
 *
 *   php site_inventory.php /path/to/moodle --site=tm
 *   php site_inventory.php /path/to/moodle --site=aicc
 *
 * Optional:
 *   --out=/path/to/report.txt     (default: stdout only; also writes beside script if set)
 *   --json=/path/to/report.json   (machine-readable summary, still redacted)
 *
 * Owner runs this; agents must not SSH/DB into production.
 *
 * @package    local_tm_certification
 */

define('CLI_SCRIPT', true);

$moodleroot = '';
$sitecode = '';
$outpath = '';
$jsonpath = '';

foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--site=') === 0) {
        $sitecode = strtolower(substr($arg, 7));
        continue;
    }
    if (strpos($arg, '--out=') === 0) {
        $outpath = substr($arg, 6);
        continue;
    }
    if (strpos($arg, '--json=') === 0) {
        $jsonpath = substr($arg, 7);
        continue;
    }
    if ($arg !== '' && $arg[0] !== '-') {
        $moodleroot = $arg;
    }
}

if ($moodleroot === '' || !is_file($moodleroot . '/config.php')) {
    fwrite(STDERR, "Usage: php site_inventory.php /path/to/moodle --site=tm|aicc [--out=report.txt] [--json=report.json]\n");
    exit(1);
}
if ($sitecode !== 'tm' && $sitecode !== 'aicc') {
    fwrite(STDERR, "--site must be tm (TM Online Training) or aicc\n");
    exit(1);
}

require $moodleroot . '/config.php';
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->libdir . '/authlib.php');

global $DB, $CFG;

$lines = array();
$json = array(
    'generated_at' => gmdate('c'),
    'site_code' => $sitecode,
    'site_label' => $sitecode === 'tm' ? 'TM Online Training' : 'AICC',
    'read_only' => true,
    'redacted' => true,
);

/**
 * @param string $line
 */
function inv_line($line) {
    global $lines;
    $lines[] = $line;
}

/**
 * Mask email for rare samples: keep domain only.
 * @param string $email
 * @return string
 */
function inv_mask_email($email) {
    $email = trim((string)$email);
    if ($email === '' || strpos($email, '@') === false) {
        return '[no-email]';
    }
    $parts = explode('@', $email, 2);
    return '***@' . $parts[1];
}

inv_line('=== Instructor bridge inventory (READ-ONLY) ===');
inv_line('site_code=' . $sitecode);
inv_line('site_label=' . ($sitecode === 'tm' ? 'TM Online Training' : 'AICC'));
inv_line('generated_at_utc=' . gmdate('c'));
inv_line('NOTE: No passwords, hashes, tokens, or API keys are printed.');
inv_line('');

// --- Core / runtime ---
$release = isset($CFG->release) ? (string)$CFG->release : '';
$version = isset($CFG->version) ? (string)$CFG->version : '';
$wwwroot = isset($CFG->wwwroot) ? (string)$CFG->wwwroot : '';
$httpswwwroot = !empty($CFG->wwwroot) && (stripos($CFG->wwwroot, 'https://') === 0);
$phpversion = PHP_VERSION;
$dbtype = isset($CFG->dbtype) ? (string)$CFG->dbtype : '';
$prefix = isset($CFG->prefix) ? (string)$CFG->prefix : '';

inv_line('--- Moodle / runtime ---');
inv_line('moodle_release=' . $release);
inv_line('moodle_version=' . $version);
inv_line('wwwroot=' . $wwwroot);
inv_line('wwwroot_https=' . ($httpswwwroot ? 'yes' : 'no'));
inv_line('php_version=' . $phpversion);
inv_line('dbtype=' . $dbtype);
inv_line('table_prefix=' . $prefix);

$json['moodle'] = array(
    'release' => $release,
    'version' => $version,
    'wwwroot' => $wwwroot,
    'wwwroot_https' => $httpswwwroot,
    'php_version' => $phpversion,
    'dbtype' => $dbtype,
);

// DB server version (read-only).
$dbversion = '';
try {
    if ($dbtype === 'mysqli' || $dbtype === 'mariadb' || $dbtype === 'auroramysql') {
        $row = $DB->get_record_sql('SELECT VERSION() AS v');
        $dbversion = $row && isset($row->v) ? (string)$row->v : '';
    } else {
        $dbversion = 'unsupported_for_auto_detect';
    }
} catch (Exception $e) {
    $dbversion = 'query_failed';
}
inv_line('db_version=' . $dbversion);
$json['moodle']['db_version'] = $dbversion;
inv_line('');

// --- Plugin local_tm_certification ---
inv_line('--- local_tm_certification ---');
$pluginman = core_plugin_manager::instance();
$pluginfo = $pluginman->get_plugin_info('local_tm_certification');
$plugininstalled = $pluginfo ? 'yes' : 'no';
$pluginversion = $pluginfo && isset($pluginfo->versiondb) ? (string)$pluginfo->versiondb : '';
$pluginrelease = '';
$versionphp = $CFG->dirroot . '/local/tm_certification/version.php';
if (is_file($versionphp)) {
    $plugin = new stdClass();
    include $versionphp;
    if (!empty($plugin->release)) {
        $pluginrelease = (string)$plugin->release;
    }
    if ($pluginversion === '' && !empty($plugin->version)) {
        $pluginversion = (string)$plugin->version;
    }
}
inv_line('plugin_installed=' . $plugininstalled);
inv_line('plugin_version_db=' . $pluginversion);
inv_line('plugin_release=' . $pluginrelease);
$json['local_tm_certification'] = array(
    'installed' => $plugininstalled === 'yes',
    'version_db' => $pluginversion,
    'release' => $pluginrelease,
);
inv_line('');

// --- Auth plugins ---
inv_line('--- Authentication plugins ---');
$authsenabled = get_enabled_auth_plugins(true);
$allauths = get_enabled_auth_plugins(false);
// get_enabled_auth_plugins(false) still enabled only in some versions; list installed.
$authdir = $CFG->dirroot . '/auth';
$installedauths = array();
if (is_dir($authdir)) {
    foreach (scandir($authdir) as $name) {
        if ($name === '.' || $name === '..' || $name === 'upgrade.txt') {
            continue;
        }
        if (is_dir($authdir . '/' . $name) && is_file($authdir . '/'. $name . '/auth.php')) {
            $installedauths[] = $name;
        }
    }
    sort($installedauths);
}
inv_line('auth_enabled=' . implode(',', $authsenabled));
inv_line('auth_installed=' . implode(',', $installedauths));
$json['auth'] = array(
    'enabled' => array_values($authsenabled),
    'installed' => $installedauths,
);

$ldapenabled = in_array('ldap', $authsenabled, true) ? 'yes' : 'no';
inv_line('auth_ldap_enabled=' . $ldapenabled);

// Count users by auth (no usernames).
$authcounts = $DB->get_records_sql(
    "SELECT auth, COUNT(1) AS n
       FROM {user}
      WHERE deleted = 0 AND id > 1
   GROUP BY auth
   ORDER BY auth ASC"
);
inv_line('user_counts_by_auth:');
$json['auth']['user_counts'] = array();
foreach ($authcounts as $row) {
    inv_line('  auth=' . $row->auth . ' count=' . (int)$row->n);
    $json['auth']['user_counts'][$row->auth] = (int)$row->n;
}
inv_line('');

// --- Email / password related site settings (flags only) ---
inv_line('--- Site auth / email flags ---');
$emailconfirm = !empty($CFG->registerauth) ? (string)$CFG->registerauth : '';
inv_line('registerauth=' . $emailconfirm);
inv_line('authloginviaemail=' . (!empty($CFG->authloginviaemail) ? '1' : '0'));
inv_line('allowaccountssameemail=' . (!empty($CFG->allowaccountssameemail) ? '1' : '0'));
inv_line('verifychangedemail=' . (isset($CFG->verifychangedemail) ? (string)(int)$CFG->verifychangedemail : 'unset'));
inv_line('passwordpolicy=' . (!empty($CFG->passwordpolicy) ? '1' : '0'));
inv_line('forgottenpasswordurl_set=' . (!empty($CFG->forgottenpasswordurl) ? 'yes' : 'no'));
inv_line('alternateloginurl_set=' . (!empty($CFG->alternateloginurl) ? 'yes' : 'no'));
inv_line('alternateloginurl=' . (!empty($CFG->alternateloginurl) ? (string)$CFG->alternateloginurl : ''));
inv_line('enablewebservices=' . (!empty($CFG->enablewebservices) ? '1' : '0'));
inv_line('enablemobilewebservice=' . (!empty($CFG->enablemobilewebservice) ? '1' : '0'));
$json['site_flags'] = array(
    'registerauth' => $emailconfirm,
    'authloginviaemail' => !empty($CFG->authloginviaemail),
    'allowaccountssameemail' => !empty($CFG->allowaccountssameemail),
    'verifychangedemail' => isset($CFG->verifychangedemail) ? (int)$CFG->verifychangedemail : null,
    'passwordpolicy' => !empty($CFG->passwordpolicy),
    'forgottenpasswordurl_set' => !empty($CFG->forgottenpasswordurl),
    'alternateloginurl' => !empty($CFG->alternateloginurl) ? (string)$CFG->alternateloginurl : '',
    'enablewebservices' => !empty($CFG->enablewebservices),
    'enablemobilewebservice' => !empty($CFG->enablemobilewebservice),
);
inv_line('');

// --- Plugin role config ---
inv_line('--- Instructor role config (local_tm_certification) ---');
$rolesinstruct = (string)get_config('local_tm_certification', 'roles_instruct');
$rolesexaminee = (string)get_config('local_tm_certification', 'roles_examinee');
$aiccloginenabled = (string)get_config('local_tm_certification', 'aicc_custom_login_enabled');
inv_line('roles_instruct_raw=' . $rolesinstruct);
inv_line('roles_examinee_raw=' . $rolesexaminee);
inv_line('aicc_custom_login_enabled=' . ($aiccloginenabled === '' ? 'unset' : $aiccloginenabled));

$instructids = array();
if ($rolesinstruct !== '') {
    foreach (preg_split('/\s*,\s*/', $rolesinstruct, -1, PREG_SPLIT_NO_EMPTY) as $rid) {
        $rid = (int)$rid;
        if ($rid > 0) {
            $instructids[] = $rid;
        }
    }
}
$instructids = array_values(array_unique($instructids));
$rolenames = role_get_names(null, ROLENAME_ORIGINAL);
inv_line('roles_instruct_resolved:');
$json['roles_instruct'] = array();
foreach ($instructids as $rid) {
    $name = isset($rolenames[$rid]) ? $rolenames[$rid]->localname : '(missing)';
    $short = $DB->get_field('role', 'shortname', array('id' => $rid));
    inv_line('  roleid=' . $rid . ' shortname=' . ($short ? $short : '?') . ' name=' . $name);
    $json['roles_instruct'][] = array('id' => $rid, 'shortname' => $short ? $short : null, 'name' => $name);
}

$sysctx = context_system::instance();
$instructorcount = 0;
if (!empty($instructids)) {
    list($insql, $inparams) = $DB->get_in_or_equal($instructids, SQL_PARAMS_NAMED, 'ir');
    $inparams['ctx'] = $sysctx->id;
    $instructorcount = (int)$DB->count_records_sql(
        "SELECT COUNT(DISTINCT ra.userid)
           FROM {role_assignments} ra
           JOIN {user} u ON u.id = ra.userid
          WHERE ra.contextid = :ctx AND ra.roleid {$insql}
            AND u.deleted = 0 AND u.id > 1",
        $inparams
    );
}
inv_line('instructors_with_configured_system_role=' . $instructorcount);
$json['instructors_with_configured_system_role'] = $instructorcount;
inv_line('');

// --- LDAP sample (counts only) ---
$ldapusers = (int)$DB->count_records_sql(
    "SELECT COUNT(1) FROM {user} WHERE deleted = 0 AND id > 1 AND auth = 'ldap'"
);
inv_line('--- LDAP ---');
inv_line('users_auth_ldap=' . $ldapusers);
inv_line('');

// --- AICC-only login manager status ---
if ($sitecode === 'aicc') {
    inv_line('--- AICC login manager ---');
    $loginphp = $CFG->dirroot . '/local/tm_certification/classes/login_page_manager.php';
    if (is_file($loginphp)) {
        require_once($loginphp);
        if (class_exists('\\local_tm_certification\\login_page_manager')) {
            $st = \local_tm_certification\login_page_manager::status();
            inv_line('custom_login_enabled=' . (!empty($st['enabled']) ? '1' : '0'));
            inv_line('pointing_here=' . (!empty($st['pointingHere']) ? '1' : '0'));
            inv_line('login_url=' . (isset($st['loginUrl']) ? $st['loginUrl'] : ''));
            inv_line('native_login_url=' . (isset($st['nativeLoginUrl']) ? $st['nativeLoginUrl'] : ''));
            $json['aicc_login'] = $st;
        }
    } else {
        inv_line('login_page_manager=missing');
    }
    inv_line('');
}

// --- mig_map coverage ---
inv_line('--- Migration map (local_tm_cert_mig_map) ---');
$dbman = $DB->get_manager();
$migexists = $dbman->table_exists('local_tm_cert_mig_map') ? 'yes' : 'no';
inv_line('table_exists=' . $migexists);
$json['mig_map'] = array('table_exists' => $migexists === 'yes');
if ($migexists === 'yes') {
    $usermaps = (int)$DB->count_records('local_tm_cert_mig_map', array('entitytype' => 'user'));
    $dupsource = (int)$DB->count_records_sql(
        "SELECT COUNT(1) FROM (
            SELECT sourceid FROM {local_tm_cert_mig_map}
             WHERE entitytype = 'user' AND sourceid > 0
          GROUP BY sourceid HAVING COUNT(1) > 1
         ) x"
    );
    $duptarget = (int)$DB->count_records_sql(
        "SELECT COUNT(1) FROM (
            SELECT targetid FROM {local_tm_cert_mig_map}
             WHERE entitytype = 'user' AND targetid > 0
          GROUP BY targetid HAVING COUNT(1) > 1
         ) x"
    );
    $orphan_target = 0;
    $orphan_source_hint = 0;
    if ($usermaps > 0) {
        $orphan_target = (int)$DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {local_tm_cert_mig_map} m
          LEFT JOIN {user} u ON u.id = m.targetid AND u.deleted = 0
              WHERE m.entitytype = 'user' AND m.targetid > 0 AND u.id IS NULL"
        );
    }
    inv_line('user_map_rows=' . $usermaps);
    inv_line('duplicate_sourceid_groups=' . $dupsource);
    inv_line('duplicate_targetid_groups=' . $duptarget);
    inv_line('maps_target_missing_or_deleted=' . $orphan_target);
    $json['mig_map']['user_map_rows'] = $usermaps;
    $json['mig_map']['duplicate_sourceid_groups'] = $dupsource;
    $json['mig_map']['duplicate_targetid_groups'] = $duptarget;
    $json['mig_map']['maps_target_missing_or_deleted'] = $orphan_target;

    // Instructors covered by mig_map (AICC: targetid in map; TM: sourceid cannot be verified cross-DB).
    if ($sitecode === 'aicc' && !empty($instructids) && $usermaps > 0) {
        list($insql, $inparams) = $DB->get_in_or_equal($instructids, SQL_PARAMS_NAMED, 'ir2');
        $inparams['ctx'] = $sysctx->id;
        $covered = (int)$DB->count_records_sql(
            "SELECT COUNT(DISTINCT ra.userid)
               FROM {role_assignments} ra
               JOIN {user} u ON u.id = ra.userid AND u.deleted = 0
               JOIN {local_tm_cert_mig_map} m ON m.entitytype = 'user' AND m.targetid = ra.userid
              WHERE ra.contextid = :ctx AND ra.roleid {$insql}",
            $inparams
        );
        $uncovered = max(0, $instructorcount - $covered);
        inv_line('instructors_with_user_mig_map=' . $covered);
        inv_line('instructors_without_user_mig_map=' . $uncovered);
        $json['mig_map']['instructors_with_user_mig_map'] = $covered;
        $json['mig_map']['instructors_without_user_mig_map'] = $uncovered;
    } else if ($sitecode === 'tm') {
        inv_line('note=TM site stores source user ids in export packages; cross-DB coverage needs AICC report + Owner join');
    }
}
inv_line('');

// --- Name/email conflict heuristics (counts only) ---
inv_line('--- Username / email uniqueness heuristics ---');
$dupuser = (int)$DB->count_records_sql(
    "SELECT COUNT(1) FROM (
        SELECT username FROM {user}
         WHERE deleted = 0 AND mnethostid = :m
      GROUP BY username HAVING COUNT(1) > 1
     ) x",
    array('m' => $CFG->mnet_localhost_id)
);
$dupemail = 0;
if (empty($CFG->allowaccountssameemail)) {
    $dupemail = (int)$DB->count_records_sql(
        "SELECT COUNT(1) FROM (
            SELECT LOWER(email) AS em FROM {user}
             WHERE deleted = 0 AND email <> ''
          GROUP BY LOWER(email) HAVING COUNT(1) > 1
         ) x"
    );
}
inv_line('duplicate_username_groups=' . $dupuser);
inv_line('duplicate_email_groups=' . $dupemail . ' (meaningful when allowaccountssameemail=0)');
$json['conflicts'] = array(
    'duplicate_username_groups' => $dupuser,
    'duplicate_email_groups' => $dupemail,
);
inv_line('');

// --- Field-level change evidence availability ---
inv_line('--- Field change evidence availability ---');
$logstore = $DB->get_manager()->table_exists('logstore_standard_log') ? 'yes' : 'no';
inv_line('logstore_standard_log=' . $logstore);
$userpasswordupdated = 0;
$userupdated = 0;
if ($logstore === 'yes') {
    $userpasswordupdated = (int)$DB->count_records_sql(
        "SELECT COUNT(1) FROM {logstore_standard_log}
          WHERE eventname = :e",
        array('e' => '\\core\\event\\user_password_updated')
    );
    $userupdated = (int)$DB->count_records_sql(
        "SELECT COUNT(1) FROM {logstore_standard_log}
          WHERE eventname = :e",
        array('e' => '\\core\\event\\user_updated')
    );
}
inv_line('log_events_user_password_updated=' . $userpasswordupdated);
inv_line('log_events_user_updated=' . $userupdated);
inv_line('note=user_updated is NOT reliable field-level evidence; do not use user.timemodified alone');
$json['change_evidence'] = array(
    'logstore_standard_log' => $logstore === 'yes',
    'user_password_updated_events' => $userpasswordupdated,
    'user_updated_events' => $userupdated,
);
inv_line('');

// --- Cron / tasks ---
inv_line('--- Cron / scheduled tasks ---');
$lastrcron = get_config('core', 'lastcronstart');
inv_line('lastcronstart=' . ($lastrcron ? $lastrcron . ' (' . gmdate('c', (int)$lastrcron) . ')' : 'unset'));
$taskcount = 0;
if ($DB->get_manager()->table_exists('task_scheduled')) {
    $taskcount = (int)$DB->count_records('task_scheduled', array('component' => 'local_tm_certification'));
    inv_line('scheduled_tasks_local_tm_certification=' . $taskcount);
    $disabled = (int)$DB->count_records('task_scheduled', array('component' => 'local_tm_certification', 'disabled' => 1));
    inv_line('scheduled_tasks_disabled=' . $disabled);
}
$json['cron'] = array(
    'lastcronstart' => $lastrcron ? (int)$lastrcron : null,
    'plugin_scheduled_tasks' => $taskcount,
);
inv_line('');

// --- HTTPS / reverse proxy hints ---
inv_line('--- HTTPS / proxy hints ---');
inv_line('sslproxy=' . (!empty($CFG->sslproxy) ? '1' : '0'));
inv_line('cookiesecure=' . (!empty($CFG->cookiesecure) ? '1' : '0'));
inv_line('');

inv_line('=== END inventory ===');
inv_line('Owner: attach this file (or paste) back to the project chat. Do not commit unredacted per-user dumps to Git.');

$text = implode("\n", $lines) . "\n";
echo $text;

if ($outpath !== '') {
    $dir = dirname($outpath);
    if ($dir !== '' && $dir !== '.' && !is_dir($dir)) {
        fwrite(STDERR, "Output directory does not exist: {$dir}\n");
        exit(2);
    }
    file_put_contents($outpath, $text);
    fwrite(STDERR, "Wrote {$outpath}\n");
}

if ($jsonpath !== '') {
    file_put_contents($jsonpath, json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    fwrite(STDERR, "Wrote {$jsonpath}\n");
}

exit(0);
