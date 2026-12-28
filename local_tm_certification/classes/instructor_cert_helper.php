<?php
/**
 * Instructor certification sessions: roster roles, teaching result, qualification grant.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/session_manager.php');
require_once(__DIR__ . '/catalog_manager.php');
require_once(__DIR__ . '/assessment_manager.php');
require_once(__DIR__ . '/enrolment_manager.php');

class instructor_cert_helper {

    public const KIND_EXAM = 'exam';
    public const KIND_INSTRUCTOR = 'instructor';

    public const TEACH_PENDING = 0;
    public const TEACH_PASS = 1;
    public const TEACH_FAIL = 2;

    /**
     * @param \stdClass|null $session
     * @return bool
     */
    public static function is_instructor_session($session): bool {
        if (!$session) {
            return false;
        }
        return (string)($session->sessionkind ?? self::KIND_EXAM) === self::KIND_INSTRUCTOR;
    }

    /**
     * @param string $kind
     * @param string $level
     * @return void
     */
    public static function validate_kind_and_level(string $kind, string $level): void {
        if ($kind !== self::KIND_EXAM && $kind !== self::KIND_INSTRUCTOR) {
            throw new \moodle_exception('error_session_kind_invalid', 'local_tm_certification');
        }
        if ($kind === self::KIND_INSTRUCTOR && $level === session_manager::LEVEL_ADVANCED) {
            throw new \moodle_exception('error_session_instructor_advanced_forbidden', 'local_tm_certification');
        }
    }

    /**
     * Add instructor identity without resetting passwords or removing other roles.
     *
     * @param int $userid
     * @return void
     */
    public static function ensure_instructor_role(int $userid): void {
        if ($userid <= 1) {
            return;
        }
        require_once(__DIR__ . '/bridge/entitlement.php');
        \local_tm_certification\bridge\entitlement::grant_instructor_role($userid);
        require_once(__DIR__ . '/course_access_helper.php');
        course_access_helper::sync_instructor_access($userid);
    }

    /**
     * @param int $enrolid
     * @param int $teachstatus
     * @return void
     */
    public static function save_teaching_result(int $enrolid, int $teachstatus): void {
        global $DB;
        if (!in_array($teachstatus, [self::TEACH_PENDING, self::TEACH_PASS, self::TEACH_FAIL], true)) {
            throw new \moodle_exception('error_teach_status_invalid', 'local_tm_certification');
        }
        $enrol = $DB->get_record('local_tm_cert_enrols', ['id' => $enrolid], '*', MUST_EXIST);
        $session = session_manager::get_session((int)$enrol->sessionid);
        if (!self::is_instructor_session($session)) {
            throw new \moodle_exception('error_view_access_denied', 'local_tm_certification');
        }
        if (!$DB->get_manager()->field_exists('local_tm_cert_enrols', 'teachstatus')) {
            return;
        }
        $enrol->teachstatus = $teachstatus;
        $enrol->timemodified = time();
        $DB->update_record('local_tm_cert_enrols', $enrol);
        self::maybe_grant_qualification($enrolid);
    }

    /**
     * Grant instructor level when written, practical, and teaching all pass.
     * Exam certificate eligibility stays on the existing assessment result.
     *
     * @param int $enrolid
     * @return bool
     */
    /**
     * Intermediate instructor qualification requires having held basic instructor qualification.
     * A basic student-exam pass alone is not enough. Expired basic instructor qualification still qualifies.
     *
     * @param int $userid
     * @param string $level
     * @return bool
     */
    public static function meets_grant_prerequisite(int $userid, string $level): bool {
        if ($level !== session_manager::LEVEL_INTERMEDIATE) {
            return true;
        }
        require_once(__DIR__ . '/catalog_manager.php');
        return catalog_manager::user_ever_held_instructor_level($userid, session_manager::LEVEL_BASIC);
    }

    public static function maybe_grant_qualification(int $enrolid): bool {
        global $DB;
        $enrol = $DB->get_record('local_tm_cert_enrols', ['id' => $enrolid]);
        if (!$enrol) {
            return false;
        }
        $session = session_manager::get_session((int)$enrol->sessionid);
        if (!self::is_instructor_session($session)) {
            return false;
        }
        $teach = (int)($enrol->teachstatus ?? self::TEACH_PENDING);
        if ($teach !== self::TEACH_PASS) {
            return false;
        }
        $eval = assessment_manager::evaluate_overall($enrolid);
        if ($eval['overall'] !== true) {
            return false;
        }
        $userid = (int)$enrol->userid;
        $level = (string)$session->certlevel;
        if (!self::meets_grant_prerequisite($userid, $level)) {
            return false;
        }
        $before = catalog_manager::get_user_instructor_levels($userid);
        $alreadyheld = in_array($level, $before, true);
        $status = catalog_manager::get_instructor_unified_status($userid);
        $expired = (($status['status'] ?? '') === catalog_manager::INSTR_STATUS_EXPIRED);
        // Catch-up visits must not rewrite a still-valid qualification date.
        if ($alreadyheld && !$expired) {
            self::ensure_instructor_role($userid);
            require_once(__DIR__ . '/instructor_certificate_engine.php');
            instructor_certificate_engine::ensure_for_user($userid);
            return true;
        }
        catalog_manager::set_instructor_qualification($userid, $level, true);
        $profiles = catalog_manager::get_instructor_cert_profiles([$userid]);
        $profile = $profiles[$userid] ?? null;
        $passday = time();
        $certified = ($profile && !empty($profile->certifiedat)) ? (int)$profile->certifiedat : $passday;
        $renewed = $passday;
        if (empty($before)) {
            $certified = $passday;
            $renewed = null;
        }
        catalog_manager::save_instructor_cert_profile($userid, $certified, $renewed);
        self::ensure_instructor_role($userid);
        require_once(__DIR__ . '/instructor_certificate_engine.php');
        instructor_certificate_engine::ensure_for_user($userid);
        return true;
    }

    /**
     * Re-check instructor-cert enrols after a later written-exam pass.
     *
     * @param int $userid
     * @return void
     */
    public static function maybe_grant_for_userid(int $userid): void {
        global $DB;
        if ($userid <= 1 || !$DB->get_manager()->field_exists('local_tm_cert_sessions', 'sessionkind')) {
            return;
        }
        $rows = $DB->get_records_sql(
            "SELECT e.id
               FROM {local_tm_cert_enrols} e
               JOIN {local_tm_cert_sessions} s ON s.id = e.sessionid
              WHERE e.userid = :uid
                AND e.status <> :cancelled
                AND s.sessionkind = :kind",
            [
                'uid' => $userid,
                'cancelled' => enrolment_manager::ENROL_CANCELLED,
                'kind' => self::KIND_INSTRUCTOR,
            ]
        );
        foreach ($rows as $row) {
            self::maybe_grant_qualification((int)$row->id);
        }
    }
}
