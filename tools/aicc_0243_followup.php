<?php
/**
 * Read-only follow-up for the AICC instructor account and migration window.
 *
 * Does not insert, update, or delete. Does not call session auto-end.
 * Does not print emails, national IDs, or examinee names.
 *
 * Run as the web user (apache) so Moodle can read dataroot:
 *   php aicc_0243_followup.php /usr/moodle/mymoodle
 *   php aicc_0243_followup.php /usr/moodle/mymoodle --username=THE_LOGIN_NAME
 */

define('CLI_SCRIPT', true);

$moodleroot = '';
$username = '';
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--username=') === 0) {
        $username = substr($arg, 11);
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

global $DB;

echo "AICC follow-up (read-only)\n";
echo "plugin=" . get_config('local_tm_certification', 'version') . "\n";
echo "NOTE names below are listed for the Owner to identify the login. They are not used to assign sessions.\n\n";

/**
 * @param int $ts
 * @return string
 */
function aicc_0243_taipei($ts) {
    $ts = (int)$ts;
    if ($ts <= 0) {
        return '-';
    }
    $dt = new DateTime('@' . $ts);
    $dt->setTimezone(new DateTimeZone('Asia/Taipei'));
    return $dt->format('Y-m-d');
}

/**
 * @param stdClass $user
 */
function aicc_0243_print_user($user) {
    $inst = isset($user->institution) ? (string)$user->institution : '';
    if (strlen($inst) > 40) {
        $inst = substr($inst, 0, 40);
    }
    echo '  id=' . (int)$user->id
        . ' username=' . (string)$user->username
        . ' lastname=' . (string)$user->lastname
        . ' firstname=' . (string)$user->firstname
        . ' institution=' . ($inst === '' ? '-' : $inst)
        . ' auth=' . (string)$user->auth
        . ' deleted=' . (int)$user->deleted
        . ' suspended=' . (int)$user->suspended
        . "\n";
}

echo "user_1585\n";
$user1585 = $DB->get_record('user', array('id' => 1585), 'id,username,firstname,lastname,institution,auth,deleted,suspended');
if (!$user1585) {
    echo "  missing\n";
} else {
    aicc_0243_print_user($user1585);
    $levels = $DB->get_records('local_tm_cert_instlvl', array('userid' => 1585), 'certlevel ASC', 'id,certlevel,active');
    if (!$levels) {
        echo "  instructor_levels=0\n";
    }
    foreach ($levels as $level) {
        echo '  instructor_level=' . $level->certlevel . ' active=' . (int)$level->active . "\n";
    }
    $sessions = $DB->get_records('local_tm_cert_sessions', array('instructorid' => 1585), 'starttime ASC',
        'id,name,certlevel,status,starttime,endtime');
    echo '  sessions=' . count($sessions) . "\n";
    foreach ($sessions as $session) {
        $name = (string)$session->name;
        if (strlen($name) > 40) {
            $name = substr($name, 0, 40);
        }
        echo '  session id=' . (int)$session->id
            . ' level=' . $session->certlevel
            . ' status=' . (int)$session->status
            . ' start=' . aicc_0243_taipei($session->starttime)
            . ' end=' . aicc_0243_taipei($session->endtime)
            . ' name=' . $name
            . "\n";
    }
}
echo "\n";

