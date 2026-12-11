<?php
/**
 * Read-only diagnosis for AICC instructor history (BUG-03 / BUG-04).
 *
 * Does not insert, update, or delete. Does not call session auto-end.
 * Does not print national IDs, emails, or examinee names.
 *
 * Usage, from any directory, PHP 7.2:
 *   php aicc_0243_instructor_diag.php /path/to/moodle
 *   php aicc_0243_instructor_diag.php /path/to/moodle --lastname=郭 --firstname=軒宏
 *
 * Redirect if the output is long:
 *   php aicc_0243_instructor_diag.php /path/to/moodle > aicc-0243-diag.txt
 */

define('CLI_SCRIPT', true);

$moodleroot = '';
$lastname = '郭';
$firstname = '軒宏';
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--lastname=') === 0) {
        $lastname = substr($arg, 11);
        continue;
    }
    if (strpos($arg, '--firstname=') === 0) {
        $firstname = substr($arg, 12);
        continue;
    }
    if ($arg !== '' && $arg[0] !== '-') {
        $moodleroot = $arg;
    }
}
if ($moodleroot === '' || !is_file($moodleroot . '/config.php')) {
    fwrite(STDERR, "Pass the Moodle root, the directory that contains config.php.\n");
    exit(1);
}

require $moodleroot . '/config.php';

global $DB, $CFG;

echo "AICC instructor history diagnosis\n";
echo "plugin=" . get_config('local_tm_certification', 'version') . "\n";
echo "prefix=" . $CFG->prefix . "\n";
echo "lookup_lastname=" . $lastname . " lookup_firstname=" . $firstname . "\n";
echo "NOTE read-only. Name pairs are reported separately and are not used to assign sessions.\n\n";

$tables = array(
    'local_tm_cert_sessions',
    'local_tm_cert_enrols',
    'local_tm_cert_rollcall',
    'local_tm_cert_assess_res',
    'local_tm_cert_apps',
    'local_tm_cert_instlvl',
    'local_tm_cert_mig_map',
    'local_tm_cert_mig_imp',
);
foreach ($tables as $table) {
    $exists = $DB->get_manager()->table_exists($table) ? 'yes' : 'NO';
    echo "table {$table}={$exists}\n";
}
echo "\n";

if (!$DB->get_manager()->table_exists('local_tm_cert_sessions')) {
    echo "STOP sessions table is missing. Historical sessions were not created in this database.\n";
    exit(0);
}

$totalsessions = (int)$DB->count_records('local_tm_cert_sessions');
$ended = (int)$DB->count_records('local_tm_cert_sessions', array('status' => 0));
$open = (int)$DB->count_records('local_tm_cert_sessions', array('status' => 1));
$otherstatus = $totalsessions - $ended - $open;
$unassigned = (int)$DB->count_records('local_tm_cert_sessions', array('instructorid' => 0));
echo "sessions_total={$totalsessions} status_ended_0={$ended} status_open_1={$open} status_other={$otherstatus}\n";
echo "sessions_instructorid_0={$unassigned}\n";

$missinguser = (int)$DB->count_records_sql(
    "SELECT COUNT(1)
       FROM {local_tm_cert_sessions} s
      WHERE s.instructorid > 0
        AND NOT EXISTS (
            SELECT 1 FROM {user} u WHERE u.id = s.instructorid
        )"
);
$deleteduser = (int)$DB->count_records_sql(
    "SELECT COUNT(1)
       FROM {local_tm_cert_sessions} s
       JOIN {user} u ON u.id = s.instructorid
      WHERE u.deleted = 1"
);
echo "sessions_instructorid_not_in_user={$missinguser}\n";
echo "sessions_instructor_user_deleted={$deleteduser}\n";

