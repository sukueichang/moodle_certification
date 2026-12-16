<?php
/**
 * Instructor entitlement on TM Online Training (authority = SYSTEM-context `roles_instruct`).
 *
 * KNOWN ROLE ASYMMETRY (STAGE2_RECONCILE_ROUND2): TM users 170 / 237 / 297 exist on TM and map to the same
 * people as AICC system instructors, but hold NO system-context roles_instruct role on TM. They therefore
 * evaluate as entitled=false here (users 170/297 also use auth=ldap). The bridge never grants or implies an
 * AICC instructor role from identity alone; an Owner decision (grant on TM, or exclude) is required first.
 * Course-level instructor roles are intentionally ignored.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\bridge;

use local_tm_certification\permissions_manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../permissions_manager.php');

class entitlement {

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_DELETED = 'deleted';
    public const STATUS_NOT_FOUND = 'not_found';

    /**
     * Authentication plugins that have no usable username+password verification on TM
     * (single sign-on / external identity). They answer `auth_unsupported_password`;
     * such instructors can still use the SSO ticket flow.
     */
    public const PASSWORDLESS_AUTH = ['saml2', 'shibboleth', 'cas', 'oauth2', 'mnet', 'lti', 'nologin', 'none', 'webservice'];

    /**
     * Resolve a TM user by `parent_userid` or `username` in the payload.
     *
     * @param array $data
     * @return \stdClass|null (deleted / suspended users ARE returned so callers can classify)
     */
    public static function find_user(array $data): ?\stdClass {
        global $DB, $CFG;
        $params = ['mnethostid' => $CFG->mnet_localhost_id];
        if (isset($data['parent_userid']) && (int)$data['parent_userid'] > 0) {
            $params['id'] = (int)$data['parent_userid'];
        } else if (isset($data['username']) && is_string($data['username']) && trim($data['username']) !== '') {
            $params['username'] = \core_text::strtolower(trim($data['username']));
        } else {
            throw new bridge_exception(bridge_exception::VALIDATION, 'user_ref');
        }
        $user = $DB->get_record('user', $params);
        if (!$user || (int)$user->id === (int)$CFG->siteguest || (int)$user->id < 2) {
            return null;
        }
        return $user;
    }

    public static function user_status(?\stdClass $user): string {
        if (!$user) {
            return self::STATUS_NOT_FOUND;
        }
        if (!empty($user->deleted)) {
            return self::STATUS_DELETED;
        }
        if (!empty($user->suspended)) {
            return self::STATUS_SUSPENDED;
        }
        return self::STATUS_ACTIVE;
    }

    /** SYSTEM-context roles_instruct assignment (fails closed when no role is configured). */
    public static function has_system_instructor_role(int $userid): bool {
        $configured = permissions_manager::get_configured_roleids(permissions_manager::CFG_ROLES_INSTRUCT);
        if (empty($configured)) {
            return false;
        }
        $roles = permissions_manager::get_user_system_roleids($userid);
        return !empty(array_intersect($configured, $roles));
    }

    /** Active, confirmed account that holds the system instructor role. */
    public static function is_entitled(?\stdClass $user): bool {
        if (!$user || self::user_status($user) !== self::STATUS_ACTIVE || empty($user->confirmed)) {
            return false;
        }
        return self::has_system_instructor_role((int)$user->id);
    }

    /** Active link whose current TM username differs from username_at_link (rename not yet restored). */
    public static function username_drifted(\stdClass $user): bool {
        $link = idlink::get_by_parent((int)$user->id);
        if (!$link || $link->status !== idlink::STATUS_ACTIVE) {
            return false;
        }
        $orig = (string)$link->username_at_link;
        return $orig !== '' && $orig !== '-' && (string)$user->username !== $orig;
    }

    /**
     * D18: cross-site identity is the user id pair; a temporarily changed username must never select or
     * authenticate an identity. Auth plugins resolve the account by its CURRENT username (LDAP: directory entry;
     * manual: mdl_user row), so while a linked username is drifted, password and link operations are refused
     * until the reconcile restores it.
     *
     * @param array $data request payload (a lookup by `username` is also checked against other links)
     * @throws bridge_exception uncertain/username_drift (temporary)
     */
    public static function assert_identity_stable(\stdClass $user, array $data): void {
        global $DB;
        if (self::username_drifted($user)) {
            throw new bridge_exception(bridge_exception::UNCERTAIN, 'username_drift');
        }
        $byid = isset($data['parent_userid']) && (int)$data['parent_userid'] > 0;
        if (!$byid && isset($data['username']) && is_string($data['username'])) {
            $other = $DB->record_exists_select(idlink::TABLE,
                'status = :st AND username_at_link = :u AND parent_userid <> :p',
                ['st' => idlink::STATUS_ACTIVE, 'u' => \core_text::strtolower(trim($data['username'])),
                    'p' => (int)$user->id]);
            if ($other) {
                throw new bridge_exception(bridge_exception::UNCERTAIN, 'username_drift');
            }
        }
    }

    /** Whether username+password verification can be delegated for this user's auth plugin. */
    public static function auth_supports_password(\stdClass $user): bool {
        return !in_array((string)$user->auth, self::PASSWORDLESS_AUTH, true);
    }

    /**
     * Whether the bridge may change this account's password (D16).
     * LDAP is always refused: company rule is that LDAP users do not change their own passwords.
     * LDAP plugin password settings are not inspected.
     */
    public static function password_change_allowed(\stdClass $user): bool {
        return self::password_change_reason($user) === '';
    }

    /**
     * Empty string when a password change can be attempted; otherwise a stable reason code.
     */
    public static function password_change_reason(\stdClass $user): string {
        if ((string)$user->auth === 'ldap') {
            return password_service::DETAIL_LDAP_CONTACT_MIS;
        }
        if (!self::auth_supports_password($user)) {
            return password_service::DETAIL_PASSWORDLESS;
        }
        if (!is_enabled_auth((string)$user->auth)) {
            return password_service::DETAIL_AUTH_DISABLED;
        }
        return '';
    }

    /**
     * Payload for the `entitlement` endpoint. Contains no secrets.
     */
    public static function describe(?\stdClass $user): array {
        if (!$user) {
            return [
                'status' => self::STATUS_NOT_FOUND,
                'entitled' => false,
                'has_system_instructor_role' => false,
                'role_scope' => 'system',
            ];
        }
        $status = self::user_status($user);
        $hasrole = $status === self::STATUS_DELETED ? false : self::has_system_instructor_role((int)$user->id);
        $link = idlink::get_by_parent((int)$user->id);
        return [
            'parent_userid' => (int)$user->id,
            'username' => (string)$user->username,
            'status' => $status,
            'auth' => (string)$user->auth,
            'password_supported' => self::auth_supports_password($user),
            'password_change_allowed' => self::password_change_allowed($user),
            'password_change_reason' => self::password_change_reason($user),
            'entitled' => self::is_entitled($user),
            'has_system_instructor_role' => $hasrole,
            'role_scope' => 'system',
            'link_status' => $link ? $link->status : null,
            'aicc_userid' => $link ? (int)$link->aicc_userid : null,
        ];
    }
}
