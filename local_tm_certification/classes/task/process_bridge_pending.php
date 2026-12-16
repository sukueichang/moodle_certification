<?php
/**
 * Instructor bridge: deliver S3 pending personal-data changes (every 5 minutes, overlap-protected).
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\task;

use local_tm_certification\bridge\profile_sync;

defined('MOODLE_INTERNAL') || die();

class process_bridge_pending extends \core\task\scheduled_task {

    public function get_name(): string {
        return get_string('task_process_bridge_pending', 'local_tm_certification');
    }

    public function execute(): void {
        $factory = \core\lock\lock_config::get_lock_factory('local_tm_certification_bridge');
        // Non-blocking: if a previous run is still going, skip this tick.
        $lock = $factory->get_lock('pending_flush', 0, 600);
        if (!$lock) {
            mtrace('local_tm_certification bridge: previous run still active, skipping.');
            return;
        }
        try {
            try {
                $reverted = profile_sync::reconcile_usernames();
            } catch (\Throwable $e) {
                profile_sync::log_reconcile_error($e);
                $reverted = 0;
            }
            $purged = profile_sync::purge_opid_cache();
            $stats = profile_sync::flush(240);
            $queued = profile_sync::drift_scan(50);
            mtrace('local_tm_certification bridge pending: due=' . $stats['due']
                . ' committed=' . $stats['committed'] . ' retry=' . $stats['retry']
                . ' dead_letter=' . $stats['dead_letter'] . ' dropped=' . $stats['dropped']
                . ' skipped_inactive=' . $stats['skipped_inactive']
                . ' drift_queued=' . $queued . ' opid_purged=' . $purged
                . ' usernames_reverted=' . $reverted);
        } finally {
            $lock->release();
        }
    }
}
