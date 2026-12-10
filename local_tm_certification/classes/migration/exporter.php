<?php
/**
 * Site A Certification Data Exporter (MIGRATION_CONTRACT_V1 v1.0.0).
 *
 * Exports date-range-matched certification data plus full dependency closure
 * strictly scoped to mapped certification courses, packages into a verified
 * ZIP archive, stores an encrypted permanent copy, and records export history.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\migration;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/archive_store.php');
require_once(__DIR__ . '/../permissions_manager.php');
require_once(__DIR__ . '/../course_access_helper.php');

use local_tm_certification\course_access_helper;
use local_tm_certification\permissions_manager;

class exporter {

    /**
     * Decommissioning gate (#15): set to false to retire export execution while
     * preserving export history, encrypted archives, and authorized downloads.
     */
    const MIGRATION_EXECUTION_ENABLED = true;

    /** Migration contract format version. */
    const FORMAT_VERSION = '1.0.0';

    /** Migration contract schema identifier. */
    const SCHEMA_NAME = 'tm_cert_migration';

    /** Chunk size for SQL IN(...) queries. */
    const SQL_CHUNK_SIZE = 400;

    /**
     * Execute a date-range certification data export.
     *
     * @param string $datefrom YYYY-MM-DD (inclusive, 00:00:00 in site timezone)
     * @param string $dateto   YYYY-MM-DD (inclusive, 23:59:59 in site timezone)
     * @param int    $actorid  Site admin user ID initiating the export
     * @return array Export metadata (id, package_id, zip_size, zip_sha256, archive_path, counts, date_from, date_to, export_time)
     */
    public static function export_range(string $datefrom, string $dateto, int $actorid): array {
        global $CFG, $DB, $SITE;

        if (!self::MIGRATION_EXECUTION_ENABLED) {
            throw new \moodle_exception('mig_exp_err_disabled', 'local_tm_certification');
        }
        if (!class_exists('ZipArchive')) {
            throw new \moodle_exception('mig_exp_err_zip_ext', 'local_tm_certification');
        }

        // Parse & validate YYYY-MM-DD dates in site timezone.
        $tz = \core_date::get_server_timezone_object();
        $range = self::parse_date_range($datefrom, $dateto, $tz);
        $tsfrom = $range['ts_from'];
        $tsto = $range['ts_to'];
        $datefromclean = $range['date_from'];
        $datetoclean = $range['date_to'];

        // Acquire exclusive export lock.
        $lockfactory = \core\lock\lock_config::get_lock_factory('local_tm_certification');
        $lock = $lockfactory->get_lock('migration_export', 10);
        if (!$lock) {
            throw new \moodle_exception('mig_exp_err_locked', 'local_tm_certification');
        }

        $exporttime = time();
        $packageid = 'mig_' . gmdate('Ymd_His', $exporttime) . '_' . bin2hex(random_bytes(4));
        $tmpdir = null;

        try {
            \core_php_time_limit::raise(600);
            archive_store::ensure_directories();

            $tmpdir = make_request_directory('tm_cert_mig_exp');

            // 1. Resolve ONLY mapped certification courses.
            $certcourses = self::resolve_cert_courses();
            $certcourseids = array_keys($certcourses);

            // 2. Collect core certification tables + full dependency closure.
            $sessiondata = self::collect_sessions_and_apps($tsfrom, $tsto);
            $catalogdata = self::collect_catalog($tsfrom, $tsto, $sessiondata);

            // Track all referenced user IDs from cert tables.
            $userids = [];
            self::collect_userids_from_rows($userids, $sessiondata['sessions'], ['instructorid', 'createdby']);
            self::collect_userids_from_rows($userids, $sessiondata['enrols'], ['userid', 'addedby']);
            self::collect_userids_from_rows($userids, $sessiondata['rollcall'], ['userid', 'markedby']);
            self::collect_userids_from_rows($userids, $sessiondata['assess_res'], ['modifiedby']);
            self::collect_userids_from_rows($userids, $sessiondata['apps'], ['applicantid', 'instructorid', 'reviewedby']);
            self::collect_userids_from_rows($userids, $sessiondata['app_learners'], ['userid']);
            self::collect_userids_from_rows($userids, $catalogdata['venues'], ['createdby']);
            self::collect_userids_from_rows($userids, $catalogdata['instlvl'], ['userid', 'createdby']);
            self::collect_userids_from_rows($userids, $catalogdata['instrcert'], ['userid', 'updatedby']);

            // Also include users whose candidate record was created in range.
            $candrange = $DB->get_records_select(
                'local_tm_cert_candidates',
                'timecreated >= :tsfrom AND timecreated <= :tsto',
                ['tsfrom' => $tsfrom, 'tsto' => $tsto],
                'id ASC',
                'id, userid, createdby'
            );
            foreach ($candrange as $c) {
                if ((int)$c->userid > 0) {
                    $userids[(int)$c->userid] = true;
                }
                if ((int)$c->createdby > 0) {
                    $userids[(int)$c->createdby] = true;
                }
            }

            // Roster user IDs (used for compensation on quiz attempts / grades / certs).
            $rosteruserids = [];
            foreach ($sessiondata['enrols'] as $enrol) {
                $uid = (int)$enrol['userid'];
                if ($uid > 0) {
                    $rosteruserids[$uid] = true;
                }
            }

            // 3. Collect quiz attempts, question engine, and response_* attachments (ONLY in cert courses).
            $attachdir = $tmpdir . DIRECTORY_SEPARATOR . 'attachments';
            if (!is_dir($attachdir)) {
                mkdir($attachdir, 0700, true);
            }
            $quizdata = self::collect_quiz_data(
                $certcourseids,
                $tsfrom,
                $tsto,
                array_keys($rosteruserids),
                $attachdir
            );
            self::collect_userids_from_rows($userids, $quizdata['quiz_attempts'], ['userid']);
            self::collect_userids_from_rows($userids, $quizdata['quiz_grades'], ['userid']);
            self::collect_userids_from_rows($userids, $quizdata['question_attempt_steps'], ['userid']);
            self::collect_userids_from_rows($userids, $quizdata['attachments'], ['userid']);

            // 4. Collect grades, attendance, and customcert issues (ONLY in cert courses).
            $linkedattsessids = [];
            foreach ($sessiondata['sessions'] as $s) {
                if (!empty($s['attendancesessid'])) {
                    $linkedattsessids[(int)$s['attendancesessid']] = true;
                }
            }
            $gacdata = self::collect_grades_attendance_certs(
                $certcourseids,
                $tsfrom,
                $tsto,
                array_keys($userids),
                array_keys($linkedattsessids)
            );
            self::collect_userids_from_rows($userids, $gacdata['grade_grades'], ['userid', 'usermodified']);
            self::collect_userids_from_rows($userids, $gacdata['attendance_log'], ['studentid', 'takenby']);
            self::collect_userids_from_rows($userids, $gacdata['customcert_issues'], ['userid']);

            // 5. Include users holding configured cert roles whose user.timemodified or role_assignments.timemodified is in range.
            $certroleids = self::get_configured_cert_roleids();
            if (!empty($certroleids)) {
                $sysctxid = (int)\context_system::instance()->id;
                foreach (array_chunk($certroleids, self::SQL_CHUNK_SIZE) as $rchunk) {
                    list($insql, $inparams) = $DB->get_in_or_equal($rchunk, SQL_PARAMS_NAMED, 'rid');
                    $sql = "SELECT DISTINCT ra.userid
                              FROM {role_assignments} ra
                              JOIN {user} u ON u.id = ra.userid
                             WHERE ra.contextid = :ctxid
                               AND ra.roleid {$insql}
                               AND ((ra.timemodified >= :tsf1 AND ra.timemodified <= :tst1)
                                    OR (u.timemodified >= :tsf2 AND u.timemodified <= :tst2))";
                    $params = array_merge($inparams, [
                        'ctxid' => $sysctxid,
                        'tsf1' => $tsfrom,
                        'tst1' => $tsto,
                        'tsf2' => $tsfrom,
                        'tst2' => $tsto,
                    ]);
                    $rusers = $DB->get_fieldset_sql($sql, $params);
                    foreach ($rusers as $ruid) {
                        $ruid = (int)$ruid;
                        if ($ruid > 0) {
                            $userids[$ruid] = true;
                        }
                    }
                }
            }

            // 6. Build full user dependency closure (profile + password hash + candidates + pwbackup + cert roles + cert enrolments).
            $alluserids = array_keys($userids);
            sort($alluserids, SORT_NUMERIC);
            $usersdata = self::collect_users_closure($alluserids, $certroleids, $certcourseids);

            // 7. Build site_context.json (natural-key fingerprints for cross-site verification on Site B).
            $sitecontext = self::build_site_context($certcourses, $certroleids, $gacdata['grade_items']);

            // 8. Assemble JSON payloads & checksums.
            $jsonflags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;

            $datafiles = [
                'data/site_context.json' => json_encode($sitecontext, $jsonflags),
                'data/users.json' => json_encode($usersdata, $jsonflags),
                'data/cert_catalog.json' => json_encode($catalogdata, $jsonflags),
                'data/cert_sessions.json' => json_encode($sessiondata, $jsonflags),
                'data/quiz_attempts.json' => json_encode([
                    'quiz_attempts' => $quizdata['quiz_attempts'],
                    'quiz_grades' => $quizdata['quiz_grades'],
                    'question_usages' => $quizdata['question_usages'],
                    'question_attempts' => $quizdata['question_attempts'],
                    'question_attempt_steps' => $quizdata['question_attempt_steps'],
                    'question_attempt_step_data' => $quizdata['question_attempt_step_data'],
                ], $jsonflags),
                'data/grades_attendance_certs.json' => json_encode([
                    'grade_grades' => $gacdata['grade_grades'],
                    'attendance_sessions' => $gacdata['attendance_sessions'],
                    'attendance_log' => $gacdata['attendance_log'],
                    'customcert_issues' => $gacdata['customcert_issues'],
                ], $jsonflags),
                'data/attachments_index.json' => json_encode([
                    'attachments' => $quizdata['attachments'],
                ], $jsonflags),
            ];

            $checksums = [];
            foreach ($datafiles as $relpath => $jsoncontent) {
                if ($jsoncontent === false) {
                    throw new \moodle_exception('mig_exp_err_json', 'local_tm_certification');
                }
                $checksums[$relpath] = hash('sha256', $jsoncontent);
            }
            foreach ($quizdata['attachment_files'] as $zippath => $meta) {
                $checksums[$zippath] = $meta['sha256'];
            }
            ksort($checksums, SORT_STRING);
            $checksumsjson = json_encode($checksums, $jsonflags);
            if ($checksumsjson === false) {
                throw new \moodle_exception('mig_exp_err_json', 'local_tm_certification');
            }

            $counts = [
                'users' => count($usersdata['users']),
                'venues' => count($catalogdata['venues']),
                'instlvl' => count($catalogdata['instlvl']),
                'instrcert' => count($catalogdata['instrcert']),
                'assess_comp' => count($catalogdata['assess_comp']),
                'apps' => count($sessiondata['apps']),
                'sessions' => count($sessiondata['sessions']),
                'enrols' => count($sessiondata['enrols']),
                'rollcall' => count($sessiondata['rollcall']),
                'assess_res' => count($sessiondata['assess_res']),
                'candidates' => count($usersdata['candidates']),
                'quiz_attempts' => count($quizdata['quiz_attempts']),
                'quiz_grades' => count($quizdata['quiz_grades']),
                'grade_grades' => count($gacdata['grade_grades']),
                'attendance_sessions' => count($gacdata['attendance_sessions']),
                'attendance_log' => count($gacdata['attendance_log']),
                'customcert_issues' => count($gacdata['customcert_issues']),
                'attachments' => count($quizdata['attachments']),
            ];

            $verinfo = self::get_plugin_version_info();
            $manifest = [
                'schema' => self::SCHEMA_NAME,
                'format_version' => self::FORMAT_VERSION,
                'package_id' => $packageid,
                'source_site' => [
                    'wwwroot' => (string)$CFG->wwwroot,
                    'site_shortname' => isset($SITE->shortname) ? (string)$SITE->shortname : '',
                    'moodle_release' => isset($CFG->release) ? (string)$CFG->release : '',
                    'plugin_release' => (string)$verinfo['release'],
                    'plugin_version' => (int)$verinfo['version'],
                ],
                'export_time' => $exporttime,
                'timezone' => $tz->getName(),
                'date_from' => $datefromclean,
                'date_to' => $datetoclean,
                'ts_from' => $tsfrom,
                'ts_to' => $tsto,
                'counts' => $counts,
                'payload_sha256' => hash('sha256', $checksumsjson),
            ];
            $manifestjson = json_encode($manifest, $jsonflags);
            if ($manifestjson === false) {
                throw new \moodle_exception('mig_exp_err_json', 'local_tm_certification');
            }

            // 9. Build ZIP package (forward slashes ONLY).
            $zippath = $tmpdir . DIRECTORY_SEPARATOR . $packageid . '.zip';
            $zip = new \ZipArchive();
            $res = $zip->open($zippath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            if ($res !== true) {
                throw new \moodle_exception('mig_exp_err_zip_create', 'local_tm_certification');
            }

            $zip->addFromString('manifest.json', $manifestjson);
            $zip->addFromString('checksums.json', $checksumsjson);
            foreach ($datafiles as $relpath => $jsoncontent) {
                $zip->addFromString(str_replace('\\', '/', $relpath), $jsoncontent);
            }
            foreach ($quizdata['attachment_files'] as $zipentry => $meta) {
                $zip->addFile($meta['disk_path'], str_replace('\\', '/', $zipentry));
            }
            if (!$zip->close()) {
                throw new \moodle_exception('mig_exp_err_zip_create', 'local_tm_certification');
            }

            // 10. Compute ZIP SHA-256 and store encrypted permanent archive.
            $zipsize = (int)filesize($zippath);
            $zipsha256 = hash_file('sha256', $zippath);
            $archivefilename = archive_store::store_encrypted($zippath, $packageid . '.zip.enc');

            // 11. Record export history in local_tm_cert_mig_exp.
            $rec = new \stdClass();
            $rec->packageid = $packageid;
            $rec->actorid = $actorid;
            $rec->datefrom = $tsfrom;
            $rec->dateto = $tsto;
            $rec->timecreated = $exporttime;
            $rec->status = 'completed';
            $rec->archivepath = $archivefilename;
            $rec->zipsize = $zipsize;
            $rec->zipsha256 = $zipsha256;
            $rec->countsjson = json_encode($counts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $rec->errorlog = null;
            $recid = (int)$DB->insert_record('local_tm_cert_mig_exp', $rec);

            return [
                'id' => $recid,
                'package_id' => $packageid,
                'zip_size' => $zipsize,
                'zip_sha256' => $zipsha256,
                'archive_path' => $archivefilename,
                'counts' => $counts,
                'date_from' => $datefromclean,
                'date_to' => $datetoclean,
                'ts_from' => $tsfrom,
                'ts_to' => $tsto,
                'export_time' => $exporttime,
            ];
        } catch (\Throwable $e) {
            // Record failed attempt with sanitized error message (never log passwords/emails).
            self::record_failed_export($packageid, $actorid, $tsfrom, $tsto, $exporttime, $e->getMessage());
            throw $e;
        } finally {
            if ($tmpdir !== null && is_dir($tmpdir)) {
                remove_dir($tmpdir);
            }
            if ($lock) {
                $lock->release();
            }
        }
    }

    /**
     * Parse and validate YYYY-MM-DD date range in the given timezone.
     *
     * @param string        $datefrom
     * @param string        $dateto
     * @param \DateTimeZone $tz
     * @return array{date_from:string,date_to:string,ts_from:int,ts_to:int}
     */
    public static function parse_date_range(string $datefrom, string $dateto, \DateTimeZone $tz): array {
        $datefrom = trim($datefrom);
        $dateto = trim($dateto);

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $datefrom) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateto)) {
            throw new \moodle_exception('mig_exp_err_invalid_date', 'local_tm_certification');
        }

        $dtfrom = \DateTimeImmutable::createFromFormat('!Y-m-d', $datefrom, $tz);
        $dtto = \DateTimeImmutable::createFromFormat('!Y-m-d', $dateto, $tz);

        if (!$dtfrom || $dtfrom->format('Y-m-d') !== $datefrom
            || !$dtto || $dtto->format('Y-m-d') !== $dateto) {
            throw new \moodle_exception('mig_exp_err_invalid_date', 'local_tm_certification');
        }

        $tsfrom = $dtfrom->setTime(0, 0, 0)->getTimestamp();
        $tsto = $dtto->setTime(23, 59, 59)->getTimestamp();

        if ($tsfrom > $tsto) {
            throw new \moodle_exception('mig_exp_err_date_order', 'local_tm_certification');
        }

        return [
            'date_from' => $datefrom,
            'date_to' => $dateto,
            'ts_from' => $tsfrom,
            'ts_to' => $tsto,
        ];
    }

    /**
     * Resolve ONLY mapped certification courses (basic, intermediate, advanced, instructor).
     * Strictly excludes all non-certification courses.
     *
     * @return array<int,array> courseid => course info with level(s)
     */
    protected static function resolve_cert_courses(): array {
        global $DB;

        $levelkeys = [
            'basic' => 'mapping_course_basic',
            'intermediate' => 'mapping_course_intermediate',
            'advanced' => 'mapping_course_advanced',
            'instructor' => course_access_helper::CFG_MAPPING_INSTRUCTOR,
        ];

        $courselevels = [];
        foreach ($levelkeys as $level => $cfgkey) {
            $cid = (int)get_config('local_tm_certification', $cfgkey);
            if ($cid > 0) {
                if (!isset($courselevels[$cid])) {
                    $courselevels[$cid] = [];
                }
                $courselevels[$cid][] = $level;
            }
        }

        if (empty($courselevels)) {
            return [];
        }

        $cids = array_keys($courselevels);
        list($insql, $inparams) = $DB->get_in_or_equal($cids, SQL_PARAMS_NAMED, 'cid');
        $courses = $DB->get_records_select(
            'course',
            "id {$insql}",
            $inparams,
            'id ASC',
            'id, shortname, idnumber, fullname'
        );

        $out = [];
        foreach ($courses as $c) {
            $cid = (int)$c->id;
            $lvls = $courselevels[$cid];
            $out[$cid] = [
                'id' => $cid,
                'shortname' => (string)$c->shortname,
                'idnumber' => (string)$c->idnumber,
                'fullname' => (string)$c->fullname,
                'level' => $lvls[0],
                'levels' => $lvls,
            ];
        }
        return $out;
    }

    /**
     * Get all configured certification system role IDs.
     *
     * @return int[]
     */
    protected static function get_configured_cert_roleids(): array {
        $cfgkeys = [
            permissions_manager::CFG_ROLES_MANAGE,
            permissions_manager::CFG_ROLES_APPROVE,
            permissions_manager::CFG_ROLES_INSTRUCT,
            permissions_manager::CFG_ROLES_EXAMINEE,
            permissions_manager::CFG_ROLES_VIEW_DASHBOARD,
        ];
        $roleids = [];
        foreach ($cfgkeys as $key) {
            foreach (permissions_manager::get_configured_roleids($key) as $rid) {
                $roleids[$rid] = true;
            }
        }
        $autorole = (int)get_config('local_tm_certification', 'auto_role_examinee');
        if ($autorole > 0) {
            $roleids[$autorole] = true;
        }
        $ids = array_keys($roleids);
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    /**
     * Collect date-matched sessions, enrols, rollcall, assess_res, apps, app_learners
     * with full bidirectional dependency closure.
     *
     * @param int $tsfrom
     * @param int $tsto
     * @return array
     */
    protected static function collect_sessions_and_apps(int $tsfrom, int $tsto): array {
        global $DB;

        $sessionids = [];
        $appids = [];

        // Sessions directly matching date range.
        $directsessions = $DB->get_fieldset_select(
            'local_tm_cert_sessions',
            'id',
            '(starttime >= :f1 AND starttime <= :t1)
             OR (endtime >= :f2 AND endtime <= :t2)
             OR (timecreated >= :f3 AND timecreated <= :t3)
             OR (timemodified >= :f4 AND timemodified <= :t4)',
            [
                'f1' => $tsfrom, 't1' => $tsto,
                'f2' => $tsfrom, 't2' => $tsto,
                'f3' => $tsfrom, 't3' => $tsto,
                'f4' => $tsfrom, 't4' => $tsto,
            ]
        );
        foreach ($directsessions as $sid) {
            $sessionids[(int)$sid] = true;
        }

        // Sessions pulled in by enrols in date range.
        $enrolsids = $DB->get_fieldset_sql(
            'SELECT DISTINCT sessionid FROM {local_tm_cert_enrols}
              WHERE (timecreated >= :f1 AND timecreated <= :t1)
                 OR (timemodified >= :f2 AND timemodified <= :t2)',
            ['f1' => $tsfrom, 't1' => $tsto, 'f2' => $tsfrom, 't2' => $tsto]
        );
        foreach ($enrolsids as $sid) {
            if ((int)$sid > 0) {
                $sessionids[(int)$sid] = true;
            }
        }

        // Sessions pulled in by rollcall in date range.
        $rcsids = $DB->get_fieldset_sql(
            'SELECT DISTINCT sessionid FROM {local_tm_cert_rollcall}
              WHERE (timemarked >= :f1 AND timemarked <= :t1)
                 OR (timecreated >= :f2 AND timecreated <= :t2)
                 OR (timemodified >= :f3 AND timemodified <= :t3)',
            ['f1' => $tsfrom, 't1' => $tsto, 'f2' => $tsfrom, 't2' => $tsto, 'f3' => $tsfrom, 't3' => $tsto]
        );
        foreach ($rcsids as $sid) {
            if ((int)$sid > 0) {
                $sessionids[(int)$sid] = true;
            }
        }

        // Sessions pulled in by assess_res in date range.
        $ressids = $DB->get_fieldset_sql(
            'SELECT DISTINCT e.sessionid
               FROM {local_tm_cert_assess_res} r
               JOIN {local_tm_cert_enrols} e ON e.id = r.enrolid
              WHERE r.timemodified >= :f1 AND r.timemodified <= :t1',
            ['f1' => $tsfrom, 't1' => $tsto]
        );
        foreach ($ressids as $sid) {
            if ((int)$sid > 0) {
                $sessionids[(int)$sid] = true;
            }
        }

        // Apps directly matching date range.
        $directapps = $DB->get_records_select(
            'local_tm_cert_apps',
            '(starttime >= :f1 AND starttime <= :t1)
             OR (endtime >= :f2 AND endtime <= :t2)
             OR (timecreated >= :f3 AND timecreated <= :t3)
             OR (timemodified >= :f4 AND timemodified <= :t4)
             OR (timesubmitted >= :f5 AND timesubmitted <= :t5)
             OR (timereviewed >= :f6 AND timereviewed <= :t6)
             OR (timedeleted >= :f7 AND timedeleted <= :t7)',
            [
                'f1' => $tsfrom, 't1' => $tsto,
                'f2' => $tsfrom, 't2' => $tsto,
                'f3' => $tsfrom, 't3' => $tsto,
                'f4' => $tsfrom, 't4' => $tsto,
                'f5' => $tsfrom, 't5' => $tsto,
                'f6' => $tsfrom, 't6' => $tsto,
                'f7' => $tsfrom, 't7' => $tsto,
            ],
            'id ASC',
            'id, sessionid'
        );
        foreach ($directapps as $a) {
            $appids[(int)$a->id] = true;
            if (!empty($a->sessionid)) {
                $sessionids[(int)$a->sessionid] = true;
            }
        }

        // Also pull apps linked to any selected session.
        if (!empty($sessionids)) {
            $sids = array_keys($sessionids);
            foreach (array_chunk($sids, self::SQL_CHUNK_SIZE) as $chunk) {
                list($insql, $inparams) = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'asid');
                $linkedapps = $DB->get_fieldset_select('local_tm_cert_apps', 'id', "sessionid {$insql}", $inparams);
                foreach ($linkedapps as $aid) {
                    $appids[(int)$aid] = true;
                }
            }
        }

        // Fetch full records for selected sessions, apps, and all their child records.
        $sessions = self::fetch_rows_by_field_values('local_tm_cert_sessions', 'id', array_keys($sessionids));
        $enrols = self::fetch_rows_by_field_values('local_tm_cert_enrols', 'sessionid', array_keys($sessionids));
        $rollcall = self::fetch_rows_by_field_values('local_tm_cert_rollcall', 'sessionid', array_keys($sessionids));

        $enrolids = [];
        foreach ($enrols as $e) {
            $enrolids[] = (int)$e['id'];
        }
        $assessres = self::fetch_rows_by_field_values('local_tm_cert_assess_res', 'enrolid', $enrolids);

        $apps = self::fetch_rows_by_field_values('local_tm_cert_apps', 'id', array_keys($appids));
        $applearners = self::fetch_rows_by_field_values('local_tm_cert_app_learners', 'applicationid', array_keys($appids));

        return [
            'apps' => $apps,
            'app_learners' => $applearners,
            'sessions' => $sessions,
            'enrols' => $enrols,
            'rollcall' => $rollcall,
            'assess_res' => $assessres,
        ];
    }

    /**
     * Collect venues, instructor levels, instructor certs, and assessment blueprint components
     * matching date range OR referenced by selected sessions/apps/assess_res.
     *
     * @param int   $tsfrom
     * @param int   $tsto
     * @param array $sessiondata
     * @return array
     */
    protected static function collect_catalog(int $tsfrom, int $tsto, array $sessiondata): array {
        global $DB;

        // 1. Venues.
        $venueids = [];
        $vrange = $DB->get_fieldset_select(
            'local_tm_cert_venues',
            'id',
            '(timecreated >= :f1 AND timecreated <= :t1)
             OR (timemodified >= :f2 AND timemodified <= :t2)
             OR (passedat >= :f3 AND passedat <= :t3)',
            ['f1' => $tsfrom, 't1' => $tsto, 'f2' => $tsfrom, 't2' => $tsto, 'f3' => $tsfrom, 't3' => $tsto]
        );
        foreach ($vrange as $vid) {
            $venueids[(int)$vid] = true;
        }
        foreach ($sessiondata['sessions'] as $s) {
            if (!empty($s['venueid'])) {
                $venueids[(int)$s['venueid']] = true;
            }
        }
        foreach ($sessiondata['apps'] as $a) {
            if (!empty($a['venueid'])) {
                $venueids[(int)$a['venueid']] = true;
            }
        }
        $venues = self::fetch_rows_by_field_values('local_tm_cert_venues', 'id', array_keys($venueids));

        // 2. Instructor levels & certs (date range + referenced instructors).
        $instruserids = [];
        foreach ($sessiondata['sessions'] as $s) {
            if (!empty($s['instructorid'])) {
                $instruserids[(int)$s['instructorid']] = true;
            }
        }
        foreach ($sessiondata['apps'] as $a) {
            if (!empty($a['instructorid'])) {
                $instruserids[(int)$a['instructorid']] = true;
            }
        }

        $instlvlids = [];
        $ilrange = $DB->get_fieldset_select(
            'local_tm_cert_instlvl',
            'id',
            '(timecreated >= :f1 AND timecreated <= :t1) OR (timemodified >= :f2 AND timemodified <= :t2)',
            ['f1' => $tsfrom, 't1' => $tsto, 'f2' => $tsfrom, 't2' => $tsto]
        );
        foreach ($ilrange as $id) {
            $instlvlids[(int)$id] = true;
        }
        if (!empty($instruserids)) {
            $ilbyuser = self::fetch_rows_by_field_values('local_tm_cert_instlvl', 'userid', array_keys($instruserids));
            foreach ($ilbyuser as $r) {
                $instlvlids[(int)$r['id']] = true;
            }
        }
        $instlvl = self::fetch_rows_by_field_values('local_tm_cert_instlvl', 'id', array_keys($instlvlids));

        $instrcertids = [];
        $icrange = $DB->get_fieldset_select(
            'local_tm_cert_instrcert',
            'id',
            '(timecreated >= :f1 AND timecreated <= :t1)
             OR (timemodified >= :f2 AND timemodified <= :t2)
             OR (certifiedat >= :f3 AND certifiedat <= :t3)
             OR (renewedat >= :f4 AND renewedat <= :t4)',
            [
                'f1' => $tsfrom, 't1' => $tsto,
                'f2' => $tsfrom, 't2' => $tsto,
                'f3' => $tsfrom, 't3' => $tsto,
                'f4' => $tsfrom, 't4' => $tsto,
            ]
        );
        foreach ($icrange as $id) {
            $instrcertids[(int)$id] = true;
        }
        if (!empty($instruserids)) {
            $icbyuser = self::fetch_rows_by_field_values('local_tm_cert_instrcert', 'userid', array_keys($instruserids));
            foreach ($icbyuser as $r) {
                $instrcertids[(int)$r['id']] = true;
            }
        }
        $instrcert = self::fetch_rows_by_field_values('local_tm_cert_instrcert', 'id', array_keys($instrcertids));

        // 3. Assessment blueprint components (date range + referenced by assess_res + levels used by sessions).
        $compids = [];
        $comprange = $DB->get_fieldset_select(
            'local_tm_cert_assess_comp',
            'id',
            '(timecreated >= :f1 AND timecreated <= :t1) OR (timemodified >= :f2 AND timemodified <= :t2)',
            ['f1' => $tsfrom, 't1' => $tsto, 'f2' => $tsfrom, 't2' => $tsto]
        );
        foreach ($comprange as $id) {
            $compids[(int)$id] = true;
        }
        foreach ($sessiondata['assess_res'] as $res) {
            if (!empty($res['componentid'])) {
                $compids[(int)$res['componentid']] = true;
            }
        }
        $usedlevels = [];
        foreach ($sessiondata['sessions'] as $s) {
            if (!empty($s['certlevel'])) {
                $usedlevels[(string)$s['certlevel']] = true;
            }
        }
        if (!empty($usedlevels)) {
            list($insql, $inparams) = $DB->get_in_or_equal(array_keys($usedlevels), SQL_PARAMS_NAMED, 'lvl');
            $lvlcomps = $DB->get_fieldset_select('local_tm_cert_assess_comp', 'id', "certlevel {$insql}", $inparams);
            foreach ($lvlcomps as $id) {
                $compids[(int)$id] = true;
            }
        }
        $assesscomp = self::fetch_rows_by_field_values('local_tm_cert_assess_comp', 'id', array_keys($compids));

        return [
            'venues' => $venues,
            'instlvl' => $instlvl,
            'instrcert' => $instrcert,
            'assess_comp' => $assesscomp,
        ];
    }

    /**
     * Collect quiz attempts, quiz grades, question engine records, and response_* file attachments
     * strictly for quizzes inside mapped certification courses.
     *
     * @param int[]  $certcourseids
     * @param int    $tsfrom
     * @param int    $tsto
     * @param int[]  $rosteruserids
     * @param string $attachdir
     * @return array
     */
    protected static function collect_quiz_data(
        array $certcourseids,
        int $tsfrom,
        int $tsto,
        array $rosteruserids,
        string $attachdir
    ): array {
        global $DB;

        $empty = [
            'quiz_attempts' => [],
            'quiz_grades' => [],
            'question_usages' => [],
            'question_attempts' => [],
            'question_attempt_steps' => [],
            'question_attempt_step_data' => [],
            'attachments' => [],
            'attachment_files' => [],
        ];

        if (empty($certcourseids)) {
            return $empty;
        }

        // Resolve quizzes inside cert courses only.
        list($cinsql, $cinparams) = $DB->get_in_or_equal($certcourseids, SQL_PARAMS_NAMED, 'qcid');
        $quizzes = $DB->get_records_select('quiz', "course {$cinsql}", $cinparams, 'id ASC', 'id, course');
        if (empty($quizzes)) {
            return $empty;
        }
        $quizids = array_map('intval', array_keys($quizzes));

        // Map quizid => cmid for context tracking.
        $quizcmmap = [];
        $quizmodid = (int)$DB->get_field('modules', 'id', ['name' => 'quiz']);
        if ($quizmodid > 0) {
            list($qinsql, $qinparams) = $DB->get_in_or_equal($quizids, SQL_PARAMS_NAMED, 'qmid');
            $cms = $DB->get_records_select(
                'course_modules',
                "module = :modid AND instance {$qinsql}",
                array_merge(['modid' => $quizmodid], $qinparams),
                'id ASC',
                'id, instance'
            );
            foreach ($cms as $cm) {
                $quizcmmap[(int)$cm->instance] = (int)$cm->id;
            }
        }

        // 1. Select quiz_attempts in cert quizzes matching date range OR question_attempts.timemodified in range OR roster users.
        $attemptids = [];
        foreach (array_chunk($quizids, self::SQL_CHUNK_SIZE) as $qchunk) {
            list($qinsql, $qinparams) = $DB->get_in_or_equal($qchunk, SQL_PARAMS_NAMED, 'qid');
            $sql = "SELECT id
                      FROM {quiz_attempts}
                     WHERE quiz {$qinsql}
                       AND ((timestart >= :f1 AND timestart <= :t1)
                            OR (timefinish >= :f2 AND timefinish <= :t2)
                            OR (timemodified >= :f3 AND timemodified <= :t3))";
            $params = array_merge($qinparams, [
                'f1' => $tsfrom, 't1' => $tsto,
                'f2' => $tsfrom, 't2' => $tsto,
                'f3' => $tsfrom, 't3' => $tsto,
            ]);
            foreach ($DB->get_fieldset_sql($sql, $params) as $aid) {
                $attemptids[(int)$aid] = true;
            }

            // Attempts whose question_attempts were manually graded/modified in range.
            $qasql = "SELECT DISTINCT qa_att.id
                        FROM {quiz_attempts} qa_att
                        JOIN {question_attempts} qa ON qa.questionusageid = qa_att.uniqueid
                       WHERE qa_att.quiz {$qinsql}
                         AND qa.timemodified >= :qaf AND qa.timemodified <= :qat";
            foreach ($DB->get_fieldset_sql($qasql, array_merge($qinparams, ['qaf' => $tsfrom, 'qat' => $tsto])) as $aid) {
                $attemptids[(int)$aid] = true;
            }

            // Compensation: all attempts in cert quizzes for examinees on selected sessions.
            if (!empty($rosteruserids)) {
                foreach (array_chunk($rosteruserids, self::SQL_CHUNK_SIZE) as $uchunk) {
                    list($uinsql, $uinparams) = $DB->get_in_or_equal($uchunk, SQL_PARAMS_NAMED, 'ruid');
                    $rsql = "SELECT id FROM {quiz_attempts} WHERE quiz {$qinsql} AND userid {$uinsql}";
                    foreach ($DB->get_fieldset_sql($rsql, array_merge($qinparams, $uinparams)) as $aid) {
                        $attemptids[(int)$aid] = true;
                    }
                }
            }
        }

        $quizattempts = self::fetch_rows_by_field_values('quiz_attempts', 'id', array_keys($attemptids));

        // 2. Select quiz_grades in cert quizzes matching date range OR for users in selected attempts/roster.
        $gradeuserids = [];
        foreach ($rosteruserids as $uid) {
            $gradeuserids[(int)$uid] = true;
        }
        foreach ($quizattempts as $att) {
            if (!empty($att['userid'])) {
                $gradeuserids[(int)$att['userid']] = true;
            }
        }

        $quizgradeids = [];
        foreach (array_chunk($quizids, self::SQL_CHUNK_SIZE) as $qchunk) {
            list($qinsql, $qinparams) = $DB->get_in_or_equal($qchunk, SQL_PARAMS_NAMED, 'qgid');
            $sql = "SELECT id FROM {quiz_grades}
                     WHERE quiz {$qinsql}
                       AND timemodified >= :f1 AND timemodified <= :t1";
            foreach ($DB->get_fieldset_sql($sql, array_merge($qinparams, ['f1' => $tsfrom, 't1' => $tsto])) as $gid) {
                $quizgradeids[(int)$gid] = true;
            }
            if (!empty($gradeuserids)) {
                foreach (array_chunk(array_keys($gradeuserids), self::SQL_CHUNK_SIZE) as $uchunk) {
                    list($uinsql, $uinparams) = $DB->get_in_or_equal($uchunk, SQL_PARAMS_NAMED, 'qguid');
                    $usql = "SELECT id FROM {quiz_grades} WHERE quiz {$qinsql} AND userid {$uinsql}";
                    foreach ($DB->get_fieldset_sql($usql, array_merge($qinparams, $uinparams)) as $gid) {
                        $quizgradeids[(int)$gid] = true;
                    }
                }
            }
        }
        $quizgrades = self::fetch_rows_by_field_values('quiz_grades', 'id', array_keys($quizgradeids));

        // 3. Pull full question engine closure for exported quiz_attempts.
        $usageids = [];
        $usagequizmap = [];
        foreach ($quizattempts as $att) {
            $uid = (int)$att['uniqueid'];
            if ($uid > 0) {
                $usageids[$uid] = true;
                $usagequizmap[$uid] = (int)$att['quiz'];
            }
        }

        $quages = self::fetch_rows_by_field_values('question_usages', 'id', array_keys($usageids));
        foreach ($quages as $idx => $qu) {
            $qid = isset($usagequizmap[(int)$qu['id']]) ? $usagequizmap[(int)$qu['id']] : 0;
            $quages[$idx]['quizid'] = $qid;
            $quages[$idx]['cmid'] = isset($quizcmmap[$qid]) ? $quizcmmap[$qid] : 0;
        }

        $qattempts = self::fetch_rows_by_field_values('question_attempts', 'questionusageid', array_keys($usageids));

        // Attach question natural-key fingerprints (stamp, version, qtype) to each question_attempt.
        $questionids = [];
        $qattemptids = [];
        $qattemptusagemap = [];
        foreach ($qattempts as $qa) {
            $qattemptids[] = (int)$qa['id'];
            $qattemptusagemap[(int)$qa['id']] = (int)$qa['questionusageid'];
            if (!empty($qa['questionid'])) {
                $questionids[(int)$qa['questionid']] = true;
            }
        }
        $questionmeta = [];
        if (!empty($questionids)) {
            foreach (array_chunk(array_keys($questionids), self::SQL_CHUNK_SIZE) as $chunk) {
                list($insql, $inparams) = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'quesid');
                $qrows = $DB->get_records_select(
                    'question',
                    "id {$insql}",
                    $inparams,
                    'id ASC',
                    'id, stamp, version, qtype, name'
                );
                foreach ($qrows as $qr) {
                    $questionmeta[(int)$qr->id] = $qr;
                }
            }
        }
        foreach ($qattempts as $idx => $qa) {
            $qid = (int)$qa['questionid'];
            if (isset($questionmeta[$qid])) {
                $qattempts[$idx]['question_stamp'] = (string)$questionmeta[$qid]->stamp;
                $qattempts[$idx]['question_version'] = (string)$questionmeta[$qid]->version;
                $qattempts[$idx]['question_qtype'] = (string)$questionmeta[$qid]->qtype;
            }
        }

        $qsteps = self::fetch_rows_by_field_values('question_attempt_steps', 'questionattemptid', $qattemptids);
        $stepids = [];
        $stepquizmap = [];
        foreach ($qsteps as $st) {
            $sid = (int)$st['id'];
            $stepids[] = $sid;
            $qaid = (int)$st['questionattemptid'];
            $usgid = isset($qattemptusagemap[$qaid]) ? $qattemptusagemap[$qaid] : 0;
            $stepquizmap[$sid] = isset($usagequizmap[$usgid]) ? $usagequizmap[$usgid] : 0;
        }

        $qstepdata = self::fetch_rows_by_field_values('question_attempt_step_data', 'attemptstepid', $stepids);

        // 4. Export Moodle File API response_* attachments for exported question_attempt_steps.
        $attachments = [];
        $attachmentfiles = [];
        if (!empty($stepids)) {
            $fs = get_file_storage();
            $likesql = $DB->sql_like('filearea', ':filearea');

            foreach (array_chunk($stepids, self::SQL_CHUNK_SIZE) as $schunk) {
                list($sinsql, $sinparams) = $DB->get_in_or_equal($schunk, SQL_PARAMS_NAMED, 'fstep');
                $sql = "SELECT id, contenthash, pathnamehash, contextid, component, filearea,
                               itemid, filepath, filename, userid, filesize, mimetype,
                               timecreated, timemodified
                          FROM {files}
                         WHERE component = :comp
                           AND {$likesql}
                           AND itemid {$sinsql}
                           AND filename <> :dot
                      ORDER BY id ASC";
                $params = array_merge($sinparams, [
                    'comp' => 'question',
                    'filearea' => 'response_%',
                    'dot' => '.',
                ]);
                $frows = $DB->get_records_sql($sql, $params);
                foreach ($frows as $f) {
                    $storedfile = $fs->get_file_by_id((int)$f->id);
                    if (!$storedfile || $storedfile->is_directory()) {
                        continue;
                    }
                    $contenthash = (string)$f->contenthash;
                    if (!preg_match('/^[0-9a-f]{40}$/', $contenthash)) {
                        continue;
                    }
                    $zipentry = 'attachments/' . $contenthash;
                    $diskpath = $attachdir . DIRECTORY_SEPARATOR . $contenthash;

                    if (!isset($attachmentfiles[$zipentry])) {
                        $content = $storedfile->get_content();
                        if (sha1($content) !== $contenthash) {
                            throw new \moodle_exception('mig_exp_err_file_hash', 'local_tm_certification');
                        }
                        if (@file_put_contents($diskpath, $content, LOCK_EX) === false) {
                            throw new \moodle_exception('mig_exp_err_archive_write', 'local_tm_certification');
                        }
                        $sha256 = hash('sha256', $content);
                        unset($content);
                        $attachmentfiles[$zipentry] = [
                            'disk_path' => $diskpath,
                            'sha256' => $sha256,
                        ];
                    }

                    $stepid = (int)$f->itemid;
                    $qid = isset($stepquizmap[$stepid]) ? $stepquizmap[$stepid] : 0;
                    $attachments[] = [
                        'id' => (int)$f->id,
                        'contenthash' => $contenthash,
                        'pathnamehash' => (string)$f->pathnamehash,
                        'contextid' => (int)$f->contextid,
                        'component' => (string)$f->component,
                        'filearea' => (string)$f->filearea,
                        'itemid' => $stepid,
                        'filepath' => (string)$f->filepath,
                        'filename' => (string)$f->filename,
                        'userid' => $f->userid !== null ? (int)$f->userid : null,
                        'filesize' => (int)$f->filesize,
                        'mimetype' => (string)$f->mimetype,
                        'timecreated' => (int)$f->timecreated,
                        'timemodified' => (int)$f->timemodified,
                        'sha256' => $attachmentfiles[$zipentry]['sha256'],
                        'zip_path' => $zipentry,
                        'quizid' => $qid,
                        'cmid' => isset($quizcmmap[$qid]) ? $quizcmmap[$qid] : 0,
                    ];
                }
            }
        }

        return [
            'quiz_attempts' => $quizattempts,
            'quiz_grades' => $quizgrades,
            'question_usages' => $quages,
            'question_attempts' => $qattempts,
            'question_attempt_steps' => $qsteps,
            'question_attempt_step_data' => $qstepdata,
            'attachments' => $attachments,
            'attachment_files' => $attachmentfiles,
        ];
    }

    /**
     * Collect grade_items, grade_grades, attendance_sessions/log, and customcert_issues
     * strictly inside mapped certification courses, with NULL-timemodified & active-user compensation.
     *
     * @param int[] $certcourseids
     * @param int   $tsfrom
     * @param int   $tsto
     * @param int[] $selecteduserids
     * @param int[] $linkedattsessids
     * @return array
     */
    protected static function collect_grades_attendance_certs(
        array $certcourseids,
        int $tsfrom,
        int $tsto,
        array $selecteduserids,
        array $linkedattsessids
    ): array {
        global $DB;

        $result = [
            'grade_items' => [],
            'grade_grades' => [],
            'attendance_sessions' => [],
            'attendance_log' => [],
            'customcert_issues' => [],
        ];

        if (empty($certcourseids)) {
            return $result;
        }

        $dbman = $DB->get_manager();

        // 1. Grade items & grade_grades (ONLY cert courses).
        list($cinsql, $cinparams) = $DB->get_in_or_equal($certcourseids, SQL_PARAMS_NAMED, 'gcid');
        $gitems = $DB->get_records_select('grade_items', "courseid {$cinsql}", $cinparams, 'id ASC');
        $gitemids = [];
        foreach ($gitems as $gi) {
            $gitemids[] = (int)$gi->id;
            $result['grade_items'][] = (array)$gi;
        }

        if (!empty($gitemids)) {
            $gradeids = [];
            foreach (array_chunk($gitemids, self::SQL_CHUNK_SIZE) as $ichunk) {
                list($iinsql, $iinparams) = $DB->get_in_or_equal($ichunk, SQL_PARAMS_NAMED, 'giid');
                $sql = "SELECT id
                          FROM {grade_grades}
                         WHERE itemid {$iinsql}
                           AND COALESCE(timemodified, timecreated, overridden) >= :f1
                           AND COALESCE(timemodified, timecreated, overridden) <= :t1";
                foreach ($DB->get_fieldset_sql($sql, array_merge($iinparams, ['f1' => $tsfrom, 't1' => $tsto])) as $gid) {
                    $gradeids[(int)$gid] = true;
                }

                // Compensation: include all grade_grades in cert courses for selected users (even when timemodified IS NULL).
                if (!empty($selecteduserids)) {
                    foreach (array_chunk($selecteduserids, self::SQL_CHUNK_SIZE) as $uchunk) {
                        list($uinsql, $uinparams) = $DB->get_in_or_equal($uchunk, SQL_PARAMS_NAMED, 'guid');
                        $csql = "SELECT id FROM {grade_grades} WHERE itemid {$iinsql} AND userid {$uinsql}";
                        foreach ($DB->get_fieldset_sql($csql, array_merge($iinparams, $uinparams)) as $gid) {
                            $gradeids[(int)$gid] = true;
                        }
                    }
                }
            }
            $result['grade_grades'] = self::fetch_rows_by_field_values('grade_grades', 'id', array_keys($gradeids));
        }

        // 2. Attendance (ONLY if mod_attendance tables exist AND ONLY cert courses).
        if ($dbman->table_exists('attendance')
            && $dbman->table_exists('attendance_sessions')
            && $dbman->table_exists('attendance_statuses')
            && $dbman->table_exists('attendance_log')) {
            list($acinsql, $acinparams) = $DB->get_in_or_equal($certcourseids, SQL_PARAMS_NAMED, 'acid');
            $attids = $DB->get_fieldset_select('attendance', 'id', "course {$acinsql}", $acinparams);
            $attids = array_map('intval', $attids);

            if (!empty($attids)) {
                $attsessids = [];
                foreach (array_chunk($attids, self::SQL_CHUNK_SIZE) as $achunk) {
                    list($ainsql, $ainparams) = $DB->get_in_or_equal($achunk, SQL_PARAMS_NAMED, 'attid');
                    $sql = "SELECT id FROM {attendance_sessions}
                             WHERE attendanceid {$ainsql}
                               AND ((sessdate >= :f1 AND sessdate <= :t1)
                                    OR (timemodified >= :f2 AND timemodified <= :t2))";
                    $params = array_merge($ainparams, [
                        'f1' => $tsfrom, 't1' => $tsto,
                        'f2' => $tsfrom, 't2' => $tsto,
                    ]);
                    foreach ($DB->get_fieldset_sql($sql, $params) as $asid) {
                        $attsessids[(int)$asid] = true;
                    }

                    // Attendance sessions pulled in by attendance_log.timetaken in range.
                    $lsql = "SELECT DISTINCT l.sessionid
                               FROM {attendance_log} l
                               JOIN {attendance_sessions} s ON s.id = l.sessionid
                              WHERE s.attendanceid {$ainsql}
                                AND l.timetaken >= :lf1 AND l.timetaken <= :lt1";
                    foreach ($DB->get_fieldset_sql($lsql, array_merge($ainparams, ['lf1' => $tsfrom, 'lt1' => $tsto])) as $asid) {
                        $attsessids[(int)$asid] = true;
                    }

                    // Linked attendance sessions from local_tm_cert_sessions.attendancesessid (strictly verified inside cert courses).
                    if (!empty($linkedattsessids)) {
                        foreach (array_chunk($linkedattsessids, self::SQL_CHUNK_SIZE) as $lchunk) {
                            list($linsql, $linparams) = $DB->get_in_or_equal($lchunk, SQL_PARAMS_NAMED, 'lasid');
                            $linksql = "SELECT id FROM {attendance_sessions}
                                         WHERE attendanceid {$ainsql} AND id {$linsql}";
                            foreach ($DB->get_fieldset_sql($linksql, array_merge($ainparams, $linparams)) as $asid) {
                                $attsessids[(int)$asid] = true;
                            }
                        }
                    }
                }

                $result['attendance_sessions'] = self::fetch_rows_by_field_values(
                    'attendance_sessions',
                    'id',
                    array_keys($attsessids)
                );
                $attlogs = self::fetch_rows_by_field_values(
                    'attendance_log',
                    'sessionid',
                    array_keys($attsessids)
                );

                // Attach status_acronym to each attendance_log for cross-site status mapping.
                $statusacronyms = [];
                foreach (array_chunk($attids, self::SQL_CHUNK_SIZE) as $achunk) {
                    list($ainsql, $ainparams) = $DB->get_in_or_equal($achunk, SQL_PARAMS_NAMED, 'astid');
                    $strows = $DB->get_records_select(
                        'attendance_statuses',
                        "attendanceid {$ainsql}",
                        $ainparams,
                        'id ASC',
                        'id, acronym'
                    );
                    foreach ($strows as $sr) {
                        $statusacronyms[(int)$sr->id] = (string)$sr->acronym;
                    }
                }
                foreach ($attlogs as $idx => $log) {
                    $stid = isset($log['statusid']) ? (int)$log['statusid'] : 0;
                    $attlogs[$idx]['status_acronym'] = isset($statusacronyms[$stid]) ? $statusacronyms[$stid] : '';
                }
                $result['attendance_log'] = $attlogs;
            }
        }

        // 3. Customcert issues (ONLY if mod_customcert tables exist AND ONLY cert courses).
        if ($dbman->table_exists('customcert') && $dbman->table_exists('customcert_issues')) {
            list($ccinsql, $ccinparams) = $DB->get_in_or_equal($certcourseids, SQL_PARAMS_NAMED, 'ccid');
            $certids = $DB->get_fieldset_select('customcert', 'id', "course {$ccinsql}", $ccinparams);
            $certids = array_map('intval', $certids);

            if (!empty($certids)) {
                $issueids = [];
                foreach (array_chunk($certids, self::SQL_CHUNK_SIZE) as $cchunk) {
                    list($kinsql, $kinparams) = $DB->get_in_or_equal($cchunk, SQL_PARAMS_NAMED, 'crtid');
                    $sql = "SELECT id FROM {customcert_issues}
                             WHERE customcertid {$kinsql}
                               AND timecreated >= :f1 AND timecreated <= :t1";
                    foreach ($DB->get_fieldset_sql($sql, array_merge($kinparams, ['f1' => $tsfrom, 't1' => $tsto])) as $iid) {
                        $issueids[(int)$iid] = true;
                    }

                    // Compensation: include customcert_issues for all selected users in cert courses.
                    if (!empty($selecteduserids)) {
                        foreach (array_chunk($selecteduserids, self::SQL_CHUNK_SIZE) as $uchunk) {
                            list($uinsql, $uinparams) = $DB->get_in_or_equal($uchunk, SQL_PARAMS_NAMED, 'ccuid');
                            $csql = "SELECT id FROM {customcert_issues}
                                      WHERE customcertid {$kinsql} AND userid {$uinsql}";
                            foreach ($DB->get_fieldset_sql($csql, array_merge($kinparams, $uinparams)) as $iid) {
                                $issueids[(int)$iid] = true;
                            }
                        }
                    }
                }
                $result['customcert_issues'] = self::fetch_rows_by_field_values(
                    'customcert_issues',
                    'id',
                    array_keys($issueids)
                );
            }
        }

        return $result;
    }

    /**
     * Collect full user dependency closure: basic profile + password hash + auth (never plaintext),
     * local_tm_cert_candidates, local_tm_cert_pwbackup, system cert role_assignments,
     * and cert-course user_enrolments.
     *
     * @param int[] $userids
     * @param int[] $certroleids
     * @param int[] $certcourseids
     * @return array
     */
    protected static function collect_users_closure(array $userids, array $certroleids, array $certcourseids): array {
        global $DB;

        $out = [
            'users' => [],
            'candidates' => [],
            'pwbackup' => [],
            'role_assignments' => [],
            'user_enrolments' => [],
        ];

        if (empty($userids)) {
            return $out;
        }

        // 1. User profiles (basic profile + password hash + auth).
        $fields = 'id, username, auth, password, confirmed, deleted, suspended, mnethostid, '
            . 'idnumber, firstname, lastname, email, institution, department, phone1, phone2, '
            . 'city, country, lang, timezone, timecreated, timemodified';
        foreach (array_chunk($userids, self::SQL_CHUNK_SIZE) as $uchunk) {
            list($insql, $inparams) = $DB->get_in_or_equal($uchunk, SQL_PARAMS_NAMED, 'uid');
            $rows = $DB->get_records_select('user', "id {$insql}", $inparams, 'id ASC', $fields);
            foreach ($rows as $u) {
                $out['users'][] = [
                    'id' => (int)$u->id,
                    'username' => (string)$u->username,
                    'auth' => (string)$u->auth,
                    'password' => (string)$u->password,
                    'confirmed' => (int)$u->confirmed,
                    'deleted' => (int)$u->deleted,
                    'suspended' => (int)$u->suspended,
                    'mnethostid' => (int)$u->mnethostid,
                    'idnumber' => (string)$u->idnumber,
                    'firstname' => (string)$u->firstname,
                    'lastname' => (string)$u->lastname,
                    'email' => (string)$u->email,
                    'institution' => (string)$u->institution,
                    'department' => (string)$u->department,
                    'phone1' => (string)$u->phone1,
                    'phone2' => (string)$u->phone2,
                    'city' => (string)$u->city,
                    'country' => (string)$u->country,
                    'lang' => (string)$u->lang,
                    'timezone' => (string)$u->timezone,
                    'timecreated' => (int)$u->timecreated,
                    'timemodified' => (int)$u->timemodified,
                ];
            }
        }

        // 2. Lifelong candidate IDs & password backup hashes.
        $out['candidates'] = self::fetch_rows_by_field_values('local_tm_cert_candidates', 'userid', $userids);
        $out['pwbackup'] = self::fetch_rows_by_field_values('local_tm_cert_pwbackup', 'userid', $userids);

        // 3. System-level certification role assignments (with role.shortname).
        if (!empty($certroleids)) {
            $sysctxid = (int)\context_system::instance()->id;
            list($rinsql, $rinparams) = $DB->get_in_or_equal($certroleids, SQL_PARAMS_NAMED, 'crid');
            foreach (array_chunk($userids, self::SQL_CHUNK_SIZE) as $uchunk) {
                list($uinsql, $uinparams) = $DB->get_in_or_equal($uchunk, SQL_PARAMS_NAMED, 'rauid');
                $sql = "SELECT ra.id, ra.roleid, r.shortname AS role_shortname,
                               ra.contextid, ra.userid, ra.timemodified, ra.modifierid,
                               ra.component, ra.itemid
                          FROM {role_assignments} ra
                          JOIN {role} r ON r.id = ra.roleid
                         WHERE ra.contextid = :ctxid
                           AND ra.roleid {$rinsql}
                           AND ra.userid {$uinsql}
                      ORDER BY ra.id ASC";
                $params = array_merge(['ctxid' => $sysctxid], $rinparams, $uinparams);
                foreach ($DB->get_records_sql($sql, $params) as $ra) {
                    $out['role_assignments'][] = [
                        'id' => (int)$ra->id,
                        'roleid' => (int)$ra->roleid,
                        'role_shortname' => (string)$ra->role_shortname,
                        'contextid' => (int)$ra->contextid,
                        'contextlevel' => CONTEXT_SYSTEM,
                        'userid' => (int)$ra->userid,
                        'timemodified' => (int)$ra->timemodified,
                        'modifierid' => (int)$ra->modifierid,
                        'component' => (string)$ra->component,
                        'itemid' => (int)$ra->itemid,
                    ];
                }
            }
        }

        // 4. Certification-course user_enrolments ONLY (with course.shortname and enrol.enrol).
        if (!empty($certcourseids)) {
            list($cinsql, $cinparams) = $DB->get_in_or_equal($certcourseids, SQL_PARAMS_NAMED, 'uecid');
            foreach (array_chunk($userids, self::SQL_CHUNK_SIZE) as $uchunk) {
                list($uinsql, $uinparams) = $DB->get_in_or_equal($uchunk, SQL_PARAMS_NAMED, 'ueuid');
                $sql = "SELECT ue.id, ue.enrolid, e.enrol AS enrol_method,
                               e.courseid, c.shortname AS course_shortname,
                               ue.userid, ue.status, ue.timestart, ue.timeend,
                               ue.timecreated, ue.timemodified
                          FROM {user_enrolments} ue
                          JOIN {enrol} e ON e.id = ue.enrolid
                          JOIN {course} c ON c.id = e.courseid
                         WHERE e.courseid {$cinsql}
                           AND ue.userid {$uinsql}
                      ORDER BY ue.id ASC";
                $params = array_merge($cinparams, $uinparams);
                foreach ($DB->get_records_sql($sql, $params) as $ue) {
                    $out['user_enrolments'][] = [
                        'id' => (int)$ue->id,
                        'enrolid' => (int)$ue->enrolid,
                        'enrol_method' => (string)$ue->enrol_method,
                        'courseid' => (int)$ue->courseid,
                        'course_shortname' => (string)$ue->course_shortname,
                        'userid' => (int)$ue->userid,
                        'status' => (int)$ue->status,
                        'timestart' => (int)$ue->timestart,
                        'timeend' => (int)$ue->timeend,
                        'timecreated' => (int)$ue->timecreated,
                        'timemodified' => (int)$ue->timemodified,
                    ];
                }
            }
        }

        return $out;
    }

    /**
     * Build data/site_context.json with complete cross-site natural-key fingerprints
     * for cert courses, roles, course_modules, quizzes (+ slots/questions/answers),
     * attendance (+ statuses), customcert (+ template_name), and grade_items.
     *
     * @param array $certcourses courseid => course info
     * @param int[] $certroleids
     * @param array $gradeitems
     * @return array
     */
    protected static function build_site_context(array $certcourses, array $certroleids, array $gradeitems): array {
        global $DB;

        $dbman = $DB->get_manager();
        $certcourseids = array_keys($certcourses);

        // 1. Roles fingerprint.
        $roles = [];
        if (!empty($certroleids)) {
            list($rinsql, $rinparams) = $DB->get_in_or_equal($certroleids, SQL_PARAMS_NAMED, 'srid');
            $rrows = $DB->get_records_select('role', "id {$rinsql}", $rinparams, 'id ASC', 'id, shortname, name, archetype');
            foreach ($rrows as $r) {
                $roles[] = [
                    'id' => (int)$r->id,
                    'shortname' => (string)$r->shortname,
                    'name' => (string)$r->name,
                    'archetype' => (string)$r->archetype,
                ];
            }
        }

        // 2. Course modules fingerprint (strictly inside cert courses).
        $coursemodules = [];
        $quizcmmap = [];
        $attcmmap = [];
        $certcmmap = [];

        if (!empty($certcourseids)) {
            list($cinsql, $cinparams) = $DB->get_in_or_equal($certcourseids, SQL_PARAMS_NAMED, 'cmcid');
            $sql = "SELECT cm.id AS cmid, cm.course, cm.module, m.name AS modname,
                           cm.instance, cm.idnumber, cm.section, cm.visible
                      FROM {course_modules} cm
                      JOIN {modules} m ON m.id = cm.module
                     WHERE cm.course {$cinsql}
                       AND cm.deletioninprogress = 0
                  ORDER BY cm.id ASC";
            $cmrows = $DB->get_records_sql($sql, $cinparams);

            // Group instance IDs by module name to resolve activity names in batch.
            $modinstances = [];
            foreach ($cmrows as $cm) {
                $modname = (string)$cm->modname;
                if (!isset($modinstances[$modname])) {
                    $modinstances[$modname] = [];
                }
                $modinstances[$modname][(int)$cm->instance] = true;
                if ($modname === 'quiz') {
                    $quizcmmap[(int)$cm->instance] = (int)$cm->cmid;
                } else if ($modname === 'attendance') {
                    $attcmmap[(int)$cm->instance] = (int)$cm->cmid;
                } else if ($modname === 'customcert') {
                    $certcmmap[(int)$cm->instance] = (int)$cm->cmid;
                }
            }

            $instancenames = [];
            foreach ($modinstances as $modname => $idmap) {
                if (!$dbman->table_exists($modname)) {
                    continue;
                }
                $ids = array_keys($idmap);
                foreach (array_chunk($ids, self::SQL_CHUNK_SIZE) as $ichunk) {
                    list($iinsql, $iinparams) = $DB->get_in_or_equal($ichunk, SQL_PARAMS_NAMED, 'minst');
                    try {
                        $mrows = $DB->get_records_select($modname, "id {$iinsql}", $iinparams, '', 'id, name');
                        foreach ($mrows as $mr) {
                            $instancenames[$modname . ':' . (int)$mr->id] = (string)$mr->name;
                        }
                    } catch (\Throwable $e) {
                        // Some exotic module table may not have a 'name' column; ignore safely.
                    }
                }
            }

            foreach ($cmrows as $cm) {
                $cid = (int)$cm->course;
                $modname = (string)$cm->modname;
                $inst = (int)$cm->instance;
                $namekey = $modname . ':' . $inst;
                $coursemodules[] = [
                    'cmid' => (int)$cm->cmid,
                    'courseid' => $cid,
                    'course_shortname' => isset($certcourses[$cid]) ? $certcourses[$cid]['shortname'] : '',
                    'module' => $modname,
                    'instance' => $inst,
                    'idnumber' => (string)$cm->idnumber,
                    'name' => isset($instancenames[$namekey]) ? $instancenames[$namekey] : '',
                    'section' => (int)$cm->section,
                    'visible' => (int)$cm->visible,
                ];
            }
        }

        // 3. Quizzes fingerprint (with slots, question stamp/version/qtype/name, and answers order/text hashes).
        $quizzesout = [];
        if (!empty($certcourseids)) {
            list($cinsql, $cinparams) = $DB->get_in_or_equal($certcourseids, SQL_PARAMS_NAMED, 'qzscid');
            $qrows = $DB->get_records_select(
                'quiz',
                "course {$cinsql}",
                $cinparams,
                'id ASC',
                'id, course, name, grade, sumgrades, grademethod, attempts'
            );
            $quizids = array_map('intval', array_keys($qrows));

            $slotsbyquiz = [];
            $slotquestionids = [];
            if (!empty($quizids)) {
                foreach (array_chunk($quizids, self::SQL_CHUNK_SIZE) as $qchunk) {
                    list($qinsql, $qinparams) = $DB->get_in_or_equal($qchunk, SQL_PARAMS_NAMED, 'slqid');
                    $sql = "SELECT qs.id, qs.quizid, qs.slot, qs.page, qs.questionid, qs.maxmark,
                                   q.stamp, q.version, q.qtype, q.name AS questionname
                              FROM {quiz_slots} qs
                         LEFT JOIN {question} q ON q.id = qs.questionid
                             WHERE qs.quizid {$qinsql}
                          ORDER BY qs.quizid ASC, qs.slot ASC";
                    foreach ($DB->get_records_sql($sql, $qinparams) as $sl) {
                        $qid = (int)$sl->quizid;
                        if (!isset($slotsbyquiz[$qid])) {
                            $slotsbyquiz[$qid] = [];
                        }
                        $slotsbyquiz[$qid][] = $sl;
                        if (!empty($sl->questionid)) {
                            $slotquestionids[(int)$sl->questionid] = true;
                        }
                    }
                }
            }

            $answersbyq = [];
            if (!empty($slotquestionids)) {
                foreach (array_chunk(array_keys($slotquestionids), self::SQL_CHUNK_SIZE) as $achunk) {
                    list($ainsql, $ainparams) = $DB->get_in_or_equal($achunk, SQL_PARAMS_NAMED, 'ansqid');
                    $arows = $DB->get_records_select(
                        'question_answers',
                        "question {$ainsql}",
                        $ainparams,
                        'question ASC, id ASC',
                        'id, question, answer, fraction'
                    );
                    foreach ($arows as $ar) {
                        $qkey = (int)$ar->question;
                        if (!isset($answersbyq[$qkey])) {
                            $answersbyq[$qkey] = [];
                        }
                        $answersbyq[$qkey][] = [
                            'id' => (int)$ar->id,
                            'fraction' => (string)$ar->fraction,
                            'answer_sha256' => hash('sha256', trim((string)$ar->answer)),
                        ];
                    }
                }
            }

            foreach ($qrows as $q) {
                $qid = (int)$q->id;
                $cid = (int)$q->course;
                $slotlist = [];
                if (isset($slotsbyquiz[$qid])) {
                    foreach ($slotsbyquiz[$qid] as $sl) {
                        $quesid = (int)$sl->questionid;
                        $slotlist[] = [
                            'slot' => (int)$sl->slot,
                            'page' => (int)$sl->page,
                            'questionid' => $quesid,
                            'maxmark' => (string)$sl->maxmark,
                            'stamp' => (string)$sl->stamp,
                            'version' => (string)$sl->version,
                            'qtype' => (string)$sl->qtype,
                            'name' => (string)$sl->questionname,
                            'answers' => isset($answersbyq[$quesid]) ? $answersbyq[$quesid] : [],
                        ];
                    }
                }
                $quizzesout[] = [
                    'id' => $qid,
                    'cmid' => isset($quizcmmap[$qid]) ? $quizcmmap[$qid] : 0,
                    'courseid' => $cid,
                    'course_shortname' => isset($certcourses[$cid]) ? $certcourses[$cid]['shortname'] : '',
                    'name' => (string)$q->name,
                    'grade' => (string)$q->grade,
                    'sumgrades' => (string)$q->sumgrades,
                    'grademethod' => (int)$q->grademethod,
                    'attempts' => (int)$q->attempts,
                    'slots' => $slotlist,
                ];
            }
        }

        // 4. Attendance fingerprint (with statuses).
        $attendanceout = [];
        if (!empty($certcourseids) && $dbman->table_exists('attendance') && $dbman->table_exists('attendance_statuses')) {
            list($cinsql, $cinparams) = $DB->get_in_or_equal($certcourseids, SQL_PARAMS_NAMED, 'atscid');
            $arows = $DB->get_records_select('attendance', "course {$cinsql}", $cinparams, 'id ASC', 'id, course, name, grade');
            $attids = array_map('intval', array_keys($arows));
            $statusesbyatt = [];
            if (!empty($attids)) {
                foreach (array_chunk($attids, self::SQL_CHUNK_SIZE) as $achunk) {
                    list($ainsql, $ainparams) = $DB->get_in_or_equal($achunk, SQL_PARAMS_NAMED, 'staid');
                    $strows = $DB->get_records_select(
                        'attendance_statuses',
                        "attendanceid {$ainsql}",
                        $ainparams,
                        'attendanceid ASC, id ASC',
                        'id, attendanceid, setnumber, acronym, description, grade, deleted, visible'
                    );
                    foreach ($strows as $sr) {
                        $aid = (int)$sr->attendanceid;
                        if (!isset($statusesbyatt[$aid])) {
                            $statusesbyatt[$aid] = [];
                        }
                        $statusesbyatt[$aid][] = [
                            'id' => (int)$sr->id,
                            'setnumber' => (int)$sr->setnumber,
                            'acronym' => (string)$sr->acronym,
                            'description' => (string)$sr->description,
                            'grade' => (string)$sr->grade,
                            'deleted' => (int)$sr->deleted,
                            'visible' => (int)$sr->visible,
                        ];
                    }
                }
            }
            foreach ($arows as $a) {
                $aid = (int)$a->id;
                $cid = (int)$a->course;
                $attendanceout[] = [
                    'id' => $aid,
                    'cmid' => isset($attcmmap[$aid]) ? $attcmmap[$aid] : 0,
                    'courseid' => $cid,
                    'course_shortname' => isset($certcourses[$cid]) ? $certcourses[$cid]['shortname'] : '',
                    'name' => (string)$a->name,
                    'grade' => (string)$a->grade,
                    'statuses' => isset($statusesbyatt[$aid]) ? $statusesbyatt[$aid] : [],
                ];
            }
        }

        // 5. Customcert fingerprint (with template_name).
        $customcertout = [];
        if (!empty($certcourseids) && $dbman->table_exists('customcert')) {
            $hastemplates = $dbman->table_exists('customcert_templates');
            list($cinsql, $cinparams) = $DB->get_in_or_equal($certcourseids, SQL_PARAMS_NAMED, 'ccscid');
            if ($hastemplates) {
                $sql = "SELECT cc.id, cc.course, cc.name, cc.templateid, t.name AS template_name
                          FROM {customcert} cc
                     LEFT JOIN {customcert_templates} t ON t.id = cc.templateid
                         WHERE cc.course {$cinsql}
                      ORDER BY cc.id ASC";
                $ccrows = $DB->get_records_sql($sql, $cinparams);
            } else {
                $ccrows = $DB->get_records_select('customcert', "course {$cinsql}", $cinparams, 'id ASC', 'id, course, name, templateid');
            }
            foreach ($ccrows as $cc) {
                $ccid = (int)$cc->id;
                $cid = (int)$cc->course;
                $customcertout[] = [
                    'id' => $ccid,
                    'cmid' => isset($certcmmap[$ccid]) ? $certcmmap[$ccid] : 0,
                    'courseid' => $cid,
                    'course_shortname' => isset($certcourses[$cid]) ? $certcourses[$cid]['shortname'] : '',
                    'name' => (string)$cc->name,
                    'templateid' => isset($cc->templateid) ? (int)$cc->templateid : 0,
                    'template_name' => isset($cc->template_name) ? (string)$cc->template_name : '',
                ];
            }
        }

        // 6. Grade items fingerprint (enrich with course_shortname).
        $gradeitemsout = [];
        foreach ($gradeitems as $gi) {
            $cid = isset($gi['courseid']) ? (int)$gi['courseid'] : 0;
            $gradeitemsout[] = [
                'id' => (int)$gi['id'],
                'courseid' => $cid,
                'course_shortname' => isset($certcourses[$cid]) ? $certcourses[$cid]['shortname'] : '',
                'itemtype' => (string)$gi['itemtype'],
                'itemmodule' => isset($gi['itemmodule']) ? (string)$gi['itemmodule'] : '',
                'iteminstance' => isset($gi['iteminstance']) ? (int)$gi['iteminstance'] : 0,
                'itemnumber' => isset($gi['itemnumber']) ? (int)$gi['itemnumber'] : 0,
                'itemname' => isset($gi['itemname']) ? (string)$gi['itemname'] : '',
                'idnumber' => isset($gi['idnumber']) ? (string)$gi['idnumber'] : '',
                'gradetype' => isset($gi['gradetype']) ? (int)$gi['gradetype'] : 0,
                'grademax' => isset($gi['grademax']) ? (string)$gi['grademax'] : '',
                'grademin' => isset($gi['grademin']) ? (string)$gi['grademin'] : '',
                'gradepass' => isset($gi['gradepass']) ? (string)$gi['gradepass'] : '',
            ];
        }

        return [
            'courses' => array_values($certcourses),
            'roles' => $roles,
            'course_modules' => $coursemodules,
            'quizzes' => $quizzesout,
            'attendance' => $attendanceout,
            'customcert' => $customcertout,
            'grade_items' => $gradeitemsout,
        ];
    }

    /**
     * Fetch rows from a table matching a list of integer values on $field, chunked for SQL safety.
     *
     * @param string $table
     * @param string $field
     * @param int[]  $values
     * @return array
     */
    protected static function fetch_rows_by_field_values(string $table, string $field, array $values): array {
        global $DB;

        $clean = [];
        foreach ($values as $v) {
            $iv = (int)$v;
            if ($iv > 0) {
                $clean[$iv] = true;
            }
        }
        if (empty($clean)) {
            return [];
        }

        $ids = array_keys($clean);
        sort($ids, SORT_NUMERIC);
        $byid = [];

        foreach (array_chunk($ids, self::SQL_CHUNK_SIZE) as $chunk) {
            list($insql, $inparams) = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'fv');
            $rows = $DB->get_records_select($table, "{$field} {$insql}", $inparams, 'id ASC');
            foreach ($rows as $row) {
                $byid[(int)$row->id] = (array)$row;
            }
        }

        ksort($byid, SORT_NUMERIC);
        return array_values($byid);
    }

    /**
     * Collect positive integer user IDs from specified columns of an array of associative rows.
     *
     * @param array    $target   Reference map userid => true
     * @param array    $rows
     * @param string[] $columns
     * @return void
     */
    protected static function collect_userids_from_rows(array &$target, array $rows, array $columns): void {
        foreach ($rows as $row) {
            foreach ($columns as $col) {
                if (isset($row[$col])) {
                    $uid = (int)$row[$col];
                    if ($uid > 0) {
                        $target[$uid] = true;
                    }
                }
            }
        }
    }

    /**
     * Read plugin version metadata from version.php.
     *
     * @return array{release:string,version:int}
     */
    protected static function get_plugin_version_info(): array {
        $plugin = new \stdClass();
        include(__DIR__ . '/../../version.php');
        return [
            'release' => isset($plugin->release) ? (string)$plugin->release : '',
            'version' => isset($plugin->version) ? (int)$plugin->version : 0,
        ];
    }

    /**
     * Record a failed export attempt in local_tm_cert_mig_exp with sanitized error message.
     * Never writes passwords or email addresses into errorlog.
     *
     * @param string $packageid
     * @param int    $actorid
     * @param int    $tsfrom
     * @param int    $tsto
     * @param int    $exporttime
     * @param string $rawmessage
     * @return void
     */
    protected static function record_failed_export(
        string $packageid,
        int $actorid,
        int $tsfrom,
        int $tsto,
        int $exporttime,
        string $rawmessage
    ): void {
        global $DB;

        try {
            // Strip any email-like strings or long hash-like tokens before logging.
            $sanitized = preg_replace('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', '[redacted-email]', $rawmessage);
            $sanitized = preg_replace('/\$[0-9a-zA-Z]+\$[0-9a-zA-Z.\/$]{20,}/', '[redacted-hash]', (string)$sanitized);
            if (strlen($sanitized) > 1000) {
                $sanitized = substr($sanitized, 0, 1000);
            }

            $rec = new \stdClass();
            $rec->packageid = $packageid;
            $rec->actorid = $actorid;
            $rec->datefrom = $tsfrom;
            $rec->dateto = $tsto;
            $rec->timecreated = $exporttime;
            $rec->status = 'failed';
            $rec->archivepath = null;
            $rec->zipsize = 0;
            $rec->zipsha256 = null;
            $rec->countsjson = null;
            $rec->errorlog = $sanitized;
            $DB->insert_record('local_tm_cert_mig_exp', $rec);
        } catch (\Throwable $ignored) {
            // Do not mask the original exception if history logging fails.
        }
    }
}
