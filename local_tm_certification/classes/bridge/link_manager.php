<?php
/**
 * First-login linking / provisioning (IDENTITY_DESIGN section 2) and seeded-link verification.
 *
 * Order of resolution for a verified TM instructor identity:
 *  1. existing idlink (parent_userid) -> use it (status gates apply)
 *  2. reliable local_tm_cert_mig_map user row (sourceid == parent_userid)
 *  3. username/email already used by a different AICC user -> `conflict`
 *     (D13: never auto-merge, never create a second conflicting account)
 *  4. otherwise create a new AICC account (non-examinee path, no candidate id)
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

use local_tm_certification\event\bridge_sync;

defined('MOODLE_INTERNAL') || die();

class link_manager {

    /**
     * Resolve (link / create) the AICC user for a TM instructor who just authenticated
     * at TM (redeemed SSO ticket) or whose password TM just verified.
     *
     * Only parent_userid is trusted from the caller; username, entitlement and the
     * profile are fetched from TM over the signed channel.
     *
     * @param array $identity parent_userid (int), link_source? (sso|password)
     * @return array{ok:bool,code:string,user:?\stdClass,created:bool}
     */
    public static function resolve(array $identity): array {
        global $DB;
        $deny = static function (string $code) {
            return ['ok' => false, 'code' => $code, 'user' => null, 'created' => false];
        };
        $parentid = (int)($identity['parent_userid'] ?? 0);
        $source = (string)($identity['link_source'] ?? idlink::SOURCE_SSO);
        if ($parentid <= 0) {
            return $deny('validation');
        }
        $f = entitlement::fetch($parentid);
        if (!$f['ok']) {
            return $deny($f['transport'] ? client::CODE_UNREACHABLE : $f['code']);
        }
        $username = $f['username'];
        $link = idlink::get_by_parent($parentid);
        if ($f['status'] === entitlement::DELETED) {
            return $deny('deleted');
        }
        if ($f['status'] === entitlement::SUSPENDED) {
            return $deny('suspended');
        }
        if ($f['status'] !== entitlement::ACTIVE) {
            // Not a system instructor at TM: identity may exist but never gets AICC instructor access.
            if ($link) {
                entitlement::persist($link, $f);
            }
            return $deny('not_entitled');
        }
        if ($username === '' || clean_param($username, PARAM_USERNAME) !== $username) {
            return $deny('validation');
        }

        $created = false;
        if (!$link) {
            $made = self::link_new($parentid, $username, $source, $created);
            if (isset($made['code'])) {
                return $deny($made['code']);
            }
            $link = $made['link'];
        }

        // A mig_map-seeded link whose identity TM just proved (username matches, instructor) can go live now.
        if ($link->status === idlink::STATUS_PENDING_ADMIN && idlink::has_flag($link, idlink::FLAG_MIG_SEEDED)
                && !idlink::has_flag($link, idlink::FLAG_ROLE_ASYMMETRIC)
                && \core_text::strtolower((string)$link->username_at_link) === $username) {
            $link = idlink::add_flag($link, idlink::FLAG_PEER_VERIFIED | idlink::FLAG_UNREGISTERED);
            $act = self::activate($link, $f);
            if (!$act['ok'] && $act['code'] === 'conflict') {
                return $deny('conflict');
            }
            $link = idlink::get_by_parent($parentid);
        }

        // Existing / new link gates.
        if ($link->status === idlink::STATUS_CONFLICT || $link->status === idlink::STATUS_PENDING_ADMIN) {
            return $deny($link->status === idlink::STATUS_CONFLICT ? 'conflict' : 'pending_admin');
        }
        if ($link->status === idlink::STATUS_DELETED_PARENT) {
            return $deny('deleted');
        }
        $user = $DB->get_record('user', ['id' => $link->aicc_userid, 'deleted' => 0], '*', IGNORE_MISSING);
        if (!$user) {
            idlink::set_status($link, idlink::STATUS_CONFLICT, 'aicc user missing');
            return $deny('conflict');
        }
        if (\core_text::strtolower((string)$user->username) !== $username
                || \core_text::strtolower((string)$link->username_at_link) !== $username) {
            // Username is immutable for integrated accounts; a mismatch means a different person/account.
            idlink::set_status($link, idlink::STATUS_CONFLICT, 'username mismatch');
            bridge_sync::log('sso_redeem', 'conflict', ['code' => 'username_mismatch', 'parent_userid' => $parentid],
                (int)$user->id);
            return $deny('conflict');
        }
        if (!empty($user->suspended)) {
            return $deny('suspended');
        }

        // Entitlement is active (peer said so just now): restore a revoked link, persist.
        $link = entitlement::persist($link, $f);
        if ($link->status !== idlink::STATUS_ACTIVE) {
            return $deny($link->status === idlink::STATUS_REVOKED ? 'revoked' : 'conflict');
        }
        if (idlink::has_flag($link, idlink::FLAG_UNREGISTERED)) {
            $fin = self::finalize($link, false, $source);
            if (!$fin['ok'] && $fin['code'] === 'conflict') {
                return $deny('conflict');
            }
            // Other failures (peer hiccup): TM just authenticated this person; the 5-minute task retries.
            $link = idlink::get_by_parent($parentid);
        }
        self::ensure_credentials_policy($link, $user);
        $user = $DB->get_record('user', ['id' => $user->id], '*', MUST_EXIST);
        return ['ok' => true, 'code' => 'ok', 'user' => $user, 'created' => $created];
    }

    /**
     * Create the link (and the AICC user when there is no safe existing one).
     * The link starts active + FLAG_UNREGISTERED; {@see finalize()} tells TM.
     *
     * @param bool $created set true when a new AICC user was created
     * @return array {link:\stdClass} or {code:string}
     */
    private static function link_new(int $parentid, string $username, string $source, bool &$created): array {
        global $DB, $CFG;

        // Step 2: reliable migration mapping.
        if ($DB->get_manager()->table_exists('local_tm_cert_mig_map')) {
            $maps = $DB->get_records('local_tm_cert_mig_map', ['entitytype' => 'user', 'sourceid' => $parentid]);
            if (count($maps) === 1) {
                $map = reset($maps);
                $dupe = $DB->count_records('local_tm_cert_mig_map', ['entitytype' => 'user', 'targetid' => $map->targetid]);
                $target = $DB->get_record('user', ['id' => (int)$map->targetid, 'deleted' => 0], '*', IGNORE_MISSING);
                if ($dupe === 1 && $target && \core_text::strtolower((string)$target->username) === $username
                        && !idlink::get_by_aicc((int)$target->id)) {
                    $link = self::create_row($parentid, (int)$target->id, idlink::STATUS_ACTIVE, idlink::SOURCE_MIG_MAP,
                        idlink::FLAG_PEER_VERIFIED | idlink::FLAG_UNREGISTERED, (string)$target->username,
                        'linked from mig_map at first login');
                    if ($link === null) {
                        return ['code' => 'conflict'];
                    }
                    bridge_sync::log('link', 'ok', ['detail' => 'mig_map', 'parent_userid' => $parentid], (int)$target->id);
                    return ['link' => $link];
                }
            }
        }

        // Step 3: conflicts with other local accounts => stop (D13).
        $byname = $DB->get_record('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id], '*', IGNORE_MISSING);
        if ($byname) {
            self::create_row($parentid, (int)$byname->id, idlink::STATUS_CONFLICT, idlink::SOURCE_SSO, 0,
                $username, 'username already exists without a reliable id mapping');
            bridge_sync::log('link', 'conflict', ['code' => 'username_exists', 'parent_userid' => $parentid], (int)$byname->id);
            return ['code' => 'conflict'];
        }

        // Profile for the new account comes from TM (D12: TM wins).
        $pr = client::call('profile/get', ['parent_userid' => $parentid]);
        if (!$pr['ok']) {
            return ['code' => $pr['transport'] ? client::CODE_UNREACHABLE : 'validation'];
        }
        $p = profile_sync::normalize((array)($pr['data']['fields'] ?? []));
        if ($p['email'] !== '' && profile_sync::email_in_use(0, $p['email'])) {
            self::create_row($parentid, 0, idlink::STATUS_CONFLICT, idlink::SOURCE_SSO, 0, $username,
                'email already used by another AICC account');
            bridge_sync::log('link', 'conflict', ['code' => 'email_exists', 'parent_userid' => $parentid]);
            return ['code' => 'conflict'];
        }
        if (profile_sync::validate($p) !== '') {
            return ['code' => 'validation'];
        }

        // Step 4: create a new AICC instructor account.
        $user = self::create_user($p, $username);
        $link = self::create_row($parentid, (int)$user->id, idlink::STATUS_ACTIVE, $source === idlink::SOURCE_PASSWORD
            ? idlink::SOURCE_PASSWORD : idlink::SOURCE_SSO,
            idlink::FLAG_PEER_VERIFIED | idlink::FLAG_CREATED_BY_BRIDGE | idlink::FLAG_UNREGISTERED, $username,
            'created at first login');
        if ($link === null) {
            return ['code' => 'conflict'];
        }
        entitlement::grant_instructor_role((int)$user->id);
        $created = true;
        bridge_sync::log('provision', 'ok', ['parent_userid' => $parentid], (int)$user->id);
        return ['link' => $link];
    }

    /**
     * Tell TM about the pair (link/register) and adopt TM's profile + versions (TM wins, D12).
     *
     * @param bool $promote set status active (seeded verification / admin approval)
     * @return array{ok:bool,code:string,transport:bool}
     */
    public static function finalize(\stdClass $link, bool $promote = false, string $source = ''): array {
        global $DB;
        $user = $DB->get_record('user', ['id' => $link->aicc_userid, 'deleted' => 0], '*', IGNORE_MISSING);
        if (!$user) {
            return ['ok' => false, 'code' => 'user_missing', 'transport' => false];
        }
        $src = $source !== '' ? $source : (string)$link->link_source;
        if (!in_array($src, [idlink::SOURCE_SSO, idlink::SOURCE_PASSWORD, idlink::SOURCE_MIG_MAP, idlink::SOURCE_ADMIN], true)) {
            $src = idlink::SOURCE_SSO;
        }
        $r = client::call('link/register', [
            'parent_userid' => (int)$link->parent_userid,
            'aicc_userid' => (int)$link->aicc_userid,
            'username' => (string)$link->username_at_link,
            'link_source' => $src,
        ], ['retry_same_opid' => true]);
        if (!$r['ok']) {
            bridge_sync::log('link_register', $r['code'] === 'conflict' ? 'conflict' : 'fail', [
                'code' => $r['code'], 'detail' => $r['message'], 'opid' => $r['opid'],
                'parent_userid' => $link->parent_userid,
            ], (int)$link->aicc_userid);
            if ($r['code'] === 'conflict') {
                // link_exists_*, aicc_userid_linked_elsewhere, username_mismatch ...: never auto-merge (D13).
                idlink::set_status($link, idlink::STATUS_CONFLICT, 'peer refused link: ' . $r['message']);
                return ['ok' => false, 'code' => 'conflict', 'transport' => false];
            }
            $code = $r['code'] === 'auth_fail' ? 'not_entitled' : $r['code'];
            return ['ok' => false, 'code' => $code, 'transport' => $r['transport'] || $r['code'] === 'uncertain'];
        }
        $peerusername = \core_text::strtolower((string)($r['data']['username_at_link'] ?? ''));
        if ($peerusername !== '' && $peerusername !== \core_text::strtolower((string)$link->username_at_link)) {
            idlink::set_status($link, idlink::STATUS_CONFLICT, 'peer username_at_link differs');
            return ['ok' => false, 'code' => 'conflict', 'transport' => false];
        }
        $link = idlink::clear_flag($link, idlink::FLAG_UNREGISTERED);
        if ($promote) {
            $link = idlink::update($link, [
                'status' => idlink::STATUS_ACTIVE,
                'ent_status' => entitlement::ACTIVE,
                'ent_checked' => time(),
                'note' => 'verified and registered with peer',
            ]);
        }
        $ad = profile_sync::adopt_tm($link, $user, (array)($r['data']['fields'] ?? []),
            profile_sync::clean_versions($r['data']['versions'] ?? []));
        bridge_sync::log('link_register', 'ok', ['opid' => $r['opid'], 'parent_userid' => $link->parent_userid,
            'detail' => $ad['ok'] ? 'registered' : 'registered_profile_pending:' . $ad['code']], (int)$link->aicc_userid);
        return ['ok' => true, 'code' => 'ok', 'transport' => false];
    }
    /**
     * @return \stdClass|null null when another request created the same link first
     */
    private static function create_row(int $parentid, int $aiccid, string $status, string $source, int $flags,
            string $username, string $note) {
        try {
            return idlink::create([
                'parent_userid' => $parentid,
                'aicc_userid' => $aiccid,
                'status' => $status,
                'link_source' => $source,
                'flags' => $flags,
                'username_at_link' => $username,
                'note' => substr($note, 0, 255),
            ]);
        } catch (\dml_exception $e) {
            return null;
        }
    }

    /**
     * New Moodle user for a TM instructor. No local valid password; auth is
     * tm_instructor when installed, otherwise nologin until the plugin exists.
     */
    private static function create_user(array $identity, string $username): \stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/user/lib.php');
        $auth = config::auth_plugin_installed() ? config::AUTH_NAME : 'nologin';
        $u = (object)[
            'username' => $username,
            'auth' => $auth,
            'password' => AUTH_PASSWORD_NOT_CACHED,
            'firstname' => trim((string)$identity['firstname']),
            'lastname' => trim((string)$identity['lastname']),
            'email' => trim((string)$identity['email']),
            'confirmed' => 1,
            'mnethostid' => $CFG->mnet_localhost_id,
            'lang' => 'zh_tw',
        ];
        $id = user_create_user($u, false, true);
        return \core_user::get_user($id, '*', MUST_EXIST);
    }

    /**
     * D3 + D8 on an existing account: tm_instructor auth when available, never a
     * local valid password, and drop any local password backup (it must never
     * be restored for integrated users).
     */
    public static function ensure_credentials_policy(\stdClass $link, \stdClass $user): void {
        global $DB;
        require_once(__DIR__ . '/../enrolment_manager.php');
        if (config::auth_plugin_installed()) {
            $changes = [];
            if ((string)$user->auth !== config::AUTH_NAME) {
                $changes['auth'] = config::AUTH_NAME;
            }
            if ((string)$user->password !== AUTH_PASSWORD_NOT_CACHED) {
                $changes['password'] = AUTH_PASSWORD_NOT_CACHED;
            }
            if (!empty($changes)) {
                foreach ($changes as $field => $value) {
                    $DB->set_field('user', $field, $value, ['id' => $user->id]);
                }
                bridge_sync::log('auth_convert', 'ok', ['parent_userid' => $link->parent_userid], (int)$user->id);
            }
            if (idlink::has_flag($link, idlink::FLAG_AUTH_DRIFT)) {
                idlink::clear_flag($link, idlink::FLAG_AUTH_DRIFT);
            }
        } else if (!idlink::has_flag($link, idlink::FLAG_AUTH_DRIFT)) {
            idlink::add_flag($link, idlink::FLAG_AUTH_DRIFT);
        }
        \local_tm_certification\enrolment_manager::discard_password_backup((int)$user->id);
    }

    /**
     * Verify mig_map-seeded links against the peer and promote or flag them.
     *
     * - username matches + system instructor  -> link/register at TM, then active (+ TM profile, auth policy)
     * - username matches + NOT instructor     -> stays pending_admin, FLAG_ROLE_ASYMMETRIC
     * - username differs                      -> conflict
     * - parent deleted                        -> deleted_parent
     *
     * @return array{checked:int,activated:int,asymmetric:int,conflict:int,deleted:int,skipped:int}
     */
    public static function verify_seeded(int $limit = 100): array {
        global $DB;
        $report = ['checked' => 0, 'activated' => 0, 'asymmetric' => 0, 'conflict' => 0, 'deleted' => 0, 'skipped' => 0];
        $rows = $DB->get_records_select(
            idlink::TABLE,
            'status = ? AND ' . $DB->sql_bitand('flags', (int)idlink::FLAG_MIG_SEEDED) . ' <> 0 AND '
                . $DB->sql_bitand('flags', (int)idlink::FLAG_PEER_VERIFIED) . ' = 0',
            [idlink::STATUS_PENDING_ADMIN],
            'id ASC',
            '*',
            0,
            $limit
        );
        foreach ($rows as $link) {
            $report['checked']++;
            $f = entitlement::fetch((int)$link->parent_userid);
            if (!$f['ok']) {
                $report['skipped']++;
                if ($f['transport']) {
                    break;
                }
                continue;
            }
            if ($f['status'] === entitlement::DELETED) {
                idlink::set_status($link, idlink::STATUS_DELETED_PARENT, 'parent account missing/deleted');
                $report['deleted']++;
                continue;
            }
            if ($f['username'] === '' || $f['username'] !== \core_text::strtolower((string)$link->username_at_link)) {
                idlink::set_status($link, idlink::STATUS_CONFLICT, 'peer username does not match mig_map');
                $report['conflict']++;
                bridge_sync::log('verify_seed', 'conflict', ['code' => 'username_mismatch',
                    'parent_userid' => $link->parent_userid], (int)$link->aicc_userid);
                continue;
            }
            $link = idlink::add_flag($link, idlink::FLAG_PEER_VERIFIED);
            if ($f['status'] !== entitlement::ACTIVE) {
                idlink::add_flag($link, idlink::FLAG_ROLE_ASYMMETRIC);
                idlink::update($link, ['ent_status' => $f['status'], 'ent_checked' => time(),
                    'note' => 'identity verified; peer has no system instructor role - Admin decision required']);
                $report['asymmetric']++;
                bridge_sync::log('verify_seed', 'info', ['code' => 'role_asymmetric',
                    'parent_userid' => $link->parent_userid], (int)$link->aicc_userid);
                continue;
            }
            $res = self::activate($link, $f);
            if ($res['ok']) {
                $report['activated']++;
            } else if ($res['code'] === 'conflict') {
                $report['conflict']++;
            } else {
                $report['skipped']++;
                if ($res['transport']) {
                    break;
                }
            }
        }
        return $report;
    }

    /**
     * Promote a verified link to active (shared by seeded verification and Admin approval):
     * register at TM first; the link only becomes active when TM accepted the pair.
     *
     * @return array{ok:bool,code:string,transport:bool}
     */
    public static function activate(\stdClass $link, array $fetched): array {
        global $DB;
        $link = idlink::update($link, [
            'parent_auth' => $fetched['auth'] !== '' ? $fetched['auth'] : $link->parent_auth,
        ]);
        $res = self::finalize($link, true);
        if (!$res['ok']) {
            return $res;
        }
        $link = idlink::get_by_parent((int)$link->parent_userid);
        $user = $DB->get_record('user', ['id' => $link->aicc_userid, 'deleted' => 0], '*', IGNORE_MISSING);
        if ($user) {
            self::ensure_credentials_policy($link, $user);
        }
        bridge_sync::log('link', 'ok', ['detail' => 'activated', 'parent_userid' => $link->parent_userid],
            (int)$link->aicc_userid);
        return $res;
    }

    /**
     * Admin approves a pending_admin / conflict link. Peer must still confirm identity + username.
     *
     * @return array{ok:bool,code:string}
     */
    public static function admin_approve(int $linkid): array {
        global $DB;
        $link = $DB->get_record(idlink::TABLE, ['id' => $linkid], '*', IGNORE_MISSING);
        if (!$link || !in_array($link->status, [idlink::STATUS_PENDING_ADMIN, idlink::STATUS_CONFLICT], true)
                || (int)$link->aicc_userid <= 1) {
            return ['ok' => false, 'code' => 'validation'];
        }
        $user = $DB->get_record('user', ['id' => $link->aicc_userid, 'deleted' => 0], '*', IGNORE_MISSING);
        if (!$user) {
            return ['ok' => false, 'code' => 'user_missing'];
        }
        $f = entitlement::fetch((int)$link->parent_userid);
        if (!$f['ok']) {
            return ['ok' => false, 'code' => $f['code']];
        }
        if ($f['status'] !== entitlement::ACTIVE) {
            return ['ok' => false, 'code' => 'not_entitled'];
        }
        if ($f['username'] === '' || $f['username'] !== \core_text::strtolower((string)$user->username)) {
            return ['ok' => false, 'code' => 'username_mismatch'];
        }
        $link = idlink::update($link, [
            'username_at_link' => (string)$user->username,
            'link_source' => idlink::SOURCE_ADMIN,
            'flags' => ((int)$link->flags | idlink::FLAG_PEER_VERIFIED | idlink::FLAG_UNREGISTERED)
                & ~idlink::FLAG_ROLE_ASYMMETRIC,
        ]);
        $res = self::activate($link, $f);
        if (!$res['ok']) {
            return ['ok' => false, 'code' => $res['code']];
        }
        entitlement::grant_instructor_role((int)$user->id);
        return ['ok' => true, 'code' => 'ok'];
    }
    public static function admin_reject(int $linkid): bool {
        global $DB;
        $link = $DB->get_record(idlink::TABLE, ['id' => $linkid], '*', IGNORE_MISSING);
        if (!$link || !in_array($link->status, [idlink::STATUS_PENDING_ADMIN, idlink::STATUS_CONFLICT], true)) {
            return false;
        }
        idlink::set_status($link, idlink::STATUS_REVOKED, 'rejected by admin');
        bridge_sync::log('link', 'info', ['detail' => 'rejected', 'parent_userid' => $link->parent_userid],
            (int)$link->aicc_userid);
        return true;
    }
}
