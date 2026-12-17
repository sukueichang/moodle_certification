<?php
/**
 * Admin AICC focus mode. Presentation only; does not change roles or capabilities.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class focus_mode {

    const PREF = 'local_tm_certification_focusmode';

    /**
     * Site admins and managers only. Instructors and students cannot toggle.
     *
     * @return bool
     */
    public static function can_toggle(): bool {
        if (!isloggedin() || isguestuser()) {
            return false;
        }
        require_once(__DIR__ . '/permissions_manager.php');
        return is_siteadmin() || permissions_manager::user_can_manage();
    }

    /**
     * Default is off. Preference is per user.
     *
     * @return bool
     */
    public static function enabled(): bool {
        if (!self::can_toggle()) {
            return false;
        }
        return (string)get_user_preferences(self::PREF, '0') === '1';
    }

    /**
     * @param bool $on
     */
    public static function set_enabled(bool $on): void {
        if (!self::can_toggle()) {
            return;
        }
        set_user_preference(self::PREF, $on ? '1' : '0');
    }

    /**
     * @param bool $on
     * @param string $return local URL
     * @return \moodle_url
     */
    public static function toggle_url(bool $on, string $return = '/'): \moodle_url {
        return new \moodle_url('/local/tm_certification/focus_mode.php', [
            'enable' => $on ? 1 : 0,
            'sesskey' => sesskey(),
            'return' => $return,
        ]);
    }
}
