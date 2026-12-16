<?php
/**
 * Instructor bridge worker, every 5 minutes (D9). Overlap-safe (lock in processor).
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\task;

defined('MOODLE_INTERNAL') || die();

class bridge_sync extends \core\task\scheduled_task {

    public function get_name(): string {
        return get_string('task_bridge_sync', 'local_tm_certification');
    }

    public function execute(): void {
        $stats = \local_tm_certification\bridge\processor::run();
        mtrace('local_tm_certification bridge: ' . json_encode($stats));
    }
}
