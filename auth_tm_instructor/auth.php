<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Authentication plugin: TM instructor accounts (AICC site only).
 *
 * Passwords live ONLY on the TM Online Training parent site. This class is a thin
 * wrapper that forwards Moodle auth callbacks to
 * \local_tm_certification\bridge\auth_support through
 * \auth_tm_instructor\bridge_gateway. It never validates or stores a local hash.
 *
 * @package    auth_tm_instructor
 * @copyright  2026 TM Online Training
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/authlib.php');

/**
 * Auth plugin delegating password verification and change to the TM parent site.
 */
class auth_plugin_tm_instructor extends auth_plugin_base {

    /**
     * Constructor.
     */
    public function __construct() {
        $this->authtype = 'tm_instructor';
        $this->config = get_config('auth_tm_instructor');
    }

    /**
     * Verify a username/password pair. Fail closed: any problem returns false.
     * NEVER falls back to validate_internal_user_password().
     *
     * @param string $username
     * @param string $password
     * @return bool
     */
    public function user_login($username, $password) {
        global $CFG, $DB;

        if ($username === '' || $username === null || (string)$password === '') {
            return false;
        }

        $user = $DB->get_record('user', [
            'username' => $username,
            'mnethostid' => $CFG->mnet_localhost_id,
            'deleted' => 0,
        ], 'id, username, auth, suspended');

        // Only accounts that belong to this auth plugin may use the bridge.
        if (!$user || $user->auth !== $this->authtype) {
            return false;
        }

        $ok = \auth_tm_instructor\bridge_gateway::verify_password($user, $password);
        if (!$ok) {
            $this->flag_login_problem(\auth_tm_instructor\bridge_gateway::get_last_code());
        }
        return $ok;
    }

    /**
     * Change the password on the TM parent site. Never queued, never stored locally.
     *
     * @param stdClass $user User table record.
     * @param string $newpassword Plain text password.
     * @return bool True on success.
     */
    public function user_update_password($user, $newpassword) {
        global $DB;

        if (empty($user->id)) {
            return false;
        }
        // Core already resolved this plugin from the (possibly just-changed) auth value, so do not
        // re-check auth here; local_tm_certification enforces idlink/entitlement on the TM side.
        $user = $DB->get_record('user', ['id' => $user->id, 'deleted' => 0], 'id, username, auth, suspended');
        if (!$user) {
            return false;
        }

        $ok = \auth_tm_instructor\bridge_gateway::update_password($user, $newpassword);
        if (!$ok) {
            $this->notify_problem(\auth_tm_instructor\bridge_gateway::get_last_code());
            return false;
        }

        // Keep the local copy unusable (no cached hash, ever).
        if ($DB->get_field('user', 'password', ['id' => $user->id]) !== AUTH_PASSWORD_NOT_CACHED) {
            $DB->set_field('user', 'password', AUTH_PASSWORD_NOT_CACHED, ['id' => $user->id]);
        }
        return true;
    }

    /**
     * Called by core (e.g. user/editadvanced.php) when a user record is updated.
     *
     * The username of tm_instructor users is locked: it is the key shared with the TM parent site.
     * Any change is rejected with a moodle_exception. If core already wrote the new username
     * (hook called after the write), the old username is restored before throwing.
     *
     * Note: the real core signature is user_update($olduser, $newuser).
     *
     * @param stdClass $olduser User record before the change.
     * @param stdClass $newuser User record after the change.
     * @return bool True when no username change is attempted.
     * @throws moodle_exception When the username would change.
     */
    public function user_update($olduser, $newuser) {
        global $DB;

        if (empty($olduser->id) || !isset($newuser->username)) {
            return true;
        }

        $dbusername = $DB->get_field('user', 'username', ['id' => $olduser->id]);
        $expected = isset($olduser->username) ? (string)$olduser->username : (string)$dbusername;

        $newusername = (string)$newuser->username;
        $written = ($dbusername !== false && (string)$dbusername !== $expected);

        if ($newusername === $expected && !$written) {
            return true;
        }

        if ($written) {
            // Core already persisted a different username: put the original back.
            $DB->set_field('user', 'username', $expected, ['id' => $olduser->id]);
            \core_user::reset_caches();
        }
        throw new moodle_exception('err_username_locked', 'auth_tm_instructor');
    }

    /**
     * Moodle must never write a hash for these users.
     *
     * @return bool
     */
    public function prevent_local_passwords() {
        return true;
    }

    /**
     * Not an internal (database password) auth method.
     *
     * @return bool
     */
    public function is_internal() {
        return false;
    }

