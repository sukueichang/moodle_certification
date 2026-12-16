<?php
/**
 * Personal-data sync (firstname / lastname / email ONLY) and S3 pending queue.
 *
 * Rules (D1, D9-D12, SYNC_DESIGN):
 *  - TM edits always succeed locally; they are pushed immediately, or kept in the pending queue when the peer
 *    is unreachable (same-field edits collapse to the newest value = last-write-wins).
 *  - Conflict / validation answers from the peer are NOT retried blindly: row becomes dead_letter.
 *  - Credentials and usernames are NEVER pushed or queued here.
 *  - Outbound (TM -> peer) only reads TM values and never writes a TM user field, so values that the user's auth
 *    plugin locks (directory-provided) flow out unchanged; inbound writes skip locked fields (field_lock, D16).
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\bridge;

use local_tm_certification\event\bridge_activity;

defined('MOODLE_INTERNAL') || die();

class profile_sync {

    public const PEND_TABLE = 'local_tm_cert_bridge_pend';

    public const ST_PENDING = 'pending_peer';
    public const ST_UNCERTAIN = 'uncertain';
    public const ST_DEAD = 'dead_letter';

    public const REVERT_NONE = 'none';
    public const REVERT_OK = 'ok';
    public const REVERT_CONFLICT = 'conflict';
    public const REVERT_FAILED = 'revert_failed';

    /** Plugin config holding the username alert list (JSON, user ids only). */
    public const CFG_USERNAME_ALERTS = 'bridge_username_alerts';

    /** Max backoff between retries (seconds). Connectivity recovery never needs an Admin (D11). */
    public const MAX_BACKOFF = 3600;
    /** Seconds before the cron picks up a row that the request path is still trying to push. */
    public const INFLIGHT_GRACE = 300;

    /**
     * True while this request applies a peer-originated write: the user_updated observer must not echo it back.
     *
     * @var bool
     */
    public static $inbound = false;

    /**
     * Set after the first failed immediate push in this request, so a bulk edit (CSV upload) with the peer down
     * does not wait on the network for every row; remaining rows stay queued for the 5-minute task.
     *
     * @var bool
     */
    private static $skippush = false;

    /**
     * @return array<string,string>
     */
    public static function read_fields(\stdClass $user): array {
        $out = [];
        foreach (idlink::FIELDS as $f) {
            $out[$f] = (string)$user->{$f};
        }
        return $out;
    }

    /**
     * Allowlist guard: only idlink::FIELDS may be validated, queued or pushed. Username, credentials and any other
     * column are a hard failure, never a silent skip.
     *
     * @throws bridge_exception validation
     */
    public static function assert_shared_field(string $field): void {
        if (!in_array($field, idlink::FIELDS, true)) {
            throw new bridge_exception(bridge_exception::VALIDATION, 'field');
        }
    }

    /**
     * Validate and normalise one shared value.
     *
     * @return string normalised value
     * @throws bridge_exception validation|conflict
     */
    public static function validate_value(string $field, $value, int $userid): string {
        global $DB, $CFG;

        self::assert_shared_field($field);
        if (!is_string($value)) {
            throw new bridge_exception(bridge_exception::VALIDATION, $field);
        }
        $value = trim($value);
        if ($value === '' || \core_text::strlen($value) > 100 || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw new bridge_exception(bridge_exception::VALIDATION, $field);
        }
        if ($field === 'email') {
            if (!validate_email($value) || email_is_not_allowed($value)) {
                throw new bridge_exception(bridge_exception::VALIDATION, 'email');
            }
            if (empty($CFG->allowaccountssameemail)) {
                $dup = $DB->record_exists_select('user',
                    'LOWER(email) = :e AND id <> :id AND deleted = 0 AND mnethostid = :m',
                    ['e' => \core_text::strtolower($value), 'id' => $userid, 'm' => $CFG->mnet_localhost_id]);
                if ($dup) {
                    throw new bridge_exception(bridge_exception::CONFLICT, 'email_in_use');
                }
            }
        } else if ($value !== clean_param($value, PARAM_NOTAGS)) {
            throw new bridge_exception(bridge_exception::VALIDATION, $field);
        }
        return $value;
    }

    // ---------------------------------------------------------------- inbound (peer -> TM)

    public static function has_open_pending(int $linkid, string $field): bool {
        global $DB;
        return $DB->record_exists_select(self::PEND_TABLE,
            'linkid = :l AND fieldname = :f AND status IN (:s1, :s2)',
            ['l' => $linkid, 'f' => $field, 's1' => self::ST_PENDING, 's2' => self::ST_UNCERTAIN]);
    }

    /**
     * Apply a peer-originated write to the TM user (all-or-nothing validation first).
     *
     * Fields locked by the user's auth plugin (D16, e.g. LDAP-provided names) are never written: they are returned
     * in `refused` while the unlocked fields of the same request still apply. A request whose every field is
     * refused fails with conflict/field_locked. A locked field whose value already matches is accepted as a no-op.
     *
     * @param array $fields field => new value
     * @param array $changedat field => unix ts at which the peer changed it (optional)
     * @param array $baseversions field => version the peer based its edit on (optional)
     * @param object|null|false $authconfig see field_lock::locked_fields()
     * @return array{applied:string[],refused:array<string,string>,versions:array<string,int>}
     * @throws bridge_exception
     */
    public static function apply_inbound(\stdClass $link, \stdClass $user, array $fields, array $changedat,
            array $baseversions, $authconfig = false): array {
        global $CFG;

        if (empty($fields)) {
            throw new bridge_exception(bridge_exception::VALIDATION, 'fields');
        }
        $locked = field_lock::locked_fields($user, $authconfig);
        $now = time();
        $updates = [];
        $vers = [];
        $values = [];
        $refused = [];
        foreach ($fields as $f => $v) {
            if (!in_array($f, idlink::FIELDS, true)) {
                throw new bridge_exception(bridge_exception::VALIDATION, 'field');
            }
            $norm = self::validate_value($f, $v, (int)$user->id);

            if (in_array($f, $locked, true) && $norm !== (string)$user->{$f}) {
                $refused[$f] = 'field_locked';
                continue;
            }

            // D10: TM-side unsynced change wins until delivered; peer must not overwrite it.
            if (self::has_open_pending((int)$link->id, $f)) {
                throw new bridge_exception(bridge_exception::CONFLICT, 'pending_tm_to_peer');
            }
            $currenthash = idlink::field_hash((string)$user->{$f});
            if ($link->{'hash_' . $f} !== null && $link->{'hash_' . $f} !== $currenthash) {
                throw new bridge_exception(bridge_exception::CONFLICT, 'tm_unsynced_change');
            }
            if (isset($baseversions[$f]) && (int)$baseversions[$f] < (int)$link->{'ver_' . $f}) {
                throw new bridge_exception(bridge_exception::CONFLICT, 'stale_base_version');
            }
            $ver = isset($changedat[$f]) ? min((int)$changedat[$f], $now) : $now;
            if ($ver < 1) {
                $ver = $now;
            }
            if ($ver < (int)$link->{'ver_' . $f}) {
                throw new bridge_exception(bridge_exception::CONFLICT, 'stale_change');
            }
            if ($norm !== (string)$user->{$f}) {
                $updates[$f] = $norm;
            }
            $values[$f] = $norm;
            $vers[$f] = $ver;
        }
        if (empty($values)) {
            throw new bridge_exception(bridge_exception::CONFLICT, 'field_locked');
        }

        if (!empty($updates)) {
            require_once($CFG->dirroot . '/user/lib.php');
            $rec = (object)['id' => (int)$user->id];
            foreach ($updates as $f => $v) {
                $rec->{$f} = $v;
            }
            self::$inbound = true;
            try {
                user_update_user($rec, false, true);
            } finally {
                self::$inbound = false;
            }
        }
        foreach ($values as $f => $v) {
            idlink::mark_synced($link, $f, $v, $vers[$f]);
            self::delete_rows((int)$link->id, $f);
        }
        return ['applied' => array_keys($updates), 'refused' => $refused, 'versions' => idlink::versions($link)];
    }

    private static function delete_rows(int $linkid, string $field): void {
        global $DB;
        $DB->delete_records(self::PEND_TABLE, ['linkid' => $linkid, 'fieldname' => $field]);
    }

    // ---------------------------------------------------------------- outbound (TM -> peer)

    /**
     * user_updated observer entry. Never throws to the caller (saving a profile must not fail because of the bridge).
     */
    public static function on_user_updated(int $userid): void {
        global $DB, $USER;

        $link = idlink::get_by_parent($userid);
        if (!$link || $link->status !== idlink::STATUS_ACTIVE) {
            return;
        }
        $user = $DB->get_record('user', ['id' => $userid]);
        if (!$user || !empty($user->deleted)) {
            return;
        }

        // Username is frozen for linked instructors: revert AFTER the write (not a pre-write block).
        self::revert_username($link, $user);

        if (self::$inbound || !config::active()) {
            return;
        }

        $actor = !empty($USER->id) ? (int)$USER->id : 0;
        // Observers run synchronously inside the caller's transaction (e.g. core_user_update_users): never call the
        // peer from there; the row is left due for the next scheduled run instead.
        $intransaction = $DB->is_transaction_started();
        foreach (idlink::FIELDS as $f) {
            $current = (string)$user->{$f};
            $stored = $link->{'hash_' . $f};
            if ($stored === null) {
                // Unknown baseline (seeded without hashes): adopt TM value, TM is authority at first link (D12).
                idlink::mark_synced($link, $f, $current, (int)$link->{'ver_' . $f});
                continue;
            }
            if (idlink::field_hash($current) === $stored) {
                continue;
            }
            $row = self::enqueue($link, $f, $current, time(), $actor);
            if ($intransaction) {
                $DB->set_field(self::PEND_TABLE, 'nextretry', 0, ['id' => $row->id]);
                continue;
            }
            if (!self::$skippush) {
                $outcome = self::attempt($link, $row);
                if ($outcome === 'unreachable' || $outcome === 'retry') {
                    self::$skippush = true;
                }
            }
        }
    }

    /**
     * Restore username_at_link when a linked instructor's username was changed (Admin UI / CSV / self).
     *
     * @return bool true only when the username was actually restored
     */
    public static function revert_username(\stdClass $link, \stdClass $user): bool {
        return self::revert_username_outcome($link, $user) === self::REVERT_OK;
    }

    /**
     * Same as revert_username() with the detailed outcome.
     *
     * Never overwrites another account: if username_at_link is held by a different non-deleted user (same
     * mnethostid) the drifted username stays, the outcome is `conflict` and the link is flagged in the username
     * alert list (shown on the bridge test page) until a later run restores it.
     *
     * @return string REVERT_NONE|REVERT_OK|REVERT_CONFLICT|REVERT_FAILED
     */
    public static function revert_username_outcome(\stdClass $link, \stdClass $user): string {
        global $DB, $USER, $CFG;

        $orig = (string)$link->username_at_link;
        if ($orig === '' || $orig === '-') {
            return self::REVERT_NONE;
        }
        if ((string)$user->username === $orig) {
            self::clear_username_alert((int)$user->id);
            return self::REVERT_NONE;
        }
        $mnethostid = isset($user->mnethostid) ? (int)$user->mnethostid : (int)$CFG->mnet_localhost_id;
        try {
            $taken = $DB->record_exists_select('user', 'username = :u AND mnethostid = :m AND id <> :id AND deleted = 0',
                ['u' => $orig, 'm' => $mnethostid, 'id' => $user->id]);
        } catch (\dml_exception $e) {
            self::username_revert_failed((int)$user->id, self::REVERT_FAILED, 'dml');
            return self::REVERT_FAILED;
        }
        if ($taken) {
            self::username_revert_failed((int)$user->id, self::REVERT_CONFLICT, 'username_in_use');
            return self::REVERT_CONFLICT;
        }
        $attempted = (string)$user->username;
        try {
            $DB->set_field('user', 'username', $orig, ['id' => $user->id]);
            $DB->set_field('user', 'timemodified', time(), ['id' => $user->id]);
        } catch (\dml_exception $e) {
            self::username_revert_failed((int)$user->id, self::REVERT_FAILED, 'dml');
            return self::REVERT_FAILED;
        }
        self::clear_username_alert((int)$user->id);
        if (!empty($USER->id) && (int)$USER->id === (int)$user->id) {
            $USER->username = $orig;
        }
        bridge_activity::log('username_reverted', self::REVERT_OK, (int)$user->id, '', [
            'attempted_length' => \core_text::strlen($attempted),
        ]);
        if (!CLI_SCRIPT && !(defined('AJAX_SCRIPT') && AJAX_SCRIPT)) {
            \core\notification::warning(get_string('bridge_username_locked', 'local_tm_certification'));
        }
        return self::REVERT_OK;
    }

    /**
     * Record a failed revert. The audit event is written when the state is new or its reason changed, so a
     * persistent conflict does not add one log row per cron minute; the alert list keeps it visible meanwhile.
     */
    private static function username_revert_failed(int $userid, string $outcome, string $reason): void {
        $alerts = self::username_alerts();
        $isnew = !isset($alerts[$userid]) || $alerts[$userid]['outcome'] !== $outcome;
        if ($isnew) {
            $alerts[$userid] = ['outcome' => $outcome, 'reason' => $reason, 'time' => time()];
            self::save_username_alerts($alerts);
            bridge_activity::log('username_reverted', $outcome, $userid, '', ['reason' => $reason]);
        }
        if (!CLI_SCRIPT && !(defined('AJAX_SCRIPT') && AJAX_SCRIPT)) {
            $key = $outcome === self::REVERT_CONFLICT ? 'bridge_username_revert_conflict' : 'bridge_username_revert_failed';
            \core\notification::error(get_string($key, 'local_tm_certification'));
        }
    }

    /**
     * Linked instructors whose username could not be restored (userid => outcome, reason, time). Ids only.
     *
     * @return array<int,array{outcome:string,reason:string,time:int}>
     */
    public static function username_alerts(): array {
        $raw = get_config('local_tm_certification', self::CFG_USERNAME_ALERTS);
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
            self::save_username_alerts($alerts);
        }
    }

    private static function save_username_alerts(array $alerts): void {
        set_config(self::CFG_USERNAME_ALERTS, $alerts ? json_encode($alerts) : '', 'local_tm_certification');
    }

    /**
     * Insert/replace the single pending row for (link, field): newest value wins.
     */
    public static function enqueue(\stdClass $link, string $field, string $value, int $version, int $actorid): \stdClass {
        global $DB;

        self::assert_shared_field($field);
        $now = time();
        $hash = idlink::field_hash($value);
        $existing = $DB->get_record(self::PEND_TABLE, ['linkid' => $link->id, 'fieldname' => $field]);
        if ($existing && $existing->value_hash === $hash && $existing->status !== self::ST_DEAD) {
            return $existing;
        }
        $row = (object)[
            'linkid' => (int)$link->id,
            'parent_userid' => (int)$link->parent_userid,
            'aicc_userid' => (int)$link->aicc_userid,
            'fieldname' => $field,
            'newvalue' => $value,
            'value_hash' => $hash,
            'opid' => signer::new_uuid(),
            'source_site' => 'tm',
            'actorid' => $actorid,
            'expected_version' => $version,
            'status' => self::ST_PENDING,
            'attempts' => 0,
            'nextretry' => $now + self::INFLIGHT_GRACE,
            'lasterror' => null,
            'timemodified' => $now,
        ];
        if ($existing) {
            $row->id = $existing->id;
            $DB->update_record(self::PEND_TABLE, $row);
            return $DB->get_record(self::PEND_TABLE, ['id' => $existing->id], '*', MUST_EXIST);
        }
        $row->timecreated = $now;
        $row->id = $DB->insert_record(self::PEND_TABLE, $row);
        return $DB->get_record(self::PEND_TABLE, ['id' => $row->id], '*', MUST_EXIST);
    }

    /**
     * Try to deliver one pending row. Updates / deletes the row according to the peer answer.
     *
     * @return string 'committed'|'retry'|'dead_letter'|'unreachable'
     */
    public static function attempt(\stdClass $link, \stdClass $row): string {
        global $DB;

        $field = (string)$row->fieldname;
        self::assert_shared_field($field);
        $payload = [
            'source_site' => 'tm',
            'parent_userid' => (int)$link->parent_userid,
            'aicc_userid' => (int)$link->aicc_userid,
            'fields' => [$field => $row->newvalue],
            'changed_at' => [$field => (int)$row->expected_version],
            'base_versions' => [$field => (int)$link->{'ver_' . $field}],
        ];
        $res = client::request('profile/update', $payload, $row->opid);
        $upd = (object)['id' => $row->id, 'attempts' => (int)$row->attempts + 1, 'timemodified' => time()];

        if ($res['ok']) {
            idlink::mark_synced($link, $field, $row->newvalue, (int)$row->expected_version);
            $DB->delete_records(self::PEND_TABLE, ['id' => $row->id]);
            bridge_activity::log('profile_push', 'ok', (int)$link->parent_userid, $row->opid, ['field' => $field]);
            return 'committed';
        }

        $code = $res['error'] !== '' ? substr($res['error'], 0, 60) : 'unknown';
        $upd->lasterror = $code;
        $outcome = 'retry';
        if ($res['transport'] === client::TRANSPORT_CONNECT) {
            $upd->status = self::ST_PENDING;
            $outcome = 'unreachable';
        } else if ($res['transport'] === client::TRANSPORT_UNKNOWN || $code === bridge_exception::UNCERTAIN) {
            // Outcome unknown: retry with the SAME opid (peer is idempotent).
            $upd->status = self::ST_UNCERTAIN;
        } else if ($code === bridge_exception::CONFLICT || $code === bridge_exception::VALIDATION) {
            // Not retried blindly (D11); needs the diagnostics log / Admin.
            $upd->status = self::ST_DEAD;
            $outcome = 'dead_letter';
        } else {
            $upd->status = self::ST_PENDING;
        }
        $upd->nextretry = $upd->status === self::ST_DEAD ? 0 : time() + self::backoff((int)$upd->attempts);
        $DB->update_record(self::PEND_TABLE, $upd);
        bridge_activity::log('profile_push', $code, (int)$link->parent_userid, $row->opid, ['field' => $field]);
        return $outcome;
    }

    public static function backoff(int $attempts): int {
        return (int)min(self::MAX_BACKOFF, 60 * pow(2, min($attempts, 10)));
    }

    // ---------------------------------------------------------------- scheduled work

    /**
     * Deliver due pending rows. Caller (scheduled task) holds the lock.
     *
     * @return array<string,int> counters for mtrace
     */
    public static function flush(int $budgetseconds = 240): array {
        global $DB;

        $stats = ['due' => 0, 'committed' => 0, 'retry' => 0, 'dead_letter' => 0, 'dropped' => 0, 'skipped_inactive' => 0];
        if (!config::active()) {
            $stats['skipped_inactive'] = 1;
            return $stats;
        }
        $deadline = time() + $budgetseconds;
        $rows = $DB->get_records_select(self::PEND_TABLE,
            'status IN (:s1, :s2) AND nextretry <= :now', ['s1' => self::ST_PENDING, 's2' => self::ST_UNCERTAIN, 'now' => time()],
            'nextretry ASC, id ASC', '*', 0, 200);
        $stats['due'] = count($rows);
        $connectfails = 0;

        foreach ($rows as $row) {
            if (time() > $deadline || $connectfails >= 3) {
                break;
            }
            if (!in_array((string)$row->fieldname, idlink::FIELDS, true)) {
                $DB->delete_records(self::PEND_TABLE, ['id' => $row->id]);
                $stats['dropped']++;
                continue;
            }
            $link = $DB->get_record(idlink::TABLE, ['id' => $row->linkid]);
            $user = $link ? $DB->get_record('user', ['id' => $link->parent_userid, 'deleted' => 0]) : null;
            if (!$link || $link->status !== idlink::STATUS_ACTIVE || !$user) {
                $DB->delete_records(self::PEND_TABLE, ['id' => $row->id]);
                $stats['dropped']++;
                continue;
            }
            // Stale-worker guard: never deliver a value that is no longer the user's current value.
            $current = (string)$user->{$row->fieldname};
            if (idlink::field_hash($current) !== $row->value_hash) {
                if ($link->{'hash_' . $row->fieldname} === idlink::field_hash($current)) {
                    $DB->delete_records(self::PEND_TABLE, ['id' => $row->id]);
                    $stats['dropped']++;
                    continue;
                }
                $row = self::enqueue($link, $row->fieldname, $current, time(), (int)$row->actorid);
            }
            $outcome = self::attempt($link, $row);
            if ($outcome === 'unreachable') {
                $connectfails++;
            } else {
                $connectfails = 0;
            }
            if ($outcome === 'committed') {
                $stats['committed']++;
            } else if ($outcome === 'dead_letter') {
                $stats['dead_letter']++;
            } else {
                $stats['retry']++;
            }
        }
        return $stats;
    }

    /**
     * Low-cost missed-event detection: bounded sample of links whose TM values drifted from the last synced hash
     * without an observer run (bridge was disabled, event lost, direct DB change...). Enqueues, never overwrites.
     *
     * @return int number of fields queued
     */
    public static function drift_scan(int $limit = 50): int {
        global $DB;

        if (!config::active()) {
            return 0;
        }
        $queued = 0;
        $links = $DB->get_records(idlink::TABLE, ['status' => idlink::STATUS_ACTIVE], 'timechecked ASC, id ASC', '*', 0, $limit);
        $now = time();
        foreach ($links as $link) {
            $DB->set_field(idlink::TABLE, 'timechecked', $now, ['id' => $link->id]);
            $user = $DB->get_record('user', ['id' => $link->parent_userid, 'deleted' => 0]);
            if (!$user) {
                continue;
            }
            foreach (idlink::FIELDS as $f) {
                $stored = $link->{'hash_' . $f};
                $current = (string)$user->{$f};
                if ($stored === null) {
                    idlink::mark_synced($link, $f, $current, (int)$link->{'ver_' . $f});
                    continue;
                }
                if (idlink::field_hash($current) === $stored) {
                    continue;
                }
                if ($DB->record_exists(self::PEND_TABLE, ['linkid' => $link->id, 'fieldname' => $f])) {
                    continue;
                }
                $row = self::enqueue($link, $f, $current, (int)$user->timemodified ?: $now, 0);
                $DB->set_field(self::PEND_TABLE, 'nextretry', 0, ['id' => $row->id]);
                $queued++;
            }
        }
        return $queued;
    }

    /**
     * Scheduled reconcile for renames that fire NO user_updated event (e.g. CSV "rename only", direct DB edits):
     * restore username_at_link for every active link. Runs regardless of the bridge switch (username is the key
     * the peer uses for credential verification). Bounded, single indexed join. Called every minute by
     * task\reconcile_bridge_usernames (residual window) and again by the 5-minute pending task as a fallback.
     * Only real restores are counted as fixed; conflicts and failures are counted separately in $stats.
     *
     * @param array|null $stats out: fixed, conflict, failed, error
     * @return int number of usernames restored
     */
    public static function reconcile_usernames(int $limit = 500, ?array &$stats = null): int {
        global $DB;

        $stats = ['fixed' => 0, 'conflict' => 0, 'failed' => 0, 'error' => 0];
        $rows = self::drifted_links($limit);
        foreach ($rows as $row) {
            try {
                $user = $DB->get_record('user', ['id' => $row->parent_userid]);
                $link = $DB->get_record(idlink::TABLE, ['id' => $row->id]);
                if (!$user || !$link) {
                    continue;
                }
                $outcome = self::revert_username_outcome($link, $user);
                if ($outcome === self::REVERT_OK) {
                    $stats['fixed']++;
                } else if ($outcome === self::REVERT_CONFLICT) {
                    $stats['conflict']++;
                } else if ($outcome === self::REVERT_FAILED) {
                    $stats['failed']++;
                }
            } catch (\Throwable $e) {
                $stats['error']++;
                self::log_reconcile_error($e, (int)$row->parent_userid);
            }
        }
        if (count($rows) < $limit) {
            // Full scan: alerts for users that are no longer drifted (fixed by an Admin, unlinked...) are stale.
            $drifted = [];
            foreach ($rows as $row) {
                $drifted[(int)$row->parent_userid] = true;
            }
            foreach (array_keys(self::username_alerts()) as $userid) {
                if (!isset($drifted[$userid])) {
                    self::clear_username_alert($userid);
                }
            }
        }
        return $stats['fixed'];
    }

    /**
     * Active links whose TM username differs from username_at_link (first column unique: link id).
     *
     * @return \stdClass[] id, parent_userid, username_at_link, username
     */
    public static function drifted_links(int $limit = 500): array {
        global $DB;
        $sql = "SELECT l.id, l.parent_userid, l.username_at_link, u.username
                  FROM {" . idlink::TABLE . "} l
                  JOIN {user} u ON u.id = l.parent_userid
                 WHERE l.status = :st AND l.username_at_link <> :dash AND u.username <> l.username_at_link";
        return $DB->get_records_sql($sql, ['st' => idlink::STATUS_ACTIVE, 'dash' => '-'], 0, $limit);
    }

    /**
     * Class name only: exception messages may carry personal data.
     */
    public static function log_reconcile_error(\Throwable $e, int $userid = 0): void {
        $msg = 'local_tm_certification bridge username reconcile failed: ' . get_class($e);
        error_log($msg);
        debugging($msg, DEBUG_DEVELOPER);
        bridge_activity::log('username_reconcile', 'error', $userid, '', ['exception' => get_class($e)]);
    }

    /** Delete expired nonce / opid cache rows. */
    public static function purge_opid_cache(): int {
        global $DB;
        $n = $DB->count_records_select('local_tm_cert_bridge_opid', 'timeexpire < ?', [time()]);
        $DB->delete_records_select('local_tm_cert_bridge_opid', 'timeexpire < ?', [time()]);
        return $n;
    }
}
