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
        require_once(__DIR__ . '/user_edit_candidate_field.php');
        user_edit_candidate_field::save_from_request((int)$event->objectid);

        // Instructor bridge: profile sync + username revert for linked instructors.
        // Runs AFTER the write (never a pre-write block) and must never break the user save.
        try {
            \local_tm_certification\bridge\profile_sync::on_user_updated((int)$event->objectid);
        } catch (\Throwable $e) {
            debugging('local_tm_certification bridge user_updated failed: ' . get_class($e), DEBUG_DEVELOPER);
        }
    }

    /**
     * Parent account deleted: the link becomes deleted_parent (history on the peer is kept; login is refused).
     *
     * @param \core\event\user_deleted $event
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        global $DB;
        try {
            $link = \local_tm_certification\bridge\idlink::get_by_parent((int)$event->objectid);
            if ($link) {
                \local_tm_certification\bridge\idlink::set_status(
                    (int)$link->id, \local_tm_certification\bridge\idlink::STATUS_DELETED_PARENT);
                $DB->delete_records('local_tm_cert_bridge_pend', ['linkid' => $link->id]);
            }
        } catch (\Throwable $e) {
            debugging('local_tm_certification bridge user_deleted failed: ' . get_class($e), DEBUG_DEVELOPER);
        }
    }
}
