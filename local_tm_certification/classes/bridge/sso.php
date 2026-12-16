<?php
/**
 * Browser SSO (TM Online Training -> AICC), "講師登入".
 *
 *   sso/start   (AICC)  anonymous browser; stores a one-time `state` in the session and
 *                       redirects to  {TM}/.../index.php?route=sso/ticket&return=<redeem URL>&state=<state>
 *   sso/ticket  (TM)    requires a TM login, answers 302 {return}&ticket=<ticket>&state=<state>
 *   sso/redeem  (AICC)  verifies state, ticket signature/expiry/return binding, consumes the jti
 *                       exactly once, asks TM for entitlement + profile, links/creates the AICC
 *                       user (link/register), then completes the Moodle login.
 *
 * Failures never reveal details: the browser is sent to the AICC login page with a short
 * `bridgeerr` code. The ticket is never logged. No password is involved at any point.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

use local_tm_certification\event\bridge_sync;

defined('MOODLE_INTERNAL') || die();

class sso {

    /** Seconds a started SSO attempt stays valid in the browser session. */
    public const STATE_TTL = 600;

    private static function setup_page(string $route): void {
        global $PAGE;
        $PAGE->set_url(new \moodle_url('/local/tm_certification/bridge/v1/index.php', ['route' => $route]));
        $PAGE->set_context(\context_system::instance());
    }

    /**
     * URL of the AICC login page (custom page when enabled, core otherwise) with a short error code.
     */
    public static function login_url(string $code = ''): \moodle_url {
        global $CFG;
        require_once($CFG->dirroot . '/local/tm_certification/classes/login_page_manager.php');
        $url = \local_tm_certification\login_page_manager::is_enabled()
            ? \local_tm_certification\login_page_manager::login_url()
            : new \moodle_url('/login/index.php');
        if ($code !== '') {
            $url->param('bridgeerr', $code);
        }
        return $url;
    }

    /**
     * Send the browser back to the login page with a short, safe error.
     *
     * The AICC custom login page renders `bridgeerr` itself. When the custom page is off, core
     * /login/index.php is used and ignores it, so the message is carried by a Moodle redirect
     * notification instead (no Core/Theme change).
     */
    public static function redirect_login_error(string $code): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/tm_certification/classes/login_page_manager.php');
        if (\local_tm_certification\login_page_manager::is_enabled()) {
            redirect(self::login_url($code));
        }
        $key = 'bridge_login_err_' . $code;
        $msg = get_string_manager()->string_exists($key, 'local_tm_certification')
            ? get_string($key, 'local_tm_certification')
            : get_string('bridge_login_err_failed', 'local_tm_certification');
        redirect(self::login_url(), $msg, null, \core\output\notification::NOTIFY_ERROR);
    }

    /**
     * True when the "講師登入" entry may be shown on the login page.
     */
    public static function entry_available(): bool {
        return config::bridge_enabled();
    }

    public static function start_url(): \moodle_url {
        return new \moodle_url('/local/tm_certification/bridge/v1/index.php', ['route' => 'sso/start']);
    }

    public static function start(): void {
        global $SESSION;
        self::setup_page('sso/start');
        if (isloggedin() && !isguestuser()) {
            redirect(new \moodle_url('/'));
        }
        if (!config::bridge_enabled()) {
            self::redirect_login_error('disabled');
        }
        $state = bin2hex(random_bytes(16));
        $SESSION->tm_bridge_sso = ['state' => $state, 'time' => time()];
        $target = config::endpoint_url('sso/ticket', [
            'return' => config::own_route_url('sso/redeem'),
            'state' => $state,
        ]);
        bridge_sync::log('sso_start', 'ok', []);
        redirect($target);
    }

    public static function redeem(): void {
        global $SESSION, $USER, $DB;
        self::setup_page('sso/redeem');

        $deny = static function (string $code, array $other = []): void {
            bridge_sync::log('sso_redeem', 'fail', ['code' => $code] + $other);
            self::redirect_login_error($code);
        };

        $ticket = optional_param('ticket', '', PARAM_RAW_TRIMMED);
        $state = optional_param('state', '', PARAM_RAW_TRIMMED);
        $started = isset($SESSION->tm_bridge_sso) && is_array($SESSION->tm_bridge_sso) ? $SESSION->tm_bridge_sso : null;
        unset($SESSION->tm_bridge_sso);

        if (!config::bridge_enabled()) {
            $deny('disabled');
        }
        if ($started === null || $state === '' || !hash_equals((string)$started['state'], $state)
                || (time() - (int)$started['time']) > self::STATE_TTL) {
            $deny('state');
        }
        $claims = crypto::parse_ticket(config::secret(), $ticket);
        if ($claims === null) {
            $deny('ticket');
        }
        // Ticket is bound to the exact return URL it was issued for.
        if (!hash_equals(hash('sha256', config::own_route_url('sso/redeem')), (string)($claims['ret'] ?? ''))) {
            $deny('ticket');
        }
        // Single use: a replayed or forwarded ticket is refused.
        if (!opid_store::claim_jti((string)$claims['jti'])) {
            $deny('ticket_used');
        }

        $parentid = (int)$claims['sub'];
        $res = service::provision(['parent_userid' => $parentid, 'link_source' => idlink::SOURCE_SSO]);
        if (!$res['ok']) {
            $deny(self::public_code($res['code']), ['parent_userid' => $parentid]);
        }
        $user = $res['user'];
        if (!$user || !empty($user->suspended) || !empty($user->deleted)) {
            $deny('suspended', ['parent_userid' => $parentid]);
        }
        // Defence in depth: the ticket's username claim must match the linked account.
        if (!empty($claims['usr']) && \core_text::strtolower((string)$claims['usr']) !== \core_text::strtolower((string)$user->username)) {
            $deny('conflict', ['parent_userid' => $parentid]);
        }

        $user = complete_user_login($user);
        if (method_exists('\core\session\manager', 'apply_concurrent_login_limit')) {
            \core\session\manager::apply_concurrent_login_limit($user->id, session_id());
        }
        bridge_sync::log('sso_redeem', 'ok', ['parent_userid' => $parentid, 'detail' => $res['created'] ? 'created' : 'linked'],
            (int)$user->id);

        $wants = !empty($SESSION->wantsurl) ? (string)$SESSION->wantsurl : '';
        $loginurl = self::login_url()->out(false);
        if ($wants !== '' && strpos($wants, $loginurl) !== 0) {
            redirect(new \moodle_url($wants));
        }
        $SESSION->wantsurl = null;
        redirect(\local_tm_certification\dashboard_helper::dashboard_landing_url());
    }

    /**
     * Map internal codes to the small public set shown on the login page.
     */
    public static function public_code(string $code): string {
        switch ($code) {
            case 'not_entitled':
            case 'revoked':
            case 'suspended':
            case 'deleted':
            case 'conflict':
            case 'pending_admin':
            case 'bridge_disabled':
            case 'peer_unreachable':
                return $code === 'bridge_disabled' ? 'disabled' : $code;
            default:
                return 'failed';
        }
    }
}
