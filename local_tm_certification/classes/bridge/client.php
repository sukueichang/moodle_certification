<?php
/**
 * Signed server-to-server client for the TM Online Training bridge peer (wire protocol v1).
 *
 * Request: HTTPS POST JSON to
 *   {peer}/local/tm_certification/bridge/v1/index.php?route=<route>
 * with X-TM-Timestamp / Nonce / Signature (+ Opid on write routes).
 * Response: {"ok":true, ...fields} or {"ok":false,"error":"<code>","detail":"<short>"}.
 *
 * Machine codes (API_CONTRACT): peer_disabled, auth_fail, conflict, uncertain,
 * rate_limited, validation, auth_unsupported_password.
 * Client-local codes: peer_unreachable (transport), peer_bad_response, not_configured.
 *
 * Passwords: sent in the body only; never logged, never queued, never cached.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

defined('MOODLE_INTERNAL') || die();

class client {

    public const CODE_UNREACHABLE = 'peer_unreachable';
    public const CODE_BAD_RESPONSE = 'peer_bad_response';
    public const CODE_NOT_CONFIGURED = 'not_configured';

    public const DEFAULT_TIMEOUT = 8;
    public const CONNECT_TIMEOUT = 4;

    /** Routes that need an opid (write routes on the TM side). */
    private const OPID_ROUTES = ['handshake', 'password/update', 'profile/update', 'link/register'];

    /**
     * Call a peer route.
     *
     * @param string $route e.g. "password/verify"
     * @param array $payload JSON object
     * @param array $opts timeout?:int, opid?:string, retry_same_opid?:bool
     * @return array{ok:bool,code:string,message:string,http:int,data:array,opid:string,transport:bool}
     */
    public static function call(string $route, array $payload, array $opts = []): array {
        $opid = '';
        if (!empty($opts['opid'])) {
            $opid = (string)$opts['opid'];
        } else if (in_array($route, self::OPID_ROUTES, true)) {
            $opid = crypto::new_opid();
        }
        $timeout = (int)($opts['timeout'] ?? self::DEFAULT_TIMEOUT);
        $result = self::attempt($route, $payload, $opid, $timeout);
        if (!empty($opts['retry_same_opid']) && $opid !== '' && $result['transport']) {
            // Same opid: the peer deduplicates, so one retry after a timeout is safe.
            $result = self::attempt($route, $payload, $opid, $timeout);
            if ($result['transport']) {
                $result['code'] = 'uncertain';
                $result['message'] = 'peer did not answer; outcome unknown';
            }
        }
        return $result;
    }

    /**
     * Health ping. Refreshes cached health and, when the peer reports its own
     * switch, the local peer_ack (TM admin disabled/enabled on its side).
     */
    public static function health(int $timeout = 4): array {
        $r = self::call('health', [], ['timeout' => $timeout]);
        config::store_health($r['ok'], $r['ok'] ? 'ok' : $r['code']);
        if ($r['ok'] && array_key_exists('bridge_enabled', $r['data'])) {
            $ack = !empty($r['data']['bridge_enabled']) ? 1 : 0;
            if ((int)config::peer_ack() !== $ack) {
                set_config(config::CFG_PEER_ACK, $ack, config::COMPONENT);
            }
        }
        return $r;
    }

    /**
     * Peer reachable according to a fresh-enough health sample (UI decisions
     * only; real writes always call the peer themselves).
     */
    public static function peer_reachable_cached(): bool {
        $h = config::cached_health();
        if ((time() - $h['time']) > config::HEALTH_TTL) {
            return self::health(3)['ok'];
        }
        return $h['ok'];
    }

    private static function attempt(string $route, array $payload, string $opid, int $timeout): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $fail = static function (string $code, string $msg, int $http = 0, bool $transport = false) use ($opid): array {
            return [
                'ok' => false, 'code' => $code, 'message' => $msg, 'http' => $http,
                'data' => [], 'opid' => $opid, 'transport' => $transport,
            ];
        };

        if (!config::is_configured()) {
            return $fail(self::CODE_NOT_CONFIGURED, 'bridge not configured');
        }
        $secret = config::secret();
        $url = config::endpoint_url($route);
        // An empty JSON object keeps the body valid JSON for routes without params.
        $body = empty($payload) ? '{}' : json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            return $fail('validation', 'payload not encodable');
        }
        $sig = crypto::request_headers($secret, 'POST', $route, $body, $opid);
        $headers = ['Content-Type: application/json; charset=utf-8', 'Accept: application/json'];
        foreach ($sig as $name => $value) {
            $headers[] = $name . ': ' . $value;
        }

        $curl = new \curl(['cache' => false]);
        $curl->setHeader($headers);
        $raw = $curl->post($url, $body, [
            'CURLOPT_TIMEOUT' => max(2, $timeout),
            'CURLOPT_CONNECTTIMEOUT' => self::CONNECT_TIMEOUT,
            'CURLOPT_FOLLOWLOCATION' => 0,
            'CURLOPT_SSL_VERIFYPEER' => 1,
            'CURLOPT_SSL_VERIFYHOST' => 2,
        ]);
        $info = $curl->get_info();
        $http = isset($info['http_code']) ? (int)$info['http_code'] : 0;
        if ($curl->get_errno() || $http === 0 || $raw === false) {
            return $fail(self::CODE_UNREACHABLE, 'transport error', 0, true);
        }
        if ($http >= 502 && $http <= 504 && !is_array(json_decode((string)$raw, true))) {
            return $fail(self::CODE_UNREACHABLE, 'peer gateway error', $http, true);
        }
        $json = json_decode((string)$raw, true);
        if (!is_array($json)) {
            return $fail(self::CODE_BAD_RESPONSE, 'response is not JSON', $http);
        }

        $ok = !empty($json['ok']) && $http >= 200 && $http < 300;
        $data = $json;
        unset($data['ok'], $data['error'], $data['detail']);
        return [
            'ok' => $ok,
            'code' => $ok ? 'ok' : (string)($json['error'] ?? self::CODE_BAD_RESPONSE),
            'message' => (string)($json['detail'] ?? ''),
            'http' => $http,
            'data' => $data,
            'opid' => $opid,
            'transport' => false,
        ];
    }
}
