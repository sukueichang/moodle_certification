<?php
/**
 * Server-side material authorization. Does not create or remove Moodle enrolments.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class material_access {

    public static function account_blocks(\stdClass $user): bool {
        return material_policy::account_blocks(
            !empty($user->deleted),
            !empty($user->suspended),
            isset($user->auth) ? (string)$user->auth : ''
        );
    }

    /**
     * Instructor role identity. Per-level qualification expiry is not consulted.
     */
    public static function is_instructor_identity(\stdClass $user): bool {
        require_once(__DIR__ . '/permissions_manager.php');
        if (self::account_blocks($user)) {
            return false;
        }
        return permissions_manager::user_has_identity(permissions_manager::IDENTITY_INSTRUCT, $user);
    }

    /**
     * Approved roster levels. Session close/archive does not change enrol status,
     * so a grant survives end-of-session. practicalpass is ignored.
     *
     * @return array<string,bool>
     */
    public static function approved_levels(int $userid): array {
        global $DB;
        require_once(__DIR__ . '/enrolment_manager.php');
        require_once(__DIR__ . '/session_manager.php');
        if ($userid <= 0) {
            return [];
        }
        $levels = $DB->get_fieldset_sql(
            "SELECT DISTINCT s.certlevel
               FROM {local_tm_cert_enrols} e
               JOIN {local_tm_cert_sessions} s ON s.id = e.sessionid
              WHERE e.userid = :userid AND e.status = :approved",
            [
                'userid' => $userid,
                'approved' => enrolment_manager::ENROL_APPROVED,
            ]
        );
        $allowed = session_manager::level_options();
        $out = [];
        foreach ($levels as $level) {
            $level = (string)$level;
            if (array_key_exists($level, $allowed)) {
                $out[$level] = true;
            }
        }
        return $out;
    }

    /**
     * @return int[]
     */
    public static function statuses_for_level(int $userid, string $level): array {
        global $DB;
        require_once(__DIR__ . '/enrolment_manager.php');
        if ($userid <= 0 || $level === '') {
            return [];
        }
        $rows = $DB->get_fieldset_sql(
            "SELECT e.status
               FROM {local_tm_cert_enrols} e
               JOIN {local_tm_cert_sessions} s ON s.id = e.sessionid
              WHERE e.userid = :userid AND s.certlevel = :level",
            ['userid' => $userid, 'level' => $level]
        );
        $out = [];
        foreach ($rows as $status) {
            $out[] = (int)$status;
        }
        return $out;
    }

    public static function may_read_level(\stdClass $user, string $level): bool {
        require_once(__DIR__ . '/permissions_manager.php');
        $isexaminee = !self::account_blocks($user)
            && permissions_manager::user_can_examinee($user);
        return material_policy::may_read_level(
            self::account_blocks($user),
            self::statuses_for_level((int)$user->id, $level),
            self::is_instructor_identity($user),
            $isexaminee
        );
    }

    public static function may_read_instructor_library(\stdClass $user): bool {
        require_once(__DIR__ . '/permissions_manager.php');
        $identity = !self::account_blocks($user)
            && permissions_manager::user_has_identity(permissions_manager::IDENTITY_INSTRUCT, $user);
        return material_policy::may_read_instructor_library(self::account_blocks($user), $identity);
    }

    public static function zone_overlaps_level(int $courseid): bool {
        require_once(__DIR__ . '/catalog_manager.php');
        if ($courseid <= 0) {
            return false;
        }
        foreach (catalog_manager::get_course_mapping_all_levels() as $mapped) {
            if ((int)$mapped === $courseid) {
                return true;
            }
        }
        return false;
    }

    public static function level_for_course(int $courseid): string {
        require_once(__DIR__ . '/catalog_manager.php');
        if ($courseid <= 0) {
            return '';
        }
        foreach (catalog_manager::get_course_mapping_all_levels() as $level => $mapped) {
            if ((int)$mapped === $courseid) {
                return (string)$level;
            }
        }
        return '';
    }

    /**
     * @param \stdClass $cm course module record with course and id
     */
    public static function may_read_cm(\stdClass $user, \stdClass $cm): bool {
        require_once(__DIR__ . '/course_access_helper.php');
        $courseid = (int)$cm->course;
        if ($courseid <= 0 || self::account_blocks($user)) {
            return false;
        }
        $zone = course_access_helper::get_instructor_zone_courseid();
        if ($zone > 0 && $courseid === $zone && !self::zone_overlaps_level($zone)) {
            return self::may_read_instructor_library($user);
        }
        $level = self::level_for_course($courseid);
        if ($level === '') {
            return false;
        }
        return self::may_read_level($user, $level);
    }
}
