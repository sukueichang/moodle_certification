<?php
/**
 * Account deletion lifecycle prevention for local_tm_certification.
 *
 * Captures pre-deletion inspection snapshots in local_tm_certification_pre_user_delete()
 * before Moodle core delete_user() strips grade_grades, user_enrolments,
 * role_assignments, and user_info_data, then performs conservative, idempotent
 * cleanup in \core\event\user_deleted.
 *
 * Invariants:
 * - NEVER auto-deletes quiz_attempts (even inprogress ones).
 * - NEVER auto-releases local_tm_cert_candidates when pre-delete snapshot is missing,
 *   stale, or failed; when any protected history/grades exist; when grade history
 *   cannot be trusted without zero pre-delete grades; or when user.deleted != 1.
 * - NEVER logs plaintext national IDs, passwords, or password hashes.
 * - NEVER throws out of Moodle core user deletion hooks.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/orphan_cleanup_manager.php');
require_once(__DIR__ . '/national_id_helper.php');

class user_delete_lifecycle {

    /** Maximum age (seconds) for a pre_user_delete snapshot to match user_deleted. */
    public const SNAPSHOT_TTL_SECONDS = 300;

    /** @var array<int, array> In-memory pre-deletion inspection snapshots keyed by userid. */
    private static $predeletesnapshots = [];

    /** @var array<int, bool> User IDs already processed by handle_user_deleted() in this request. */
    private static $processeduserids = [];

    /**
     * Reset in-memory runtime state (intended for automated tests).
     *
     * @return void
     */
    public static function reset_runtime_state(): void {
        self::$predeletesnapshots = [];
        self::$processeduserids = [];
    }

    /**
     * Capture pre-deletion inspection snapshot before Moodle delete_user() removes
     * grade_grades, user_enrolments, role_assignments, and user_info_data.
     *
     * @param \stdClass $user
     * @return void
     */
    public static function handle_pre_user_delete(\stdClass $user): void {
        $userid = isset($user->id) ? (int)$user->id : 0;
        if ($userid <= 1) {
            return;
        }

        try {
            $inspection = orphan_cleanup_manager::inspect_user($userid, true);
            self::$predeletesnapshots[$userid] = [
                'userid' => $userid,
                'captured_at' => time(),
                'inspection' => $inspection,
                'username' => isset($user->username) ? (string)$user->username : '',
            ];
        } catch (\Throwable $e) {
            // Never break Moodle core delete_user(). Leave snapshot unset so
            // handle_user_deleted() conservatively keeps candidate ID for admin review.
            unset(self::$predeletesnapshots[$userid]);
            error_log('[local_tm_certification] pre_user_delete snapshot failed for userid='
                . $userid . ': ' . $e->getMessage());
        }
    }

    /**
     * Handle \core\event\user_deleted conservatively and idempotently.
     *
     * @param int $userid  Deleted user's ID ($event->objectid).
     * @param int $actorid Actor user ID ($event->userid).
     * @return array Summary of lifecycle actions taken.
     */
    public static function handle_user_deleted(int $userid, int $actorid = 0): array {
        global $DB;

        $userid = (int)$userid;
        $actorid = (int)$actorid;

        if ($userid <= 1) {
            return ['skipped' => true, 'reason' => 'invalid_userid'];
        }

        if (isset(self::$processeduserids[$userid])) {
            return ['skipped' => true, 'reason' => 'already_processed'];
        }

        // Verify actual DB state: never clean if deletion failed or did not complete.
        $u = $DB->get_record('user', ['id' => $userid], 'id, deleted', IGNORE_MISSING);
        if (!$u || (int)$u->deleted !== 1) {
            return ['skipped' => true, 'reason' => 'user_not_deleted'];
        }

        self::$processeduserids[$userid] = true;

        $snap = isset(self::$predeletesnapshots[$userid]) ? self::$predeletesnapshots[$userid] : null;
        unset(self::$predeletesnapshots[$userid]);

        $dbman = $DB->get_manager();
        $post = orphan_cleanup_manager::inspect_user($userid);

        $result = [
            'skipped' => false,
            'userid' => $userid,
            'snapshot_present' => ($snap !== null),
            'candidate_released' => false,
            'candidate_skip_reason' => '',
            'niduniq_cleaned' => false,
            'pwbackup_cleaned' => false,
        ];

        // 1. Candidate ID release (strictly conservative; never touches quiz_attempts).
        $candrecid = (int)$post['orphan_records']['candidate_rec_id'];
        $candidateid = (string)$post['orphan_records']['candidateid'];

        if ($candrecid <= 0) {
            $result['candidate_skip_reason'] = 'no_candidate_record';
        } else {
            $skipreason = self::evaluate_candidate_release_block($snap, $post);
            if ($skipreason !== '') {
                $result['candidate_skip_reason'] = $skipreason;
            } else if ($dbman->table_exists('local_tm_cert_candidates')) {
                $pre = $snap['inspection'];
                $transaction = $DB->start_delegated_transaction();
                $DB->delete_records('local_tm_cert_candidates', ['userid' => $userid]);
                self::insert_orphan_log(
                    $userid,
                    orphan_cleanup_manager::STATE_DELETED_USER,
                    orphan_cleanup_manager::CAT_A_CLEAN,
                    'lifecycle_release_candidate',
                    'completed',
                    $actorid,
                    'user_deleted_event',
                    [
                        'candidateid' => $candidateid,
                        'candidate_rec_id' => $candrecid,
                        'pre_protection' => $pre['protection'],
                        'post_protection' => $post['protection'],
                        'history_config' => $pre['history_config'],
                    ]
                );
                $transaction->allow_commit();
                $result['candidate_released'] = true;
            }
        }

        // 2. Independent idempotent cleanup of local_tm_cert_niduniq.
        if ($dbman->table_exists('local_tm_cert_niduniq')) {
            $nidrows = $DB->get_records('local_tm_cert_niduniq', ['userid' => $userid], 'id ASC', 'id, nationalid');
            if (!empty($nidrows) && (int)$post['orphan_records']['profile_nid_count'] === 0) {
                $maskedlist = [];
                foreach ($nidrows as $nrow) {
                    $maskedlist[] = national_id_helper::mask((string)$nrow->nationalid);
                }
                $now = time();
                $ip = self::client_ip();

                $transaction = $DB->start_delegated_transaction();
                $DB->delete_records('local_tm_cert_niduniq', ['userid' => $userid]);
                if ($dbman->table_exists('local_tm_cert_nidaudit')) {
                    foreach ($maskedlist as $masked) {
                        $DB->insert_record('local_tm_cert_nidaudit', (object)[
                            'actorid' => $actorid,
                            'targetuserid' => $userid,
                            'action' => national_id_helper::ACTION_CLEAR,
                            'oldmasked' => $masked,
                            'newmasked' => null,
                            'timecreated' => $now,
                            'ip' => $ip !== '' ? \core_text::substr($ip, 0, 45) : null,
                        ]);
                    }
                }
                self::insert_orphan_log(
                    $userid,
                    orphan_cleanup_manager::STATE_DELETED_USER,
                    (string)$post['category'],
                    'lifecycle_cleanup_niduniq',
                    'completed',
                    $actorid,
                    'user_deleted_event',
                    [
                        'oldmasked' => implode(', ', $maskedlist),
                        'deleted_rows' => count($nidrows),
                    ],
                    $now,
                    $ip
                );
                $transaction->allow_commit();
                $result['niduniq_cleaned'] = true;
            }
        }

        // 3. Independent idempotent cleanup of local_tm_cert_pwbackup (count only, never hash).
        if ($dbman->table_exists('local_tm_cert_pwbackup')) {
            $pwcount = (int)$DB->count_records('local_tm_cert_pwbackup', ['userid' => $userid]);
            if ($pwcount > 0) {
                $transaction = $DB->start_delegated_transaction();
                $DB->delete_records('local_tm_cert_pwbackup', ['userid' => $userid]);
                self::insert_orphan_log(
                    $userid,
                    orphan_cleanup_manager::STATE_DELETED_USER,
                    (string)$post['category'],
                    'lifecycle_cleanup_pwbackup',
                    'completed',
                    $actorid,
                    'user_deleted_event',
                    [
                        'deleted_rows' => $pwcount,
                    ]
                );
                $transaction->allow_commit();
                $result['pwbackup_cleaned'] = true;
            }
        }

        return $result;
    }

    /**
     * Release local_tm_cert_niduniq for a user being deleted via enrolment_manager::remove_from_roster().
     * Idempotent: if no niduniq row exists, returns false with zero audit entries.
     * Subsequent \core\event\user_deleted sees 0 rows and skips cleanly.
     *
     * @param int    $userid
     * @param int    $actorid
     * @param string $reason
     * @return bool True if niduniq row(s) were deleted, false if already clean/absent.
     */
    public static function release_niduniq_for_deleted_user(
        int $userid,
        int $actorid = 0,
        string $reason = 'roster_remove_delete_user'
    ): bool {
        global $DB;

        $userid = (int)$userid;
        $actorid = (int)$actorid;
        if ($userid <= 1) {
            return false;
        }

        $dbman = $DB->get_manager();
        if (!$dbman->table_exists('local_tm_cert_niduniq')) {
            return false;
        }

        $nidrows = $DB->get_records('local_tm_cert_niduniq', ['userid' => $userid], 'id ASC', 'id, nationalid');
        if (empty($nidrows)) {
            return false;
        }

        $maskedlist = [];
        foreach ($nidrows as $nrow) {
            $maskedlist[] = national_id_helper::mask((string)$nrow->nationalid);
        }

        $u = $DB->get_record('user', ['id' => $userid], 'id, deleted', IGNORE_MISSING);
        if (!$u) {
            $accountstate = orphan_cleanup_manager::STATE_MISSING_USER;
        } else if ((int)$u->deleted === 1) {
            $accountstate = orphan_cleanup_manager::STATE_DELETED_USER;
        } else {
            $accountstate = orphan_cleanup_manager::STATE_ACTIVE_USER;
        }

        $now = time();
        $ip = self::client_ip();

        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('local_tm_cert_niduniq', ['userid' => $userid]);
        if ($dbman->table_exists('local_tm_cert_nidaudit')) {
            foreach ($maskedlist as $masked) {
                $DB->insert_record('local_tm_cert_nidaudit', (object)[
                    'actorid' => $actorid,
                    'targetuserid' => $userid,
                    'action' => national_id_helper::ACTION_CLEAR,
                    'oldmasked' => $masked,
                    'newmasked' => null,
                    'timecreated' => $now,
                    'ip' => $ip !== '' ? \core_text::substr($ip, 0, 45) : null,
                ]);
            }
        }
        self::insert_orphan_log(
            $userid,
            $accountstate,
            orphan_cleanup_manager::CAT_A_CLEAN,
            'lifecycle_cleanup_niduniq',
            'completed',
            $actorid,
            $reason,
            [
                'oldmasked' => implode(', ', $maskedlist),
                'deleted_rows' => count($nidrows),
            ],
            $now,
            $ip
        );
        $transaction->allow_commit();

        return true;
    }

    /**
     * Evaluate whether auto-releasing local_tm_cert_candidates must be blocked.
     *
     * @param array|null $snap Pre-deletion snapshot entry or null.
     * @param array      $post Post-deletion inspection result.
     * @return string Empty string when safe to release; non-empty reason code when blocked.
     */
    private static function evaluate_candidate_release_block(?array $snap, array $post): string {
        if ($snap === null || empty($snap['inspection']) || !is_array($snap['inspection'])) {
            return 'missing_pre_delete_snapshot';
        }

        $capturedat = isset($snap['captured_at']) ? (int)$snap['captured_at'] : 0;
        if ($capturedat <= 0 || (time() - $capturedat) > self::SNAPSHOT_TTL_SECONDS) {
            return 'stale_pre_delete_snapshot';
        }

        $pre = $snap['inspection'];
        $precategory = isset($pre['category']) ? (string)$pre['category'] : '';
        if ($precategory !== orphan_cleanup_manager::CAT_A_CLEAN) {
            return 'pre_delete_not_clean:' . $precategory;
        }

        $preprot = isset($pre['protection']) && is_array($pre['protection']) ? $pre['protection'] : [];
        if (!array_key_exists('grade_grades_all', $preprot) || !array_key_exists('grade_grades_history_all', $preprot)) {
            return 'incomplete_pre_delete_snapshot';
        }
        $pregradeall = (int)$preprot['grade_grades_all'];
        $pregradehistall = (int)$preprot['grade_grades_history_all'];
        $prezerogrades = ($pregradeall === 0 && $pregradehistall === 0);

        if (!$prezerogrades) {
            return 'pre_delete_grades_present';
        }

        $prehistcfg = isset($pre['history_config']) && is_array($pre['history_config'])
            ? $pre['history_config']
            : [];
        if (empty($prehistcfg['history_trustworthy']) && !$prezerogrades) {
            return 'history_untrusted';
        }

        if (!isset($post['account_state']) || $post['account_state'] !== orphan_cleanup_manager::STATE_DELETED_USER) {
            return 'post_delete_not_deleted_user';
        }

        $postcategory = isset($post['category']) ? (string)$post['category'] : '';
        if ($postcategory !== orphan_cleanup_manager::CAT_A_CLEAN) {
            return 'post_delete_not_clean:' . $postcategory;
        }

        $postprot = isset($post['protection']) && is_array($post['protection']) ? $post['protection'] : [];
        $postgradeall = isset($postprot['grade_grades_all']) ? (int)$postprot['grade_grades_all'] : 0;
        $postgradehistall = isset($postprot['grade_grades_history_all']) ? (int)$postprot['grade_grades_history_all'] : 0;
        if ($postgradeall > 0 || $postgradehistall > 0) {
            return 'post_delete_grades_present';
        }

        return '';
    }

    /**
     * Insert an audit row into local_tm_cert_orphan_log if the table exists.
     *
     * @param int         $targetuserid
     * @param string      $accountstate
     * @param string      $category
     * @param string      $action
     * @param string      $status
     * @param int         $actorid
     * @param string      $reason
     * @param array       $details
     * @param int|null    $now
     * @param string|null $ip
     * @return int Inserted log record ID, or 0 if table does not exist.
     */
    private static function insert_orphan_log(
        int $targetuserid,
        string $accountstate,
        string $category,
        string $action,
        string $status,
        int $actorid,
        string $reason,
        array $details,
        ?int $now = null,
        ?string $ip = null
    ): int {
        global $DB;

        if (!$DB->get_manager()->table_exists('local_tm_cert_orphan_log')) {
            return 0;
        }

        $cleanreason = trim($reason);
        if ($cleanreason === '') {
            $cleanreason = null;
        } else {
            $cleanreason = \core_text::substr($cleanreason, 0, 255);
        }

        $resolvedip = $ip !== null ? $ip : self::client_ip();
        if ($resolvedip !== '') {
            $resolvedip = \core_text::substr($resolvedip, 0, 45);
        } else {
            $resolvedip = null;
        }

        $rec = (object)[
            'targetuserid' => $targetuserid,
            'accountstate' => $accountstate,
            'category' => $category,
            'action' => $action,
            'status' => $status,
            'actorid' => $actorid,
            'reason' => $cleanreason,
            'detailsjson' => json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'ip' => $resolvedip,
            'timecreated' => $now !== null ? $now : time(),
        ];

        return (int)$DB->insert_record('local_tm_cert_orphan_log', $rec);
    }

    /**
     * Resolve client IP address safely.
     *
     * @return string
     */
    private static function client_ip(): string {
        if (function_exists('getremoteaddr')) {
            return (string)getremoteaddr(null);
        }
        return '';
    }
}
