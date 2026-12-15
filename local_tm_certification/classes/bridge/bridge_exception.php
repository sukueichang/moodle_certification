<?php
/**
 * Machine-coded error thrown by inbound bridge handlers (wire protocol v1).
 *
 * Wire body: {"ok":false,"error":"<code>","detail":"<short machine detail>"}.
 * HTTP: validation 400, auth_fail 401, peer_disabled 403, conflict 409,
 * auth_unsupported_password 422, rate_limited 429, uncertain 503.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\bridge;

defined('MOODLE_INTERNAL') || die();

class bridge_exception extends \Exception {

    public const PEER_DISABLED = 'peer_disabled';
    public const AUTH_FAIL = 'auth_fail';
    public const CONFLICT = 'conflict';
    public const UNCERTAIN = 'uncertain';
    public const RATE_LIMITED = 'rate_limited';
    public const VALIDATION = 'validation';
    public const AUTH_UNSUPPORTED_PASSWORD = 'auth_unsupported_password';

    /** @var string */
    public $errcode;
    /** @var int */
    public $httpstatus;
    /** @var string Short machine detail (never user input, never secrets). */
    public $detail;

    public function __construct(string $errcode, string $detail = '') {
        parent::__construct($errcode);
        $this->errcode = $errcode;
        $this->detail = $detail;
        $this->httpstatus = self::http_for($errcode);
    }

    public static function http_for(string $errcode): int {
        switch ($errcode) {
            case self::VALIDATION:
                return 400;
            case self::AUTH_FAIL:
                return 401;
            case self::PEER_DISABLED:
                return 403;
            case self::CONFLICT:
                return 409;
            case self::AUTH_UNSUPPORTED_PASSWORD:
                return 422;
            case self::RATE_LIMITED:
                return 429;
            case self::UNCERTAIN:
            default:
                return 503;
        }
    }
}