$owners = $DB->get_records_sql(
    "SELECT s.instructorid AS id, COUNT(1) AS sessions,
            SUM(CASE WHEN s.status = 0 THEN 1 ELSE 0 END) AS ended_sessions,
            MAX(CASE WHEN u.id IS NULL THEN 0 ELSE 1 END) AS user_exists,
            MAX(u.username) AS username,
            MAX(u.deleted) AS deleted
       FROM {local_tm_cert_sessions} s
       LEFT JOIN {user} u ON u.id = s.instructorid
      GROUP BY s.instructorid
      ORDER BY sessions DESC, s.instructorid ASC",
    null,
    0,
    20
);
echo "instructorid_distribution_top20\n";
foreach ($owners as $row) {
    $username = $row->username === null ? '-' : (string)$row->username;
    echo "  instructorid=" . (int)$row->id
        . " sessions=" . (int)$row->sessions
        . " ended=" . (int)$row->ended_sessions
        . " user_exists=" . (int)$row->user_exists
        . " deleted=" . (int)$row->deleted
        . " username=" . $username . "\n";
}

if ($DB->get_manager()->table_exists('local_tm_cert_mig_map')) {
    $mapcounts = $DB->get_records_sql(
        "SELECT entitytype AS id, COUNT(1) AS n, COUNT(DISTINCT sourceid) AS sources, COUNT(DISTINCT targetid) AS targets
           FROM {local_tm_cert_mig_map}
          GROUP BY entitytype
          ORDER BY entitytype ASC"
    );
    echo "mig_map_by_entity\n";
    if (!$mapcounts) {
        echo "  none\n";
    }
    foreach ($mapcounts as $row) {
        echo "  entity=" . $row->id
            . " rows=" . (int)$row->n
            . " source_ids=" . (int)$row->sources
            . " target_ids=" . (int)$row->targets . "\n";
    }
    $mappedtargets = (int)$DB->count_records('local_tm_cert_mig_map', array('entitytype' => 'session'));
    $sessionsnotmapped = (int)$DB->count_records_sql(
        "SELECT COUNT(1)
           FROM {local_tm_cert_sessions} s
          WHERE NOT EXISTS (
              SELECT 1
                FROM {local_tm_cert_mig_map} m
               WHERE m.entitytype = 'session' AND m.targetid = s.id
          )"
    );
    echo "mig_session_rows={$mappedtargets} sessions_without_mig_map={$sessionsnotmapped}\n";
}

if ($DB->get_manager()->table_exists('local_tm_cert_mig_imp')) {
    $batches = $DB->get_records_sql(
        "SELECT id, packageid, status, addedcount, updatedcount, skippedcount, failedcount, timecreated
           FROM {local_tm_cert_mig_imp}
          ORDER BY id ASC"
    );
    echo "import_batches\n";
    if (!$batches) {
        echo "  none\n";
    }
    foreach ($batches as $batch) {
        echo "  id=" . (int)$batch->id
            . " package=" . $batch->packageid
            . " status=" . $batch->status
            . " added=" . (int)$batch->addedcount
            . " updated=" . (int)$batch->updatedcount
            . " skipped=" . (int)$batch->skippedcount
            . " failed=" . (int)$batch->failedcount
            . " timecreated=" . (int)$batch->timecreated . "\n";
        $raw = $DB->get_field('local_tm_cert_mig_imp', 'errorjson', array('id' => $batch->id));
        echo aicc_0243_error_summary($raw);
    }
}

echo "\naccount_matches\n";
$pairs = array(
    array($lastname, $firstname),
    array($firstname, $lastname),
);
$seen = array();
$accounts = array();
foreach ($pairs as $pair) {
    $rows = $DB->get_records_sql(
        "SELECT id, username, firstname, lastname, institution, deleted, suspended, auth
           FROM {user}
          WHERE lastname = :lastname AND firstname = :firstname
          ORDER BY id ASC",
        array('lastname' => $pair[0], 'firstname' => $pair[1])
    );
    echo "  pair lastname=" . $pair[0] . " firstname=" . $pair[1] . " matches=" . count($rows) . "\n";
    foreach ($rows as $row) {
        if (isset($seen[(int)$row->id])) {
            continue;
        }
        $seen[(int)$row->id] = true;
        $accounts[] = $row;
        echo "    userid=" . (int)$row->id
            . " username=" . $row->username
            . " deleted=" . (int)$row->deleted
            . " suspended=" . (int)$row->suspended
            . " auth=" . $row->auth
            . " institution=" . aicc_0243_short($row->institution) . "\n";
    }
}

