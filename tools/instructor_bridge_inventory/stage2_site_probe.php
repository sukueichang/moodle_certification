<?php
/**
 * Stage-2 read-only probe: system-context instructors + local conflict signals.
 * HMAC-SHA256 fingerprints only — no password/hash/raw PII.
 *
 * PHP 7.2+. Intended for Agent local validation and as the logic reference for
 * pasteable production one-liners (Owner does not upload this file to prod).
 *
 *   php stage2_site_probe.php /path/to/moodle --site=tm --secret=HEX
 *   php stage2_site_probe.php /path/to/moodle --site=aicc --secret=HEX
 *
 * Does not write DB/config; does not mkdir under Moodle; stdout only.
 *
 * @package local_tm_certification
 */

define('CLI_SCRIPT', true);

$moodleroot = '';
$sitecode = '';
$secret = '';

foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--site=') === 0) {
        $sitecode = strtolower(substr($arg, 7));
        continue;
    }
    if (strpos($arg, '--secret=') === 0) {
        $secret = substr($arg, 9);
        continue;
    }
    if ($moodleroot === '' && substr($arg, 0, 2) !== '--') {
        $moodleroot = $arg;
    }
}

if ($moodleroot === '' || !is_file($moodleroot . '/config.php')) {
    fwrite(STDERR, "Usage: php stage2_site_probe.php /path/to/moodle --site=tm|aicc --secret=HEX\n");
    exit(2);
}
if ($sitecode !== 'tm' && $sitecode !== 'aicc') {
    fwrite(STDERR, "ERROR: --site=tm|aicc required\n");
    exit(2);
}
if ($secret === '' || strlen($secret) < 16) {
    fwrite(STDERR, "ERROR: --secret required (min 16 chars)\n");
    exit(2);
}

require($moodleroot . '/config.php');
global $DB, $CFG;

/**
 * @param string $s
 * @return string
 */
function stage2_norm($s) {
    $s = trim((string)$s);
    if (class_exists('core_text')) {
        return core_text::strtolower($s);
    }
    return strtolower($s);
}

/**
 * @param string $secret
 * @param string $s
 * @return string
 */
function stage2_hmac($secret, $s) {
    return hash_hmac('sha256', $s, $secret);
}

$roles = array();
$raw = (string)get_config('local_tm_certification', 'roles_instruct');
foreach (preg_split('/\s*,\s*/', $raw, -1, PREG_SPLIT_NO_EMPTY) as $rid) {
    $rid = (int)$rid;
    if ($rid > 0) {
        $roles[] = $rid;
    }
}
$roles = array_values(array_unique($roles));
if (!$roles) {
    $roles = array(2, 24);
}

$sysctx = context_system::instance();
list($ins, $rp) = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED, 'r');
$rp['ctx'] = $sysctx->id;

$instrids = $DB->get_fieldset_sql(
    "SELECT DISTINCT ra.userid
       FROM {role_assignments} ra
       JOIN {user} u ON u.id = ra.userid
      WHERE ra.contextid = :ctx AND ra.roleid {$ins}
        AND u.deleted = 0 AND u.id > 1",
    $rp
);
$instrset = array_fill_keys(array_map('intval', $instrids), true);

$maps = array();
$maprows = 0;
$dupsrc = 0;
$duptgt = 0;
$missingtgt = 0;
if ($sitecode === 'aicc' && $DB->get_manager()->table_exists('local_tm_cert_mig_map')) {
    $rawmaps = $DB->get_records_select(
        'local_tm_cert_mig_map',
        'entitytype = ?',
        array('user'),
        '',
        'id, sourceid, targetid'
    );
    $maprows = count($rawmaps);
    $srcc = array();
    $tgtc = array();
    foreach ($rawmaps as $m) {
        $tid = (int)$m->targetid;
        $sid = (int)$m->sourceid;
        $maps[$tid] = $sid;
        if (!isset($srcc[$sid])) {
            $srcc[$sid] = 0;
        }
        $srcc[$sid]++;
        if (!isset($tgtc[$tid])) {
            $tgtc[$tid] = 0;
        }
        $tgtc[$tid]++;
    }
    foreach ($srcc as $c) {
        if ($c > 1) {
            $dupsrc++;
        }
    }
    foreach ($tgtc as $c) {
        if ($c > 1) {
            $duptgt++;
        }
    }
    $missingtgt = (int)$DB->count_records_sql(
        "SELECT COUNT(1) FROM {local_tm_cert_mig_map} m
           LEFT JOIN {user} u ON u.id = m.targetid AND u.deleted = 0
          WHERE m.entitytype = ? AND u.id IS NULL",
        array('user')
    );
}

// Load instructors only.
$instrusers = array();
if (!empty($instrids)) {
    list($uins, $up) = $DB->get_in_or_equal(array_map('intval', $instrids), SQL_PARAMS_NAMED, 'u');
    $instrusers = $DB->get_records_sql(
        "SELECT id, username, email, firstname, lastname, auth, suspended
           FROM {user} WHERE id {$uins} AND deleted = 0 ORDER BY id",
        $up
    );
}

$authc = array();
$instrlines = array();
$withmap = 0;
$localuserdup = 0;
$localemaildup = 0;
$conflictlines = array();

