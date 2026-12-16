<?php
/**
 * Bridge pending / dead-letter queue (table local_tm_cert_bridge_pend).
 *
 * Independent of Logstore. Holds shared-profile fields ONLY (firstname,
 * lastname, email). Passwords and usernames are never queued (D1): enqueue()
 * and dead_letter() throw coding_exception for them ({@see assert_queueable()}).
 * Same field + same parent => one live row (last write wins, D10).
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

defined('MOODLE_INTERNAL') || die();

class pending {

    public const TABLE = 'local_tm_cert_bridge_pend';

    public const STATUS_PENDING = 'pending_peer';
    public const STATUS_COMMITTED = 'committed';
    public const STATUS_ROLLED_BACK = 'rolled_back';
    public const STATUS_UNCERTAIN = 'uncertain';
    public const STATUS_DEAD_LETTER = 'dead_letter';

    public const MAX_ATTEMPTS = 8;

    /** Fields that may ever be queued. */
    public const FIELDS = ['firstname', 'lastname', 'email'];

    /** Credential / identity fields: a programming error if they ever reach the queue (D1/D3). */
    public const FORBIDDEN_FIELDS = ['password', 'newpassword', 'new_password', 'secret', 'username', 'auth'];

    /**
     * Throw for credential / identity fields; true when the field is queueable.
     *
     * @throws \coding_exception for password / username / auth style fields
     */
    public static function assert_queueable(string $field): bool {
        $norm = strtolower(trim($field));
        if (in_array($norm, self::FORBIDDEN_FIELDS, true) || strpos($norm, 'pass') !== false
                || strpos($norm, 'username') !== false) {
            throw new \coding_exception('local_tm_certification bridge: field "' . substr($norm, 0, 20)
                . '" must never be queued');
        }
        return in_array($field, self::FIELDS, true);
    }

    /**
     * Queue (or merge into) a pending apply for one field.
     *
     * @return \stdClass|null null when the field is not queueable
     * @throws \coding_exception for password / username / auth style fields
     */
    public static function enqueue(
        int $parentuserid,
        int $aiccuserid,
        string $field,
        string $value,
        string $opid,
        ?string $expectedversion = null,
        string $source = 'tm'
    ) {
        global $DB;
        if (!self::assert_queueable($field)) {
            return null;
        }
        $now = time();
        $live = $DB->get_record_select(
            self::TABLE,
            'parent_userid = ? AND fieldname = ? AND status IN (?, ?)',
            [$parentuserid, $field, self::STATUS_PENDING, self::STATUS_UNCERTAIN],
            '*',
            IGNORE_MULTIPLE
        );
        if ($live) {
            $live->value = substr($value, 0, 255);
            $live->opid = $opid;
            $live->expected_version = $expectedversion;
            $live->status = self::STATUS_PENDING;
            $live->attempts = 0;
            $live->nextretry = $now;
            $live->lasterror = null;
            $live->timemodified = $now;
            $DB->update_record(self::TABLE, $live);
            return $live;
        }
        $row = (object)[
            'opid' => $opid,
            'parent_userid' => $parentuserid,
            'aicc_userid' => $aiccuserid,
            'fieldname' => $field,
            'value' => substr($value, 0, 255),
            'expected_version' => $expectedversion,
            'status' => self::STATUS_PENDING,
            'source_site' => substr($source, 0, 10),
            'attempts' => 0,
            'nextretry' => $now,
            'lasterror' => null,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $row->id = $DB->insert_record(self::TABLE, $row);
        return $row;
    }

    /**
     * Record a conflict that needs a human; never retried automatically.
     * De-duplicated per (parent, field, value, error).
     *
     * @throws \coding_exception for password / username / auth style fields
     */
    public static function dead_letter(
        int $parentuserid,
        int $aiccuserid,
        string $field,
        string $value,
        string $opid,
        string $error,
        string $source = 'tm'
    ): void {
        global $DB;
        if (!self::assert_queueable($field)) {
            return;
        }
        $exists = $DB->record_exists_select(
            self::TABLE,
            'parent_userid = ? AND fieldname = ? AND status = ? AND lasterror = ? AND value = ?',
            [$parentuserid, $field, self::STATUS_DEAD_LETTER, substr($error, 0, 40), substr($value, 0, 255)]
        );
        if ($exists) {
            return;
        }
        $now = time();
        $DB->insert_record(self::TABLE, (object)[
            'opid' => $opid,
            'parent_userid' => $parentuserid,
            'aicc_userid' => $aiccuserid,
            'fieldname' => substr($field, 0, 20),
            'value' => substr($value, 0, 255),
            'expected_version' => null,
            'status' => self::STATUS_DEAD_LETTER,
            'source_site' => substr($source, 0, 10),
            'attempts' => 0,
            'nextretry' => 0,
            'lasterror' => substr($error, 0, 40),
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * A newer peer write for these fields makes queued local applies obsolete.
     *
     * @param string[] $fields
     */
    public static function supersede(int $parentuserid, array $fields): void {
        global $DB;
        if (empty($fields)) {
            return;
        }
        list($insql, $params) = $DB->get_in_or_equal($fields, SQL_PARAMS_NAMED, 'f');
        $params['p'] = $parentuserid;
        $params['s1'] = self::STATUS_PENDING;
        $params['s2'] = self::STATUS_UNCERTAIN;
        $DB->set_field_select(self::TABLE, 'status', self::STATUS_ROLLED_BACK,
            'parent_userid = :p AND status IN (:s1, :s2) AND fieldname ' . $insql, $params);
    }
    /**
     * @return \stdClass[]
     */
    public static function due(int $limit = 50): array {
        global $DB;
        return $DB->get_records_select(
            self::TABLE,
            'status = ? AND nextretry <= ?',
            [self::STATUS_PENDING, time()],
            'nextretry ASC, id ASC',
            '*',
            0,
            $limit
        );
    }

    public static function mark(\stdClass $row, string $status, ?string $error = null): void {
        global $DB;
        $row->status = $status;
        $row->lasterror = $error === null ? null : substr($error, 0, 40);
        $row->timemodified = time();
        $DB->update_record(self::TABLE, $row);
    }

    /**
     * Exponential backoff: 1, 2, 4, 8 ... minutes (capped at 60) then dead letter.
     */
    public static function retry_later(\stdClass $row, string $error): void {
        global $DB;
        $row->attempts = (int)$row->attempts + 1;
        $row->lasterror = substr($error, 0, 40);
        $row->timemodified = time();
        if ($row->attempts >= self::MAX_ATTEMPTS) {
            $row->status = self::STATUS_DEAD_LETTER;
        } else {
            $row->status = self::STATUS_PENDING;
            $row->nextretry = time() + min(3600, 60 * (1 << ($row->attempts - 1)));
        }
        $DB->update_record(self::TABLE, $row);
    }

    /**
     * @return array<string,int>
     */
    public static function counts(): array {
        global $DB;
        $out = [
            self::STATUS_PENDING => 0, self::STATUS_UNCERTAIN => 0, self::STATUS_DEAD_LETTER => 0,
            self::STATUS_COMMITTED => 0, self::STATUS_ROLLED_BACK => 0,
        ];
        $rows = $DB->get_records_sql('SELECT status, COUNT(1) AS c FROM {' . self::TABLE . '} GROUP BY status');
        foreach ($rows as $r) {
            $out[$r->status] = (int)$r->c;
        }
        return $out;
    }

    /**
     * Live pending rows for a parent user (UI hint: field temporarily locked).
     *
     * @return string[] field names
     */
    public static function pending_fields(int $parentuserid): array {
        global $DB;
        $rows = $DB->get_records_select(
            self::TABLE,
            'parent_userid = ? AND status IN (?, ?)',
            [$parentuserid, self::STATUS_PENDING, self::STATUS_UNCERTAIN],
            '',
            'DISTINCT fieldname'
        );
        return array_keys($rows);
    }

    /**
     * @return \stdClass[]
     */
    public static function recent(array $statuses, int $limit = 100): array {
        global $DB;
        if (empty($statuses)) {
            return [];
        }
        list($insql, $params) = $DB->get_in_or_equal($statuses, SQL_PARAMS_NAMED, 's');
        return $DB->get_records_select(self::TABLE, 'status ' . $insql, $params, 'timemodified DESC', '*', 0, $limit);
    }

    /**
     * Resolve a dead letter by Admin (acknowledge / discard).
     */
    public static function discard(int $id): bool {
        global $DB;
        $row = $DB->get_record(self::TABLE, ['id' => $id, 'status' => self::STATUS_DEAD_LETTER]);
        if (!$row) {
            return false;
        }
        self::mark($row, self::STATUS_ROLLED_BACK, 'admin_discard');
        return true;
    }

    /**
     * Delete any row whose field is not a shared-profile field (defence in depth:
     * rows written by an older build or by hand must never be applied).
     *
     * @return int rows deleted
     */
    public static function purge_forbidden(): int {
        global $DB;
        list($insql, $params) = $DB->get_in_or_equal(self::FIELDS, SQL_PARAMS_NAMED, 'f', false);
        $n = $DB->count_records_select(self::TABLE, 'fieldname ' . $insql, $params);
        if ($n > 0) {
            $DB->delete_records_select(self::TABLE, 'fieldname ' . $insql, $params);
        }
        return $n;
    }

    /**
     * Purge finished rows older than the given age (housekeeping).
     */
    public static function purge_finished(int $olderthan): void {
        global $DB;
        $DB->delete_records_select(
            self::TABLE,
            'status IN (?, ?) AND timemodified < ?',
            [self::STATUS_COMMITTED, self::STATUS_ROLLED_BACK, $olderthan]
        );
    }
}
