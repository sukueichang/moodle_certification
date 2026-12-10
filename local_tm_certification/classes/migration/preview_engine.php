<?php
/**
 * Dry-run preview engine & canonical natural-key/freshness helpers for Site B
 * Certification Data Migration Importer (MIGRATION_CONTRACT_V1 v1.0.0).
 *
 * Performs a strictly read-only analysis of all 9 migration categories against
 * Site B's current database state, detecting conflicts, stale packages, and
 * structural mismatches before any write occurs.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\migration;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/context_matcher.php');
require_once(__DIR__ . '/../orphan_cleanup_manager.php');

class preview_engine {

    const MAX_DETAIL_ITEMS = 200;

    /** 5-way candidate ID conflict classification codes (0.22.1-AICC). */
    const CAND_CONFLICT_ACTIVE_USER = 'CANDIDATE_CONFLICT_ACTIVE_USER';
    const CAND_CONFLICT_DELETED_CLEAN = 'CANDIDATE_CONFLICT_DELETED_USER_CLEAN';
    const CAND_CONFLICT_DELETED_INPROGRESS = 'CANDIDATE_CONFLICT_DELETED_USER_INPROGRESS_ONLY';
    const CAND_CONFLICT_DELETED_HISTORY = 'CANDIDATE_CONFLICT_DELETED_USER_HAS_HISTORY';
    const CAND_CONFLICT_MISSING_USER = 'CANDIDATE_CONFLICT_MISSING_USER';

    /**
     * Compute deterministic SHA-256 hash over an associative array of fields.
     *
     * @param array $fields
     * @return string
     */
    public static function canonical_hash(array $fields): string {
        ksort($fields);
        $json = json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return hash('sha256', (string)$json);
    }

    /**
     * Canonical natural key for a Moodle user row.
     *
     * @param array $userrow
     * @return string
     */
    public static function user_natural_key(array $userrow): string {
        return strtolower(trim((string)($userrow['username'] ?? '')));
    }

    /**
     * Canonical natural key for a certification venue.
     *
     * @param array $venue
     * @return string
     */
    public static function venue_natural_key(array $venue): string {
        $level = strtolower(trim((string)($venue['certlevel'] ?? '')));
        $code = trim((string)($venue['venuecode'] ?? ''));
        if ($code !== '') {
            return $level . '|' . $code;
        }
        $name = trim((string)($venue['name'] ?? ''));
        return $level . '|name:' . $name;
    }

    /**
     * Canonical natural key for a certification session.
     *
     * @param array $session
     * @param array $userkeymap  source_userid => user_natural_key
     * @param array $venuekeymap source_venueid => venue_natural_key
     * @return string
     */
    public static function session_natural_key(array $session, array $userkeymap, array $venuekeymap): string {
        $level = strtolower(trim((string)($session['certlevel'] ?? '')));
        $vid = isset($session['venueid']) ? (int)$session['venueid'] : 0;
        $iid = isset($session['instructorid']) ? (int)$session['instructorid'] : 0;
        $vkey = isset($venuekeymap[$vid]) ? $venuekeymap[$vid] : ('vid:' . $vid);
        $ikey = isset($userkeymap[$iid]) ? $userkeymap[$iid] : ('uid:' . $iid);
        $st = isset($session['starttime']) ? (int)$session['starttime'] : 0;
        $et = isset($session['endtime']) ? (int)$session['endtime'] : 0;
        return $level . '|' . $vkey . '|' . $ikey . '|' . $st . '|' . $et;
    }

    /**
     * Canonical natural key for an opening application.
     *
     * @param array $app
     * @param array $userkeymap  source_userid => user_natural_key
     * @param array $venuekeymap source_venueid => venue_natural_key
     * @return string
     */
    public static function app_natural_key(array $app, array $userkeymap, array $venuekeymap): string {
        $aid = isset($app['applicantid']) ? (int)$app['applicantid'] : 0;
        $iid = isset($app['instructorid']) ? (int)$app['instructorid'] : 0;
        $vid = isset($app['venueid']) ? (int)$app['venueid'] : 0;
        $akey = isset($userkeymap[$aid]) ? $userkeymap[$aid] : ('uid:' . $aid);
        $ikey = isset($userkeymap[$iid]) ? $userkeymap[$iid] : ('uid:' . $iid);
        $level = strtolower(trim((string)($app['certlevel'] ?? '')));
        $vkey = isset($venuekeymap[$vid]) ? $venuekeymap[$vid] : ('vid:' . $vid);
        $st = isset($app['starttime']) ? (int)$app['starttime'] : 0;
        $et = isset($app['endtime']) ? (int)$app['endtime'] : 0;
        return $akey . '|' . $ikey . '|' . $level . '|' . $vkey . '|' . $st . '|' . $et;
    }

    /**
     * Shared canonical hashes across preview_engine and importer (0.22.2-AICC).
     * Guarantees preview and execution always compare identical business fields.
     */
    public static function hash_user(array $row): string {
        return self::canonical_hash([
            'firstname' => (string)($row['firstname'] ?? ''),
            'lastname' => (string)($row['lastname'] ?? ''),
            'email' => (string)($row['email'] ?? ''),
            'institution' => (string)($row['institution'] ?? ''),
            'department' => (string)($row['department'] ?? ''),
            'phone1' => (string)($row['phone1'] ?? ''),
            'phone2' => (string)($row['phone2'] ?? ''),
            'suspended' => (int)($row['suspended'] ?? 0),
        ]);
    }

    public static function hash_venue(array $row): string {
        return self::canonical_hash([
            'venuecode' => trim((string)($row['venuecode'] ?? '')),
            'name' => (string)($row['name'] ?? ''),
            'certlevel' => (string)($row['certlevel'] ?? 'basic'),
            'passedat' => (isset($row['passedat']) && $row['passedat'] !== null && $row['passedat'] !== '')
                ? (int)$row['passedat']
                : 0,
            'active' => isset($row['active']) ? (int)$row['active'] : 1,
        ]);
    }

    public static function hash_instlvl(array $row): string {
        return self::canonical_hash([
            'active' => isset($row['active']) ? (int)$row['active'] : 1,
        ]);
    }

    public static function hash_instrcert(array $row): string {
        return self::canonical_hash([
            'certifiedat' => (isset($row['certifiedat']) && $row['certifiedat'] !== null && $row['certifiedat'] !== '')
                ? (int)$row['certifiedat']
                : 0,
            'renewedat' => (isset($row['renewedat']) && $row['renewedat'] !== null && $row['renewedat'] !== '')
                ? (int)$row['renewedat']
                : 0,
        ]);
    }

    public static function hash_assess_comp(array $row, int $mappedquizcmid): string {
        $code = (string)($row['code'] ?? '');
        $type = (string)($row['type'] ?? ($row['comptype'] ?? 'manual'));
        $label = (string)($row['label'] ?? ($row['name'] ?? $code));
        $passscore = isset($row['passscore'])
            ? (float)$row['passscore']
            : (isset($row['passmark']) ? (float)$row['passmark'] : 0.0);
        return self::canonical_hash([
            'type' => $type,
            'label' => $label,
            'passscore' => number_format($passscore, 2, '.', ''),
            'required' => isset($row['required']) ? (int)$row['required'] : 1,
            'sortorder' => isset($row['sortorder']) ? (int)$row['sortorder'] : 0,
            'quizcmid' => $mappedquizcmid,
            'active' => isset($row['active']) ? (int)$row['active'] : 1,
        ]);
    }

    public static function hash_session(array $row, int $targetcourseid, int $mappedattcmid): string {
        return self::canonical_hash([
            'courseid' => $targetcourseid,
            'name' => (string)($row['name'] ?? ($row['sessionname'] ?? '')),
            'venue' => (string)($row['venue'] ?? ''),
            'status' => isset($row['status']) ? (int)$row['status'] : 1,
            'attendancecmid' => $mappedattcmid,
        ]);
    }

    public static function hash_enrol(array $row): string {
        $pscore = (isset($row['practicalscore']) && $row['practicalscore'] !== null && $row['practicalscore'] !== '')
            ? number_format((float)$row['practicalscore'], 2, '.', '')
            : '';
        return self::canonical_hash([
            'status' => isset($row['status']) ? (int)$row['status'] : 1,
            'practicalscore' => $pscore,
            'practicalpass' => isset($row['practicalpass']) ? (int)$row['practicalpass'] : 0,
        ]);
    }

    public static function hash_rollcall(array $row): string {
        return self::canonical_hash([
            'status' => (string)($row['status'] ?? 'present'),
            'source' => (string)($row['source'] ?? 'staff'),
            'timemarked' => isset($row['timemarked']) ? (int)$row['timemarked'] : 0,
        ]);
    }

    public static function hash_assess_res(array $row): string {
        $score = (isset($row['score']) && $row['score'] !== null && $row['score'] !== '')
            ? number_format((float)$row['score'], 2, '.', '')
            : '';
        return self::canonical_hash([
            'score' => $score,
            'passed' => isset($row['passed']) ? (int)$row['passed'] : 0,
        ]);
    }

    public static function hash_app(array $row, int $mappedsessionid): string {
        return self::canonical_hash([
            'status' => isset($row['status']) ? (int)$row['status'] : 0,
            'sessionid' => $mappedsessionid,
            'applicantnote' => (string)($row['applicantnote'] ?? ''),
            'managernote' => (string)($row['managernote'] ?? ''),
            'timedeleted' => isset($row['timedeleted']) ? (int)$row['timedeleted'] : 0,
        ]);
    }

    public static function hash_quiz_attempt(array $row): string {
        return self::canonical_hash([
            'state' => (string)($row['state'] ?? ''),
            'sumgrades' => (string)($row['sumgrades'] ?? ''),
            'timefinish' => (int)($row['timefinish'] ?? 0),
        ]);
    }

    public static function hash_quiz_grade(array $row): string {
        return self::canonical_hash([
            'grade' => (string)($row['grade'] ?? ''),
        ]);
    }

    public static function hash_grade_grade(array $row): string {
        return self::canonical_hash([
            'rawgrade' => (string)($row['rawgrade'] ?? ''),
            'finalgrade' => (string)($row['finalgrade'] ?? ''),
            'overridden' => (int)($row['overridden'] ?? 0),
        ]);
    }

    public static function hash_attendance_log(array $row, int $targetstatusid): string {
        return self::canonical_hash([
            'statusid' => $targetstatusid,
            'remarks' => (string)($row['remarks'] ?? ''),
            'timetaken' => (int)($row['timetaken'] ?? 0),
        ]);
    }

    public static function hash_customcert_issue(array $row): string {
        return self::canonical_hash([
            'code' => trim((string)($row['code'] ?? '')),
            'timecreated' => (int)($row['timecreated'] ?? 0),
        ]);
    }

    /**
     * Find an existing target attendance_sessions row by full composite key:
     * (attendanceid, groupid, sessdate, duration, description).
     * Never merges sessions that share only a date or name.
     *
     * @param int    $targetattid
     * @param int    $groupid
     * @param int    $sessdate
     * @param int    $duration
     * @param string $desc
     * @return \stdClass|false
     */
    public static function find_existing_attendance_session(
        int $targetattid,
        int $groupid,
        int $sessdate,
        int $duration,
        string $desc
    ) {
        global $DB;
        $dbman = $DB->get_manager();
        if (!$dbman->table_exists('attendance_sessions')) {
            return false;
        }
        $candidates = $DB->get_records('attendance_sessions', [
            'attendanceid' => $targetattid,
            'groupid' => $groupid,
            'sessdate' => $sessdate,
        ]);
        foreach ($candidates as $cand) {
            if ((int)$cand->duration === $duration && (string)$cand->description === $desc) {
                return $cand;
            }
        }
        return false;
    }

    /**
     * Check whether the package export_time is strictly older than the last imported
     * export_time recorded in local_tm_cert_mig_map for (entitytype, naturalkey).
     *
     * @param string $entitytype
     * @param string $naturalkey
     * @param int    $pkgexporttime
     * @return bool
     */
    public static function is_package_older_than_map(string $entitytype, string $naturalkey, int $pkgexporttime): bool {
        global $DB;
        $dbman = $DB->get_manager();
        if (!$dbman->table_exists('local_tm_cert_mig_map')) {
            return false;
        }
        $map = $DB->get_record('local_tm_cert_mig_map', [
            'entitytype' => $entitytype,
            'naturalkey' => substr($naturalkey, 0, 191),
        ]);
        return ($map && $pkgexporttime < (int)$map->lastexporttime);
    }

    /**
     * Evaluate freshness and content equality for an existing target record (#8, T19).
     *
     * @param string $entitytype
     * @param string $naturalkey
     * @param int    $pkgexporttime
     * @param int    $sourcetimemodified
     * @param int    $targettimemodified
     * @param string $sourcehash
     * @param string $targethash
     * @return array{action:string,reason:string}
     */
    public static function check_freshness(
        string $entitytype,
        string $naturalkey,
        int $pkgexporttime,
        int $sourcetimemodified,
        int $targettimemodified,
        string $sourcehash,
        string $targethash
    ): array {
        global $DB;

        $dbman = $DB->get_manager();
        $map = null;
        if ($dbman->table_exists('local_tm_cert_mig_map')) {
            $map = $DB->get_record('local_tm_cert_mig_map', [
                'entitytype' => $entitytype,
                'naturalkey' => substr($naturalkey, 0, 191),
            ]);
        }

        if ($map && $pkgexporttime < (int)$map->lastexporttime) {
            return [
                'action' => 'stale_skip',
                'reason' => 'Package export_time is older than last imported export_time',
            ];
        }

        if ($targettimemodified > 0 && $sourcetimemodified > 0 && $sourcetimemodified < $targettimemodified) {
            return [
                'action' => 'stale_skip',
                'reason' => 'Target record is newer than source record',
            ];
        }

        if ($sourcehash !== '' && $sourcehash === $targethash) {
            return [
                'action' => 'skip',
                'reason' => 'Identical content',
            ];
        }

        return [
            'action' => 'update',
            'reason' => 'Source is newer or changed',
        ];
    }

    /**
     * Build a complete read-only dry-run preview across all 9 migration categories.
     *
     * @param array      $manifest
     * @param array      $data           Loaded data/* JSON arrays keyed by filename stem
     * @param array|null $contextmatch   Optional precomputed context_matcher::match() result
     * @param array      $authorizedskip Optional package-bound authorized skip config for unmapped grade_items
     * @return array
     */
    public static function build_preview(
        array $manifest,
        array $data,
        ?array $contextmatch = null,
        array $authorizedskip = []
    ): array {
        global $CFG, $DB;

        $dbman = $DB->get_manager();
        $sitecontext = isset($data['site_context']) && is_array($data['site_context']) ? $data['site_context'] : [];
        if ($contextmatch === null) {
            $contextmatch = context_matcher::match($sitecontext);
        }

        $fingerprint = context_matcher::compute_state_fingerprint();
        $pkgexporttime = isset($manifest['export_time']) ? (int)$manifest['export_time'] : 0;

        // Parse authorized skip with strict package_id + source_wwwroot binding.
        $manifestpkgid = (string)($manifest['package_id'] ?? '');
        $manifestwwwroot = isset($manifest['source_site']['wwwroot']) ? (string)$manifest['source_site']['wwwroot'] : '';
        $authgiids = [];
        $authreason = '';
        if (!empty($authorizedskip) && !empty($authorizedskip['grade_item_ids']) && is_array($authorizedskip['grade_item_ids'])) {
            $authpkgid = isset($authorizedskip['package_id']) ? (string)$authorizedskip['package_id'] : '';
            $authwwwroot = isset($authorizedskip['source_wwwroot']) ? (string)$authorizedskip['source_wwwroot'] : '';
            if ($manifestpkgid !== '' && $manifestwwwroot !== ''
                    && $authpkgid === $manifestpkgid && $authwwwroot === $manifestwwwroot) {
                foreach ($authorizedskip['grade_item_ids'] as $rawgid) {
                    $gid = (int)$rawgid;
                    if ($gid > 0) {
                        $authgiids[$gid] = true;
                    }
                }
                $authreason = isset($authorizedskip['reason']) ? trim((string)$authorizedskip['reason']) : '';
            }
        }

        $entities = [
            'users', 'role_assignments', 'user_enrolments',
            'candidates', 'pwbackup',
            'venues', 'instlvl', 'instrcert', 'assess_comp',
            'apps', 'app_learners',
            'sessions', 'enrols', 'rollcall', 'assess_res',
            'quiz_attempts', 'quiz_grades',
            'grade_grades', 'attendance_sessions', 'attendance_log', 'customcert_issues',
            'attachments',
        ];

        $summary = [];
        foreach ($entities as $ent) {
            $summary[$ent] = [
                'add' => 0,
                'update' => 0,
                'skip' => 0,
                'stale_skip' => 0,
                'authorized_skip' => 0,
                'conflict' => 0,
            ];
        }

        $conflicts = [];
        $staleitems = [];
        $warnings = isset($contextmatch['warnings']) && is_array($contextmatch['warnings'])
            ? $contextmatch['warnings']
            : [];
        $structuralerrors = isset($contextmatch['errors']) && is_array($contextmatch['errors'])
            ? $contextmatch['errors']
            : [];

        $addconflict = function (string $entity, string $key, string $reason) use (&$summary, &$conflicts) {
            $summary[$entity]['conflict']++;
            if (count($conflicts) < self::MAX_DETAIL_ITEMS) {
                $conflicts[] = [
                    'entity' => $entity,
                    'key' => $key,
                    'reason' => $reason,
                ];
            }
        };

        $addstale = function (string $entity, string $key, string $reason) use (&$summary, &$staleitems) {
            $summary[$entity]['stale_skip']++;
            if (count($staleitems) < self::MAX_DETAIL_ITEMS) {
                $staleitems[] = [
                    'entity' => $entity,
                    'key' => $key,
                    'reason' => $reason,
                ];
            }
        };

        $userspkg = isset($data['users']) && is_array($data['users']) ? $data['users'] : [];
        $catalogpkg = isset($data['cert_catalog']) && is_array($data['cert_catalog']) ? $data['cert_catalog'] : [];
        $sessionspkg = isset($data['cert_sessions']) && is_array($data['cert_sessions']) ? $data['cert_sessions'] : [];
        $quizpkg = isset($data['quiz_attempts']) && is_array($data['quiz_attempts']) ? $data['quiz_attempts'] : [];
        $gacpkg = isset($data['grades_attendance_certs']) && is_array($data['grades_attendance_certs']) ? $data['grades_attendance_certs'] : [];
        $attachpkg = isset($data['attachments_index']) && is_array($data['attachments_index']) ? $data['attachments_index'] : [];

        // =====================================================================
        // 1. Users
        // =====================================================================
        $userkeymap = [];         // source_userid => user_natural_key
        $usertargetmap = [];      // source_userid => target_userid (0 if new)
        $userconflicted = [];     // source_userid => true
        $localhostid = (int)$CFG->mnet_localhost_id;

        $srcusers = isset($userspkg['users']) && is_array($userspkg['users']) ? $userspkg['users'] : [];
        foreach ($srcusers as $u) {
            $suid = isset($u['id']) ? (int)$u['id'] : 0;
            $ukey = self::user_natural_key($u);
            if ($suid > 0) {
                $userkeymap[$suid] = $ukey;
            }
            if ($ukey === '') {
                $userconflicted[$suid] = true;
                $addconflict('users', 'uid:' . $suid, 'Empty username in source package');
                continue;
            }

            $byuser = $DB->get_record('user', ['username' => $ukey, 'mnethostid' => $localhostid]);
            $email = strtolower(trim((string)($u['email'] ?? '')));
            $byemail = null;
            if ($email !== '') {
                $erows = $DB->get_records_sql(
                    "SELECT * FROM {user} WHERE LOWER(email) = :em AND deleted = 0 ORDER BY id ASC",
                    ['em' => $email],
                    0,
                    2
                );
                if (!empty($erows)) {
                    $byemail = reset($erows);
                }
            }

            if ($byuser && $byemail && (int)$byuser->id !== (int)$byemail->id) {
                $userconflicted[$suid] = true;
                $addconflict(
                    'users',
                    $ukey,
                    'Username matches target user #' . $byuser->id . ' while email matches different target user #' . $byemail->id
                );
                continue;
            }

            $targetuser = $byuser ? $byuser : $byemail;
            if (!$targetuser) {
                $usertargetmap[$suid] = 0;
                $summary['users']['add']++;
            } else {
                $usertargetmap[$suid] = (int)$targetuser->id;
                $srchash = self::hash_user($u);
                $tgthash = self::hash_user((array)$targetuser);
                $fresh = self::check_freshness(
                    'user',
                    $ukey,
                    $pkgexporttime,
                    (int)($u['timemodified'] ?? 0),
                    (int)$targetuser->timemodified,
                    $srchash,
                    $tgthash
                );
                if ($fresh['action'] === 'stale_skip') {
                    $addstale('users', $ukey, $fresh['reason']);
                } else {
                    $summary['users'][$fresh['action']]++;
                }
            }
        }

        // =====================================================================
        // 2. Role assignments & user enrolments (cert roles & cert courses only)
        // =====================================================================
        $rolebyshort = isset($contextmatch['role_by_shortname']) ? $contextmatch['role_by_shortname'] : [];
        $coursemap = isset($contextmatch['course_map']) ? $contextmatch['course_map'] : [];
        $sysctxid = (int)\context_system::instance()->id;

        $srcras = isset($userspkg['role_assignments']) && is_array($userspkg['role_assignments'])
            ? $userspkg['role_assignments']
            : [];
        foreach ($srcras as $ra) {
            $suid = isset($ra['userid']) ? (int)$ra['userid'] : 0;
            $rsn = isset($ra['role_shortname']) ? (string)$ra['role_shortname'] : '';
            $ukey = isset($userkeymap[$suid]) ? $userkeymap[$suid] : ('uid:' . $suid);
            if (!empty($userconflicted[$suid])) {
                $addconflict('role_assignments', $rsn . '|' . $ukey, 'Parent user has conflict');
                continue;
            }
            if ($rsn === '' || !isset($rolebyshort[$rsn])) {
                $addconflict('role_assignments', $rsn . '|' . $ukey, 'Target role "' . $rsn . '" not found on Site B');
                continue;
            }
            $trid = (int)$rolebyshort[$rsn];
            $tuid = isset($usertargetmap[$suid]) ? (int)$usertargetmap[$suid] : 0;
            if ($tuid > 0 && $DB->record_exists('role_assignments', ['roleid' => $trid, 'contextid' => $sysctxid, 'userid' => $tuid])) {
                $summary['role_assignments']['skip']++;
            } else {
                $summary['role_assignments']['add']++;
            }
        }

        $srcues = isset($userspkg['user_enrolments']) && is_array($userspkg['user_enrolments'])
            ? $userspkg['user_enrolments']
            : [];
        foreach ($srcues as $ue) {
            $suid = isset($ue['userid']) ? (int)$ue['userid'] : 0;
            $scid = isset($ue['courseid']) ? (int)$ue['courseid'] : 0;
            $ukey = isset($userkeymap[$suid]) ? $userkeymap[$suid] : ('uid:' . $suid);
            if (!empty($userconflicted[$suid])) {
                $addconflict('user_enrolments', 'c' . $scid . '|' . $ukey, 'Parent user has conflict');
                continue;
            }
            if (!isset($coursemap[$scid])) {
                $addconflict('user_enrolments', 'c' . $scid . '|' . $ukey, 'Source course #' . $scid . ' is not a mapped certification course');
                continue;
            }
            $tcid = (int)$coursemap[$scid];
            $tuid = isset($usertargetmap[$suid]) ? (int)$usertargetmap[$suid] : 0;
            if ($tuid > 0) {
                $exists = $DB->record_exists_sql(
                    "SELECT 1
                       FROM {user_enrolments} ue
                       JOIN {enrol} e ON e.id = ue.enrolid
                      WHERE e.courseid = :cid AND ue.userid = :uid",
                    ['cid' => $tcid, 'uid' => $tuid]
                );
                if ($exists) {
                    $summary['user_enrolments']['skip']++;
                    continue;
                }
            }
            $summary['user_enrolments']['add']++;
        }

        // =====================================================================
        // 3. Candidates & pwbackup (protect B site existing candidate IDs!)
        // =====================================================================
        $candidateconflicts = [];
        $srccands = isset($userspkg['candidates']) && is_array($userspkg['candidates']) ? $userspkg['candidates'] : [];
        foreach ($srccands as $c) {
            $suid = isset($c['userid']) ? (int)$c['userid'] : 0;
            $cidstr = trim((string)($c['candidateid'] ?? ''));
            $ukey = isset($userkeymap[$suid]) ? $userkeymap[$suid] : ('uid:' . $suid);
            if (!empty($userconflicted[$suid])) {
                $addconflict('candidates', $ukey, 'Parent user has conflict');
                continue;
            }
            $tuid = isset($usertargetmap[$suid]) ? (int)$usertargetmap[$suid] : 0;
            if ($dbman->table_exists('local_tm_cert_candidates')) {
                $bytargetuser = ($tuid > 0) ? $DB->get_record('local_tm_cert_candidates', ['userid' => $tuid]) : false;
                $bycid = ($cidstr !== '') ? $DB->get_record('local_tm_cert_candidates', ['candidateid' => $cidstr]) : false;

                if ($bytargetuser && (string)$bytargetuser->candidateid !== $cidstr) {
                    $addconflict(
                        'candidates',
                        $ukey,
                        'Target user #' . $tuid . ' already has different candidateid (' . $bytargetuser->candidateid . ' vs ' . $cidstr . ')'
                    );
                    continue;
                }
                if ($bycid && ($tuid <= 0 || (int)$bycid->userid !== $tuid)) {
                    $occupieruid = (int)$bycid->userid;
                    $insp = \local_tm_certification\orphan_cleanup_manager::inspect_user($occupieruid, true);
                    $accstate = (string)($insp['account_state'] ?? '');
                    $cat = (string)($insp['category'] ?? '');
                    $details = '';
                    $remediation = '';
                    $showcleanuplink = false;

                    if ($accstate === \local_tm_certification\orphan_cleanup_manager::STATE_ACTIVE_USER) {
                        $code = self::CAND_CONFLICT_ACTIVE_USER;
                        $occuser = isset($insp['user']['username']) ? (string)$insp['user']['username'] : '';
                        $details = 'Occupied by active user #' . $occupieruid
                            . ($occuser !== '' ? (' (' . $occuser . ')') : '') . '.';
                        $remediation = 'Do NOT release or overwrite. Investigate duplicate candidate ID assignment on Site A/B with Site Admin.';
                        $showcleanuplink = false;
                    } else if ($accstate === \local_tm_certification\orphan_cleanup_manager::STATE_MISSING_USER) {
                        $code = self::CAND_CONFLICT_MISSING_USER;
                        $details = 'Occupier user #' . $occupieruid . ' does not exist in {user} (category=' . $cat . ').';
                        $remediation = 'Review in Orphan Record Cleanup tool before taking any manual action.';
                        $showcleanuplink = true;
                    } else if ($cat === \local_tm_certification\orphan_cleanup_manager::CAT_A_CLEAN) {
                        $code = self::CAND_CONFLICT_DELETED_CLEAN;
                        $details = 'Occupied by deleted user #' . $occupieruid . ' with no quiz/grade/cert history (Category A).';
                        $remediation = 'Safe to release via Orphan Record Cleanup tool, then re-run Dry-run Preview.';
                        $showcleanuplink = true;
                    } else if ($cat === \local_tm_certification\orphan_cleanup_manager::CAT_B_INPROGRESS_ONLY) {
                        $code = self::CAND_CONFLICT_DELETED_INPROGRESS;
                        $attparts = [];
                        $inprog = isset($insp['inprogress_attempts']) && is_array($insp['inprogress_attempts'])
                            ? $insp['inprogress_attempts']
                            : [];
                        foreach ($inprog as $ia) {
                            $attparts[] = 'attempt#' . (int)($ia['attempt_id'] ?? 0)
                                . '(quiz#' . (int)($ia['quiz_id'] ?? 0)
                                . ',uniqueid=' . (int)($ia['uniqueid'] ?? 0) . ')';
                        }
                        $details = 'Occupied by deleted user #' . $occupieruid
                            . ' with in-progress quiz attempt(s) only (Category B): '
                            . (!empty($attparts) ? implode(', ', $attparts) : 'none listed') . '.';
                        $remediation = 'Inspect and clean via Orphan Record Cleanup tool (native quiz_delete_attempt), then re-run Dry-run Preview.';
                        $showcleanuplink = true;
                    } else {
                        $code = self::CAND_CONFLICT_DELETED_HISTORY;
                        $preasons = isset($insp['protection_reasons']) && is_array($insp['protection_reasons'])
                            ? $insp['protection_reasons']
                            : [];
                        $details = 'Occupied by deleted user #' . $occupieruid
                            . ' with protected history (Category C): '
                            . (!empty($preasons) ? implode(', ', $preasons) : 'protected records present') . '.';
                        $remediation = 'Protected history — NEVER delete or reuse this candidate ID. Resolve manually with Site Admin.';
                        $showcleanuplink = true;
                    }

                    $candidateconflicts[] = [
                        'candidateid' => $cidstr,
                        'source_user_key' => $ukey,
                        'occupier_userid' => $occupieruid,
                        'code' => $code,
                        'account_state' => $accstate,
                        'category' => $cat,
                        'details' => $details,
                        'remediation' => $remediation,
                        'show_orphan_cleanup_link' => $showcleanuplink,
                    ];

                    $addconflict(
                        'candidates',
                        $ukey,
                        '[' . $code . '] candidateid ' . $cidstr . ' is occupied by target user #' . $occupieruid . ' — ' . $details
                    );
                    continue;
                }
                if ($bytargetuser) {
                    $summary['candidates']['skip']++;
                    continue;
                }
            }
            $summary['candidates']['add']++;
        }

        $srcpws = isset($userspkg['pwbackup']) && is_array($userspkg['pwbackup']) ? $userspkg['pwbackup'] : [];
        foreach ($srcpws as $pw) {
            $suid = isset($pw['userid']) ? (int)$pw['userid'] : 0;
            $ukey = isset($userkeymap[$suid]) ? $userkeymap[$suid] : ('uid:' . $suid);
            if (!empty($userconflicted[$suid])) {
                $addconflict('pwbackup', $ukey, 'Parent user has conflict');
                continue;
            }
            $tuid = isset($usertargetmap[$suid]) ? (int)$usertargetmap[$suid] : 0;
            if ($tuid > 0 && $dbman->table_exists('local_tm_cert_pwbackup')
                    && $DB->record_exists('local_tm_cert_pwbackup', ['userid' => $tuid])) {
                $summary['pwbackup']['skip']++;
            } else {
                $summary['pwbackup']['add']++;
            }
        }

        // =====================================================================
        // 4. Catalog: venues, instlvl, instrcert, assess_comp
        // =====================================================================
        $venuekeymap = [];
        $venuetargetmap = [];
        $srcvenues = isset($catalogpkg['venues']) && is_array($catalogpkg['venues']) ? $catalogpkg['venues'] : [];
        foreach ($srcvenues as $v) {
            $svid = isset($v['id']) ? (int)$v['id'] : 0;
            $vkey = self::venue_natural_key($v);
            if ($svid > 0) {
                $venuekeymap[$svid] = $vkey;
            }
            $existing = false;
            if ($dbman->table_exists('local_tm_cert_venues')) {
                $code = trim((string)($v['venuecode'] ?? ''));
                $lv = (string)($v['certlevel'] ?? '');
                if ($code !== '') {
                    $existing = $DB->get_record('local_tm_cert_venues', ['venuecode' => $code, 'certlevel' => $lv]);
                } else {
                    $existing = $DB->get_record('local_tm_cert_venues', ['name' => (string)($v['name'] ?? ''), 'certlevel' => $lv]);
                }
            }
            if (!$existing) {
                $venuetargetmap[$svid] = 0;
                $summary['venues']['add']++;
            } else {
                $venuetargetmap[$svid] = (int)$existing->id;
                $sh = self::hash_venue($v);
                $th = self::hash_venue((array)$existing);
                $fresh = self::check_freshness(
                    'venue',
                    $vkey,
                    $pkgexporttime,
                    (int)($v['timemodified'] ?? 0),
                    (int)$existing->timemodified,
                    $sh,
                    $th
                );
                if ($fresh['action'] === 'stale_skip') {
                    $addstale('venues', $vkey, $fresh['reason']);
                } else {
                    $summary['venues'][$fresh['action']]++;
                }
            }
        }

        $srcinstlvl = isset($catalogpkg['instlvl']) && is_array($catalogpkg['instlvl']) ? $catalogpkg['instlvl'] : [];
        foreach ($srcinstlvl as $il) {
            $suid = isset($il['userid']) ? (int)$il['userid'] : 0;
            $lv = (string)($il['certlevel'] ?? '');
            $ukey = isset($userkeymap[$suid]) ? $userkeymap[$suid] : ('uid:' . $suid);
            if (!empty($userconflicted[$suid])) {
                $addconflict('instlvl', $ukey . '|' . $lv, 'Parent user has conflict');
                continue;
            }
            $tuid = isset($usertargetmap[$suid]) ? (int)$usertargetmap[$suid] : 0;
            $existing = ($tuid > 0 && $dbman->table_exists('local_tm_cert_instlvl'))
                ? $DB->get_record('local_tm_cert_instlvl', ['userid' => $tuid, 'certlevel' => $lv])
                : false;
            if (!$existing) {
                $summary['instlvl']['add']++;
            } else {
                $ilkey = $ukey . '|' . $lv;
                $sh = self::hash_instlvl($il);
                $th = self::hash_instlvl((array)$existing);
                $fresh = self::check_freshness(
                    'instlvl',
                    $ilkey,
                    $pkgexporttime,
                    (int)($il['timemodified'] ?? 0),
                    (int)($existing->timemodified ?? 0),
                    $sh,
                    $th
                );
                if ($fresh['action'] === 'stale_skip') {
                    $addstale('instlvl', $ilkey, $fresh['reason']);
                } else {
                    $summary['instlvl'][$fresh['action']]++;
                }
            }
        }

        $srcinstrcert = isset($catalogpkg['instrcert']) && is_array($catalogpkg['instrcert']) ? $catalogpkg['instrcert'] : [];
        foreach ($srcinstrcert as $ic) {
            $suid = isset($ic['userid']) ? (int)$ic['userid'] : 0;
            $ukey = isset($userkeymap[$suid]) ? $userkeymap[$suid] : ('uid:' . $suid);
            if (!empty($userconflicted[$suid])) {
                $addconflict('instrcert', $ukey, 'Parent user has conflict');
                continue;
            }
            $tuid = isset($usertargetmap[$suid]) ? (int)$usertargetmap[$suid] : 0;
            $existing = ($tuid > 0 && $dbman->table_exists('local_tm_cert_instrcert'))
                ? $DB->get_record('local_tm_cert_instrcert', ['userid' => $tuid])
                : false;
            if (!$existing) {
                $summary['instrcert']['add']++;
            } else {
                $sh = self::hash_instrcert($ic);
                $th = self::hash_instrcert((array)$existing);
                $fresh = self::check_freshness(
                    'instrcert',
                    $ukey,
                    $pkgexporttime,
                    (int)($ic['timemodified'] ?? 0),
                    (int)($existing->timemodified ?? 0),
                    $sh,
                    $th
                );
                if ($fresh['action'] === 'stale_skip') {
                    $addstale('instrcert', $ukey, $fresh['reason']);
                } else {
                    $summary['instrcert'][$fresh['action']]++;
                }
            }
        }

        $cmmap = isset($contextmatch['cm_map']) ? $contextmatch['cm_map'] : [];
        $compkeymap = [];
        $comptargetmap = [];
        $srccomps = isset($catalogpkg['assess_comp']) && is_array($catalogpkg['assess_comp']) ? $catalogpkg['assess_comp'] : [];
        foreach ($srccomps as $comp) {
            $scid = isset($comp['id']) ? (int)$comp['id'] : 0;
            $lv = (string)($comp['certlevel'] ?? '');
            $code = (string)($comp['code'] ?? '');
            $ckey = $lv . '|' . $code;
            if ($scid > 0) {
                $compkeymap[$scid] = $ckey;
            }
            $existing = $dbman->table_exists('local_tm_cert_assess_comp')
                ? $DB->get_record('local_tm_cert_assess_comp', ['certlevel' => $lv, 'code' => $code])
                : false;
            if (!$existing) {
                $comptargetmap[$scid] = 0;
                $summary['assess_comp']['add']++;
            } else {
                $comptargetmap[$scid] = (int)$existing->id;
                $srcqcm = isset($comp['quizcmid']) ? (int)$comp['quizcmid'] : 0;
                $mappedqcm = ($srcqcm > 0 && isset($cmmap[$srcqcm])) ? (int)$cmmap[$srcqcm] : 0;
                $sh = self::hash_assess_comp($comp, $mappedqcm);
                $th = self::hash_assess_comp((array)$existing, (int)($existing->quizcmid ?? 0));
                $fresh = self::check_freshness(
                    'assess_comp',
                    $ckey,
                    $pkgexporttime,
                    (int)($comp['timemodified'] ?? 0),
                    (int)($existing->timemodified ?? 0),
                    $sh,
                    $th
                );
                if ($fresh['action'] === 'stale_skip') {
                    $addstale('assess_comp', $ckey, $fresh['reason']);
                } else {
                    $summary['assess_comp'][$fresh['action']]++;
                }
            }
        }

        // =====================================================================
        // 4b. Independent Attendance sessions (before cert sessions so attendancesessid
        //     mapping & conflict detection mirror importer Group 2b -> Group 3).
        // =====================================================================
        $attmap = isset($contextmatch['attendance_map']) ? $contextmatch['attendance_map'] : [];
        $attstatusmap = isset($contextmatch['att_status_map']) ? $contextmatch['att_status_map'] : [];
        $attacronymmap = isset($contextmatch['att_acronym_map']) ? $contextmatch['att_acronym_map'] : [];
        $attsessattmap = [];
        $attsesstargetmap = [];
        $attsesswilladd = [];

        $srcattsess = isset($gacpkg['attendance_sessions']) && is_array($gacpkg['attendance_sessions'])
            ? $gacpkg['attendance_sessions']
            : [];
        foreach ($srcattsess as $as) {
            $sasid = isset($as['id']) ? (int)$as['id'] : 0;
            $said = isset($as['attendanceid']) ? (int)$as['attendanceid'] : 0;
            $groupid = isset($as['groupid']) ? (int)$as['groupid'] : 0;
            $sessdate = isset($as['sessdate']) ? (int)$as['sessdate'] : 0;
            $duration = isset($as['duration']) ? (int)$as['duration'] : 0;
            $desc = isset($as['description']) ? (string)$as['description'] : '';
            $askey = 'att' . $said . '|' . $sessdate . '|' . $duration;
            if (!isset($attmap[$said])) {
                $addconflict('attendance_sessions', $askey, 'Target attendance activity not found for source #' . $said);
                continue;
            }
            $taid = (int)$attmap[$said];
            $attsessattmap[$sasid] = ['src_attid' => $said, 'tgt_attid' => $taid];
            $existing = self::find_existing_attendance_session($taid, $groupid, $sessdate, $duration, $desc);
            if (!$existing) {
                $attsesstargetmap[$sasid] = 0;
                $attsesswilladd[$sasid] = true;
                $summary['attendance_sessions']['add']++;
            } else {
                $attsesstargetmap[$sasid] = (int)$existing->id;
                $summary['attendance_sessions']['skip']++;
            }
        }

        // =====================================================================
        // 5. Sessions, enrols, rollcall, assess_res (evaluated before apps so
        //    apps can hash translated sessionid, matching importer Group 3 -> Group 4).
        // =====================================================================
        $sessionconflicted = [];
        $sessiontargetmap = [];
        $sessionkeymap = [];
        $srcsessions = isset($sessionspkg['sessions']) && is_array($sessionspkg['sessions']) ? $sessionspkg['sessions'] : [];
        foreach ($srcsessions as $s) {
            $ssid = isset($s['id']) ? (int)$s['id'] : 0;
            $skey = self::session_natural_key($s, $userkeymap, $venuekeymap);
            $sessionkeymap[$ssid] = $skey;
            $instid = isset($s['instructorid']) ? (int)$s['instructorid'] : 0;
            if (!empty($userconflicted[$instid])) {
                $sessionconflicted[$ssid] = true;
                $addconflict('sessions', $skey, 'Instructor user has conflict');
                continue;
            }
            $scourseid = isset($s['courseid']) ? (int)$s['courseid'] : 0;
            $tcourseid = isset($coursemap[$scourseid]) ? (int)$coursemap[$scourseid] : 0;
            $sattcmid = (isset($s['attendancecmid']) && $s['attendancecmid'] !== null && $s['attendancecmid'] !== '')
                ? (int)$s['attendancecmid']
                : 0;
            $tattcmid = ($sattcmid > 0 && isset($cmmap[$sattcmid])) ? (int)$cmmap[$sattcmid] : 0;
            $sattsessid = (isset($s['attendancesessid']) && $s['attendancesessid'] !== null && $s['attendancesessid'] !== '')
                ? (int)$s['attendancesessid']
                : 0;
            $mappedattsessid = ($sattsessid > 0 && isset($attsesstargetmap[$sattsessid]))
                ? (int)$attsesstargetmap[$sattsessid]
                : 0;
            $attsessisnew = ($sattsessid > 0 && !empty($attsesswilladd[$sattsessid]));

            $tinst = isset($usertargetmap[$instid]) ? (int)$usertargetmap[$instid] : 0;
            $svenid = (isset($s['venueid']) && $s['venueid'] !== null && $s['venueid'] !== '') ? (int)$s['venueid'] : 0;
            $tven = ($svenid > 0 && isset($venuetargetmap[$svenid])) ? (int)$venuetargetmap[$svenid] : 0;

            $existing = false;
            if ($tinst > 0 && $dbman->table_exists('local_tm_cert_sessions')) {
                if ($svenid > 0 && $tven > 0) {
                    $existing = $DB->get_record('local_tm_cert_sessions', [
                        'certlevel' => (string)($s['certlevel'] ?? 'basic'),
                        'venueid' => $tven,
                        'instructorid' => $tinst,
                        'starttime' => (int)($s['starttime'] ?? 0),
                        'endtime' => (int)($s['endtime'] ?? 0),
                    ]);
                } else if ($svenid === 0) {
                    $existing = $DB->get_record_select(
                        'local_tm_cert_sessions',
                        'certlevel = :lv AND venueid IS NULL AND instructorid = :iid AND starttime = :st AND endtime = :et',
                        [
                            'lv' => (string)($s['certlevel'] ?? 'basic'),
                            'iid' => $tinst,
                            'st' => (int)($s['starttime'] ?? 0),
                            'et' => (int)($s['endtime'] ?? 0),
                        ]
                    );
                }
            }

            if (!$existing) {
                $sessiontargetmap[$ssid] = 0;
                $summary['sessions']['add']++;
            } else {
                $sessiontargetmap[$ssid] = (int)$existing->id;
                $existingattsessid = !empty($existing->attendancesessid) ? (int)$existing->attendancesessid : 0;

                // Conflict protection: existing attendancesessid disagrees with mapped target attendance_session.
                if ($sattsessid > 0 && $existingattsessid > 0
                        && ($attsessisnew || ($mappedattsessid > 0 && $existingattsessid !== $mappedattsessid))) {
                    $sessionconflicted[$ssid] = true;
                    $addconflict(
                        'sessions',
                        $skey,
                        'Existing session #' . $existing->id . ' has attendancesessid #' . $existingattsessid
                        . ' which conflicts with source attendance_session #' . $sattsessid
                        . ($mappedattsessid > 0 ? (' -> target #' . $mappedattsessid) : ' (new target session)') . '.'
                    );
                    continue;
                }

                $needsattlink = ($sattsessid > 0 && ($mappedattsessid > 0 || $attsessisnew) && $existingattsessid <= 0);
                $pkgolder = self::is_package_older_than_map('session', $skey, $pkgexporttime);

                $sh = self::hash_session($s, $tcourseid, $tattcmid);
                $th = self::hash_session(
                    (array)$existing,
                    (int)$existing->courseid,
                    isset($existing->attendancecmid) ? (int)$existing->attendancecmid : 0
                );
                $fresh = self::check_freshness(
                    'session',
                    $skey,
                    $pkgexporttime,
                    (int)($s['timemodified'] ?? 0),
                    (int)($existing->timemodified ?? 0),
                    $sh,
                    $th
                );
                if ($fresh['action'] === 'stale_skip') {
                    if ($needsattlink && !$pkgolder) {
                        $summary['sessions']['update']++;
                    } else {
                        $addstale('sessions', $skey, $fresh['reason']);
                    }
                } else if ($fresh['action'] === 'skip') {
                    if ($needsattlink && !$pkgolder) {
                        $summary['sessions']['update']++;
                    } else {
                        $summary['sessions']['skip']++;
                    }
                } else {
                    $summary['sessions'][$fresh['action']]++;
                }
            }
        }

        $enrolconflicted = [];
        $enroltargetmap = [];
        $srcenrols = isset($sessionspkg['enrols']) && is_array($sessionspkg['enrols']) ? $sessionspkg['enrols'] : [];
        foreach ($srcenrols as $e) {
            $seid = isset($e['id']) ? (int)$e['id'] : 0;
            $ssid = isset($e['sessionid']) ? (int)$e['sessionid'] : 0;
            $suid = isset($e['userid']) ? (int)$e['userid'] : 0;
            $ekey = 's' . $ssid . '|' . (isset($userkeymap[$suid]) ? $userkeymap[$suid] : ('uid:' . $suid));
            if (!empty($sessionconflicted[$ssid]) || !empty($userconflicted[$suid])) {
                $enrolconflicted[$seid] = true;
                $addconflict('enrols', $ekey, 'Parent session or user has conflict');
                continue;
            }
            $tsid = isset($sessiontargetmap[$ssid]) ? (int)$sessiontargetmap[$ssid] : 0;
            $tuid = isset($usertargetmap[$suid]) ? (int)$usertargetmap[$suid] : 0;
            $existing = ($tsid > 0 && $tuid > 0 && $dbman->table_exists('local_tm_cert_enrols'))
                ? $DB->get_record('local_tm_cert_enrols', ['sessionid' => $tsid, 'userid' => $tuid])
                : false;
            if (!$existing) {
                $enroltargetmap[$seid] = 0;
                $summary['enrols']['add']++;
            } else {
                $enroltargetmap[$seid] = (int)$existing->id;
                $sh = self::hash_enrol($e);
                $th = self::hash_enrol((array)$existing);
                $fresh = self::check_freshness(
                    'enrol',
                    $ekey,
                    $pkgexporttime,
                    (int)($e['timemodified'] ?? 0),
                    (int)($existing->timemodified ?? 0),
                    $sh,
                    $th
                );
                if ($fresh['action'] === 'stale_skip') {
                    $addstale('enrols', $ekey, $fresh['reason']);
                } else {
                    $summary['enrols'][$fresh['action']]++;
                }
            }
        }

        $srcrollcall = isset($sessionspkg['rollcall']) && is_array($sessionspkg['rollcall']) ? $sessionspkg['rollcall'] : [];
        foreach ($srcrollcall as $rc) {
            $ssid = isset($rc['sessionid']) ? (int)$rc['sessionid'] : 0;
            $seid = isset($rc['enrolid']) ? (int)$rc['enrolid'] : 0;
            if (!empty($sessionconflicted[$ssid]) || !empty($enrolconflicted[$seid])) {
                $addconflict('rollcall', 's' . $ssid . '|e' . $seid, 'Parent session or enrol has conflict');
                continue;
            }
            $tsid = isset($sessiontargetmap[$ssid]) ? (int)$sessiontargetmap[$ssid] : 0;
            $teid = isset($enroltargetmap[$seid]) ? (int)$enroltargetmap[$seid] : 0;
            $existing = ($tsid > 0 && $teid > 0 && $dbman->table_exists('local_tm_cert_rollcall'))
                ? $DB->get_record('local_tm_cert_rollcall', ['sessionid' => $tsid, 'enrolid' => $teid])
                : false;
            if (!$existing) {
                $summary['rollcall']['add']++;
            } else {
                $sh = self::hash_rollcall($rc);
                $th = self::hash_rollcall((array)$existing);
                $fresh = self::check_freshness(
                    'rollcall',
                    's' . $ssid . '|e' . $seid,
                    $pkgexporttime,
                    (int)($rc['timemodified'] ?? 0),
                    (int)($existing->timemodified ?? 0),
                    $sh,
                    $th
                );
                if ($fresh['action'] === 'stale_skip') {
                    $addstale('rollcall', 's' . $ssid . '|e' . $seid, $fresh['reason']);
                } else {
                    $summary['rollcall'][$fresh['action']]++;
                }
            }
        }

        $srcres = isset($sessionspkg['assess_res']) && is_array($sessionspkg['assess_res']) ? $sessionspkg['assess_res'] : [];
        foreach ($srcres as $ar) {
            $seid = isset($ar['enrolid']) ? (int)$ar['enrolid'] : 0;
            $scompid = isset($ar['componentid']) ? (int)$ar['componentid'] : 0;
            if (!empty($enrolconflicted[$seid])) {
                $addconflict('assess_res', 'e' . $seid . '|c' . $scompid, 'Parent enrol has conflict');
                continue;
            }
            $teid = isset($enroltargetmap[$seid]) ? (int)$enroltargetmap[$seid] : 0;
            $tcompid = isset($comptargetmap[$scompid]) ? (int)$comptargetmap[$scompid] : 0;
            $existing = ($teid > 0 && $tcompid > 0 && $dbman->table_exists('local_tm_cert_assess_res'))
                ? $DB->get_record('local_tm_cert_assess_res', ['enrolid' => $teid, 'componentid' => $tcompid])
                : false;
            if (!$existing) {
                $summary['assess_res']['add']++;
            } else {
                $sh = self::hash_assess_res($ar);
                $th = self::hash_assess_res((array)$existing);
                $fresh = self::check_freshness(
                    'assess_res',
                    'e' . $seid . '|c' . $scompid,
                    $pkgexporttime,
                    (int)($ar['timemodified'] ?? 0),
                    (int)($existing->timemodified ?? 0),
                    $sh,
                    $th
                );
                if ($fresh['action'] === 'stale_skip') {
                    $addstale('assess_res', 'e' . $seid . '|c' . $scompid, $fresh['reason']);
                } else {
                    $summary['assess_res'][$fresh['action']]++;
                }
            }
        }

        // =====================================================================
        // 6. Opening applications & app_learners (after sessions so sessionid
        //    translation matches importer Group 4).
        // =====================================================================
        $appconflicted = [];
        $apptargetmap = [];
        $srcapps = isset($sessionspkg['apps']) && is_array($sessionspkg['apps']) ? $sessionspkg['apps'] : [];
        foreach ($srcapps as $app) {
            $said = isset($app['id']) ? (int)$app['id'] : 0;
            $akey = self::app_natural_key($app, $userkeymap, $venuekeymap);
            $applid = isset($app['applicantid']) ? (int)$app['applicantid'] : 0;
            $instid = isset($app['instructorid']) ? (int)$app['instructorid'] : 0;
            if (!empty($userconflicted[$applid]) || !empty($userconflicted[$instid])) {
                $appconflicted[$said] = true;
                $addconflict('apps', $akey, 'Applicant or instructor user has conflict');
                continue;
            }

            $tappl = isset($usertargetmap[$applid]) ? (int)$usertargetmap[$applid] : 0;
            $tinst = isset($usertargetmap[$instid]) ? (int)$usertargetmap[$instid] : 0;
            $svenid = (isset($app['venueid']) && $app['venueid'] !== null && $app['venueid'] !== '') ? (int)$app['venueid'] : 0;
            $tven = ($svenid > 0 && isset($venuetargetmap[$svenid])) ? (int)$venuetargetmap[$svenid] : 0;
            $ssessid = (isset($app['sessionid']) && $app['sessionid'] !== null && $app['sessionid'] !== '') ? (int)$app['sessionid'] : 0;
            $tsessid = ($ssessid > 0 && isset($sessiontargetmap[$ssessid])) ? (int)$sessiontargetmap[$ssessid] : 0;

            $existing = false;
            if ($tappl > 0 && $tinst > 0 && $dbman->table_exists('local_tm_cert_apps')) {
                if ($svenid > 0 && $tven > 0) {
                    $existing = $DB->get_record('local_tm_cert_apps', [
                        'applicantid' => $tappl,
                        'instructorid' => $tinst,
                        'certlevel' => (string)($app['certlevel'] ?? 'basic'),
                        'venueid' => $tven,
                        'starttime' => (int)($app['starttime'] ?? 0),
                        'endtime' => (int)($app['endtime'] ?? 0),
                    ]);
                } else if ($svenid === 0) {
                    $existing = $DB->get_record_select(
                        'local_tm_cert_apps',
                        'applicantid = :aid AND instructorid = :iid AND certlevel = :lv AND venueid IS NULL AND starttime = :st AND endtime = :et',
                        [
                            'aid' => $tappl,
                            'iid' => $tinst,
                            'lv' => (string)($app['certlevel'] ?? 'basic'),
                            'st' => (int)($app['starttime'] ?? 0),
                            'et' => (int)($app['endtime'] ?? 0),
                        ]
                    );
                }
            }

            if (!$existing) {
                $apptargetmap[$said] = 0;
                $summary['apps']['add']++;
            } else {
                $apptargetmap[$said] = (int)$existing->id;
                $sh = self::hash_app($app, $tsessid);
                $th = self::hash_app((array)$existing, isset($existing->sessionid) ? (int)$existing->sessionid : 0);
                $fresh = self::check_freshness(
                    'app',
                    $akey,
                    $pkgexporttime,
                    (int)($app['timemodified'] ?? 0),
                    (int)($existing->timemodified ?? 0),
                    $sh,
                    $th
                );
                if ($fresh['action'] === 'stale_skip') {
                    $addstale('apps', $akey, $fresh['reason']);
                } else {
                    $summary['apps'][$fresh['action']]++;
                }
            }
        }

        $srcapplearners = isset($sessionspkg['app_learners']) && is_array($sessionspkg['app_learners'])
            ? $sessionspkg['app_learners']
            : [];
        foreach ($srcapplearners as $al) {
            $said = isset($al['applicationid']) ? (int)$al['applicationid'] : (isset($al['appid']) ? (int)$al['appid'] : 0);
            $suid = (isset($al['userid']) && $al['userid'] !== null && $al['userid'] !== '') ? (int)$al['userid'] : 0;
            if (!empty($appconflicted[$said]) || ($suid > 0 && !empty($userconflicted[$suid]))) {
                $addconflict('app_learners', 'app' . $said . '|u' . $suid, 'Parent app or user has conflict');
                continue;
            }
            $tapp = isset($apptargetmap[$said]) ? (int)$apptargetmap[$said] : 0;
            $tuid = ($suid > 0 && isset($usertargetmap[$suid])) ? (int)$usertargetmap[$suid] : 0;
            $alemail = (string)($al['email'] ?? '');
            $existsal = false;
            if ($tapp > 0 && $dbman->table_exists('local_tm_cert_app_learners')) {
                if ($tuid > 0) {
                    $existsal = $DB->record_exists('local_tm_cert_app_learners', [
                        'applicationid' => $tapp,
                        'userid' => $tuid,
                    ]);
                } else if ($alemail !== '') {
                    $existsal = $DB->record_exists('local_tm_cert_app_learners', [
                        'applicationid' => $tapp,
                        'email' => $alemail,
                    ]);
                }
            }
            if ($existsal) {
                $summary['app_learners']['skip']++;
            } else {
                $summary['app_learners']['add']++;
            }
        }

        // =====================================================================
        // 7. Quiz attempts & quiz grades
        // =====================================================================
        $quizmap = isset($contextmatch['quiz_map']) ? $contextmatch['quiz_map'] : [];
        $quizvalid = isset($contextmatch['quiz_valid']) ? $contextmatch['quiz_valid'] : [];
        $validattemptstepids = [];

        $srcqas = isset($quizpkg['quiz_attempts']) && is_array($quizpkg['quiz_attempts']) ? $quizpkg['quiz_attempts'] : [];
        $validusageids = [];
        $usageaction = [];
        foreach ($srcqas as $qa) {
            $sqid = isset($qa['quiz']) ? (int)$qa['quiz'] : 0;
            $suid = isset($qa['userid']) ? (int)$qa['userid'] : 0;
            $attnum = isset($qa['attempt']) ? (int)$qa['attempt'] : 0;
            $ukey = isset($userkeymap[$suid]) ? $userkeymap[$suid] : ('uid:' . $suid);
            $qakey = 'q' . $sqid . '|' . $ukey . '|#' . $attnum;

            if (!empty($userconflicted[$suid])) {
                $addconflict('quiz_attempts', $qakey, 'User has conflict');
                continue;
            }
            if (empty($quizvalid[$sqid]) || empty($quizmap[$sqid])) {
                $addconflict('quiz_attempts', $qakey, 'Target quiz #' . $sqid . ' failed structural compatibility check');
                continue;
            }

            $srcuidage = !empty($qa['uniqueid']) ? (int)$qa['uniqueid'] : 0;
            if ($srcuidage > 0) {
                $validusageids[$srcuidage] = true;
            }

            $tqid = (int)$quizmap[$sqid];
            $tuid = isset($usertargetmap[$suid]) ? (int)$usertargetmap[$suid] : 0;
            $existing = ($tuid > 0)
                ? $DB->get_record('quiz_attempts', ['quiz' => $tqid, 'userid' => $tuid, 'attempt' => $attnum])
                : false;

            if (!$existing) {
                $summary['quiz_attempts']['add']++;
                if ($srcuidage > 0) {
                    $usageaction[$srcuidage] = 'add';
                }
            } else {
                $sh = self::hash_quiz_attempt($qa);
                $th = self::hash_quiz_attempt((array)$existing);
                $qanatkey = 'quiz_attempt:' . $tqid . ':' . $ukey . ':' . $attnum;
                $fresh = self::check_freshness(
                    'quiz_attempt',
                    $qanatkey,
                    $pkgexporttime,
                    (int)($qa['timemodified'] ?? 0),
                    (int)$existing->timemodified,
                    $sh,
                    $th
                );
                if ($srcuidage > 0) {
                    $usageaction[$srcuidage] = $fresh['action'];
                }
                if ($fresh['action'] === 'stale_skip') {
                    $addstale('quiz_attempts', $qakey, $fresh['reason']);
                } else {
                    $summary['quiz_attempts'][$fresh['action']]++;
                }
            }
        }

        // Map valid question_attempt_steps & parent attempt action for attachment counting.
        $validqattids = [];
        $qattaction = [];
        $stepaction = [];
        $srcqatts = isset($quizpkg['question_attempts']) && is_array($quizpkg['question_attempts'])
            ? $quizpkg['question_attempts']
            : [];
        foreach ($srcqatts as $qatt) {
            $qubaid = isset($qatt['questionusageid']) ? (int)$qatt['questionusageid'] : 0;
            if (isset($validusageids[$qubaid]) && !empty($qatt['id'])) {
                $qattid = (int)$qatt['id'];
                $validqattids[$qattid] = true;
                $qattaction[$qattid] = isset($usageaction[$qubaid]) ? $usageaction[$qubaid] : 'add';
            }
        }
        $srcsteps = isset($quizpkg['question_attempt_steps']) && is_array($quizpkg['question_attempt_steps'])
            ? $quizpkg['question_attempt_steps']
            : [];
        foreach ($srcsteps as $st) {
            $qattid = isset($st['questionattemptid']) ? (int)$st['questionattemptid'] : 0;
            if (isset($validqattids[$qattid]) && !empty($st['id'])) {
                $stid = (int)$st['id'];
                $validattemptstepids[$stid] = true;
                $stepaction[$stid] = isset($qattaction[$qattid]) ? $qattaction[$qattid] : 'add';
            }
        }

        $srcqgs = isset($quizpkg['quiz_grades']) && is_array($quizpkg['quiz_grades']) ? $quizpkg['quiz_grades'] : [];
        foreach ($srcqgs as $qg) {
            $sqid = isset($qg['quiz']) ? (int)$qg['quiz'] : 0;
            $suid = isset($qg['userid']) ? (int)$qg['userid'] : 0;
            $ukey = isset($userkeymap[$suid]) ? $userkeymap[$suid] : ('uid:' . $suid);
            $qgkey = 'q' . $sqid . '|' . $ukey;

            if (!empty($userconflicted[$suid])) {
                $addconflict('quiz_grades', $qgkey, 'User has conflict');
                continue;
            }
            if (empty($quizvalid[$sqid]) || empty($quizmap[$sqid])) {
                $addconflict('quiz_grades', $qgkey, 'Target quiz #' . $sqid . ' failed structural compatibility check');
                continue;
            }
            $tqid = (int)$quizmap[$sqid];
            $tuid = isset($usertargetmap[$suid]) ? (int)$usertargetmap[$suid] : 0;
            $existing = ($tuid > 0)
                ? $DB->get_record('quiz_grades', ['quiz' => $tqid, 'userid' => $tuid])
                : false;
            if (!$existing) {
                $summary['quiz_grades']['add']++;
            } else {
                $sh = self::hash_quiz_grade($qg);
                $th = self::hash_quiz_grade((array)$existing);
                $qgnatkey = 'quiz_grade:' . $tqid . ':' . $ukey;
                $fresh = self::check_freshness(
                    'quiz_grade',
                    $qgnatkey,
                    $pkgexporttime,
                    (int)($qg['timemodified'] ?? 0),
                    (int)$existing->timemodified,
                    $sh,
                    $th
                );
                if ($fresh['action'] === 'stale_skip') {
                    $addstale('quiz_grades', $qgkey, $fresh['reason']);
                } else {
                    $summary['quiz_grades'][$fresh['action']]++;
                }
            }
        }

        // =====================================================================
        // 8. Grade grades, attendance sessions/log, customcert issues
        // =====================================================================
        $srccourseshortnames = [];
        $srccourses = isset($sitecontext['courses']) && is_array($sitecontext['courses']) ? $sitecontext['courses'] : [];
        foreach ($srccourses as $sc) {
            $scid = isset($sc['id']) ? (int)$sc['id'] : 0;
            if ($scid > 0) {
                $srccourseshortnames[$scid] = isset($sc['shortname']) ? (string)$sc['shortname'] : '';
            }
        }

        $srcgimeta = [];
        $srcgis = isset($sitecontext['grade_items']) && is_array($sitecontext['grade_items']) ? $sitecontext['grade_items'] : [];
        foreach ($srcgis as $sgi) {
            $sgiid = isset($sgi['id']) ? (int)$sgi['id'] : 0;
            if ($sgiid > 0) {
                $scid = isset($sgi['courseid']) ? (int)$sgi['courseid'] : 0;
                $cshort = isset($sgi['course_shortname']) && (string)$sgi['course_shortname'] !== ''
                    ? (string)$sgi['course_shortname']
                    : (isset($srccourseshortnames[$scid]) ? $srccourseshortnames[$scid] : '');
                $srcgimeta[$sgiid] = [
                    'id' => $sgiid,
                    'courseid' => $scid,
                    'course_shortname' => $cshort,
                    'itemtype' => isset($sgi['itemtype']) ? (string)$sgi['itemtype'] : '',
                    'itemmodule' => isset($sgi['itemmodule']) ? (string)$sgi['itemmodule'] : '',
                    'iteminstance' => isset($sgi['iteminstance']) ? (int)$sgi['iteminstance'] : 0,
                    'itemname' => isset($sgi['itemname']) ? (string)$sgi['itemname'] : '',
                    'idnumber' => isset($sgi['idnumber']) ? (string)$sgi['idnumber'] : '',
                ];
            }
        }

        $unmappedgradeitems = [];
        $authorizedskippeditems = [];
        $gimap = isset($contextmatch['grade_item_map']) ? $contextmatch['grade_item_map'] : [];
        $srcggs = isset($gacpkg['grade_grades']) && is_array($gacpkg['grade_grades']) ? $gacpkg['grade_grades'] : [];
        foreach ($srcggs as $gg) {
            $sgiid = isset($gg['itemid']) ? (int)$gg['itemid'] : 0;
            $suid = isset($gg['userid']) ? (int)$gg['userid'] : 0;
            $ukey = isset($userkeymap[$suid]) ? $userkeymap[$suid] : ('uid:' . $suid);
            $ggkey = 'gi' . $sgiid . '|' . $ukey;

            if (!empty($userconflicted[$suid])) {
                $addconflict('grade_grades', $ggkey, 'User has conflict');
                continue;
            }
            $tuid = isset($usertargetmap[$suid]) ? (int)$usertargetmap[$suid] : 0;
            if (!isset($gimap[$sgiid])) {
                $gimeta = isset($srcgimeta[$sgiid]) ? $srcgimeta[$sgiid] : [
                    'id' => $sgiid,
                    'courseid' => 0,
                    'course_shortname' => '',
                    'itemtype' => '',
                    'itemmodule' => '',
                    'iteminstance' => 0,
                    'itemname' => '',
                    'idnumber' => '',
                ];
                $isauth = isset($authgiids[$sgiid]);
                if (!isset($unmappedgradeitems[$sgiid])) {
                    $unmappedgradeitems[$sgiid] = [
                        'source_grade_item_id' => $sgiid,
                        'itemname' => $gimeta['itemname'],
                        'itemmodule' => $gimeta['itemmodule'],
                        'itemtype' => $gimeta['itemtype'],
                        'courseid' => $gimeta['courseid'],
                        'course_shortname' => $gimeta['course_shortname'],
                        'count' => 0,
                        'affected_users' => [],
                        'authorized' => $isauth,
                    ];
                }
                $unmappedgradeitems[$sgiid]['count']++;
                if (count($unmappedgradeitems[$sgiid]['affected_users']) < 50) {
                    $unmappedgradeitems[$sgiid]['affected_users'][] = [
                        'source_userid' => $suid,
                        'target_userid' => $tuid,
                        'user_key' => $ukey,
                    ];
                }

                if ($isauth) {
                    $summary['grade_grades']['authorized_skip']++;
                    if (count($authorizedskippeditems) < self::MAX_DETAIL_ITEMS) {
                        $authorizedskippeditems[] = [
                            'entity' => 'grade_grades',
                            'source_grade_item_id' => $sgiid,
                            'itemname' => $gimeta['itemname'],
                            'itemmodule' => $gimeta['itemmodule'],
                            'source_userid' => $suid,
                            'target_userid' => $tuid,
                            'key' => $ggkey,
                            'reason' => $authreason,
                        ];
                    }
                    continue;
                }

                $itemlabel = ($gimeta['itemname'] !== '') ? (' (' . $gimeta['itemname'] . ')') : '';
                $addconflict('grade_grades', $ggkey, 'Target grade_item not found for source item #' . $sgiid . $itemlabel);
                continue;
            }
            $tgiid = (int)$gimap[$sgiid];
            $existing = ($tuid > 0)
                ? $DB->get_record('grade_grades', ['itemid' => $tgiid, 'userid' => $tuid])
                : false;
            if (!$existing) {
                $summary['grade_grades']['add']++;
            } else {
                $sh = self::hash_grade_grade($gg);
                $th = self::hash_grade_grade((array)$existing);
                $ggnatkey = 'grade_grade:' . $tgiid . ':' . $ukey;
                $fresh = self::check_freshness(
                    'grade_grade',
                    $ggnatkey,
                    $pkgexporttime,
                    (int)($gg['timemodified'] ?? 0),
                    (int)($existing->timemodified ?? 0),
                    $sh,
                    $th
                );
                if ($fresh['action'] === 'stale_skip') {
                    $addstale('grade_grades', $ggkey, $fresh['reason']);
                } else {
                    $summary['grade_grades'][$fresh['action']]++;
                }
            }
        }

        // Attendance logs (parent attendance_sessions already resolved in section 4b).
        $srcattlogs = isset($gacpkg['attendance_log']) && is_array($gacpkg['attendance_log'])
            ? $gacpkg['attendance_log']
            : [];
        foreach ($srcattlogs as $al) {
            $sasid = isset($al['sessionid']) ? (int)$al['sessionid'] : 0;
            $suid = isset($al['studentid']) ? (int)$al['studentid'] : 0;
            $ukey = isset($userkeymap[$suid]) ? $userkeymap[$suid] : ('uid:' . $suid);
            $alkey = 'as' . $sasid . '|' . $ukey;

            if (!empty($userconflicted[$suid])) {
                $addconflict('attendance_log', $alkey, 'Student user has conflict');
                continue;
            }
            if (!isset($attsessattmap[$sasid])) {
                $addconflict('attendance_log', $alkey, 'Parent attendance session not mapped');
                continue;
            }
            $said = $attsessattmap[$sasid]['src_attid'];
            $taid = $attsessattmap[$sasid]['tgt_attid'];
            $sstid = isset($al['statusid']) ? (int)$al['statusid'] : 0;
            $acr = isset($al['status_acronym']) ? trim((string)$al['status_acronym']) : '';
            $tstid = 0;
            if (isset($attstatusmap[$said][$sstid])) {
                $tstid = (int)$attstatusmap[$said][$sstid];
            } else if ($acr !== '' && isset($attacronymmap[$taid][$acr])) {
                $tstid = (int)$attacronymmap[$taid][$acr];
            }
            if ($tstid <= 0) {
                $addconflict('attendance_log', $alkey, 'Target attendance status not found for acronym "' . $acr . '"');
                continue;
            }
            $tasid = isset($attsesstargetmap[$sasid]) ? (int)$attsesstargetmap[$sasid] : 0;
            $tuid = isset($usertargetmap[$suid]) ? (int)$usertargetmap[$suid] : 0;
            $existing = ($tasid > 0 && $tuid > 0 && $dbman->table_exists('attendance_log'))
                ? $DB->get_record('attendance_log', ['sessionid' => $tasid, 'studentid' => $tuid])
                : false;
            if (!$existing) {
                $summary['attendance_log']['add']++;
            } else {
                $alnatkey = 'attendance_log:' . $tasid . ':' . $ukey;
                $sh = self::hash_attendance_log($al, $tstid);
                $th = self::hash_attendance_log((array)$existing, (int)$existing->statusid);
                $fresh = self::check_freshness(
                    'attendance_log',
                    $alnatkey,
                    $pkgexporttime,
                    (int)($al['timetaken'] ?? 0),
                    (int)($existing->timetaken ?? 0),
                    $sh,
                    $th
                );
                if ($fresh['action'] === 'stale_skip') {
                    $addstale('attendance_log', $alkey, $fresh['reason']);
                } else {
                    $summary['attendance_log'][$fresh['action']]++;
                }
            }
        }

        $ccmap = isset($contextmatch['customcert_map']) ? $contextmatch['customcert_map'] : [];
        $srccis = isset($gacpkg['customcert_issues']) && is_array($gacpkg['customcert_issues'])
            ? $gacpkg['customcert_issues']
            : [];
        foreach ($srccis as $ci) {
            $sccid = isset($ci['customcertid']) ? (int)$ci['customcertid'] : 0;
            $suid = isset($ci['userid']) ? (int)$ci['userid'] : 0;
            $code = trim((string)($ci['code'] ?? ''));
            $ukey = isset($userkeymap[$suid]) ? $userkeymap[$suid] : ('uid:' . $suid);
            $cikey = 'cc' . $sccid . '|' . $ukey;

            if (!empty($userconflicted[$suid])) {
                $addconflict('customcert_issues', $cikey, 'User has conflict');
                continue;
            }
            if (!isset($ccmap[$sccid])) {
                $addconflict('customcert_issues', $cikey, 'Target customcert activity not found for source #' . $sccid);
                continue;
            }
            $tccid = (int)$ccmap[$sccid];
            $tuid = isset($usertargetmap[$suid]) ? (int)$usertargetmap[$suid] : 0;

            if ($code !== '' && $dbman->table_exists('customcert_issues')) {
                $bycode = $DB->get_record('customcert_issues', ['code' => $code]);
                if ($bycode && ($tuid <= 0 || (int)$bycode->userid !== $tuid)) {
                    $addconflict('customcert_issues', $cikey, 'Certificate code "' . $code . '" collides with another user #' . $bycode->userid);
                    continue;
                }
            }

            $existing = ($tuid > 0 && $dbman->table_exists('customcert_issues'))
                ? $DB->get_record('customcert_issues', ['customcertid' => $tccid, 'userid' => $tuid])
                : false;
            if (!$existing) {
                $summary['customcert_issues']['add']++;
            } else {
                $cinatkey = 'customcert_issue:' . $tccid . ':' . $ukey;
                $sh = self::hash_customcert_issue($ci);
                $th = self::hash_customcert_issue((array)$existing);
                $fresh = self::check_freshness(
                    'customcert_issue',
                    $cinatkey,
                    $pkgexporttime,
                    (int)($ci['timecreated'] ?? 0),
                    (int)($existing->timecreated ?? 0),
                    $sh,
                    $th
                );
                if ($fresh['action'] === 'stale_skip') {
                    $addstale('customcert_issues', $cikey, $fresh['reason']);
                } else {
                    $summary['customcert_issues'][$fresh['action']]++;
                }
            }
        }

        // =====================================================================
        // 9. Attachments (belonging to non-conflicting quiz attempts)
        // =====================================================================
        $srcatts = isset($attachpkg['attachments']) && is_array($attachpkg['attachments'])
            ? $attachpkg['attachments']
            : [];
        foreach ($srcatts as $att) {
            $stepid = isset($att['itemid']) ? (int)$att['itemid'] : 0;
            $scmid = isset($att['cmid']) ? (int)$att['cmid'] : 0;
            $fname = (string)($att['filename'] ?? '');
            if (!isset($validattemptstepids[$stepid])) {
                $addconflict('attachments', 'step' . $stepid . '/' . $fname, 'Parent quiz attempt is conflicted or invalid');
                continue;
            }
            if ($scmid > 0 && empty($contextmatch['cm_context_map'][$scmid])) {
                $addconflict('attachments', 'step' . $stepid . '/' . $fname, 'Target quiz module context not found for source cm #' . $scmid);
                continue;
            }
            $paction = isset($stepaction[$stepid]) ? $stepaction[$stepid] : 'add';
            if ($paction === 'skip') {
                $summary['attachments']['skip']++;
            } else if ($paction === 'stale_skip') {
                $addstale('attachments', 'step' . $stepid . '/' . $fname, 'Parent quiz attempt is stale_skip');
            } else {
                $summary['attachments']['add']++;
            }
        }

        // Totals across all entities.
        $totals = [
            'add' => 0,
            'update' => 0,
            'skip' => 0,
            'stale_skip' => 0,
            'authorized_skip' => 0,
            'conflict' => 0,
        ];
        foreach ($summary as $counts) {
            $totals['add'] += $counts['add'];
            $totals['update'] += $counts['update'];
            $totals['skip'] += $counts['skip'];
            $totals['stale_skip'] += $counts['stale_skip'];
            $totals['authorized_skip'] += $counts['authorized_skip'];
            $totals['conflict'] += $counts['conflict'];
        }

        $hasfatal = !empty($structuralerrors);
        $unresolvedconflicts = (int)$totals['conflict'];
        $canimport = (!$hasfatal && $unresolvedconflicts === 0);
        $blockreasons = [];
        if ($hasfatal) {
            $blockreasons[] = 'Structural context mismatch errors detected (' . count($structuralerrors) . ')';
        }
        if ($unresolvedconflicts > 0) {
            $blockreasons[] = 'Unresolved conflicts detected (' . $unresolvedconflicts . ')';
        }

        return [
            'ok' => !$hasfatal,
            'can_import' => $canimport,
            'unresolved_conflicts' => $unresolvedconflicts,
            'block_reasons' => $blockreasons,
            'state_fingerprint' => $fingerprint,
            'context_match' => $contextmatch,
            'summary' => $summary,
            'totals' => $totals,
            'structural_errors' => $structuralerrors,
            'warnings' => $warnings,
            'conflicts' => $conflicts,
            'stale_items' => $staleitems,
            'unmapped_grade_items' => array_values($unmappedgradeitems),
            'authorized_skipped_items' => $authorizedskippeditems,
            'candidate_conflicts' => $candidateconflicts,
        ];
    }
}
