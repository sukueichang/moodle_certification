<?php
/**
 * Instructor bridge integrity scan, every minute. Local only (no TM call), so it runs
 * while the bridge is off or TM is down. Bounds the window of a CSV rename-only row
 * (admin/tool/uploaduser fires no event for it) to one cron cycle.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\task;

defined('MOODLE_INTERNAL') || die();

class bridge_integrity extends \core\task\scheduled_task {

    public function get_name(): string {
        return get_string('task_bridge_integrity', 'local_tm_certification');
    }

    public function execute(): void {
        $stats = \local_tm_certification\bridge\integrity::scan();
        $conflicts = isset($stats['username_conflict']) ? (int)$stats['username_conflict'] : 0;
        if ($stats['username'] + $stats['password'] + $stats['auth'] + $conflicts > 0) {
            mtrace('local_tm_certification bridge integrity: ' . json_encode($stats));
        }
    }
}
