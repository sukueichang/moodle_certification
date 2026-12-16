<?php
/**
 * 5-minute bridge worker (D9). One pass is bounded in work and time.
 *
 *  0. integrity scan (username / password policy / auth reconcile; local only). The
 *     dedicated 1-minute task {@see \local_tm_certification\task\bridge_integrity} also runs it.
 *  1. purge expired opid/nonce rows
 *  1b. retry link/register for unregistered links
 *  2. apply due pending rows (TM values already committed at TM) with backoff (D11)
 *  3. round-robin entitlement refresh (D8: pull-based role revoke/restore)
 *  4. low-cost drift sampling (SYNC_DESIGN section 6)
 *
 * No passwords are ever processed here. Nothing runs while the bridge is off.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

use local_tm_certification\event\bridge_sync;

defined('MOODLE_INTERNAL') || die();

class processor {

    public const PENDING_BATCH = 50;
    public const ENT_BATCH = 20;
    public const DRIFT_BATCH = 10;
    public const TIME_BUDGET = 150;

    /**
     * @return array<string,int> counters (for mtrace / CLI)
     */
    public static function run(): array {
        $stats = ['purged' => 0, 'integrity_alerts' => 0, 'pending_done' => 0, 'pending_retry' => 0,
            'pending_dead' => 0, 'registered' => 0, 'ent_checked' => 0, 'drift_checked' => 0, 'peer_down' => 0];
        $start = time();

        $stats['purged'] = opid_store::purge();
        pending::purge_finished(time() - 30 * DAYSECS);
        pending::purge_forbidden();

        // Username / password-policy / auth reconcile is purely local and must run even when the
        // bridge is off or TM is down (covers CSV rename-only edits that fire no event).
        try {
            $scan = integrity::scan();
            $stats['integrity_alerts'] = $scan['username'] + $scan['password'] + $scan['auth'];
        } catch (\Throwable $e) {
            debugging('local_tm_certification integrity scan failed: ' . get_class($e), DEBUG_DEVELOPER);
        }

        if (!config::locally_enabled() || !config::is_configured()) {
            return $stats;
        }

        $lock = self::lock();
        if ($lock === false) {
            return $stats;
        }
        try {
            // Health also refreshes peer_ack (the TM admin switch), so run it before the gate.
            $h = client::health(4);
            if (!$h['ok']) {
                $stats['peer_down'] = 1;
                return $stats;
            }
            if (!config::bridge_enabled()) {
                return $stats;
            }
            self::register_unregistered($stats, $start);
            self::process_pending($stats, $start);
            self::refresh_entitlements($stats, $start);
            self::sample_drift($stats, $start);
        } finally {
            $lock->release();
        }
        return $stats;
    }

    /**
     * Retry link/register for links created while TM was unreachable.
     */
    private static function register_unregistered(array &$stats, int $start): void {
        global $DB;
        $rows = $DB->get_records_select(
            idlink::TABLE,
            'status = ? AND ' . $DB->sql_bitand('flags', (int)idlink::FLAG_UNREGISTERED) . ' <> 0',
            [idlink::STATUS_ACTIVE],
            'id ASC',
            '*',
            0,
            20
        );
        foreach ($rows as $link) {
            if ((time() - $start) > self::TIME_BUDGET) {
                return;
            }
            $res = link_manager::finalize($link);
            if ($res['ok']) {
                $stats['registered']++;
            } else if ($res['transport']) {
                return;
            }
        }
    }
    /**
     * @return \core\lock\lock|false
     */
    private static function lock() {
        $factory = \core\lock\lock_config::get_lock_factory('local_tm_certification_bridge');
        return $factory->get_lock('bridge_sync', 5, 600);
    }

    private static function process_pending(array &$stats, int $start): void {
        global $DB;
        foreach (pending::due(self::PENDING_BATCH) as $row) {
            if ((time() - $start) > self::TIME_BUDGET) {
                return;
            }
            $link = idlink::get_by_parent((int)$row->parent_userid);
            if (!$link || $link->status !== idlink::STATUS_ACTIVE || (int)$link->aicc_userid <= 1) {
                pending::mark($row, pending::STATUS_ROLLED_BACK, 'no_active_link');
                continue;
            }
            $user = $DB->get_record('user', ['id' => $link->aicc_userid, 'deleted' => 0], '*', IGNORE_MISSING);
            if (!$user) {
                pending::mark($row, pending::STATUS_ROLLED_BACK, 'user_missing');
                continue;
            }
            $field = (string)$row->fieldname;
            if (!in_array($field, pending::FIELDS, true)) {
                pending::mark($row, pending::STATUS_ROLLED_BACK, 'forbidden_field');
                continue;
            }
            // D10: a queued TM value older than what the link already agreed on is obsolete.
            if ($row->expected_version !== null && $row->expected_version !== ''
                    && (int)$row->expected_version < (int)$link->{'ver_' . $field}) {
                pending::mark($row, pending::STATUS_ROLLED_BACK, 'superseded');
                continue;
            }
            $current = profile_sync::user_fields($user);
            $last = profile_sync::link_fields($link);
            $value = (string)$row->value;
            if (profile_sync::validate([$field => $value]) !== '') {
                pending::mark($row, pending::STATUS_DEAD_LETTER, 'validation');
                $stats['pending_dead']++;
                continue;
            }
            $res = profile_sync::apply_local((int)$user->id, [$field => $value]);
            if ($res['ok']) {
                $synced = $last ?? $current;
                $synced[$field] = $value;
                $vers = ($row->expected_version !== null && $row->expected_version !== '') ? [$field => (int)$row->expected_version] : [];
                profile_sync::record_sync($link, $synced, $vers);
                pending::mark($row, pending::STATUS_COMMITTED);
                $stats['pending_done']++;
                bridge_sync::log('pending_apply', 'ok', ['opid' => $row->opid, 'fields' => $field,
                    'parent_userid' => $row->parent_userid], (int)$user->id);
            } else if ($res['code'] === 'email_in_use' || $res['code'] === 'validation') {
                pending::mark($row, pending::STATUS_DEAD_LETTER, $res['code']);
                $stats['pending_dead']++;
                bridge_sync::log('pending_apply', 'conflict', ['opid' => $row->opid, 'code' => $res['code'],
                    'fields' => $field, 'parent_userid' => $row->parent_userid], (int)$user->id);
            } else {
                pending::retry_later($row, $res['code']);
                $stats['pending_retry']++;
            }
        }
    }

    private static function refresh_entitlements(array &$stats, int $start): void {
        foreach (idlink::oldest_checked('ent_checked', self::ENT_BATCH) as $link) {
            if ((time() - $start) > self::TIME_BUDGET) {
                return;
            }
            if ((time() - (int)$link->ent_checked) < config::ENT_TTL) {
                continue;
            }
            $ent = entitlement::check($link, true, false);
            $stats['ent_checked']++;
            if ($ent['source'] === 'stale' || ($ent['source'] === 'none' && $ent['code'] === client::CODE_UNREACHABLE)) {
                return; // Peer stopped answering mid-run; try again next cycle.
            }
        }
    }

    private static function sample_drift(array &$stats, int $start): void {
        foreach (idlink::oldest_checked('drift_checked', self::DRIFT_BATCH) as $link) {
            if ((time() - $start) > self::TIME_BUDGET) {
                return;
            }
            if ($link->status !== idlink::STATUS_ACTIVE) {
                idlink::update($link, ['drift_checked' => time()]);
                continue;
            }
            if ((time() - (int)$link->drift_checked) < 3600) {
                continue;
            }
            profile_sync::reconcile($link);
            $stats['drift_checked']++;
        }
    }
}
