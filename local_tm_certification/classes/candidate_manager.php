<?php
/**
 * Lifelong examinee candidate ID allocation.
 *
 * Format: [ROC year 3 digits][serial 3 digits], e.g. 2026 -> 115001.
 * Continuity: next ID = max(plugin table, existing Moodle usernames matching the pattern) + 1
 * for the current ROC year. Never overwrite an existing ID.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class candidate_manager {

    public const SCENARIO_NEW = 'new';
    public const SCENARIO_ISSUE_ID = 'issue_id';
    public const SCENARIO_KEEP_ID = 'keep_id';

    public static function roc_year(?int $timestamp = null): int {
        return (int)date('Y', $timestamp ?? time()) - 1911;
    }

    /**
     * Default Moodle login password for an examinee: Tmai + candidate ID.
     */
    public static function default_password_for(string $candidateid): string {
        $candidateid = trim($candidateid);
        return 'Tmai' . $candidateid;
    }

    /**
     * True when value looks like a certification candidate ID (6 digits).
     */
    public static function is_candidate_id_format(string $value): bool {
        return (bool)preg_match('/^\d{6}$/', trim($value));
    }

    /**
     * Resolve candidate ID for a user: plugin table first, then username fallback.
     */
    public static function get_candidate_id(int $userid): ?string {
        global $DB;

        $val = $DB->get_field('local_tm_cert_candidates', 'candidateid', ['userid' => $userid]);
        if ($val !== false && self::is_candidate_id_format((string)$val)) {
            return (string)$val;
        }

        $username = $DB->get_field('user', 'username', ['id' => $userid, 'deleted' => 0]);
        if ($username !== false && self::is_candidate_id_format((string)$username)) {
            return (string)$username;
        }
        return null;
    }

    /**
     * Map userid => candidateid for a set of users.
     *
     * @param int[] $userids
     * @return array<int,string>
     */
    public static function get_candidate_ids_for_users(array $userids): array {
        $out = [];
        foreach ($userids as $userid) {
            $cid = self::get_candidate_id((int)$userid);
            if ($cid !== null) {
                $out[(int)$userid] = $cid;
            }
        }
        return $out;
    }

    /**
     * Admin override of lifelong candidate ID (username / password unchanged).
     *
     * Empty input is allowed only when the user has no binding yet (no-op).
     * Clearing an existing ID is rejected.
     *
     * @throws \moodle_exception
     */
    public static function change_candidate_id(int $userid, string $candidateid, int $changedby = 0): void {
        global $DB, $USER;

        if ($userid < 2) {
            throw new \moodle_exception('error_candidate_allocate_failed', 'local_tm_certification');
        }

        $candidateid = trim($candidateid);
        $existing = $DB->get_record('local_tm_cert_candidates', ['userid' => $userid]);
        $current = $existing ? trim((string)$existing->candidateid) : '';

        if ($candidateid === '') {
            if ($current === '') {
                return;
            }
            throw new \moodle_exception('error_candidate_id_cannot_clear', 'local_tm_certification');
        }

        if (!self::is_candidate_id_format($candidateid)) {
            throw new \moodle_exception('error_candidate_id_invalid', 'local_tm_certification');
        }

        if ($current === $candidateid) {
            return;
        }

        $taken = $DB->get_record('local_tm_cert_candidates', ['candidateid' => $candidateid]);
        if ($taken && (int)$taken->userid !== $userid) {
            if (self::is_binding_reclaimable((int)$taken->userid)) {
                $DB->delete_records('local_tm_cert_candidates', ['id' => (int)$taken->id]);
            } else {
                throw new \moodle_exception(
                    'error_candidate_id_in_use',
                    'local_tm_certification',
                    '',
                    $candidateid
                );
            }
        }

        $changedby = $changedby > 0 ? $changedby : (int)$USER->id;
        if ($existing) {
            $existing->candidateid = $candidateid;
            $DB->update_record('local_tm_cert_candidates', $existing);
            return;
        }

        self::bind_candidate_id($userid, $candidateid, $changedby);
    }

    /**
     * Form-friendly validation for {@see change_candidate_id()} (null = ok).
     */
    public static function validate_candidate_id_change(int $userid, string $candidateid): ?string {
        try {
            // Dry-run style checks without writing — mirror change_candidate_id rules.
            $candidateid = trim($candidateid);
            global $DB;
            $existing = $DB->get_record('local_tm_cert_candidates', ['userid' => $userid]);
            $current = $existing ? trim((string)$existing->candidateid) : '';

            if ($candidateid === '') {
                if ($current === '') {
                    return null;
                }
                return get_string('error_candidate_id_cannot_clear', 'local_tm_certification');
            }
            if (!self::is_candidate_id_format($candidateid)) {
                return get_string('error_candidate_id_invalid', 'local_tm_certification');
            }
            if ($current === $candidateid) {
                return null;
            }
            $taken = $DB->get_record('local_tm_cert_candidates', ['candidateid' => $candidateid]);
            if ($taken && (int)$taken->userid !== $userid && !self::is_binding_reclaimable((int)$taken->userid)) {
                return get_string('error_candidate_id_in_use', 'local_tm_certification', $candidateid);
            }
            return null;
        } catch (\Throwable $e) {
            return get_string('error_candidate_allocate_failed', 'local_tm_certification');
        }
    }

    /**
     * Bind an already-chosen candidate ID to a user (idempotent).
     *
     * If the ID is held by a missing/deleted Moodle user, reclaim it.
     * If held by another active user, throw a clear conflict error.
     */
    public static function bind_candidate_id(int $userid, string $candidateid, int $createdby = 0): void {
        global $DB, $USER;

        $candidateid = trim($candidateid);
        if (!self::is_candidate_id_format($candidateid)) {
            throw new \moodle_exception('error_candidate_allocate_failed', 'local_tm_certification');
        }
        $existing = $DB->get_record('local_tm_cert_candidates', ['userid' => $userid]);
        if ($existing) {
            return;
        }

        $taken = $DB->get_record('local_tm_cert_candidates', ['candidateid' => $candidateid]);
        if ($taken && (int)$taken->userid !== $userid) {
            if (self::is_binding_reclaimable((int)$taken->userid)) {
                $DB->delete_records('local_tm_cert_candidates', ['id' => (int)$taken->id]);
            } else {
                throw new \moodle_exception(
                    'error_candidate_id_in_use',
                    'local_tm_certification',
                    '',
                    $candidateid
                );
            }
        }

        $record = new \stdClass();
        $record->userid = $userid;
        $record->candidateid = $candidateid;
        $record->timecreated = time();
        $record->createdby = $createdby > 0 ? $createdby : (int)$USER->id;
        try {
            $DB->insert_record('local_tm_cert_candidates', $record);
        } catch (\dml_exception $e) {
            // Concurrent insert for same userid is fine.
            if (!$DB->record_exists('local_tm_cert_candidates', ['userid' => $userid])) {
                // Race: another process may have claimed the ID; retry reclaim once.
                $takenagain = $DB->get_record('local_tm_cert_candidates', ['candidateid' => $candidateid]);
                if ($takenagain && (int)$takenagain->userid !== $userid
                        && self::is_binding_reclaimable((int)$takenagain->userid)) {
                    $DB->delete_records('local_tm_cert_candidates', ['id' => (int)$takenagain->id]);
                    $DB->insert_record('local_tm_cert_candidates', $record);
                    return;
                }
                throw new \moodle_exception('error_candidate_allocate_failed', 'local_tm_certification');
            }
        }
    }

    /**
     * True when a candidates.userid no longer belongs to an active local user.
     */
    public static function is_binding_reclaimable(int $bounduserid): bool {
        global $DB, $CFG;

        if ($bounduserid <= 0) {
            return true;
        }
        $user = $DB->get_record('user', [
            'id' => $bounduserid,
            'mnethostid' => $CFG->mnet_localhost_id,
        ], 'id,deleted', IGNORE_MISSING);
        if (!$user) {
            return true;
        }
        return (int)$user->deleted === 1;
    }

    /**
     * Ensure user has a lifelong candidate ID. Never overwrite an existing one.
     * Backfills plugin table when ID is already carried as Moodle username.
     */
    public static function ensure_candidate_id(int $userid, int $createdby = 0): string {
        global $DB, $USER;

        $existing = self::get_candidate_id($userid);
        if ($existing !== null) {
            if (!$DB->record_exists('local_tm_cert_candidates', ['userid' => $userid])) {
                self::bind_candidate_id($userid, $existing, $createdby);
            }
            return $existing;
        }

        $createdby = $createdby > 0 ? $createdby : (int)$USER->id;
        $attempts = 0;
        while ($attempts < 8) {
            $attempts++;
            $candidateid = self::next_candidate_id();
            try {
                self::bind_candidate_id($userid, $candidateid, $createdby);
                return $candidateid;
            } catch (\Throwable $e) {
                $again = self::get_candidate_id($userid);
                if ($again !== null) {
                    return $again;
                }
            }
        }
        throw new \moodle_exception('error_candidate_allocate_failed', 'local_tm_certification');
    }

    /**
     * Peek the next free candidate ID for the current ROC year (no DB write).
     * Reuses gaps: e.g. if 115178 was deleted, the next allocate can be 115178 again.
     * Only counts active (non-deleted) Moodle users and live candidate bindings.
     */
    public static function next_candidate_id(): string {
        $year = self::roc_year();
        $prefix = sprintf('%03d', $year);
        $used = self::used_candidate_numbers_for_year($year);
        $start = (int)($prefix . '001');
        $end = (int)($prefix . '999');
        for ($n = $start; $n <= $end; $n++) {
            if (!isset($used[$n])) {
                return sprintf('%06d', $n);
            }
        }
        throw new \moodle_exception('error_candidate_year_full', 'local_tm_certification', '', $year);
    }

    /**
     * Release candidate ID binding so the number can be reissued.
     * If Moodle username still equals that ID (plugin-created examinee kept after login),
     * rename username so {@see next_candidate_id()} can reuse the number.
     */
    public static function release_for_userid(int $userid): void {
        global $DB, $CFG;

        $cid = self::get_candidate_id($userid);
        if ($cid === null) {
            $userpeek = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], 'id,username');
            if ($userpeek && self::is_candidate_id_format((string)$userpeek->username)) {
                $cid = (string)$userpeek->username;
            }
        }

        $DB->delete_records('local_tm_cert_candidates', ['userid' => $userid]);

        if ($cid === null || $userid < 2) {
            return;
        }

        $user = $DB->get_record('user', [
            'id' => $userid,
            'deleted' => 0,
            'mnethostid' => $CFG->mnet_localhost_id,
        ], 'id,username', IGNORE_MISSING);
        if (!$user || (string)$user->username !== $cid) {
            return;
        }

        // Free the numeric ID for reuse while keeping the Moodle account.
        $base = 'ex' . $cid . '_u' . $userid;
        $newusername = $base;
        $n = 0;
        while ($DB->record_exists('user', [
            'username' => $newusername,
            'mnethostid' => $CFG->mnet_localhost_id,
        ])) {
            $n++;
            $newusername = $base . '_' . $n;
            if ($n > 20) {
                $newusername = 'ex' . $cid . '_u' . $userid . '_' . time();
                break;
            }
        }
        $DB->set_field('user', 'username', $newusername, ['id' => $userid]);
    }

    /**
     * Classify email against Moodle users + candidate sources (no writes).
     *
     * @return array{scenario:string,userid:?int,candidateid:?string,email:string,firstname:string,lastname:string,institution:string,department:string}
     */
    public static function classify_row(
        string $email,
        string $firstname,
        string $lastname,
        string $institution = '',
        string $department = ''
    ): array {
        global $DB, $CFG;

        $email = \core_text::strtolower(trim($email));
        $firstname = clean_param(trim($firstname), PARAM_TEXT);
        $lastname = clean_param(trim($lastname), PARAM_TEXT);
        $institution = clean_param(trim($institution), PARAM_TEXT);
        $department = self::clean_department_label($department);

        $user = $DB->get_record('user', [
            'email' => $email,
            'deleted' => 0,
            'mnethostid' => $CFG->mnet_localhost_id,
        ], 'id,firstname,lastname,institution,department,username', IGNORE_MULTIPLE);

        if (!$user) {
            return [
                'scenario' => self::SCENARIO_NEW,
                'userid' => null,
                'candidateid' => null,
                'email' => $email,
                'firstname' => $firstname,
                'lastname' => $lastname,
                'institution' => $institution,
                'department' => $department,
            ];
        }

        $cid = self::get_candidate_id((int)$user->id);
        return [
            'scenario' => $cid !== null ? self::SCENARIO_KEEP_ID : self::SCENARIO_ISSUE_ID,
            'userid' => (int)$user->id,
            'candidateid' => $cid,
            'email' => $email,
            'firstname' => $firstname !== '' ? $firstname : (string)$user->firstname,
            'lastname' => $lastname !== '' ? $lastname : (string)$user->lastname,
            'institution' => $institution !== '' ? $institution : (string)$user->institution,
            'department' => $department !== '' ? $department : (string)$user->department,
        ];
    }

    /**
     * Same CHAR 255 limit as Moodle user.department. Kept local so classify stays free of enrolment_manager.
     */
    private static function clean_department_label(string $department): string {
        $department = clean_param(trim($department), PARAM_TEXT);
        if (\core_text::strlen($department) > 255) {
            $department = \core_text::substr($department, 0, 255);
        }
        return $department;
    }

    /**
     * Map of used candidate numbers for a ROC year (key = int id, value = true).
     *
     * @return array<int,bool>
     */
    private static function used_candidate_numbers_for_year(int $year): array {
        global $DB, $CFG;

        $prefix = sprintf('%03d', $year);
        $used = [];

        // Live bindings only (ignore rows whose user was soft-deleted).
        $fromtable = $DB->get_fieldset_sql(
            "SELECT c.candidateid
               FROM {local_tm_cert_candidates} c
               JOIN {user} u ON u.id = c.userid AND u.deleted = 0
              WHERE c.candidateid LIKE ?",
            [$prefix . '%']
        );
        foreach ($fromtable as $cid) {
            if (self::is_candidate_id_format((string)$cid)) {
                $used[(int)$cid] = true;
            }
        }

        // Active examinee usernames (= candidate ID).
        $usernames = $DB->get_fieldset_sql(
            "SELECT username
               FROM {user}
              WHERE deleted = 0
                AND mnethostid = :mnet
                AND username LIKE :prefix",
            [
                'mnet' => $CFG->mnet_localhost_id,
                'prefix' => $prefix . '%',
            ]
        );
        foreach ($usernames as $username) {
            if (self::is_candidate_id_format((string)$username)) {
                $used[(int)$username] = true;
            }
        }

        // Pre-plugin legacy: lastname held the candidate ID (fullname in firstname).
        $lastnames = $DB->get_fieldset_sql(
            "SELECT lastname
               FROM {user}
              WHERE deleted = 0
                AND mnethostid = :mnet
                AND lastname LIKE :prefix",
            [
                'mnet' => $CFG->mnet_localhost_id,
                'prefix' => $prefix . '%',
            ]
        );
        foreach ($lastnames as $lastname) {
            if (self::is_candidate_id_format((string)$lastname)) {
                $used[(int)$lastname] = true;
            }
        }

        return $used;
    }

    /**
     * Search examinees site-wide by email, candidate ID, or name.
     *
     * @return \stdClass[] userid, email, firstname, lastname, …, candidateid
     */
    public static function search_examinees(string $query, int $limit = 40): array {
        global $DB, $CFG;

        $query = trim($query);
        if ($query === '' || $limit <= 0) {
            return [];
        }

        $like = $DB->sql_like('u.email', ':qemail', false);
        $likefn = $DB->sql_like('u.firstname', ':qfn', false);
        $likeln = $DB->sql_like('u.lastname', ':qln', false);
        $likeuser = $DB->sql_like('u.username', ':quser', false);
        $likecid = $DB->sql_like('c.candidateid', ':qcid', false);
        $fullnameconcat = $DB->sql_concat('u.lastname', "' '", 'u.firstname');
        $likefull = $DB->sql_like($fullnameconcat, ':qfull', false);

        $pattern = '%' . $DB->sql_like_escape($query) . '%';
        $params = [
            'qemail' => $pattern,
            'qfn' => $pattern,
            'qln' => $pattern,
            'quser' => $pattern,
            'qcid' => $pattern,
            'qfull' => $pattern,
            'mnet' => $CFG->mnet_localhost_id,
        ];

        // Prefer accounts that have a candidate binding or 6-digit username.
        $sql = "SELECT u.id, u.email, u.username, u.firstname, u.lastname, u.middlename,
                       u.alternatename, u.firstnamephonetic, u.lastnamephonetic, u.institution,
                       c.candidateid
                  FROM {user} u
             LEFT JOIN {local_tm_cert_candidates} c ON c.userid = u.id
                 WHERE u.deleted = 0
                   AND u.suspended = 0
                   AND u.mnethostid = :mnet
                   AND u.id > 1
                   AND ($like OR $likefn OR $likeln OR $likeuser OR $likecid OR $likefull)
              ORDER BY u.lastname ASC, u.firstname ASC, u.id ASC";

        $rows = $DB->get_records_sql($sql, $params, 0, $limit * 3);
        $out = [];
        foreach ($rows as $row) {
            $cid = null;
            if (!empty($row->candidateid) && self::is_candidate_id_format((string)$row->candidateid)) {
                $cid = (string)$row->candidateid;
            } else if (self::is_candidate_id_format((string)$row->username)) {
                $cid = (string)$row->username;
            }
            // Keep non-candidate hits if email/name matched (staff may still want them).
            $row->candidateid = $cid;
            $out[] = $row;
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }
}