echo "active_name_or_school_candidates\n";
$params = array(
    'a1' => '%郭%',
    'a2' => '%郭%',
    'a3' => '%軒宏%',
    'a4' => '%軒宏%',
    'a5' => '%高雄高工%',
    'a6' => '%ksvs%',
    'a7' => '%leaderbert%',
);
$sql = "SELECT id, username, firstname, lastname, institution, auth, deleted, suspended
          FROM {user}
         WHERE deleted = 0
           AND (" . $DB->sql_like('lastname', ':a1', false)
    . " OR " . $DB->sql_like('firstname', ':a2', false)
    . " OR " . $DB->sql_like('lastname', ':a3', false)
    . " OR " . $DB->sql_like('firstname', ':a4', false)
    . " OR " . $DB->sql_like('institution', ':a5', false)
    . " OR " . $DB->sql_like('username', ':a6', false)
    . " OR " . $DB->sql_like('username', ':a7', false) . ")
      ORDER BY id ASC";
$candidates = $DB->get_records_sql($sql, $params, 0, 30);
echo '  rows=' . count($candidates) . "\n";
foreach ($candidates as $candidate) {
    aicc_0243_print_user($candidate);
    $owned = $DB->count_records('local_tm_cert_sessions', array('instructorid' => (int)$candidate->id));
    echo '    owned_sessions=' . (int)$owned . "\n";
}
echo "\n";

echo "login_username\n";
if ($username === '') {
    echo "  not_supplied\n";
    echo "  Re-run with --username= set to the exact name typed on the login form.\n";
} else {
    $matches = $DB->get_records_select(
        'user',
        'username = :u OR email = :e',
        array('u' => $username, 'e' => $username),
        'id ASC',
        'id,username,firstname,lastname,institution,auth,deleted,suspended',
        0,
        5
    );
    echo '  matches=' . count($matches) . "\n";
    foreach ($matches as $match) {
        aicc_0243_print_user($match);
        $owned = $DB->count_records('local_tm_cert_sessions', array('instructorid' => (int)$match->id));
        $ended = $DB->count_records('local_tm_cert_sessions', array(
            'instructorid' => (int)$match->id,
            'status' => 0,
        ));
        echo '    my_courses_sessions=' . (int)$owned . ' dashboard_ended_sessions=' . (int)$ended . "\n";
    }
}
echo "\n";

echo "import_window\n";
$batches = $DB->get_records('local_tm_cert_mig_imp', null, 'id ASC');
foreach ($batches as $batch) {
    echo '  id=' . (int)$batch->id
        . ' package=' . $batch->packageid
        . ' status=' . $batch->status
        . ' date_from=' . aicc_0243_taipei($batch->datefrom)
        . ' date_to=' . aicc_0243_taipei($batch->dateto)
        . ' export_time=' . aicc_0243_taipei($batch->exporttime)
        . ' added=' . (int)$batch->addedcount
        . ' updated=' . (int)$batch->updatedcount
        . ' skipped=' . (int)$batch->skippedcount
        . ' failed=' . (int)$batch->failedcount
        . "\n";
    $summary = json_decode((string)$batch->summaryjson, true);
    if (!is_array($summary)) {
        echo "  summary_sessions=missing\n";
        continue;
    }
    foreach (array('sessions', 'enrols', 'rollcall', 'assess_res', 'users', 'venues') as $entity) {
        if (!isset($summary[$entity]) || !is_array($summary[$entity])) {
            echo '  summary_' . $entity . "=missing\n";
            continue;
        }
        $row = $summary[$entity];
        echo '  summary_' . $entity
            . ' added=' . (int)(isset($row['added']) ? $row['added'] : 0)
            . ' updated=' . (int)(isset($row['updated']) ? $row['updated'] : 0)
            . ' skipped=' . (int)(isset($row['skipped']) ? $row['skipped'] : 0)
            . ' stale_skipped=' . (int)(isset($row['stale_skipped']) ? $row['stale_skipped'] : 0)
            . ' failed=' . (int)(isset($row['failed']) ? $row['failed'] : 0)
            . "\n";
    }
}
echo "\n";

echo "session_inventory\n";
$sessions = $DB->get_records('local_tm_cert_sessions', null, 'starttime ASC, id ASC',
    'id,name,certlevel,status,starttime,timecreated,instructorid');
$maps = $DB->get_records_select(
    'local_tm_cert_mig_map',
    'entitytype = :t',
    array('t' => 'session'),
    'id ASC',
    'id,sourceid,targetid'
);
$mapped = array();
foreach ($maps as $map) {
    $mapped[(int)$map->targetid] = (int)$map->sourceid;
}
$enrolcounts = $DB->get_records_sql(
    "SELECT sessionid, COUNT(1) AS n FROM {local_tm_cert_enrols} GROUP BY sessionid"
);
$rollcounts = $DB->get_records_sql(
    "SELECT sessionid, COUNT(1) AS n FROM {local_tm_cert_rollcall} GROUP BY sessionid"
);
$assesscounts = $DB->get_records_sql(
    "SELECT e.sessionid AS sessionid, COUNT(1) AS n
       FROM {local_tm_cert_assess_res} r
       JOIN {local_tm_cert_enrols} e ON e.id = r.enrolid
      GROUP BY e.sessionid"
);
$years = array();
$mappedsessions = 0;
foreach ($sessions as $session) {
    $instructor = $DB->get_record('user', array('id' => (int)$session->instructorid), 'id,username', IGNORE_MISSING);
    $uname = $instructor ? (string)$instructor->username : '-';
    $sid = (int)$session->id;
    $hasmap = isset($mapped[$sid]) ? 'yes' : 'no';
    if ($hasmap === 'yes') {
        $mappedsessions++;
    }
    $year = aicc_0243_taipei($session->starttime);
    $year = ($year === '-') ? '-' : substr($year, 0, 4);
    if (!isset($years[$year])) {
        $years[$year] = 0;
    }
    $years[$year]++;
    $name = (string)$session->name;
    if (strlen($name) > 40) {
        $name = substr($name, 0, 40);
    }
    $enroln = isset($enrolcounts[$sid]) ? (int)$enrolcounts[$sid]->n : 0;
    $rolln = isset($rollcounts[$sid]) ? (int)$rollcounts[$sid]->n : 0;
    $assessn = isset($assesscounts[$sid]) ? (int)$assesscounts[$sid]->n : 0;
    echo '  id=' . $sid
        . ' mapped=' . $hasmap
        . ' status=' . (int)$session->status
        . ' level=' . $session->certlevel
        . ' start=' . aicc_0243_taipei($session->starttime)
        . ' created=' . aicc_0243_taipei($session->timecreated)
        . ' instructor=' . $uname
        . ' enrols=' . $enroln
        . ' rollcall=' . $rolln
        . ' assess=' . $assessn
        . ' name=' . $name
        . "\n";
}
echo '  mapped_sessions=' . $mappedsessions . ' unmapped_sessions=' . (count($sessions) - $mappedsessions) . "\n";
foreach ($years as $year => $count) {
    echo '  start_year=' . $year . ' sessions=' . $count . "\n";
}
exit(0);