if (!$accounts) {
    echo "CLASSIFICATION no AICC user has this name in either field order.\n";
    echo "The logged-in account is therefore not this name pair, or the name is stored in another field.\n";
    echo "Do not assign sessions by name similarity.\n";
    exit(0);
}

foreach ($accounts as $account) {
    $uid = (int)$account->id;
    echo "\naccount_userid={$uid}\n";
    $direct = (int)$DB->count_records('local_tm_cert_sessions', array('instructorid' => $uid));
    $directended = (int)$DB->count_records('local_tm_cert_sessions', array('instructorid' => $uid, 'status' => 0));
    $directopen = (int)$DB->count_records('local_tm_cert_sessions', array('instructorid' => $uid, 'status' => 1));
    echo "  my_courses_query_sessions={$direct}\n";
    echo "  dashboard_query_ended_sessions={$directended}\n";
    echo "  open_sessions={$directopen}\n";

    if ($DB->get_manager()->table_exists('local_tm_cert_instlvl')) {
        $levels = (int)$DB->count_records('local_tm_cert_instlvl', array('userid' => $uid));
        echo "  instructor_level_rows={$levels}\n";
    }
    if ($DB->get_manager()->table_exists('local_tm_cert_apps')) {
        $asapplicant = (int)$DB->count_records('local_tm_cert_apps', array('applicantid' => $uid));
        $asinstructor = (int)$DB->count_records('local_tm_cert_apps', array('instructorid' => $uid));
        echo "  applications_as_applicant={$asapplicant} applications_as_instructor={$asinstructor}\n";
    }

    $linked = aicc_0243_child_counts($uid);
    echo "  approved_enrols_on_those_sessions=" . $linked['enrols'] . "\n";
    echo "  rollcall_rows_on_those_sessions=" . $linked['rollcall'] . "\n";
    echo "  assess_res_rows_on_those_sessions=" . $linked['results'] . "\n";

    $sourceids = array();
    if ($DB->get_manager()->table_exists('local_tm_cert_mig_map')) {
        $maps = $DB->get_records_sql(
            "SELECT id, sourceid, targetid, naturalkey
               FROM {local_tm_cert_mig_map}
              WHERE entitytype = :etype AND targetid = :targetid
              ORDER BY id ASC",
            array('etype' => 'user', 'targetid' => $uid)
        );
        echo "  user_mig_map_rows=" . count($maps) . "\n";
        foreach ($maps as $map) {
            $sourceids[] = (int)$map->sourceid;
            echo "    sourceid=" . (int)$map->sourceid
                . " targetid=" . (int)$map->targetid
                . " naturalkey=" . $map->naturalkey . "\n";
            $key = (string)$map->naturalkey;
            if ($key !== '') {
                $likesql = $DB->sql_like('naturalkey', ':needle', false);
                $bykey = (int)$DB->count_records_select(
                    'local_tm_cert_mig_map',
                    "entitytype = 'session' AND " . $likesql,
                    array('needle' => '%|' . $DB->sql_like_escape($key) . '|%')
                );
                echo "    session_mig_rows_with_that_username_key={$bykey}\n";
            }
        }
        foreach ($sourceids as $sourceid) {
            if ($sourceid > 0 && $sourceid !== $uid) {
                $raw = (int)$DB->count_records('local_tm_cert_sessions', array('instructorid' => $sourceid));
                echo "  sessions_still_storing_source_instructorid_{$sourceid}={$raw}\n";
            }
        }
    }

    echo "  CLASSIFICATION " . aicc_0243_class($totalsessions, $direct, $directended, $unassigned, $missinguser) . "\n";
}

echo "\nquery_definitions\n";
echo "  dashboard: local_tm_cert_sessions.instructorid = logged_in_user AND instructorid <> 0 AND status = 0\n";
echo "  my_courses: local_tm_cert_sessions.instructorid = logged_in_user, then optional name/status/level/year filters\n";
echo "  status 0 is ended. status 1 is open. There is no second instructor column.\n";
exit(0);

