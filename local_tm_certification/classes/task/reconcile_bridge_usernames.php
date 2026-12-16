<?php
/**
 * Instructor bridge: restore username_at_link for linked instructors every minute.
 *
 * tool_uploaduser "rename only" rows change mdl_user.username with $DB->set_field and fire no event, so the
 * user_updated observer never sees them. Without Core changes this task bounds that window to one cron minute.
 * It only reconciles usernames: no peer calls, no queue delivery, independent of the bridge switch.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\task;

use local_tm_certification\bridge\profile_sync;

defined('MOODLE_INTERNAL') || die();

class reconcile_bridge_usernames extends \core\task\scheduled_task {

    /** Worst-case minutes a CSV rename stays visible, assuming cron runs every minute (must match db/tasks.php). */
    public const RESIDUAL_WINDOW_MINUTES = 1;

    public function get_name(): string {
        return get_string('task_reconcile_bridge_usernames', 'local_tm_certification');
    }

    public function execute(): void {
        $factory = \core\lock\lock_config::get_lock_factory('local_tm_certification_bridge');
        $lock = $factory->get_lock('username_reconcile', 0, 120);
        if (!$lock) {
            mtrace('local_tm_certification bridge: username reconcile still active, skipping.');
            return;
        }
        try {
            $reverted = profile_sync::reconcile_usernames();
            if ($reverted > 0) {
                mtrace('local_tm_certification bridge username reconcile: usernames_reverted=' . $reverted);
            }
        } finally {
            $lock->release();
        }
    }
}
