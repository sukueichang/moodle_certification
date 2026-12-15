<?php
/**
 * Outbound handshake (single-switch consensus with the peer).
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\bridge;

use local_tm_certification\event\bridge_activity;

defined('MOODLE_INTERNAL') || die();

class handshake {

    /**
     * Tell the peer our current switch state (enable|disable) or just ask for its status.
     *
     * @return array client::request() result
     */
    public static function send(string $action): array {
        if (!in_array($action, ['enable', 'disable', 'status'], true)) {
            $action = 'status';
        }
        $info = config::plugin_info();
        $opid = signer::new_uuid();
        $res = client::request('handshake', [
            'site' => 'tm',
            'action' => $action,
            'bridge_enabled' => config::enabled(),
            'protocol' => config::PROTOCOL,
            'release' => $info['release'],
            'version' => $info['version'],
        ], $opid);
        bridge_activity::log('handshake_out', $res['ok'] ? 'ok' : ($res['error'] ?: 'unknown'), 0, $opid, ['action' => $action]);
        return $res;
    }

    /** Push the local admin switch to the peer (best effort; never throws). */
    public static function sync_with_peer(): array {
        try {
            return self::send(config::enabled() ? 'enable' : 'disable');
        } catch (\Throwable $e) {
            return ['ok' => false, 'http' => 0, 'data' => null, 'error' => 'exception', 'transport' => ''];
        }
    }
}