/**
 * @param string|null $value
 * @return string
 */
function aicc_0243_short($value) {
    $value = trim((string)$value);
    if ($value === '') {
        return '-';
    }
    if (function_exists('core_text')) {
        if (\core_text::strlen($value) > 40) {
            return \core_text::substr($value, 0, 40);
        }
        return $value;
    }
    if (strlen($value) > 80) {
        return substr($value, 0, 80);
    }
    return $value;
}

/**
 * @param int $userid
 * @return array{enrols:int,rollcall:int,results:int}
 */
function aicc_0243_child_counts($userid) {
    global $DB;
    $out = array('enrols' => 0, 'rollcall' => 0, 'results' => 0);
    if ($DB->get_manager()->table_exists('local_tm_cert_enrols')) {
        $out['enrols'] = (int)$DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {local_tm_cert_enrols} e
               JOIN {local_tm_cert_sessions} s ON s.id = e.sessionid
              WHERE s.instructorid = :uid AND e.status = 1",
            array('uid' => $userid)
        );
    }
    if ($DB->get_manager()->table_exists('local_tm_cert_rollcall')) {
        $out['rollcall'] = (int)$DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {local_tm_cert_rollcall} r
               JOIN {local_tm_cert_enrols} e ON e.id = r.enrolid
               JOIN {local_tm_cert_sessions} s ON s.id = e.sessionid
              WHERE s.instructorid = :uid",
            array('uid' => $userid)
        );
    }
    if ($DB->get_manager()->table_exists('local_tm_cert_assess_res')) {
        $out['results'] = (int)$DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {local_tm_cert_assess_res} a
               JOIN {local_tm_cert_enrols} e ON e.id = a.enrolid
               JOIN {local_tm_cert_sessions} s ON s.id = e.sessionid
              WHERE s.instructorid = :uid",
            array('uid' => $userid)
        );
    }
    return $out;
}

/**
 * @param mixed $raw
 * @return string
 */
function aicc_0243_error_summary($raw) {
    if (!is_string($raw) || trim($raw) === '') {
        return "    errors=0\n";
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return "    errors=unreadable\n";
    }
    $counts = array();
    foreach ($decoded as $item) {
        $message = '';
        if (is_array($item) && isset($item['error'])) {
            $message = (string)$item['error'];
        } else if (is_string($item)) {
            $message = $item;
        }
        $message = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email]', $message);
        $message = preg_replace('/\d+/', '#', $message);
        if (function_exists('core_text') && \core_text::strlen($message) > 90) {
            $message = \core_text::substr($message, 0, 90);
        } else if (strlen($message) > 140) {
            $message = substr($message, 0, 140);
        }
        if ($message === '') {
            $message = '[empty]';
        }
        if (!isset($counts[$message])) {
            $counts[$message] = 0;
        }
        $counts[$message]++;
    }
    $lines = "    error_items=" . count($decoded) . "\n";
    $shown = 0;
    foreach ($counts as $message => $count) {
        $shown++;
        if ($shown > 12) {
            $lines .= "    error_more=" . (count($counts) - 12) . "\n";
            break;
        }
        $lines .= "    error_x{$count} " . $message . "\n";
    }
    return $lines;
}

/**
 * @param int $total
 * @param int $direct
 * @param int $ended
 * @param int $unassigned
 * @param int $missinguser
 * @return string
 */
function aicc_0243_class($total, $direct, $ended, $unassigned, $missinguser) {
    if ($total === 0) {
        return 'historical_sessions_not_present';
    }
    if ($direct > 0 && $ended > 0) {
        return 'sessions_are_linked_to_this_user_and_include_ended_rows';
    }
    if ($direct > 0 && $ended === 0) {
        return 'sessions_linked_but_none_have_ended_status';
    }
    if ($unassigned > 0 && $missinguser === 0) {
        return 'sessions_exist_but_this_user_owns_none_and_some_instructorids_are_0';
    }
    if ($missinguser > 0) {
        return 'sessions_exist_but_this_user_owns_none_and_some_instructorids_match_no_user';
    }
    return 'sessions_exist_but_this_user_owns_none';
}
