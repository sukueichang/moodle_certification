<?php
/**
 * Instructor site-wide student search. Read-only. Does not expose contact fields.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class student_search_service {

    public const SCOPE_ALL = 'all';
    public const SCOPE_MINE = 'mine';

    public const STATUS_PASSED = 'passed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_INPROGRESS = 'inprogress';
    public const STATUS_NONE = 'none';

    public const PERPAGE = 20;

    /**
     * Whether this level has a written exam.
     *
     * @param string $level
     * @return bool
     */
    public static function written_applies(string $level): bool {
        return assessment_manager::has_written_exam($level);
    }

    /**
     * Whether this level has a practical or attendance assessment.
     *
     * @param string $level
     * @return bool
     */
    public static function practical_applies(string $level): bool {
        return self::practical_required($level);
    }

    /**
     * @param array $filters
     * @return bool
     */
    public static function has_valid_criteria(array $filters): bool {
        if (trim((string)($filters['q'] ?? '')) !== '') {
            return true;
        }
        if (trim((string)($filters['school'] ?? '')) !== '') {
            return true;
        }
        if (self::normalise_passed_filter((string)($filters['passed'] ?? '')) !== '') {
            return true;
        }
        return ((string)($filters['scope'] ?? self::SCOPE_ALL)) === self::SCOPE_MINE;
    }

    /**
     * @param string $passed
     * @return string
     */
    public static function normalise_passed_filter(string $passed): string {
        $passed = trim($passed);
        if (in_array($passed, [session_manager::LEVEL_BASIC, session_manager::LEVEL_INTERMEDIATE, session_manager::LEVEL_ADVANCED], true)) {
            return $passed;
        }
        return '';
    }

    /**
     * @param string $scope
     * @return string
     */
    public static function normalise_scope(string $scope): string {
        return $scope === self::SCOPE_MINE ? self::SCOPE_MINE : self::SCOPE_ALL;
    }

    /**
     * Distinct school / unit names for the searchable dropdown.
     *
     * @return string[]
     */
    public static function school_options(): array {
        global $DB;

        list($universesql, $params) = self::universe_sql();
        $sql = "SELECT DISTINCT u.institution
                  FROM {user} u
                 WHERE u.deleted = 0
                   AND u.id IN ($universesql)
                   AND u.institution IS NOT NULL
                   AND u.institution <> ''
              ORDER BY u.institution ASC";
        $rows = $DB->get_records_sql($sql, $params);
        $schools = [];
        foreach ($rows as $row) {
            $name = trim((string)$row->institution);
            if ($name !== '') {
                $schools[$name] = $name;
            }
        }
        return array_values($schools);
    }

    /**
     * @param array $filters
     * @param int $instructorid
     * @param int $page
     * @param int $perpage
     * @return array{total:int,page:int,perpage:int,rows:array}
     */
    public static function search(array $filters, int $instructorid, int $page = 0, int $perpage = self::PERPAGE): array {
        $page = max(0, $page);
        $perpage = max(1, $perpage);
        if (!self::has_valid_criteria($filters)) {
            return [
                'total' => 0,
                'page' => $page,
                'perpage' => $perpage,
                'rows' => [],
            ];
        }
        $matched = self::matched_userids($filters, $instructorid);
        $total = count($matched);
        $slice = array_slice($matched, $page * $perpage, $perpage);
        $rows = [];
        foreach ($slice as $userid) {
            $row = self::result_row((int)$userid, $instructorid);
            if ($row) {
                $rows[] = $row;
            }
        }
        return [
            'total' => $total,
            'page' => $page,
            'perpage' => $perpage,
            'rows' => $rows,
        ];
    }

    /**
     * Read-only student record. Returns null when the user is outside the student universe.
     *
     * @param int $userid
     * @param int $instructorid
     * @return array|null
     */
    public static function detail(int $userid, int $instructorid): ?array {
        if (!self::is_searchable_student($userid)) {
            return null;
        }
        $row = self::result_row($userid, $instructorid);
        if (!$row) {
            return null;
        }
        $row['history'] = self::history_rows($userid);
        return $row;
    }

    /**
     * @param int $userid
     * @return bool
     */
    public static function is_searchable_student(int $userid): bool {
        global $DB;
        if ($userid < 2) {
            return false;
        }
        list($universesql, $params) = self::universe_sql();
        $params['checkid'] = $userid;
        return $DB->record_exists_sql(
            "SELECT u.id FROM {user} u WHERE u.id = :checkid AND u.deleted = 0 AND u.id IN ($universesql)",
            $params
        );
    }

    /**
     * My students: the current instructor was the assigned teaching instructor.
     *
     * @param int $userid
     * @param int $instructorid
     * @return bool
     */
    public static function is_my_student(int $userid, int $instructorid): bool {
        global $DB;
        if ($userid < 2 || $instructorid < 2) {
            return false;
        }
        return $DB->record_exists_sql(
            "SELECT e.id
               FROM {local_tm_cert_enrols} e
               JOIN {local_tm_cert_sessions} s ON s.id = e.sessionid
              WHERE e.userid = :userid
                AND e.status <> :cancelled
                AND s.instructorid = :instructorid",
            [
                'userid' => $userid,
                'cancelled' => enrolment_manager::ENROL_CANCELLED,
                'instructorid' => $instructorid,
            ]
        );
    }

    /**
     * @param array $filters
     * @param int $instructorid
     * @return int[]
     */
    private static function matched_userids(array $filters, int $instructorid): array {
        global $DB;

        list($universesql, $params) = self::universe_sql();
        $where = ["u.deleted = 0", "u.id IN ($universesql)"];

        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $fullname = $DB->sql_fullname('u.firstname', 'u.lastname');
            $zhname = $DB->sql_concat('u.lastname', "' '", 'u.firstname');
            $compactname = $DB->sql_concat('u.lastname', 'u.firstname');
            $compactnameen = $DB->sql_concat('u.firstname', 'u.lastname');
            $nameparts = [
                $DB->sql_like($fullname, ':qname', false),
                $DB->sql_like($zhname, ':qzhname', false),
                $DB->sql_like($compactname, ':qcompact', false),
                $DB->sql_like($compactnameen, ':qcompacten', false),
                $DB->sql_like('u.firstname', ':qfn', false),
                $DB->sql_like('u.lastname', ':qln', false),
                $DB->sql_like('c.candidateid', ':qcand', false),
            ];
            if (preg_match('/^\d{6}$/', $q)) {
                $nameparts[] = $DB->sql_like('u.username', ':quser', false);
            }
            $where[] = '(' . implode(' OR ', $nameparts) . ')';
            $like = '%' . $DB->sql_like_escape($q) . '%';
            $params['qname'] = $like;
            $params['qzhname'] = $like;
            $params['qcompact'] = $like;
            $params['qcompacten'] = $like;
            $params['qfn'] = $like;
            $params['qln'] = $like;
            $params['qcand'] = $like;
            if (preg_match('/^\d{6}$/', $q)) {
                $params['quser'] = $like;
            }
        }

        $school = trim((string)($filters['school'] ?? ''));
        if ($school !== '') {
            $where[] = $DB->sql_like('u.institution', ':school', false);
            $params['school'] = '%' . $DB->sql_like_escape($school) . '%';
        }

        if (self::normalise_scope((string)($filters['scope'] ?? '')) === self::SCOPE_MINE) {
            $where[] = "EXISTS (
                SELECT 1
                  FROM {local_tm_cert_enrols} me
                  JOIN {local_tm_cert_sessions} ms ON ms.id = me.sessionid
                 WHERE me.userid = u.id
                   AND me.status <> :minecancelled
                   AND ms.instructorid = :mineinstructor
            )";
            $params['minecancelled'] = enrolment_manager::ENROL_CANCELLED;
            $params['mineinstructor'] = $instructorid;
        }

        $sql = "SELECT u.id, u.lastname, u.firstname
                  FROM {user} u
             LEFT JOIN {local_tm_cert_candidates} c ON c.userid = u.id
                 WHERE " . implode(' AND ', $where) . "
              ORDER BY u.lastname ASC, u.firstname ASC, u.id ASC";
        $records = $DB->get_records_sql($sql, $params);

        $passed = self::normalise_passed_filter((string)($filters['passed'] ?? ''));
        $ids = [];
        foreach ($records as $record) {
            $userid = (int)$record->id;
            if ($passed !== '') {
                $snapshot = self::level_snapshot($userid, $passed);
                if ($snapshot['status'] !== self::STATUS_PASSED) {
                    continue;
                }
            }
            $ids[] = $userid;
        }
        return $ids;
    }

    /**
     * @param int $userid
     * @param int $instructorid
     * @return array|null
     */
    private static function result_row(int $userid, int $instructorid): ?array {
        global $DB;

        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0],
            'id, firstname, lastname, middlename, alternatename, firstnamephonetic, lastnamephonetic, institution, department');
        if (!$user) {
            return null;
        }
        $candidate = candidate_manager::get_candidate_id($userid);
        $levels = [];
        foreach ([session_manager::LEVEL_BASIC, session_manager::LEVEL_INTERMEDIATE, session_manager::LEVEL_ADVANCED] as $level) {
            $levels[$level] = self::level_snapshot($userid, $level);
        }
        return [
            'userid' => $userid,
            'fullname' => fullname($user),
            'candidateid' => $candidate !== null ? (string)$candidate : '',
            'institution' => trim((string)$user->institution),
            'department' => trim((string)$user->department),
            'mine' => self::is_my_student($userid, $instructorid),
            'levels' => $levels,
        ];
    }

    /**
     * Qualification status is separate from the latest written score.
     *
     * @param int $userid
     * @param string $level
     * @return array{status:string,score:?float}
     */
    public static function level_snapshot(int $userid, string $level): array {
        $score = self::latest_written_score($userid, $level);
        if (self::has_qualification($userid, $level)) {
            return ['status' => self::STATUS_PASSED, 'score' => $score];
        }

        $enrols = self::level_enrols($userid, $level);
        $writtenmap = self::written_scores_for_level($userid, $level);
        $sawfail = false;
        $sawpending = false;
        foreach ($enrols as $enrol) {
            $written = array_key_exists((int)$enrol->id, $writtenmap) ? $writtenmap[(int)$enrol->id] : null;
            $sitting = self::sitting_search_result($userid, $enrol, $level, $written);
            if ($sitting['final'] === self::STATUS_PASSED) {
                return ['status' => self::STATUS_PASSED, 'score' => $score];
            }
            if ($sitting['final'] === self::STATUS_INPROGRESS) {
                $sawpending = true;
            } else if ($sitting['final'] === self::STATUS_FAILED) {
                $sawfail = true;
            }
        }
        if ($sawpending) {
            return ['status' => self::STATUS_INPROGRESS, 'score' => $score];
        }
        if ($sawfail) {
            return ['status' => self::STATUS_FAILED, 'score' => $score];
        }

        $historical = self::historical_status($userid, $level);
        if ($historical !== self::STATUS_NONE) {
            return ['status' => $historical, 'score' => $score];
        }
        return ['status' => self::STATUS_NONE, 'score' => $score];
    }

    /**
     * Obtained qualification stays passed after a later failed retake.
     *
     * @param int $userid
     * @param string $level
     * @return bool
     */
    private static function has_qualification(int $userid, string $level): bool {
        $eval = prerequisite_helper::evaluate_level_pass($userid, $level);
        if (!empty($eval['passed'])) {
            return true;
        }
        $cert = certificate_helper::get_level_certificate_availability($userid, $level);
        if (!empty($cert['available']) && (($cert['status'] ?? '') === certificate_helper::STATUS_ISSUED)) {
            return true;
        }
        // Current written result can fail after a later retake. An obtained
        // qualification still requires a previous written pass plus practical pass.
        if (empty($eval['practical_ok'])) {
            return false;
        }
        if (empty($eval['written_required'])) {
            return false;
        }
        return self::written_ever_passed($userid, $level);
    }

    /**
     * Whether the student has ever met the written pass score for this level.
     *
     * @param int $userid
     * @param string $level
     * @return bool
     */
    private static function written_ever_passed(int $userid, string $level): bool {
        global $DB;

        if (!assessment_manager::has_written_exam($level)) {
            return true;
        }
        $passscore = assessment_manager::written_pass_score($level);
        $current = assessment_manager::check_written_result($userid, $level);
        if (!empty($current['passed'])) {
            return true;
        }

        $cmid = assessment_manager::written_quiz_cmid($level);
        if ($cmid <= 0) {
            return false;
        }
        $cm = $DB->get_record('course_modules', ['id' => $cmid, 'deletioninprogress' => 0], 'id, instance, course');
        if (!$cm) {
            return false;
        }

        if ($DB->get_manager()->table_exists('quiz_attempts')) {
            $quiz = $DB->get_record('quiz', ['id' => (int)$cm->instance], 'id, grade, sumgrades');
            if ($quiz && (float)$quiz->sumgrades > 0) {
                $attempts = $DB->get_records_sql(
                    "SELECT qa.id, qa.sumgrades
                       FROM {quiz_attempts} qa
                      WHERE qa.quiz = :quiz
                        AND qa.userid = :userid
                        AND qa.state = :finished
                        AND qa.preview = 0
                        AND qa.timefinish > 0",
                    [
                        'quiz' => (int)$cm->instance,
                        'userid' => $userid,
                        'finished' => 'finished',
                    ]
                );
                foreach ($attempts as $attempt) {
                    $score = ((float)$attempt->sumgrades / (float)$quiz->sumgrades) * (float)$quiz->grade;
                    if ($score >= $passscore) {
                        return true;
                    }
                }
            }
        }

        if ($DB->get_manager()->table_exists('grade_grades_history')) {
            $item = $DB->get_record_sql(
                "SELECT gi.id
                   FROM {grade_items} gi
                  WHERE gi.courseid = :course
                    AND gi.itemmodule = :module
                    AND gi.iteminstance = :instance",
                [
                    'course' => (int)$cm->course,
                    'module' => 'quiz',
                    'instance' => (int)$cm->instance,
                ]
            );
            if ($item) {
                $pasthistory = $DB->record_exists_sql(
                    "SELECT gh.id
                       FROM {grade_grades_history} gh
                      WHERE gh.itemid = :itemid
                        AND gh.userid = :userid
                        AND gh.finalgrade IS NOT NULL
                        AND gh.finalgrade >= :passscore",
                    [
                        'itemid' => (int)$item->id,
                        'userid' => $userid,
                        'passscore' => $passscore,
                    ]
                );
                if ($pasthistory) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Latest finished written score. Null when the level has no written exam or no score.
     *
     * @param int $userid
     * @param string $level
     * @return float|null
     */
    public static function latest_written_score(int $userid, string $level): ?float {
        if (!assessment_manager::has_written_exam($level)) {
            return null;
        }
        // Same source as certification judgment: gradebook first, then a finished attempt.
        $written = assessment_manager::check_written_result($userid, $level);
        if ($written['score'] !== null) {
            return (float)$written['score'];
        }
        return null;
    }

    /**
     * @param int $userid
     * @return array
     */
    private static function history_rows(int $userid): array {
        global $DB;

        $rows = [];
        $enrols = $DB->get_records_sql(
            "SELECT e.id, e.sessionid, e.practicalscore, e.practicalpass, e.status,
                    s.name, s.certlevel, s.starttime, s.endtime, s.sessionkind
               FROM {local_tm_cert_enrols} e
               JOIN {local_tm_cert_sessions} s ON s.id = e.sessionid
              WHERE e.userid = :userid
                AND e.status <> :cancelled
           ORDER BY s.starttime DESC, e.id DESC",
            [
                'userid' => $userid,
                'cancelled' => enrolment_manager::ENROL_CANCELLED,
            ]
        );
        $levelsseen = [];
        $writtenmaps = [];
        foreach ($enrols as $enrol) {
            $level = (string)$enrol->certlevel;
            $kind = (string)($enrol->sessionkind ?? session_manager::KIND_EXAM);
            $levelsseen[$level] = true;
            if (!isset($writtenmaps[$level])) {
                $writtenmaps[$level] = self::written_scores_for_level($userid, $level);
            }
            $written = array_key_exists((int)$enrol->id, $writtenmaps[$level])
                ? $writtenmaps[$level][(int)$enrol->id]
                : null;
            $sitting = self::sitting_search_result($userid, $enrol, $level, $written);
            $rows[] = [
                'level' => $level,
                'when' => (int)$enrol->starttime,
                'endtime' => (int)$enrol->endtime,
                'sessionname' => (string)$enrol->name,
                'sessionkind' => $kind === session_manager::KIND_INSTRUCTOR ? session_manager::KIND_INSTRUCTOR : session_manager::KIND_EXAM,
                'writtenscore' => $sitting['written'],
                'practical' => $sitting['practical'],
                'final' => $sitting['final'],
                'source' => 'enrol',
            ];
        }

        foreach ([session_manager::LEVEL_BASIC, session_manager::LEVEL_INTERMEDIATE, session_manager::LEVEL_ADVANCED] as $level) {
            if (!empty($levelsseen[$level])) {
                continue;
            }
            foreach (self::historical_history_rows($userid, $level) as $history) {
                $rows[] = $history;
            }
        }

        usort($rows, function($a, $b) {
            if ((int)$a['when'] === (int)$b['when']) {
                return 0;
            }
            return ((int)$a['when'] > (int)$b['when']) ? -1 : 1;
        });
        return $rows;
    }

    /**
     * Historical certificate or quiz rows when the level has no regular exam enrolment.
     *
     * @param int $userid
     * @param string $level
     * @return array
     */
    private static function historical_history_rows(int $userid, string $level): array {
        $rows = [];
        $cert = certificate_helper::get_level_certificate_availability($userid, $level);
        if (!empty($cert['available']) && (($cert['status'] ?? '') === certificate_helper::STATUS_ISSUED) && !empty($cert['row'])) {
            $issued = $cert['row'];
            $when = 0;
            if (!empty($issued->timecreated)) {
                $when = (int)$issued->timecreated;
            }
            $rows[] = [
                'level' => $level,
                'when' => $when,
                'endtime' => 0,
                'sessionname' => get_string('student_search_history_certificate', 'local_tm_certification'),
                'sessionkind' => session_manager::KIND_EXAM,
                'writtenscore' => null,
                'practical' => ['label' => self::STATUS_NONE, 'score' => null],
                'final' => self::STATUS_PASSED,
                'source' => 'certificate',
            ];
        }

        $practical = self::historical_practical($userid, $level);
        $attempts = self::finished_written_attempts($userid, $level);
        foreach ($attempts as $attempt) {
            $score = $attempt['score'];
            $rows[] = [
                'level' => $level,
                'when' => (int)$attempt['timefinish'],
                'endtime' => 0,
                'sessionname' => get_string('student_search_history_quiz', 'local_tm_certification'),
                'sessionkind' => session_manager::KIND_EXAM,
                'writtenscore' => $score,
                'practical' => $practical,
                'final' => self::combine_sitting_status($level, $score, $practical),
                'source' => 'quiz',
            ];
        }
        if (!empty($attempts)) {
            return $rows;
        }

        $score = self::latest_written_score($userid, $level);
        $haspractical = ($practical['label'] !== self::STATUS_NONE);
        if ($score === null && !$haspractical) {
            return $rows;
        }
        $rows[] = [
            'level' => $level,
            'when' => self::historical_practical_time($userid, $level),
            'endtime' => 0,
            'sessionname' => get_string('student_search_history_legacy', 'local_tm_certification'),
            'sessionkind' => session_manager::KIND_EXAM,
            'writtenscore' => $score,
            'practical' => $practical,
            'final' => self::combine_sitting_status($level, $score, $practical),
            'source' => 'legacy',
        ];
        return $rows;
    }

    /**
     * @param int $userid
     * @param string $level
     * @return string
     */
    private static function historical_status(int $userid, string $level): string {
        $cert = certificate_helper::get_level_certificate_availability($userid, $level);
        if (!empty($cert['available']) && (($cert['status'] ?? '') === certificate_helper::STATUS_ISSUED)) {
            return self::STATUS_PASSED;
        }
        $score = self::latest_written_score($userid, $level);
        $practical = self::historical_practical($userid, $level);
        $haspractical = ($practical['label'] === self::STATUS_PASSED || $practical['label'] === self::STATUS_FAILED);
        if ($score === null && !$haspractical) {
            return self::STATUS_NONE;
        }
        return self::combine_sitting_status($level, $score, $practical);
    }

    /**
     * Attribute existing written scores to this level's sittings.
     *
     * A finished attempt belongs to a sitting when it finished inside the session
     * window, or after that session started and before the next same-level session.
     * One sitting may also show the current judged written score. Several sittings
     * never all receive that same current score.
     *
     * @param int $userid
     * @param string $level
     * @return array<int,float|null> enrol id => score
     */
    private static function written_scores_for_level(int $userid, string $level): array {
        global $DB;

        $map = [];
        if (!assessment_manager::has_written_exam($level)) {
            return $map;
        }
        $sittings = array_values($DB->get_records_sql(
            "SELECT e.id, s.starttime, s.endtime
               FROM {local_tm_cert_enrols} e
               JOIN {local_tm_cert_sessions} s ON s.id = e.sessionid
              WHERE e.userid = :userid
                AND s.certlevel = :level
                AND e.status <> :cancelled
           ORDER BY s.starttime ASC, e.id ASC",
            [
                'userid' => $userid,
                'level' => $level,
                'cancelled' => enrolment_manager::ENROL_CANCELLED,
            ]
        ));
        foreach ($sittings as $sitting) {
            $map[(int)$sitting->id] = null;
        }
        if (empty($sittings)) {
            return $map;
        }

        $assigned = [];
        foreach (self::finished_written_attempts($userid, $level) as $attempt) {
            $enrolid = self::sitting_for_attempt($sittings, (int)$attempt['timefinish']);
            if ($enrolid <= 0) {
                continue;
            }
            if (!isset($assigned[$enrolid]) || (int)$attempt['timefinish'] >= (int)$assigned[$enrolid]['timefinish']) {
                $assigned[$enrolid] = $attempt;
            }
        }
        foreach ($assigned as $enrolid => $attempt) {
            $map[(int)$enrolid] = $attempt['score'];
        }

        $official = self::latest_written_score($userid, $level);
        if ($official === null) {
            return $map;
        }
        if (count($sittings) === 1) {
            $only = (int)$sittings[0]->id;
            if ($map[$only] === null) {
                $map[$only] = $official;
            }
            return $map;
        }
        if (empty($assigned)) {
            $latest = $sittings[count($sittings) - 1];
            $map[(int)$latest->id] = $official;
        }
        return $map;
    }

    /**
     * @param \stdClass[] $sittings Ordered by start time ascending.
     * @param int $timefinish
     * @return int Enrol id, or 0 when the attempt cannot be attributed.
     */
    private static function sitting_for_attempt(array $sittings, int $timefinish): int {
        if ($timefinish <= 0 || empty($sittings)) {
            return 0;
        }
        $windowmatch = 0;
        $windowstart = -1;
        foreach ($sittings as $sitting) {
            $start = (int)$sitting->starttime;
            $end = (int)$sitting->endtime;
            $windowend = $end > $start ? $end : ($start + DAYSECS);
            if ($start > 0 && $timefinish >= $start && $timefinish <= $windowend && $start >= $windowstart) {
                $windowmatch = (int)$sitting->id;
                $windowstart = $start;
            }
        }
        if ($windowmatch > 0) {
            return $windowmatch;
        }

        $count = count($sittings);
        for ($i = 0; $i < $count; $i++) {
            $start = (int)$sittings[$i]->starttime;
            if ($start <= 0 || $timefinish < $start) {
                continue;
            }
            $nextstart = ($i + 1 < $count) ? (int)$sittings[$i + 1]->starttime : 0;
            if ($nextstart <= 0 || $timefinish < $nextstart) {
                return (int)$sittings[$i]->id;
            }
        }
        return 0;
    }

    /**
     * Search-only sitting result. Does not change certificate or roster evaluation.
     *
     * @param int $userid
     * @param \stdClass $enrol
     * @param string $level
     * @param float|null $written
     * @return array{written:?float,practical:array{label:string,score:?float},final:string}
     */
    private static function sitting_search_result(int $userid, \stdClass $enrol, string $level, $written): array {
        global $DB;
        $session = self::session_snapshot((int)$enrol->sessionid);
        $enrolrow = $DB->get_record(
            'local_tm_cert_enrols',
            ['id' => (int)$enrol->id],
            'id, userid, sessionid, practicalscore, practicalpass',
            MUST_EXIST
        );
        $practical = self::sitting_practical($userid, $enrolrow, $level, $session);
        if (($practical['label'] === self::STATUS_INPROGRESS || $practical['label'] === self::STATUS_NONE)
                && $practical['score'] === null && self::practical_required($level)) {
            $fallback = self::attendance_practical($userid, $level, $session);
            if ($fallback['label'] !== self::STATUS_NONE && $fallback['label'] !== self::STATUS_INPROGRESS) {
                $practical = $fallback;
            } else if ($practical['label'] === self::STATUS_NONE) {
                $practical = ['label' => self::STATUS_INPROGRESS, 'score' => null];
            }
        }
        $score = ($written === null || $written === '') ? null : (float)$written;
        $final = self::combine_sitting_status($level, $score, $practical);
        if ($session) {
            $final = self::apply_session_window($final, session_manager::has_ended_at($session));
        }
        return [
            'written' => $score,
            'practical' => $practical,
            'final' => $final,
        ];
    }

    /**
     * Session sittings: pass stays passed. An open session that has not passed
     * stays in progress. An ended session that has not passed is failed.
     * Historical rows without a session do not use this window.
     *
     * @param string $final
     * @param bool $ended
     * @return string
     */
    private static function apply_session_window(string $final, bool $ended): string {
        if ($final === self::STATUS_PASSED) {
            return self::STATUS_PASSED;
        }
        return $ended ? self::STATUS_FAILED : self::STATUS_INPROGRESS;
    }

    /**
     * Read-only session fields. Does not write session status.
     *
     * @param int $sessionid
     * @return \stdClass|null
     */
    private static function session_snapshot(int $sessionid) {
        global $DB;
        if ($sessionid <= 0) {
            return null;
        }
        $session = $DB->get_record(
            'local_tm_cert_sessions',
            ['id' => $sessionid],
            'id, status, starttime, endtime, attendancesessid, attendancecmid, certlevel',
            IGNORE_MISSING
        );
        return $session ?: null;
    }

    /**
     * Component rule used by historical rows without a session.
     * Confirmed fail wins; missing required result stays in progress.
     *
     * @param string $level
     * @param float|null $written
     * @param array{label:string,score:?float} $practical
     * @return string
     */
    private static function combine_sitting_status(string $level, $written, array $practical): string {
        $writtenrequired = assessment_manager::has_written_exam($level);
        $practicalrequired = self::practical_required($level);
        $writtenfail = false;
        $writtenmissing = false;
        if ($writtenrequired) {
            if ($written === null) {
                $writtenmissing = true;
            } else if ((float)$written < assessment_manager::written_pass_score($level)) {
                $writtenfail = true;
            }
        }
        $practicallabel = (string)($practical['label'] ?? self::STATUS_NONE);
        $practicalfail = $practicalrequired && $practicallabel === self::STATUS_FAILED;
        $practicalmissing = $practicalrequired && ($practicallabel === self::STATUS_INPROGRESS || $practicallabel === self::STATUS_NONE);

        if ($writtenfail || $practicalfail) {
            return self::STATUS_FAILED;
        }
        if ($writtenmissing || $practicalmissing) {
            return self::STATUS_INPROGRESS;
        }
        if (!$writtenrequired && !$practicalrequired) {
            return self::STATUS_NONE;
        }
        return self::STATUS_PASSED;
    }

    /**
     * @param string $level
     * @return bool
     */
    private static function practical_required(string $level): bool {
        return !empty(assessment_manager::get_components($level, assessment_manager::TYPE_MANUAL))
            || !empty(assessment_manager::get_components($level, assessment_manager::TYPE_ATTENDANCE));
    }

    /**
     * Historical practical mark. 參 passes, 缺 fails, unmarked stays without a result.
     * No numeric score is invented.
     *
     * @param int $userid
     * @param string $level
     * @return array{label:string,score:?float}
     */
    private static function historical_practical(int $userid, string $level): array {
        if (!self::practical_required($level)) {
            return ['label' => self::STATUS_NONE, 'score' => null];
        }
        return self::attendance_practical($userid, $level, null);
    }

    /**
     * @param int $userid
     * @param string $level
     * @param \stdClass|null $session
     * @return array{label:string,score:?float}
     */
    private static function attendance_practical(int $userid, string $level, $session): array {
        global $DB;

        if (!$DB->get_manager()->table_exists('attendance_log')) {
            return ['label' => self::STATUS_NONE, 'score' => null];
        }
        $cmids = assessment_manager::attendance_cmids_for_level($level);
        if (empty($cmids)) {
            return ['label' => self::STATUS_NONE, 'score' => null];
        }
        $sawfail = false;
        $sawpass = false;
        $sawmark = false;
        foreach ($cmids as $cmid) {
            $prefer = 0;
            if ($session && !empty($session->attendancesessid)) {
                $prefer = (int)$session->attendancesessid;
            }
            $result = attendance_helper::check_present_on_cmid($userid, (int)$cmid, $prefer);
            if (!empty($result['pending']) || $result['passed'] === null) {
                continue;
            }
            $sawmark = true;
            if (!empty($result['passed'])) {
                $sawpass = true;
            } else {
                $sawfail = true;
            }
        }
        if ($sawfail) {
            return ['label' => self::STATUS_FAILED, 'score' => null];
        }
        if ($sawpass && $sawmark) {
            return ['label' => self::STATUS_PASSED, 'score' => null];
        }
        return ['label' => self::STATUS_NONE, 'score' => null];
    }

    /**
     * @param int $userid
     * @param string $level
     * @return int
     */
    private static function historical_practical_time(int $userid, string $level): int {
        global $DB;

        if (!$DB->get_manager()->table_exists('attendance_log') || !$DB->get_manager()->table_exists('attendance_sessions')) {
            return 0;
        }
        $cmids = assessment_manager::attendance_cmids_for_level($level);
        $latest = 0;
        foreach ($cmids as $cmid) {
            $resolved = attendance_helper::resolve_from_cmid((int)$cmid);
            if (!$resolved) {
                continue;
            }
            $when = $DB->get_field_sql(
                "SELECT MAX(l.timetaken)
                   FROM {attendance_log} l
                   JOIN {attendance_sessions} s ON s.id = l.sessionid
                  WHERE l.studentid = :userid
                    AND s.attendanceid = :attendanceid",
                [
                    'userid' => $userid,
                    'attendanceid' => (int)$resolved['attendanceid'],
                ]
            );
            if ((int)$when > $latest) {
                $latest = (int)$when;
            }
        }
        return $latest;
    }

    /**
     * Finished written attempts, oldest first.
     *
     * @param int $userid
     * @param string $level
     * @return array<int,array{score:?float,timefinish:int}>
     */
    private static function finished_written_attempts(int $userid, string $level): array {
        global $DB;

        if (!assessment_manager::has_written_exam($level)) {
            return [];
        }
        $cmid = assessment_manager::written_quiz_cmid($level);
        if ($cmid <= 0 || !$DB->get_manager()->table_exists('quiz_attempts')) {
            return [];
        }
        $cm = $DB->get_record('course_modules', ['id' => $cmid], 'id, instance');
        if (!$cm) {
            return [];
        }
        $quiz = $DB->get_record('quiz', ['id' => (int)$cm->instance], 'id, grade, sumgrades');
        if (!$quiz || (float)$quiz->sumgrades <= 0) {
            return [];
        }
        $attempts = $DB->get_records_sql(
            "SELECT qa.id, qa.sumgrades, qa.timefinish
               FROM {quiz_attempts} qa
              WHERE qa.quiz = :quiz
                AND qa.userid = :userid
                AND qa.state = :finished
                AND qa.preview = 0
                AND qa.timefinish > 0
           ORDER BY qa.timefinish ASC, qa.id ASC",
            [
                'quiz' => (int)$cm->instance,
                'userid' => $userid,
                'finished' => 'finished',
            ]
        );
        $out = [];
        foreach ($attempts as $attempt) {
            $out[] = [
                'score' => ((float)$attempt->sumgrades / (float)$quiz->sumgrades) * (float)$quiz->grade,
                'timefinish' => (int)$attempt->timefinish,
            ];
        }
        return $out;
    }

    /**
     * @param int $userid
     * @param string $level
     * @return \stdClass[]
     */
    private static function level_enrols(int $userid, string $level): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT e.id, e.sessionid, s.sessionkind, s.starttime, s.endtime, s.status, s.certlevel
               FROM {local_tm_cert_enrols} e
               JOIN {local_tm_cert_sessions} s ON s.id = e.sessionid
              WHERE e.userid = :userid
                AND s.certlevel = :level
                AND e.status <> :cancelled
           ORDER BY s.starttime DESC, e.id DESC",
            [
                'userid' => $userid,
                'level' => $level,
                'cancelled' => enrolment_manager::ENROL_CANCELLED,
            ]
        );
    }

    /**
     * Read-only practical result for one sitting. Does not use the roster
     * evaluation path, because that path writes session auto-end.
     *
     * @param int $userid
     * @param \stdClass $enrol
     * @param string $level
     * @param \stdClass|null $session
     * @return array{label:string,score:?float}
     */
    private static function sitting_practical(int $userid, \stdClass $enrol, string $level, $session): array {
        $items = [];
        foreach (assessment_manager::get_components($level) as $comp) {
            $type = (string)$comp->type;
            if ($type === assessment_manager::TYPE_QUIZ) {
                continue;
            }
            $item = [
                'type' => $type,
                'score' => null,
                'passed' => null,
                'pending' => true,
            ];
            if ($type === assessment_manager::TYPE_ATTENDANCE) {
                $result = assessment_manager::check_attendance_component($userid, $comp, $session);
                $item['score'] = $result['score'];
                $item['passed'] = $result['passed'];
                $item['pending'] = !empty($result['pending']);
            } else {
                $result = assessment_manager::get_manual_result((int)$enrol->id, (int)$comp->id);
                if (!empty($result['pending']) && (string)$comp->code === assessment_manager::CODE_PRACTICAL
                        && $enrol->practicalscore !== null && $enrol->practicalscore !== '') {
                    $result = [
                        'score' => (float)$enrol->practicalscore,
                        'passed' => ((int)$enrol->practicalpass === 1),
                        'pending' => false,
                    ];
                }
                $item['score'] = $result['score'];
                $item['passed'] = $result['passed'];
                $item['pending'] = !empty($result['pending']);
            }
            $items[] = $item;
        }
        return self::practical_summary(['components' => $items]);
    }

    /**
     * @param array $overall
     * @return array{label:string,score:?float}
     */
    private static function practical_summary(array $overall): array {
        $items = [];
        foreach ($overall['components'] ?? [] as $item) {
            $type = (string)($item['type'] ?? '');
            if ($type === assessment_manager::TYPE_MANUAL || $type === assessment_manager::TYPE_ATTENDANCE) {
                $items[] = $item;
            }
        }
        if (empty($items)) {
            return ['label' => self::STATUS_NONE, 'score' => null];
        }
        $pending = false;
        $failed = false;
        $score = null;
        foreach ($items as $item) {
            if (!empty($item['pending']) || $item['passed'] === null) {
                $pending = true;
            } else if (empty($item['passed'])) {
                $failed = true;
            }
            if ($score === null && $item['score'] !== null && $item['score'] !== '') {
                $score = (float)$item['score'];
            }
        }
        if ($failed) {
            return ['label' => self::STATUS_FAILED, 'score' => $score];
        }
        if ($pending) {
            return ['label' => self::STATUS_INPROGRESS, 'score' => $score];
        }
        return ['label' => self::STATUS_PASSED, 'score' => $score];
    }

    /**
     * Student universe: examinee role, candidate ID, enrolment, rollcall, certificate, or mapped quiz.
     *
     * @return array{0:string,1:array}
     */
    private static function universe_sql(): array {
        global $DB;

        $parts = [];
        $params = [];

        if ($DB->get_manager()->table_exists('local_tm_cert_candidates')) {
            $parts[] = "SELECT cand.userid AS uid FROM {local_tm_cert_candidates} cand";
        }
        if ($DB->get_manager()->table_exists('local_tm_cert_enrols')) {
            $parts[] = "SELECT en.userid AS uid FROM {local_tm_cert_enrols} en";
        }
        if ($DB->get_manager()->table_exists('local_tm_cert_rollcall')) {
            $parts[] = "SELECT rc.userid AS uid FROM {local_tm_cert_rollcall} rc";
        }

        $roleids = permissions_manager::get_configured_roleids(permissions_manager::CFG_ROLES_EXAMINEE);
        if (!empty($roleids)) {
            list($insql, $inparams) = $DB->get_in_or_equal($roleids, SQL_PARAMS_NAMED, 'exrole');
            $parts[] = "SELECT ra.userid AS uid
                          FROM {role_assignments} ra
                          JOIN {context} ctx ON ctx.id = ra.contextid
                         WHERE ctx.contextlevel = :excontext
                           AND ra.roleid $insql";
            $params['excontext'] = CONTEXT_SYSTEM;
            $params = array_merge($params, $inparams);
        }

        $map = catalog_manager::get_course_mapping_all_levels();
        $courseids = [];
        foreach ($map as $courseid) {
            $courseid = (int)$courseid;
            if ($courseid > 0) {
                $courseids[$courseid] = $courseid;
            }
        }
        if (!empty($courseids) && $DB->get_manager()->table_exists('customcert_issues')) {
            list($coursesql, $courseparams) = $DB->get_in_or_equal(array_values($courseids), SQL_PARAMS_NAMED, 'certcourse');
            $parts[] = "SELECT ci.userid AS uid
                          FROM {customcert_issues} ci
                          JOIN {customcert} cc ON cc.id = ci.customcertid
                         WHERE cc.course $coursesql";
            $params = array_merge($params, $courseparams);
        }

        $quizids = [];
        foreach ([session_manager::LEVEL_BASIC, session_manager::LEVEL_INTERMEDIATE, session_manager::LEVEL_ADVANCED] as $level) {
            $cmid = assessment_manager::written_quiz_cmid($level);
            if ($cmid <= 0) {
                continue;
            }
            $cm = $DB->get_record('course_modules', ['id' => $cmid], 'id, instance');
            if ($cm) {
                $quizids[(int)$cm->instance] = (int)$cm->instance;
            }
        }
        if (!empty($quizids) && $DB->get_manager()->table_exists('quiz_attempts')) {
            list($quizsql, $quizparams) = $DB->get_in_or_equal(array_values($quizids), SQL_PARAMS_NAMED, 'mapquiz');
            $parts[] = "SELECT qa.userid AS uid
                          FROM {quiz_attempts} qa
                         WHERE qa.quiz $quizsql
                           AND qa.preview = 0
                           AND qa.state = 'finished'
                           AND qa.timefinish > 0";
            $params = array_merge($params, $quizparams);
        }
        if (!empty($quizids) && $DB->get_manager()->table_exists('grade_grades')
                && $DB->get_manager()->table_exists('grade_items')) {
            list($gradequizsql, $gradequizparams) = $DB->get_in_or_equal(array_values($quizids), SQL_PARAMS_NAMED, 'gradequiz');
            $parts[] = "SELECT gg.userid AS uid
                          FROM {grade_grades} gg
                          JOIN {grade_items} gi ON gi.id = gg.itemid
                         WHERE gi.itemmodule = :gradequizmod
                           AND gi.iteminstance $gradequizsql
                           AND gg.finalgrade IS NOT NULL";
            $params['gradequizmod'] = 'quiz';
            $params = array_merge($params, $gradequizparams);
        }
        if ($DB->get_manager()->table_exists('attendance_log') && $DB->get_manager()->table_exists('attendance_sessions')) {
            $attendanceids = [];
            foreach ([session_manager::LEVEL_BASIC, session_manager::LEVEL_INTERMEDIATE, session_manager::LEVEL_ADVANCED] as $level) {
                foreach (assessment_manager::attendance_cmids_for_level($level) as $cmid) {
                    $resolved = attendance_helper::resolve_from_cmid((int)$cmid);
                    if ($resolved) {
                        $attendanceids[(int)$resolved['attendanceid']] = (int)$resolved['attendanceid'];
                    }
                }
            }
            if (!empty($attendanceids)) {
                list($attsql, $attparams) = $DB->get_in_or_equal(array_values($attendanceids), SQL_PARAMS_NAMED, 'mapatt');
                $parts[] = "SELECT l.studentid AS uid
                              FROM {attendance_log} l
                              JOIN {attendance_sessions} ats ON ats.id = l.sessionid
                             WHERE ats.attendanceid $attsql";
                $params = array_merge($params, $attparams);
            }
        }

        if (empty($parts)) {
            return ['SELECT 0', []];
        }
        return ['SELECT DISTINCT pool.uid FROM (' . implode(' UNION ', $parts) . ') pool', $params];
    }
}
