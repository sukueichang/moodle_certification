<?php
/**
 * National ID storage, ACL, uniqueness, and audit.
 *
 * Storage: Moodle custom profile field (shortname tmnationalid).
 * Uniqueness: local_tm_cert_niduniq (DB unique index) + transactions.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/national_id_helper.php');
require_once(__DIR__ . '/permissions_manager.php');
require_once(__DIR__ . '/session_manager.php');

class national_id_manager {

    /** Internal write guard — observer skips enforcement while set. */
    private static $writinguard = false;

    public static function is_write_guard_active(): bool {
        return self::$writinguard;
    }

    /**
     * Ensure profile category + field exist (idempotent).
     *
     * @return int field id
     */
    public static function ensure_profile_field(): int {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');

        $category = $DB->get_record('user_info_category', ['name' => 'TM Certification']);
        if (!$category) {
            $category = (object)[
                'name' => 'TM Certification',
                'sortorder' => 1 + (int)$DB->get_field_sql('SELECT MAX(sortorder) FROM {user_info_category}'),
            ];
            $category->id = $DB->insert_record('user_info_category', $category);
        }

        $field = $DB->get_record('user_info_field', ['shortname' => national_id_helper::FIELD_SHORTNAME]);
        if ($field) {
            $update = false;
            if ((int)$field->required !== 0) {
                $field->required = 0;
                $update = true;
            }
            if ((int)$field->locked !== 1) {
                $field->locked = 1;
                $update = true;
            }
            // 0 = not visible (PROFILE_VISIBLE_NONE).
            if ((int)$field->visible !== 0) {
                $field->visible = 0;
                $update = true;
            }
            if ((int)$field->signup !== 0) {
                $field->signup = 0;
                $update = true;
            }
            if ((int)$field->forceunique !== 1) {
                $field->forceunique = 1;
                $update = true;
            }
            if ($update) {
                $DB->update_record('user_info_field', $field);
            }
            return (int)$field->id;
        }

        $field = (object)[
            'shortname' => national_id_helper::FIELD_SHORTNAME,
            'name' => get_string('nationalid_field_name', 'local_tm_certification'),
            'datatype' => 'text',
            'description' => get_string('nationalid_field_desc', 'local_tm_certification'),
            'descriptionformat' => FORMAT_HTML,
            'categoryid' => (int)$category->id,
            'sortorder' => 1 + (int)$DB->get_field_sql(
                'SELECT MAX(sortorder) FROM {user_info_field} WHERE categoryid = ?',
                [(int)$category->id]
            ),
            'required' => 0,
            'locked' => 1,
            'visible' => 0,
            'forceunique' => 1,
            'signup' => 0,
            'defaultdata' => '',
            'defaultdataformat' => FORMAT_HTML,
            'param1' => '10',
            'param2' => '10',
            'param3' => '0',
            'param4' => '',
            'param5' => '',
        ];
        return (int)$DB->insert_record('user_info_field', $field);
    }

    public static function get_field_id(): int {
        global $DB;
        $id = $DB->get_field('user_info_field', 'id', ['shortname' => national_id_helper::FIELD_SHORTNAME]);
        if (!$id) {
            return self::ensure_profile_field();
        }
        return (int)$id;
    }

    /**
     * Raw stored value (empty if none). Does not apply ACL — caller must.
     */
    public static function get_raw(int $userid): string {
        global $DB;
        if ($userid <= 0) {
            return '';
        }
        $fieldid = self::get_field_id();
        $data = $DB->get_field('user_info_data', 'data', ['userid' => $userid, 'fieldid' => $fieldid]);
        if ($data === false || $data === null) {
            return '';
        }
        return national_id_helper::normalize((string)$data);
    }

    /**
     * Display value according to viewer ACL.
     *
     * @return string|null null = hidden entirely; '' = no value; otherwise plain or masked
     */
    public static function get_for_viewer(int $targetuserid, ?\stdClass $viewer = null): ?string {
        global $USER;
        $viewer = $viewer ?? $USER;
        $raw = self::get_raw($targetuserid);
        if (!self::viewer_can_see($targetuserid, $viewer)) {
            return null;
        }
        if ($raw === '') {
            return '';
        }
        if (self::viewer_sees_full($targetuserid, $viewer)) {
            return $raw;
        }
        return national_id_helper::mask($raw);
    }

    public static function viewer_can_see(int $targetuserid, ?\stdClass $viewer = null): bool {
        global $USER;
        $viewer = $viewer ?? $USER;
        if (empty($viewer->id) || isguestuser($viewer)) {
            return false;
        }
        if (is_siteadmin($viewer) || permissions_manager::user_can_manage($viewer)) {
            return true;
        }
        if ((int)$viewer->id === $targetuserid) {
            return true;
        }
        return self::instructor_can_manage_examinee((int)$viewer->id, $targetuserid);
    }

    public static function viewer_sees_full(int $targetuserid, ?\stdClass $viewer = null): bool {
        global $USER;
        $viewer = $viewer ?? $USER;
        return is_siteadmin($viewer) || permissions_manager::user_can_manage($viewer);
    }

    /**
     * Can actor create/update (not necessarily clear — clear is admin-only).
     */
    public static function can_edit(int $targetuserid, ?\stdClass $actor = null): bool {
        global $USER;
        $actor = $actor ?? $USER;
        if (empty($actor->id) || isguestuser($actor)) {
            return false;
        }
        if (is_siteadmin($actor) || permissions_manager::user_can_manage($actor)) {
            return true;
        }
        // Examinee cannot edit self or others.
        if ((int)$actor->id === $targetuserid) {
            return false;
        }
        return self::instructor_can_manage_examinee((int)$actor->id, $targetuserid);
    }

    /**
     * Batch can_edit() for a roster page. Same ACL, one instructor-scope query.
     *
     * @param int[] $userids
     * @return array<int,bool>
     */
    public static function can_edit_map(array $userids, ?\stdClass $actor = null): array {
        global $USER, $DB;
        $actor = $actor ?? $USER;
        $out = [];
        foreach ($userids as $userid) {
            $userid = (int)$userid;
            if ($userid > 0) {
                $out[$userid] = false;
            }
        }
        if (empty($out) || empty($actor->id) || isguestuser($actor)) {
            return $out;
        }
        if (is_siteadmin($actor) || permissions_manager::user_can_manage($actor)) {
            foreach (array_keys($out) as $userid) {
                $out[$userid] = true;
            }
            return $out;
        }
        if (!permissions_manager::user_has_identity(permissions_manager::IDENTITY_INSTRUCT, $actor)) {
            return $out;
        }
        $ids = array_keys($out);
        list($insql, $params) = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'u');
        $sql = "SELECT DISTINCT e.userid
                  FROM {local_tm_cert_enrols} e
                  JOIN {local_tm_cert_sessions} s ON s.id = e.sessionid
                 WHERE e.userid $insql
                   AND e.status = 1
                   AND (s.instructorid = :iid OR s.createdby = :cby)";
        $params['iid'] = (int)$actor->id;
        $params['cby'] = (int)$actor->id;
        $rows = $DB->get_records_sql($sql, $params);
        foreach ($rows as $row) {
            $out[(int)$row->userid] = true;
        }
        if (isset($out[(int)$actor->id])) {
            $out[(int)$actor->id] = false;
        }
        return $out;
    }

    public static function can_clear(int $targetuserid, ?\stdClass $actor = null): bool {
        global $USER;
        $actor = $actor ?? $USER;
        return is_siteadmin($actor) || permissions_manager::user_can_manage($actor);
    }

    /**
     * Instructor scope: same rule as enrol — assigned instructor or creator of
     * a session that lists the examinee on the roster.
     */
    public static function instructor_can_manage_examinee(int $instructorid, int $examineeuserid): bool {
        global $DB;
        if ($instructorid <= 0 || $examineeuserid <= 0) {
            return false;
        }
        $user = $DB->get_record('user', ['id' => $instructorid, 'deleted' => 0]);
        if (!$user || !permissions_manager::user_has_identity(permissions_manager::IDENTITY_INSTRUCT, $user)) {
            return false;
        }
        $sql = "SELECT e.id
                  FROM {local_tm_cert_enrols} e
                  JOIN {local_tm_cert_sessions} s ON s.id = e.sessionid
                 WHERE e.userid = :uid
                   AND e.status = 1
                   AND (s.instructorid = :iid OR s.createdby = :cby)";
        return $DB->record_exists_sql($sql, [
            'uid' => $examineeuserid,
            'iid' => $instructorid,
            'cby' => $instructorid,
        ]);
    }

    /**
     * Set or clear national ID. Empty string = clear (admin only).
     *
     * @throws \moodle_exception
     */
    public static function set_for_user(int $userid, string $rawvalue, ?\stdClass $actor = null, bool $skiplicense = false): void {
        global $DB, $USER, $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');

        $actor = $actor ?? $USER;
        $userid = (int)$userid;
        if ($userid <= 0 || !$DB->record_exists('user', ['id' => $userid, 'deleted' => 0])) {
            throw new \moodle_exception('error_nationalid_user_missing', 'local_tm_certification');
        }

        $normalized = national_id_helper::normalize($rawvalue);
        $old = self::get_raw($userid);

        if ($normalized === '') {
            if ($old === '') {
                return;
            }
            if (!$skiplicense && !self::can_clear($userid, $actor)) {
                throw new \moodle_exception('error_nationalid_noperm_clear', 'local_tm_certification');
            }
            self::write_value($userid, '', $old, national_id_helper::ACTION_CLEAR, $actor);
            return;
        }

        $errors = national_id_helper::validate($normalized);
        if (!empty($errors)) {
            throw new \moodle_exception($errors[0], 'local_tm_certification');
        }

        if ($normalized === $old) {
            return;
        }

        if (!$skiplicense && !self::can_edit($userid, $actor)) {
            throw new \moodle_exception('error_nationalid_noperm_edit', 'local_tm_certification');
        }

        $other = $DB->get_record('local_tm_cert_niduniq', ['nationalid' => $normalized]);
        if ($other && (int)$other->userid !== $userid) {
            throw new \moodle_exception('error_nationalid_duplicate', 'local_tm_certification');
        }

        $action = ($old === '') ? national_id_helper::ACTION_CREATE : national_id_helper::ACTION_UPDATE;
        self::write_value($userid, $normalized, $old, $action, $actor);
    }

    /**
     * Reconcile profile field writes that bypassed the manager (observer).
     */
    public static function reconcile_after_external_write(int $userid): void {
        global $DB, $USER;
        if (self::$writinguard) {
            return;
        }
        $userid = (int)$userid;
        if ($userid <= 0) {
            return;
        }

        $fieldid = self::get_field_id();
        $posted = $DB->get_field('user_info_data', 'data', ['userid' => $userid, 'fieldid' => $fieldid]);
        $posted = $posted === false || $posted === null ? '' : national_id_helper::normalize((string)$posted);

        $map = $DB->get_record('local_tm_cert_niduniq', ['userid' => $userid]);
        $canonical = $map ? (string)$map->nationalid : '';

        if ($posted === $canonical) {
            // Still validate format if non-empty (repair forceunique races).
            if ($posted !== '' && !national_id_helper::is_valid($posted)) {
                self::force_restore($userid, '');
            }
            return;
        }

        // External change detected.
        $actor = $USER;
        $allowed = false;
        if ($posted === '') {
            $allowed = self::can_clear($userid, $actor);
        } else {
            $allowed = self::can_edit($userid, $actor) && national_id_helper::is_valid($posted);
            if ($allowed) {
                $other = $DB->get_record('local_tm_cert_niduniq', ['nationalid' => $posted]);
                if ($other && (int)$other->userid !== $userid) {
                    $allowed = false;
                }
            }
        }

        if (!$allowed) {
            self::force_restore($userid, $canonical);
            return;
        }

        try {
            self::set_for_user($userid, $posted, $actor, false);
        } catch (\Throwable $e) {
            self::force_restore($userid, $canonical);
        }
    }

    private static function force_restore(int $userid, string $canonical): void {
        global $DB;
        $fieldid = self::get_field_id();
        self::$writinguard = true;
        try {
            $existing = $DB->get_record('user_info_data', ['userid' => $userid, 'fieldid' => $fieldid]);
            if ($canonical === '') {
                if ($existing) {
                    $DB->delete_records('user_info_data', ['id' => $existing->id]);
                }
            } else if ($existing) {
                $existing->data = $canonical;
                $existing->dataformat = FORMAT_HTML;
                $DB->update_record('user_info_data', $existing);
            } else {
                $DB->insert_record('user_info_data', (object)[
                    'userid' => $userid,
                    'fieldid' => $fieldid,
                    'data' => $canonical,
                    'dataformat' => FORMAT_HTML,
                ]);
            }
        } finally {
            self::$writinguard = false;
        }
    }

    private static function write_value(
        int $userid,
        string $normalized,
        string $old,
        string $action,
        \stdClass $actor
    ): void {
        global $DB;

        $fieldid = self::get_field_id();
        $now = time();
        $transaction = $DB->start_delegated_transaction();
        self::$writinguard = true;
        try {
            if ($normalized === '') {
                $DB->delete_records('local_tm_cert_niduniq', ['userid' => $userid]);
            } else {
                $row = $DB->get_record('local_tm_cert_niduniq', ['userid' => $userid]);
                if ($row) {
                    $row->nationalid = $normalized;
                    $row->timemodified = $now;
                    $DB->update_record('local_tm_cert_niduniq', $row);
                } else {
                    $DB->insert_record('local_tm_cert_niduniq', (object)[
                        'userid' => $userid,
                        'nationalid' => $normalized,
                        'timemodified' => $now,
                    ]);
                }
            }

            $existing = $DB->get_record('user_info_data', ['userid' => $userid, 'fieldid' => $fieldid]);
            if ($normalized === '') {
                if ($existing) {
                    $DB->delete_records('user_info_data', ['id' => $existing->id]);
                }
            } else if ($existing) {
                $existing->data = $normalized;
                $existing->dataformat = FORMAT_HTML;
                $DB->update_record('user_info_data', $existing);
            } else {
                $DB->insert_record('user_info_data', (object)[
                    'userid' => $userid,
                    'fieldid' => $fieldid,
                    'data' => $normalized,
                    'dataformat' => FORMAT_HTML,
                ]);
            }

            $DB->insert_record('local_tm_cert_nidaudit', (object)[
                'actorid' => (int)$actor->id,
                'targetuserid' => $userid,
                'action' => $action,
                'oldmasked' => national_id_helper::mask($old),
                'newmasked' => national_id_helper::mask($normalized),
                'timecreated' => $now,
                'ip' => self::client_ip(),
            ]);

            $transaction->allow_commit();
        } catch (\dml_exception $e) {
            // Unique index race.
            throw new \moodle_exception('error_nationalid_duplicate', 'local_tm_certification');
        } finally {
            self::$writinguard = false;
        }
    }

    public static function client_ip(): string {
        if (class_exists('\core\ip_utils') || function_exists('getremoteaddr')) {
            return (string)getremoteaddr(null);
        }
        return '';
    }

    /**
     * Whether each userid has a stored national ID. Values are not returned.
     *
     * @param int[] $userids
     * @return array<int,bool>
     */
    public static function has_value_map(array $userids): array {
        global $DB;
        $clean = [];
        foreach ($userids as $userid) {
            $userid = (int)$userid;
            if ($userid > 0) {
                $clean[$userid] = false;
            }
        }
        if (empty($clean)) {
            return [];
        }
        $ids = array_keys($clean);
        list($insql, $params) = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'u');
        $sql = "SELECT userid, id
                  FROM {local_tm_cert_niduniq}
                 WHERE userid $insql AND nationalid <> :empty";
        $params['empty'] = '';
        $rows = $DB->get_records_sql($sql, $params);
        foreach ($rows as $row) {
            $clean[(int)$row->userid] = true;
        }
        return $clean;
    }

    /**
     * Find userid by exact normalised national ID (for account query).
     *
     * @return int[]
     */
    public static function find_userids_by_nationalid(string $raw): array {
        global $DB;
        $value = national_id_helper::normalize($raw);
        if ($value === '' || !national_id_helper::is_valid($value)) {
            return [];
        }
        $userid = $DB->get_field('local_tm_cert_niduniq', 'userid', ['nationalid' => $value]);
        return $userid ? [(int)$userid] : [];
    }
}
