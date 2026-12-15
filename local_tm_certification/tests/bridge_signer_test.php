<?php
/**
 * Unit tests for the instructor bridge wire format (HMAC signature, window, SSO ticket).
 *
 * @package    local_tm_certification
 * @category   test
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification;

use local_tm_certification\bridge\bridge_exception;
use local_tm_certification\bridge\signer;

defined('MOODLE_INTERNAL') || die();

/**
 * @coversDefaultClass \local_tm_certification\bridge\signer
 */
class bridge_signer_test extends \basic_testcase {

    private const SECRET = 'unit-test-secret-unit-test-secret-0123';
    private const OPID = '123e4567-e89b-42d3-a456-426614174000';
    private const NONCE = '0123456789abcdef0123456789abcdef';

    /**
     * @covers ::canonical
     */
    public function test_canonical_is_locked_wire_format(): void {
        $body = '{"a":1}';
        $expected = "POST\nprofile/update\n1700000000\n" . self::NONCE . "\n" . self::OPID . "\n" . hash('sha256', $body);
        $this->assertSame($expected,
            signer::canonical('post', 'profile/update', 1700000000, self::NONCE, self::OPID, $body));
    }

    /**
     * @covers ::sign
     * @covers ::verify
     */
    public function test_sign_and_verify(): void {
        $sig = signer::sign(self::SECRET, 'POST', 'password/verify', 1700000000, self::NONCE, '', '{}');
        $this->assertSame(64, strlen($sig));
        $this->assertTrue(signer::verify(self::SECRET, $sig, 'POST', 'password/verify', 1700000000, self::NONCE, '', '{}'));
        // Any change of method/route/ts/nonce/opid/body or secret invalidates it.
        $this->assertFalse(signer::verify(self::SECRET, $sig, 'GET', 'password/verify', 1700000000, self::NONCE, '', '{}'));
        $this->assertFalse(signer::verify(self::SECRET, $sig, 'POST', 'password/update', 1700000000, self::NONCE, '', '{}'));
        $this->assertFalse(signer::verify(self::SECRET, $sig, 'POST', 'password/verify', 1700000001, self::NONCE, '', '{}'));
        $this->assertFalse(signer::verify(self::SECRET, $sig, 'POST', 'password/verify', 1700000000, 'x' . self::NONCE, '', '{}'));
        $this->assertFalse(signer::verify(self::SECRET, $sig, 'POST', 'password/verify', 1700000000, self::NONCE, self::OPID, '{}'));
        $this->assertFalse(signer::verify(self::SECRET, $sig, 'POST', 'password/verify', 1700000000, self::NONCE, '', '{"x":1}'));
        $this->assertFalse(signer::verify('other-secret', $sig, 'POST', 'password/verify', 1700000000, self::NONCE, '', '{}'));
        $this->assertFalse(signer::verify(self::SECRET, '', 'POST', 'password/verify', 1700000000, self::NONCE, '', '{}'));
    }

    /**
     * @covers ::timestamp_ok
     */
    public function test_timestamp_window(): void {
        $now = 1700000000;
        $this->assertTrue(signer::timestamp_ok($now, $now));
        $this->assertTrue(signer::timestamp_ok($now - signer::WINDOW, $now));
        $this->assertTrue(signer::timestamp_ok($now + signer::WINDOW, $now));
        $this->assertFalse(signer::timestamp_ok($now - signer::WINDOW - 1, $now));
        $this->assertFalse(signer::timestamp_ok($now + signer::WINDOW + 1, $now));
    }

    /**
     * @covers ::new_uuid
     * @covers ::new_nonce
     */
    public function test_generated_ids_match_contract_formats(): void {
        $this->assertSame(1, preg_match(signer::UUID_REGEX, signer::new_uuid()));
        $this->assertSame(1, preg_match(signer::NONCE_REGEX, signer::new_nonce()));
        $this->assertNotSame(signer::new_uuid(), signer::new_uuid());
    }

    /**
     * @covers ::make_ticket
     * @covers ::parse_ticket
     */
    public function test_sso_ticket_round_trip_expiry_and_tamper(): void {
        $now = 1700000000;
        $claims = ['jti' => self::OPID, 'sub' => 170, 'usr' => 'teacher1', 'ret' => hash('sha256', 'https://aicc.example/x')];
        $ticket = signer::make_ticket(self::SECRET, $claims, $now);

        $parsed = signer::parse_ticket(self::SECRET, $ticket, $now + 5);
        $this->assertSame(170, $parsed['sub']);
        $this->assertSame('tm_sso', $parsed['typ']);
        $this->assertSame($now + signer::SSO_TTL, $parsed['exp']);

        $this->assertNull(signer::parse_ticket(self::SECRET, $ticket, $now + signer::SSO_TTL + 1), 'expired');
        $this->assertNull(signer::parse_ticket('other-secret', $ticket, $now), 'wrong secret');
        $this->assertNull(signer::parse_ticket(self::SECRET, $ticket . 'x', $now), 'tampered signature');
        $parts = explode('.', $ticket);
        $forged = signer::b64u_encode(json_encode(['sub' => 1, 'typ' => 'tm_sso', 'aud' => 'aicc',
            'iat' => $now, 'exp' => $now + 1000])) . '.' . $parts[1];
        $this->assertNull(signer::parse_ticket(self::SECRET, $forged, $now), 'forged claims');
        $this->assertNull(signer::parse_ticket(self::SECRET, 'garbage', $now));
    }

    /**
     * A request signature must never be accepted as a ticket signature (domain separation).
     *
     * @covers ::parse_ticket
     */
    public function test_request_signature_cannot_be_used_as_ticket_signature(): void {
        $now = 1700000000;
        $payload = signer::b64u_encode(json_encode(['typ' => 'tm_sso', 'aud' => 'aicc', 'iat' => $now, 'exp' => $now + 60]));
        $fake = $payload . '.' . signer::b64u_encode(hash_hmac('sha256', $payload, self::SECRET, true));
        $this->assertNull(signer::parse_ticket(self::SECRET, $fake, $now));
    }

    /**
     * @covers \local_tm_certification\bridge\bridge_exception
     */
    public function test_error_codes_map_to_http(): void {
        $this->assertSame(401, (new bridge_exception(bridge_exception::AUTH_FAIL))->httpstatus);
        $this->assertSame(409, (new bridge_exception(bridge_exception::CONFLICT))->httpstatus);
        $this->assertSame(422, (new bridge_exception(bridge_exception::AUTH_UNSUPPORTED_PASSWORD))->httpstatus);
        $this->assertSame(429, (new bridge_exception(bridge_exception::RATE_LIMITED))->httpstatus);
        $this->assertSame(403, (new bridge_exception(bridge_exception::PEER_DISABLED))->httpstatus);
        $this->assertSame(400, (new bridge_exception(bridge_exception::VALIDATION))->httpstatus);
        $this->assertSame(503, (new bridge_exception(bridge_exception::UNCERTAIN))->httpstatus);
    }
}
