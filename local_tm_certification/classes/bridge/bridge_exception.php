<?php
/**
 * Machine-coded bridge error (maps to API_CONTRACT error codes).
 *
 * @package    local_tm_certification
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