foreach ($instrusers as $u) {
    $uid = (int)$u->id;
    $nu = stage2_norm($u->username);
    $ne = stage2_norm($u->email);
    $hu = stage2_hmac($secret, 'u|' . $nu);
    $he = stage2_hmac($secret, 'e|' . $ne);
    $hn = stage2_hmac($secret, 'n|' . stage2_norm($u->firstname) . "\0" . stage2_norm($u->lastname));
    if (!isset($authc[$u->auth])) {
        $authc[$u->auth] = 0;
    }
    $authc[$u->auth]++;

    $mig = 0;
    if ($sitecode === 'aicc' && isset($maps[$uid])) {
        $mig = (int)$maps[$uid];
        if ($mig > 0) {
            $withmap++;
        }
    }

    // Local collisions: other accounts with same username or email.
    $sameuser = (int)$DB->count_records_sql(
        "SELECT COUNT(1) FROM {user}
          WHERE deleted = 0 AND id > 1 AND id <> :id AND LOWER(TRIM(username)) = :nu",
        array('id' => $uid, 'nu' => $nu)
    );
    $sameemail = 0;
    $noninstr_email = 0;
    $noninstr_user = 0;
    if ($ne !== '') {
        $sameemail = (int)$DB->count_records_sql(
            "SELECT COUNT(1) FROM {user}
              WHERE deleted = 0 AND id > 1 AND id <> :id AND LOWER(TRIM(email)) = :ne",
            array('id' => $uid, 'ne' => $ne)
        );
    }
    if ($sameuser > 0) {
        $localuserdup++;
        $others = $DB->get_records_sql(
            "SELECT id, auth, suspended FROM {user}
              WHERE deleted = 0 AND id > 1 AND id <> :id AND LOWER(TRIM(username)) = :nu",
            array('id' => $uid, 'nu' => $nu)
        );
        foreach ($others as $o) {
            $oi = isset($instrset[(int)$o->id]) ? 1 : 0;
            if (!$oi) {
                $noninstr_user++;
            }
            $conflictlines[] = "kind=username_local|instr_uid={$uid}|other_uid={$o->id}|other_instr={$oi}|other_auth={$o->auth}|hu={$hu}";
        }
    }
    if ($sameemail > 0) {
        $localemaildup++;
        $others = $DB->get_records_sql(
            "SELECT id, auth, suspended FROM {user}
              WHERE deleted = 0 AND id > 1 AND id <> :id AND LOWER(TRIM(email)) = :ne",
            array('id' => $uid, 'ne' => $ne)
        );
        foreach ($others as $o) {
            $oi = isset($instrset[(int)$o->id]) ? 1 : 0;
            if (!$oi) {
                $noninstr_email++;
            }
            $conflictlines[] = "kind=email_local|instr_uid={$uid}|other_uid={$o->id}|other_instr={$oi}|other_auth={$o->auth}|he={$he}";
        }
    }

    if ($sitecode === 'aicc') {
        $instrlines[] = "uid={$uid}|auth={$u->auth}|susp={$u->suspended}|hu={$hu}|he={$he}|hn={$hn}|mig_src={$mig}|local_user_collisions={$sameuser}|local_email_collisions={$sameemail}|noninstr_user_collisions={$noninstr_user}|noninstr_email_collisions={$noninstr_email}";
    } else {
        $instrlines[] = "uid={$uid}|auth={$u->auth}|susp={$u->suspended}|hu={$hu}|he={$he}|hn={$hn}|local_user_collisions={$sameuser}|local_email_collisions={$sameemail}|noninstr_user_collisions={$noninstr_user}|noninstr_email_collisions={$noninstr_email}";
    }
}

$maplines = array();
if ($sitecode === 'aicc') {
    foreach ($maps as $tid => $sid) {
        $tinstr = isset($instrset[$tid]) ? 1 : 0;
        $maplines[] = "target_uid={$tid}|source_uid={$sid}|target_is_instr={$tinstr}";
    }
}

echo "===STAGE2_BEGIN site={$sitecode}===\n";
echo 'moodle_release=' . $CFG->release . "\n";
echo 'wwwroot=' . $CFG->wwwroot . "\n";
echo 'roles_instruct=' . implode(',', $roles) . "\n";
echo 'context=system id=' . $sysctx->id . "\n";
echo 'instructor_count=' . count($instrlines) . "\n";
echo 'auth_breakdown_instructors=' . json_encode($authc) . "\n";
echo 'instructors_with_local_username_collision=' . $localuserdup . "\n";
echo 'instructors_with_local_email_collision=' . $localemaildup . "\n";
echo "hmac_algo=hmac-sha256 fields=username,email,firstname+lastname normalized=trim+lower\n";
echo "note=no_password_no_hash_no_raw_pii;secret_not_printed;instructors_and_local_conflicts_only\n";
if ($sitecode === 'aicc') {
    echo 'user_map_rows=' . $maprows . "\n";
    echo 'instructors_with_map=' . $withmap . "\n";
    echo 'dup_source_groups=' . $dupsrc . "\n";
    echo 'dup_target_groups=' . $duptgt . "\n";
    echo 'missing_targets=' . $missingtgt . "\n";
}
echo "===INSTRUCTORS===\n";
foreach ($instrlines as $line) {
    echo $line . "\n";
}
if ($sitecode === 'aicc') {
    echo "===MIG_MAP_USER===\n";
    foreach ($maplines as $line) {
        echo $line . "\n";
    }
}
echo "===LOCAL_CONFLICTS===\n";
if (!$conflictlines) {
    echo "none\n";
} else {
    foreach ($conflictlines as $line) {
        echo $line . "\n";
    }
}
echo "===STAGE2_END site={$sitecode}===\n";
