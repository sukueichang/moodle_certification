<?php
/**
 * Bridge crypto helpers: wire protocol v1 (identical to the TM line, signer.php).
 *
 *   canonical = METHOD "\n" ROUTE "\n" TIMESTAMP "\n" NONCE "\n" OPID "\n" hex(sha256(RAW_BODY))
 *   signature = hex(HMAC-SHA256(shared_secret, canonical))
 *
 * ROUTE is the route string (e.g. "profile/update"), not the URL. OPID is "" when absent.
 * Responses are NOT signed in v1 (transport security = HTTPS); see AICC_BRIDGE_IMPL_NOTES.md.
 *
 * SSO ticket (single purpose, 60 s):
 *   b64url(json claims) "." b64url(HMAC-SHA256(key, b64url(json claims)))
 *   key = HMAC-SHA256("tm-bridge/sso-ticket/v1", secret)   (raw binary)
 *
 * Pure PHP (no Moodle API). Never logs or returns secrets, passwords, hashes or tickets.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

defined('MOODLE_INTERNAL') || die();

class crypto {

    public const H_TIMESTAMP = 'X-TM-Timestamp';
    public const H_NONCE = 'X-TM-Nonce';
    public const H_SIGNATURE = 'X-TM-Signature';
    public const H_OPID = 'X-TM-Opid';

    /** Allowed clock skew in seconds. */
    public const TS_WINDOW = 300;

    public const NONCE_REGEX = '/^[A-Za-z0-9_\-]{16,64}$/';
    public const UUID_REGEX = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /** Keys that must never reach a log, event or response echo. */
    private const SENSITIVE_KEYS = [
        'password', 'new_password', 'newpassword', 'currentpassword', 'passwordhash', 'hash',
        'secret', 'shared_secret', 'ticket', 'signature', 'token',
    ];

    public static function canonical(
        string $method,
        string $route,
        int $timestamp,
        string $nonce,
        string $opid,
        string $body
    ): string {
        return implode("\n", [strtoupper($method), $route, (string)$timestamp, $nonce, $opid, hash('sha256', $body)]);
    }

    public static function sign(
        string $secret,
        string $method,
        string $route,
        int $timestamp,
        string $nonce,
        string $opid,
        string $body
    ): string {
        return hash_hmac('sha256', self::canonical($method, $route, $timestamp, $nonce, $opid, $body), $secret);
    }

    public static function verify(
        string $secret,
        string $signature,
        string $method,
        string $route,
        int $timestamp,
        string $nonce,
        string $opid,
        string $body
    ): bool {
        if ($secret === '' || $signature === '') {
            return false;
        }
        $expected = self::sign($secret, $method, $route, $timestamp, $nonce, $opid, $body);
        return hash_equals($expected, strtolower($signature));
    }

    public static function timestamp_ok(int $timestamp, ?int $now = null): bool {
        $now = $now === null ? time() : $now;
        return abs($now - $timestamp) <= self::TS_WINDOW;
    }

    public static function new_nonce(): string {
        return bin2hex(random_bytes(16));
    }

    /**
     * RFC 4122 version-4 UUID.
     */
    public static function new_opid(): string {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        $hex = bin2hex($b);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-'
            . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
    }

    public static function is_valid_opid(string $opid): bool {
        return (bool)preg_match(self::UUID_REGEX, $opid);
    }

    public static function is_valid_nonce(string $nonce): bool {
        return (bool)preg_match(self::NONCE_REGEX, $nonce);
    }

    /**
     * Header map (name => value) for an outgoing request.
     *
     * @return array<string,string>
     */
    public static function request_headers(string $secret, string $method, string $route, string $body, string $opid): array {
        $ts = time();
        $nonce = self::new_nonce();
        $h = [
            self::H_TIMESTAMP => (string)$ts,
            self::H_NONCE => $nonce,
            self::H_SIGNATURE => self::sign($secret, $method, $route, $ts, $nonce, $opid, $body),
        ];
        if ($opid !== '') {
            $h[self::H_OPID] = $opid;
        }
        return $h;
    }

    // ------------------------------------------------------------------ SSO ticket

    public static function b64u_encode(string $raw): string {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function b64u_decode(string $enc): string {
        $out = base64_decode(strtr($enc, '-_', '+/'), true);
        return $out === false ? '' : $out;
    }

    private static function ticket_key(string $secret): string {
        return hash_hmac('sha256', 'tm-bridge/sso-ticket/v1', $secret, true);
    }

    /**
     * Verify signature, typ/aud and time window of a TM-issued ticket.
     * Return-URL binding and single use of jti are the caller's job.
     *
     * @return array|null claims, or null when invalid / expired / wrong purpose
     */
    public static function parse_ticket(string $secret, string $ticket, ?int $now = null): ?array {
        $now = $now === null ? time() : $now;
        if ($secret === '' || strlen($ticket) > 4096) {
            return null;
        }
        $parts = explode('.', $ticket);
        if (count($parts) !== 2) {
            return null;
        }
        $expected = self::b64u_encode(hash_hmac('sha256', $parts[0], self::ticket_key($secret), true));
        if (!hash_equals($expected, $parts[1])) {
            return null;
        }
        $claims = json_decode(self::b64u_decode($parts[0]), true);
        if (!is_array($claims) || ($claims['typ'] ?? '') !== 'tm_sso' || ($claims['aud'] ?? '') !== 'aicc'
                || (int)($claims['v'] ?? 0) !== 1
                || (int)($claims['exp'] ?? 0) < $now || (int)($claims['iat'] ?? 0) > $now + self::TS_WINDOW
                || empty($claims['jti']) || (int)($claims['sub'] ?? 0) < 1) {
            return null;
        }
        return $claims;
    }

    /**
     * Test helper / reference only: build a ticket exactly like TM signer::make_ticket().
     */
    public static function make_ticket(string $secret, array $claims, ?int $now = null): string {
        $now = $now === null ? time() : $now;
        $claims['v'] = 1;
        $claims['typ'] = 'tm_sso';
        $claims['aud'] = 'aicc';
        $claims['iat'] = $now;
        $claims['exp'] = $now + 60;
        $payload = self::b64u_encode(json_encode($claims));
        return $payload . '.' . self::b64u_encode(hash_hmac('sha256', $payload, self::ticket_key($secret), true));
    }

    /**
     * Recursively mask credential-like keys. Use before putting any structure
     * in an event, log line or error message.
     */
    public static function redact($value) {
        if (!is_array($value)) {
            return $value;
        }
        $out = [];
        foreach ($value as $k => $v) {
            if (is_string($k) && in_array(strtolower($k), self::SENSITIVE_KEYS, true)) {
                $out[$k] = '***';
            } else {
                $out[$k] = self::redact($v);
            }
        }
        return $out;
    }
}
