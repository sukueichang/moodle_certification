<?php
/**
 * Orphan record inspection and safe cleanup manager for deleted/missing users.
 *
 * Strictly enforces:
 * - Read-only classification across Moodle core, mod_quiz, gradebook, assign,
 *   attendance, customcert, and local_tm_cert_* tables.
 * - Never deletes Category C (protected history) candidate IDs, quizzes, grades,
 *   or certificates.
 * - Uses Moodle 3.10.4 native quiz_delete_attempt() for Category B in-progress
 *   quiz cleanup (never raw SQL DELETE on quiz/question/file tables).
 * - Never exposes plaintext national ID, password, or password hash in summaries,
 *   UI payloads, or audit logs.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/national_id_helper.php');
require_once(__DIR__ . '/national_id_manager.php');

class orphan_cleanup_manager {

    /** Account state constants. */
    public const STATE_DELETED_USER = 'deleted_user';
    public const STATE_MISSING_USER = 'missing_user';
    public const STATE_ACTIVE_USER = 'active_user';

    /** Orphan classification category constants. */
    public const CAT_A_CLEAN = 'A_CLEAN_NO_HISTORY';
    public const CAT_B_INPROGRESS_ONLY = 'B_INPROGRESS_QUIZ_ONLY';
    public const CAT_C_PROTECTED = 'C_PROTECTED_HISTORY';

    /**
     * Read site-level grade history configuration to verify whether grade_grades_history
     * can be trusted to prove no past graded records were ever purged.
     *
     * @return array
     */
    public static function get_site_history_config(): array {
        global $CFG;

        $disable = !empty($CFG->disablegradehistory);
        $lifetime = isset($CFG->gradehistorylifetime) ? (int)$CFG->gradehistorylifetime : 0;

        return [
            'disablegradehistory' => $disable,
            'gradehistorylifetime' => $lifetime,
            'history_trustworthy' => (!$disable && $lifetime === 0),
        ];
    }

    /**
     * Pure read-only comprehensive inspection of a single userid.
     *
     * @param int  $userid
     * @param bool $allowactive Whether to allow inspecting active users without flagging active-user block.
     * @return array
     */
    public static function inspect_user(int $userid, bool $allowactive = false): array {
        global $DB;

        $userid = (int)$userid;
        $dbman = $DB->get_manager();
        $histcfg = self::get_site_history_config();

        // 1. Account state in {user}.
        $user = null;
        if ($userid > 0) {
            $user = $DB->get_record(
                'user',
                ['id' => $userid],
                'id, username, firstname, lastname, deleted, suspended, timecreated, timemodified'
            );
        }

        if (!$user) {
            $accountstate = self::STATE_MISSING_USER;
            $usersummary = [
                'id' => $userid,
                'username' => '',
                'fullname' => '',
                'deleted' => null,
                'timemodified' => 0,
            ];
        } else if ((int)$user->deleted === 1) {
            $accountstate = self::STATE_DELETED_USER;
            $usersummary = [
                'id' => (int)$user->id,
                'username' => (string)$user->username,
                'fullname' => trim((string)$user->firstname . ' ' . (string)$user->lastname),
                'deleted' => 1,
                'timemodified' => (int)$user->timemodified,
            ];
        } else {
            $accountstate = self::STATE_ACTIVE_USER;
            $usersummary = [
                'id' => (int)$user->id,
                'username' => (string)$user->username,
                'fullname' => trim((string)$user->firstname . ' ' . (string)$user->lastname),
                'deleted' => 0,
                'timemodified' => (int)$user->timemodified,
            ];
        }

        // 2. Orphan plugin records (never return plaintext NID or password hash).
        $candrecid = 0;
        $candidateid = '';
        if ($userid > 0 && $dbman->table_exists('local_tm_cert_candidates')) {
            $cand = $DB->get_record('local_tm_cert_candidates', ['userid' => $userid], 'id, candidateid');
            if ($cand) {
                $candrecid = (int)$cand->id;
                $candidateid = (string)$cand->candidateid;
            }
        }

        $niduniqcount = 0;
        $niduniqmasked = '';
        if ($userid > 0 && $dbman->table_exists('local_tm_cert_niduniq')) {
            $nidrows = $DB->get_records('local_tm_cert_niduniq', ['userid' => $userid], 'id ASC', 'id, nationalid');
            $niduniqcount = count($nidrows);
            if ($niduniqcount > 0) {
                $maskedparts = [];
                foreach ($nidrows as $nrow) {
                    $maskedparts[] = national_id_helper::mask((string)$nrow->nationalid);
                }
                $niduniqmasked = implode(', ', $maskedparts);
            }
        }

        $pwbackupcount = 0;
        if ($userid > 0 && $dbman->table_exists('local_tm_cert_pwbackup')) {
            $pwbackupcount = (int)$DB->count_records('local_tm_cert_pwbackup', ['userid' => $userid]);
        }

        $profilenidcount = 0;
        if ($userid > 0 && $dbman->table_exists('user_info_field') && $dbman->table_exists('user_info_data')) {
            // Read-only lookup (do NOT call national_id_manager::get_field_id() directly when missing,
            // because ensure_profile_field() writes to DB).
            $fieldid = $DB->get_field(
                'user_info_field',
                'id',
                ['shortname' => national_id_helper::FIELD_SHORTNAME]
            );
            if ($fieldid) {
                $uidrows = $DB->get_records(
                    'user_info_data',
                    ['userid' => $userid, 'fieldid' => (int)$fieldid],
                    'id ASC',
                    'id, data'
                );
                foreach ($uidrows as $udata) {
                    if (trim((string)$udata->data) !== '') {
                        $profilenidcount++;
                    }
                }
            }
        }

        // 3. Full protection check across all Moodle & plugin tables.
        $inprogressattempts = [];
        $quizattemptsother = 0;
        if ($userid > 0 && $dbman->table_exists('quiz_attempts')) {
            $hasquiztable = $dbman->table_exists('quiz');
            if ($hasquiztable) {
                $sql = "SELECT qa.id, qa.quiz, qa.attempt, qa.uniqueid, qa.preview,
                               qa.state, qa.timestart, qa.timefinish, qa.sumgrades,
                               q.name AS quizname, q.course AS courseid
                          FROM {quiz_attempts} qa
                     LEFT JOIN {quiz} q ON q.id = qa.quiz
                         WHERE qa.userid = :uid
                           AND qa.state = :st
                           AND qa.timefinish = 0
                           AND qa.sumgrades IS NULL
                      ORDER BY qa.id ASC";
            } else {
                $sql = "SELECT qa.id, qa.quiz, qa.attempt, qa.uniqueid, qa.preview,
                               qa.state, qa.timestart, qa.timefinish, qa.sumgrades,
                               '' AS quizname, 0 AS courseid
                          FROM {quiz_attempts} qa
                         WHERE qa.userid = :uid
                           AND qa.state = :st
                           AND qa.timefinish = 0
                           AND qa.sumgrades IS NULL
                      ORDER BY qa.id ASC";
            }
            $rows = $DB->get_records_sql($sql, ['uid' => $userid, 'st' => 'inprogress']);
            foreach ($rows as $r) {
                $inprogressattempts[] = [
                    'attempt_id' => (int)$r->id,
                    'quiz_id' => (int)$r->quiz,
                    'quiz_name' => $r->quizname !== null ? (string)$r->quizname : '',
                    'course_id' => $r->courseid !== null ? (int)$r->courseid : 0,
                    'attempt_no' => (int)$r->attempt,
                    'uniqueid' => (int)$r->uniqueid,
                    'preview' => (int)$r->preview,
                    'state' => (string)$r->state,
                    'timestart' => (int)$r->timestart,
                    'timefinish' => (int)$r->timefinish,
                    'sumgrades' => $r->sumgrades === null ? null : (float)$r->sumgrades,
                ];
            }
            $totalattempts = (int)$DB->count_records('quiz_attempts', ['userid' => $userid]);
            $quizattemptsother = max(0, $totalattempts - count($inprogressattempts));
        }

        $quizgrades = 0;
        if ($userid > 0 && $dbman->table_exists('quiz_grades')) {
            $quizgrades = (int)$DB->count_records('quiz_grades', ['userid' => $userid]);
        }

        $gradegradesall = 0;
        $gradegradesvalued = 0;
        if ($userid > 0 && $dbman->table_exists('grade_grades')) {
            $gradegradesall = (int)$DB->count_records('grade_grades', ['userid' => $userid]);
            $gradegradesvalued = (int)$DB->count_records_select(
                'grade_grades',
                'userid = :uid AND (finalgrade IS NOT NULL OR rawgrade IS NOT NULL OR overridden > 0)',
                ['uid' => $userid]
            );
        }

        $gradehistoryall = 0;
        $gradehistoryvalued = 0;
        if ($userid > 0 && $dbman->table_exists('grade_grades_history')) {
            $gradehistoryall = (int)$DB->count_records('grade_grades_history', ['userid' => $userid]);
            $gradehistoryvalued = (int)$DB->count_records_select(
                'grade_grades_history',
                'userid = :uid AND (finalgrade IS NOT NULL OR rawgrade IS NOT NULL OR overridden > 0 OR feedback IS NOT NULL)',
                ['uid' => $userid]
            );
        }

        $assignsubmitted = 0;
        if ($userid > 0 && $dbman->table_exists('assign_submission')) {
            $assignsubmitted = (int)$DB->count_records_select(
                'assign_submission',
                'userid = :uid AND status = :st',
                ['uid' => $userid, 'st' => 'submitted']
            );
        }

        $assigngraded = 0;
        if ($userid > 0 && $dbman->table_exists('assign_grades')) {
            $assigngraded = (int)$DB->count_records_select(
                'assign_grades',
                'userid = :uid AND grade >= 0',
                ['uid' => $userid]
            );
        }

        $certenrolstotal = 0;
        $certenrolspractical = 0;
        if ($userid > 0 && $dbman->table_exists('local_tm_cert_enrols')) {
            $certenrolstotal = (int)$DB->count_records('local_tm_cert_enrols', ['userid' => $userid]);
            $certenrolspractical = (int)$DB->count_records_select(
                'local_tm_cert_enrols',
                'userid = :uid AND (practicalpass = 1 OR practicalscore IS NOT NULL)',
                ['uid' => $userid]
            );
        }

        $certrollcall = 0;
        if ($userid > 0 && $dbman->table_exists('local_tm_cert_rollcall')) {
            $certrollcall = (int)$DB->count_records('local_tm_cert_rollcall', ['userid' => $userid]);
        }

        $certassessresscored = 0;
        if ($userid > 0 && $dbman->table_exists('local_tm_cert_assess_res') && $dbman->table_exists('local_tm_cert_enrols')) {
            $certassessresscored = (int)$DB->count_records_sql(
                "SELECT COUNT(1)
                   FROM {local_tm_cert_assess_res} r
                   JOIN {local_tm_cert_enrols} e ON e.id = r.enrolid
                  WHERE e.userid = :uid
                    AND r.score IS NOT NULL",
                ['uid' => $userid]
            );
        }

        $certapps = 0;
        if ($userid > 0 && $dbman->table_exists('local_tm_cert_apps')) {
            $certapps = (int)$DB->count_records_select(
                'local_tm_cert_apps',
                'applicantid = :uid1 OR instructorid = :uid2',
                ['uid1' => $userid, 'uid2' => $userid]
            );
        }

        $certapplearners = 0;
        if ($userid > 0 && $dbman->table_exists('local_tm_cert_app_learners')) {
            $certapplearners = (int)$DB->count_records('local_tm_cert_app_learners', ['userid' => $userid]);
        }

        $certsessionsinstructor = 0;
        if ($userid > 0 && $dbman->table_exists('local_tm_cert_sessions')) {
            $certsessionsinstructor = (int)$DB->count_records('local_tm_cert_sessions', ['instructorid' => $userid]);
        }

        $certinstlvl = 0;
        if ($userid > 0 && $dbman->table_exists('local_tm_cert_instlvl')) {
            $certinstlvl = (int)$DB->count_records('local_tm_cert_instlvl', ['userid' => $userid]);
        }

        $certinstrcert = 0;
        if ($userid > 0 && $dbman->table_exists('local_tm_cert_instrcert')) {
            $certinstrcert = (int)$DB->count_records('local_tm_cert_instrcert', ['userid' => $userid]);
        }

        $customcertissues = 0;
        if ($userid > 0 && $dbman->table_exists('customcert_issues')) {
            $customcertissues = (int)$DB->count_records('customcert_issues', ['userid' => $userid]);
        }

        $attendancelog = 0;
        if ($userid > 0 && $dbman->table_exists('attendance_log')) {
            $attendancelog = (int)$DB->count_records('attendance_log', ['studentid' => $userid]);
        }

        $userenrolments = 0;
        if ($userid > 0 && $dbman->table_exists('user_enrolments')) {
            $userenrolments = (int)$DB->count_records('user_enrolments', ['userid' => $userid]);
        }

        $roleassignments = 0;
        if ($userid > 0 && $dbman->table_exists('role_assignments')) {
            $roleassignments = (int)$DB->count_records('role_assignments', ['userid' => $userid]);
        }

        $protection = [
            'quiz_attempts_inprogress' => count($inprogressattempts),
            'quiz_attempts_other' => $quizattemptsother,
            'quiz_grades' => $quizgrades,
            'grade_grades_all' => $gradegradesall,
            'grade_grades_valued' => $gradegradesvalued,
            'grade_grades_history_all' => $gradehistoryall,
            'grade_grades_history_valued' => $gradehistoryvalued,
            'assign_submitted' => $assignsubmitted,
            'assign_graded' => $assigngraded,
            'cert_enrols_total' => $certenrolstotal,
            'cert_enrols_practical' => $certenrolspractical,
            'cert_rollcall' => $certrollcall,
            'cert_assess_res_scored' => $certassessresscored,
            'cert_apps' => $certapps,
            'cert_app_learners' => $certapplearners,
            'cert_sessions_instructor' => $certsessionsinstructor,
            'cert_instlvl' => $certinstlvl,
            'cert_instrcert' => $certinstrcert,
            'customcert_issues' => $customcertissues,
            'attendance_log' => $attendancelog,
            'user_enrolments' => $userenrolments,
            'role_assignments' => $roleassignments,
        ];

        // 4. Classification.
        $protectedchecks = [
            'quiz_attempts_other' => $quizattemptsother,
            'quiz_grades' => $quizgrades,
            'grade_grades_valued' => $gradegradesvalued,
            'grade_grades_history_valued' => $gradehistoryvalued,
            'assign_submitted' => $assignsubmitted,
            'assign_graded' => $assigngraded,
            'cert_enrols_total' => $certenrolstotal,
            'cert_enrols_practical' => $certenrolspractical,
            'cert_rollcall' => $certrollcall,
            'cert_assess_res_scored' => $certassessresscored,
            'cert_apps' => $certapps,
            'cert_app_learners' => $certapplearners,
            'cert_sessions_instructor' => $certsessionsinstructor,
            'cert_instlvl' => $certinstlvl,
            'cert_instrcert' => $certinstrcert,
            'customcert_issues' => $customcertissues,
            'attendance_log' => $attendancelog,
            'user_enrolments' => $userenrolments,
            'role_assignments' => $roleassignments,
        ];

        $protectionreasons = [];
        $hasprotectedhistory = false;
        foreach ($protectedchecks as $key => $cnt) {
            if ($cnt > 0) {
                $hasprotectedhistory = true;
                $protectionreasons[] = $key . '=' . $cnt;
            }
        }

        if ($hasprotectedhistory) {
            $category = self::CAT_C_PROTECTED;
        } else if (count($inprogressattempts) > 0) {
            $category = self::CAT_B_INPROGRESS_ONLY;
        } else {
            $category = self::CAT_A_CLEAN;
        }

        if ($histcfg['disablegradehistory']) {
            $protectionreasons[] = 'disablegradehistory=1 (grade history disabled; cannot prove past grades were never purged)';
        }
        if ($histcfg['gradehistorylifetime'] > 0) {
            $protectionreasons[] = 'gradehistorylifetime=' . $histcfg['gradehistorylifetime']
                . ' (grade history retention is finite; cannot prove past grades were never purged)';
        }
        if ($accountstate === self::STATE_ACTIVE_USER && !$allowactive) {
            $protectionreasons[] = 'active_user (deleted=0; candidate/orphan cleanup forbidden)';
        }

        // 5. Explicit capability flags.
        $cancleancandidate = ($accountstate === self::STATE_DELETED_USER)
            && ($category === self::CAT_A_CLEAN || $category === self::CAT_B_INPROGRESS_ONLY)
            && $candrecid > 0
            && $histcfg['history_trustworthy'];

        $cancleancandidatemissingmanual = ($accountstate === self::STATE_MISSING_USER)
            && ($category === self::CAT_A_CLEAN)
            && $candrecid > 0
            && $histcfg['history_trustworthy'];

        $cancleanniduniq = ($accountstate === self::STATE_DELETED_USER || $accountstate === self::STATE_MISSING_USER)
            && $niduniqcount > 0
            && $profilenidcount === 0;

        $cancleanpwbackup = ($accountstate === self::STATE_DELETED_USER || $accountstate === self::STATE_MISSING_USER)
            && $pwbackupcount > 0;

        return [
            'userid' => $userid,
            'account_state' => $accountstate,
            'user' => $usersummary,
            'category' => $category,
            'has_protected_history' => $hasprotectedhistory,
            'orphan_records' => [
                'candidate_rec_id' => $candrecid,
                'candidateid' => $candidateid,
                'niduniq_count' => $niduniqcount,
                'niduniq_masked' => $niduniqmasked,
                'pwbackup_count' => $pwbackupcount,
                'profile_nid_count' => $profilenidcount,
            ],
            'inprogress_attempts' => $inprogressattempts,
            'protection' => $protection,
            'protection_reasons' => $protectionreasons,
            'history_config' => $histcfg,
            'capabilities' => [
                'can_clean_candidate' => $cancleancandidate,
                'can_clean_candidate_missing_manual' => $cancleancandidatemissingmanual,
                'can_clean_niduniq' => $cancleanniduniq,
                'can_clean_pwbackup' => $cancleanpwbackup,
            ],
        ];
    }

    /**
     * Scan all orphan userids across local_tm_cert_candidates, local_tm_cert_niduniq,
     * and local_tm_cert_pwbackup where {user} is missing or deleted = 1.
     *
     * @param string $filtercategory Optional category filter (CAT_A_CLEAN / CAT_B_INPROGRESS_ONLY / CAT_C_PROTECTED).
     * @param string $filterstate    Optional account_state filter (STATE_DELETED_USER / STATE_MISSING_USER).
     * @return array
     */
    public static function scan_all_orphans(string $filtercategory = '', string $filterstate = ''): array {
        global $DB;

        $dbman = $DB->get_manager();
        $uidset = [];
        $tables = [
            'local_tm_cert_candidates',
            'local_tm_cert_niduniq',
            'local_tm_cert_pwbackup',
        ];

        foreach ($tables as $tbl) {
            if (!$dbman->table_exists($tbl)) {
                continue;
            }
            $sql = "SELECT DISTINCT t.userid
                      FROM {" . $tbl . "} t
                 LEFT JOIN {user} u ON u.id = t.userid
                     WHERE u.id IS NULL OR u.deleted = 1";
            $rows = $DB->get_records_sql($sql);
            foreach ($rows as $row) {
                $uid = (int)$row->userid;
                if ($uid > 0) {
                    $uidset[$uid] = $uid;
                }
            }
        }

        $userids = array_values($uidset);
        sort($userids, SORT_NUMERIC);

        $summary = [
            'total' => 0,
            'deleted_user' => 0,
            'missing_user' => 0,
            self::CAT_A_CLEAN => 0,
            self::CAT_B_INPROGRESS_ONLY => 0,
            self::CAT_C_PROTECTED => 0,
            'niduniq_count' => 0,
            'pwbackup_count' => 0,
            'history_config' => self::get_site_history_config(),
        ];

        $items = [];
        foreach ($userids as $uid) {
            $info = self::inspect_user($uid);
            $summary['total']++;

            if ($info['account_state'] === self::STATE_DELETED_USER) {
                $summary['deleted_user']++;
            } else if ($info['account_state'] === self::STATE_MISSING_USER) {
                $summary['missing_user']++;
            }

            if (isset($summary[$info['category']])) {
                $summary[$info['category']]++;
            }
            if ((int)$info['orphan_records']['niduniq_count'] > 0) {
                $summary['niduniq_count']++;
            }
            if ((int)$info['orphan_records']['pwbackup_count'] > 0) {
                $summary['pwbackup_count']++;
            }

            if ($filtercategory !== '' && $info['category'] !== $filtercategory) {
                continue;
            }
            if ($filterstate !== '' && $info['account_state'] !== $filterstate) {
                continue;
            }
            $items[] = $info;
        }

        return [
            'summary' => $summary,
            'items' => $items,
        ];
    }

    /**
     * Safely release an orphan candidate ID (and optionally clean Category B
     * unsubmitted in-progress quiz attempts via Moodle native quiz_delete_attempt()).
     *
     * @param int    $userid
     * @param int    $actorid
     * @param string $reason
     * @param bool   $allowinprogressquiz Required true for CAT_B_INPROGRESS_ONLY.
     * @param bool   $allowmissing        Required true for strict manual CAT_A_CLEAN missing_user cleanup.
     * @return array
     * @throws \moodle_exception
     */
    public static function cleanup_candidate(
        int $userid,
        int $actorid,
        string $reason = '',
        bool $allowinprogressquiz = false,
        bool $allowmissing = false
    ): array {
        global $DB, $CFG;

        $userid = (int)$userid;
        $actorid = (int)$actorid;

        $lockfactory = \core\lock\lock_config::get_lock_factory('local_tm_certification');
        $lock = $lockfactory->get_lock('orphan_cleanup_' . $userid, 10);
        if (!$lock) {
            throw new \moodle_exception('orphan_err_lock', 'local_tm_certification');
        }

        try {
            // Pre-execution re-check inside exclusive lock.
            $info = self::inspect_user($userid);
            $accountstate = $info['account_state'];
            $initialcategory = $info['category'];
            $candrecid = (int)$info['orphan_records']['candidate_rec_id'];
            $candidateid = (string)$info['orphan_records']['candidateid'];

            if ($accountstate === self::STATE_ACTIVE_USER) {
                throw new \moodle_exception('orphan_err_active_user', 'local_tm_certification');
            }
            if ($accountstate === self::STATE_MISSING_USER
                    && !($allowmissing === true && $initialcategory === self::CAT_A_CLEAN)) {
                throw new \moodle_exception('orphan_err_missing_user', 'local_tm_certification');
            }
            if ($initialcategory === self::CAT_C_PROTECTED) {
                throw new \moodle_exception('orphan_err_protected', 'local_tm_certification');
            }
            if (empty($info['history_config']['history_trustworthy'])) {
                throw new \moodle_exception('orphan_err_history_untrusted', 'local_tm_certification');
            }
            if ($candrecid <= 0) {
                throw new \moodle_exception('orphan_err_no_candidate', 'local_tm_certification');
            }

            $deletedattemptids = [];
            $action = 'cleanup_candidate';

            if ($initialcategory === self::CAT_B_INPROGRESS_ONLY) {
                if (!$allowinprogressquiz) {
                    throw new \moodle_exception('orphan_err_inprogress_not_allowed', 'local_tm_certification');
                }
                $action = 'cleanup_quiz_and_candidate';

                if (!function_exists('quiz_delete_attempt')) {
                    require_once($CFG->dirroot . '/mod/quiz/locallib.php');
                }

                // quiz_delete_attempt() performs Question Engine DB + File API deletes and
                // fires \mod_quiz\event\attempt_deleted, so it MUST run BEFORE the candidate
                // release transaction. If quiz_delete_attempt() fails, log a failed audit row
                // and throw WITHOUT releasing candidateid.
                try {
                    foreach ($info['inprogress_attempts'] as $attinfo) {
                        $aid = (int)$attinfo['attempt_id'];
                        $attempt = $DB->get_record('quiz_attempts', ['id' => $aid]);
                        if (!$attempt) {
                            continue;
                        }
                        if ((string)$attempt->state !== 'inprogress'
                                || (int)$attempt->timefinish !== 0
                                || $attempt->sumgrades !== null) {
                            throw new \moodle_exception('orphan_err_protected', 'local_tm_certification');
                        }
                        $quiz = $DB->get_record('quiz', ['id' => (int)$attempt->quiz]);
                        if (!$quiz) {
                            throw new \moodle_exception('orphan_err_quiz_missing', 'local_tm_certification');
                        }
                        quiz_delete_attempt($attempt, $quiz);
                        $deletedattemptids[] = $aid;
                    }
                } catch (\Throwable $e) {
                    self::insert_orphan_log(
                        $userid,
                        $accountstate,
                        $initialcategory,
                        $action,
                        'failed',
                        $actorid,
                        $reason,
                        [
                            'candidateid' => $candidateid,
                            'candidate_rec_id' => $candrecid,
                            'deleted_attempt_ids' => $deletedattemptids,
                            'protection_counts' => $info['protection'],
                            'error' => $e->getMessage(),
                        ]
                    );
                    throw $e;
                }

                // Re-inspect after native quiz cleanup and verify user is now strictly Category A.
                $recheck = self::inspect_user($userid);
                if ($recheck['category'] !== self::CAT_A_CLEAN || count($recheck['inprogress_attempts']) !== 0) {
                    self::insert_orphan_log(
                        $userid,
                        $accountstate,
                        $recheck['category'],
                        $action,
                        'failed',
                        $actorid,
                        $reason,
                        [
                            'candidateid' => $candidateid,
                            'candidate_rec_id' => $candrecid,
                            'deleted_attempt_ids' => $deletedattemptids,
                            'remaining_inprogress' => count($recheck['inprogress_attempts']),
                            'protection_counts' => $recheck['protection'],
                            'error' => 'Post-quiz-cleanup recheck did not reach A_CLEAN_NO_HISTORY',
                        ]
                    );
                    throw new \moodle_exception('orphan_err_recheck_failed', 'local_tm_certification');
                }
            }

            $details = [
                'candidateid' => $candidateid,
                'candidate_rec_id' => $candrecid,
                'deleted_attempt_ids' => $deletedattemptids,
                'protection_counts' => $info['protection'],
                'allow_missing' => $allowmissing,
                'history_config' => $info['history_config'],
            ];

            $transaction = $DB->start_delegated_transaction();
            $DB->delete_records('local_tm_cert_candidates', ['userid' => $userid]);
            $logid = self::insert_orphan_log(
                $userid,
                $accountstate,
                $initialcategory,
                $action,
                'completed',
                $actorid,
                $reason,
                $details
            );
            $transaction->allow_commit();

            return [
                'status' => 'completed',
                'userid' => $userid,
                'account_state' => $accountstate,
                'category' => $initialcategory,
                'action' => $action,
                'candidateid' => $candidateid,
                'deleted_attempt_ids' => $deletedattemptids,
                'log_id' => $logid,
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Clean orphan local_tm_cert_niduniq mapping for a deleted/missing user whose
     * user_info_data no longer binds tmnationalid. Logs masked values only.
     *
     * @param int    $userid
     * @param int    $actorid
     * @param string $reason
     * @return array
     * @throws \moodle_exception
     */
    public static function cleanup_niduniq(int $userid, int $actorid, string $reason = ''): array {
        global $DB;

        $userid = (int)$userid;
        $actorid = (int)$actorid;

        $lockfactory = \core\lock\lock_config::get_lock_factory('local_tm_certification');
        $lock = $lockfactory->get_lock('orphan_cleanup_' . $userid, 10);
        if (!$lock) {
            throw new \moodle_exception('orphan_err_lock', 'local_tm_certification');
        }

        try {
            $info = self::inspect_user($userid);
            $accountstate = $info['account_state'];
            $category = $info['category'];

            if ($accountstate !== self::STATE_DELETED_USER && $accountstate !== self::STATE_MISSING_USER) {
                throw new \moodle_exception('orphan_err_active_user', 'local_tm_certification');
            }
            if ((int)$info['orphan_records']['niduniq_count'] <= 0) {
                throw new \moodle_exception('orphan_err_no_niduniq', 'local_tm_certification');
            }
            if ((int)$info['orphan_records']['profile_nid_count'] !== 0) {
                throw new \moodle_exception('orphan_err_profile_nid_present', 'local_tm_certification');
            }

            $row = $DB->get_record('local_tm_cert_niduniq', ['userid' => $userid], 'id, nationalid');
            if (!$row) {
                throw new \moodle_exception('orphan_err_no_niduniq', 'local_tm_certification');
            }

            // NEVER store or return plaintext national ID — mask immediately.
            $masked = national_id_helper::mask((string)$row->nationalid);
            $now = time();
            $ip = self::client_ip();

            $transaction = $DB->start_delegated_transaction();
            $DB->delete_records('local_tm_cert_niduniq', ['userid' => $userid]);
            $DB->insert_record('local_tm_cert_nidaudit', (object)[
                'actorid' => $actorid,
                'targetuserid' => $userid,
                'action' => national_id_helper::ACTION_CLEAR,
                'oldmasked' => $masked,
                'newmasked' => null,
                'timecreated' => $now,
                'ip' => $ip,
            ]);
            $logid = self::insert_orphan_log(
                $userid,
                $accountstate,
                $category,
                'cleanup_niduniq',
                'completed',
                $actorid,
                $reason,
                [
                    'oldmasked' => $masked,
                ],
                $now,
                $ip
            );
            $transaction->allow_commit();

            return [
                'status' => 'completed',
                'userid' => $userid,
                'account_state' => $accountstate,
                'category' => $category,
                'action' => 'cleanup_niduniq',
                'oldmasked' => $masked,
                'log_id' => $logid,
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Clean orphan local_tm_cert_pwbackup row(s) for a deleted/missing user.
     * Never reads or logs password hashes.
     *
     * @param int    $userid
     * @param int    $actorid
     * @param string $reason
     * @return array
     * @throws \moodle_exception
     */
    public static function cleanup_pwbackup(int $userid, int $actorid, string $reason = ''): array {
        global $DB;

        $userid = (int)$userid;
        $actorid = (int)$actorid;

        $lockfactory = \core\lock\lock_config::get_lock_factory('local_tm_certification');
        $lock = $lockfactory->get_lock('orphan_cleanup_' . $userid, 10);
        if (!$lock) {
            throw new \moodle_exception('orphan_err_lock', 'local_tm_certification');
        }

        try {
            $info = self::inspect_user($userid);
            $accountstate = $info['account_state'];
            $category = $info['category'];

            if ($accountstate !== self::STATE_DELETED_USER && $accountstate !== self::STATE_MISSING_USER) {
                throw new \moodle_exception('orphan_err_active_user', 'local_tm_certification');
            }
            if ((int)$info['orphan_records']['pwbackup_count'] <= 0) {
                throw new \moodle_exception('orphan_err_no_pwbackup', 'local_tm_certification');
            }

            $transaction = $DB->start_delegated_transaction();
            $deletedrows = (int)$DB->count_records('local_tm_cert_pwbackup', ['userid' => $userid]);
            $DB->delete_records('local_tm_cert_pwbackup', ['userid' => $userid]);
            $logid = self::insert_orphan_log(
                $userid,
                $accountstate,
                $category,
                'cleanup_pwbackup',
                'completed',
                $actorid,
                $reason,
                [
                    'deleted_rows' => $deletedrows,
                ]
            );
            $transaction->allow_commit();

            return [
                'status' => 'completed',
                'userid' => $userid,
                'account_state' => $accountstate,
                'category' => $category,
                'action' => 'cleanup_pwbackup',
                'deleted_rows' => $deletedrows,
                'log_id' => $logid,
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Fetch recent audit log rows from local_tm_cert_orphan_log.
     *
     * @param int $limit
     * @return array
     */
    public static function get_recent_logs(int $limit = 50): array {
        global $DB;

        $dbman = $DB->get_manager();
        if (!$dbman->table_exists('local_tm_cert_orphan_log')) {
            return [];
        }

        $limit = max(1, min(500, (int)$limit));
        $records = $DB->get_records(
            'local_tm_cert_orphan_log',
            null,
            'timecreated DESC, id DESC',
            '*',
            0,
            $limit
        );

        return array_values($records);
    }

    /**
     * Insert an audit record into local_tm_cert_orphan_log.
     *
     * @param int         $targetuserid
     * @param string      $accountstate
     * @param string      $category
     * @param string      $action
     * @param string      $status
     * @param int         $actorid
     * @param string      $reason
     * @param array       $details
     * @param int|null    $now
     * @param string|null $ip
     * @return int Inserted log record ID.
     */
    private static function insert_orphan_log(
        int $targetuserid,
        string $accountstate,
        string $category,
        string $action,
        string $status,
        int $actorid,
        string $reason,
        array $details,
        ?int $now = null,
        ?string $ip = null
    ): int {
        global $DB;

        $cleanreason = trim($reason);
        if ($cleanreason === '') {
            $cleanreason = null;
        } else {
            $cleanreason = \core_text::substr($cleanreason, 0, 255);
        }

        $resolvedip = $ip !== null ? $ip : self::client_ip();
        if ($resolvedip !== '') {
            $resolvedip = \core_text::substr($resolvedip, 0, 45);
        } else {
            $resolvedip = null;
        }

        $rec = (object)[
            'targetuserid' => $targetuserid,
            'accountstate' => $accountstate,
            'category' => $category,
            'action' => $action,
            'status' => $status,
            'actorid' => $actorid,
            'reason' => $cleanreason,
            'detailsjson' => json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'ip' => $resolvedip,
            'timecreated' => $now !== null ? $now : time(),
        ];

        return (int)$DB->insert_record('local_tm_cert_orphan_log', $rec);
    }

    /**
     * Resolve client IP address safely.
     *
     * @return string
     */
    private static function client_ip(): string {
        if (function_exists('getremoteaddr')) {
            return (string)getremoteaddr(null);
        }
        return '';
    }
}
