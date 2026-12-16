<?php
/**
 * Shared profile sync (firstname, lastname, email ONLY) between AICC and TM.
 *
 * Wire model (TM protocol v1, per field):
 *  - every field has an integer version (unix time of the accepted change);
 *  - writers send `base_versions` (version they based the edit on) and `changed_at`;
 *  - a writer with an unsynced local change must not be overwritten (D10).
 *
 * Rules (FINAL_APPROVED_SPEC D1/D6/D10/D11/D12):
 *  - AICC -> TM is always immediate. If TM is down/uncertain AICC refuses the
 *    change (nothing is stored for later; only "apply what TM already committed"
 *    rows may be queued locally). Post-write changes that slip in (Admin UI /
 *    CSV) are reverted to the last synced values.
 *  - TM -> AICC arrives through the inbound endpoint (bridge/v1 profile/update);
 *    failures stay on the TM queue.
 *  - At first link TM wins (D12): link/register returns the TM profile.
 *  - Passwords and usernames are never synced here.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

use local_tm_certification\event\bridge_sync;

defined('MOODLE_INTERNAL') || die();

class profile_sync {

    public const FIELDS = ['firstname', 'lastname', 'email'];

    /** @var bool True while the bridge itself writes the user row (observer loop guard). */
    public static $applying = false;

    /**
     * @param array $f firstname, lastname, email (missing => '')
     * @return array normalized
     */
    public static function normalize(array $f): array {
        return [
            'firstname' => trim((string)($f['firstname'] ?? '')),
            'lastname' => trim((string)($f['lastname'] ?? '')),
            'email' => trim((string)($f['email'] ?? '')),
        ];
    }

    /**
     * Field equality: email is case-insensitive, names are exact.
     */
    public static function same(string $field, string $x, string $y): bool {
        if ($field === 'email') {
            return \core_text::strtolower($x) === \core_text::strtolower($y);
        }
        return $x === $y;
    }

    public static function user_fields(\stdClass $user): array {
        return self::normalize([
            'firstname' => $user->firstname ?? '',
            'lastname' => $user->lastname ?? '',
            'email' => $user->email ?? '',
        ]);
    }

    /**
     * Last committed (synced) values, or null when never synced.
     *
     * @return array|null
     */
    public static function link_fields(\stdClass $link): ?array {
        if ($link->sync_firstname === null && $link->sync_lastname === null && $link->sync_email === null) {
            return null;
        }
        return self::normalize([
            'firstname' => $link->sync_firstname,
            'lastname' => $link->sync_lastname,
            'email' => $link->sync_email,
        ]);
    }

    /**
     * @return array<string,int> field => last agreed version
     */
    public static function link_versions(\stdClass $link): array {
        $out = [];
        foreach (self::FIELDS as $f) {
            $out[$f] = (int)($link->{'ver_' . $f} ?? 0);
        }
        return $out;
    }

    /**
     * Keep only known fields with integer versions.
     *
     * @param mixed $versions
     * @return array<string,int>
     */
    public static function clean_versions($versions): array {
        $out = [];
        if (!is_array($versions)) {
            return $out;
        }
        foreach (self::FIELDS as $f) {
            if (isset($versions[$f]) && is_numeric($versions[$f])) {
                $out[$f] = max(0, (int)$versions[$f]);
            }
        }
        return $out;
    }

    /**
     * Record the values now agreed on both sides (and optionally their versions).
     *
     * @param array $fields firstname, lastname, email
     * @param array<string,int> $versions field => version (only the given ones change)
     */
    public static function record_sync(\stdClass $link, array $fields, array $versions = []): void {
        $n = self::normalize($fields);
        $upd = [
            'sync_firstname' => \core_text::substr($n['firstname'], 0, 100),
            'sync_lastname' => \core_text::substr($n['lastname'], 0, 100),
            'sync_email' => \core_text::substr($n['email'], 0, 100),
            'lastsync' => time(),
        ];
        foreach (self::clean_versions($versions) as $f => $v) {
            $upd['ver_' . $f] = $v;
        }
        idlink::update($link, $upd);
    }

    /**
     * Field-level validation shared by local write paths.
     *
     * @return string empty when valid, else a machine reason (validation_*)
     */
    public static function validate(array $changes): string {
        foreach ($changes as $field => $value) {
            if (!in_array($field, self::FIELDS, true)) {
                return 'validation_field';
            }
            $value = trim((string)$value);
            if (preg_match('/[\x00-\x1F\x7F]/', $value)) {
                return 'validation_' . $field;
            }
            if ($field === 'email') {
                if ($value === '' || !validate_email($value) || \core_text::strlen($value) > 100) {
                    return 'validation_email';
                }
            } else if ($value === '' || \core_text::strlen($value) > 100) {
                return 'validation_' . $field;
            }
        }
        return '';
    }

    public static function email_in_use(int $userid, string $email): bool {
        global $DB, $CFG;
        if (!empty($CFG->allowaccountssameemail)) {
            return false;
        }
        return $DB->record_exists_select(
            'user',
            'id <> :id AND deleted = 0 AND mnethostid = :host AND ' . $DB->sql_equal('email', ':email', false, false),
            ['id' => $userid, 'host' => $CFG->mnet_localhost_id, 'email' => $email]
        );
    }

    /**
     * Write validated changes to the AICC user row (bridge-owned write).
     *
     * @return array{ok:bool,code:string}
     */
    public static function apply_local(int $userid, array $changes): array {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/user/lib.php');
        $changes = array_intersect_key($changes, array_flip(self::FIELDS));
        if (empty($changes)) {
            return ['ok' => true, 'code' => 'ok'];
        }
        $reason = self::validate($changes);
        if ($reason !== '') {
            return ['ok' => false, 'code' => 'validation'];
        }
        if (isset($changes['email']) && self::email_in_use($userid, (string)$changes['email'])) {
            return ['ok' => false, 'code' => 'email_in_use'];
        }
        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], 'id', IGNORE_MISSING);
        if (!$user) {
            return ['ok' => false, 'code' => 'user_missing'];
        }
        $upd = (object)['id' => $userid];
        foreach ($changes as $k => $v) {
            $upd->$k = trim((string)$v);
        }
        self::$applying = true;
        try {
            user_update_user($upd, false, true);
        } catch (\Throwable $e) {
            return ['ok' => false, 'code' => 'write_failed'];
        } finally {
            self::$applying = false;
        }
        return ['ok' => true, 'code' => 'ok'];
    }

    /**
     * Whether the signed-in user may edit shared profile fields now (D6 + TM-down rule).
     *
     * @return array{ok:bool,reason:string} reason is a lang key suffix for bridge_edit_*
     */
    public static function edit_state(\stdClass $user): array {
        if (!config::bridge_enabled()) {
            return ['ok' => false, 'reason' => 'off'];
        }
        $link = idlink::get_by_aicc((int)$user->id);
        if (!$link || $link->status !== idlink::STATUS_ACTIVE) {
            return ['ok' => false, 'reason' => 'notintegrated'];
        }
        if (self::link_fields($link) === null || idlink::has_flag($link, idlink::FLAG_UNREGISTERED)) {
            return ['ok' => false, 'reason' => 'notsynced'];
        }
        if (!client::peer_reachable_cached()) {
            return ['ok' => false, 'reason' => 'peerdown'];
        }
        return ['ok' => true, 'reason' => ''];
    }

    /**
     * D6: integrated instructor edits own shared profile. TM first, then local.
     *
     * @return array{ok:bool,error?:string}
     */
    public static function edit_own(\stdClass $user, array $input): array {
        $state = self::edit_state($user);
        if (!$state['ok']) {
            return ['ok' => false, 'error' => 'bridge_edit_' . $state['reason']];
        }
        $link = idlink::get_by_aicc((int)$user->id);
        $current = self::user_fields($user);
        $new = self::normalize($input);
        $changes = [];
        foreach (self::FIELDS as $f) {
            if (!self::same($f, $new[$f], $current[$f])) {
                $changes[$f] = $new[$f];
            }
        }
        if (empty($changes)) {
            return ['ok' => true];
        }
        $reason = self::validate($changes);
        if ($reason !== '') {
            return ['ok' => false, 'error' => 'bridge_edit_' . $reason];
        }
        if (isset($changes['email']) && self::email_in_use((int)$user->id, $changes['email'])) {
            return ['ok' => false, 'error' => 'bridge_edit_email_in_use'];
        }
        $locked = self::fetch_locked_fields($link);
        $blocked = [];
        foreach (array_keys($changes) as $f) {
            if (in_array($f, $locked, true)) {
                $blocked[] = $f;
                unset($changes[$f]);
            }
        }
        if (empty($changes)) {
            return ['ok' => false, 'error' => 'bridge_edit_field_locked'];
        }
        $r = self::push($link, $changes, (int)$user->id);
        if (!$r['ok']) {
            bridge_sync::log('profile_edit', $r['code'] === 'uncertain' ? 'uncertain' : 'fail', [
                'code' => $r['code'], 'opid' => $r['opid'], 'parent_userid' => $link->parent_userid,
                'fields' => implode(',', array_keys($changes)), 'detail' => $r['message'],
            ], (int)$user->id);
            return ['ok' => false, 'error' => self::error_key($r['code'], $r['message'])];
        }
        $refused = self::refused_fields($r['data'] ?? []);
        foreach ($refused as $f) {
            unset($changes[$f]);
        }
        if (empty($changes)) {
            return ['ok' => false, 'error' => 'bridge_edit_field_locked'];
        }
        $local = self::apply_local((int)$user->id, $changes);
        if (!$local['ok']) {
            // TM committed, AICC did not: queue "apply what TM already holds" and let drift repair the rest.
            foreach ($changes as $f => $v) {
                pending::enqueue((int)$link->parent_userid, (int)$user->id, $f, $v, (string)$r['opid'],
                    (string)$r['versions'][$f], 'aicc');
            }
            bridge_sync::log('profile_edit', 'uncertain', [
                'code' => 'local_write_failed', 'opid' => $r['opid'], 'parent_userid' => $link->parent_userid,
            ], (int)$user->id);
            return ['ok' => false, 'error' => 'bridge_edit_uncertain'];
        }
        self::record_sync($link, array_merge($current, $changes), $r['versions']);
        bridge_sync::log('profile_edit', 'ok', [
            'opid' => $r['opid'], 'parent_userid' => $link->parent_userid, 'fields' => implode(',', array_keys($changes)),
            'refused' => implode(',', array_merge($blocked, $refused)),
        ], (int)$user->id);
        if ($blocked || $refused) {
            return ['ok' => false, 'error' => 'bridge_edit_field_locked'];
        }
        return ['ok' => true];
    }

    /**
     * Push changes to TM (immediate; same opid retried once on transport failure).
     * Result is the client result plus `versions` (field => version TM assigned).
     *
     * @param array $changes field => new value
     * @param array|null $baseversions override of base versions (drift repair)
     * @return array
     */
    public static function push(\stdClass $link, array $changes, int $actoruserid = 0, ?array $baseversions = null): array {
        $base = $baseversions === null ? self::link_versions($link) : $baseversions;
        $now = time();
        $changedat = [];
        $basesent = [];
        foreach (array_keys($changes) as $f) {
            $changedat[$f] = $now;
            $basesent[$f] = (int)($base[$f] ?? 0);
        }
        $r = client::call('profile/update', [
            'source_site' => config::SITE_ID,
            'parent_userid' => (int)$link->parent_userid,
            'aicc_userid' => (int)$link->aicc_userid,
            'fields' => $changes,
            'changed_at' => $changedat,
            'base_versions' => $basesent,
        ], ['retry_same_opid' => true]);
        $versions = [];
        if ($r['ok']) {
            $given = self::clean_versions($r['data']['versions'] ?? []);
            foreach (array_keys($changes) as $f) {
                $versions[$f] = $given[$f] ?? $now;
            }
        }
        $r['versions'] = $versions;
        return $r;
    }

    /**
     * Locked shared fields reported by TM profile/get. Unknown names are ignored.
     * If TM cannot be asked, every shared field is treated as locked.
     *
     * @return string[]
     */
    public static function fetch_locked_fields(\stdClass $link): array {
        $r = client::call('profile/get', ['parent_userid' => (int)$link->parent_userid]);
        if (empty($r['ok'])) {
            return self::FIELDS;
        }
        return self::clean_locked_fields($r['data']['locked_fields'] ?? []);
    }

    /**
     * @param mixed $raw
     * @return string[]
     */
    public static function clean_locked_fields($raw): array {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $f) {
            if (is_string($f) && in_array($f, self::FIELDS, true) && !in_array($f, $out, true)) {
                $out[] = $f;
            }
        }
        return $out;
    }

    /**
     * @param array $data profile/update success payload
     * @return string[]
     */
    public static function refused_fields(array $data): array {
        if (empty($data['refused']) || !is_array($data['refused'])) {
            return [];
        }
        return self::clean_locked_fields(array_keys($data['refused']));
    }

    public static function error_key(string $code, string $detail = ''): string {
        switch ($code) {
            case 'conflict':
                if ($detail === 'email_in_use') {
                    return 'bridge_edit_email_in_use';
                }
                return $detail === 'field_locked' ? 'bridge_edit_field_locked' : 'bridge_edit_conflict';
            case 'uncertain':
                return 'bridge_edit_uncertain';
            case 'validation':
                return 'bridge_edit_validation';
            case 'peer_disabled':
            case 'peer_unreachable':
            case 'not_configured':
                return 'bridge_edit_peerdown';
            case 'rate_limited':
                return 'bridge_edit_rate_limited';
            default:
                return 'bridge_edit_failed';
        }
    }

    /**
     * Observer entry (core\event\user_updated). Never throws.
     * Order: integrity (username/password/auth) -> profile push/revert.
     */
    public static function on_user_updated(int $userid): void {
        global $DB;
        if (self::$applying || $userid <= 1) {
            return;
        }
        $link = idlink::get_by_aicc($userid);
        if (!$link || !in_array($link->status, [idlink::STATUS_ACTIVE, idlink::STATUS_REVOKED], true)) {
            return;
        }
        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], '*', IGNORE_MISSING);
        if (!$user) {
            return;
        }
        integrity::enforce($link, $user);

        if ($link->status !== idlink::STATUS_ACTIVE || !config::bridge_enabled()
                || idlink::has_flag($link, idlink::FLAG_UNREGISTERED)) {
            return;
        }
        $last = self::link_fields($link);
        if ($last === null) {
            return;
        }
        $now = self::user_fields($user);
        $changes = [];
        foreach (self::FIELDS as $f) {
            if (!self::same($f, $now[$f], $last[$f])) {
                $changes[$f] = $now[$f];
            }
        }
        if (empty($changes)) {
            return;
        }
        $reason = self::validate($changes);
        $r = $reason === '' ? self::push($link, $changes, $userid)
            : ['ok' => false, 'code' => 'validation', 'opid' => '', 'message' => $reason, 'versions' => []];
        if ($r['ok']) {
            $refused = self::refused_fields($r['data'] ?? []);
            if ($refused) {
                $revert = [];
                foreach ($refused as $f) {
                    if (isset($last[$f])) {
                        $revert[$f] = $last[$f];
                    }
                    unset($now[$f], $changes[$f]);
                }
                if ($revert) {
                    self::apply_local($userid, $revert);
                }
            }
            if ($changes) {
                self::record_sync($link, array_merge($last, $changes), $r['versions']);
            }
            bridge_sync::log('profile_push', $refused ? 'fail' : 'ok', [
                'opid' => $r['opid'], 'parent_userid' => $link->parent_userid,
                'fields' => implode(',', array_keys($changes)),
                'refused' => implode(',', $refused),
            ], $userid);
            return;
        }
        // D1: TM down / uncertain / conflict => shared fields cannot change on AICC. Revert.
        $revert = [];
        foreach (array_keys($changes) as $f) {
            $revert[$f] = $last[$f];
        }
        $res = self::apply_local($userid, $revert);
        bridge_sync::log('profile_push', $r['code'] === 'uncertain' ? 'uncertain' : 'fail', [
            'code' => $r['code'], 'opid' => $r['opid'], 'parent_userid' => $link->parent_userid,
            'fields' => implode(',', array_keys($changes)),
            'detail' => $res['ok'] ? 'reverted' : 'revert_failed:' . $res['code'],
        ], $userid);
    }

    // ------------------------------------------------------------ TM -> AICC (pull / first link)

    /**
     * TM wins (D12 first link, seeded verification): write TM values over AICC and
     * adopt TM's versions. An email that collides locally is kept out and flagged.
     *
     * @param array $tmfields fields as returned by link/register or profile/get
     * @param array $tmversions versions as returned with them
     * @return array{ok:bool,code:string}
     */
    public static function adopt_tm(\stdClass $link, \stdClass $user, array $tmfields, array $tmversions): array {
        $t = self::normalize($tmfields);
        $a = self::user_fields($user);
        $changes = [];
        foreach (self::FIELDS as $f) {
            if ($t[$f] !== '' && !self::same($f, $t[$f], $a[$f])) {
                $changes[$f] = $t[$f];
            }
        }
        $synced = $a;
        if (!empty($changes)) {
            if (isset($changes['email']) && self::email_in_use((int)$user->id, $changes['email'])) {
                unset($changes['email']);
                idlink::add_flag($link, idlink::FLAG_EMAIL_CONFLICT);
                pending::dead_letter((int)$link->parent_userid, (int)$user->id, 'email', $t['email'],
                    crypto::new_opid(), 'email_in_use', 'tm');
            }
            $res = self::apply_local((int)$user->id, $changes);
            if (!$res['ok']) {
                return ['ok' => false, 'code' => $res['code']];
            }
            $synced = array_merge($a, $changes);
        }
        self::record_sync($link, $synced, $tmversions);
        return ['ok' => true, 'code' => 'ok'];
    }

    /**
     * Pull TM values and write them over AICC (profile/get + adopt_tm).
     *
     * @return array{ok:bool,code:string}
     */
    public static function initial_sync(\stdClass $link): array {
        global $DB;
        $user = $DB->get_record('user', ['id' => $link->aicc_userid, 'deleted' => 0], '*', IGNORE_MISSING);
        if (!$user) {
            return ['ok' => false, 'code' => 'user_missing'];
        }
        $r = client::call('profile/get', ['parent_userid' => (int)$link->parent_userid]);
        if (!$r['ok']) {
            return ['ok' => false, 'code' => $r['code']];
        }
        return self::adopt_tm($link, $user, (array)($r['data']['fields'] ?? []),
            self::clean_versions($r['data']['versions'] ?? []));
    }

    /**
     * Low-cost drift check for one link (SYNC_DESIGN section 6). Per field:
     *  - TM changed, AICC unchanged since last sync  -> apply TM value
     *  - AICC changed, TM unchanged                  -> push AICC value
     *  - both changed and different                  -> dead letter (human)
     *
     * @return string in_sync|repaired|conflict|skipped
     */
    public static function reconcile(\stdClass $link): string {
        global $DB;
        $user = $DB->get_record('user', ['id' => $link->aicc_userid, 'deleted' => 0], '*', IGNORE_MISSING);
        if (!$user) {
            return 'skipped';
        }
        $r = client::call('profile/get', ['parent_userid' => (int)$link->parent_userid]);
        if (!$r['ok']) {
            return 'skipped';
        }
        idlink::update($link, ['drift_checked' => time()]);
        $tmfields = (array)($r['data']['fields'] ?? []);
        $tmver = self::clean_versions($r['data']['versions'] ?? []);
        $a = self::user_fields($user);
        $t = self::normalize($tmfields);
        $l = self::link_fields($link);
        if ($l === null) {
            $res = self::adopt_tm($link, $user, $tmfields, $tmver);
            return $res['ok'] ? 'repaired' : 'skipped';
        }
        $toapply = [];
        $topush = [];
        $conflicts = [];
        $agreed = $l;
        $vers = [];
        foreach (self::FIELDS as $f) {
            if (self::same($f, $a[$f], $t[$f])) {
                $agreed[$f] = $a[$f];
                if (isset($tmver[$f])) {
                    $vers[$f] = $tmver[$f];
                }
                continue;
            }
            $aichanged = !self::same($f, $a[$f], $l[$f]);
            $tmchanged = !self::same($f, $t[$f], $l[$f]);
            if ($tmchanged && !$aichanged && $t[$f] !== '') {
                $toapply[$f] = $t[$f];
            } else if ($aichanged && !$tmchanged) {
                $topush[$f] = $a[$f];
            } else if ($aichanged && $tmchanged) {
                $conflicts[$f] = $t[$f];
            }
        }
        $state = (empty($toapply) && empty($topush) && empty($conflicts)) ? 'in_sync' : 'repaired';
        foreach ($conflicts as $f => $tv) {
            pending::dead_letter((int)$link->parent_userid, (int)$user->id, $f, $tv, crypto::new_opid(), 'drift_conflict', 'tm');
            $state = 'conflict';
        }
        if (!empty($toapply)) {
            if (isset($toapply['email']) && self::email_in_use((int)$user->id, $toapply['email'])) {
                pending::dead_letter((int)$link->parent_userid, (int)$user->id, 'email', $toapply['email'],
                    crypto::new_opid(), 'email_in_use', 'tm');
                unset($toapply['email']);
                $state = 'conflict';
            }
            if (!empty($toapply)) {
                $res = self::apply_local((int)$user->id, $toapply);
                if ($res['ok']) {
                    $agreed = array_merge($agreed, $toapply);
                    foreach (array_keys($toapply) as $f) {
                        if (isset($tmver[$f])) {
                            $vers[$f] = $tmver[$f];
                        }
                    }
                } else {
                    $state = 'conflict';
                }
            }
        }
        if (!empty($topush)) {
            $p = self::push($link, $topush, 0, $tmver);
            if ($p['ok']) {
                $agreed = array_merge($agreed, $topush);
                $vers = array_merge($vers, $p['versions']);
            }
        }
        self::record_sync($link, $agreed, $vers);
        bridge_sync::log('drift_check', $state === 'conflict' ? 'conflict' : 'ok', [
            'detail' => $state, 'parent_userid' => $link->parent_userid,
        ], (int)$user->id);
        return $state;
    }

    // ------------------------------------------------------------ TM -> AICC (inbound route)

    /**
     * Validate and normalise one inbound value (mirror of the TM rules).
     *
     * @throws bridge_exception
     */
    public static function validate_value(string $field, $value, int $userid): string {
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
            if (self::email_in_use($userid, $value)) {
                throw new bridge_exception(bridge_exception::CONFLICT, 'email_in_use');
            }
        } else if ($value !== clean_param($value, PARAM_NOTAGS)) {
            throw new bridge_exception(bridge_exception::VALIDATION, $field);
        }
        return $value;
    }

    /**
     * Apply a TM-originated write to the AICC user (all-or-nothing validation first).
     * Conflict rules (D10), same set the TM side uses against us:
     *   aicc_unsynced_change | stale_base_version | stale_change | email_in_use
     *
     * @param array $fields field => new value
     * @param array $changedat field => unix ts of the TM change
     * @param array $baseversions field => version TM based its edit on
     * @return array{applied:string[],versions:array<string,int>}
     * @throws bridge_exception
     */
    public static function apply_inbound(\stdClass $link, \stdClass $user, array $fields, array $changedat,
            array $baseversions): array {
        if (empty($fields)) {
            throw new bridge_exception(bridge_exception::VALIDATION, 'fields');
        }
        $last = self::link_fields($link);
        if ($last === null) {
            throw new bridge_exception(bridge_exception::CONFLICT, 'aicc_not_synced');
        }
        $current = self::user_fields($user);
        $now = time();
        $updates = [];
        $vers = [];
        foreach ($fields as $f => $v) {
            if (!is_string($f) || !in_array($f, self::FIELDS, true)) {
                throw new bridge_exception(bridge_exception::VALIDATION, 'field');
            }
            $norm = self::validate_value($f, $v, (int)$user->id);
            if (!self::same($f, $current[$f], $last[$f])) {
                throw new bridge_exception(bridge_exception::CONFLICT, 'aicc_unsynced_change');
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
            if (!self::same($f, $norm, $current[$f])) {
                $updates[$f] = $norm;
            }
            $vers[$f] = $ver;
        }
        if (!empty($updates)) {
            $res = self::apply_local((int)$user->id, $updates);
            if (!$res['ok']) {
                throw new bridge_exception(
                    $res['code'] === 'email_in_use' ? bridge_exception::CONFLICT : bridge_exception::UNCERTAIN,
                    $res['code']
                );
            }
        }
        self::record_sync($link, array_merge($current, $updates), $vers);
        pending::supersede((int)$link->parent_userid, array_keys($vers));
        return ['applied' => array_keys($vers), 'versions' => $vers];
    }
}
