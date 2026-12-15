<?php
/**
 * HMAC-SHA256 request signing and SSO ticket helpers (no Moodle DB access).
 *
 * Canonical string (LOCKED wire format v1):
 *   METHOD "\n" ROUTE "\n" TIMESTAMP "\n" NONCE "\n" OPID "\n" hex(sha256(RAW_BODY))
 * Signature = hex(HMAC-SHA256(shared_secret, canonical)).
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\bridge;

defined('MOODLE_INTERNAL') || die();

class signer {

    /** Allowed clock skew in seconds. */
    public const WINDOW = 300;
    /** SSO ticket lifetime in seconds. */
    public const SSO_TTL = 60;

    public const UUID_REGEX = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';
    public const NONCE_REGEX = '/^[A-Za-z0-9_\-]{16,64}$/';

    public static function canonical(string $method, string $route, int $timestamp, string $nonce,
            string $opid, string $body): string {
        return implode("\n", [
            strtoupper($method),
            $route,
            (string)$timestamp,
            $nonce,
            $opid,
            hash('sha256', $body),
        ]);
    }

    public static function sign(string $secret, string $method, string $route, int $timestamp,
            string $nonce, string $opid, string $body): string {
        return hash_hmac('sha256', self::canonical($method, $route, $timestamp, $nonce, $opid, $body), $secret);
    }

    public static function verify(string $secret, string $signature, string $method, string $route,
            int $timestamp, string $nonce, string $opid, string $body): bool {
        if ($secret === '' || $signature === '') {
            return false;
        }
        $expected = self::sign($secret, $method, $route, $timestamp, $nonce, $opid, $body);
        return hash_equals($expected, strtolower($signature));
    }

    public static function timestamp_ok(int $timestamp, ?int $now = null): bool {
        $now = $now ?? time();
        return abs($now - $timestamp) <= self::WINDOW;
    }

    /** RFC 4122 v4 UUID. */
    public static function new_uuid(): string {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        $hex = bin2hex($b);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-'
            . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
    }

    public static function new_nonce(): string {
        return bin2hex(random_bytes(16));
    }

    /**
     * Build a signed, short-lived, single-purpose SSO ticket.
     * Ticket = b64url(json claims) . "." . b64url(HMAC(domain-separated key, b64url(json claims))).
     * The ticket is a bearer credential: never log or persist it.
     *
     * @param string $secret shared secret
     * @param array $claims must include jti, sub, usr, ret (sha256 of return URL)
     */
    public static function make_ticket(string $secret, array $claims, ?int $now = null): string {
        $now = $now ?? time();
        $claims['v'] = 1;
        $claims['typ'] = 'tm_sso';
        $claims['aud'] = 'aicc';
        $claims['iat'] = $now;
        $claims['exp'] = $now + self::SSO_TTL;
        $payload = self::b64u_encode(json_encode($claims));
        return $payload . '.' . self::b64u_encode(hash_hmac('sha256', $payload, self::ticket_key($secret), true));
    }

    /**
     * Verify a ticket (used by tests and by the peer-side reference implementation).
     *
     * @return array|null claims, or null when invalid/expired/wrong purpose
     */
    public static function parse_ticket(string $secret, string $ticket, ?int $now = null): ?array {
        $now = $now ?? time();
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
                || (int)($claims['exp'] ?? 0) < $now || (int)($claims['iat'] ?? 0) > $now + self::WINDOW) {
            return null;
        }
        return $claims;
    }

    private static function ticket_key(string $secret): string {
        // Domain separation: a request signature can never be replayed as a ticket signature.
        return hash_hmac('sha256', 'tm-bridge/sso-ticket/v1', $secret, true);
    }

    public static function b64u_encode(string $raw): string {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function b64u_decode(string $enc): string {
        $out = base64_decode(strtr($enc, '-_', '+/'), true);
        return $out === false ? '' : $out;
    }
}
