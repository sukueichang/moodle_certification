<?php
/**
 * Deny native Moodle file and resource URLs when the AICC grant is missing.
 *
 * Enrolment is not modified. Quiz and Attendance are not intercepted.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class material_guard {

    /**
     * @param string $path SCRIPT_NAME with forward slashes
     */
    public static function is_native_file_script(string $path): bool {
        require_once(__DIR__ . '/request_path.php');
        return request_path::is_native_file_script($path);
    }

    /**
     * @param string $path
     */
    public static function is_material_view_script(string $path): bool {
        require_once(__DIR__ . '/request_path.php');
        return request_path::is_material_view_script($path);
    }

    /**
     * @param string $path
     */
    public static function is_quiz_or_attendance(string $path): bool {
        require_once(__DIR__ . '/request_path.php');
        return request_path::is_quiz_or_attendance($path);
    }

    /**
     * @param string $modname
     */
    public static function is_material_mod(string $modname): bool {
        return $modname === 'resource' || $modname === 'folder' || $modname === 'url';
    }

    /**
     * Moodle 3.7+ after_require_login. $cm is set for resource/folder pluginfile.
     *
     * @param mixed $courseorid
     * @param mixed $cm
     * @param mixed $preventredirect
     */
    public static function after_login($courseorid = null, $cm = null, $preventredirect = false): void {
        global $CFG, $USER;

        if (defined('CLI_SCRIPT') && CLI_SCRIPT) {
            return;
        }
        if (defined('PHPUNIT_TEST') && PHPUNIT_TEST) {
            return;
        }
        if (!empty($CFG->upgraderunning)) {
            return;
        }
        if (function_exists('during_initial_install') && during_initial_install()) {
            return;
        }

        require_once(__DIR__ . '/request_path.php');
        require_once(__DIR__ . '/app_frame.php');

        $path = request_path::current();
        if ($path === '' || self::is_quiz_or_attendance($path)) {
            return;
        }

        $isfile = self::is_native_file_script($path);
        $isview = self::is_material_view_script($path);
        if ($isfile || $isview) {
            self::guard_native_material($courseorid, $cm, $path, $isfile, $isview);
            return;
        }

        app_frame::after_login_redirect($courseorid, (bool)$preventredirect);
    }

    /**
     * @param mixed $courseorid
     * @param mixed $cm
     * @param string $path
     * @param bool $isfile
     * @param bool $isview
     */
    protected static function guard_native_material($courseorid, $cm, string $path, bool $isfile, bool $isview): void {
        global $USER;

        $modname = '';
        $courseid = 0;
        if (is_object($cm) && !empty($cm->modname)) {
            $modname = (string)$cm->modname;
            $courseid = isset($cm->course) ? (int)$cm->course : 0;
        }
        if ($courseid <= 0) {
            $courseid = self::courseid_from($courseorid);
        }
        if ($modname === '' && $isview) {
            if (request_path::ends_with($path, '/mod/resource/view.php')) {
                $modname = 'resource';
            } else if (request_path::ends_with($path, '/mod/folder/view.php')) {
                $modname = 'folder';
            } else {
                $modname = 'url';
            }
        }
        if (!self::is_material_mod($modname)) {
            return;
        }
        if ($courseid <= 0 || $courseid === (int)SITEID) {
            return;
        }

        require_once(__DIR__ . '/material_access.php');
        require_once(__DIR__ . '/permissions_manager.php');
        require_once(__DIR__ . '/course_access_helper.php');

        $zone = course_access_helper::get_instructor_zone_courseid();
        $level = material_access::level_for_course($courseid);
        $isinstructorcourse = ($zone > 0 && $courseid === $zone && !material_access::zone_overlaps_level($zone));
        if ($level === '' && !$isinstructorcourse) {
            return;
        }

        if (empty($USER->id) || isguestuser($USER)) {
            self::deny($isfile);
        }
        if (is_siteadmin($USER) || permissions_manager::user_can_manage($USER)) {
            return;
        }

        if (is_object($cm) && !empty($cm->id)) {
            $record = new \stdClass();
            $record->id = (int)$cm->id;
            $record->course = isset($cm->course) ? (int)$cm->course : $courseid;
            $record->modname = isset($cm->modname) ? (string)$cm->modname : $modname;
            $allowed = material_access::may_read_cm($USER, $record);
        } else if ($isinstructorcourse) {
            $allowed = material_access::may_read_instructor_library($USER);
        } else {
            $allowed = material_access::may_read_level($USER, $level);
        }
        if (!$allowed) {
            self::deny($isfile);
        }
    }

    /**
     * @param mixed $courseorid
     */
    protected static function courseid_from($courseorid): int {
        if (is_object($courseorid) && isset($courseorid->id)) {
            return (int)$courseorid->id;
        }
        return (int)$courseorid;
    }

    /**
     * Same response for deny and missing. Enrolment rows are not changed.
     */
    protected static function deny(bool $isfile): void {
        if ($isfile && function_exists('send_file_not_found')) {
            send_file_not_found();
        }
        throw new \moodle_exception('materials_native_denied', 'local_tm_certification');
    }
}
