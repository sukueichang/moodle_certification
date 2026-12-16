<?php
/**
 * Instructor bridge settings accessor (TM Online Training side).
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\bridge;

defined('MOODLE_INTERNAL') || die();

class config {

    public const COMPONENT = 'local_tm_certification';
    public const CFG_ENABLED = 'bridge_enabled';
    public const CFG_PEER_ROOT = 'peer_wwwroot';
    public const CFG_SECRET = 'shared_secret';
    /** Internal: peer (AICC) has acknowledged "enabled" through the handshake endpoint. */
    public const CFG_PEER_ACK = 'peer_enabled_ack';

    /** Wire protocol version reported by health / handshake. */
    public const PROTOCOL = 1;

    /** Local admin switch. */
    public static function enabled(): bool {
        return (bool)get_config(self::COMPONENT, self::CFG_ENABLED);
    }

    /** Peer acknowledged enable via handshake. */
    public static function peer_acked(): bool {
        return (bool)get_config(self::COMPONENT, self::CFG_PEER_ACK);
    }

    /** Both sides agree: write-type APIs / SSO are allowed. */
    public static function active(): bool {
        return self::enabled() && self::peer_acked() && self::configured();
    }

    public static function secret(): string {
        return (string)get_config(self::COMPONENT, self::CFG_SECRET);
    }

    public static function peer_root(): string {
        return self::normalise_root((string)get_config(self::COMPONENT, self::CFG_PEER_ROOT));
    }

    /** Peer URL and secret both present. */
    public static function configured(): bool {
        return self::peer_root() !== '' && self::secret() !== '';
    }

    public static function normalise_root(string $url): string {
        return rtrim(trim($url), '/');
    }

    /**
     * Why the bridge refuses write-type requests (diagnostic detail, not secret).
     */
    public static function inactive_reason(): string {
        if (!self::configured()) {
            return 'not_configured';
        }
        if (!self::enabled()) {
            return 'local_disabled';
        }
        if (!self::peer_acked()) {
            return 'peer_not_acked';
        }
        return '';
    }

    public static function set_peer_ack(bool $ack): void {
        set_config(self::CFG_PEER_ACK, $ack ? 1 : 0, self::COMPONENT);
    }

    /**
     * Plugin release/version for health & handshake payloads.
     *
     * @return array{release:string,version:int}
     */
    public static function plugin_info(): array {
        global $CFG;
        require_once($CFG->dirroot . '/local/tm_certification/lib.php');
        $info = \local_tm_certification_plugin_version_info();
        return ['release' => $info['release'], 'version' => $info['version']];
    }
}
