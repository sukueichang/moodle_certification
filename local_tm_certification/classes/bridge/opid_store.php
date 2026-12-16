<?php
/**
 * opid idempotency cache and nonce replay guard (table local_tm_cert_bridge_opid).
 *
 * Stored results are sanitized API envelopes only. Never store passwords,
 * hashes, tickets or the shared secret here.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

defined('MOODLE_INTERNAL') || die();

class opid_store {

    public const TABLE = 'local_tm_cert_bridge_opid';

    public const KIND_OP = 'op';
    public const KIND_NONCE = 'nonce';
    public const KIND_JTI = 'jti';
    public const JTI_TTL = 86400;

    public const NONCE_TTL = 900;
    public const OP_TTL = 86400;

    /**
     * Claim a nonce. False means it was already used (replay).
     */
    public static function claim_nonce(string $nonce): bool {
        return self::insert(self::KIND_NONCE, $nonce, '', self::NONCE_TTL, 'seen');
    }

    /**
     * Consume an SSO ticket id exactly once. False means it was already used.
     */
    public static function claim_jti(string $jti): bool {
        return self::insert(self::KIND_JTI, $jti, 'sso/redeem', self::JTI_TTL, 'used');
    }

    /**
     * Cached success for an inbound write: ['bodyhash'=>..., 'response'=>array] or null.
     *
     * @return array|null
     */
    public static function cached_entry(string $opid, string $route): ?array {
        $data = self::cached_result($opid, $route);
        return (is_array($data) && isset($data['bodyhash'], $data['response'])) ? $data : null;
    }

    public static function finish_entry(string $opid, string $bodyhash, array $response): void {
        self::finish($opid, ['bodyhash' => $bodyhash, 'response' => $response]);
    }

    /**
     * Start an operation. False means another request already owns this opid.
     */
    public static function begin(string $opid, string $endpoint): bool {
        return self::insert(self::KIND_OP, $opid, $endpoint, self::OP_TTL, 'running');
    }

    /**
     * @return \stdClass|null
     */
    public static function find(string $opid) {
        global $DB;
        $row = $DB->get_record(self::TABLE, ['kind' => self::KIND_OP, 'opid' => $opid], '*', IGNORE_MISSING);
        return $row ?: null;
    }

    /**
     * Cached envelope for a finished operation, or null.
     *
     * @return array|null
     */
    public static function cached_result(string $opid, string $endpoint): ?array {
        $row = self::find($opid);
        if (!$row || $row->status !== 'done' || (string)$row->endpoint !== $endpoint || (int)$row->expires < time()) {
            return null;
        }
        $data = json_decode((string)$row->resultjson, true);
        return is_array($data) ? $data : null;
    }

    public static function finish(string $opid, array $envelope, string $status = 'done'): void {
        global $DB;
        $row = self::find($opid);
        if (!$row) {
            return;
        }
        $row->status = $status;
        $row->resultjson = json_encode(crypto::redact($envelope), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $DB->update_record(self::TABLE, $row);
    }

    /**
     * Drop an unfinished claim so the peer can retry the same opid.
     */
    public static function abandon(string $opid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['kind' => self::KIND_OP, 'opid' => $opid, 'status' => 'running']);
    }

    public static function purge(): int {
        global $DB;
        $n = $DB->count_records_select(self::TABLE, 'expires < ?', [time()]);
        if ($n > 0) {
            $DB->delete_records_select(self::TABLE, 'expires < ?', [time()]);
        }
        return $n;
    }

    private static function insert(string $kind, string $opid, string $endpoint, int $ttl, string $status): bool {
        global $DB;
        $now = time();
        $row = (object)[
            'kind' => $kind,
            'opid' => substr($opid, 0, 64),
            'endpoint' => $endpoint === '' ? null : substr($endpoint, 0, 40),
            'status' => $status,
            'resultjson' => null,
            'timecreated' => $now,
            'expires' => $now + $ttl,
        ];
        try {
            $DB->insert_record(self::TABLE, $row);
            return true;
        } catch (\dml_exception $e) {
            if ($DB->record_exists(self::TABLE, ['kind' => $kind, 'opid' => $row->opid])) {
                // Expired leftovers must not block forever.
                $old = $DB->get_record(self::TABLE, ['kind' => $kind, 'opid' => $row->opid]);
                if ($old && (int)$old->expires < $now) {
                    $DB->delete_records(self::TABLE, ['id' => $old->id]);
                    try {
                        $DB->insert_record(self::TABLE, $row);
                        return true;
                    } catch (\dml_exception $e2) {
                        return false;
                    }
                }
                return false;
            }
            throw $e;
        }
    }
}
