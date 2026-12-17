<?php
/**
 * Learner/instructor frame: course-home redirect, body class, activity bar.
 *
 * Admin and manager views stay on Moodle chrome unless that user enabled AICC focus mode.
 * Focus mode changes presentation only. It does not redirect Admin or change roles.
 * Quiz, attendance, AJAX, web services, login, and file scripts are not redirected.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class app_frame {

    public static function is_learner_audience(): bool {
        require_once(__DIR__ . '/permissions_manager.php');
        if (!isloggedin() || isguestuser()) {
            return false;
        }
        if (is_siteadmin()) {
            return false;
        }
        $view = permissions_manager::resolve_dashboard_view();
        return $view === 'instruct' || $view === 'examinee';
    }

    /**
     * Learner chrome, or Admin focus mode. Focus mode does not redirect or change roles.
     *
     * @return bool
     */
    public static function uses_aicc_chrome(): bool {
        if (self::is_learner_audience()) {
            return true;
        }
        require_once(__DIR__ . '/focus_mode.php');
        return focus_mode::enabled();
    }

    public static function script_path(): string {
        require_once(__DIR__ . '/request_path.php');
        return request_path::current();
    }

    /**
     * Course-home redirect from after_require_login (headers not sent).
     *
     * @param mixed $courseorid
     * @param bool $preventredirect
     */
    public static function after_login_redirect($courseorid = null, $preventredirect = false): void {
        if (!empty($preventredirect)) {
            return;
        }
        if (defined('CLI_SCRIPT') && CLI_SCRIPT) {
            return;
        }
        if (defined('AJAX_SCRIPT') && AJAX_SCRIPT) {
            return;
        }
        if (defined('WS_SERVER') && WS_SERVER) {
            return;
        }
        if (!self::is_learner_audience()) {
            return;
        }
        self::maybe_redirect($courseorid);
    }

    public static function before_headers(): void {
        global $PAGE;
        if (defined('CLI_SCRIPT') && CLI_SCRIPT) {
            return;
        }
        if (defined('AJAX_SCRIPT') && AJAX_SCRIPT) {
            return;
        }
        if (defined('WS_SERVER') && WS_SERVER) {
            return;
        }
        if (!self::uses_aicc_chrome()) {
            return;
        }
        self::mark_body();
        if (!empty($PAGE)) {
            // Body class is enough for CSS. Redirect only for course entry points.
        }
        // Focus mode must not send Admin through learner course redirects.
        if (self::is_learner_audience()) {
            self::maybe_redirect();
        }
    }

    public static function head_markup(): string {
        if (!self::uses_aicc_chrome()) {
            return '';
        }
        require_once(__DIR__ . '/dashboard_helper.php');
        $href = dashboard_helper::asset_url('/local/tm_certification/styles/aicc_app_frame.css')->out(false);
        return \html_writer::empty_tag('link', [
            'rel' => 'stylesheet',
            'type' => 'text/css',
            'href' => $href,
        ]);
    }

    public static function native_activity_bar(): string {
        global $PAGE;
        if (!self::uses_aicc_chrome() || empty($PAGE)) {
            return '';
        }
        require_once(__DIR__ . '/request_path.php');
        if (!request_path::is_quiz_or_attendance(self::script_path())) {
            return '';
        }
        require_once(__DIR__ . '/dashboard_helper.php');
        $back = dashboard_helper::dashboard_landing_url();
        $html = \html_writer::start_div('aicc-activity-bar');
        $html .= \html_writer::link(
            $back,
            get_string('aicc_activity_back', 'local_tm_certification'),
            ['class' => 'aicc-activity-bar__back']
        );
        $html .= \html_writer::span(
            get_string('aicc_activity_bar', 'local_tm_certification'),
            'aicc-activity-bar__label'
        );
        require_once(__DIR__ . '/focus_mode.php');
        if (focus_mode::enabled()) {
            $return = (!empty($PAGE->url)) ? $PAGE->url->out_as_local_url(false) : '/';
            $html .= \html_writer::link(
                focus_mode::toggle_url(false, $return),
                get_string('aicc_focus_restore', 'local_tm_certification'),
                ['class' => 'aicc-activity-bar__back']
            );
        }
        $html .= \html_writer::end_div();
        return $html;
    }

    protected static function mark_body(): void {
        global $PAGE;
        if (empty($PAGE)) {
            return;
        }
        require_once(__DIR__ . '/request_path.php');
        $path = self::script_path();
        if (request_path::is_quiz_or_attendance($path)) {
            $PAGE->add_body_class('aicc-app-page');
            $PAGE->add_body_class('aicc-native-activity');
            return;
        }
        if (self::is_shell_page($path)) {
            $PAGE->add_body_class('aicc-app-page');
            $PAGE->add_body_class('aicc-plugin-page');
        }
    }

    /**
     * @param mixed $courseorid Optional course from require_login
     */
    protected static function maybe_redirect($courseorid = null): void {
        require_once(__DIR__ . '/request_path.php');
        $path = self::script_path();
        if (self::is_sensitive($path) || request_path::is_quiz_or_attendance($path)) {
            return;
        }
        if (request_path::is_course_view($path)) {
            $courseid = self::courseid_from($courseorid);
            if ($courseid <= 0) {
                $courseid = optional_param('id', 0, PARAM_INT);
            }
            if (self::is_mapped_course($courseid)) {
                redirect(self::url_for_course($courseid));
            }
            return;
        }
        if (request_path::is_material_view_script($path)) {
            $cmid = optional_param('id', 0, PARAM_INT);
            $cm = get_coursemodule_from_id('', $cmid, 0, false, IGNORE_MISSING);
            $courseid = $cm ? (int)$cm->course : 0;
            if (self::is_mapped_course($courseid)) {
                redirect(self::url_for_course($courseid));
            }
        }
        if (request_path::is_course_index($path)) {
            require_once(__DIR__ . '/dashboard_helper.php');
            redirect(dashboard_helper::dashboard_landing_url());
        }
    }

    /**
     * @param mixed $courseorid
     */
    protected static function courseid_from($courseorid): int {
        if (is_object($courseorid) && isset($courseorid->id)) {
            return (int)$courseorid->id;
        }
        if (is_numeric($courseorid)) {
            return (int)$courseorid;
        }
        return 0;
    }

    /**
     * Level course or instructor-resource course. Brochure courses stay native.
     */
    public static function is_mapped_course(int $courseid): bool {
        require_once(__DIR__ . '/course_access_helper.php');
        require_once(__DIR__ . '/material_access.php');
        if ($courseid <= 0) {
            return false;
        }
        $zone = course_access_helper::get_instructor_zone_courseid();
        if ($zone > 0 && $courseid === $zone && !material_access::zone_overlaps_level($zone)) {
            return true;
        }
        return material_access::level_for_course($courseid) !== '';
    }

    /**
     * Mapped courses go to the material center. Unmapped courses are not passed here.
     *
     * @param int $courseid
     * @return \moodle_url
     */
    public static function url_for_course(int $courseid): \moodle_url {
        require_once(__DIR__ . '/course_access_helper.php');
        require_once(__DIR__ . '/dashboard_helper.php');
        require_once(__DIR__ . '/material_access.php');
        $zone = course_access_helper::get_instructor_zone_courseid();
        if ($courseid > 0 && $zone > 0 && $courseid === $zone && !material_access::zone_overlaps_level($zone)) {
            return new \moodle_url('/local/tm_certification/materials.php', ['scope' => 'instructor']);
        }
        $level = material_access::level_for_course($courseid);
        if ($level !== '') {
            return new \moodle_url('/local/tm_certification/materials.php', ['level' => $level]);
        }
        return dashboard_helper::dashboard_landing_url();
    }

    protected static function is_shell_page(string $path): bool {
        global $PAGE;
        if (strpos($path, '/local/tm_certification/') !== false) {
            if (strpos($path, '/local/tm_certification/login.php') !== false) {
                return false;
            }
            if (strpos($path, '/local/tm_certification/forgot_password.php') !== false) {
                return false;
            }
            if (strpos($path, '/local/tm_certification/material_file.php') !== false) {
                return false;
            }
            if (strpos($path, '/local/tm_certification/lang_switch.php') !== false) {
                return false;
            }
            if (strpos($path, '/local/tm_certification/api/') !== false) {
                return false;
            }
            return true;
        }
        if (empty($PAGE)) {
            return false;
        }
        $layout = (string)($PAGE->pagelayout ?? '');
        $pagetype = (string)($PAGE->pagetype ?? '');
        if ($layout === 'frontpage' || $pagetype === 'site-index') {
            return true;
        }
        if ($layout === 'mydashboard' || $pagetype === 'my-index') {
            return true;
        }
        return false;
    }

    protected static function is_sensitive(string $path): bool {
        require_once(__DIR__ . '/request_path.php');
        $needles = [
            '/pluginfile.php',
            '/tokenpluginfile.php',
            '/draftfile.php',
            '/webservice/',
            '/lib/ajax/',
            '/lib/editor/',
            '/repository/',
            '/login/',
            '/admin/',
            '/local/tm_certification/material_file.php',
            '/local/tm_certification/lang_switch.php',
            '/local/tm_certification/login.php',
            '/local/tm_certification/forgot_password.php',
            '/local/tm_certification/api/',
        ];
        foreach ($needles as $needle) {
            if (strpos($path, $needle) !== false) {
                return true;
            }
        }
        return request_path::is_native_file_script($path);
    }
}
