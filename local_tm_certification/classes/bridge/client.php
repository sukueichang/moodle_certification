<?php
/**
 * Outbound signed HTTP client (TM -> AICC peer).
 *
 * Never logs bodies, headers or the shared secret.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\bridge;

defined('MOODLE_INTERNAL') || die();

class client {

    public const TRANSPORT_NONE = '';
    /** TCP/DNS failure: request definitely never reached the peer application. */
    public const TRANSPORT_CONNECT = 'connect';
    /** Timeout / reset after sending: outcome unknown. */
    public const TRANSPORT_UNKNOWN = 'unknown';

    public static function route_url(string $peerroot, string $route): string {
        return $peerroot . '/local/tm_certification/bridge/v1/index.php?route=' . rawurlencode($route);
    }

    /**
     * POST a signed JSON request to the peer.
     *
     * @param string $route e.g. 'profile/update'
     * @param array $payload
     * @param string $opid UUID ('' for reads)
     * @return array{ok:bool,http:int,data:?array,error:string,transport:string}
     */
    public static function request(string $route, array $payload, string $opid = ''): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $result = ['ok' => false, 'http' => 0, 'data' => null, 'error' => '', 'transport' => self::TRANSPORT_NONE];

        $root = config::peer_root();
        $secret = config::secret();
        if ($root === '' || $secret === '') {
            $result['error'] = 'not_configured';
            return $result;
        }
        if (stripos($root, 'https://') !== 0) {
            $result['error'] = 'https_required';
            return $result;
        }

        $body = json_encode($payload);
        $ts = time();
        $nonce = signer::new_nonce();
        $sig = signer::sign($secret, 'POST', $route, $ts, $nonce, $opid, $body);

        $curl = new \curl();
        $curl->setHeader([
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json',
            'X-TM-Timestamp: ' . $ts,
            'X-TM-Nonce: ' . $nonce,
            'X-TM-Signature: ' . $sig,
            'X-TM-Opid: ' . $opid,
        ]);
        $raw = $curl->post(self::route_url($root, $route), $body, [
            'CURLOPT_TIMEOUT' => 8,
            'CURLOPT_CONNECTTIMEOUT' => 4,
            'CURLOPT_FOLLOWLOCATION' => 0,
            'CURLOPT_SSL_VERIFYPEER' => 1,
            'CURLOPT_SSL_VERIFYHOST' => 2,
        ]);

        $errno = (int)$curl->get_errno();
        if ($errno !== 0 || $raw === false) {
            // 6 = could not resolve host, 7 = could not connect.
            $result['transport'] = in_array($errno, [6, 7], true) ? self::TRANSPORT_CONNECT : self::TRANSPORT_UNKNOWN;
            $result['error'] = 'transport';
            return $result;
        }
        $info = $curl->get_info();
        $result['http'] = (int)($info['http_code'] ?? 0);

        $data = json_decode((string)$raw, true);
        if (!is_array($data)) {
            // Not a bridge answer (proxy page, 5xx, ...): outcome unknown for writes.
            $result['transport'] = self::TRANSPORT_UNKNOWN;
            $result['error'] = 'bad_response';
            return $result;
        }
        $result['data'] = $data;
        if (!empty($data['ok']) && $result['http'] >= 200 && $result['http'] < 300) {
            $result['ok'] = true;
            return $result;
        }
        $result['error'] = isset($data['error']) && is_string($data['error']) ? $data['error'] : 'bad_response';
        return $result;
    }
}
