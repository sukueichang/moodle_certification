<?php
/**
 * Instructor-certification outcome statistics.
 *
 * Session counts reuse the assigned-instructor session scope and date window.
 * Pass counts are unique instructors per level. Admin grants, historical
 * qualifications, certification passes, and renewals all count as passed.
 * The same instructor is counted once per level.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/instructor_stats.php');
require_once(__DIR__ . '/instructor_cert_helper.php');
require_once(__DIR__ . '/instructor_video_manager.php');
require_once(__DIR__ . '/assessment_manager.php');
require_once(__DIR__ . '/enrolment_manager.php');
require_once(__DIR__ . '/r02_cohort.php');
require_once(__DIR__ . '/session_manager.php');

class instructor_cert_stats {

    /**
     * @param int|null $fromts
     * @param int|null $tots
     * @return array{basic_sessions:int,intermediate_sessions:int,basic_passed:int,intermediate_passed:int,advanced_passed:int}
     */
    public static function summary($fromts = null, $tots = null): array {
        return [
            'basic_sessions' => self::session_count(session_manager::LEVEL_BASIC, $fromts, $tots),
            'intermediate_sessions' => self::session_count(session_manager::LEVEL_INTERMEDIATE, $fromts, $tots),
            'basic_passed' => self::pass_count(session_manager::LEVEL_BASIC, $fromts, $tots),
            'intermediate_passed' => self::pass_count(session_manager::LEVEL_INTERMEDIATE, $fromts, $tots),
            'advanced_passed' => self::pass_count(session_manager::LEVEL_ADVANCED, $fromts, $tots),
        ];
    }

    /**
     * Assigned instructor-cert sessions in the same window as the exam session card.
     *
     * @param string $level
     * @param int|null $fromts
     * @param int|null $tots
     * @return int
     */
    private static function session_count(string $level, $fromts, $tots): int {
        $count = 0;
        foreach (instructor_stats::sessions_scope(0) as $session) {
            if ((string)($session->sessionkind ?? '') !== instructor_cert_helper::KIND_INSTRUCTOR) {
                continue;
            }
            if ((string)$session->certlevel !== $level) {
                continue;
            }
            if (!r02_cohort::in_window((int)$session->starttime, $fromts, $tots)) {
                continue;
            }
            $count++;
        }
        return $count;
    }

    /**
     * Unique instructors who passed or hold this instructor level.
     * Sources: instructor-cert class or advanced video, Admin grant,
     * historical qualification, and qualification renewal.
     * Period views use the earliest known pass or grant timestamp.
     *
     * @param string $level
     * @param int|null $fromts
     * @param int|null $tots
     * @return int
     */
    private static function pass_count(string $level, $fromts, $tots): int {
        $firstpass = self::grant_first_passes($level);
        $outcomes = ($level === session_manager::LEVEL_ADVANCED)
            ? self::advanced_first_passes()
            : self::class_first_passes($level);
        foreach ($outcomes as $userid => $passedat) {
            self::remember_first($firstpass, (int)$userid, (int)$passedat);
        }
        self::remember_renewals($firstpass, $level);

        $count = 0;
        foreach ($firstpass as $passedat) {
            if ($fromts !== null || $tots !== null) {
                if ($passedat <= 0 || !r02_cohort::in_window($passedat, $fromts, $tots)) {
                    continue;
                }
            }
            $count++;
        }
        return $count;
    }

    /**
     * Admin grants and historical instructor qualifications, including later deactivated rows.
     *
     * @param string $level
     * @return array<int,int> userid => first grant timestamp
     */
    private static function grant_first_passes(string $level): array {
        global $DB;
        if (!$DB->get_manager()->table_exists('local_tm_cert_instlvl')) {
            return [];
        }
        $sql = "SELECT i.id, i.userid, i.timecreated
                  FROM {local_tm_cert_instlvl} i
                  JOIN {user} u ON u.id = i.userid
                 WHERE i.certlevel = :level
                   AND i.userid > 1
                   AND u.deleted = 0
              ORDER BY i.timecreated ASC, i.id ASC";
        $rows = $DB->get_records_sql($sql, ['level' => $level]);
        $first = [];
        foreach ($rows as $row) {
            self::remember_first($first, (int)$row->userid, (int)$row->timecreated);
        }
        return $first;
    }

    /**
     * A renewal keeps the instructor in the passed set. It does not add a second person.
     *
     * @param array<int,int> $firstpass
     * @param string $level
     */
    private static function remember_renewals(array &$firstpass, string $level): void {
        global $DB;
        if (!$DB->get_manager()->table_exists('local_tm_cert_instrcert')
                || !$DB->get_manager()->table_exists('local_tm_cert_instlvl')) {
            return;
        }
        $sql = "SELECT i.id, i.userid, c.renewedat, c.certifiedat, i.timecreated
                  FROM {local_tm_cert_instlvl} i
                  JOIN {local_tm_cert_instrcert} c ON c.userid = i.userid
                  JOIN {user} u ON u.id = i.userid
                 WHERE i.certlevel = :level
                   AND i.userid > 1
                   AND u.deleted = 0
                   AND c.renewedat IS NOT NULL
                   AND c.renewedat > 0
              ORDER BY i.id ASC";
        $rows = $DB->get_records_sql($sql, ['level' => $level]);
        foreach ($rows as $row) {
            $userid = (int)$row->userid;
            if (isset($firstpass[$userid])) {
                continue;
            }
            $passedat = (int)$row->timecreated;
            if ($passedat <= 0) {
                $passedat = (int)$row->certifiedat;
            }
            if ($passedat <= 0) {
                $passedat = (int)$row->renewedat;
            }
            self::remember_first($firstpass, $userid, $passedat);
        }
    }

    /**
     * @param string $level
     * @return array<int,int> userid => first pass timestamp
     */
    private static function class_first_passes(string $level): array {
        global $DB;
        if (!$DB->get_manager()->table_exists('local_tm_cert_enrols')
                || !$DB->get_manager()->table_exists('local_tm_cert_sessions')) {
            return [];
        }
        $sql = "SELECT e.id, e.userid, e.timemodified, e.timecreated
                  FROM {local_tm_cert_enrols} e
                  JOIN {local_tm_cert_sessions} s ON s.id = e.sessionid
                  JOIN {user} u ON u.id = e.userid
                 WHERE s.sessionkind = :kind
                   AND s.certlevel = :level
                   AND e.status = :status
                   AND e.teachstatus = :teach
                   AND e.userid > 1
                   AND u.deleted = 0
              ORDER BY e.timemodified ASC, e.id ASC";
        $rows = $DB->get_records_sql($sql, [
            'kind' => instructor_cert_helper::KIND_INSTRUCTOR,
            'level' => $level,
            'status' => enrolment_manager::ENROL_APPROVED,
            'teach' => instructor_cert_helper::TEACH_PASS,
        ]);
        $first = [];
        foreach ($rows as $row) {
            $userid = (int)$row->userid;
            if (isset($first[$userid])) {
                continue;
            }
            $eval = assessment_manager::evaluate_overall((int)$row->id);
            if (($eval['overall'] ?? false) !== true) {
                continue;
            }
            $passedat = (int)$row->timemodified;
            if ($passedat <= 0) {
                $passedat = (int)$row->timecreated;
            }
            $first[$userid] = $passedat;
        }
        return $first;
    }

    /**
     * @return array<int,int> userid => first advanced-pass timestamp
     */
    private static function advanced_first_passes(): array {
        global $DB;
        if (!$DB->get_manager()->table_exists('local_tm_cert_instvid')) {
            return [];
        }
        $sql = "SELECT v.id, v.userid, v.reviewedat, v.timemodified
                  FROM {local_tm_cert_instvid} v
                  JOIN {user} u ON u.id = v.userid
                 WHERE v.purpose = :purpose
                   AND v.status = :status
                   AND v.userid > 1
                   AND u.deleted = 0
              ORDER BY v.reviewedat ASC, v.id ASC";
        $rows = $DB->get_records_sql($sql, [
            'purpose' => instructor_video_manager::PURPOSE_ADVANCED,
            'status' => instructor_video_manager::STATUS_PASS,
        ]);
        $first = [];
        foreach ($rows as $row) {
            $passedat = (int)$row->reviewedat;
            if ($passedat <= 0) {
                $passedat = (int)$row->timemodified;
            }
            self::remember_first($first, (int)$row->userid, $passedat);
        }
        return $first;
    }

    /**
     * @param array<int,int> $first
     * @param int $userid
     * @param int $passedat
     */
    private static function remember_first(array &$first, int $userid, int $passedat): void {
        if ($userid <= 1) {
            return;
        }
        if (!isset($first[$userid])) {
            $first[$userid] = $passedat;
            return;
        }
        if ($passedat > 0 && ($first[$userid] <= 0 || $passedat < $first[$userid])) {
            $first[$userid] = $passedat;
        }
    }
}
