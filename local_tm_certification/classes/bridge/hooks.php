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
     * D16: native /login/forgot_password.php request form goes to the AICC forgot page
     * so LDAP instructors see the standing "contact company MIS" note and no reset mail
     * is sent. Token completion stays on the native page. Do not write
     * $CFG->forgottenpasswordurl (Moodle 3.10 would drop the token).
     */
    public static function maybe_redirect_core_forgot_request(): void {
        global $SCRIPT, $SESSION;
        if ((defined('CLI_SCRIPT') && CLI_SCRIPT)
                || (defined('AJAX_SCRIPT') && AJAX_SCRIPT)
                || (defined('WS_SERVER') && WS_SERVER)) {
            return;
        }
        $path = str_replace('\\', '/', (string)$SCRIPT);
        if ($path === '' && isset($_SERVER['SCRIPT_FILENAME'])) {
            $path = str_replace('\\', '/', (string)$_SERVER['SCRIPT_FILENAME']);
        }
        if (substr($path, -strlen('/login/forgot_password.php')) !== '/login/forgot_password.php') {
            return;
        }
        if (!empty($_GET['token']) || !empty($_POST['token']) || !empty($SESSION->password_reset_token)) {
            return;
        }
        require_once(__DIR__ . '/../login_page_manager.php');
        $dest = \local_tm_certification\login_page_manager::forgot_url();
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method !== 'POST') {
            redirect($dest);
        }
        $username = isset($_POST['username']) ? trim((string)$_POST['username']) : '';
        $email = isset($_POST['email']) ? trim((string)$_POST['email']) : '';
        try {
            if (!service::reset_allowed_for($username, $email)) {
                redirect($dest);
            }
        } catch (\Throwable $e) {
            redirect($dest);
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
