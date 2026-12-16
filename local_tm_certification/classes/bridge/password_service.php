<?php
/**
 * Password verify / update delegated to the user's OWN authentication plugin.
 *
 * Hard rules (D3, PASSWORD_USERNAME_CONTROL, AUTH_DESIGN §5):
 *  - Always resolve get_auth_plugin($user->auth); never assume a Moodle-hash (validate_internal_user_password).
 *  - SSO-style auth (saml2, ...) or plugins that cannot change passwords answer `auth_unsupported_password`.
 *  - Passwords are used in memory only: never stored, queued, cached (opid cache holds success flags only),
 *    logged, put in events, or echoed in a response.
 *  - Password changes have zero dependency on the peer being reachable (this runs entirely on TM).
 *  - Directory accounts (ldap, D16) stay directory accounts: verify goes through the auth plugin only.
 *    LDAP password update is always refused (company rule: LDAP users do not change their own passwords).
 *    The user is never converted to manual and no local hash is written. SAML2 is out of the bridge scope.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\bridge;

use local_tm_certification\event\bridge_activity;

defined('MOODLE_INTERNAL') || die();

class password_service {

    /** Sanity cap; real policy is enforced by Moodle's password policy. */
    public const MAX_LENGTH = 256;

    // Stable `detail` values of auth_unsupported_password (independent of the auth plugin name) so the peer can
    // pick a natural-language message. The auth plugin name goes to the activity log only.

    /** SSO-style / passwordless auth: no username+password on TM at all. */
    public const DETAIL_PASSWORDLESS = 'passwordless_auth';
    /** Auth plugin is disabled on TM. */
    public const DETAIL_AUTH_DISABLED = 'auth_disabled';
    /** Directory (e.g. LDAP) does not allow password changes through Moodle. */
    public const DETAIL_DIRECTORY_READONLY = 'directory_password_readonly';
    /** Directory password is changed through the company's own change-password page. */
    public const DETAIL_CHANGE_URL = 'directory_password_change_url';
    /** D16: LDAP instructors never change or reset passwords through the bridge. */
    public const DETAIL_LDAP_CONTACT_MIS = 'ldap_password_contact_mis';

    /**
     * password/verify
     *
     * @param array $data username|parent_userid + password
     * @return array
     */
    public static function verify(array $data, string $opid): array {
        global $CFG;
        require_once($CFG->libdir . '/moodlelib.php');

        $password = self::read_password($data, 'password');
        $user = entitlement::find_user($data);

        // Do not tell the peer apart "no such user / suspended / not instructor / wrong password".
        if (!$user || !entitlement::is_entitled($user)) {
            bridge_activity::log('password_verify', bridge_exception::AUTH_FAIL, $user ? (int)$user->id : 0, $opid);
            throw new bridge_exception(bridge_exception::AUTH_FAIL);
        }
        if (function_exists('login_is_lockedout') && login_is_lockedout($user)) {
            bridge_activity::log('password_verify', bridge_exception::RATE_LIMITED, (int)$user->id, $opid);
            throw new bridge_exception(bridge_exception::RATE_LIMITED);
        }
        if (!entitlement::auth_supports_password($user)) {
            bridge_activity::log('password_verify', bridge_exception::AUTH_UNSUPPORTED_PASSWORD, (int)$user->id, $opid,
                ['auth' => $user->auth]);
            throw new bridge_exception(bridge_exception::AUTH_UNSUPPORTED_PASSWORD, self::DETAIL_PASSWORDLESS);
        }
        if (!is_enabled_auth($user->auth)) {
            bridge_activity::log('password_verify', bridge_exception::AUTH_FAIL, (int)$user->id, $opid, ['reason' => 'auth_disabled']);
            throw new bridge_exception(bridge_exception::AUTH_FAIL);
        }
        self::assert_identity_stable('password_verify', $user, $data, $opid);

        try {
            $auth = get_auth_plugin($user->auth);
            $ok = (bool)$auth->user_login($user->username, $password);
        } catch (\Throwable $e) {
            // e.g. LDAP server down: we do not know, and must not say "wrong password".
            bridge_activity::log('password_verify', bridge_exception::UNCERTAIN, (int)$user->id, $opid,
                ['auth' => $user->auth, 'exception' => get_class($e)]);
            throw new bridge_exception(bridge_exception::UNCERTAIN, 'auth_backend');
        }

        if (!$ok) {
            if (function_exists('login_attempt_failed')) {
                login_attempt_failed($user);
            }
            bridge_activity::log('password_verify', bridge_exception::AUTH_FAIL, (int)$user->id, $opid, ['auth' => $user->auth]);
            throw new bridge_exception(bridge_exception::AUTH_FAIL);
        }
        if (function_exists('login_attempt_valid')) {
            login_attempt_valid($user);
        }
        bridge_activity::log('password_verify', 'ok', (int)$user->id, $opid, ['auth' => $user->auth]);
        return [
            'verified' => true,
            'parent_userid' => (int)$user->id,
            'username' => (string)$user->username,
            'auth' => (string)$user->auth,
            'firstname' => (string)$user->firstname,
            'lastname' => (string)$user->lastname,
            'email' => (string)$user->email,
        ];
    }

    /**
     * password/update  (AICC -> TM). Synchronous only; NEVER queued.
     *
     * @param array $data username|parent_userid + new_password
     * @return array
     */
    public static function update(array $data, string $opid): array {
        global $CFG;
        require_once($CFG->libdir . '/moodlelib.php');

        $new = self::read_password($data, 'new_password');
        $user = entitlement::find_user($data);
        if (!$user || !entitlement::is_entitled($user)) {
            bridge_activity::log('password_update', bridge_exception::AUTH_FAIL, $user ? (int)$user->id : 0, $opid);
            throw new bridge_exception(bridge_exception::AUTH_FAIL);
        }
        // D16: company rule — LDAP users do not change their own passwords via the bridge.
        // Check this before the enabled-auth gate so the refusal is always the MIS prompt,
        // even when the LDAP plugin is not in the PHPUnit enabled-auth list.
        // Do not inspect or change LDAP plugin settings; leave TM native LDAP management as-is.
        if ((string)$user->auth === 'ldap') {
            self::assert_identity_stable('password_update', $user, $data, $opid);
            bridge_activity::log('password_update', bridge_exception::AUTH_UNSUPPORTED_PASSWORD, (int)$user->id, $opid,
                ['auth' => 'ldap', 'reason' => self::DETAIL_LDAP_CONTACT_MIS]);
            throw new bridge_exception(bridge_exception::AUTH_UNSUPPORTED_PASSWORD, self::DETAIL_LDAP_CONTACT_MIS);
        }
        if (!entitlement::auth_supports_password($user) || !is_enabled_auth($user->auth)) {
            $detail = entitlement::auth_supports_password($user) ? self::DETAIL_AUTH_DISABLED : self::DETAIL_PASSWORDLESS;
            bridge_activity::log('password_update', bridge_exception::AUTH_UNSUPPORTED_PASSWORD, (int)$user->id, $opid,
                ['auth' => $user->auth, 'reason' => $detail]);
            throw new bridge_exception(bridge_exception::AUTH_UNSUPPORTED_PASSWORD, $detail);
        }
        self::assert_identity_stable('password_update', $user, $data, $opid);

        try {
            $auth = get_auth_plugin($user->auth);
            // Same gates as core login/change_password.php: no local change is invented for a directory account.
            if (!$auth->can_change_password()) {
                bridge_activity::log('password_update', bridge_exception::AUTH_UNSUPPORTED_PASSWORD, (int)$user->id, $opid,
                    ['auth' => $user->auth, 'reason' => self::DETAIL_DIRECTORY_READONLY]);
                throw new bridge_exception(bridge_exception::AUTH_UNSUPPORTED_PASSWORD, self::DETAIL_DIRECTORY_READONLY);
            }
            if ($auth->change_password_url()) {
                bridge_activity::log('password_update', bridge_exception::AUTH_UNSUPPORTED_PASSWORD, (int)$user->id, $opid,
                    ['auth' => $user->auth, 'reason' => self::DETAIL_CHANGE_URL]);
                throw new bridge_exception(bridge_exception::AUTH_UNSUPPORTED_PASSWORD, self::DETAIL_CHANGE_URL);
            }

            $errmsg = '';
            if (!check_password_policy($new, $errmsg, $user)) {
                bridge_activity::log('password_update', bridge_exception::VALIDATION, (int)$user->id, $opid,
                    ['reason' => 'password_policy']);
                throw new bridge_exception(bridge_exception::VALIDATION, 'password_policy');
            }

            $ok = (bool)$auth->user_update_password($user, $new);
        } catch (bridge_exception $e) {
            throw $e;
        } catch (\Throwable $e) {
            bridge_activity::log('password_update', bridge_exception::UNCERTAIN, (int)$user->id, $opid,
                ['auth' => $user->auth, 'exception' => get_class($e)]);
            throw new bridge_exception(bridge_exception::UNCERTAIN, 'auth_backend');
        }

        if (!$ok) {
            bridge_activity::log('password_update', bridge_exception::VALIDATION, (int)$user->id, $opid,
                ['auth' => $user->auth, 'reason' => 'update_rejected']);
            throw new bridge_exception(bridge_exception::VALIDATION, 'update_rejected');
        }
        unset_user_preference('auth_forcepasswordchange', $user);
        bridge_activity::log('password_update', 'ok', (int)$user->id, $opid, ['auth' => $user->auth]);
        return ['updated' => true, 'parent_userid' => (int)$user->id];
    }

    private static function assert_identity_stable(string $action, \stdClass $user, array $data, string $opid): void {
        try {
            entitlement::assert_identity_stable($user, $data);
        } catch (bridge_exception $e) {
            bridge_activity::log($action, $e->errcode, (int)$user->id, $opid, ['reason' => $e->detail]);
            throw $e;
        }
    }

    private static function read_password(array $data, string $key): string {
        if (!isset($data[$key]) || !is_string($data[$key]) || $data[$key] === ''
                || strlen($data[$key]) > self::MAX_LENGTH) {
            throw new bridge_exception(bridge_exception::VALIDATION, $key);
        }
        return $data[$key];
    }
}
