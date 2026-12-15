<?php
/**
 * Admin setting: shared HMAC secret (masked; minimum length enforced). Never echoed in clear text by this class.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\bridge;

defined('MOODLE_INTERNAL') || die();

require_once($GLOBALS['CFG']->libdir . '/adminlib.php');

class admin_setting_shared_secret extends \admin_setting_configpasswordunmask {

    public const MIN_LENGTH = 32;

    public function __construct(string $name, string $visiblename, string $description) {
        parent::__construct($name, $visiblename, $description, '');
    }

    public function validate($data) {
        $data = (string)$data;
        if ($data === '') {
            return true;
        }
        if (strlen($data) < self::MIN_LENGTH || preg_match('/\s/', $data)) {
            return get_string('setting_bridge_secret_weak', 'local_tm_certification', self::MIN_LENGTH);
        }
        return true;
    }
}
