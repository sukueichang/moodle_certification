<?php
/**
 * Post-write integrity enforcement for integrated instructors (PASSWORD_USERNAME_CONTROL
 * sections 3, 4, 6; Workstream D evidence U4b/U5a/U5c).
 *
 * Moodle 3.10 offers NO pre-write hook for admin/tool/uploaduser or editadvanced
 * username/password writes, so these checks are reactive:
 *  - observer (user_updated) calls {@see enforce()} for one user,
 *  - the 5-minute task calls {@see scan()} for every link. The scan is the only
 *    thing that catches a CSV rename-only row (fires zero events, U4b).
 *
 * Rules per link (status active/revoked):
 *  1. username != username_at_link            -> revert with a raw DB write (no recursion)
 *  2. active + auth_tm_instructor + local hash -> force AUTH_PASSWORD_NOT_CACHED, alert
 *  3. active + plugin installed + auth moved away from tm_instructor
 *       - pending legit conversion (nologin / FLAG_AUTH_DRIFT) -> convert
 *       - otherwise (e.g. CSV `auth` column, uploaduser defaults) -> link becomes `conflict`,
 *         local password is neutralised, alert. Admin must re-approve the link.
 * Passwords are never restored, never queued.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

use local_tm_certification\event\bridge_sync;

defined('MOODLE_INTERNAL') || die();

class integrity {

    public const ALERT_USERNAME = 'username_revert';
    public const ALERT_PASSWORD = 'password_forced';
    public const ALERT_AUTH = 'auth_conflict';

    /** Minimum seconds between two admin messages of the same type. */
    public const ALERT_THROTTLE = 3600;

    /**
     * Enforce integrity for one linked user.
     *
     * @return string[] alert types raised
     */
    public static function enforce(\stdClass $link, \stdClass $user): array {
        global $DB;
        $raised = [];
        if (!in_array($link->status, [idlink::STATUS_ACTIVE, idlink::STATUS_REVOKED], true) || !empty($user->deleted)) {
            return $raised;
        }

        // 1. Username is immutable for integrated accounts (also covers rename-only CSV).
        $expected = (string)$link->username_at_link;
        if ($expected !== '' && (string)$user->username !== $expected) {
            try {
                $DB->set_field('user', 'username', $expected, ['id' => $user->id]);
                $user->username = $expected;
                bridge_sync::log('username_revert', 'ok', ['parent_userid' => $link->parent_userid], (int)$user->id);
            } catch (\Throwable $e) {
                bridge_sync::log('username_revert', 'fail', [
                    'parent_userid' => $link->parent_userid, 'detail' => 'revert_failed',
                ], (int)$user->id);
            }
            $raised[] = self::ALERT_USERNAME;
        }

        // 2./3. Credential policy only applies to active links.
        if ($link->status !== idlink::STATUS_ACTIVE) {
            return $raised;
        }
        $authname = config::AUTH_NAME;
        if ((string)$user->auth === $authname) {
            if ((string)$user->password !== AUTH_PASSWORD_NOT_CACHED) {
                $DB->set_field('user', 'password', AUTH_PASSWORD_NOT_CACHED, ['id' => $user->id]);
                bridge_sync::log('password_reset_blocked', 'fail', ['parent_userid' => $link->parent_userid,
                    'detail' => 'local hash written outside bridge; forced to not cached'], (int)$user->id);
                $raised[] = self::ALERT_PASSWORD;
            }
        } else if (config::auth_plugin_installed()) {
            $pending = (string)$user->auth === 'nologin' || idlink::has_flag($link, idlink::FLAG_AUTH_DRIFT);
            if ($pending) {
                link_manager::ensure_credentials_policy($link, $user);
            } else {
                $DB->set_field('user', 'password', AUTH_PASSWORD_NOT_CACHED, ['id' => $user->id]);
                idlink::add_flag($link, idlink::FLAG_AUTH_DRIFT);
                idlink::set_status($link, idlink::STATUS_CONFLICT, 'auth changed away from ' . $authname . ' outside the bridge');
                bridge_sync::log('auth_conflict', 'conflict', ['parent_userid' => $link->parent_userid,
                    'detail' => 'auth=' . substr((string)$user->auth, 0, 20)], (int)$user->id);
                $raised[] = self::ALERT_AUTH;
            }
        }
        return $raised;
    }

    /**
     * Scan every active/revoked link (task + CLI + Admin button).
     *
     * @return array{scanned:int,username:int,password:int,auth:int}
     */
    public static function scan(): array {
        global $DB;
        $stats = ['scanned' => 0, 'username' => 0, 'password' => 0, 'auth' => 0];
        $sql = 'SELECT l.id AS linkid, u.*
                  FROM {' . idlink::TABLE . '} l
                  JOIN {user} u ON u.id = l.aicc_userid
                 WHERE l.status IN (:s1, :s2) AND l.aicc_userid > 1 AND u.deleted = 0
              ORDER BY l.id';
        $rows = $DB->get_records_sql($sql, ['s1' => idlink::STATUS_ACTIVE, 's2' => idlink::STATUS_REVOKED]);
        $counts = [self::ALERT_USERNAME => 0, self::ALERT_PASSWORD => 0, self::ALERT_AUTH => 0];
        foreach ($rows as $row) {
            $link = $DB->get_record(idlink::TABLE, ['id' => $row->linkid], '*', IGNORE_MISSING);
            if (!$link) {
                continue;
            }
            unset($row->linkid);
            $stats['scanned']++;
            try {
                foreach (self::enforce($link, $row) as $type) {
                    $counts[$type]++;
                }
            } catch (\Throwable $e) {
                debugging('local_tm_certification bridge integrity: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        $stats['username'] = $counts[self::ALERT_USERNAME];
        $stats['password'] = $counts[self::ALERT_PASSWORD];
        $stats['auth'] = $counts[self::ALERT_AUTH];
        foreach ($counts as $type => $n) {
            if ($n > 0) {
                self::alert($type, $n);
            }
        }
        return $stats;
    }

    /**
     * Notify site admins (throttled per type). Never includes credentials or names.
     */
    public static function alert(string $type, int $count): void {
        $key = 'bridge_alert_last_' . $type;
        $last = (int)get_config(config::COMPONENT, $key);
        if ((time() - $last) < self::ALERT_THROTTLE) {
            return;
        }
        set_config($key, time(), config::COMPONENT);
        try {
            $subject = get_string('bridge_alert_subject', 'local_tm_certification');
            $body = get_string('bridge_alert_body_' . $type, 'local_tm_certification', $count);
            foreach (get_admins() as $admin) {
                $m = new \core\message\message();
                $m->component = config::COMPONENT;
                $m->name = 'bridge_alert';
                $m->userfrom = \core_user::get_noreply_user();
                $m->userto = $admin;
                $m->subject = $subject;
                $m->fullmessage = $body;
                $m->fullmessageformat = FORMAT_PLAIN;
                $m->fullmessagehtml = '<p>' . s($body) . '</p>';
                $m->smallmessage = $subject;
                $m->notification = 1;
                message_send($m);
            }
        } catch (\Throwable $e) {
            debugging('local_tm_certification bridge alert: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Veto helper for auth_tm_instructor::user_update($olduser, $newuser) (runs
     * BEFORE the write in user/editadvanced.php:214 and user/edit.php:224 when the
     * submitted auth is tm_instructor). False = refuse the save.
     * Limits: CSV and WS never call user_update(); a form that also switches the
     * auth method bypasses it - the scan/observer cover those.
     */
    public static function user_update_allowed(\stdClass $olduser, \stdClass $newuser): bool {
        $id = (int)($olduser->id ?? 0);
        if ($id <= 1) {
            return true;
        }
        $link = idlink::get_by_aicc($id);
        if (!$link || !in_array($link->status, [idlink::STATUS_ACTIVE, idlink::STATUS_REVOKED], true)) {
            return true;
        }
        $oldname = (string)($olduser->username ?? '');
        if (isset($newuser->username) && (string)$newuser->username !== $oldname) {
            return false;
        }
        return true;
    }
}
