<?php
/**
 * Inbound bridge HTTP API (AICC side), wire protocol v1 - same dispatcher shape as TM.
 *
 *   {aicc}/local/tm_certification/bridge/v1/index.php?route=<route>
 *
 * JSON routes (TM -> AICC, HMAC signed, no Moodle session):
 *   health            GET|POST  no opid
 *   handshake         POST      opid   {action: enable|disable|status}
 *   profile/get       POST      no opid
 *   profile/update    POST      opid   {source_site, parent_userid, aicc_userid, fields, changed_at, base_versions}
 * Browser routes (normal AICC session, handled in {@see sso}):
 *   sso/start         redirect the browser to TM sso/ticket
 *   sso/redeem        consume the TM ticket (single-use jti), link/create the user, log in
 *
 * Responses: {"ok":true,...} or {"ok":false,"error":code,"detail":short}. HTTP: 400/401/403/409/422/429/503.
 * Success of write routes is cached by opid for 24 h (idempotent replay).
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

use local_tm_certification\event\bridge_sync;

defined('MOODLE_INTERNAL') || die();

class server {

    public const MAX_BODY = 32768;

    /**
     * methods, opid required, requires active bridge, cache success by opid, handler.
     */
    private static function routes(): array {
        return [
            'health' => ['methods' => ['GET', 'POST'], 'opid' => false, 'active' => false, 'cache' => false,
                'h' => 'route_health'],
            'handshake' => ['methods' => ['POST'], 'opid' => true, 'active' => false, 'cache' => false,
                'h' => 'route_handshake'],
            'profile/get' => ['methods' => ['POST'], 'opid' => false, 'active' => true, 'cache' => false,
                'h' => 'route_profile_get'],
            'profile/update' => ['methods' => ['POST'], 'opid' => true, 'active' => true, 'cache' => true,
                'h' => 'route_profile_update'],
        ];
    }

    /**
     * Serve the current request and exit.
     */
    public static function serve(string $route): void {
        if ($route === 'sso/start') {
            sso::start();
            return;
        }
        if ($route === 'sso/redeem') {
            sso::redeem();
            return;
        }
        try {
            self::dispatch($route);
        } catch (bridge_exception $e) {
            self::send_error($e);
        } catch (\Throwable $e) {
            // Class name only: messages/traces could contain request data.
            debugging('local_tm_certification bridge internal error: ' . get_class($e), DEBUG_DEVELOPER);
            self::send_error(new bridge_exception(bridge_exception::UNCERTAIN, 'internal'));
        }
    }

    private static function dispatch(string $route): void {
        $routes = self::routes();
        if (!isset($routes[$route])) {
            throw new bridge_exception(bridge_exception::VALIDATION, 'route');
        }
        $def = $routes[$route];
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        // 1. Authenticate (before anything else is revealed).
        $secret = config::secret();
        if ($secret === '') {
            throw new bridge_exception(bridge_exception::PEER_DISABLED, 'not_configured');
        }
        $ts = (string)($_SERVER['HTTP_X_TM_TIMESTAMP'] ?? '');
        $nonce = (string)($_SERVER['HTTP_X_TM_NONCE'] ?? '');
        $sig = (string)($_SERVER['HTTP_X_TM_SIGNATURE'] ?? '');
        $opid = (string)($_SERVER['HTTP_X_TM_OPID'] ?? '');

        $body = (string)file_get_contents('php://input', false, null, 0, self::MAX_BODY + 1);
        if (strlen($body) > self::MAX_BODY) {
            throw new bridge_exception(bridge_exception::VALIDATION, 'body_too_large');
        }
        if (!ctype_digit($ts) || !crypto::is_valid_nonce($nonce) || $sig === ''
                || ($opid !== '' && !crypto::is_valid_opid($opid))) {
            throw new bridge_exception(bridge_exception::AUTH_FAIL);
        }
        if (!crypto::timestamp_ok((int)$ts) || !crypto::verify($secret, $sig, $method, $route, (int)$ts, $nonce, $opid, $body)) {
            throw new bridge_exception(bridge_exception::AUTH_FAIL);
        }
        if (!in_array($method, $def['methods'], true)) {
            throw new bridge_exception(bridge_exception::VALIDATION, 'method');
        }

        // 2. Replay guard: a (signed) nonce is single use.
        if (!opid_store::claim_nonce($nonce)) {
            throw new bridge_exception(bridge_exception::AUTH_FAIL);
        }

        // 3. Bridge state.
        if ($def['active'] && !config::bridge_enabled()) {
            throw new bridge_exception(bridge_exception::PEER_DISABLED, config::inactive_reason());
        }
        if ($def['opid'] && $opid === '') {
            throw new bridge_exception(bridge_exception::VALIDATION, 'opid_required');
        }

        // 4. Idempotency: same opid+route+body => original success answer.
        $bodyhash = hash('sha256', $body);
        $owned = false;
        if ($def['cache'] && $opid !== '') {
            $cached = opid_store::cached_entry($opid, $route);
            if ($cached !== null) {
                if ($cached['bodyhash'] !== $bodyhash) {
                    throw new bridge_exception(bridge_exception::CONFLICT, 'opid_reuse');
                }
                $resp = $cached['response'];
                $resp['idempotent_replay'] = true;
                self::send_json(200, $resp);
            }
            if (!opid_store::begin($opid, $route)) {
                // Same opid is being processed right now (or was used for a failed attempt that is still held).
                throw new bridge_exception(bridge_exception::UNCERTAIN, 'in_progress');
            }
            $owned = true;
        }

        try {
            // 5. Payload.
            $data = [];
            if ($body !== '') {
                $data = json_decode($body, true);
                if (!is_array($data)) {
                    throw new bridge_exception(bridge_exception::VALIDATION, 'json');
                }
            }
            $handler = $def['h'];
            $result = self::$handler($data, $opid);
            $response = ['ok' => true] + $result;
            if ($opid !== '') {
                $response['opid'] = $opid;
            }
            if ($owned) {
                opid_store::finish_entry($opid, $bodyhash, $response);
            }
        } catch (\Throwable $e) {
            // Failures are not cached: the peer may retry the same opid.
            if ($owned) {
                opid_store::abandon($opid);
            }
            throw $e;
        }
        self::send_json(200, $response);
    }

    // ---------------------------------------------------------------- output

    private static function send_error(bridge_exception $e): void {
        $body = ['ok' => false, 'error' => $e->errcode];
        if ($e->detail !== '') {
            $body['detail'] = $e->detail;
        }
        self::send_json($e->httpstatus, $body);
    }

    private static function send_json(int $status, array $body): void {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
        }
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // ---------------------------------------------------------------- route handlers

    private static function state_payload(): array {
        $info = config::plugin_info();
        return [
            'site' => config::SITE_ID,
            'protocol' => 1,
            'bridge_enabled' => config::locally_enabled(),
            'peer_enabled_ack' => config::peer_ack(),
            'active' => config::bridge_enabled(),
            'release' => $info['release'],
            'version' => $info['version'],
        ];
    }

    private static function route_health(array $data, string $opid): array {
        return self::state_payload() + ['time' => time()];
    }

    /**
     * Single-switch consensus. action: enable | disable | status.
     * "enable" means the peer's admin switched the bridge on; it never changes our own switch.
     */
    private static function route_handshake(array $data, string $opid): array {
        $action = isset($data['action']) && is_string($data['action']) ? $data['action'] : 'status';
        if (!in_array($action, ['enable', 'disable', 'status'], true)) {
            throw new bridge_exception(bridge_exception::VALIDATION, 'action');
        }
        if ($action === 'enable') {
            config::set_peer_ack(true);
        } else if ($action === 'disable') {
            config::set_peer_ack(false);
        }
        bridge_sync::log('handshake', 'ok', ['opid' => $opid, 'detail' => $action]);
        return self::state_payload();
    }

    /**
     * Active link for (parent_userid, aicc_userid) and its user row.
     *
     * @return array{0:\stdClass,1:\stdClass}
     */
    private static function link_and_user(array $data): array {
        global $DB;
        $parentid = isset($data['parent_userid']) ? (int)$data['parent_userid'] : 0;
        $aiccid = isset($data['aicc_userid']) ? (int)$data['aicc_userid'] : 0;
        if ($parentid < 1) {
            throw new bridge_exception(bridge_exception::VALIDATION, 'payload');
        }
        $link = idlink::get_by_parent($parentid);
        if (!$link || $link->status !== idlink::STATUS_ACTIVE
                || ($aiccid > 0 && (int)$link->aicc_userid !== $aiccid)) {
            throw new bridge_exception(bridge_exception::CONFLICT, 'no_active_link');
        }
        $user = $DB->get_record('user', ['id' => $link->aicc_userid, 'deleted' => 0]);
        if (!$user || !empty($user->suspended)) {
            throw new bridge_exception(bridge_exception::CONFLICT, 'user_unavailable');
        }
        return [$link, $user];
    }

    private static function route_profile_get(array $data, string $opid): array {
        list($link, $user) = self::link_and_user($data);
        return [
            'parent_userid' => (int)$link->parent_userid,
            'fields' => profile_sync::user_fields($user),
            'versions' => profile_sync::link_versions($link),
            'link_status' => $link->status,
            'aicc_userid' => (int)$link->aicc_userid,
        ];
    }

    private static function route_profile_update(array $data, string $opid): array {
        if (empty($data['fields']) || !is_array($data['fields'])) {
            throw new bridge_exception(bridge_exception::VALIDATION, 'payload');
        }
        list($link, $user) = self::link_and_user($data);
        $changedat = isset($data['changed_at']) && is_array($data['changed_at']) ? $data['changed_at'] : [];
        $base = isset($data['base_versions']) && is_array($data['base_versions']) ? $data['base_versions'] : [];
        try {
            $res = profile_sync::apply_inbound($link, $user, $data['fields'], $changedat, $base);
        } catch (bridge_exception $e) {
            bridge_sync::log('profile_update', $e->errcode === bridge_exception::CONFLICT ? 'conflict' : 'fail', [
                'opid' => $opid, 'code' => $e->errcode, 'detail' => $e->detail, 'parent_userid' => $link->parent_userid,
            ], (int)$user->id);
            throw $e;
        }
        bridge_sync::log('profile_update', 'ok', ['opid' => $opid, 'parent_userid' => $link->parent_userid,
            'fields' => implode(',', $res['applied'])], (int)$user->id);
        return ['parent_userid' => (int)$link->parent_userid, 'applied' => $res['applied'], 'versions' => $res['versions']];
    }
}
