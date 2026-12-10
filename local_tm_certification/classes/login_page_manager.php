<?php
/**
 * AICC custom login page enablement via Moodle alternateloginurl.
 *
 * Default OFF. Does not edit core/Theme files. Stores previous alternate URL
 * for one-click / CLI restore.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class login_page_manager {

    public const CFG_ENABLED = 'aicc_custom_login_enabled';
    public const CFG_PREV_ALT = 'aicc_custom_login_prev_alturl';
    public const CFG_OWNED_ALT = 'aicc_custom_login_owned_alturl';

    /**
     * Absolute URL of plugin login page (no hardcoded host).
     */
    public static function login_url(): \moodle_url {
        return new \moodle_url('/local/tm_certification/login.php');
    }

    /**
     * AICC forgot-password request page. Token/set-password stays on native
     * /login/forgot_password.php. Do not write $CFG->forgottenpasswordurl
     * (Moodle 3.10 redirects token links there and would drop the token).
     */
    public static function forgot_url(): \moodle_url {
        return new \moodle_url('/local/tm_certification/forgot_password.php');
    }

    public static function forgottenpasswordurl_is_set(): bool {
        global $CFG;
        return !empty($CFG->forgottenpasswordurl);
    }

    public static function is_enabled(): bool {
        return (int)get_config('local_tm_certification', self::CFG_ENABLED) === 1;
    }

    /**
     * Whether current $CFG->alternateloginurl points at this plugin login.
     */
    public static function is_alternatelogin_pointing_here(): bool {
        global $CFG;
        if (empty($CFG->alternateloginurl)) {
            return false;
        }
        $ours = self::login_url()->out(false);
        $alt = (string)$CFG->alternateloginurl;
        return self::urls_match($alt, $ours);
    }

    /**
     * Enable custom login: backup prior alternate URL, set alternateloginurl.
     *
     * @return array{ok:bool,detail:string}
     */
    public static function enable(): array {
        global $CFG;

        $ours = self::login_url()->out(false);
        $current = isset($CFG->alternateloginurl) ? (string)$CFG->alternateloginurl : '';

        if ($current !== '' && !self::urls_match($current, $ours)) {
            set_config(self::CFG_PREV_ALT, $current, 'local_tm_certification');
        } else if ($current === '') {
            // Empty previous means native login.
            set_config(self::CFG_PREV_ALT, '', 'local_tm_certification');
        }

        set_config('alternateloginurl', $ours);
        set_config(self::CFG_OWNED_ALT, $ours, 'local_tm_certification');
        set_config(self::CFG_ENABLED, 1, 'local_tm_certification');

        return ['ok' => true, 'detail' => 'enabled:' . $ours];
    }

    /**
     * Disable custom login and restore previous alternateloginurl (may be empty).
     *
     * @return array{ok:bool,detail:string}
     */
    public static function disable(): array {
        global $CFG;

        $prev = get_config('local_tm_certification', self::CFG_PREV_ALT);
        if ($prev === false || $prev === null) {
            $prev = '';
        }
        $prev = (string)$prev;

        // Only clear/overwrite if we own the current alternate URL (or enabled flag).
        $ours = self::login_url()->out(false);
        $current = isset($CFG->alternateloginurl) ? (string)$CFG->alternateloginurl : '';
        if ($current === '' || self::urls_match($current, $ours) || self::is_enabled()) {
            if ($prev === '') {
                unset_config('alternateloginurl');
            } else {
                // Do not restore to our own URL.
                if (self::urls_match($prev, $ours)) {
                    unset_config('alternateloginurl');
                    $prev = '';
                } else {
                    set_config('alternateloginurl', $prev);
                }
            }
        }

        set_config(self::CFG_ENABLED, 0, 'local_tm_certification');
        return ['ok' => true, 'detail' => 'disabled;restored_alt=' . ($prev === '' ? '(native)' : $prev)];
    }

    /**
     * Emergency restore used by CLI — force native login entry.
     */
    public static function emergency_restore_native(): array {
        global $CFG;
        $ours = self::login_url()->out(false);
        $current = isset($CFG->alternateloginurl) ? (string)$CFG->alternateloginurl : '';
        if ($current !== '' && self::urls_match($current, $ours)) {
            unset_config('alternateloginurl');
        } else if (self::is_enabled() && $current !== '' && self::urls_match($current, $ours)) {
            unset_config('alternateloginurl');
        } else if (self::is_enabled()) {
            // Flag on but URL already changed — still clear our flag.
            unset_config('alternateloginurl');
        }
        // If somehow still pointing here, force clear.
        if (!empty($CFG->alternateloginurl) && self::urls_match((string)$CFG->alternateloginurl, $ours)) {
            unset_config('alternateloginurl');
        }
        set_config(self::CFG_ENABLED, 0, 'local_tm_certification');
        return [
            'ok' => true,
            'detail' => 'emergency_native;alternateloginurl_cleared_if_ours',
            'login_index' => (new \moodle_url('/login/index.php'))->out(false),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public static function status(): array {
        global $CFG;
        return [
            'enabled' => self::is_enabled(),
            'pointingHere' => self::is_alternatelogin_pointing_here(),
            'loginUrl' => self::login_url()->out(false),
            'alternateLoginUrl' => isset($CFG->alternateloginurl) ? (string)$CFG->alternateloginurl : '',
            'previousAlternate' => (string)(get_config('local_tm_certification', self::CFG_PREV_ALT) ?: ''),
            'nativeLoginUrl' => (new \moodle_url('/login/index.php'))->out(false),
        ];
    }

    private static function urls_match(string $a, string $b): bool {
        $na = rtrim(strtok($a, '?') ?: $a, '/');
        $nb = rtrim(strtok($b, '?') ?: $b, '/');
        return $na !== '' && $na === $nb;
    }
}
