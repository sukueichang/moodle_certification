<?php
/**
 * Course select that rejects overlapping level and instructor-resource courses.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class admin_setting_cert_course extends \admin_setting_configselect {

    /** @var string Level code, or "instructor" for the instructor resource course. */
    protected $slot;

    /**
     * @param string $slot
     * @param string $name
     * @param string $visiblename
     * @param string $description
     * @param string|int $defaultsetting
     * @param array $choices
     */
    public function __construct($slot, $name, $visiblename, $description, $defaultsetting, $choices) {
        $this->slot = (string)$slot;
        parent::__construct($name, $visiblename, $description, $defaultsetting, $choices);
    }

    /**
     * @param mixed $data
     * @return string Empty on success, otherwise a message and the value is not stored.
     */
    public function write_setting($data) {
        $courseid = (int)$data;
        if ($courseid > 0 && $this->conflicts($courseid)) {
            return get_string('setting_coursemap_conflict', 'local_tm_certification');
        }
        return parent::write_setting($data);
    }

    protected function conflicts(int $courseid): bool {
        require_once(__DIR__ . '/session_manager.php');
        require_once(__DIR__ . '/course_access_helper.php');
        if ($this->slot === 'instructor') {
            foreach (array_keys(session_manager::level_options()) as $level) {
                $mapped = (int)get_config('local_tm_certification', 'mapping_course_' . $level);
                if ($mapped === $courseid) {
                    return true;
                }
            }
            return false;
        }
        $zone = (int)get_config('local_tm_certification', course_access_helper::CFG_MAPPING_INSTRUCTOR);
        return $zone > 0 && $zone === $courseid;
    }
}
