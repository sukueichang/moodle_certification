<?php
/**
 * Instructor bridge settings (TM Online Training x AICC). AICC line.
 *
 * Single Admin decision: "enabled". Internally the bridge is active only when
 * the local switch is on AND the peer acknowledged the handshake (peer_ack).
 * The shared secret never leaves this class except for signing.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

defined('MOODLE_INTERNAL') || die();

class config {

    public const COMPONENT = 'local_tm_certification';

    public const CFG_PEER_URL = 'bridge_peer_url';
    public const CFG_SECRET = 'bridge_secret';
    public const CFG_ENABLED = 'bridge_enabled';
    public const CFG_PEER_ACK = 'bridge_peer_ack';
    public const CFG_INSTRUCTOR_ROLE = 'bridge_instructor_roleid';
    public const CFG_PEER_INFO = 'bridge_peer_info';
    public const CFG_HEALTH = 'bridge_health';

    /** Moodle auth plugin shortname that integrated instructors use (workstream C). */
    public const AUTH_NAME = 'tm_instructor';

    /** Site id sent in handshake / health. */
    public const SITE_ID = 'aicc';

    /** Seconds a cached entitlement may be reused for non-sensitive reads. */
    public const ENT_TTL = 600;

    /** Seconds between live revalidations for a logged-in instructor session. */
    public const SESSION_REVALIDATE_TTL = 900;

    /** Seconds a cached peer-health result is reused for UI decisions only. */
    public const HEALTH_TTL = 20;

    public static function peer_url(): string {
        return rtrim(trim((string)get_config(self::COMPONENT, self::CFG_PEER_URL)), '/');
    }

    public static function secret(): string {
        return (string)get_config(self::COMPONENT, self::CFG_SECRET);
    }

    public static function locally_enabled(): bool {
        return (int)get_config(self::COMPONENT, self::CFG_ENABLED) === 1;
    }

    public static function peer_ack(): bool {
        return (int)get_config(self::COMPONENT, self::CFG_PEER_ACK) === 1;
    }

    public static function is_configured(): bool {
        return self::peer_url() !== '' && self::secret() !== '' && self::peer_url_error(self::peer_url()) === '';
    }

    /**
     * True only when this site AND the peer agreed to run the bridge.
     * Every integrated behaviour must be gated by this.
     */
    public static function bridge_enabled(): bool {
        return self::locally_enabled() && self::peer_ack() && self::is_configured();
    }

    /**
     * @return string empty when valid, otherwise a lang string key (without component).
     */
    public static function peer_url_error(string $url): string {
        global $CFG;
        $url = trim($url);
        if ($url === '') {
            return 'bridge_err_peer_url_empty';
        }
        $parts = parse_url($url);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            return 'bridge_err_peer_url_invalid';
        }
        if (!empty($parts['user']) || !empty($parts['pass']) || !empty($parts['query']) || !empty($parts['fragment'])) {
            return 'bridge_err_peer_url_invalid';
        }
        $scheme = strtolower($parts['scheme']);
        if ($scheme === 'https') {
            return '';
        }
        if ($scheme === 'http' && !empty($CFG->local_tm_certification_bridge_allow_http)) {
            // Test rigs only: set in config.php. Never for production.
            return '';
        }
        return 'bridge_err_peer_url_https';
    }

    /**
     * Peer URL for a route (TM wire protocol v1, query form):
     *   {peer}/local/tm_certification/bridge/v1/index.php?route=<route>
     */
    public static function endpoint_url(string $route, array $params = []): string {
        $q = 'route=' . str_replace('%2F', '/', rawurlencode($route));
        foreach ($params as $k => $v) {
            $q .= '&' . rawurlencode((string)$k) . '=' . rawurlencode((string)$v);
        }
        return self::peer_url() . '/local/tm_certification/bridge/v1/index.php?' . $q;
    }

    /**
     * This site's own bridge URL for a route (used as SSO return URL).
     */
    public static function own_route_url(string $route): string {
        global $CFG;
        return $CFG->wwwroot . '/local/tm_certification/bridge/v1/index.php?route=' . $route;
    }

    /**
     * Why the bridge refuses write-type requests (diagnostic detail, not secret).
     */
    public static function inactive_reason(): string {
        if (!self::is_configured()) {
            return 'not_configured';
        }
        if (!self::locally_enabled()) {
            return 'local_disabled';
        }
        if (!self::peer_ack()) {
            return 'peer_not_acked';
        }
        return '';
    }

    /**
     * Release/version for health & handshake payloads.
     *
     * @return array{release:string,version:int}
     */
    public static function plugin_info(): array {
        $info = \core_plugin_manager::instance()->get_plugin_info(self::COMPONENT);
        return [
            'release' => $info ? (string)$info->release : '',
            'version' => $info ? (int)$info->versiondisk : 0,
        ];
    }
    public static function set_peer_ack(bool $ack): void {
        set_config(self::CFG_PEER_ACK, $ack ? 1 : 0, self::COMPONENT);
    }

    /**
     * Whether the auth_tm_instructor plugin is installed on this site.
     */
    public static function auth_plugin_installed(): bool {
        return \core_component::get_plugin_directory('auth', self::AUTH_NAME) !== null;
    }

    /**
     * Whether auth_tm_instructor is installed AND enabled in $CFG->auth.
     */
    public static function auth_plugin_enabled(): bool {
        global $CFG;
        if (!self::auth_plugin_installed()) {
            return false;
        }
        $enabled = array_filter(array_map('trim', explode(',', (string)($CFG->auth ?? ''))));
        return in_array(self::AUTH_NAME, $enabled, true);
    }

    /**
     * Role id granted to integrated instructors. Falls back to the first role
     * configured in "Instructor" roles (no hard-coded shortname).
     */
    public static function instructor_roleid(): int {
        $id = (int)get_config(self::COMPONENT, self::CFG_INSTRUCTOR_ROLE);
        if ($id > 0) {
            return $id;
        }
        require_once(__DIR__ . '/../permissions_manager.php');
        $ids = \local_tm_certification\permissions_manager::get_configured_roleids(
            \local_tm_certification\permissions_manager::CFG_ROLES_INSTRUCT
        );
        return empty($ids) ? 0 : (int)$ids[0];
    }

    /**
     * @return array{time:int,ok:bool,code:string}
     */
    public static function cached_health(): array {
        $raw = (string)get_config(self::COMPONENT, self::CFG_HEALTH);
        $data = $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return ['time' => 0, 'ok' => false, 'code' => 'unknown'];
        }
        return [
            'time' => (int)($data['time'] ?? 0),
            'ok' => !empty($data['ok']),
            'code' => (string)($data['code'] ?? ''),
        ];
    }

    public static function store_health(bool $ok, string $code): void {
        set_config(self::CFG_HEALTH, json_encode(['time' => time(), 'ok' => $ok, 'code' => $code]), self::COMPONENT);
    }
}
