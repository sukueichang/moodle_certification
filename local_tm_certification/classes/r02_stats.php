<?php
/**
 * Shared R02 certification statistics for site-wide and personal instructor views.
 *
 * Reuses instructor_stats valid-attempt rules, then applies userid+certlevel
 * first-attempt / first-pass cohort math. Does not write.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/instructor_stats.php');
require_once(__DIR__ . '/r02_cohort.php');
require_once(__DIR__ . '/session_manager.php');
require_once(__DIR__ . '/catalog_manager.php');
require_once(__DIR__ . '/assessment_manager.php');

class r02_stats {

    /**
     * @param int $instructorid 0 = site-wide
     * @param int|null $fromts
     * @param int|null $tots
     * @param bool $periodcards When true, session/attempt/pass cards follow the date window.
     * @return array
     */
    public static function summary(int $instructorid, $fromts = null, $tots = null, $periodcards = false) {
        $events = self::events($instructorid);
        $cohorts = r02_cohort::reduce($events);
        $period = r02_cohort::summarize($cohorts, $fromts, $tots);
        $all = r02_cohort::summarize($cohorts, null, null);
        // Session card counts every eligible session in scope. Attempts stay on ended sessions.
        $sessions = instructor_stats::sessions_scope($instructorid);

        $levels = [];
        foreach (session_manager::level_options() as $code => $label) {
            if (isset($period['levels'][$code])) {
                $levels[$code] = $period['levels'][$code];
            } else {
                $levels[$code] = [
                    'attempts' => 0,
                    'passed' => 0,
                    'ratepassed' => 0,
                    'rate' => null,
                    'denominator' => 0,
                ];
            }
        }

        $monthly = [];
        foreach ($period['monthly'] as $row) {
            $monthly[] = [
                'year' => (int)$row['year'],
                'month' => (int)$row['month'],
                'sessions' => 0,
                'attempts' => (int)$row['attempts'],
                'passed' => 0,
                'rate' => null,
            ];
        }

        $rate = ($fromts === null && $tots === null) ? $all['rate'] : $period['rate'];
        $rateden = ($fromts === null && $tots === null) ? $all['denominator'] : $period['denominator'];
        $cardsessions = $sessions;
        if ($periodcards) {
            $cardsessions = [];
            foreach ($sessions as $session) {
                if (r02_cohort::in_window((int)$session->starttime, $fromts, $tots)) {
                    $cardsessions[] = $session;
                }
            }
        }

        return [
            'sessions' => count($cardsessions),
            'attempts' => $periodcards ? (int)$period['attempts'] : (int)$all['attempts'],
            'passed' => $periodcards ? (int)$period['passed'] : (int)$all['passed'],
            'period_attempts' => (int)$period['attempts'],
            'period_passed' => (int)$period['passed'],
            'denominator' => (int)$rateden,
            'rate' => $rate,
            'monthly' => $monthly,
            'levels' => $levels,
            'cohorts' => $cohorts,
            'sessions_rows' => $cardsessions,
            'sessions_all_rows' => $sessions,
        ];
    }

    /**
     * @param int $instructorid
     * @param string $metric
     * @param int|null $fromts
     * @param int|null $tots
     * @param bool $cumulativecards When true, sessions/attempts/passed details ignore the period.
     * @return array{metric:string,rows:array}
     */
    public static function details(int $instructorid, $metric, $fromts = null, $tots = null, $cumulativecards = true) {
        $metric = (string)$metric;
        if (!in_array($metric, ['sessions', 'attempts', 'passed', 'rate'], true)) {
            return ['metric' => $metric, 'rows' => []];
        }
        $stats = self::summary($instructorid, $fromts, $tots, !$cumulativecards);
        if ($metric === 'sessions') {
            $rows = [];
            $sessionrows = $cumulativecards ? $stats['sessions_all_rows'] : $stats['sessions_rows'];
            foreach ($sessionrows as $session) {
                $rows[] = [
                    'sessionid' => (int)$session->id,
                    'name' => !empty($session->name)
                        ? (string)$session->name
                        : session_manager::build_session_name((string)$session->certlevel),
                    'certlevel' => (string)$session->certlevel,
                    'starttime' => (int)$session->starttime,
                ];
            }
            return ['metric' => $metric, 'rows' => $rows];
        }

        $usefrom = $fromts;
        $useto = $tots;
        if ($cumulativecards && ($metric === 'attempts' || $metric === 'passed')) {
            $usefrom = null;
            $useto = null;
        }
        $cohorts = r02_cohort::detail_rows($stats['cohorts'], $metric, $usefrom, $useto);
        $rows = [];
        foreach ($cohorts as $cohort) {
            $result = 'pending';
            if (!empty($cohort['ever_passed'])) {
                $result = 'pass';
            } else if (!empty($cohort['has_fail'])) {
                $result = 'fail';
            }
            $rows[] = [
                'userid' => (int)$cohort['userid'],
                'fullname' => (string)$cohort['fullname'],
                'sessionname' => (string)$cohort['first_attempt_sessionname'],
                'certlevel' => (string)$cohort['certlevel'],
                'starttime' => ($metric === 'passed' && $cohort['first_pass_ts'] !== null)
                    ? (int)$cohort['first_pass_ts']
                    : (int)$cohort['first_attempt_ts'],
                'first_attempt_ts' => (int)$cohort['first_attempt_ts'],
                'first_pass_ts' => $cohort['first_pass_ts'],
                'result' => $result,
                'ever_passed' => !empty($cohort['ever_passed']),
                'has_fail' => !empty($cohort['has_fail']),
                'source' => (string)$cohort['first_attempt_source'],
            ];
        }
        return ['metric' => $metric, 'rows' => $rows];
    }

    /**
     * Personal export rows: one userid+level first attempt. Period applies.
     *
     * @param int $instructorid
     * @param int|null $fromts
     * @param int|null $tots
     * @return array
     */
    public static function export_rows(int $instructorid, $fromts = null, $tots = null) {
        $stats = self::summary($instructorid, $fromts, $tots);
        return r02_cohort::detail_rows($stats['cohorts'], 'attempts', $fromts, $tots);
    }

    /**
     * @param int $instructorid
     * @return array
     */
    private static function events(int $instructorid) {
        $events = instructor_stats::collect_valid_events($instructorid);
        // Historical exam evidence is blocked only by regular exam roster/attempts.
        // Joining an instructor-cert class must not hide an earlier exam result.
        $seen = self::enrolled_level_keys();
        foreach ($events as $event) {
            $kind = (string)($event['sessionkind'] ?? 'exam');
            if ($kind === 'instructor') {
                continue;
            }
            $seen[r02_cohort::key((int)$event['userid'], (string)$event['certlevel'])] = true;
        }
        foreach (self::historical_events($instructorid, $seen) as $extra) {
            $events[] = $extra;
        }
        return $events;
    }

    /**
     * Any roster row, including pending/cancelled/absent, blocks historical fill.
     *
     * @return array<string,bool>
     */
    private static function enrolled_level_keys() {
        global $DB;
        $seen = [];
        if (!$DB->get_manager()->table_exists('local_tm_cert_enrols')
                || !$DB->get_manager()->table_exists('local_tm_cert_sessions')) {
            return $seen;
        }
        // Regular exam roster rows block historical fill. Instructor-cert enrols do not,
        // so an earlier exam result stays visible after the learner joins an instructor class.
        $examonly = '';
        if ($DB->get_manager()->field_exists('local_tm_cert_sessions', 'sessionkind')) {
            $examonly = " WHERE (s.sessionkind IS NULL OR s.sessionkind = '' OR s.sessionkind = 'exam')";
        }
        $rows = $DB->get_records_sql(
            "SELECT e.id, e.userid, s.certlevel
               FROM {local_tm_cert_enrols} e
               JOIN {local_tm_cert_sessions} s ON s.id = e.sessionid"
            . $examonly
        );
        foreach ($rows as $row) {
            $seen[r02_cohort::key((int)$row->userid, (string)$row->certlevel)] = true;
        }
        return $seen;
    }

    /**
     * Fill userid+level pairs that have no valid enrol attempt.
     * Certificate issue date or finished quiz time is used only as that evidence's own timestamp.
     * Instructor attribution is left 0 when the source has no session.
     *
     * @param int $instructorid
     * @param array $seen
     * @return array
     */
    private static function historical_events(int $instructorid, array $seen) {
        global $DB;
        if ($instructorid > 0) {
            // Personal scope cannot honestly attribute cert/quiz-only rows to one instructor.
            return [];
        }
        $out = [];
        $map = catalog_manager::get_course_mapping_all_levels();
        foreach ($map as $level => $courseid) {
            $courseid = (int)$courseid;
            $level = (string)$level;
            if ($courseid <= 0) {
                continue;
            }
            if ($DB->get_manager()->table_exists('customcert_issues')) {
                $sql = "SELECT ci.id, ci.userid, ci.timecreated
                          FROM {customcert_issues} ci
                          JOIN {customcert} cc ON cc.id = ci.customcertid
                          JOIN {course_modules} cm ON cm.instance = cc.id AND cm.course = cc.course
                          JOIN {modules} m ON m.id = cm.module
                         WHERE m.name = :modname
                           AND cm.deletioninprogress = 0
                           AND cc.course = :courseid
                           AND ci.timecreated > 0
                      ORDER BY ci.timecreated ASC, ci.id ASC";
                $issues = $DB->get_records_sql($sql, ['modname' => 'customcert', 'courseid' => $courseid]);
                foreach ($issues as $issue) {
                    $key = r02_cohort::key((int)$issue->userid, $level);
                    if (isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $out[] = [
                        'userid' => (int)$issue->userid,
                        'certlevel' => $level,
                        'starttime' => (int)$issue->timecreated,
                        'passed' => true,
                        'sessionid' => 0,
                        'instructorid' => 0,
                        'enrolid' => 0,
                        'source' => 'certificate',
                        'sessionname' => '',
                        'fullname' => '',
                    ];
                }
            }
            $quizcmid = 0;
            $passscore = 60.0;
            $components = assessment_manager::get_components($level, assessment_manager::TYPE_QUIZ);
            if (!empty($components)) {
                $first = reset($components);
                $quizcmid = (int)$first->quizcmid;
                if ((float)$first->passscore > 0) {
                    $passscore = (float)$first->passscore;
                }
            }
            if ($quizcmid <= 0 || !$DB->get_manager()->table_exists('quiz_attempts')) {
                continue;
            }
            $cm = $DB->get_record('course_modules', ['id' => $quizcmid], 'id, instance, course', IGNORE_MISSING);
            if (!$cm) {
                continue;
            }
            $attempts = $DB->get_records_sql(
                "SELECT qa.id, qa.userid, qa.timefinish, qa.sumgrades, q.sumgrades AS quizsum, q.grade
                   FROM {quiz_attempts} qa
                   JOIN {quiz} q ON q.id = qa.quiz
                  WHERE qa.quiz = :quizid
                    AND qa.state = :finished
                    AND qa.preview = 0
                    AND qa.timefinish > 0
               ORDER BY qa.timefinish ASC, qa.id ASC",
                ['quizid' => (int)$cm->instance, 'finished' => 'finished']
            );
            foreach ($attempts as $attempt) {
                $key = r02_cohort::key((int)$attempt->userid, $level);
                if (isset($seen[$key])) {
                    continue;
                }
                $score = null;
                if ((float)$attempt->quizsum > 0) {
                    $score = ((float)$attempt->sumgrades / (float)$attempt->quizsum) * (float)$attempt->grade;
                }
                $passed = ($score !== null && $score >= $passscore);
                $out[] = [
                    'userid' => (int)$attempt->userid,
                    'certlevel' => $level,
                    'starttime' => (int)$attempt->timefinish,
                    'passed' => $passed,
                    'sessionid' => 0,
                    'instructorid' => 0,
                    'enrolid' => 0,
                    'source' => 'quiz',
                    'sessionname' => '',
                    'fullname' => '',
                ];
            }
            foreach ($attempts as $attempt) {
                $seen[r02_cohort::key((int)$attempt->userid, $level)] = true;
            }
        }
        if (!empty($out)) {
            $ids = [];
            foreach ($out as $row) {
                $ids[(int)$row['userid']] = (int)$row['userid'];
            }
            if (!empty($ids)) {
                list($insql, $params) = $DB->get_in_or_equal(array_values($ids), SQL_PARAMS_NAMED, 'uid');
                $users = $DB->get_records_sql(
                    "SELECT id, firstname, lastname, middlename, alternatename,
                            firstnamephonetic, lastnamephonetic
                       FROM {user}
                      WHERE deleted = 0 AND id {$insql}",
                    $params
                );
                foreach ($out as $i => $row) {
                    $uid = (int)$row['userid'];
                    if (!isset($users[$uid])) {
                        unset($out[$i]);
                        continue;
                    }
                    $out[$i]['fullname'] = fullname($users[$uid]);
                }
                $out = array_values($out);
            }
        }
        return $out;
    }
}
