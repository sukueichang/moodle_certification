<?php
/**
 * Generate two pasteable Stage-2 shell blocks (TM + AICC) with one ephemeral HMAC secret.
 *
 * Prints to stdout only. Does NOT write the secret into the repository.
 *
 *   php generate_stage2_paste.php
 *   php generate_stage2_paste.php --secret=HEX   # optional override for re-print
 *
 * PHP 7.2+.
 */

$secret = '';
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--secret=') === 0) {
        $secret = substr($arg, 9);
    }
}
if ($secret === '') {
    try {
        $secret = bin2hex(random_bytes(24));
    } catch (Exception $e) {
        $secret = sha1(uniqid((string)mt_rand(), true) . microtime(true));
    }
}

/**
 * @param string $site tm|aicc
 * @param string $secret
 * @return string
 */
function stage2_build_paste($site, $secret) {
    $sitejs = ($site === 'aicc') ? 'aicc' : 'tm';
    $isai = ($sitejs === 'aicc');

    // Bash: subshell only — never exit the login shell.
    $php = <<<'PHP'
define("CLI_SCRIPT", true);
require("/usr/moodle/mymoodle/config.php");
global $DB, $CFG;
$secret = getenv("TM_STAGE2_HMAC_SECRET");
if ($secret === false || $secret === "") {
    echo "ERROR: internal secret missing (SSH session stays open)\n";
} else {
function s2_norm($s) {
    $s = trim((string)$s);
    return class_exists("core_text") ? core_text::strtolower($s) : strtolower($s);
}
function s2_hmac($secret, $s) {
    return hash_hmac("sha256", $s, $secret);
}
$sitecode = "SITECODE_PLACEHOLDER";
$roles = array();
$raw = (string)get_config("local_tm_certification", "roles_instruct");
foreach (preg_split("/\s*,\s*/", $raw, -1, PREG_SPLIT_NO_EMPTY) as $rid) {
    $rid = (int)$rid;
    if ($rid > 0) { $roles[] = $rid; }
}
$roles = array_values(array_unique($roles));
if (!$roles) { $roles = array(2, 24); }
$sysctx = context_system::instance();
list($ins, $rp) = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED, "r");
$rp["ctx"] = $sysctx->id;
$instrids = $DB->get_fieldset_sql(
    "SELECT DISTINCT ra.userid FROM {role_assignments} ra
       JOIN {user} u ON u.id = ra.userid
      WHERE ra.contextid = :ctx AND ra.roleid $ins AND u.deleted = 0 AND u.id > 1",
    $rp
);
$instrset = array_fill_keys(array_map("intval", $instrids), true);
$maps = array();
$maprows = 0; $dupsrc = 0; $duptgt = 0; $missingtgt = 0; $maplines = array();
if ($sitecode === "aicc" && $DB->get_manager()->table_exists("local_tm_cert_mig_map")) {
    $rawmaps = $DB->get_records_select("local_tm_cert_mig_map", "entitytype = ?", array("user"), "", "id, sourceid, targetid");
    $maprows = count($rawmaps);
    $srcc = array(); $tgtc = array();
    foreach ($rawmaps as $m) {
        $tid = (int)$m->targetid; $sid = (int)$m->sourceid;
        $maps[$tid] = $sid;
        $maplines[] = "target_uid={$tid}|source_uid={$sid}|target_is_instr=" . (isset($instrset[$tid]) ? 1 : 0);
        if (!isset($srcc[$sid])) { $srcc[$sid] = 0; } $srcc[$sid]++;
        if (!isset($tgtc[$tid])) { $tgtc[$tid] = 0; } $tgtc[$tid]++;
    }
    foreach ($srcc as $c) { if ($c > 1) { $dupsrc++; } }
    foreach ($tgtc as $c) { if ($c > 1) { $duptgt++; } }
    $missingtgt = (int)$DB->count_records_sql(
        "SELECT COUNT(1) FROM {local_tm_cert_mig_map} m
           LEFT JOIN {user} u ON u.id = m.targetid AND u.deleted = 0
          WHERE m.entitytype = ? AND u.id IS NULL", array("user"));
}
$instrusers = array();
if (!empty($instrids)) {
    list($uins, $up) = $DB->get_in_or_equal(array_map("intval", $instrids), SQL_PARAMS_NAMED, "u");
    $instrusers = $DB->get_records_sql(
        "SELECT id, username, email, firstname, lastname, auth, suspended FROM {user}
          WHERE id $uins AND deleted = 0 ORDER BY id", $up);
}
$authc = array(); $instrlines = array(); $withmap = 0; $localuserdup = 0; $localemaildup = 0; $conflictlines = array();
foreach ($instrusers as $u) {
    $uid = (int)$u->id;
    $nu = s2_norm($u->username); $ne = s2_norm($u->email);
    $hu = s2_hmac($secret, "u|" . $nu);
    $he = s2_hmac($secret, "e|" . $ne);
    $hn = s2_hmac($secret, "n|" . s2_norm($u->firstname) . "\0" . s2_norm($u->lastname));
    if (!isset($authc[$u->auth])) { $authc[$u->auth] = 0; } $authc[$u->auth]++;
    $mig = 0;
    if ($sitecode === "aicc" && isset($maps[$uid])) { $mig = (int)$maps[$uid]; if ($mig > 0) { $withmap++; } }
    $sameuser = (int)$DB->count_records_sql(
        "SELECT COUNT(1) FROM {user} WHERE deleted = 0 AND id > 1 AND id <> :id AND LOWER(TRIM(username)) = :nu",
        array("id" => $uid, "nu" => $nu));
    $sameemail = 0; $noninstr_user = 0; $noninstr_email = 0;
    if ($ne !== "") {
        $sameemail = (int)$DB->count_records_sql(
            "SELECT COUNT(1) FROM {user} WHERE deleted = 0 AND id > 1 AND id <> :id AND LOWER(TRIM(email)) = :ne",
            array("id" => $uid, "ne" => $ne));
    }
    if ($sameuser > 0) {
        $localuserdup++;
        $others = $DB->get_records_sql(
            "SELECT id, auth FROM {user} WHERE deleted = 0 AND id > 1 AND id <> :id AND LOWER(TRIM(username)) = :nu",
            array("id" => $uid, "nu" => $nu));
        foreach ($others as $o) {
            $oi = isset($instrset[(int)$o->id]) ? 1 : 0;
            if (!$oi) { $noninstr_user++; }
            $conflictlines[] = "kind=username_local|instr_uid={$uid}|other_uid={$o->id}|other_instr={$oi}|other_auth={$o->auth}|hu={$hu}";
        }
    }
    if ($sameemail > 0) {
        $localemaildup++;
        $others = $DB->get_records_sql(
            "SELECT id, auth FROM {user} WHERE deleted = 0 AND id > 1 AND id <> :id AND LOWER(TRIM(email)) = :ne",
            array("id" => $uid, "ne" => $ne));
        foreach ($others as $o) {
            $oi = isset($instrset[(int)$o->id]) ? 1 : 0;
            if (!$oi) { $noninstr_email++; }
            $conflictlines[] = "kind=email_local|instr_uid={$uid}|other_uid={$o->id}|other_instr={$oi}|other_auth={$o->auth}|he={$he}";
        }
    }
    if ($sitecode === "aicc") {
        $instrlines[] = "uid={$uid}|auth={$u->auth}|susp={$u->suspended}|hu={$hu}|he={$he}|hn={$hn}|mig_src={$mig}|local_user_collisions={$sameuser}|local_email_collisions={$sameemail}|noninstr_user_collisions={$noninstr_user}|noninstr_email_collisions={$noninstr_email}";
    } else {
        $instrlines[] = "uid={$uid}|auth={$u->auth}|susp={$u->suspended}|hu={$hu}|he={$he}|hn={$hn}|local_user_collisions={$sameuser}|local_email_collisions={$sameemail}|noninstr_user_collisions={$noninstr_user}|noninstr_email_collisions={$noninstr_email}";
    }
}
echo "===STAGE2_BEGIN site={$sitecode}===\n";
echo "moodle_release=" . $CFG->release . "\nwwwroot=" . $CFG->wwwroot . "\n";
echo "roles_instruct=" . implode(",", $roles) . "\ncontext=system id=" . $sysctx->id . "\n";
echo "instructor_count=" . count($instrlines) . "\nauth_breakdown_instructors=" . json_encode($authc) . "\n";
echo "instructors_with_local_username_collision=" . $localuserdup . "\ninstructors_with_local_email_collision=" . $localemaildup . "\n";
echo "hmac_algo=hmac-sha256 fields=username,email,firstname+lastname normalized=trim+lower\n";
echo "note=no_password_no_hash_no_raw_pii;secret_not_printed;instructors_and_local_conflicts_only\n";
if ($sitecode === "aicc") {
    echo "user_map_rows=" . $maprows . "\ninstructors_with_map=" . $withmap . "\n";
    echo "dup_source_groups=" . $dupsrc . "\ndup_target_groups=" . $duptgt . "\nmissing_targets=" . $missingtgt . "\n";
}
echo "===INSTRUCTORS===\n";
foreach ($instrlines as $line) { echo $line . "\n"; }
if ($sitecode === "aicc") {
    echo "===MIG_MAP_USER===\n";
    foreach ($maplines as $line) { echo $line . "\n"; }
}
echo "===LOCAL_CONFLICTS===\n";
if (!$conflictlines) { echo "none\n"; } else { foreach ($conflictlines as $line) { echo $line . "\n"; } }
echo "===STAGE2_END site={$sitecode}===\n";
} // end secret ok
PHP;

    $php = str_replace('SITECODE_PLACEHOLDER', $sitejs, $php);
    // Bash single quotes preserve backslashes; only break/reopen on apostrophe.
    $phpesc = str_replace("'", "'\\''", $php);

    $label = ($sitejs === 'tm') ? 'TM Online Training (PuTTY)' : 'AICC (Linux Terminal)';
    $out = "# === PASTE BLOCK: {$label} ===\n";
    $out .= "# Session-safe: runs in a subshell; never exits your login shell.\n";
    $out .= "(\n";
    $out .= "  cd /tmp || true\n";
    $out .= "  TM_STAGE2_HMAC_SECRET='" . str_replace("'", "'\\''", $secret) . "'\n";
    $out .= "  export TM_STAGE2_HMAC_SECRET\n";
    $out .= "  sudo -u apache -E php -r '" . $phpesc . "'\n";
    $out .= "  php_rc=\$?\n";
    $out .= "  unset TM_STAGE2_HMAC_SECRET\n";
    $out .= "  if [ \"\$php_rc\" -ne 0 ]; then echo \"NOTE: php exited \$php_rc (SSH session kept open)\"; fi\n";
    $out .= "  true\n";
    $out .= ")\n";
    return $out;
}

echo "# Stage-2 paste commands — ephemeral secret is embedded below.\n";
echo "# Do NOT commit this output. Do NOT reuse secret as a production key.\n";
echo "# After Owner finishes, discard this chat artefact / rotate if leaked.\n\n";
echo stage2_build_paste('tm', $secret);
echo "\n";
echo stage2_build_paste('aicc', $secret);
echo "\n# End of generated paste commands.\n";
