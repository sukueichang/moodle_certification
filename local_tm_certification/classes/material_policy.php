<?php
/**
 * Pure authorization rules for the AICC material center.
 *
 * Enrol status values match enrolment_manager: 0 pending, 1 approved, 2 cancelled.
 * Qualification expiry is intentionally not an input: a natural expiry keeps access.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class material_policy {

    const ENROL_PENDING = 0;
    const ENROL_APPROVED = 1;
    const ENROL_CANCELLED = 2;

    /**
     * @param int $status local_tm_cert_enrols.status
     */
    public static function status_grants(int $status): bool {
        return $status === self::ENROL_APPROVED;
    }

    /**
     * Any approved roster row grants the level. Pending and cancelled do not.
     * Cancelling one row does not revoke a grant that another approved row still holds.
     *
     * @param int[] $statuses
     */
    public static function any_status_grants(array $statuses): bool {
        foreach ($statuses as $status) {
            if (self::status_grants((int)$status)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param bool $deleted
     * @param bool $suspended
     * @param string $auth
     */
    public static function account_blocks(bool $deleted, bool $suspended, string $auth): bool {
        if ($deleted || $suspended) {
            return true;
        }
        if ($auth === 'nologin') {
            return true;
        }
        return false;
    }

    /**
     * Level materials. Instructor identity is not limited by per-level qualification expiry.
     *
     * @param int[] $statuses
     */
    public static function may_read_level(
        bool $accountblocked,
        array $statuses,
        bool $isinstructor,
        bool $isexaminee = false
    ): bool {
        if ($accountblocked) {
            return false;
        }
        if ($isinstructor || $isexaminee) {
            return true;
        }
        return self::any_status_grants($statuses);
    }

    /**
     * Instructor library. Revoked identity removes it. Natural expiry does not.
     */
    public static function may_read_instructor_library(bool $accountblocked, bool $isinstructor): bool {
        if ($accountblocked || !$isinstructor) {
            return false;
        }
        return true;
    }
}
