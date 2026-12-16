<?php
/**
 * Admin-side actions of the instructor bridge (settings page + CLI share these).
 *
 * Single-switch UX: the Admin turns the bridge on here; this site then tells TM through
 * `handshake` (enable). The bridge is active only when TM's own switch is on as well
 * (reported back by handshake/health as `bridge_enabled`, stored as peer_ack).
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

defined('MOODLE_INTERNAL') || die();

class admin {

    /**
     * @return string 64 hex chars
     */
    public static function generate_secret(): string {
        return bin2hex(random_bytes(32));
    }

    /**
     * @return string empty when saved, else a lang key (without component) describing the problem
     */
    public static function save_connection(string $url, string $secret, int $roleid): string {
        $url = rtrim(trim($url), '/');
        $err = config::peer_url_error($url);
        if ($err !== '') {
            return $err;
        }
        if ($url !== config::peer_url()) {
            // A different peer has not acknowledged anything yet.
            config::set_peer_ack(false);
        }
        set_config(config::CFG_PEER_URL, $url, config::COMPONENT);
        if ($secret !== '') {
            if (strlen($secret) < 32) {
                return 'bridge_err_secret_short';
            }
            set_config(config::CFG_SECRET, $secret, config::COMPONENT);
        }
        set_config(config::CFG_INSTRUCTOR_ROLE, max(0, $roleid), config::COMPONENT);
        return '';
    }

    /**
     * Turn the bridge on locally and tell the peer.
     *
     * @return array{ok:bool,code:string,peer_on:bool}
     */
    public static function enable(): array {
        if (!config::is_configured()) {
            return ['ok' => false, 'code' => 'not_configured', 'peer_on' => false];
        }
        set_config(config::CFG_ENABLED, 1, config::COMPONENT);
        $r = client::call('handshake', ['action' => 'enable', 'site' => config::SITE_ID]);
        if (!$r['ok']) {
            // Not acknowledged: stay off (a half-enabled bridge must not serve logins).
            set_config(config::CFG_ENABLED, 0, config::COMPONENT);
            config::set_peer_ack(false);
            return ['ok' => false, 'code' => $r['code'], 'peer_on' => false];
        }
        $peeron = !empty($r['data']['bridge_enabled']);
        config::set_peer_ack($peeron);
        return ['ok' => true, 'code' => 'ok', 'peer_on' => $peeron];
    }

    /**
     * Turn the bridge off locally (immediately) and tell the peer best-effort.
     */
    public static function disable(): void {
        set_config(config::CFG_ENABLED, 0, config::COMPONENT);
        if (config::peer_url() !== '' && config::secret() !== '') {
            client::call('handshake', ['action' => 'disable', 'site' => config::SITE_ID], ['timeout' => 4]);
        }
    }

    /**
     * Connection test (health) and handshake status.
     *
     * @return array{ok:bool,code:string,data:array}
     */
    public static function test(): array {
        if (config::peer_url() === '' || config::secret() === '') {
            return ['ok' => false, 'code' => 'not_configured', 'data' => []];
        }
        $r = client::health(6);
        return ['ok' => $r['ok'], 'code' => $r['code'], 'data' => $r['data']];
    }

    /**
     * @return array<string,mixed> for the status panel
     */
    public static function status(): array {
        $h = config::cached_health();
        return [
            'configured' => config::is_configured(),
            'local' => config::locally_enabled(),
            'peer_ack' => config::peer_ack(),
            'active' => config::bridge_enabled(),
            'auth_installed' => config::auth_plugin_installed(),
            'auth_enabled' => config::auth_plugin_enabled(),
            'health_ok' => $h['ok'],
            'health_code' => $h['code'],
            'health_time' => $h['time'],
            'links' => idlink::counts(),
            'pending' => pending::counts(),
            'roleid' => config::instructor_roleid(),
        ];
    }

    /**
     * Localised label of an identity-link status (admin UI only).
     */
    public static function link_status_label(string $status): string {
        return self::label('bridge_state_', $status);
    }

    /**
     * Localised label of a sync-queue status (admin UI only).
     */
    public static function queue_status_label(string $status): string {
        return self::label('bridge_qstate_', $status);
    }

    /**
     * Localised text for a machine code from the peer / link manager, with the raw code appended
     * for support. Unknown codes fall back to the generic message plus the code.
     */
    public static function code_text(string $code, array $prefixes = ['bridge_err_']): string {
        foreach ($prefixes as $prefix) {
            $key = $prefix . $code;
            if ($code !== '' && get_string_manager()->string_exists($key, 'local_tm_certification')) {
                return get_string($key, 'local_tm_certification') . ' (' . $code . ')';
            }
        }
        return get_string('bridge_err_generic', 'local_tm_certification') . ($code !== '' ? ' (' . $code . ')' : '');
    }

    private static function label(string $prefix, string $status): string {
        $key = $prefix . $status;
        return get_string_manager()->string_exists($key, 'local_tm_certification')
            ? get_string($key, 'local_tm_certification') : $status;
    }
}
