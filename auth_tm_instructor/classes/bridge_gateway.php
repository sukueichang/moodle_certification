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

namespace auth_tm_instructor;

defined('MOODLE_INTERNAL') || die();

/**
 * Thin, fail-closed adapter between the auth plugin and
 * \local_tm_certification\bridge\auth_support (owned by local_tm_certification).
 *
 * This class holds NO secrets, NO HTTP code and NO password material beyond
 * passing the value straight through to local. Every failure path returns
 * success=false (fail closed). The local password hash is never consulted.
 *
 * Expected contract of the local class (see README.md "CONTRACT"):
 *
 *   namespace local_tm_certification\bridge;
 *   class auth_support {
 *       public static function api_version(): int;                    // >= 1
 *       public static function is_enabled(): bool;
 *       public static function verify_password(\stdClass $user, string $password): array;
 *       public static function update_password(\stdClass $user, string $newpassword): array;
 *   }
 *
 * Result array: ['success' => bool, 'code' => string] where code is 'ok' or one
 * of API_CONTRACT.md machine codes: peer_disabled, auth_fail, conflict,
 * uncertain, rate_limited, validation, auth_unsupported_password.
 *
 * @package    auth_tm_instructor
 * @copyright  2026 TM Online Training
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bridge_gateway {

    /** Local class implementing the bridge-side contract. */
    const SUPPORT_CLASS = '\\local_tm_certification\\bridge\\auth_support';

    /** Minimum contract version this plugin understands. */
    const MIN_API_VERSION = 1;

    /** Codes produced by this adapter itself (not by TM). */
    const CODE_OK = 'ok';
    const CODE_BRIDGE_MISSING = 'bridge_missing';
    const CODE_BRIDGE_DISABLED = 'bridge_disabled';
    const CODE_BRIDGE_ERROR = 'bridge_error';
    const CODE_INVALID_USER = 'invalid_user';

    /** Machine codes defined by API_CONTRACT.md that this plugin knows how to describe. */
    const TM_CODES = [
        'peer_disabled',
        'auth_fail',
        'conflict',
        'uncertain',
        'rate_limited',
        'validation',
        'auth_unsupported_password',
    ];

    /** @var string|null Machine code of the most recent operation in this request. */
    private static $lastcode = null;

    /**
     * Machine code of the last gateway call in this request (null if none).
     *
     * @return string|null
     */
    public static function get_last_code() {
        return self::$lastcode;
    }

    /**
     * Whether local exposes a compatible auth_support class.
     *
     * @return bool
     */
    public static function is_supported() {
        $class = self::SUPPORT_CLASS;
        if (!class_exists($class)) {
            return false;
        }
        foreach (['api_version', 'is_enabled', 'verify_password', 'update_password'] as $method) {
            if (!method_exists($class, $method)) {
                return false;
            }
        }
        try {
            return (int)$class::api_version() >= self::MIN_API_VERSION;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Whether the integration is available AND switched on. False on any problem.
     *
     * @return bool
     */
    public static function is_enabled() {
        if (!self::is_supported()) {
            return false;
        }
        try {
            $class = self::SUPPORT_CLASS;
            return (bool)$class::is_enabled();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Bridge enabled AND TM reachable per local's cached health check (forgot-password gate).
     * Older local builds without auth_support::password_service_available() fall back to is_enabled().
     * False on any problem.
     *
     * @return bool
     */
    public static function password_service_available() {
        if (!self::is_enabled()) {
            return false;
        }
        $class = self::SUPPORT_CLASS;
        if (!method_exists($class, 'password_service_available')) {
            return true;
        }
        try {
            return (bool)$class::password_service_available();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Verify a password against the TM parent site (via local).
     *
     * @param \stdClass $user Moodle user record (id, username, auth).
     * @param string $password Plain text password (never logged, never stored).
     * @return bool True only when TM positively confirmed the password.
     */
    public static function verify_password(\stdClass $user, $password) {
        return self::call('verify_password', $user, (string)$password);
    }

    /**
     * Change the password on the TM parent site (via local). Never queued.
     *
     * @param \stdClass $user Moodle user record (id, username, auth).
     * @param string $newpassword Plain text new password (never logged, never stored).
     * @return bool True only when TM positively confirmed the update.
     */
    public static function update_password(\stdClass $user, $newpassword) {
        return self::call('update_password', $user, (string)$newpassword);
    }

    /**
     * Shared fail-closed dispatcher.
     *
     * @param string $method verify_password|update_password
     * @param \stdClass $user
     * @param string $secret
     * @return bool
     */
    private static function call($method, \stdClass $user, $secret) {
        self::$lastcode = self::CODE_BRIDGE_ERROR;

        if (empty($user->id) || empty($user->username) || $secret === '') {
            self::$lastcode = self::CODE_INVALID_USER;
            return false;
        }
        if (!self::is_supported()) {
            self::$lastcode = self::CODE_BRIDGE_MISSING;
            return false;
        }

        $class = self::SUPPORT_CLASS;
        try {
            if (!$class::is_enabled()) {
                self::$lastcode = self::CODE_BRIDGE_DISABLED;
                return false;
            }
            $result = $class::$method($user, $secret);
        } catch (\Throwable $e) {
            // Deliberately do not include $e->getMessage() / trace: arguments may carry secrets.
            self::$lastcode = self::CODE_BRIDGE_ERROR;
            return false;
        }

        if (!is_array($result) || !array_key_exists('success', $result)) {
            self::$lastcode = self::CODE_BRIDGE_ERROR;
            return false;
        }

        $code = isset($result['code']) && is_string($result['code']) ? $result['code'] : '';
        if ($result['success'] === true) {
            self::$lastcode = self::CODE_OK;
            return true;
        }

        self::$lastcode = in_array($code, self::TM_CODES, true) ? $code : self::CODE_BRIDGE_ERROR;
        return false;
    }

    /**
     * Whether a code is operational (not a plain wrong-password), i.e. safe and useful to show to the user.
     *
     * @param string|null $code
     * @return bool
     */
    public static function is_operational_error($code) {
        return $code !== null && !in_array($code, [self::CODE_OK, 'auth_fail', self::CODE_INVALID_USER], true);
    }
}
