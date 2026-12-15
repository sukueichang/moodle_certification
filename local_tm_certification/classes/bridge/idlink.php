<?php
/**
 * Identity link repository: TM Online Training parent user <-> AICC user.
 *
 * Permanent key is the user id pair only. Username/email/name are never used
 * as a permanent key. Integrated usernames must not change (username_at_link).
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

defined('MOODLE_INTERNAL') || die();

class idlink {

    public const TABLE = 'local_tm_cert_idlink';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_REVOKED = 'revoked';
    public const STATUS_DELETED_PARENT = 'deleted_parent';
    public const STATUS_CONFLICT = 'conflict';
    public const STATUS_PENDING_ADMIN = 'pending_admin';

    public const SOURCE_MIG_MAP = 'mig_map';
    public const SOURCE_SSO = 'sso';
    public const SOURCE_ADMIN = 'admin';
    public const SOURCE_PASSWORD = 'password';

    /** Seeded from mig_map, not yet verified against the peer. */
    public const FLAG_MIG_SEEDED = 1;
    /** Peer confirmed username + identity. */
    public const FLAG_PEER_VERIFIED = 2;
    /** AICC has the system instructor role but the peer does not (e.g. 170/237/297). Needs Admin decision. */
    public const FLAG_ROLE_ASYMMETRIC = 4;
    /** User row is not on auth_tm_instructor although the plugin is installed. */
    public const FLAG_AUTH_DRIFT = 8;
    /** Email from the peer was not applied locally (uniqueness / validation). */
    public const FLAG_EMAIL_CONFLICT = 16;
    /** Created by the bridge (not a pre-existing AICC account). */
    public const FLAG_CREATED_BY_BRIDGE = 32;
    /** link/register has not (yet) succeeded at the peer: retried at login and by the 5-minute task. */
    public const FLAG_UNREGISTERED = 64;

    /**
     * @return string[]
     */
    public static function statuses(): array {
        return [
            self::STATUS_ACTIVE, self::STATUS_REVOKED, self::STATUS_DELETED_PARENT,
            self::STATUS_CONFLICT, self::STATUS_PENDING_ADMIN,
        ];
    }

    /**
     * @return \stdClass|null
     */
    public static function get_by_aicc(int $aiccuserid) {
        global $DB;
        if ($aiccuserid <= 0) {
            return null;
        }
        $rows = $DB->get_records(self::TABLE, ['aicc_userid' => $aiccuserid], 'id ASC', '*', 0, 5);
        // Prefer a live link over conflict rows that merely point at the same candidate.
        $fallback = null;
        foreach ($rows as $row) {
            if (in_array($row->status, [self::STATUS_ACTIVE, self::STATUS_REVOKED, self::STATUS_DELETED_PARENT], true)) {
                return $row;
            }
            $fallback = $fallback ?: $row;
        }
        return $fallback;
    }

    /**
     * @return \stdClass|null
     */
    public static function get_by_parent(int $parentuserid) {
        global $DB;
        if ($parentuserid <= 0) {
            return null;
        }
        $row = $DB->get_record(self::TABLE, ['parent_userid' => $parentuserid], '*', IGNORE_MISSING);
        return $row ?: null;
    }

    /**
     * An AICC user is "integrated" when an ACTIVE link exists.
     *
     * @param \stdClass|int $user
     */
    public static function is_integrated($user): bool {
        $id = is_object($user) ? (int)($user->id ?? 0) : (int)$user;
        if ($id <= 1) {
            return false;
        }
        $link = self::get_by_aicc($id);
        return $link !== null && $link->status === self::STATUS_ACTIVE;
    }

    /**
     * Any link that owns the account's credential policy (active or revoked).
     * Revoked instructors must not regain a local password either.
     */
    public static function owns_credentials($user): bool {
        $id = is_object($user) ? (int)($user->id ?? 0) : (int)$user;
        if ($id <= 1) {
            return false;
        }
        $link = self::get_by_aicc($id);
        return $link !== null && in_array($link->status, [self::STATUS_ACTIVE, self::STATUS_REVOKED], true);
    }

    /**
     * @param array $fields parent_userid, aicc_userid, status, link_source, flags, username_at_link, note, ...
     * @return \stdClass
     */
    public static function create(array $fields): \stdClass {
        global $DB;
        $now = time();
        $row = (object)array_merge([
            'parent_userid' => 0,
            'aicc_userid' => 0,
            'status' => self::STATUS_PENDING_ADMIN,
            'link_source' => self::SOURCE_SSO,
            'flags' => 0,
            'username_at_link' => '',
            'sync_firstname' => null,
            'sync_lastname' => null,
            'sync_email' => null,
            'ver_firstname' => 0,
            'ver_lastname' => 0,
            'ver_email' => 0,
            'lastsync' => 0,
            'drift_checked' => 0,
            'ent_status' => null,
            'ent_checked' => 0,
            'parent_auth' => null,
            'note' => null,
        ], $fields);
        $row->timecreated = $now;
        $row->timemodified = $now;
        $row->id = $DB->insert_record(self::TABLE, $row);
        return $row;
    }

    /**
     * Persist selected fields of a link row.
     */
    public static function update(\stdClass $link, array $fields): \stdClass {
        global $DB;
        foreach ($fields as $k => $v) {
            $link->$k = $v;
        }
        $link->timemodified = time();
        $DB->update_record(self::TABLE, $link);
        return $link;
    }

    public static function set_status(\stdClass $link, string $status, string $note = ''): \stdClass {
        $fields = ['status' => $status];
        if ($note !== '') {
            $fields['note'] = substr($note, 0, 255);
        }
        return self::update($link, $fields);
    }

    public static function add_flag(\stdClass $link, int $flag): \stdClass {
        return self::update($link, ['flags' => ((int)$link->flags) | $flag]);
    }

    public static function clear_flag(\stdClass $link, int $flag): \stdClass {
        return self::update($link, ['flags' => ((int)$link->flags) & ~$flag]);
    }

    public static function has_flag(\stdClass $link, int $flag): bool {
        return (((int)$link->flags) & $flag) === $flag;
    }

    /**
     * @return array<string,int> status => count
     */
    public static function counts(): array {
        global $DB;
        $out = array_fill_keys(self::statuses(), 0);
        $rows = $DB->get_records_sql('SELECT status, COUNT(1) AS c FROM {' . self::TABLE . '} GROUP BY status');
        foreach ($rows as $r) {
            $out[$r->status] = (int)$r->c;
        }
        return $out;
    }

    /**
     * @return \stdClass[]
     */
    public static function list_by_status(array $statuses, int $limit = 200): array {
        global $DB;
        if (empty($statuses)) {
            return [];
        }
        list($insql, $params) = $DB->get_in_or_equal($statuses, SQL_PARAMS_NAMED, 's');
        return $DB->get_records_select(self::TABLE, 'status ' . $insql, $params, 'timemodified DESC', '*', 0, $limit);
    }

    /**
     * Active links ordered by oldest check of the given column (round-robin batches).
     *
     * @return \stdClass[]
     */
    public static function oldest_checked(string $column, int $limit): array {
        global $DB;
        if (!in_array($column, ['ent_checked', 'drift_checked'], true)) {
            return [];
        }
        return $DB->get_records_select(
            self::TABLE,
            'status IN (?, ?) AND aicc_userid > 0',
            [self::STATUS_ACTIVE, self::STATUS_REVOKED],
            $column . ' ASC, id ASC',
            '*',
            0,
            $limit
        );
    }

    /**
     * Seed idlink rows from reliable mig_map user rows.
     *
     * Safe-by-default rules (nothing is trusted blindly):
     *  - 1:1 only (no duplicate source / target ids in mig_map)
     *  - AICC user exists, not deleted, username == mig_map natural key
     *  - AICC user currently holds a configured instructor role (students are never linked)
     *  - no existing link for either id
     * Rows are created as pending_admin + FLAG_MIG_SEEDED. They cannot log in
     * through the bridge until {@see verify_seeded()} confirms them with the peer.
     *
     * @return array{seeded:int,skipped:array<string,int>,candidates:int,dryrun:bool}
     */
    public static function seed_from_mig_map(bool $dryrun = false): array {
        global $DB, $CFG;
        require_once(__DIR__ . '/../permissions_manager.php');
        $report = ['seeded' => 0, 'skipped' => [], 'candidates' => 0, 'dryrun' => $dryrun];
        $skip = static function (string $reason) use (&$report): void {
            $report['skipped'][$reason] = ($report['skipped'][$reason] ?? 0) + 1;
        };
        if (!$DB->get_manager()->table_exists('local_tm_cert_mig_map')) {
            return $report;
        }
        $rows = $DB->get_records('local_tm_cert_mig_map', ['entitytype' => 'user']);
        $srccount = [];
        $tgtcount = [];
        foreach ($rows as $r) {
            $srccount[(int)$r->sourceid] = ($srccount[(int)$r->sourceid] ?? 0) + 1;
            $tgtcount[(int)$r->targetid] = ($tgtcount[(int)$r->targetid] ?? 0) + 1;
        }
        $report['candidates'] = count($rows);
        foreach ($rows as $r) {
            $src = (int)$r->sourceid;
            $tgt = (int)$r->targetid;
            if ($src <= 0 || $tgt <= 1) {
                $skip('missing_ids');
                continue;
            }
            if ($srccount[$src] > 1 || $tgtcount[$tgt] > 1) {
                $skip('duplicate_map');
                continue;
            }
            if (self::get_by_parent($src) || self::get_by_aicc($tgt)) {
                $skip('already_linked');
                continue;
            }
            $u = $DB->get_record('user', ['id' => $tgt], '*', IGNORE_MISSING);
            if (!$u || !empty($u->deleted)) {
                $skip('aicc_user_missing');
                continue;
            }
            if (\core_text::strtolower((string)$u->username) !== \core_text::strtolower((string)$r->naturalkey)) {
                $skip('username_mismatch');
                continue;
            }
            if (!\local_tm_certification\permissions_manager::user_has_configured_role(
                \local_tm_certification\permissions_manager::CFG_ROLES_INSTRUCT, $u)) {
                $skip('not_aicc_instructor');
                continue;
            }
            if ($dryrun) {
                $report['seeded']++;
                continue;
            }
            try {
                self::create([
                    'parent_userid' => $src,
                    'aicc_userid' => $tgt,
                    'status' => self::STATUS_PENDING_ADMIN,
                    'link_source' => self::SOURCE_MIG_MAP,
                    'flags' => self::FLAG_MIG_SEEDED,
                    'username_at_link' => (string)$u->username,
                    'note' => 'seeded from mig_map; awaiting peer verification',
                ]);
                $report['seeded']++;
            } catch (\dml_exception $e) {
                $skip('already_linked');
            }
        }
        \local_tm_certification\event\bridge_sync::log('seed', $dryrun ? 'info' : 'ok', [
            'detail' => 'seeded=' . $report['seeded'] . ' candidates=' . $report['candidates'],
        ]);
        return $report;
    }
}
