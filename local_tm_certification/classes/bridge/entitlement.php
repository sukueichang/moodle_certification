<?php
/**
 * Instructor entitlement from TM Online Training (authority: system instructor role).
 *
 * D8: revoking the instructor role removes ONLY the AICC instructor role(s);
 * other legitimate roles (e.g. examinee) stay and the user is NOT force-logged-out.
 * Suspended / deleted parent accounts block integrated login and sessions.
 * Natural expiry is not handled here (existing instlvl / instrcert rules).
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

use local_tm_certification\event\bridge_sync;

defined('MOODLE_INTERNAL') || die();

class entitlement {

    public const ACTIVE = 'active';
    public const REVOKED = 'revoked';
    public const SUSPENDED = 'suspended';
    public const DELETED = 'deleted';

    /**
     * Interpret an `entitlement` response (TM wire protocol v1).
     * Keys: status (active|suspended|deleted|not_found), entitled (bool, system-context
     * roles_instruct + active + confirmed), username?, auth?, password_supported?,
     * password_change_allowed?, password_change_reason?.
     *
     * @return array{status:string,username:string,auth:string,password_change_allowed:?bool,password_change_reason:string}
     */
    public static function interpret(array $data): array {
        $s = (string)($data['status'] ?? '');
        if ($s === 'not_found' || $s === 'deleted') {
            $status = self::DELETED;
        } else if ($s === 'suspended') {
            $status = self::SUSPENDED;
        } else if (empty($data['entitled'])) {
            $status = self::REVOKED;
        } else {
            $status = self::ACTIVE;
        }
        $changeallowed = null;
        if (array_key_exists('password_change_allowed', $data)) {
            $changeallowed = !empty($data['password_change_allowed']);
        }
        return [
            'status' => $status,
            'username' => \core_text::strtolower(trim((string)($data['username'] ?? ''))),
            'auth' => substr((string)($data['auth'] ?? ''), 0, 20),
            'password_change_allowed' => $changeallowed,
            'password_change_reason' => substr((string)($data['password_change_reason'] ?? ''), 0, 40),
        ];
    }

    /**
     * Ask the peer about a parent user (no local state change).
     *
     * @return array{ok:bool,code:string,status:string,username:string,auth:string,transport:bool,password_change_allowed:?bool,password_change_reason:string}
     */
    public static function fetch(int $parentuserid, int $timeout = 8): array {
        $r = client::call('entitlement', ['parent_userid' => $parentuserid], ['timeout' => $timeout]);
        if (!$r['ok']) {
            return ['ok' => false, 'code' => $r['code'], 'status' => '', 'username' => '', 'auth' => '',
                'transport' => $r['transport'], 'password_change_allowed' => null, 'password_change_reason' => ''];
        }
        $i = self::interpret($r['data']);
        return ['ok' => true, 'code' => 'ok', 'status' => $i['status'], 'username' => $i['username'],
            'auth' => $i['auth'], 'transport' => false,
            'password_change_allowed' => $i['password_change_allowed'],
            'password_change_reason' => $i['password_change_reason']];
    }

    /**
     * Entitlement decision for an AICC user with an identity link.
     *
     * @param bool $live force a peer call
     * @param bool $sensitive write / sensitive operation: stale cache not acceptable
     * @return array{allowed:bool,status:string,source:string,code:string}
     */
    public static function check(\stdClass $link, bool $live = false, bool $sensitive = false): array {
        $age = time() - (int)$link->ent_checked;
        $fresh = (int)$link->ent_checked > 0 && $age <= config::ENT_TTL;
        if (!$live && !$sensitive && $fresh && $link->ent_status !== null) {
            return self::decision($link, (string)$link->ent_status, 'cache', 'ok');
        }
        if (!config::is_configured()) {
            return ['allowed' => false, 'status' => 'unknown', 'source' => 'none', 'code' => client::CODE_NOT_CONFIGURED];
        }
        $f = self::fetch((int)$link->parent_userid, $live ? 8 : 4);
        if ($f['ok']) {
            $link = self::persist($link, $f);
            return self::decision($link, $f['status'], 'live', 'ok');
        }
        if ($f['transport'] && !$sensitive && (string)$link->ent_status === self::ACTIVE && (int)$link->ent_checked > 0
                && $link->status === idlink::STATUS_ACTIVE) {
            // TM down: an already-authorised session may continue until the next revalidation.
            return ['allowed' => true, 'status' => self::ACTIVE, 'source' => 'stale', 'code' => $f['code']];
        }
        return ['allowed' => false, 'status' => (string)($link->ent_status ?? 'unknown'), 'source' => 'none',
            'code' => $f['code']];
    }

    /**
     * Store a fetched status on the link and apply D8 side effects on transitions.
     */
    public static function persist(\stdClass $link, array $fetched): \stdClass {
        $previous = (string)($link->ent_status ?? '');
        $fields = [
            'ent_status' => $fetched['status'],
            'ent_checked' => time(),
            'parent_auth' => $fetched['auth'] !== '' ? $fetched['auth'] : $link->parent_auth,
        ];
        $link = idlink::update($link, $fields);
        if ($previous !== $fetched['status']) {
            self::apply($link, $fetched['status'], $previous);
        }
        return $link;
    }

    /**
     * Side effects of an entitlement transition (D8).
     */
    public static function apply(\stdClass $link, string $status, string $previous = ''): void {
        $userid = (int)$link->aicc_userid;
        $parent = (int)$link->parent_userid;
        if ($userid <= 1) {
            return;
        }
        switch ($status) {
            case self::ACTIVE:
                // Restore only after a peer-side revoke (an Admin reject stays rejected).
                if ($link->status === idlink::STATUS_REVOKED && $previous === self::REVOKED) {
                    idlink::set_status($link, idlink::STATUS_ACTIVE, 'instructor role restored by peer');
                    self::grant_instructor_role($userid);
                    bridge_sync::log('entitlement', 'ok', ['detail' => 'restored', 'parent_userid' => $parent], $userid);
                }
                break;
            case self::REVOKED:
                if ($link->status === idlink::STATUS_ACTIVE) {
                    idlink::set_status($link, idlink::STATUS_REVOKED, 'instructor role revoked at peer');
                }
                self::revoke_instructor_roles($userid);
                bridge_sync::log('entitlement', 'ok', ['detail' => 'revoked', 'parent_userid' => $parent], $userid);
                break;
            case self::SUSPENDED:
                if ($previous !== self::SUSPENDED) {
                    \core\session\manager::kill_user_sessions($userid);
                    bridge_sync::log('entitlement', 'ok', ['detail' => 'suspended', 'parent_userid' => $parent], $userid);
                }
                break;
            case self::DELETED:
                if ($link->status !== idlink::STATUS_DELETED_PARENT) {
                    idlink::set_status($link, idlink::STATUS_DELETED_PARENT, 'parent account deleted');
                    \core\session\manager::kill_user_sessions($userid);
                    bridge_sync::log('entitlement', 'ok', ['detail' => 'deleted', 'parent_userid' => $parent], $userid);
                }
                break;
        }
    }

    /**
     * Give the configured instructor role at system level (idempotent).
     * No hard-coded shortname: role comes from plugin settings.
     */
    public static function grant_instructor_role(int $userid): bool {
        require_once(__DIR__ . '/../permissions_manager.php');
        require_once(__DIR__ . '/../course_access_helper.php');
        $roleid = config::instructor_roleid();
        if ($roleid <= 0 || $userid <= 1) {
            return false;
        }
        $ctx = \context_system::instance();
        $configured = \local_tm_certification\permissions_manager::get_configured_roleids(
            \local_tm_certification\permissions_manager::CFG_ROLES_INSTRUCT
        );
        $has = false;
        foreach ($configured as $rid) {
            if (user_has_role_assignment($userid, (int)$rid, $ctx->id)) {
                $has = true;
                break;
            }
        }
        if (!$has) {
            role_assign($roleid, $userid, $ctx->id);
        }
        \local_tm_certification\course_access_helper::sync_instructor_access($userid);
        return true;
    }

    /**
     * Remove ONLY the configured instructor role(s) at system level.
     */
    public static function revoke_instructor_roles(int $userid): void {
        require_once(__DIR__ . '/../permissions_manager.php');
        require_once(__DIR__ . '/../course_access_helper.php');
        $ctx = \context_system::instance();
        $configured = \local_tm_certification\permissions_manager::get_configured_roleids(
            \local_tm_certification\permissions_manager::CFG_ROLES_INSTRUCT
        );
        foreach ($configured as $rid) {
            if (user_has_role_assignment($userid, (int)$rid, $ctx->id)) {
                role_unassign((int)$rid, $userid, $ctx->id);
            }
        }
        \local_tm_certification\course_access_helper::sync_instructor_access($userid);
    }

    private static function decision(\stdClass $link, string $status, string $source, string $code): array {
        $allowed = $status === self::ACTIVE && $link->status === idlink::STATUS_ACTIVE;
        return ['allowed' => $allowed, 'status' => $status, 'source' => $source, 'code' => $code];
    }
}