    /**
     * No external profile sync: profile data is handled by local_tm_certification.
     *
     * @return bool
     */
    public function is_synchronised_with_external() {
        return false;
    }

    /**
     * No external user info (keeps core from trying to sync fields).
     *
     * @param string $username
     * @return array
     */
    public function get_userinfo($username) {
        return [];
    }

    /**
     * Users may change their password only when the bridge is available and enabled.
     *
     * @return bool
     */
    public function can_change_password() {
        return \auth_tm_instructor\bridge_gateway::is_enabled();
    }

    /**
     * Send core /login/change_password.php to the AICC account page.
     *
     * The core form only knows "Invalid login" when TM Online Training cannot verify the current
     * password. The AICC account page shows a clear "TM Online Training unreachable" panel instead
     * and runs the same checks (local_tm_certification treats this URL as its own internal form).
     * Without local_tm_certification (or its account page) the standard core form stays in use.
     *
     * @return moodle_url|null
     */
    public function change_password_url() {
        try {
            $class = '\\local_tm_certification\\account_settings';
            if (\auth_tm_instructor\bridge_gateway::is_supported() && class_exists($class)
                    && method_exists($class, 'url')) {
                return $class::url('password');
            }
        } catch (\Throwable $e) {
            return null;
        }
        return null;
    }

    /**
     * Forgot-password is allowed only when the bridge is enabled AND TM Online Training answered
     * a recent health check, so core /login/forgot_password.php issues no reset token while TM is
     * down (core then mails its "cannot reset here" notice). The token flow always ends in
     * user_update_password(), which is TM-only and fails closed: no local password is ever set.
     *
     * @return bool
     */
    public function can_reset_password() {
        return \auth_tm_instructor\bridge_gateway::password_service_available();
    }

    /**
     * Admins may assign this method to users; local also sets it on first link.
     *
     * @return bool
     */
    public function can_be_manually_set() {
        return true;
    }

    /**
     * Offer the TM Online Training single sign-on entry on the core login page.
     *
     * The AICC custom login page renders its own instructor button; this covers sites where the
     * custom page is off, so instructors always have the SSO entry next to the password form.
     * Shown only when the integration is available and switched on.
     *
     * @param string $wantsurl Unused (SSO returns to the dashboard / wantsurl stored in session).
     * @return array List of identity providers (url, icon, name).
     */
    public function loginpage_idp_list($wantsurl) {
        if (!\auth_tm_instructor\bridge_gateway::is_enabled()) {
            return [];
        }
        try {
            $sso = '\\local_tm_certification\\bridge\\sso';
            if (!class_exists($sso) || !method_exists($sso, 'start_url')) {
                return [];
            }
            return [[
                'url' => $sso::start_url(),
                'icon' => new \pix_icon('i/user', ''),
                'name' => get_string('login_sso_button', 'auth_tm_instructor'),
            ]];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Self-signup is not offered by this method.
     *
     * @return bool
     */
    public function can_signup() {
        return false;
    }

    /**
     * Show a user-visible reason on the login page for operational (non wrong-password) failures.
     *
     * @param string|null $code
     */
    private function flag_login_problem($code) {
        global $SESSION;

        if (!\auth_tm_instructor\bridge_gateway::is_operational_error($code) || empty($SESSION)) {
            return;
        }
        $SESSION->loginerrormsg = $this->describe_code($code);
    }

    /**
     * Queue a notification for failures during password change.
     *
     * @param string|null $code
     */
    private function notify_problem($code) {
        if ($code === null || $code === \auth_tm_instructor\bridge_gateway::CODE_OK) {
            return;
        }
        try {
            \core\notification::error($this->describe_code($code));
        } catch (\Throwable $e) {
            debugging('auth_tm_instructor: unable to queue notification', DEBUG_DEVELOPER);
        }
    }

    /**
     * Human-readable text for a machine code (never contains secrets).
     *
     * @param string|null $code
     * @return string
     */
    private function describe_code($code) {
        $known = array_merge([
            \auth_tm_instructor\bridge_gateway::CODE_BRIDGE_MISSING,
            \auth_tm_instructor\bridge_gateway::CODE_BRIDGE_DISABLED,
            \auth_tm_instructor\bridge_gateway::CODE_BRIDGE_ERROR,
            \auth_tm_instructor\bridge_gateway::CODE_INVALID_USER,
        ], \auth_tm_instructor\bridge_gateway::TM_CODES);
        if (!in_array($code, $known, true)) {
            $code = \auth_tm_instructor\bridge_gateway::CODE_BRIDGE_ERROR;
        }
        return get_string('err_' . $code, 'auth_tm_instructor');
    }
}
