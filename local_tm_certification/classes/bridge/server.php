<?php
/**
 * Inbound bridge API dispatcher: signature, timestamp window, nonce replay guard, opid idempotency, routing.
 *
 * Entry point: bridge/v1/index.php (route via `?route=` or PATH_INFO).
 *
 * Responses are JSON: {"ok":true,...} or {"ok":false,"error":"<machine code>","detail":"<short code>"}.
 * Nothing secret (password, hash, ticket, shared secret) is ever written to a response or a log line.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\bridge;

use local_tm_certification\event\bridge_activity;

defined('MOODLE_INTERNAL') || die();

class server {

    public const MAX_BODY = 32768;
    public const OPID_TTL = 86400;

    /**
     * method list, opid required, requires active bridge (local enabled + peer ack), cache success by opid, handler.
     */
    private static function routes(): array {
        return [
            'health' => ['methods' => ['GET', 'POST'], 'opid' => false, 'active' => false, 'cache' => false, 'h' => 'route_health'],
            'handshake' => ['methods' => ['POST'], 'opid' => true, 'active' => false, 'cache' => false, 'h' => 'route_handshake'],
            'password/verify' => ['methods' => ['POST'], 'opid' => false, 'active' => true, 'cache' => false, 'h' => 'route_password_verify'],
            'password/update' => ['methods' => ['POST'], 'opid' => true, 'active' => true, 'cache' => true, 'h' => 'route_password_update'],
            'profile/get' => ['methods' => ['POST'], 'opid' => false, 'active' => true, 'cache' => false, 'h' => 'route_profile_get'],
            'profile/update' => ['methods' => ['POST'], 'opid' => true, 'active' => true, 'cache' => true, 'h' => 'route_profile_update'],
            'entitlement' => ['methods' => ['POST'], 'opid' => false, 'active' => true, 'cache' => false, 'h' => 'route_entitlement'],
            'link/register' => ['methods' => ['POST'], 'opid' => true, 'active' => true, 'cache' => true, 'h' => 'route_link_register'],
        ];
    }

    /**
     * Serve the current request and exit.
     */
    public static function serve(string $route): void {
        if ($route === 'sso/ticket') {
            sso::issue();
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
        if (!ctype_digit($ts) || !preg_match(signer::NONCE_REGEX, $nonce) || $sig === ''
                || ($opid !== '' && !preg_match(signer::UUID_REGEX, $opid))) {
            throw new bridge_exception(bridge_exception::AUTH_FAIL);
        }
        if (!signer::timestamp_ok((int)$ts)
                || !signer::verify($secret, $sig, $method, $route, (int)$ts, $nonce, $opid, $body)) {
            throw new bridge_exception(bridge_exception::AUTH_FAIL);
        }
        if (!in_array($method, $def['methods'], true)) {
            throw new bridge_exception(bridge_exception::VALIDATION, 'method');
        }

        // 2. Replay guard: a (signed) nonce is single use.
        $rowid = self::claim_nonce($nonce, $opid, $route);

        // 3. Bridge state.
        if ($def['active'] && !config::active()) {
            throw new bridge_exception(bridge_exception::PEER_DISABLED, config::inactive_reason());
        }
        if ($def['opid'] && $opid === '') {
            throw new bridge_exception(bridge_exception::VALIDATION, 'opid_required');
        }

        // 4. Idempotency: same opid+route+body => original success answer.
        $bodyhash = hash('sha256', $body);
        if ($def['cache'] && $opid !== '') {
            $cached = self::find_cached($opid, $route, $rowid);
            if ($cached !== null) {
                if ($cached['bodyhash'] !== $bodyhash) {
                    throw new bridge_exception(bridge_exception::CONFLICT, 'opid_reuse');
                }
                $resp = $cached['response'];
                $resp['idempotent_replay'] = true;
                self::send_json(200, $resp);
            }
        }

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
        if ($def['cache'] && $opid !== '') {
            self::store_cached($rowid, $bodyhash, $response);
        }
        self::send_json(200, $response);
    }

    // ---------------------------------------------------------------- nonce / opid store

    private static function claim_nonce(string $nonce, string $opid, string $route): int {
        global $DB;
        $now = time();
        try {
            return (int)$DB->insert_record('local_tm_cert_bridge_opid', (object)[
                'nonce' => $nonce,
                'opid' => $opid === '' ? 'none' : $opid,
                'route' => $route,
                'httpcode' => 0,
                'resultjson' => null,
                'timecreated' => $now,
                'timeexpire' => $now + 2 * signer::WINDOW,
            ]);
        } catch (\dml_exception $e) {
            // Unique(nonce) violated => replay of a signed request.
            throw new bridge_exception(bridge_exception::AUTH_FAIL);
        }
    }

    private static function find_cached(string $opid, string $route, int $exceptrowid): ?array {
        global $DB;
        $rows = $DB->get_records_select('local_tm_cert_bridge_opid',
            'opid = :o AND route = :r AND id <> :id AND resultjson IS NOT NULL AND timeexpire > :t',
            ['o' => $opid, 'r' => $route, 'id' => $exceptrowid, 't' => time()], 'id ASC', '*', 0, 1);
        if (!$rows) {
            return null;
        }
        $row = reset($rows);
        $decoded = json_decode((string)$row->resultjson, true);
        if (!is_array($decoded) || !isset($decoded['bodyhash'], $decoded['response'])) {
            return null;
        }
        return $decoded;
    }

    private static function store_cached(int $rowid, string $bodyhash, array $response): void {
        global $DB;
        $DB->update_record('local_tm_cert_bridge_opid', (object)[
            'id' => $rowid,
            'httpcode' => 200,
            'resultjson' => json_encode(['bodyhash' => $bodyhash, 'response' => $response]),
            'timeexpire' => time() + self::OPID_TTL,
        ]);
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

    private static function route_health(array $data, string $opid): array {
        $info = config::plugin_info();
        return [
            'site' => 'tm',
            'protocol' => config::PROTOCOL,
            'bridge_enabled' => config::enabled(),
            'peer_enabled_ack' => config::peer_acked(),
            'active' => config::active(),
            'release' => $info['release'],
            'version' => $info['version'],
            'time' => time(),
        ];
    }

    /**
     * Single-switch consensus. action: enable | disable | status. Does not change this site's own admin switch.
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
        bridge_activity::log('handshake', 'ok', 0, $opid, ['action' => $action]);
        $info = config::plugin_info();
        return [
            'site' => 'tm',
            'protocol' => config::PROTOCOL,
            'bridge_enabled' => config::enabled(),
            'peer_enabled_ack' => config::peer_acked(),
            'active' => config::active(),
            'release' => $info['release'],
            'version' => $info['version'],
        ];
    }

    private static function route_password_verify(array $data, string $opid): array {
        return password_service::verify($data, $opid);
    }

    private static function route_password_update(array $data, string $opid): array {
        return password_service::update($data, $opid);
    }

    private static function route_entitlement(array $data, string $opid): array {
        $user = entitlement::find_user($data);
        return entitlement::describe($user);
    }

    /**
     * @return array{parent_userid:int,fields:array,versions:array,link_status:?string,aicc_userid:?int}
     */
    private static function route_profile_get(array $data, string $opid): array {
        $user = entitlement::find_user($data);
        if (!$user || entitlement::user_status($user) === entitlement::STATUS_DELETED) {
            throw new bridge_exception(bridge_exception::VALIDATION, 'user_not_found');
        }
        $link = idlink::get_by_parent((int)$user->id);
        // Linked, or an instructor that may be linked next. Everyone else: no data.
        if ((!$link || $link->status !== idlink::STATUS_ACTIVE) && !entitlement::is_entitled($user)) {
            throw new bridge_exception(bridge_exception::VALIDATION, 'not_instructor');
        }
        return self::profile_payload($user, $link);
    }

    private static function profile_payload(\stdClass $user, ?\stdClass $link): array {
        return [
            'parent_userid' => (int)$user->id,
            'fields' => profile_sync::read_fields($user),
            'versions' => $link ? idlink::versions($link) : array_fill_keys(idlink::FIELDS, 0),
            'link_status' => $link ? $link->status : null,
            'aicc_userid' => $link ? (int)$link->aicc_userid : null,
            'locked_fields' => field_lock::locked_fields($user),
        ];
    }

    private static function route_profile_update(array $data, string $opid): array {
        global $DB;
        $parentid = isset($data['parent_userid']) ? (int)$data['parent_userid'] : 0;
        $aiccid = isset($data['aicc_userid']) ? (int)$data['aicc_userid'] : 0;
        if ($parentid < 1 || $aiccid < 1 || empty($data['fields']) || !is_array($data['fields'])) {
            throw new bridge_exception(bridge_exception::VALIDATION, 'payload');
        }
        $link = idlink::get_by_parent($parentid);
        if (!$link || $link->status !== idlink::STATUS_ACTIVE || (int)$link->aicc_userid !== $aiccid) {
            throw new bridge_exception(bridge_exception::CONFLICT, 'no_active_link');
        }
        $user = $DB->get_record('user', ['id' => $parentid, 'deleted' => 0]);
        if (!$user || !empty($user->suspended)) {
            throw new bridge_exception(bridge_exception::CONFLICT, 'user_unavailable');
        }
        $changedat = isset($data['changed_at']) && is_array($data['changed_at']) ? $data['changed_at'] : [];
        $base = isset($data['base_versions']) && is_array($data['base_versions']) ? $data['base_versions'] : [];

        try {
            $res = profile_sync::apply_inbound($link, $user, $data['fields'], $changedat, $base);
        } catch (bridge_exception $e) {
            $extra = ['detail' => $e->detail];
            if ($e->detail === 'field_locked') {
                // Every key was checked against idlink::FIELDS before a field could be refused.
                $extra['fields'] = implode(',', array_keys($data['fields']));
                $extra['auth'] = (string)$user->auth;
            }
            bridge_activity::log('profile_update', $e->errcode, $parentid, $opid, $extra);
            throw $e;
        }
        $extra = ['applied' => implode(',', $res['applied'])];
        if ($res['refused']) {
            $extra['refused'] = implode(',', array_keys($res['refused']));
            $extra['auth'] = (string)$user->auth;
        }
        bridge_activity::log('profile_update', 'ok', $parentid, $opid, $extra);
        $out = ['parent_userid' => $parentid, 'applied' => $res['applied'], 'versions' => $res['versions']];
        if ($res['refused']) {
            $out['refused'] = $res['refused'];
        }
        return $out;
    }

    /**
     * Register/confirm the idlink after the peer created or matched its local account.
     * Added on top of API_CONTRACT (needed so TM knows which AICC user belongs to which TM user).
     */
    private static function route_link_register(array $data, string $opid): array {
        $user = entitlement::find_user($data);
        $aiccid = isset($data['aicc_userid']) ? (int)$data['aicc_userid'] : 0;
        if (!$user || !entitlement::is_entitled($user)) {
            bridge_activity::log('link_register', bridge_exception::AUTH_FAIL, $user ? (int)$user->id : 0, $opid);
            throw new bridge_exception(bridge_exception::AUTH_FAIL, 'not_entitled');
        }
        try {
            entitlement::assert_identity_stable($user, $data);
        } catch (bridge_exception $e) {
            bridge_activity::log('link_register', $e->errcode, (int)$user->id, $opid, ['detail' => $e->detail]);
            throw $e;
        }
        if (isset($data['username']) && is_string($data['username'])
                && \core_text::strtolower(trim($data['username'])) !== (string)$user->username) {
            throw new bridge_exception(bridge_exception::CONFLICT, 'username_mismatch');
        }
        $source = isset($data['link_source']) && is_string($data['link_source']) ? $data['link_source'] : 'sso';
        try {
            $link = idlink::register($user, $aiccid, $source);
        } catch (bridge_exception $e) {
            bridge_activity::log('link_register', $e->errcode, (int)$user->id, $opid, ['detail' => $e->detail]);
            throw $e;
        }
        bridge_activity::log('link_register', 'ok', (int)$user->id, $opid, ['source' => $link->link_source]);
        $payload = self::profile_payload($user, $link);
        $payload['username_at_link'] = (string)$link->username_at_link;
        return $payload;
    }
}
