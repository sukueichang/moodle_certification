<?php
/**
 * Admin setting: peer (AICC) site URL. Must be https and a bare site root.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\bridge;

defined('MOODLE_INTERNAL') || die();

require_once($GLOBALS['CFG']->libdir . '/adminlib.php');

class admin_setting_peer_url extends \admin_setting_configtext {

    public function __construct(string $name, string $visiblename, string $description) {
        parent::__construct($name, $visiblename, $description, '', PARAM_RAW_TRIMMED, 60);
    }

    public function validate($data) {
        $data = trim((string)$data);
        if ($data === '') {
            return true;
        }
        $parts = parse_url($data);
        if (!$parts || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
                || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])
                || preg_match('/\s/', $data)) {
            return get_string('setting_bridge_peer_wwwroot_invalid', 'local_tm_certification');
        }
        return true;
    }

    public function write_setting($data) {
        $data = config::normalise_root((string)$data);
        return parent::write_setting($data);
    }
}
