<?php
/**
 * Contract class consumed by auth_tm_instructor (workstream C).
 *
 * auth_tm_instructor\bridge_gateway calls exactly these four static methods
 * (api_version >= 1). Results are ['success' => bool, 'code' => string] where
 * code is 'ok' or one of the API_CONTRACT machine codes
 * (peer_disabled, auth_fail, conflict, uncertain, rate_limited, validation,
 * auth_unsupported_password). Local-only failures are mapped so that:
 *   - anything that is "wrong password / not allowed to log in" => auth_fail
 *     (no role / existence leak to the login page),
 *   - bridge off / TM unreachable / not configured          => peer_disabled,
 *   - unknown outcome of a write                             => uncertain.
 *
 * Optional extras for the auth plugin (not part of api_version 1 minimum):
 *   user_update_allowed($old, $new)  veto for user_update() (username change)
 *   can_change_password($user) / can_reset_password($user)
 *   password_service_available()     bridge on + TM health OK (forgot-password gate)
 *
 * Never logs or returns passwords. Never queues. Never falls back to a local hash.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

defined('MOODLE_INTERNAL') || die();

class auth_support {

    /** Contract version (auth_tm_instructor requires >= 1). */
    public const API_VERSION = 1;

    public static function api_version(): int {
        return self::API_VERSION;
    }

    /**
     * True only when configured AND the single switch is on AND the peer acked.
     */
    public static function is_enabled(): bool {
        try {
            return config::bridge_enabled();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @param \stdClass $user id, username (auth/suspended ignored)
     * @return array{success:bool,code:string}
     */
    public static function verify_password(\stdClass $user, string $password): array {
        try {
            if (service::verify_password($user, $password)) {
                return ['success' => true, 'code' => 'ok'];
            }
            $f = service::last_failure();
            return ['success' => false, 'code' => self::map_code($f['code'] ?? 'auth_fail', true)];
        } catch (\Throwable $e) {
            return ['success' => false, 'code' => 'peer_disabled'];
        }
    }

    /**
     * Immediate update at TM; never queued.
     *
     * @return array{success:bool,code:string}
     */
    public static function update_password(\stdClass $user, string $newpassword): array {
        try {
            if (service::update_password($user, $newpassword)) {
                // Core stores a password_history hash right after a successful reset/change.
                \core_shutdown_manager::register_function([integrity::class, 'purge_password_history'],
                    [(int)$user->id]);
                return ['success' => true, 'code' => 'ok'];
            }
            $f = service::last_failure();
            return ['success' => false, 'code' => self::map_code($f['code'] ?? 'uncertain', false)];
        } catch (\Throwable $e) {
            return ['success' => false, 'code' => 'uncertain'];
        }
    }

    /**
     * Veto for auth_tm_instructor::user_update($olduser, $newuser): false = refuse the
     * save BEFORE it is written (editadvanced.php:214 / edit.php:224). Username only.
     */
    public static function user_update_allowed(\stdClass $olduser, \stdClass $newuser): bool {
        try {
            return integrity::user_update_allowed($olduser, $newuser);
        } catch (\Throwable $e) {
            return true;
        }
    }

    public static function can_change_password(\stdClass $user): bool {
        try {
            return service::can_change_password($user);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function can_reset_password(\stdClass $user): bool {
        try {
            return service::can_reset_password($user);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Bridge on AND TM answered a recent health ping (cached HEALTH_TTL seconds). Used by
     * auth_tm_instructor::can_reset_password() so core /login/forgot_password.php issues no
     * reset token while TM is down. False on any problem.
     */
    public static function password_service_available(): bool {
        try {
            return config::bridge_enabled() && client::peer_reachable_cached();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Map internal failure codes onto the API_CONTRACT vocabulary.
     */
    public static function map_code(string $code, bool $login): string {
        switch ($code) {
            case 'peer_disabled':
            case 'rate_limited':
            case 'conflict':
            case 'validation':
            case 'auth_unsupported_password':
            case 'uncertain':
                return $code;
            case 'bridge_disabled':
            case 'peer_unreachable':
            case 'peer_bad_response':
            case 'not_configured':
                // Reads are definitively refused; writes with no answer are unknown.
                return ($login || $code === 'bridge_disabled' || $code === 'not_configured') ? 'peer_disabled' : 'uncertain';
            case 'auth_fail':
                // Peer rejected OUR signature: operational problem, not a wrong password.
                return 'peer_disabled';
            case 'invalid_credentials':
            case 'not_integrated':
            case 'not_entitled':
            case 'suspended':
            case 'deleted':
            case 'revoked':
                return 'auth_fail';
            default:
                return $login ? 'auth_fail' : 'validation';
        }
    }
}
