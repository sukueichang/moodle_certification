<?php
/**
 * Venue / course mapping / instructor-level catalog utilities.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class catalog_manager {

    /**
     * Venue-only category. Never add it to session_manager::level_options():
     * sessions, qualifications, assessment, certificates and statistics stay on the three exam levels.
     */
    const VENUE_LEVEL_INSTITUTION = 'institution';

    /**
     * Categories allowed on venue records only.
     *
     * @return array<string,string>
     */
    public static function venue_level_options(): array {
        require_once(__DIR__ . '/session_manager.php');
        $options = session_manager::level_options();
        $options[self::VENUE_LEVEL_INSTITUTION] = get_string('venue_level_institution', 'local_tm_certification');
        return $options;
    }

    /**
     * @param mixed $level
     * @return bool
     */
    public static function is_institution_venue_level($level): bool {
        return strtolower(trim((string)$level)) === self::VENUE_LEVEL_INSTITUTION;
    }

    /**
     * Institution rows are excluded unless the caller is venue management.
     *
     * @return \stdClass[]
     */
    public static function get_venues(?string $level = null, bool $onlyactive = true,
            bool $includeinstitution = false): array {
        global $DB;
        $params = [];
        $where = ['1=1'];
        if (!$includeinstitution) {
            $where[] = 'certlevel <> :excludedlevel';
            $params['excludedlevel'] = self::VENUE_LEVEL_INSTITUTION;
        }
        if ($onlyactive) {
            $where[] = 'active = 1';
        }
        if ($level !== null && $level !== '') {
            $where[] = 'certlevel = :certlevel';
            $params['certlevel'] = $level;
        }
        $sql = 'SELECT * FROM {local_tm_cert_venues} WHERE ' . implode(' AND ', $where)
            . ' ORDER BY certlevel ASC, name ASC';
        return array_values($DB->get_records_sql($sql, $params));
    }

    /**
     * @return array<int,string>
     */
    public static function venue_options(string $level): array {
        $out = [];
        foreach (self::get_venues($level, true) as $v) {
            $label = trim((string)($v->venuecode ?? '')) !== ''
                ? (string)$v->venuecode . ' - ' . (string)$v->name
                : (string)$v->name;
            $out[(int)$v->id] = $label;
        }
        return $out;
    }

    /**
     * All active venues (any level) — for Moodle select option whitelist when JS filters by level.
     *
     * @return array<int,string>
     */
    public static function venue_options_all_active(): array {
        $out = [];
        foreach (self::get_venues(null, true) as $v) {
            $level = (string)$v->certlevel;
            $levelopts = session_manager::level_options();
            $lvlabel = $levelopts[$level] ?? $level;
            $base = trim((string)($v->venuecode ?? '')) !== ''
                ? (string)$v->venuecode . ' - ' . (string)$v->name
                : (string)$v->name;
            $out[(int)$v->id] = $base . ' [' . $lvlabel . ']';
        }
        return $out;
    }

    /**
     * True when venue exists, is active, and certlevel matches (trimmed).
     */
    public static function venue_matches_level(int $venueid, string $level): bool {
        $venue = self::get_venue($venueid);
        if (!$venue || (int)$venue->active !== 1) {
            return false;
        }
        if (self::is_institution_venue_level($venue->certlevel) || self::is_institution_venue_level($level)) {
            return false;
        }
        return trim((string)$venue->certlevel) === trim($level);
    }

    /**
     * @return array<string,array<int,string>>
     */
    public static function venue_options_by_level(): array {
        $map = [];
        foreach (session_manager::level_options() as $level => $label) {
            $map[$level] = self::venue_options($level);
        }
        return $map;
    }

    public static function get_venue(int $venueid): ?\stdClass {
        global $DB;
        return $DB->get_record('local_tm_cert_venues', ['id' => $venueid]);
    }

    public static function save_venue(array $data, int $id = 0): int {
        global $DB, $USER;
        $name = trim((string)($data['name'] ?? ''));
        $venuecode = strtoupper(trim((string)($data['venuecode'] ?? '')));
        $level = (string)($data['certlevel'] ?? '');
        $passedat = !empty($data['passedat']) ? (int)$data['passedat'] : null;
        $active = !empty($data['active']) ? 1 : 0;
        if ($venuecode === '') {
            throw new \moodle_exception('error_venue_code_required', 'local_tm_certification');
        }
        if ($name === '') {
            throw new \moodle_exception('error_venue_name_required', 'local_tm_certification');
        }
        if (!array_key_exists($level, self::venue_level_options())) {
            throw new \moodle_exception('error_session_level_invalid', 'local_tm_certification');
        }
        $duplicate = $DB->get_record('local_tm_cert_venues', [
            'venuecode' => $venuecode,
            'certlevel' => $level,
        ], 'id');
        if ($duplicate && (int)$duplicate->id !== $id) {
            throw new \moodle_exception('error_venue_code_duplicated', 'local_tm_certification');
        }
        if ($id > 0 && $level === self::VENUE_LEVEL_INSTITUTION
                && ($DB->record_exists('local_tm_cert_sessions', ['venueid' => $id])
                    || $DB->record_exists('local_tm_cert_apps', ['venueid' => $id]))) {
            throw new \moodle_exception('error_venue_institution_in_use', 'local_tm_certification');
        }

        $record = new \stdClass();
        $record->venuecode = $venuecode;
        $record->name = $name;
        $record->certlevel = $level;
        $record->passedat = $passedat;
        $record->active = $active;
        $record->country = self::optional_limited_text($data['country'] ?? null, 100, false);
        $record->city = self::optional_limited_text($data['city'] ?? null, 100, false);
        $record->address = self::optional_limited_text($data['address'] ?? null, 500, false);
        $record->contact = self::optional_limited_text($data['contact'] ?? null, 255, true);
        $record->website = self::require_venue_website($data['website'] ?? null);
        $coords = self::venue_coordinates($data);
        $record->latitude = $coords[0];
        $record->longitude = $coords[1];
        if (array_key_exists('listed', $data)) {
            $record->listed = !empty($data['listed']) ? 1 : 0;
        } else if ($id <= 0) {
            $record->listed = 1;
        }
        $record->timemodified = time();
        if ($id > 0) {
            $record->id = $id;
            $DB->update_record('local_tm_cert_venues', $record);
            return $id;
        }
        $record->timecreated = time();
        $record->createdby = (int)$USER->id;
        return (int)$DB->insert_record('local_tm_cert_venues', $record);
    }

    /**
     * Trimmed public text, or null when empty. Contact over the limit throws.
     *
     * @param mixed $value
     * @param int $max
     * @param bool $toolongthrows
     * @return string|null
     */
    private static function optional_limited_text($value, int $max, bool $toolongthrows): ?string {
        if ($value === null || is_array($value) || is_object($value)) {
            $text = '';
        } else {
            $text = trim((string)clean_param((string)$value, PARAM_TEXT));
        }
        if ($text === '') {
            return null;
        }
        if (\core_text::strlen($text) > $max) {
            if ($toolongthrows) {
                throw new \moodle_exception('error_venue_contact_length', 'local_tm_certification');
            }
            $text = \core_text::substr($text, 0, $max);
        }
        return $text;
    }

    /**
     * Empty becomes null. Any other value must be an http or https URL.
     *
     * @param mixed $value
     * @return string|null
     */
    private static function require_venue_website($value): ?string {
        if ($value === null || is_array($value) || is_object($value)) {
            $website = '';
        } else {
            $website = trim((string)$value);
        }
        if ($website === '') {
            return null;
        }
        $safe = self::http_website_or_null($website);
        if ($safe === null) {
            throw new \moodle_exception('error_venue_website', 'local_tm_certification');
        }
        return $safe;
    }

    /**
     * http(s) website for public output, or '' when missing or unsafe.
     *
     * @param mixed $value
     * @return string
     */
    public static function public_website($value): string {
        $safe = self::http_website_or_null($value);
        return $safe === null ? '' : $safe;
    }

    /**
     * @param mixed $value
     * @return string|null
     */
    private static function http_website_or_null($value): ?string {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }
        $website = trim((string)$value);
        if ($website === '') {
            return null;
        }
        if (\core_text::strlen($website) > 255) {
            return null;
        }
        if (preg_match('/[\s<>"\'\\\\]/', $website)) {
            return null;
        }
        if (!preg_match('#^https?://#i', $website)) {
            return null;
        }
        $parts = parse_url($website);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }
        $scheme = \core_text::strtolower((string)$parts['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }
        $host = (string)$parts['host'];
        if ($host === '' || strpos($host, ':') !== false) {
            return null;
        }
        $rest = substr($website, strlen((string)$parts['scheme']));
        return $scheme . $rest;
    }

    /**
     * Both empty, or both inside range. One side alone is rejected.
     *
     * @param array $data
     * @return array
     */
    private static function venue_coordinates(array $data): array {
        $latraw = self::coord_raw($data['latitude'] ?? null);
        $lngraw = self::coord_raw($data['longitude'] ?? null);
        if ($latraw === '' && $lngraw === '') {
            return [null, null];
        }
        if ($latraw === '') {
            throw new \moodle_exception('error_venue_latitude', 'local_tm_certification');
        }
        if ($lngraw === '') {
            throw new \moodle_exception('error_venue_longitude', 'local_tm_certification');
        }
        if (!is_numeric($latraw)) {
            throw new \moodle_exception('error_venue_latitude', 'local_tm_certification');
        }
        if (!is_numeric($lngraw)) {
            throw new \moodle_exception('error_venue_longitude', 'local_tm_certification');
        }
        $lat = (float)$latraw;
        $lng = (float)$lngraw;
        if (!is_finite($lat) || $lat < -90 || $lat > 90) {
            throw new \moodle_exception('error_venue_latitude', 'local_tm_certification');
        }
        if (!is_finite($lng) || $lng < -180 || $lng > 180) {
            throw new \moodle_exception('error_venue_longitude', 'local_tm_certification');
        }
        return [round($lat, 6), round($lng, 6)];
    }

    /**
     * @param mixed $value
     * @return string
     */
    private static function coord_raw($value): string {
        if ($value === null || is_array($value) || is_object($value)) {
            return '';
        }
        return trim((string)$value);
    }

    public static function delete_venue(int $id): void {
        global $DB;
        $DB->delete_records('local_tm_cert_venues', ['id' => $id]);
    }

    public static function get_moodle_courseid_for_level(string $level): int {
        return (int)get_config('local_tm_certification', 'mapping_course_' . $level);
    }

    /**
     * Mapped existing mod_attendance course-module id for a level (0 = not set).
     * Legacy config key; prefer assessment_manager::attendance_cmids_for_level().
     */
    public static function get_attendance_cmid_for_level(string $level): int {
        return (int)get_config('local_tm_certification', 'mapping_attendance_cmid_' . $level);
    }

    /**
     * @return array<string,int>
     */
    public static function get_course_mapping_all_levels(): array {
        $out = [];
        foreach (array_keys(session_manager::level_options()) as $level) {
            $out[$level] = self::get_moodle_courseid_for_level($level);
        }
        return $out;
    }

    /**
     * @return \stdClass[]
     */
    public static function get_qualified_instructors(string $level): array {
        global $DB;
        $sql = "SELECT q.*, u.id AS userid, u.email, u.firstname, u.lastname,
                       u.middlename, u.alternatename, u.firstnamephonetic, u.lastnamephonetic
                  FROM {local_tm_cert_instlvl} q
                  JOIN {user} u ON u.id = q.userid
                 WHERE q.certlevel = :certlevel
                   AND q.active = 1
                   AND u.deleted = 0
                   AND u.suspended = 0
              ORDER BY u.lastname ASC, u.firstname ASC";
        return array_values($DB->get_records_sql($sql, ['certlevel' => $level]));
    }

    /**
     * @return array<int,string>
     */
    public static function instructor_options(string $level): array {
        $out = [];
        foreach (self::get_qualified_instructors($level) as $row) {
            $out[(int)$row->userid] = fullname($row) . ' (' . $row->email . ')';
        }
        return $out;
    }

    /**
     * Union of instructors qualified for any level (Moodle select whitelist).
     *
     * @return array<int,string>
     */
    public static function instructor_options_all(): array {
        $out = [];
        foreach (session_manager::level_options() as $level => $unused) {
            foreach (self::instructor_options($level) as $userid => $label) {
                $out[(int)$userid] = $label;
            }
        }
        return $out;
    }

    /**
     * @return array<string,array<int,string>>
     */
    public static function instructor_options_by_level(): array {
        $map = [];
        foreach (session_manager::level_options() as $level => $label) {
            $map[$level] = self::instructor_options($level);
        }
        return $map;
    }

    public static function instructor_qualified_for_level(int $userid, string $level): bool {
        global $DB;
        return $DB->record_exists('local_tm_cert_instlvl', [
            'userid' => $userid,
            'certlevel' => $level,
            'active' => 1,
        ]);
    }

    /**
     * Whether the user has ever been granted this instructor level, including expired or later revoked rows.
     *
     * @param int $userid
     * @param string $level
     * @return bool
     */
    public static function user_ever_held_instructor_level(int $userid, string $level): bool {
        global $DB;
        if ($userid <= 0 || $level === '') {
            return false;
        }
        return $DB->record_exists('local_tm_cert_instlvl', [
            'userid' => $userid,
            'certlevel' => $level,
        ]);
    }

    /**
     * Active instructor levels exist, but the stored unified expiry is missing.
     * Dates are never inferred here.
     *
     * @param int $userid
     * @return bool
     */
    public static function instructor_missing_stored_expiry(int $userid): bool {
        if (!self::get_user_instructor_levels($userid)) {
            return false;
        }
        $status = self::get_instructor_unified_status($userid);
        return ((string)($status['status'] ?? '') === self::INSTR_STATUS_PENDING)
            && (empty($status['expiresat']) || empty($status['anchor']));
    }

    public static function set_instructor_qualification(int $userid, string $level, bool $active): void {
        global $DB, $USER;
        if (!array_key_exists($level, session_manager::level_options())) {
            throw new \moodle_exception('error_session_level_invalid', 'local_tm_certification');
        }
        $exists = $DB->get_record('local_tm_cert_instlvl', ['userid' => $userid, 'certlevel' => $level]);
        $now = time();
        if ($exists) {
            $exists->active = $active ? 1 : 0;
            $exists->timemodified = $now;
            $DB->update_record('local_tm_cert_instlvl', $exists);
            return;
        }
        $record = new \stdClass();
        $record->userid = $userid;
        $record->certlevel = $level;
        $record->active = $active ? 1 : 0;
        $record->timecreated = $now;
        $record->timemodified = $now;
        $record->createdby = (int)$USER->id;
        $DB->insert_record('local_tm_cert_instlvl', $record);
    }

    /**
     * Active instructor level authorisations keyed by userid.
     * A user may hold multiple levels at once (basic / intermediate / advanced).
     *
     * @return array<int,array<string,bool>>
     */
    public static function instructor_level_matrix(): array {
        global $DB;
        $levels = array_keys(session_manager::level_options());
        // First column must be unique (id): one userid can have several active level rows.
        $rows = $DB->get_records_select(
            'local_tm_cert_instlvl',
            'active = 1',
            null,
            'userid ASC, certlevel ASC',
            'id, userid, certlevel'
        );
        $matrix = [];
        foreach ($rows as $r) {
            $uid = (int)$r->userid;
            if (!isset($matrix[$uid])) {
                $matrix[$uid] = [];
                foreach ($levels as $lv) {
                    $matrix[$uid][$lv] = false;
                }
            }
            $matrix[$uid][(string)$r->certlevel] = true;
        }
        return $matrix;
    }

    /**
     * Active authorised levels for one instructor (may be multiple).
     *
     * @return string[] level codes
     */
    public static function get_user_instructor_levels(int $userid): array {
        global $DB;
        if ($userid <= 0) {
            return [];
        }
        $rows = $DB->get_records_select(
            'local_tm_cert_instlvl',
            'userid = :userid AND active = 1',
            ['userid' => $userid],
            'certlevel ASC',
            'id, certlevel'
        );
        $out = [];
        $allowed = session_manager::level_options();
        foreach ($rows as $r) {
            $lv = (string)$r->certlevel;
            if (array_key_exists($lv, $allowed)) {
                $out[] = $lv;
            }
        }
        return $out;
    }

    /**
     * List users from configured instructor role mapping (system-context roles only).
     *
     * @return \stdClass[]
     */
    public static function get_instructor_users_from_mapping(int $limit = 500): array {
        global $DB;
        $roleids = permissions_manager::get_configured_roleids(permissions_manager::CFG_ROLES_INSTRUCT);
        if (empty($roleids)) {
            return [];
        }
        [$insql, $inparams] = $DB->get_in_or_equal($roleids, SQL_PARAMS_NAMED, 'roleid');
        $params = array_merge([
            'contextlevel' => CONTEXT_SYSTEM,
        ], $inparams);
        $sql = "SELECT DISTINCT u.id, u.username, u.email, u.firstname, u.lastname,
                       u.middlename, u.alternatename, u.firstnamephonetic, u.lastnamephonetic
                  FROM {role_assignments} ra
                  JOIN {context} c ON c.id = ra.contextid
                  JOIN {user} u ON u.id = ra.userid
                 WHERE c.contextlevel = :contextlevel
                   AND ra.roleid {$insql}
                   AND u.deleted = 0
                   AND u.suspended = 0
              ORDER BY u.lastname ASC, u.firstname ASC";
        return array_values($DB->get_records_sql($sql, $params, 0, $limit));
    }

    /**
     * @param int[] $userids
     * @return array<int,\stdClass>
     */
    public static function get_instructor_cert_profiles(array $userids): array {
        global $DB;
        $userids = array_values(array_unique(array_map('intval', $userids)));
        $userids = array_values(array_filter($userids, static function(int $id): bool {
            return $id > 0;
        }));
        if (empty($userids)) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'uid');
        $rows = $DB->get_records_select('local_tm_cert_instrcert', "userid {$insql}", $params);
        $out = [];
        foreach ($rows as $row) {
            $out[(int)$row->userid] = $row;
        }
        return $out;
    }

    public static function save_instructor_cert_profile(int $userid, ?int $certifiedat, ?int $renewedat): void {
        global $DB, $USER;
        $userid = (int)$userid;
        if ($userid <= 0) {
            return;
        }
        $existing = $DB->get_record('local_tm_cert_instrcert', ['userid' => $userid]);
        $now = time();
        if ($existing) {
            $existing->certifiedat = $certifiedat;
            $existing->renewedat = $renewedat;
            $existing->timemodified = $now;
            $existing->updatedby = (int)$USER->id;
            $DB->update_record('local_tm_cert_instrcert', $existing);
            self::sync_instructor_expiry_from_dates($userid);
            return;
        }
        $record = new \stdClass();
        $record->userid = $userid;
        $record->certifiedat = $certifiedat;
        $record->renewedat = $renewedat;
        $record->timecreated = $now;
        $record->timemodified = $now;
        $record->updatedby = (int)$USER->id;
        $DB->insert_record('local_tm_cert_instrcert', $record);
        self::sync_instructor_expiry_from_dates($userid);
    }

    public const INSTR_STATUS_VALID = 'valid';
    public const INSTR_STATUS_EXPIRED = 'expired';
    public const INSTR_STATUS_PENDING = 'pending';

    /**
     * Configured validity length in months for an instructor level (default 12).
     * Admin setting applies immediately to all instructors.
     */
    public static function instructor_validity_months(string $level): int {
        $v = get_config('local_tm_certification', 'instructor_validity_months_' . $level);
        if ($v === false || $v === '' || $v === null) {
            return 12;
        }
        $months = (int)$v;
        return $months > 0 ? $months : 12;
    }

    /**
     * Whether teaching a session auto-extends the validity window (admin setting).
     * Extension is decided on the expiry date, not by rewriting the live anchor.
     */
    public static function instructor_extend_by_teaching(): bool {
        return (int)get_config('local_tm_certification', 'instructor_extend_by_teaching') === 1;
    }

    /**
     * Latest session starttime where user is the assigned instructor (0 if none).
     */
    public static function get_instructor_last_taught_at(int $userid): int {
        global $DB;
        if ($userid <= 0) {
            return 0;
        }
        $ts = (int)$DB->get_field_sql(
            "SELECT MAX(starttime)
               FROM {local_tm_cert_sessions}
              WHERE instructorid = :uid AND starttime > 0",
            ['uid' => $userid]
        );
        return $ts > 0 ? $ts : 0;
    }

    /**
     * Date anchor from stored obtained / renewal dates. Teaching no longer rewrites this.
     */
    public static function get_instructor_cert_anchor(int $userid): int {
        $profiles = self::get_instructor_cert_profiles([$userid]);
        $profile = $profiles[$userid] ?? null;
        if ($profile && !empty($profile->validfrom)) {
            return (int)$profile->validfrom;
        }
        $certified = ($profile && !empty($profile->certifiedat)) ? (int)$profile->certifiedat : 0;
        $renewed = ($profile && !empty($profile->renewedat)) ? (int)$profile->renewedat : 0;
        return max($certified, $renewed);
    }

    /**
     * Rank used to choose the highest obtained instructor level.
     *
     * @param string $level
     * @return int
     */
    public static function instructor_level_rank($level) {
        $ranks = [
            'basic' => 1,
            'intermediate' => 2,
            'advanced' => 3,
        ];
        $level = (string)$level;
        return isset($ranks[$level]) ? $ranks[$level] : 0;
    }

    /**
     * Highest level among authorised level codes. Empty when none.
     *
     * @param array $levels
     * @return string
     */
    public static function highest_instructor_level(array $levels) {
        $best = '';
        $bestrank = 0;
        foreach ($levels as $level) {
            $rank = self::instructor_level_rank($level);
            if ($rank > $bestrank) {
                $bestrank = $rank;
                $best = (string)$level;
            }
        }
        return $best;
    }

    /**
     * Exclusive expiry instant: anchor plus whole months. Valid while now is earlier.
     *
     * @param int $anchor
     * @param int $months
     * @return int
     */
    public static function instructor_expiry_timestamp($anchor, $months) {
        $anchor = (int)$anchor;
        $months = (int)$months;
        if ($anchor <= 0 || $months <= 0) {
            return 0;
        }
        return (int)strtotime('+' . $months . ' months', $anchor);
    }

    /**
     * Shared qualification status for one exclusive expiry instant.
     *
     * @param int $expiresat
     * @param int $now
     * @return string
     */
    public static function instructor_status_for_expiry($expiresat, $now) {
        $expiresat = (int)$expiresat;
        if ($expiresat <= 0) {
            return self::INSTR_STATUS_PENDING;
        }
        return ((int)$now < $expiresat) ? self::INSTR_STATUS_VALID : self::INSTR_STATUS_EXPIRED;
    }

    /**
     * Keep the renewal date Admin submitted.
     * A higher-level grant uses the obtained or renewal date entered on that save.
     * The save day is not an obtained date. Missing dates stay empty and are not invented.
     *
     * @param array $beforelevels
     * @param array $afterlevels
     * @param int|null $certifiedat
     * @param int|null $renewedat
     * @param int $obtainedday Later date Admin entered, or 0 when none was entered.
     * @return int|null
     */
    public static function promotion_renewedat(array $beforelevels, array $afterlevels, $certifiedat, $renewedat, $obtainedday) {
        $renewedat = ($renewedat === null || $renewedat === '') ? null : (int)$renewedat;
        $beforerank = self::instructor_level_rank(self::highest_instructor_level($beforelevels));
        $afterrank = self::instructor_level_rank(self::highest_instructor_level($afterlevels));
        if ($afterrank <= $beforerank) {
            return $renewedat;
        }
        if ($beforerank <= 0) {
            return $renewedat;
        }
        $obtainedday = (int)$obtainedday;
        $certified = !empty($certifiedat) ? (int)$certifiedat : 0;
        $renewed = ($renewedat !== null) ? (int)$renewedat : 0;
        if ($obtainedday <= 0 || ($obtainedday !== $certified && $obtainedday !== $renewed)) {
            return $renewedat;
        }
        if ($certified >= $obtainedday || $renewed >= $obtainedday) {
            return $renewedat;
        }
        return $obtainedday;
    }

    /**
     * Unified qualification for one instructor.
     * Highest authorised level supplies the month count. All authorised levels share the result.
     *
     * @param int $userid
     * @param int|null $now
     * @return array{status:string,anchor:?int,expiresat:?int,months:int,level:string,lasttaught:?int,extendbyteaching:bool}
     */
    public static function get_instructor_unified_status(int $userid, ?int $now = null): array {
        $now = $now ?? time();
        $levels = self::get_user_instructor_levels($userid);
        $highest = self::highest_instructor_level($levels);
        $months = $highest !== '' ? self::instructor_validity_months($highest) : 0;
        $lasttaught = self::get_instructor_last_taught_at($userid);
        $extend = self::instructor_extend_by_teaching();
        $out = [
            'status' => self::INSTR_STATUS_PENDING,
            'anchor' => null,
            'expiresat' => null,
            'months' => $months,
            'level' => $highest,
            'lasttaught' => $lasttaught > 0 ? $lasttaught : null,
            'extendbyteaching' => $extend,
        ];
        if ($highest === '') {
            return $out;
        }
        $profiles = self::get_instructor_cert_profiles([$userid]);
        $profile = $profiles[$userid] ?? null;
        $anchor = self::get_instructor_cert_anchor($userid);
        $expiresat = ($profile && !empty($profile->expiresat)) ? (int)$profile->expiresat : 0;
        if ($anchor <= 0 || $expiresat <= 0) {
            return $out;
        }
        $out['anchor'] = $anchor;
        $out['expiresat'] = $expiresat;
        $out['status'] = self::instructor_status_for_expiry($expiresat, $now);
        return $out;
    }

    /**
     * Validity for one authorised level.
     * Unauthorised levels stay pending. Authorised levels share the unified expiry.
     *
     * @return array{status:string,anchor:?int,expiresat:?int,months:int,level:string,lasttaught:?int,extendbyteaching:bool}
     */
    public static function get_instructor_level_status(int $userid, string $level, ?int $now = null): array {
        $unified = self::get_instructor_unified_status($userid, $now);
        $unified['level'] = $level;
        if (!self::instructor_qualified_for_level($userid, $level)) {
            $unified['status'] = self::INSTR_STATUS_PENDING;
            $unified['anchor'] = null;
            $unified['expiresat'] = null;
        }
        return $unified;
    }

    /**
     * Human-readable「更新效期期限」line for a level status row.
     */
    public static function format_renewal_deadline_label(array $levelstatus): string {
        $status = (string)($levelstatus['status'] ?? self::INSTR_STATUS_PENDING);
        if ($status === self::INSTR_STATUS_EXPIRED) {
            return get_string('cert_renewal_deadline_urgent', 'local_tm_certification');
        }
        if ($status === self::INSTR_STATUS_VALID && !empty($levelstatus['expiresat'])) {
            return get_string('cert_renewal_deadline_until', 'local_tm_certification',
                userdate((int)$levelstatus['expiresat'], get_string('strftimedate', 'langconfig')));
        }
        return get_string('cert_renewal_deadline_pending', 'local_tm_certification');
    }

    /**
     * Status for every active instructor level of a user.
     *
     * @return array<string,array{status:string,anchor:?int,expiresat:?int,months:int,level:string}>
     */
    public static function get_instructor_levels_status(int $userid, ?int $now = null): array {
        $out = [];
        foreach (self::get_user_instructor_levels($userid) as $level) {
            $out[$level] = self::get_instructor_level_status($userid, $level, $now);
        }
        return $out;
    }

    /**
     * Aggregate status for display. Authorised levels share one unified expiry.
     *
     * @return array{status:string,anchor:?int,expiresat:?int,levels:array}
     */
    public static function get_instructor_certificate_status(int $userid, ?int $now = null): array {
        $unified = self::get_instructor_unified_status($userid, $now);
        $levels = self::get_instructor_levels_status($userid, $now);
        return [
            'status' => $unified['status'],
            'anchor' => $unified['anchor'],
            'expiresat' => $unified['expiresat'],
            'levels' => $levels,
        ];
    }

    /**
     * Persist shared expiry from obtained / renewal dates.
     * Missing dates stay pending. Teaching dates are not used as the start.
     *
     * @param int $userid
     * @return void
     */
    public static function sync_instructor_expiry_from_dates(int $userid): void {
        global $DB;
        $userid = (int)$userid;
        if ($userid <= 0) {
            return;
        }
        if (!$DB->get_manager()->field_exists('local_tm_cert_instrcert', 'expiresat')) {
            return;
        }
        $profile = $DB->get_record('local_tm_cert_instrcert', ['userid' => $userid]);
        if (!$profile) {
            return;
        }
        $levels = self::get_user_instructor_levels($userid);
        $highest = self::highest_instructor_level($levels);
        $certified = !empty($profile->certifiedat) ? (int)$profile->certifiedat : 0;
        $renewed = !empty($profile->renewedat) ? (int)$profile->renewedat : 0;
        $anchor = max($certified, $renewed);
        $now = time();
        if ($highest === '' || $anchor <= 0) {
            $profile->validfrom = null;
            $profile->expiresat = null;
            $profile->periodstart = null;
            $profile->extendcheckedat = null;
            $profile->timemodified = $now;
            $DB->update_record('local_tm_cert_instrcert', $profile);
            return;
        }
        $months = self::instructor_validity_months($highest);
        $profile->validfrom = $anchor;
        $profile->periodstart = $anchor;
        $profile->expiresat = self::instructor_expiry_timestamp($anchor, $months);
        $profile->extendcheckedat = null;
        $profile->timemodified = $now;
        $DB->update_record('local_tm_cert_instrcert', $profile);
    }

    /**
     * Recalculate stored expiry after Admin changes month settings.
     * Keeps the current window start; does not invent dates.
     *
     * @return void
     */
    public static function recompute_all_instructor_expiries(): void {
        global $DB;
        if (!$DB->get_manager()->field_exists('local_tm_cert_instrcert', 'expiresat')) {
            return;
        }
        $profiles = $DB->get_records('local_tm_cert_instrcert');
        foreach ($profiles as $profile) {
            $userid = (int)$profile->userid;
            $levels = self::get_user_instructor_levels($userid);
            $highest = self::highest_instructor_level($levels);
            $periodstart = !empty($profile->periodstart) ? (int)$profile->periodstart : 0;
            if ($periodstart <= 0) {
                self::sync_instructor_expiry_from_dates($userid);
                continue;
            }
            if ($highest === '') {
                continue;
            }
            $profile->expiresat = self::instructor_expiry_timestamp(
                $periodstart,
                self::instructor_validity_months($highest)
            );
            $profile->timemodified = time();
            $DB->update_record('local_tm_cert_instrcert', $profile);
        }
    }

    /**
     * Upgrade helper: fill empty stored expiry from existing dates only.
     *
     * @return void
     */
    public static function backfill_instructor_expiry_fields(): void {
        global $DB;
        if (!$DB->get_manager()->table_exists('local_tm_cert_instrcert')) {
            return;
        }
        if (!$DB->get_manager()->field_exists('local_tm_cert_instrcert', 'expiresat')) {
            return;
        }
        $profiles = $DB->get_records('local_tm_cert_instrcert');
        foreach ($profiles as $profile) {
            if (!empty($profile->expiresat)) {
                continue;
            }
            self::sync_instructor_expiry_from_dates((int)$profile->userid);
        }
    }

    /**
     * Process instructors whose exclusive expiry has been reached.
     * Safe to rerun: each expiry instant is marked after one decision.
     *
     * @param int|null $now
     * @return array{checked:int,extended:int,expired:int}
     */
    public static function process_due_instructor_extensions(?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $out = ['checked' => 0, 'extended' => 0, 'expired' => 0];
        if (!$DB->get_manager()->field_exists('local_tm_cert_instrcert', 'expiresat')) {
            return $out;
        }
        $profiles = $DB->get_records_select(
            'local_tm_cert_instrcert',
            'expiresat IS NOT NULL AND expiresat > 0 AND expiresat <= :now',
            ['now' => $now]
        );
        foreach ($profiles as $profile) {
            $guard = 0;
            while (!empty($profile->expiresat) && (int)$profile->expiresat <= $now && $guard < 24) {
                $guard++;
                $expiresat = (int)$profile->expiresat;
                if (!empty($profile->extendcheckedat) && (int)$profile->extendcheckedat === $expiresat) {
                    break;
                }
                $out['checked']++;
                $userid = (int)$profile->userid;
                $extended = false;
                if (self::instructor_extend_by_teaching()
                        && self::instructor_has_qualifying_teaching($userid, $profile)) {
                    $levels = self::get_user_instructor_levels($userid);
                    $highest = self::highest_instructor_level($levels);
                    $months = $highest !== '' ? self::instructor_validity_months($highest) : 0;
                    if ($months > 0) {
                        $profile->periodstart = $expiresat;
                        $profile->validfrom = !empty($profile->validfrom) ? (int)$profile->validfrom : $expiresat;
                        $profile->expiresat = self::instructor_expiry_timestamp($expiresat, $months);
                        $profile->renewedat = $expiresat;
                        $profile->extendcheckedat = $expiresat;
                        $profile->timemodified = $now;
                        $DB->update_record('local_tm_cert_instrcert', $profile);
                        $extended = true;
                        $out['extended']++;
                    }
                }
                if (!$extended) {
                    $profile->extendcheckedat = $expiresat;
                    $profile->timemodified = $now;
                    $DB->update_record('local_tm_cert_instrcert', $profile);
                    $out['expired']++;
                    break;
                }
            }
        }
        return $out;
    }

    /**
     * Highest-level assigned teaching in the current window, completed, with a real examinee.
     *
     * @param int $userid
     * @param \stdClass $profile
     * @return bool
     */
    public static function instructor_has_qualifying_teaching(int $userid, \stdClass $profile): bool {
        return count(self::instructor_qualifying_teaching_sessions($userid, $profile)) > 0;
    }

    /**
     * Same qualifying-teaching rule as instructor_has_qualifying_teaching(), returned as session rows for display.
     *
     * @param int $userid
     * @param \stdClass $profile
     * @return \stdClass[]
     */
    public static function instructor_qualifying_teaching_sessions(int $userid, \stdClass $profile): array {
        global $DB;
        $levels = self::get_user_instructor_levels($userid);
        $highest = self::highest_instructor_level($levels);
        if ($highest === '' || $userid <= 0) {
            return [];
        }
        $periodstart = !empty($profile->periodstart) ? (int)$profile->periodstart : 0;
        $expiresat = !empty($profile->expiresat) ? (int)$profile->expiresat : 0;
        if ($periodstart <= 0 || $expiresat <= 0) {
            return [];
        }
        $where = 'instructorid = :uid AND certlevel = :lv AND starttime >= :pstart AND starttime < :pexp AND starttime > 0';
        if ($DB->get_manager()->field_exists('local_tm_cert_sessions', 'sessionkind')) {
            $where .= " AND (sessionkind IS NULL OR sessionkind = '' OR sessionkind = 'exam')";
        }
        $sessions = $DB->get_records_select(
            'local_tm_cert_sessions',
            $where,
            [
                'uid' => $userid,
                'lv' => $highest,
                'pstart' => $periodstart,
                'pexp' => $expiresat,
            ],
            'starttime ASC, id ASC'
        );
        require_once(__DIR__ . '/session_manager.php');
        $matched = [];
        foreach ($sessions as $session) {
            if (!session_manager::is_ended($session)) {
                continue;
            }
            if (self::session_has_actual_examinee($session)) {
                $matched[] = $session;
            }
        }
        return $matched;
    }

    /**
     * A completed session counts only when at least one rostered examinee actually sat.
     *
     * @param \stdClass $session
     * @return bool
     */
    public static function session_has_actual_examinee(\stdClass $session): bool {
        global $DB;
        $enrols = $DB->get_records_select(
            'local_tm_cert_enrols',
            'sessionid = :sid AND status <> :cancelled',
            ['sid' => (int)$session->id, 'cancelled' => 2]
        );
        if (empty($enrols)) {
            return false;
        }
        foreach ($enrols as $enrol) {
            if ($enrol->practicalscore !== null && $enrol->practicalscore !== '') {
                return true;
            }
            if ($DB->record_exists('local_tm_cert_assess_res', ['enrolid' => (int)$enrol->id])) {
                return true;
            }
            if ($DB->record_exists('local_tm_cert_rollcall', ['enrolid' => (int)$enrol->id])) {
                return true;
            }
            if (self::userid_has_session_quiz_attempt((int)$enrol->userid, $session)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param int $userid
     * @param string $level
     * @return bool
     */
    public static function userid_has_level_quiz_attempt(int $userid, string $level): bool {
        global $DB;
        $courseid = self::get_moodle_courseid_for_level($level);
        if ($courseid <= 0 || $userid <= 0) {
            return false;
        }
        $sql = "SELECT qa.id
                  FROM {quiz_attempts} qa
                  JOIN {quiz} q ON q.id = qa.quiz
                 WHERE qa.userid = :uid
                   AND q.course = :courseid
                   AND qa.preview = 0";
        return $DB->record_exists_sql($sql, ['uid' => $userid, 'courseid' => $courseid]);
    }

    /**
     * Count a quiz attempt only when it belongs to this session window.
     *
     * @param int $userid
     * @param \stdClass $session
     * @return bool
     */
    public static function userid_has_session_quiz_attempt(int $userid, \stdClass $session): bool {
        global $DB;
        $courseid = self::get_moodle_courseid_for_level((string)$session->certlevel);
        $start = (int)($session->starttime ?? 0);
        $end = (int)($session->endtime ?? 0);
        if ($courseid <= 0 || $userid <= 0 || $start <= 0 || $end <= 0) {
            return false;
        }
        $sql = "SELECT qa.id
                  FROM {quiz_attempts} qa
                  JOIN {quiz} q ON q.id = qa.quiz
                 WHERE qa.userid = :uid
                   AND q.course = :courseid
                   AND qa.preview = 0
                   AND qa.timestart >= :starttime
                   AND qa.timestart <= :endtime";
        return $DB->record_exists_sql($sql, [
            'uid' => $userid,
            'courseid' => $courseid,
            'starttime' => $start,
            'endtime' => $end,
        ]);
    }

    /**
     * Session teaching window must sit inside the assigned instructor validity.
     *
     * @param int $userid
     * @param string $level
     * @param int $starttime
     * @param int $endtime
     * @return bool
     */
    public static function instructor_validity_covers_session(int $userid, string $level, int $starttime, int $endtime): bool {
        $status = self::get_instructor_level_status($userid, $level);
        if (($status['status'] ?? '') !== self::INSTR_STATUS_VALID) {
            return false;
        }
        $expiresat = (int)($status['expiresat'] ?? 0);
        $anchor = (int)($status['anchor'] ?? 0);
        if ($expiresat <= 0 || $starttime <= 0 || $endtime <= 0) {
            return false;
        }
        if ($anchor > 0 && $starttime < $anchor) {
            return false;
        }
        return $endtime <= $expiresat;
    }
}
