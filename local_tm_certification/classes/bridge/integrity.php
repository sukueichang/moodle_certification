<?php
/**
 * Post-write integrity enforcement for integrated instructors (PASSWORD_USERNAME_CONTROL
 * sections 3, 4, 6; Workstream D evidence U4b/U5a/U5c).
 *
 * Moodle 3.10 offers NO pre-write hook for admin/tool/uploaduser or editadvanced
 * username/password writes, so these checks are reactive:
 *  - observers (user_updated, user_password_updated) call {@see enforce()} for one user,
 *  - any admin/tool/uploaduser request (web or CLI) runs {@see scan()} at shutdown
 *    (lib.php after_config), i.e. in the same request as the CSV write,
 *  - the 1-minute task (bridge_integrity) and the 5-minute bridge_sync call {@see scan()}.
 *    These catch a CSV rename-only row (fires zero events, U4b) written by any other path.
 *
 * Rules per link (status active/revoked):
 *  1. username != username_at_link            -> revert with a raw DB write (no recursion)
 *     If username_at_link is held by another non-deleted account, do not overwrite that account:
 *     keep the drifted name, log conflict once, and list the user id on the bridge settings page.
 *  2. active + auth_tm_instructor + local hash -> force AUTH_PASSWORD_NOT_CACHED, alert
 *  3. active + plugin installed + auth moved away from tm_instructor
 *       - pending legit conversion (nologin / FLAG_AUTH_DRIFT) -> convert silently
 *       - otherwise (e.g. CSV `auth` column, uploaduser defaults, editadvanced/WS auth change)
 *         -> auth restored to tm_instructor + password AUTH_PASSWORD_NOT_CACHED, alert.
 *         Leaving the integration is an Admin bridge action (revoke/unlink), never an auth edit.
 *  4. active + auth_tm_instructor              -> drop core user_password_history rows (core writes
 *         a hash there after a successful forgot-password reset when passwordreuselimit > 0).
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
    public const ALERT_USERNAME_CONFLICT = 'username_conflict';

    public const CFG_USERNAME_ALERTS = 'bridge_username_alerts';

    /** Minimum seconds between two admin messages of the same type. */
    public const ALERT_THROTTLE = 3600;

    /**
     * Enforce integrity for one linked user.
     *
     * @return string[] alert types raised
     */
    public static function enforce(\stdClass $link, \stdClass $user, bool $purgehistory = true): array {
        global $DB;
        $raised = [];
        if (!in_array($link->status, [idlink::STATUS_ACTIVE, idlink::STATUS_REVOKED], true) || !empty($user->deleted)) {
            return $raised;
        }

        // 1. Username is immutable for integrated accounts (also covers rename-only CSV).
        $expected = (string)$link->username_at_link;
        if ($expected !== '' && (string)$user->username !== $expected) {
            $outcome = self::revert_username($link, $user);
            if ($outcome === 'ok') {
                $raised[] = self::ALERT_USERNAME;
            } else {
                $raised[] = self::ALERT_USERNAME_CONFLICT;
            }
        } else if ($expected !== '' && (string)$user->username === $expected) {
            self::clear_username_alert((int)$user->id);
        }

        // 2./3. Credential policy only applies to active links.
        if ($link->status !== idlink::STATUS_ACTIVE) {
            return $raised;
        }
        $authname = config::AUTH_NAME;
        if ((string)$user->auth === $authname) {
            if ((string)$user->password !== AUTH_PASSWORD_NOT_CACHED) {
                $DB->set_field('user', 'password', AUTH_PASSWORD_NOT_CACHED, ['id' => $user->id]);
                $user->password = AUTH_PASSWORD_NOT_CACHED;
                bridge_sync::log('password_reset_blocked', 'fail', ['parent_userid' => $link->parent_userid,
                    'detail' => 'local hash written outside bridge; forced to not cached'], (int)$user->id);
                $raised[] = self::ALERT_PASSWORD;
            }
            if ($purgehistory) {
                self::purge_password_history((int)$user->id);
            }
        } else if (config::auth_plugin_installed()) {
            $pending = (string)$user->auth === 'nologin' || idlink::has_flag($link, idlink::FLAG_AUTH_DRIFT);
            $oldauth = (string)$user->auth;
            link_manager::ensure_credentials_policy($link, $user);
            $user->auth = $authname;
            $user->password = AUTH_PASSWORD_NOT_CACHED;
            if ($purgehistory) {
                self::purge_password_history((int)$user->id);
            }
            if (!$pending) {
                bridge_sync::log('auth_conflict', 'conflict', ['parent_userid' => $link->parent_userid,
                    'detail' => 'auth=' . substr($oldauth, 0, 20) . ' reverted to ' . $authname], (int)$user->id);
                $raised[] = self::ALERT_AUTH;
            }
        }
        return $raised;
    }

    /**
     * Core login/lib.php and login/change_password.php call user_add_password_history() after a
     * successful auth->user_update_password(); for integrated users that hash must not stay on AICC.
     */
    public static function purge_password_history(int $userid): void {
        global $DB;
        if ($userid <= 1) {
            return;
        }
        try {
            $DB->delete_records('user_password_history', ['userid' => $userid]);
        } catch (\Throwable $e) {
            debugging('local_tm_certification bridge password history purge: ' . get_class($e), DEBUG_DEVELOPER);
        }
    }

    /**
     * Shutdown hook for admin/tool/uploaduser (web + CLI): reconcile in the same request as
     * the CSV write instead of waiting for cron. Never throws.
     */
    public static function scan_at_shutdown(): void {
        try {
            if (during_initial_install() || !empty($GLOBALS['CFG']->upgraderunning)) {
                return;
            }
            self::scan();
        } catch (\Throwable $e) {
            debugging('local_tm_certification bridge shutdown scan: ' . get_class($e), DEBUG_DEVELOPER);
        }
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
        $counts = [self::ALERT_USERNAME => 0, self::ALERT_PASSWORD => 0, self::ALERT_AUTH => 0,
            self::ALERT_USERNAME_CONFLICT => 0];
        foreach ($rows as $row) {
            $link = $DB->get_record(idlink::TABLE, ['id' => $row->linkid], '*', IGNORE_MISSING);
            if (!$link) {
                continue;
            }
            unset($row->linkid);
            $stats['scanned']++;
            try {
                foreach (self::enforce($link, $row, false) as $type) {
                    $counts[$type]++;
                }
            } catch (\Throwable $e) {
                debugging('local_tm_certification bridge integrity: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        try {
            $DB->delete_records_select('user_password_history',
                'userid IN (SELECT l.aicc_userid
                              FROM {' . idlink::TABLE . '} l
                              JOIN {user} u ON u.id = l.aicc_userid
                             WHERE l.status = :st AND u.auth = :au)',
                ['st' => idlink::STATUS_ACTIVE, 'au' => config::AUTH_NAME]);
        } catch (\Throwable $e) {
            debugging('local_tm_certification bridge password history purge: ' . get_class($e), DEBUG_DEVELOPER);
        }
        $stats['username'] = $counts[self::ALERT_USERNAME];
        $stats['password'] = $counts[self::ALERT_PASSWORD];
        $stats['auth'] = $counts[self::ALERT_AUTH];
        $stats['username_conflict'] = $counts[self::ALERT_USERNAME_CONFLICT];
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

    /**
     * Restore username_at_link. Never overwrites another account.
     *
     * @return string ok|conflict|failed
     */
    public static function revert_username(\stdClass $link, \stdClass $user): string {
        global $DB, $CFG;

        $expected = (string)$link->username_at_link;
        $mnethostid = isset($user->mnethostid) ? (int)$user->mnethostid : (int)$CFG->mnet_localhost_id;
        try {
            $taken = $DB->record_exists_select('user',
                'username = :u AND mnethostid = :m AND id <> :id AND deleted = 0',
                ['u' => $expected, 'm' => $mnethostid, 'id' => (int)$user->id]);
        } catch (\Throwable $e) {
            self::record_username_alert((int)$user->id, 'failed', 'dml');
            bridge_sync::log('username_revert', 'fail', [
                'parent_userid' => $link->parent_userid, 'detail' => 'dml',
            ], (int)$user->id);
            return 'failed';
        }
        if ($taken) {
            self::record_username_alert((int)$user->id, 'conflict', 'username_in_use');
            return 'conflict';
        }
        try {
            $DB->set_field('user', 'username', $expected, ['id' => $user->id]);
            $user->username = $expected;
            self::clear_username_alert((int)$user->id);
            bridge_sync::log('username_revert', 'ok', ['parent_userid' => $link->parent_userid], (int)$user->id);
            return 'ok';
        } catch (\Throwable $e) {
            self::record_username_alert((int)$user->id, 'failed', 'revert_failed');
            bridge_sync::log('username_revert', 'fail', [
                'parent_userid' => $link->parent_userid, 'detail' => 'revert_failed',
            ], (int)$user->id);
            return 'failed';
        }
    }

    /**
     * Username restore problems, keyed by AICC user id. Ids and outcomes only.
     *
     * @return array<int,array{outcome:string,reason:string,time:int}>
     */
    public static function username_alerts(): array {
        $raw = get_config(config::COMPONENT, self::CFG_USERNAME_ALERTS);
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($data)) {
            return [];
        }
        $out = [];
        foreach ($data as $userid => $row) {
            if ((int)$userid > 0 && is_array($row) && isset($row['outcome'])) {
                $out[(int)$userid] = [
                    'outcome' => (string)$row['outcome'],
                    'reason' => (string)($row['reason'] ?? ''),
                    'time' => (int)($row['time'] ?? 0),
                ];
            }
        }
        return $out;
    }

    public static function clear_username_alert(int $userid): void {
        $alerts = self::username_alerts();
        if (isset($alerts[$userid])) {
            unset($alerts[$userid]);
            set_config(self::CFG_USERNAME_ALERTS, $alerts ? json_encode($alerts) : '', config::COMPONENT);
        }
    }

    /**
     * Record a conflict/failure once until the state changes, so a stuck conflict is
     * trackable without one log row per cron minute.
     */
    private static function record_username_alert(int $userid, string $outcome, string $reason): void {
        $alerts = self::username_alerts();
        $isnew = !isset($alerts[$userid]) || $alerts[$userid]['outcome'] !== $outcome
            || $alerts[$userid]['reason'] !== $reason;
        $alerts[$userid] = ['outcome' => $outcome, 'reason' => $reason, 'time' => time()];
        set_config(self::CFG_USERNAME_ALERTS, json_encode($alerts), config::COMPONENT);
        if ($isnew) {
            bridge_sync::log('username_revert', $outcome === 'conflict' ? 'conflict' : 'fail', [
                'detail' => $reason,
            ], $userid);
        }
    }
}
