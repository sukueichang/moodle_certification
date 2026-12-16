<?php
/**
 * Thin, exception-safe entry points called from existing plugin callbacks
 * (observer, lib.php). Everything here is a no-op unless links exist.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

use local_tm_certification\event\bridge_sync;

defined('MOODLE_INTERNAL') || die();

class hooks {

    /**
     * core\event\user_updated: username revert, password policy, profile push/revert.
     */
    public static function user_updated(int $userid): void {
        try {
            profile_sync::on_user_updated($userid);
        } catch (\Throwable $e) {
            debugging('local_tm_certification bridge user_updated: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * core\event\user_password_updated: core wrote a local password (editadvanced with an auth
     * switch, WS, manual/email auth). Integrated accounts are reset to not cached + tm_instructor.
     */
    public static function user_password_updated(int $userid): void {
        global $DB;
        try {
            if ($userid <= 1) {
                return;
            }
            $link = idlink::get_by_aicc($userid);
            if (!$link || $link->status !== idlink::STATUS_ACTIVE) {
                return;
            }
            $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], '*', IGNORE_MISSING);
            if ($user) {
                integrity::enforce($link, $user);
            }
        } catch (\Throwable $e) {
            debugging('local_tm_certification bridge user_password_updated: ' . get_class($e), DEBUG_DEVELOPER);
        }
    }

    /**
     * core\event\user_deleted on AICC: an integrated account that disappears is
     * revoked in the link table (never silently re-created).
     */
    public static function user_deleted(int $userid): void {
        global $DB;
        try {
            $link = idlink::get_by_aicc($userid);
            if ($link && $link->status !== idlink::STATUS_DELETED_PARENT) {
                idlink::set_status($link, idlink::STATUS_REVOKED, 'aicc account deleted');
                bridge_sync::log('link', 'info', ['detail' => 'aicc_user_deleted', 'parent_userid' => $link->parent_userid],
                    $userid);
            }
            $DB->delete_records(pending::TABLE, ['aicc_userid' => $userid, 'status' => pending::STATUS_PENDING]);
        } catch (\Throwable $e) {
            debugging('local_tm_certification bridge user_deleted: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * lib.php after_require_login: revalidate a signed-in integrated instructor
     * every SESSION_REVALIDATE_TTL. TM outage keeps the session (spec section 5).
     * Suspended/deleted parent => logout. Revoked => AICC instructor role removed
     * (other roles stay, no forced logout).
     */
    public static function after_require_login(): void {
        global $USER, $SESSION;
        if (!isloggedin() || isguestuser()
                || (defined('AJAX_SCRIPT') && AJAX_SCRIPT)
                || (defined('CLI_SCRIPT') && CLI_SCRIPT)
                || (defined('NO_MOODLE_COOKIES') && NO_MOODLE_COOKIES)) {
            return;
        }
        if (!empty($SESSION->tm_bridge_next) && (int)$SESSION->tm_bridge_next > time()) {
            return;
        }
        $SESSION->tm_bridge_next = time() + config::SESSION_REVALIDATE_TTL;
        try {
            if (!config::bridge_enabled() || !idlink::is_integrated($USER)) {
                return;
            }
            $user = \core_user::get_user((int)$USER->id);
            if (!$user) {
                return;
            }
            $state = service::revalidate_session($user);
            if ($state === 'blocked') {
                require_logout();
                sso::redirect_login_error('blocked');
            }
        } catch (\moodle_exception $e) {
            throw $e;
        } catch (\Throwable $e) {
            debugging('local_tm_certification bridge revalidate: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
