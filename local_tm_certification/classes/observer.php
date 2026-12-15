<?php
/**
 * Event callbacks for local_tm_certification.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class observer {

    /**
     * After admin saves user/editadvanced.php, apply injected candidate ID if posted.
     *
     * @param \core\event\user_updated $event
     */
    public static function user_updated(\core\event\user_updated $event): void {
        // Instructor bridge first: username revert / password policy / shared-profile push.
        // \Throwable (not only Exception) so a TypeError can never break core user updates.
        try {
            \local_tm_certification\bridge\hooks::user_updated((int)$event->objectid);
        } catch (\Throwable $e) {
            debugging('local_tm_certification bridge observer: ' . get_class($e), DEBUG_DEVELOPER);
        }

        require_once(__DIR__ . '/user_edit_candidate_field.php');
        user_edit_candidate_field::save_from_request((int)$event->objectid);

        require_once(__DIR__ . '/national_id_manager.php');
        national_id_manager::reconcile_after_external_write((int)$event->objectid);
    }

    /**
     * After Moodle deletes a user, perform conservative idempotent lifecycle cleanup.
     * Wrapped in try/catch so it never interrupts core user deletion.
     *
     * @param \core\event\user_deleted $event
     * @return void
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        try {
            \local_tm_certification\bridge\hooks::user_deleted((int)$event->objectid);
        } catch (\Throwable $e) {
            debugging('local_tm_certification bridge observer: ' . get_class($e), DEBUG_DEVELOPER);
        }
        try {
            require_once(__DIR__ . '/user_delete_lifecycle.php');
            user_delete_lifecycle::handle_user_deleted((int)$event->objectid, (int)$event->userid);
        } catch (\Throwable $e) {
            error_log('[local_tm_certification] user_deleted observer failed for userid='
                . (int)$event->objectid . ': ' . $e->getMessage());
        }
    }
}
