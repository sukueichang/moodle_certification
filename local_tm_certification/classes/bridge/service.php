<?php
/**
 * Bridge service API for auth_tm_instructor (workstream C) and AICC pages.
 *
 * The auth plugin must stay a thin wrapper around these static methods:
 *   user_login()            -> service::verify_password($user, $password)
 *   user_update_password()  -> service::update_password($user, $newpassword)
 *   prevent_local_passwords -> true
 *   can_change_password()   -> service::can_change_password($user)
 *   can_reset_password()    -> service::can_reset_password($user)
 *
 * Hard rules enforced here:
 *  - no local fallback: a failed/unreachable peer is a failed login (never validate_internal_user_password)
 *  - passwords are sent to TM in the request body only; never logged, cached or queued
 *  - the local password column of integrated users stays AUTH_PASSWORD_NOT_CACHED
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

use local_tm_certification\event\bridge_sync;

defined('MOODLE_INTERNAL') || die();

class service {

    /** @var array|null Last failure of verify_password()/update_password() in this request. */
    private static $lastfailure = null;

    /**
     * True when the bridge may be used at all (both sites agreed + configured).
     */
    public static function is_available(): bool {
        return config::bridge_enabled();
    }

    /**
     * True when this AICC user is an integrated instructor (active identity link).
     *
     * @param \stdClass|int $user
     */
    public static function is_integrated($user): bool {
        return idlink::is_integrated($user);
    }

    /**
     * Link row for a user, or null.
     *
     * @param \stdClass|int $user
     * @return \stdClass|null
     */
    public static function get_link($user) {
        $id = is_object($user) ? (int)($user->id ?? 0) : (int)$user;
        return idlink::get_by_aicc($id);
    }

    /**
     * Failure detail from the last verify/update call: ['code' => string, 'message' => string].
     *
     * @return array|null
     */
    public static function last_failure(): ?array {
        return self::$lastfailure;
    }

    public static function clear_failure(): void {
        self::$lastfailure = null;
    }

    /**
     * Human text for a machine code (en/zh_tw via lang pack).
     */
    public static function failure_message(string $code, string $detail = ''): string {
        if ($code === 'auth_unsupported_password') {
            if ($detail === 'ldap_password_contact_mis') {
                return get_string('bridge_err_ldap_password_contact_mis', 'local_tm_certification');
            }
            if ($detail === 'passwordless_auth') {
                return get_string('bridge_err_auth_unsupported_password', 'local_tm_certification');
            }
        }
        if ($code === 'uncertain' && $detail === 'username_drift') {
            return get_string('bridge_err_username_drift', 'local_tm_certification');
        }
        $key = 'bridge_err_' . $code;
        if (get_string_manager()->string_exists($key, 'local_tm_certification')) {
            return get_string($key, 'local_tm_certification');
        }
        return get_string('bridge_err_generic', 'local_tm_certification');
    }

    /**
     * Verify an integrated instructor's password against TM Online Training.
     *
     * Order: bridge on -> active link -> TM password/verify -> live entitlement.
     * Anything else is false. No local hash is ever consulted.
     *
     * @param \stdClass $user AICC user row
     */
    public static function verify_password(\stdClass $user, string $password): bool {
        self::$lastfailure = null;
        if (!config::bridge_enabled()) {
            return self::fail('bridge_disabled');
        }
        $link = idlink::get_by_aicc((int)$user->id);
        if (!$link || $link->status !== idlink::STATUS_ACTIVE) {
            return self::fail('not_integrated');
        }
        if ($password === '') {
            return self::fail('invalid_credentials');
        }
        $r = client::call('password/verify', [
            'parent_userid' => (int)$link->parent_userid,
            'password' => $password,
        ]);
        if (!$r['ok']) {
            bridge_sync::log('password_verify', 'fail', ['code' => $r['code'], 'opid' => $r['opid'],
                'parent_userid' => $link->parent_userid], (int)$user->id);
            // TM answers a wrong password with a bare auth_fail (same as unknown / not entitled).
            return self::fail($r['code'] === 'auth_fail' ? 'invalid_credentials' : $r['code'], (string)$r['message']);
        }
        if (empty($r['data']['verified'])) {
            bridge_sync::log('password_verify', 'fail', ['code' => 'invalid_credentials', 'opid' => $r['opid'],
                'parent_userid' => $link->parent_userid], (int)$user->id);
            return self::fail('invalid_credentials');
        }
        $ent = entitlement::check($link, true, true);
        if (!$ent['allowed']) {
            bridge_sync::log('password_verify', 'fail', ['code' => 'not_entitled:' . $ent['status'],
                'opid' => $r['opid'], 'parent_userid' => $link->parent_userid], (int)$user->id);
            return self::fail($ent['code'] !== 'ok' ? $ent['code'] : self::entitlement_code($ent['status']));
        }
        bridge_sync::log('password_verify', 'ok', ['opid' => $r['opid'], 'parent_userid' => $link->parent_userid],
            (int)$user->id);
        return true;
    }

    /**
     * Change the shared password at TM Online Training. Never queued: if TM is
     * unreachable or the outcome is unknown the change is refused.
     *
     * @param \stdClass $user AICC user row
     */
    public static function update_password(\stdClass $user, string $newpassword): bool {
        global $DB;
        self::$lastfailure = null;
        if (!config::bridge_enabled()) {
            return self::fail('bridge_disabled');
        }
        $link = idlink::get_by_aicc((int)$user->id);
        if (!$link || $link->status !== idlink::STATUS_ACTIVE) {
            return self::fail('not_integrated');
        }
        if ($newpassword === '') {
            return self::fail('validation');
        }
        $ent = entitlement::check($link, true, true);
        if (!$ent['allowed']) {
            return self::fail($ent['code'] !== 'ok' ? $ent['code'] : self::entitlement_code($ent['status']));
        }
        $r = client::call('password/update', [
            'parent_userid' => (int)$link->parent_userid,
            'new_password' => $newpassword,
        ], ['retry_same_opid' => true]);
        if (!$r['ok']) {
            bridge_sync::log('password_update', $r['code'] === 'uncertain' ? 'uncertain' : 'fail', [
                'code' => $r['code'], 'opid' => $r['opid'], 'parent_userid' => $link->parent_userid,
            ], (int)$user->id);
            if ($r['message'] === 'password_policy') {
                return self::fail('password_policy');
            }
            return self::fail($r['code'], (string)$r['message']);
        }
        // Keep the local column unusable (D3). No hash of the new password is stored.
        $DB->set_field('user', 'password', AUTH_PASSWORD_NOT_CACHED, ['id' => $user->id]);
        bridge_sync::log('password_update', 'ok', ['opid' => $r['opid'], 'parent_userid' => $link->parent_userid],
            (int)$user->id);
        return true;
    }

    /**
     * Whether an integrated user may change the shared password right now.
     *
     * @return array{ok:bool,reason:string} reason: ''|bridge_disabled|peerdown|noauth|not_integrated
     */
    public static function password_change_state(\stdClass $user): array {
        if (!idlink::owns_credentials($user)) {
            return ['ok' => true, 'reason' => 'not_integrated'];
        }
        if (!config::bridge_enabled()) {
            return ['ok' => false, 'reason' => 'bridge_disabled'];
        }
        if (!idlink::is_integrated($user)) {
            return ['ok' => false, 'reason' => 'bridge_disabled'];
        }
        if (!config::auth_plugin_enabled()) {
            return ['ok' => false, 'reason' => 'noauth'];
        }
        if (!client::peer_reachable_cached()) {
            return ['ok' => false, 'reason' => 'peerdown'];
        }
        return ['ok' => true, 'reason' => ''];
    }

    /**
     * Auth hook: can this user change the password through the bridge?
     */
    public static function can_change_password(\stdClass $user): bool {
        return config::bridge_enabled() && idlink::is_integrated($user);
    }

    /**
     * Auth hook: forgot-password is allowed for integrated users only when the
     * bridge is on (the final write is always {@see update_password()}).
     */
    public static function can_reset_password(\stdClass $user): bool {
        return config::bridge_enabled() && idlink::is_integrated($user);
    }

    /**
     * Entitlement for an AICC user (cache by default).
     *
     * @return array{allowed:bool,status:string,source:string,code:string}
     */
    public static function check_entitlement(\stdClass $user, bool $live = false, bool $sensitive = false): array {
        $link = idlink::get_by_aicc((int)$user->id);
        if (!$link || !in_array($link->status, [idlink::STATUS_ACTIVE, idlink::STATUS_REVOKED], true)) {
            return ['allowed' => false, 'status' => 'unknown', 'source' => 'none', 'code' => 'not_integrated'];
        }
        return entitlement::check($link, $live, $sensitive);
    }

    /**
     * Link or create the AICC account for a verified TM identity (redeemed ticket).
     *
     * @return array{ok:bool,code:string,user:?\stdClass,created:bool}
     */
    public static function provision(array $identity): array {
        if (!config::bridge_enabled()) {
            return ['ok' => false, 'code' => 'bridge_disabled', 'user' => null, 'created' => false];
        }
        return link_manager::resolve($identity);
    }

    /**
     * Should the forgot-password flow send a reset mail for this lookup?
     * Integrated instructors only get one when TM is reachable and the account
     * is still entitled; otherwise the caller stays silent (generic public reply).
     */
    public static function reset_allowed_for(string $username, string $email): bool {
        global $DB, $CFG;
        $user = null;
        if ($username !== '') {
            $user = $DB->get_record('user', ['username' => \core_text::strtolower($username),
                'mnethostid' => $CFG->mnet_localhost_id, 'deleted' => 0], '*', IGNORE_MISSING);
        } else if ($email !== '') {
            $rows = $DB->get_records_select('user',
                'deleted = 0 AND mnethostid = :h AND ' . $DB->sql_equal('email', ':e', false, false),
                ['h' => $CFG->mnet_localhost_id, 'e' => $email], '', '*', 0, 2);
            $user = count($rows) === 1 ? reset($rows) : null;
        }
        if (!$user || !idlink::owns_credentials($user)) {
            return true;
        }
        if (!idlink::is_integrated($user) || !config::bridge_enabled() || !config::auth_plugin_enabled()) {
            bridge_sync::log('forgot_password', 'skipped', ['code' => 'bridge_unavailable'], (int)$user->id);
            return false;
        }
        $ent = self::check_entitlement($user, true, true);
        if (!$ent['allowed']) {
            bridge_sync::log('forgot_password', 'skipped', ['code' => $ent['code'] !== 'ok' ? $ent['code'] : $ent['status']],
                (int)$user->id);
            return false;
        }
        $link = idlink::get_by_aicc((int)$user->id);
        if ($link) {
            $live = entitlement::fetch((int)$link->parent_userid);
            if (!empty($live['ok']) && (string)$live['auth'] === 'ldap') {
                bridge_sync::log('forgot_password', 'skipped', [
                    'code' => 'ldap_password_contact_mis',
                ], (int)$user->id);
                return false;
            }
        }
        return true;
    }

    /**
     * Continuous revalidation for a signed-in instructor (call at most every
     * SESSION_REVALIDATE_TTL). Peer outage never logs anybody out (spec section 5).
     *
     * @return string ok|revoked|blocked|skipped
     */
    public static function revalidate_session(\stdClass $user): string {
        if (!config::bridge_enabled()) {
            return 'skipped';
        }
        $link = idlink::get_by_aicc((int)$user->id);
        if (!$link || $link->status !== idlink::STATUS_ACTIVE) {
            return 'skipped';
        }
        $ent = entitlement::check($link, true, false);
        if ($ent['source'] === 'live') {
            if ($ent['status'] === entitlement::SUSPENDED || $ent['status'] === entitlement::DELETED) {
                return 'blocked';
            }
            return $ent['status'] === entitlement::REVOKED ? 'revoked' : 'ok';
        }
        return 'skipped';
    }

    private static function entitlement_code(string $status): string {
        switch ($status) {
            case entitlement::SUSPENDED:
                return 'suspended';
            case entitlement::DELETED:
                return 'deleted';
            default:
                return 'not_entitled';
        }
    }

    private static function fail(string $code, string $detail = ''): bool {
        self::$lastfailure = ['code' => $code, 'message' => self::failure_message($code, $detail), 'detail' => $detail];
        return false;
    }
}
