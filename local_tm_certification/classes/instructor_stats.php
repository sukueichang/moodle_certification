<?php
/**
 * Read-only instructor dashboard statistics.
 *
 * Counts ended sessions for one instructor. An attempt is an approved enrol
 * that is not marked absent, and either has rollcall present or late, or
 * already has a completed pass/fail result. Pass / fail follows
 * assessment_manager::evaluate_overall() without calling it per enrol
 * and without writing.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/session_manager.php');
require_once(__DIR__ . '/enrolment_manager.php');
require_once(__DIR__ . '/rollcall_manager.php');
require_once(__DIR__ . '/assessment_manager.php');
require_once(__DIR__ . '/catalog_manager.php');

class instructor_stats {

    /** Moodle IN-list chunk. Stays under the Oracle 1000-item cap. */
    private const IN_CHUNK = 400;

    /**
     * Completed-session statistics for one instructor.
     *
     * There is no cancelled session status. Open sessions are excluded and this
     * method does not auto-end them.
     *
     * @param int $userid Instructor user id. 0 is never an instructor.
     * @param int|null $fromts Inclusive session start lower bound (unix). Null = open.
     * @param int|null $tots Inclusive session start upper bound (unix). Null = open.
     * @return array{
     *   sessions:int,
     *   attempts:int,
     *   passed:int,
     *   denominator:int,
     *   rate:float|null,
     *   monthly:array<int,array{year:int,month:int,sessions:int,attempts:int,passed:int,rate:float|null}>,
     *   levels:array<string,array{sessions:int,attempts:int,passed:int,rate:float|null,denominator:int}>
     * }
     */
    public static function summary(int $userid, $fromts = null, $tots = null): array {
        if ($userid <= 0) {
            return self::empty_summary();
        }

        $sessions = self::load_sessions($userid, $fromts, $tots);
        if (empty($sessions)) {
            return self::empty_summary();
        }

        $enrols = self::load_approved_enrols(array_keys($sessions));
        $rollcall = self::load_rollcall_status(array_keys($enrols));
        $levels = [];
        foreach ($sessions as $session) {
            $levels[(string)$session->certlevel] = (string)$session->certlevel;
        }
        $components = self::load_components(array_values($levels));
        $manual = self::load_manual_results($enrols);
        $quiz = self::load_quiz_scores($enrols, $components);
        $attendance = self::load_attendance($enrols, $sessions, $components);

        $context = [
            'components' => $components,
            'manual' => $manual['rows'],
            'manualdupes' => $manual['dupes'],
            'quizresolved' => $quiz['resolved'],
            'quizscores' => $quiz['scores'],
            'attemptfallback' => $quiz['attemptfallback'],
            'attresolved' => $attendance['resolved'],
            'presentids' => $attendance['presentids'],
            'preferlogs' => $attendance['preferlogs'],
            'presentusers' => $attendance['presentusers'],
            'anyusers' => $attendance['anyusers'],
        ];

        $total = self::blank_bucket();
        $months = [];
        $levelbuckets = [];

        foreach ($sessions as $session) {
            $month = self::month_bucket_key((int)$session->starttime);
            $level = (string)$session->certlevel;
            if (!isset($months[$month['key']])) {
                $months[$month['key']] = self::blank_bucket();
                $months[$month['key']]['year'] = $month['year'];
                $months[$month['key']]['month'] = $month['month'];
            }
            if (!isset($levelbuckets[$level])) {
                $levelbuckets[$level] = self::blank_bucket();
            }
            self::add_session($total);
            self::add_session($months[$month['key']]);
            self::add_session($levelbuckets[$level]);
        }

        foreach ($enrols as $enrol) {
            $sessionid = (int)$enrol->sessionid;
            if (!isset($sessions[$sessionid])) {
                continue;
            }
            $session = $sessions[$sessionid];
            $month = self::month_bucket_key((int)$session->starttime);
            $level = (string)$session->certlevel;
            $overall = self::overall_for($enrol, $session, $context);
            $status = isset($rollcall[(int)$enrol->id]) ? $rollcall[(int)$enrol->id] : '';
            if ($status === rollcall_manager::STATUS_ABSENT) {
                continue;
            }
            $attended = ($status === rollcall_manager::STATUS_PRESENT
                || $status === rollcall_manager::STATUS_LATE);
            self::add_attempt($total, $attended, $overall);
            self::add_attempt($months[$month['key']], $attended, $overall);
            self::add_attempt($levelbuckets[$level], $attended, $overall);
        }

        ksort($months, SORT_STRING);
        $monthly = [];
        foreach ($months as $bucket) {
            $monthly[] = [
                'year' => (int)$bucket['year'],
                'month' => (int)$bucket['month'],
                'sessions' => (int)$bucket['sessions'],
                'attempts' => (int)$bucket['attempts'],
                'passed' => (int)$bucket['passed'],
                'rate' => self::rate_value((int)$bucket['passed'], (int)$bucket['denominator']),
            ];
        }

        return [
            'sessions' => (int)$total['sessions'],
            'attempts' => (int)$total['attempts'],
            'passed' => (int)$total['passed'],
            'denominator' => (int)$total['denominator'],
            'rate' => self::rate_value((int)$total['passed'], (int)$total['denominator']),
            'monthly' => $monthly,
            'levels' => self::publish_levels($levelbuckets),
        ];
    }

    /**
     * Valid attempt events for R02 cohort stats. Full history; no date filter.
     *
     * $instructorid 0 = every ended session with a non-zero instructor.
     * $instructorid > 0 = that instructor only.
     *
     * @param int $instructorid
     * @return array<int,array>
     */
    public static function collect_valid_events(int $instructorid = 0): array {
        if ($instructorid < 0) {
            return [];
        }
        $sessions = self::load_sessions_scope($instructorid);
        if (empty($sessions)) {
            return [];
        }

        $enrols = self::load_approved_enrols(array_keys($sessions));
        $rollcall = self::load_rollcall_status(array_keys($enrols));
        $levels = [];
        foreach ($sessions as $session) {
            $levels[(string)$session->certlevel] = (string)$session->certlevel;
        }
        $components = self::load_components(array_values($levels));
        $manual = self::load_manual_results($enrols);
        $quiz = self::load_quiz_scores($enrols, $components);
        $attendance = self::load_attendance($enrols, $sessions, $components);
        $context = [
            'components' => $components,
            'manual' => $manual['rows'],
            'manualdupes' => $manual['dupes'],
            'quizresolved' => $quiz['resolved'],
            'quizscores' => $quiz['scores'],
            'attemptfallback' => $quiz['attemptfallback'],
            'attresolved' => $attendance['resolved'],
            'presentids' => $attendance['presentids'],
            'preferlogs' => $attendance['preferlogs'],
            'presentusers' => $attendance['presentusers'],
            'anyusers' => $attendance['anyusers'],
        ];

        $userids = [];
        foreach ($enrols as $enrol) {
            $userids[(int)$enrol->userid] = (int)$enrol->userid;
        }
        $users = self::load_users(array_values($userids));

        $events = [];
        foreach ($enrols as $enrol) {
            $sessionid = (int)$enrol->sessionid;
            if (!isset($sessions[$sessionid])) {
                continue;
            }
            $session = $sessions[$sessionid];
            $overall = self::overall_for($enrol, $session, $context);
            $status = isset($rollcall[(int)$enrol->id]) ? $rollcall[(int)$enrol->id] : '';
            if ($status === rollcall_manager::STATUS_ABSENT) {
                continue;
            }
            $attended = ($status === rollcall_manager::STATUS_PRESENT
                || $status === rollcall_manager::STATUS_LATE);
            $completed = ($overall === true || $overall === false);
            if (!$attended && !$completed) {
                continue;
            }
            $userid = (int)$enrol->userid;
            $sessionname = trim((string)($session->name ?? ''));
            if ($sessionname === '') {
                $sessionname = session_manager::build_session_name((string)$session->certlevel);
            }
            $events[] = [
                'userid' => $userid,
                'certlevel' => (string)$session->certlevel,
                'starttime' => (int)$session->starttime,
                'passed' => $overall,
                'sessionid' => $sessionid,
                'instructorid' => (int)$session->instructorid,
                'enrolid' => (int)$enrol->id,
                'source' => 'enrol',
                'sessionname' => $sessionname,
                'fullname' => isset($users[$userid]) ? fullname($users[$userid]) : (string)$userid,
                'sessionkind' => (string)($session->sessionkind ?? 'exam'),
            ];
        }
        return $events;
    }

    /**
     * Ended sessions in the site-wide or personal instructor scope.
     *
     * @param int $instructorid 0 = all instructors
     * @return array<int,\stdClass>
     */
    public static function ended_sessions_scope(int $instructorid = 0): array {
        return self::load_sessions_scope($instructorid);
    }

    /**
     * Eligible sessions for the 檢定場次 card.
     * Includes not-started, in-progress, and ended sessions with an assigned instructor.
     * Attempt and pass counts still use ended_sessions_scope().
     *
     * @param int $instructorid 0 = all instructors
     * @return array<int,\stdClass>
     */
    public static function sessions_scope(int $instructorid = 0): array {
        global $DB;
        if ($instructorid < 0 || !self::table_exists('local_tm_cert_sessions')) {
            return [];
        }
        $where = 'instructorid <> 0';
        $params = [];
        if ($instructorid > 0) {
            $where .= ' AND instructorid = :userid';
            $params['userid'] = $instructorid;
        }
        $fields = 'id, name, certlevel, starttime, endtime, attendancecmid, attendancesessid, instructorid, status, venue, venueid';
        if ($DB->get_manager()->field_exists('local_tm_cert_sessions', 'sessionkind')) {
            $fields .= ', sessionkind';
        }
        $rows = $DB->get_records_select(
            'local_tm_cert_sessions',
            $where,
            $params,
            'starttime ASC, id ASC',
            $fields
        );
        $out = [];
        foreach ($rows as $row) {
            if ((int)$row->instructorid === 0) {
                continue;
            }
            if ($instructorid > 0 && (int)$row->instructorid !== $instructorid) {
                continue;
            }
            $out[(int)$row->id] = session_manager::sync_auto_end($row);
        }
        return $out;
    }

    /**
     * Raw rows behind one summary card. Same scope and date filter as summary().
     *
     * @param int $userid
     * @param string $metric sessions|attempts|passed|rate
     * @param int|null $fromts
     * @param int|null $tots
     * @return array{metric:string,rows:array}
     */
    public static function details(int $userid, string $metric, $fromts = null, $tots = null): array {
        $metric = (string)$metric;
        if (!in_array($metric, ['sessions', 'attempts', 'passed', 'rate'], true)) {
            return ['metric' => $metric, 'rows' => []];
        }
        if ($userid <= 0) {
            return ['metric' => $metric, 'rows' => []];
        }

        $sessions = self::load_sessions($userid, $fromts, $tots);
        if (empty($sessions)) {
            return ['metric' => $metric, 'rows' => []];
        }

        if ($metric === 'sessions') {
            $rows = [];
            foreach ($sessions as $session) {
                $rows[] = self::session_detail_row($session);
            }
            return ['metric' => $metric, 'rows' => $rows];
        }

        $enrols = self::load_approved_enrols(array_keys($sessions));
        $rollcall = self::load_rollcall_status(array_keys($enrols));
        $levels = [];
        foreach ($sessions as $session) {
            $levels[(string)$session->certlevel] = (string)$session->certlevel;
        }
        $components = self::load_components(array_values($levels));
        $manual = self::load_manual_results($enrols);
        $quiz = self::load_quiz_scores($enrols, $components);
        $attendance = self::load_attendance($enrols, $sessions, $components);
        $context = [
            'components' => $components,
            'manual' => $manual['rows'],
            'manualdupes' => $manual['dupes'],
            'quizresolved' => $quiz['resolved'],
            'quizscores' => $quiz['scores'],
            'attemptfallback' => $quiz['attemptfallback'],
            'attresolved' => $attendance['resolved'],
            'presentids' => $attendance['presentids'],
            'preferlogs' => $attendance['preferlogs'],
            'presentusers' => $attendance['presentusers'],
            'anyusers' => $attendance['anyusers'],
        ];

        $userids = [];
        foreach ($enrols as $enrol) {
            $userids[(int)$enrol->userid] = (int)$enrol->userid;
        }
        $users = self::load_users(array_values($userids));

        $rows = [];
        foreach ($enrols as $enrol) {
            $sessionid = (int)$enrol->sessionid;
            if (!isset($sessions[$sessionid])) {
                continue;
            }
            $session = $sessions[$sessionid];
            $overall = self::overall_for($enrol, $session, $context);
            $status = isset($rollcall[(int)$enrol->id]) ? $rollcall[(int)$enrol->id] : '';
            if ($status === rollcall_manager::STATUS_ABSENT) {
                continue;
            }
            $attended = ($status === rollcall_manager::STATUS_PRESENT
                || $status === rollcall_manager::STATUS_LATE);
            $completed = ($overall === true || $overall === false);
            if (!$attended && !$completed) {
                continue;
            }
            if ($metric === 'passed' && $overall !== true) {
                continue;
            }
            if ($metric === 'rate' && !$completed) {
                continue;
            }
            $rows[] = self::attempt_detail_row($enrol, $session, $users, $overall, $status);
        }
        return ['metric' => $metric, 'rows' => $rows];
    }

    /**
     * @param \stdClass $session
     * @return array
     */
    private static function session_detail_row(\stdClass $session): array {
        return [
            'sessionid' => (int)$session->id,
            'name' => session_manager::build_session_name((string)$session->certlevel),
            'certlevel' => (string)$session->certlevel,
            'starttime' => (int)$session->starttime,
        ];
    }

    /**
     * @param \stdClass $enrol
     * @param \stdClass $session
     * @param array $users
     * @param bool|null $overall
     * @param string $rollstatus
     * @return array
     */
    private static function attempt_detail_row(
        \stdClass $enrol,
        \stdClass $session,
        array $users,
        $overall,
        $rollstatus
    ): array {
        $userid = (int)$enrol->userid;
        $fullname = isset($users[$userid]) ? fullname($users[$userid]) : (string)$userid;
        $result = 'pending';
        if ($overall === true) {
            $result = 'pass';
        } else if ($overall === false) {
            $result = 'fail';
        }
        return [
            'sessionid' => (int)$session->id,
            'enrolid' => (int)$enrol->id,
            'userid' => $userid,
            'fullname' => $fullname,
            'sessionname' => session_manager::build_session_name((string)$session->certlevel),
            'certlevel' => (string)$session->certlevel,
            'starttime' => (int)$session->starttime,
            'result' => $result,
            'rollcall' => (string)$rollstatus,
        ];
    }

    /**
     * @param int[] $userids
     * @return array<int,\stdClass>
     */
    private static function load_users(array $userids): array {
        global $DB;
        $userids = self::int_ids($userids);
        if (empty($userids)) {
            return [];
        }
        $rows = self::fetch_in($userids, 'uid', function ($insql, array $params) {
            global $DB;
            $sql = "SELECT id, firstname, lastname, middlename, alternatename,
                           firstnamephonetic, lastnamephonetic
                      FROM {user}
                     WHERE deleted = 0 AND id {$insql}";
            $found = $DB->get_records_sql($sql, $params);
            return is_array($found) ? $found : [];
        });
        $out = [];
        foreach ($rows as $row) {
            $out[(int)$row->id] = $row;
        }
        return $out;
    }

    /**
     * @return array
     */
    private static function empty_summary(): array {
        return [
            'sessions' => 0,
            'attempts' => 0,
            'passed' => 0,
            'denominator' => 0,
            'rate' => null,
            'monthly' => [],
            'levels' => [],
        ];
    }

    /**
     * @return array{sessions:int,attempts:int,passed:int,denominator:int}
     */
    private static function blank_bucket(): array {
        return [
            'sessions' => 0,
            'attempts' => 0,
            'passed' => 0,
            'denominator' => 0,
        ];
    }

    /**
     * @param array $bucket
     */
    private static function add_session(array &$bucket): void {
        $bucket['sessions']++;
    }

    /**
     * Absent is excluded by the caller before this runs.
     * Present or late counts even when the result is still pending.
     * A missing rollcall counts only when the result is already true or false.
     * Pending attendance stays out of the pass-rate denominator.
     *
     * @param array $bucket
     * @param bool $attended
     * @param bool|null $overall
     */
    private static function add_attempt(array &$bucket, $attended, $overall): void {
        $completed = ($overall === true || $overall === false);
        if (!$attended && !$completed) {
            return;
        }
        $bucket['attempts']++;
        if ($overall === true) {
            $bucket['passed']++;
            $bucket['denominator']++;
        } else if ($overall === false) {
            $bucket['denominator']++;
        }
    }

    /**
     * Raw ratio. Null when the denominator is 0. Rounding belongs to the caller.
     *
     * @param int $passed
     * @param int $denominator
     * @return float|null
     */
    private static function rate_value(int $passed, int $denominator) {
        if ($denominator <= 0) {
            return null;
        }
        return $passed / $denominator;
    }

    /**
     * Site timezone, which Moodle applies as the PHP default during bootstrap.
     *
     * @param int $starttime
     * @return array{key:string,year:int,month:int}
     */
    private static function month_bucket_key(int $starttime): array {
        $year = (int)date('Y', $starttime);
        $month = (int)date('n', $starttime);
        return [
            'key' => sprintf('%04d%02d', $year, $month),
            'year' => $year,
            'month' => $month,
        ];
    }

    /**
     * @param array $levelbuckets
     * @return array
     */
    private static function publish_levels(array $levelbuckets): array {
        $ordered = [];
        $preferred = [
            session_manager::LEVEL_BASIC,
            session_manager::LEVEL_INTERMEDIATE,
            session_manager::LEVEL_ADVANCED,
        ];
        foreach ($preferred as $level) {
            if (isset($levelbuckets[$level])) {
                $ordered[$level] = self::publish_level($levelbuckets[$level]);
                unset($levelbuckets[$level]);
            }
        }
        $rest = array_keys($levelbuckets);
        sort($rest, SORT_STRING);
        foreach ($rest as $level) {
            $ordered[$level] = self::publish_level($levelbuckets[$level]);
        }
        return $ordered;
    }

    /**
     * @param array $bucket
     * @return array{sessions:int,attempts:int,passed:int,rate:float|null,denominator:int}
     */
    private static function publish_level(array $bucket): array {
        return [
            'sessions' => (int)$bucket['sessions'],
            'attempts' => (int)$bucket['attempts'],
            'passed' => (int)$bucket['passed'],
            'rate' => self::rate_value((int)$bucket['passed'], (int)$bucket['denominator']),
            'denominator' => (int)$bucket['denominator'],
        ];
    }

    /**
     * Ended sessions owned by this instructor. instructorid 0 is excluded.
     *
     * @param int $userid
     * @param int|null $fromts
     * @param int|null $tots
     * @return array<int,\stdClass>
     */
    /**
     * @param int $instructorid 0 loads every ended session with instructorid <> 0.
     * @return array<int,\stdClass>
     */
    private static function load_sessions_scope(int $instructorid): array {
        global $DB;
        if (!self::table_exists('local_tm_cert_sessions')) {
            return [];
        }
        $where = 'instructorid <> 0 AND status = :ended';
        $params = ['ended' => session_manager::STATUS_ENDED];
        if ($instructorid > 0) {
            $where .= ' AND instructorid = :userid';
            $params['userid'] = $instructorid;
        }
        $fields = 'id, name, certlevel, starttime, attendancecmid, attendancesessid, instructorid, status, venue, venueid';
        if ($DB->get_manager()->field_exists('local_tm_cert_sessions', 'sessionkind')) {
            $fields .= ', sessionkind';
        }
        $rows = $DB->get_records_select(
            'local_tm_cert_sessions',
            $where,
            $params,
            'starttime ASC, id ASC',
            $fields
        );
        $out = [];
        foreach ($rows as $row) {
            if ((int)$row->instructorid === 0) {
                continue;
            }
            if ($instructorid > 0 && (int)$row->instructorid !== $instructorid) {
                continue;
            }
            if ((int)$row->status !== session_manager::STATUS_ENDED) {
                continue;
            }
            $out[(int)$row->id] = $row;
        }
        return $out;
    }

    private static function load_sessions(int $userid, $fromts = null, $tots = null): array {
        global $DB;
        if ($userid <= 0 || !self::table_exists('local_tm_cert_sessions')) {
            return [];
        }
        $where = 'instructorid = :userid AND instructorid <> 0 AND status = :ended';
        $params = [
            'userid' => $userid,
            'ended' => session_manager::STATUS_ENDED,
        ];
        if ($fromts !== null) {
            $where .= ' AND starttime >= :fromts';
            $params['fromts'] = (int)$fromts;
        }
        if ($tots !== null) {
            $where .= ' AND starttime <= :tots';
            $params['tots'] = (int)$tots;
        }
        $rows = $DB->get_records_select(
            'local_tm_cert_sessions',
            $where,
            $params,
            'starttime ASC, id ASC',
            'id, certlevel, starttime, attendancecmid, attendancesessid, instructorid, status'
        );
        $out = [];
        foreach ($rows as $row) {
            if ((int)$row->instructorid !== $userid || (int)$row->instructorid === 0) {
                continue;
            }
            if ((int)$row->status !== session_manager::STATUS_ENDED) {
                continue;
            }
            $out[(int)$row->id] = $row;
        }
        return $out;
    }

    /**
     * @param int[] $sessionids
     * @return array<int,\stdClass>
     */
    private static function load_approved_enrols(array $sessionids): array {
        $sessionids = self::int_ids($sessionids);
        if (empty($sessionids) || !self::table_exists('local_tm_cert_enrols')) {
            return [];
        }
        $approved = enrolment_manager::ENROL_APPROVED;
        $rows = self::fetch_in($sessionids, 'sid', function ($insql, array $params) use ($approved) {
            global $DB;
            $params['approved'] = $approved;
            $sql = "SELECT e.id, e.sessionid, e.userid, e.practicalscore, e.practicalpass, e.status
                      FROM {local_tm_cert_enrols} e
                     WHERE e.status = :approved
                       AND e.sessionid {$insql}";
            $found = $DB->get_records_sql($sql, $params);
            return is_array($found) ? $found : [];
        });
        $out = [];
        foreach ($rows as $row) {
            if ((int)$row->status !== enrolment_manager::ENROL_APPROVED) {
                continue;
            }
            $out[(int)$row->id] = $row;
        }
        return $out;
    }

    /**
     * @param int[] $enrolids
     * @return array<int,bool>
     */
    /**
     * One status per enrol. An absent row wins if duplicates exist.
     *
     * @param int[] $enrolids
     * @return array<int,string>
     */
    private static function load_rollcall_status(array $enrolids): array {
        $enrolids = self::int_ids($enrolids);
        if (empty($enrolids) || !self::table_exists('local_tm_cert_rollcall')) {
            return [];
        }
        $rows = self::fetch_in($enrolids, 'eid', function ($insql, array $params) {
            global $DB;
            $sql = "SELECT r.id, r.enrolid, r.status
                      FROM {local_tm_cert_rollcall} r
                     WHERE r.enrolid {$insql}";
            $found = $DB->get_records_sql($sql, $params);
            return is_array($found) ? $found : [];
        });
        $out = [];
        foreach ($rows as $row) {
            $enrolid = (int)$row->enrolid;
            $status = (string)$row->status;
            if (isset($out[$enrolid]) && $out[$enrolid] === rollcall_manager::STATUS_ABSENT) {
                continue;
            }
            if ($status === rollcall_manager::STATUS_ABSENT
                    || $status === rollcall_manager::STATUS_PRESENT
                    || $status === rollcall_manager::STATUS_LATE) {
                $out[$enrolid] = $status;
            }
        }
        return $out;
    }

    /**
     * Active components per level.
     *
     * A level with no blueprint rows is evaluated from the same legacy config
     * seed as ensure_blueprint(), kept in memory so stats do not insert rows.
     * A level that already has rows, including inactive-only rows, is not seeded.
     *
     * @param string[] $levels
     * @return array<string,\stdClass[]>
     */
    private static function load_components(array $levels): array {
        $levels = self::string_keys($levels);
        $grouped = [];
        foreach ($levels as $level) {
            $grouped[$level] = [];
        }
        if (empty($levels)) {
            return $grouped;
        }
        if (!self::table_exists('local_tm_cert_assess_comp')) {
            return $grouped;
        }

        $rows = self::fetch_in($levels, 'lv', function ($insql, array $params) {
            global $DB;
            $sql = "SELECT id, certlevel, code, type, passscore, quizcmid, active, sortorder
                      FROM {local_tm_cert_assess_comp}
                     WHERE certlevel {$insql}";
            $found = $DB->get_records_sql($sql, $params);
            return is_array($found) ? $found : [];
        });
        usort($rows, function ($a, $b) {
            $sort = (int)$a->sortorder <=> (int)$b->sortorder;
            if ($sort !== 0) {
                return $sort;
            }
            return (int)$a->id <=> (int)$b->id;
        });

        $seen = [];
        foreach ($rows as $row) {
            $level = (string)$row->certlevel;
            $seen[$level] = true;
            if ((int)$row->active !== 1) {
                continue;
            }
            if (!isset($grouped[$level])) {
                $grouped[$level] = [];
            }
            $grouped[$level][] = $row;
        }
        foreach ($levels as $level) {
            if (empty($seen[$level])) {
                $grouped[$level] = self::legacy_components($level);
            }
        }
        return $grouped;
    }

    /**
     * In-memory copy of assessment_manager::seed_level_from_legacy_config().
     *
     * @param string $level
     * @return \stdClass[]
     */
    private static function legacy_components(string $level): array {
        $components = [];
        $writtenenabled = (int)get_config('local_tm_certification', 'written_enabled_' . $level) === 1;
        if ($writtenenabled) {
            $pass = (float)get_config('local_tm_certification', 'written_pass_' . $level);
            if ($pass <= 0) {
                $pass = 60.0;
            }
            $quiz = new \stdClass();
            $quiz->id = 0;
            $quiz->certlevel = $level;
            $quiz->code = assessment_manager::CODE_WRITTEN;
            $quiz->type = assessment_manager::TYPE_QUIZ;
            $quiz->passscore = $pass;
            $quiz->quizcmid = (int)get_config('local_tm_certification', 'written_quiz_cmid_' . $level);
            $quiz->active = 1;
            $components[] = $quiz;
        }

        $practicalpass = get_config('local_tm_certification', 'practical_pass_' . $level);
        $pscore = ($practicalpass === false || $practicalpass === '' || $practicalpass === null)
            ? 90.0
            : (float)$practicalpass;
        $practical = new \stdClass();
        $practical->id = 0;
        $practical->certlevel = $level;
        $practical->code = assessment_manager::CODE_PRACTICAL;
        $practical->type = assessment_manager::TYPE_MANUAL;
        $practical->passscore = $pscore;
        $practical->quizcmid = (int)get_config(
            'local_tm_certification',
            'mapping_attendance_cmid_' . $level
        );
        $practical->active = 1;
        $components[] = $practical;
        return $components;
    }

    /**
     * Manual scores keyed by "enrolid:componentid".
     * Duplicate pairs match get_record() returning false, so they stay pending.
     *
     * @param array<int,\stdClass> $enrols
     * @return array{rows:array<string,\stdClass>,dupes:array<string,bool>}
     */
    private static function load_manual_results(array $enrols): array {
        $empty = ['rows' => [], 'dupes' => []];
        $enrolids = self::int_ids(array_keys($enrols));
        if (empty($enrolids) || !self::table_exists('local_tm_cert_assess_res')) {
            return $empty;
        }
        $rows = self::fetch_in($enrolids, 'res', function ($insql, array $params) {
            global $DB;
            $sql = "SELECT id, enrolid, componentid, score, passed
                      FROM {local_tm_cert_assess_res}
                     WHERE enrolid {$insql}
                  ORDER BY id ASC";
            $found = $DB->get_records_sql($sql, $params);
            return is_array($found) ? $found : [];
        });
        $indexed = [];
        $dupes = [];
        foreach ($rows as $row) {
            $key = (int)$row->enrolid . ':' . (int)$row->componentid;
            if (isset($dupes[$key]) || isset($indexed[$key])) {
                unset($indexed[$key]);
                $dupes[$key] = true;
                continue;
            }
            $indexed[$key] = $row;
        }
        return ['rows' => $indexed, 'dupes' => $dupes];
    }

    /**
     * Quiz scores keyed by cmid then userid.
     *
     * Uses stored grade_grades.finalgrade for itemnumber 0. Does not call
     * grade_get_grades(), so a course flagged needsupdate is not regraded.
     * A null finalgrade falls through to the best finished quiz attempt, using
     * the same formula as check_quiz_component().
     *
     * @param array<int,\stdClass> $enrols
     * @param array<string,\stdClass[]> $components
     * @return array{resolved:array<int,array{quizid:int,courseid:int}>,scores:array,attemptfallback:bool}
     */
    private static function load_quiz_scores(array $enrols, array $components): array {
        $bundle = [
            'resolved' => [],
            'scores' => [],
            'attemptfallback' => false,
        ];
        $cmids = [];
        foreach ($components as $list) {
            foreach ($list as $component) {
                if ((string)$component->type !== assessment_manager::TYPE_QUIZ) {
                    continue;
                }
                $cmid = (int)$component->quizcmid;
                if ($cmid > 0) {
                    $cmids[$cmid] = $cmid;
                }
            }
        }
        $cmids = array_values($cmids);
        $userids = [];
        foreach ($enrols as $enrol) {
            $userid = (int)$enrol->userid;
            if ($userid > 0) {
                $userids[$userid] = $userid;
            }
        }
        $userids = array_values($userids);
        if (empty($cmids) || empty($userids)) {
            return $bundle;
        }
        if (!self::table_exists('course_modules') || !self::table_exists('modules')) {
            return $bundle;
        }

        $resolved = [];
        $cmidsbyquiz = [];
        $modulerows = self::fetch_in($cmids, 'qcm', function ($insql, array $params) {
            global $DB;
            $params['modname'] = 'quiz';
            $sql = "SELECT cm.id AS cmid, cm.course AS courseid, cm.instance AS quizid
                      FROM {course_modules} cm
                      JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                     WHERE cm.deletioninprogress = 0
                       AND cm.id {$insql}";
            $found = $DB->get_records_sql($sql, $params);
            return is_array($found) ? $found : [];
        });
        foreach ($modulerows as $row) {
            $cmid = (int)$row->cmid;
            $quizid = (int)$row->quizid;
            if ($cmid <= 0 || $quizid <= 0) {
                continue;
            }
            $resolved[$cmid] = [
                'quizid' => $quizid,
                'courseid' => (int)$row->courseid,
            ];
            if (!isset($cmidsbyquiz[$quizid])) {
                $cmidsbyquiz[$quizid] = [];
            }
            $cmidsbyquiz[$quizid][$cmid] = $cmid;
        }
        $bundle['resolved'] = $resolved;
        if (empty($resolved)) {
            return $bundle;
        }

        $quizids = array_keys($cmidsbyquiz);
        $scores = [];
        $gradeready = self::table_exists('grade_grades') && self::table_exists('grade_items');
        if ($gradeready) {
            $none = defined('GRADE_TYPE_NONE') ? (int)GRADE_TYPE_NONE : 0;
            $text = defined('GRADE_TYPE_TEXT') ? (int)GRADE_TYPE_TEXT : 3;
            $graderows = self::fetch_in_pair(
                $quizids,
                $userids,
                'gquiz',
                'guser',
                function ($quizsql, array $quizparams, $usersql, array $userparams) {
                    global $DB;
                    $params = array_merge($quizparams, $userparams);
                    $params['itemtype'] = 'mod';
                    $params['itemmodule'] = 'quiz';
                    $sql = "SELECT gg.id, gi.iteminstance AS quizid, gi.courseid, gi.gradetype,
                                   gg.userid, gg.finalgrade
                              FROM {grade_grades} gg
                              JOIN {grade_items} gi ON gi.id = gg.itemid
                             WHERE gi.itemtype = :itemtype
                               AND gi.itemmodule = :itemmodule
                               AND gi.itemnumber = 0
                               AND gi.iteminstance {$quizsql}
                               AND gg.userid {$usersql}";
                    $found = $DB->get_records_sql($sql, $params);
                    return is_array($found) ? $found : [];
                }
            );
            foreach ($graderows as $row) {
                $quizid = (int)$row->quizid;
                $userid = (int)$row->userid;
                if ($quizid <= 0 || $userid <= 0 || empty($cmidsbyquiz[$quizid])) {
                    continue;
                }
                $gradetype = (int)$row->gradetype;
                if ($gradetype === $none || $gradetype === $text) {
                    continue;
                }
                if ($row->finalgrade === null || $row->finalgrade === '') {
                    continue;
                }
                foreach ($cmidsbyquiz[$quizid] as $cmid) {
                    if (!isset($resolved[$cmid])) {
                        continue;
                    }
                    if ((int)$resolved[$cmid]['courseid'] !== (int)$row->courseid) {
                        continue;
                    }
                    if (!isset($scores[$cmid])) {
                        $scores[$cmid] = [];
                    }
                    $scores[$cmid][$userid] = (float)$row->finalgrade;
                }
            }
        }

        $attemptfallback = self::table_exists('quiz_attempts') && self::table_exists('quiz');
        $bundle['attemptfallback'] = $attemptfallback;
        if ($attemptfallback) {
            $needquiz = [];
            $needuser = [];
            foreach ($resolved as $cmid => $meta) {
                foreach ($userids as $userid) {
                    if (!isset($scores[$cmid][$userid])) {
                        $needquiz[$meta['quizid']] = $meta['quizid'];
                        $needuser[$userid] = $userid;
                    }
                }
            }
            if (!empty($needquiz) && !empty($needuser)) {
                $quizrows = [];
                $quizmeta = self::fetch_in(array_values($needquiz), 'quiz', function ($insql, array $params) {
                    global $DB;
                    $sql = "SELECT id, grade, sumgrades
                              FROM {quiz}
                             WHERE id {$insql}";
                    $found = $DB->get_records_sql($sql, $params);
                    return is_array($found) ? $found : [];
                });
                foreach ($quizmeta as $quiz) {
                    $quizrows[(int)$quiz->id] = $quiz;
                }
                $attempts = self::fetch_in_pair(
                    array_values($needquiz),
                    array_values($needuser),
                    'aq',
                    'au',
                    function ($quizsql, array $quizparams, $usersql, array $userparams) {
                        global $DB;
                        $params = array_merge($quizparams, $userparams);
                        $params['finished'] = 'finished';
                        $sql = "SELECT id, quiz, userid, sumgrades
                                  FROM {quiz_attempts}
                                 WHERE state = :finished
                                   AND quiz {$quizsql}
                                   AND userid {$usersql}";
                        $found = $DB->get_records_sql($sql, $params);
                        return is_array($found) ? $found : [];
                    }
                );
                $best = [];
                foreach ($attempts as $attempt) {
                    $key = (int)$attempt->quiz . ':' . (int)$attempt->userid;
                    if (!isset($best[$key]) || self::better_attempt($attempt, $best[$key])) {
                        $best[$key] = $attempt;
                    }
                }
                foreach ($best as $attempt) {
                    $quizid = (int)$attempt->quiz;
                    $userid = (int)$attempt->userid;
                    if (empty($quizrows[$quizid]) || empty($cmidsbyquiz[$quizid])) {
                        continue;
                    }
                    $quiz = $quizrows[$quizid];
                    if ((float)$quiz->sumgrades <= 0) {
                        continue;
                    }
                    $score = ((float)$attempt->sumgrades / (float)$quiz->sumgrades) * (float)$quiz->grade;
                    foreach ($cmidsbyquiz[$quizid] as $cmid) {
                        if (isset($scores[$cmid][$userid])) {
                            continue;
                        }
                        if (!isset($scores[$cmid])) {
                            $scores[$cmid] = [];
                        }
                        $scores[$cmid][$userid] = $score;
                    }
                }
            }
        }

        $bundle['scores'] = $scores;
        return $bundle;
    }

    /**
     * MariaDB/MySQL ORDER BY sumgrades DESC, id DESC: null sums sort last.
     *
     * @param \stdClass $candidate
     * @param \stdClass $current
     * @return bool
     */
    private static function better_attempt(\stdClass $candidate, \stdClass $current): bool {
        $cnull = ($candidate->sumgrades === null || $candidate->sumgrades === '');
        $nnull = ($current->sumgrades === null || $current->sumgrades === '');
        if ($cnull !== $nnull) {
            return $nnull;
        }
        if (!$cnull && (float)$candidate->sumgrades !== (float)$current->sumgrades) {
            return (float)$candidate->sumgrades > (float)$current->sumgrades;
        }
        return (int)$candidate->id > (int)$current->id;
    }

    /**
     * Attendance 〔參〕 outcomes, batched.
     *
     * Prefer-slot logs follow check_present_on_cmid(): exactly one log wins;
     * more than one log (get_record() would return false) falls through to the
     * activity-wide present / any-log rules.
     *
     * @param array<int,\stdClass> $enrols
     * @param array<int,\stdClass> $sessions
     * @param array<string,\stdClass[]> $components
     * @return array
     */
    private static function load_attendance(array $enrols, array $sessions, array $components): array {
        $bundle = [
            'resolved' => [],
            'presentids' => [],
            'preferlogs' => [],
            'presentusers' => [],
            'anyusers' => [],
        ];
        if (!self::attendance_tables_ready()) {
            return $bundle;
        }

        $cmids = [];
        foreach ($sessions as $session) {
            $level = (string)$session->certlevel;
            if (empty($components[$level])) {
                continue;
            }
            foreach ($components[$level] as $component) {
                if ((string)$component->type !== assessment_manager::TYPE_ATTENDANCE) {
                    continue;
                }
                $cmid = self::attendance_cmid($component, $session);
                if ($cmid > 0) {
                    $cmids[$cmid] = $cmid;
                }
            }
        }
        $cmids = array_values($cmids);
        if (empty($cmids)) {
            return $bundle;
        }

        $userids = [];
        foreach ($enrols as $enrol) {
            $userid = (int)$enrol->userid;
            if ($userid > 0) {
                $userids[$userid] = $userid;
            }
        }
        $userids = array_values($userids);

        $modulerows = self::fetch_in($cmids, 'acm', function ($insql, array $params) {
            global $DB;
            $params['modname'] = 'attendance';
            $sql = "SELECT cm.id AS cmid, cm.instance AS attendanceid
                      FROM {course_modules} cm
                      JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                      JOIN {attendance} a ON a.id = cm.instance
                     WHERE cm.deletioninprogress = 0
                       AND cm.id {$insql}";
            $found = $DB->get_records_sql($sql, $params);
            return is_array($found) ? $found : [];
        });
        $resolved = [];
        $attendanceids = [];
        foreach ($modulerows as $row) {
            $cmid = (int)$row->cmid;
            $attendanceid = (int)$row->attendanceid;
            if ($cmid <= 0 || $attendanceid <= 0) {
                continue;
            }
            $resolved[$cmid] = $attendanceid;
            $attendanceids[$attendanceid] = $attendanceid;
        }
        $bundle['resolved'] = $resolved;
        if (empty($attendanceids)) {
            return $bundle;
        }

        $statusrows = self::fetch_in(array_values($attendanceids), 'ast', function ($insql, array $params) {
            global $DB;
            $sql = "SELECT id, attendanceid, acronym, description
                      FROM {attendance_statuses}
                     WHERE deleted = 0
                       AND attendanceid {$insql}";
            $found = $DB->get_records_sql($sql, $params);
            return is_array($found) ? $found : [];
        });
        $byattendance = [];
        foreach ($statusrows as $row) {
            $aid = (int)$row->attendanceid;
            if (!isset($byattendance[$aid])) {
                $byattendance[$aid] = [];
            }
            $byattendance[$aid][] = $row;
        }
        $presentids = [];
        foreach ($attendanceids as $attendanceid) {
            $presentids[$attendanceid] = self::present_status_ids(
                isset($byattendance[$attendanceid]) ? $byattendance[$attendanceid] : []
            );
        }
        $bundle['presentids'] = $presentids;

        if (empty($userids)) {
            return $bundle;
        }

        $preferids = [];
        foreach ($sessions as $session) {
            $level = (string)$session->certlevel;
            if (empty($components[$level])) {
                continue;
            }
            foreach ($components[$level] as $component) {
                if ((string)$component->type !== assessment_manager::TYPE_ATTENDANCE) {
                    continue;
                }
                $cmid = self::attendance_cmid($component, $session);
                $prefer = self::attendance_prefer($cmid, $session, $resolved);
                if ($prefer > 0) {
                    $preferids[$prefer] = $prefer;
                }
            }
        }
        if (!empty($preferids)) {
            $preferrows = self::fetch_in_pair(
                array_values($preferids),
                $userids,
                'ps',
                'pu',
                function ($sesssql, array $sessparams, $usersql, array $userparams) {
                    global $DB;
                    $params = array_merge($sessparams, $userparams);
                    $sql = "SELECT l.id, l.sessionid, l.studentid, l.statusid
                              FROM {attendance_log} l
                             WHERE l.sessionid {$sesssql}
                               AND l.studentid {$usersql}";
                    $found = $DB->get_records_sql($sql, $params);
                    return is_array($found) ? $found : [];
                }
            );
            $preferlogs = [];
            foreach ($preferrows as $row) {
                $key = (int)$row->sessionid . ':' . (int)$row->studentid;
                if (!isset($preferlogs[$key])) {
                    $preferlogs[$key] = [
                        'count' => 1,
                        'statusid' => (int)$row->statusid,
                    ];
                } else {
                    $preferlogs[$key]['count']++;
                }
            }
            $bundle['preferlogs'] = $preferlogs;
        }

        $logrows = self::fetch_in_pair(
            array_values($attendanceids),
            $userids,
            'la',
            'lu',
            function ($aidsql, array $aidparams, $usersql, array $userparams) {
                global $DB;
                $params = array_merge($aidparams, $userparams);
                $sql = "SELECT l.id, l.studentid, l.statusid, s.attendanceid
                          FROM {attendance_log} l
                          JOIN {attendance_sessions} s ON s.id = l.sessionid
                         WHERE s.attendanceid {$aidsql}
                           AND l.studentid {$usersql}";
                $found = $DB->get_records_sql($sql, $params);
                return is_array($found) ? $found : [];
            }
        );
        $presentusers = [];
        $anyusers = [];
        foreach ($logrows as $row) {
            $aid = (int)$row->attendanceid;
            $userid = (int)$row->studentid;
            if ($aid <= 0 || $userid <= 0) {
                continue;
            }
            if (!isset($anyusers[$aid])) {
                $anyusers[$aid] = [];
            }
            $anyusers[$aid][$userid] = true;
            $ids = isset($presentids[$aid]) ? $presentids[$aid] : [];
            if (in_array((int)$row->statusid, $ids, true)) {
                if (!isset($presentusers[$aid])) {
                    $presentusers[$aid] = [];
                }
                $presentusers[$aid][$userid] = true;
            }
        }
        $bundle['presentusers'] = $presentusers;
        $bundle['anyusers'] = $anyusers;
        return $bundle;
    }

    /**
     * Same 〔參〕 acronym / description rules as attendance_helper::present_status_ids().
     *
     * @param \stdClass[] $rows
     * @return int[]
     */
    private static function present_status_ids(array $rows): array {
        $ids = [];
        $acronyms = ['參', 'PR', 'Pr', 'P', 'Present', '出席'];
        foreach ($rows as $row) {
            $acronym = trim((string)($row->acronym ?? ''));
            $matched = false;
            foreach ($acronyms as $want) {
                if (strcasecmp($acronym, $want) === 0) {
                    $ids[] = (int)$row->id;
                    $matched = true;
                    break;
                }
            }
            if ($matched) {
                continue;
            }
            $desc = trim((string)($row->description ?? ''));
            $descl = \core_text::strtolower($desc);
            if ($desc === '出席' || $desc === '參' || $descl === 'present'
                    || strpos($desc, '〔參〕') !== false) {
                $ids[] = (int)$row->id;
            }
        }
        $unique = [];
        foreach ($ids as $id) {
            $unique[$id] = $id;
        }
        return array_values($unique);
    }

    /**
     * @param \stdClass $component
     * @param \stdClass $session
     * @return int
     */
    private static function attendance_cmid(\stdClass $component, \stdClass $session): int {
        $cmid = (int)$component->quizcmid;
        if ($cmid <= 0) {
            $cmid = (int)catalog_manager::get_attendance_cmid_for_level((string)$component->certlevel);
        }
        if ($cmid <= 0 && !empty($session->attendancecmid)) {
            $cmid = (int)$session->attendancecmid;
        }
        return $cmid;
    }

    /**
     * @param int $cmid
     * @param \stdClass $session
     * @param array $resolved cmid => attendanceid
     * @return int
     */
    private static function attendance_prefer(int $cmid, \stdClass $session, array $resolved): int {
        if ($cmid <= 0 || empty($session->attendancesessid) || !isset($resolved[$cmid])) {
            return 0;
        }
        $sesscm = !empty($session->attendancecmid) ? (int)$session->attendancecmid : $cmid;
        if ($sesscm === $cmid) {
            return (int)$session->attendancesessid;
        }
        return 0;
    }

    /**
     * @param \stdClass $enrol
     * @param \stdClass $session
     * @param array $context
     * @return bool|null
     */
    private static function overall_for(\stdClass $enrol, \stdClass $session, array $context) {
        $level = (string)$session->certlevel;
        $components = isset($context['components'][$level]) ? $context['components'][$level] : [];
        if (empty($components)) {
            return null;
        }

        $pending = false;
        $failed = false;
        foreach ($components as $component) {
            $type = (string)$component->type;
            if ($type === assessment_manager::TYPE_QUIZ) {
                $state = self::quiz_state((int)$enrol->userid, $component, $context);
            } else if ($type === assessment_manager::TYPE_ATTENDANCE) {
                $state = self::attendance_state((int)$enrol->userid, $component, $session, $context);
            } else {
                $state = self::manual_state($enrol, $component, $context);
            }
            if ($state === 'pending') {
                $pending = true;
            } else if ($state !== 'pass') {
                $failed = true;
            }
        }
        if ($pending) {
            return null;
        }
        if ($failed) {
            return false;
        }
        return true;
    }

    /**
     * @param int $userid
     * @param \stdClass $component
     * @param array $context
     * @return string pass|fail|pending
     */
    private static function quiz_state(int $userid, \stdClass $component, array $context): string {
        $cmid = (int)$component->quizcmid;
        if ($cmid <= 0 || empty($context['quizresolved'][$cmid])) {
            return 'pending';
        }
        if (isset($context['quizscores'][$cmid][$userid])) {
            $pass = (float)$component->passscore;
            if ((float)$context['quizscores'][$cmid][$userid] >= $pass) {
                return 'pass';
            }
            return 'fail';
        }
        // No stored grade and no finished attempt: check_quiz_component() fails
        // the component (written_no_grade). If the attempt tables are missing,
        // leave it pending instead of inventing that failure.
        if (empty($context['attemptfallback'])) {
            return 'pending';
        }
        return 'fail';
    }

    /**
     * @param int $userid
     * @param \stdClass $component
     * @param \stdClass $session
     * @param array $context
     * @return string pass|fail|pending
     */
    private static function attendance_state(int $userid, \stdClass $component, \stdClass $session, array $context): string {
        $cmid = self::attendance_cmid($component, $session);
        $resolved = $context['attresolved'];
        if ($userid <= 0 || $cmid <= 0 || !isset($resolved[$cmid])) {
            return 'pending';
        }
        $attendanceid = (int)$resolved[$cmid];
        $presentids = isset($context['presentids'][$attendanceid])
            ? $context['presentids'][$attendanceid]
            : [];
        $prefer = self::attendance_prefer($cmid, $session, $resolved);
        if ($prefer > 0) {
            $key = $prefer . ':' . $userid;
            if (isset($context['preferlogs'][$key]) && (int)$context['preferlogs'][$key]['count'] === 1) {
                $statusid = (int)$context['preferlogs'][$key]['statusid'];
                if (in_array($statusid, $presentids, true)) {
                    return 'pass';
                }
                return 'fail';
            }
        }
        if (empty($presentids)) {
            return 'pending';
        }
        if (!empty($context['presentusers'][$attendanceid][$userid])) {
            return 'pass';
        }
        if (!empty($context['anyusers'][$attendanceid][$userid])) {
            return 'fail';
        }
        return 'pending';
    }

    /**
     * @param \stdClass $enrol
     * @param \stdClass $component
     * @param array $context
     * @return string pass|fail|pending
     */
    private static function manual_state(\stdClass $enrol, \stdClass $component, array $context): string {
        $pending = true;
        $passed = null;
        $componentid = (int)$component->id;
        if ($componentid > 0) {
            $key = (int)$enrol->id . ':' . $componentid;
            if (empty($context['manualdupes'][$key]) && isset($context['manual'][$key])) {
                $row = $context['manual'][$key];
                if ($row->score !== null && $row->score !== '') {
                    $pending = false;
                    $passed = ((int)$row->passed === 1);
                }
            }
        }
        if ($pending && (string)$component->code === assessment_manager::CODE_PRACTICAL
                && $enrol->practicalscore !== null && $enrol->practicalscore !== '') {
            $pending = false;
            $passed = ((int)$enrol->practicalpass === 1);
        }
        if ($pending || $passed === null) {
            return 'pending';
        }
        if ($passed) {
            return 'pass';
        }
        return 'fail';
    }

    /**
     * @return bool
     */
    private static function attendance_tables_ready(): bool {
        return self::table_exists('course_modules')
            && self::table_exists('modules')
            && self::table_exists('attendance')
            && self::table_exists('attendance_sessions')
            && self::table_exists('attendance_log')
            && self::table_exists('attendance_statuses');
    }

    /**
     * @param string $table
     * @return bool
     */
    private static function table_exists(string $table): bool {
        global $DB;
        return $DB->get_manager()->table_exists($table);
    }

    /**
     * @param int[] $ids
     * @return int[]
     */
    private static function int_ids(array $ids): array {
        $out = [];
        foreach ($ids as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $out[$id] = $id;
            }
        }
        return array_values($out);
    }

    /**
     * @param string[] $values
     * @return string[]
     */
    private static function string_keys(array $values): array {
        $out = [];
        foreach ($values as $value) {
            $value = (string)$value;
            $out[$value] = $value;
        }
        return array_values($out);
    }

    /**
     * @param array $values
     * @param string $prefix
     * @param callable $fetch
     * @return array
     */
    private static function fetch_in(array $values, $prefix, callable $fetch): array {
        global $DB;
        $values = array_values($values);
        if (empty($values)) {
            return [];
        }
        $rows = [];
        $chunkindex = 0;
        foreach (array_chunk($values, self::IN_CHUNK) as $chunk) {
            $chunkindex++;
            list($insql, $params) = $DB->get_in_or_equal(
                $chunk,
                SQL_PARAMS_NAMED,
                $prefix . $chunkindex . 'x'
            );
            $part = $fetch($insql, $params);
            if (!is_array($part)) {
                continue;
            }
            foreach ($part as $row) {
                $rows[] = $row;
            }
        }
        return $rows;
    }

    /**
     * @param array $left
     * @param array $right
     * @param string $leftprefix
     * @param string $rightprefix
     * @param callable $fetch
     * @return array
     */
    private static function fetch_in_pair(array $left, array $right, $leftprefix, $rightprefix, callable $fetch): array {
        global $DB;
        $left = array_values($left);
        $right = array_values($right);
        if (empty($left) || empty($right)) {
            return [];
        }
        $rows = [];
        $leftindex = 0;
        foreach (array_chunk($left, self::IN_CHUNK) as $leftchunk) {
            $leftindex++;
            $rightindex = 0;
            foreach (array_chunk($right, self::IN_CHUNK) as $rightchunk) {
                $rightindex++;
                list($leftsql, $leftparams) = $DB->get_in_or_equal(
                    $leftchunk,
                    SQL_PARAMS_NAMED,
                    $leftprefix . $leftindex . 'x'
                );
                list($rightsql, $rightparams) = $DB->get_in_or_equal(
                    $rightchunk,
                    SQL_PARAMS_NAMED,
                    $rightprefix . $rightindex . 'x'
                );
                $part = $fetch($leftsql, $leftparams, $rightsql, $rightparams);
                if (!is_array($part)) {
                    continue;
                }
                foreach ($part as $row) {
                    $rows[] = $row;
                }
            }
        }
        return $rows;
    }
}
