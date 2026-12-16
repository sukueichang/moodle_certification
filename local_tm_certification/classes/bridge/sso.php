<?php
/**
 * SSO ticket issue (TM Online Training side).
 *
 * Browser flow: AICC "instructor login" button -> GET
 *   {TM}/local/tm_certification/bridge/v1/index.php?route=sso/ticket&return=<AICC URL>&state=<opaque>
 * The user must hold a TM session AND the system-context roles_instruct entitlement. A short-lived (60 s),
 * purpose-bound, return-URL-bound ticket is appended to the (peer-origin-only) return URL. The AICC server redeems
 * it (sso/redeem on AICC) and must treat the `jti` as single-use. The ticket is a bearer credential: it is never
 * logged or stored here; only its `jti` is recorded for audit.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\bridge;

use local_tm_certification\event\bridge_activity;

defined('MOODLE_INTERNAL') || die();

class sso {

    public static function issue(): void {
        global $PAGE, $USER, $DB;

        $PAGE->set_url(new \moodle_url('/local/tm_certification/bridge/v1/index.php', ['route' => 'sso/ticket']));
        $PAGE->set_context(\context_system::instance());
        require_login(null, false);
        if (isguestuser()) {
            throw new \moodle_exception('bridge_sso_login_required', 'local_tm_certification');
        }

        if (!config::active()) {
            throw new \moodle_exception('bridge_sso_unavailable', 'local_tm_certification');
        }

        $return = optional_param('return', '', PARAM_RAW_TRIMMED);
        $state = optional_param('state', '', PARAM_RAW_TRIMMED);
        $returnurl = self::validate_return_url($return);
        if ($state !== '' && !preg_match('/^[A-Za-z0-9_.\-]{1,128}$/', $state)) {
            throw new \moodle_exception('bridge_sso_bad_return', 'local_tm_certification');
        }

        $user = $DB->get_record('user', ['id' => $USER->id, 'deleted' => 0]);
        if (!$user || !entitlement::is_entitled($user)) {
            bridge_activity::log('sso_ticket', 'not_entitled', (int)$USER->id);
            throw new \moodle_exception('bridge_sso_not_entitled', 'local_tm_certification');
        }
        // `sub` (user id) is the identity; `usr` must never carry a temporary rename of a linked account.
        if (entitlement::username_drifted($user)) {
            bridge_activity::log('sso_ticket', 'username_drift', (int)$user->id);
            throw new \moodle_exception('bridge_sso_username_reconciling', 'local_tm_certification');
        }

        $jti = signer::new_uuid();
        $ticket = signer::make_ticket(config::secret(), [
            'jti' => $jti,
            'sub' => (int)$user->id,
            'usr' => (string)$user->username,
            'ret' => hash('sha256', $returnurl),
        ]);

        $now = time();
        $DB->insert_record('local_tm_cert_bridge_opid', (object)[
            'nonce' => 'sso:' . $jti,
            'opid' => $jti,
            'route' => 'sso/ticket',
            'httpcode' => 302,
            'resultjson' => null,
            'timecreated' => $now,
            'timeexpire' => $now + signer::SSO_TTL + 2 * signer::WINDOW,
        ]);
        bridge_activity::log('sso_ticket', 'ok', (int)$user->id, $jti);

        $sep = strpos($returnurl, '?') === false ? '?' : '&';
        $target = $returnurl . $sep . 'ticket=' . rawurlencode($ticket);
        if ($state !== '') {
            $target .= '&state=' . rawurlencode($state);
        }
        redirect($target);
    }

    /**
     * Only https URLs inside the configured peer origin (prevents open redirect and ticket leakage).
     *
     * @throws \moodle_exception
     */
    public static function validate_return_url(string $url): string {
        $root = config::peer_root();
        $bad = new \moodle_exception('bridge_sso_bad_return', 'local_tm_certification');
        if ($url === '' || strlen($url) > 1024 || $root === '' || stripos($root, 'https://') !== 0) {
            throw $bad;
        }
        if (preg_match('/[\x00-\x20\x7F\\\\#]/', $url)) {
            throw $bad;
        }
        $u = parse_url($url);
        $r = parse_url($root);
        if (!$u || !$r || isset($u['user']) || isset($u['pass'])
                || strtolower($u['scheme'] ?? '') !== 'https'
                || strtolower($u['host'] ?? '') !== strtolower($r['host'] ?? '-')
                || (int)($u['port'] ?? 443) !== (int)($r['port'] ?? 443)) {
            throw $bad;
        }
        // Must stay under the configured peer path (sub-directory installs).
        $prefix = $root . '/';
        if (stripos($url, $prefix) !== 0) {
            throw $bad;
        }
        return $url;
    }
}
