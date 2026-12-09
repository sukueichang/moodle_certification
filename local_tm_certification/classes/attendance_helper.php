<?php
/**
 * Link to existing mod_attendance activities (never create new activities).
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/catalog_manager.php');
require_once(__DIR__ . '/session_manager.php');

class attendance_helper {

    /**
     * Resolve attendance instance from a course-module id.
     *
     * @return array{cmid:int, attendanceid:int, courseid:int}|null
     */
    public static function resolve_from_cmid(int $cmid): ?array {
        global $DB;

        if ($cmid <= 0) {
            return null;
        }
        $moduleid = (int)$DB->get_field('modules', 'id', ['name' => 'attendance']);
        if ($moduleid <= 0) {
            return null;
        }
        $cm = $DB->get_record('course_modules', [
            'id' => $cmid,
            'module' => $moduleid,
            'deletioninprogress' => 0,
        ]);
        if (!$cm || empty($cm->instance)) {
            return null;
        }
        if (!$DB->record_exists('attendance', ['id' => (int)$cm->instance])) {
            return null;
        }
        return [
            'cmid' => (int)$cm->id,
            'attendanceid' => (int)$cm->instance,
            'courseid' => (int)$cm->course,
        ];
    }

    /**
     * List existing attendance activities in a course for admin dropdowns.
     *
     * @return array<int,string> cmid => label
     */
    public static function attendance_options_for_course(int $courseid): array {
        global $DB;

        if ($courseid <= 0) {
            return [];
        }
        $moduleid = (int)$DB->get_field('modules', 'id', ['name' => 'attendance']);
        if ($moduleid <= 0) {
            return [];
        }

        $sql = 'SELECT cm.id, a.name
                  FROM {course_modules} cm
                  JOIN {attendance} a ON a.id = cm.instance
                 WHERE cm.course = :courseid
                   AND cm.module = :moduleid
                   AND cm.deletioninprogress = 0
              ORDER BY a.name ASC';
        $rows = $DB->get_records_sql($sql, ['courseid' => $courseid, 'moduleid' => $moduleid]);
        $out = [];
        foreach ($rows as $row) {
            $out[(int)$row->id] = format_string($row->name) . ' (cmid ' . (int)$row->id . ')';
        }
        return $out;
    }

    /**
     * Ensure a session slot inside one existing attendance activity (by cmid).
     * Does NOT create a new mod_attendance activity.
     * When $updateprimary is true, stores cmid/sessid on the cert session (legacy single pointer).
     *
     * @return array{cmid:int|null, attendancesessid:int|null, warning:?string}
     */
    public static function ensure_attendance_slot_on_cmid(
        int $sessionid,
        int $cmid,
        bool $updateprimary = false
    ): array {
        global $DB;

        $session = session_manager::get_session($sessionid);
        $result = ['cmid' => null, 'attendancesessid' => null, 'warning' => null];

        if ($cmid <= 0) {
            $result['warning'] = 'no_attendance_mapping';
            return $result;
        }

        $resolved = self::resolve_from_cmid($cmid);
        if (!$resolved) {
            $result['warning'] = 'attendance_cm_invalid';
            return $result;
        }

        $mappedcourse = catalog_manager::get_moodle_courseid_for_level((string)$session->certlevel);
        if ($mappedcourse > 0 && $resolved['courseid'] !== $mappedcourse) {
            $result['warning'] = 'attendance_course_mismatch';
        }

        $attendanceid = $resolved['attendanceid'];
        $slotdate = (int)$session->starttime;
        $duration = max(0, (int)$session->endtime - $slotdate);
        $desc = (string)$session->name;

        $existing = null;
        // Only reuse session.attendancesessid when it belongs to this same attendance activity.
        if ($updateprimary && !empty($session->attendancesessid)
                && (int)$session->attendancecmid === (int)$resolved['cmid']) {
            $existing = $DB->get_record('attendance_sessions', [
                'id' => (int)$session->attendancesessid,
                'attendanceid' => $attendanceid,
            ]);
        }
        if (!$existing) {
            $existing = $DB->get_record_select(
                'attendance_sessions',
                'attendanceid = :aid AND sessdate = :sd AND description = :desc',
                ['aid' => $attendanceid, 'sd' => $slotdate, 'desc' => $desc]
            );
        }

        if ($existing) {
            $attsessid = (int)$existing->id;
        } else {
            $slot = new \stdClass();
            $slot->attendanceid = $attendanceid;
            $slot->groupid = 0;
            $slot->sessdate = $slotdate;
            $slot->duration = $duration;
            $slot->lasttaken = 0;
            $slot->lasttakenby = 0;
            $slot->timemodified = time();
            $slot->description = $desc;
            $slot->descriptionformat = FORMAT_HTML;
            $slot->studentscanmark = 0;
            $slot->autoassignstatus = 0;
            $slot->subnet = '';
            $slot->studentpassword = '';
            $slot->includeqrcode = 0;
            $attsessid = (int)$DB->insert_record('attendance_sessions', $slot);
        }

        if ($updateprimary) {
            $upd = new \stdClass();
            $upd->id = $sessionid;
            $upd->attendancecmid = $resolved['cmid'];
            $upd->attendancesessid = $attsessid;
            $upd->timemodified = time();
            $DB->update_record('local_tm_cert_sessions', $upd);
        }

        $result['cmid'] = $resolved['cmid'];
        $result['attendancesessid'] = $attsessid;
        return $result;
    }

    /**
     * After session create/approve: ensure slots for every attendance activity linked
     * by this level's assessment components (unique cmids). Falls back to legacy level map.
     *
     * @return array{cmid:int|null, attendancesessid:int|null, warning:?string, slots:array}
     */
    public static function ensure_attendance_slot_for_session(int $sessionid): array {
        require_once(__DIR__ . '/assessment_manager.php');

        $session = session_manager::get_session($sessionid);
        $level = (string)$session->certlevel;
        $cmids = assessment_manager::attendance_cmids_for_level($level);

        // Prefer already-stored session cmid if components list is empty.
        if (empty($cmids) && !empty($session->attendancecmid)) {
            $cmids = [(int)$session->attendancecmid];
        }

        $aggregate = [
            'cmid' => null,
            'attendancesessid' => null,
            'warning' => null,
            'slots' => [],
        ];
        if (empty($cmids)) {
            $aggregate['warning'] = 'no_attendance_mapping';
            return $aggregate;
        }

        $first = true;
        foreach ($cmids as $cmid) {
            $slot = self::ensure_attendance_slot_on_cmid($sessionid, (int)$cmid, $first);
            $aggregate['slots'][] = $slot;
            if ($first) {
                $aggregate['cmid'] = $slot['cmid'];
                $aggregate['attendancesessid'] = $slot['attendancesessid'];
                $aggregate['warning'] = $slot['warning'];
                $first = false;
            } else if (!empty($slot['warning']) && empty($aggregate['warning'])) {
                $aggregate['warning'] = $slot['warning'];
            }
        }
        return $aggregate;
    }

    /**
     * Write/update attendance_log for one student on a specific attendance activity (cmid).
     * When $cmid is 0, uses the session primary / level fallback (legacy).
     *
     * @param bool $present true = 〔參〕/Present, false = 〔缺〕/Absent
     * @return array{ok:bool,warning:?string}
     */
    public static function upsert_practical_mark(
        int $sessionid,
        int $userid,
        bool $present,
        string $remarks,
        int $cmid = 0
    ): array {
        global $DB, $USER;

        $out = ['ok' => false, 'warning' => null];

        if ($cmid > 0) {
            $slot = self::ensure_attendance_slot_on_cmid($sessionid, $cmid, false);
        } else {
            $slot = self::ensure_attendance_slot_for_session($sessionid);
        }
        if (empty($slot['attendancesessid']) || empty($slot['cmid'])) {
            $out['warning'] = $slot['warning'] ?? 'no_attendance_mapping';
            return $out;
        }

        $resolved = self::resolve_from_cmid((int)$slot['cmid']);
        if (!$resolved) {
            $out['warning'] = 'attendance_cm_invalid';
            return $out;
        }

        $attendanceid = (int)$resolved['attendanceid'];
        $attsessid = (int)$slot['attendancesessid'];
        $statusid = self::resolve_status_id($attendanceid, $present);
        if ($statusid <= 0) {
            $out['warning'] = 'attendance_status_missing';
            return $out;
        }

        $statusset = self::statusset_csv($attendanceid);
        $now = time();
        $takenby = (int)($USER->id ?? 0);
        $existing = $DB->get_record('attendance_log', [
            'sessionid' => $attsessid,
            'studentid' => $userid,
        ]);

        if ($existing) {
            $existing->statusid = $statusid;
            $existing->statusset = $statusset;
            $existing->remarks = \core_text::substr($remarks, 0, 255);
            $existing->timetaken = $now;
            $existing->takenby = $takenby;
            $existing->timemodified = $now;
            $DB->update_record('attendance_log', $existing);
        } else {
            $log = new \stdClass();
            $log->sessionid = $attsessid;
            $log->studentid = $userid;
            $log->statusid = $statusid;
            $log->statusset = $statusset;
            $log->timetaken = $now;
            $log->takenby = $takenby;
            $log->remarks = \core_text::substr($remarks, 0, 255);
            $log->ipaddress = '';
            $log->timemodified = $now;
            $DB->insert_record('attendance_log', $log);
        }

        $DB->set_field('attendance_sessions', 'lasttaken', $now, ['id' => $attsessid]);
        $DB->set_field('attendance_sessions', 'lasttakenby', $takenby, ['id' => $attsessid]);
        $DB->set_field('attendance_sessions', 'timemodified', $now, ['id' => $attsessid]);

        self::sync_binary_attendance_grade_for_user($attendanceid, $userid);

        $out['ok'] = true;
        return $out;
    }

    /**
     * Binary grade sync after log write: ≥1 semantic Present on this activity → Full marks;
     * otherwise → 0. Writes the existing Attendance grade item via grade_update.
     * Does not use attendance_update_users_grade (native averaging).
     *
     * @param int $courseid Optional; 0 = read from attendance.course
     */
    public static function sync_binary_attendance_grade_for_user(
        int $attendanceid,
        int $userid,
        int $courseid = 0
    ): void {
        global $CFG, $DB;

        if ($attendanceid <= 0 || $userid <= 0) {
            return;
        }

        $attendance = $DB->get_record('attendance', ['id' => $attendanceid]);
        if (!$attendance) {
            return;
        }

        $raw = self::compute_binary_attendance_rawgrade($attendance, $userid);
        if ($raw === null) {
            return;
        }

        if ($courseid <= 0) {
            $courseid = (int)$attendance->course;
        }
        if ($courseid <= 0) {
            return;
        }

        require_once($CFG->libdir . '/gradelib.php');

        $grade = (object)[
            'userid' => $userid,
            'rawgrade' => $raw,
        ];

        try {
            grade_update(
                'mod/attendance',
                $courseid,
                'mod',
                'attendance',
                $attendanceid,
                0,
                [$userid => $grade]
            );
        } catch (\Throwable $e) {
            debugging('local_tm_certification binary attendance grade: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Full marks (attendance.grade) or 0.0, or null when activity has no numeric grade.
     *
     * @param \stdClass $attendance Row from {attendance}
     * @return float|null
     */
    public static function compute_binary_attendance_rawgrade(\stdClass $attendance, int $userid): ?float {
        $max = isset($attendance->grade) ? (float)$attendance->grade : 0.0;
        if ($max <= 0) {
            return null;
        }
        $aid = (int)$attendance->id;
        if ($aid <= 0 || $userid <= 0) {
            return null;
        }
        return self::user_has_present_on_attendance_activity($aid, $userid) ? $max : 0.0;
    }

    /**
     * Whether the learner currently has ≥1 semantic 〔參〕/Present log on this attendance instance.
     */
    public static function user_has_present_on_attendance_activity(int $attendanceid, int $userid): bool {
        global $DB;

        if ($attendanceid <= 0 || $userid <= 0) {
            return false;
        }

        $presentids = self::present_status_ids($attendanceid);
        if (empty($presentids)) {
            return false;
        }

        list($insql, $params) = $DB->get_in_or_equal($presentids, SQL_PARAMS_NAMED, 'st');
        $params['userid'] = $userid;
        $params['aid'] = $attendanceid;

        return $DB->record_exists_sql(
            "SELECT 1
               FROM {attendance_log} l
               JOIN {attendance_sessions} s ON s.id = l.sessionid
              WHERE l.studentid = :userid
                AND s.attendanceid = :aid
                AND l.statusid {$insql}",
            $params
        );
    }

    /**
     * @deprecated Use sync_binary_attendance_grade_for_user. Kept as alias for callers.
     */
    public static function sync_attendance_gradebook(int $attendanceid, int $userid): void {
        self::sync_binary_attendance_grade_for_user($attendanceid, $userid);
    }

    /**
     * Whether the user has at least one 〔參〕/Present mark on any attendance activity
     * linked for the level (components, else legacy level map).
     */
    public static function user_has_present_mark_for_level(int $userid, string $level): bool {
        require_once(__DIR__ . '/assessment_manager.php');
        $cmids = assessment_manager::attendance_cmids_for_level($level);
        foreach ($cmids as $cmid) {
            $r = self::check_present_on_cmid($userid, (int)$cmid);
            if (!empty($r['passed'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Read 〔參〕/Present (or 〔缺〕) for a user on an attendance activity.
     *
     * If $preferattsessid > 0 and a log exists for that slot, that log wins.
     * Otherwise any Present on the activity counts as pass; only Absent marks ⇒ fail;
     * no log ⇒ pending.
     *
     * @return array{required:bool,passed:?bool,pending:bool,warning:?string,score:?float}
     */
    public static function check_present_on_cmid(int $userid, int $cmid, int $preferattsessid = 0): array {
        global $DB;

        $empty = [
            'required' => true,
            'passed' => null,
            'pending' => true,
            'warning' => null,
            'score' => null,
        ];
        if ($userid <= 0 || $cmid <= 0) {
            $empty['warning'] = 'attendance_cm_invalid';
            return $empty;
        }
        $resolved = self::resolve_from_cmid($cmid);
        if (!$resolved) {
            $empty['warning'] = 'attendance_cm_invalid';
            return $empty;
        }

        $attendanceid = (int)$resolved['attendanceid'];
        $presentids = self::present_status_ids($attendanceid);

        if ($preferattsessid > 0) {
            $log = $DB->get_record('attendance_log', [
                'sessionid' => $preferattsessid,
                'studentid' => $userid,
            ]);
            if ($log) {
                $sid = (int)$log->statusid;
                $ispresent = in_array($sid, $presentids, true);
                $grade = $DB->get_field('attendance_statuses', 'grade', ['id' => $sid]);
                return [
                    'required' => true,
                    'passed' => $ispresent,
                    'pending' => false,
                    'warning' => null,
                    'score' => $grade !== false ? (float)$grade : null,
                ];
            }
        }

        if (empty($presentids)) {
            $empty['warning'] = 'attendance_status_missing';
            return $empty;
        }

        list($insql, $params) = $DB->get_in_or_equal($presentids, SQL_PARAMS_NAMED, 'st');
        $params['userid'] = $userid;
        $params['aid'] = $attendanceid;
        $haspresent = $DB->record_exists_sql(
            "SELECT 1
               FROM {attendance_log} l
               JOIN {attendance_sessions} s ON s.id = l.sessionid
              WHERE l.studentid = :userid
                AND s.attendanceid = :aid
                AND l.statusid {$insql}",
            $params
        );
        if ($haspresent) {
            return [
                'required' => true,
                'passed' => true,
                'pending' => false,
                'warning' => null,
                'score' => null,
            ];
        }

        $hasany = $DB->record_exists_sql(
            "SELECT 1
               FROM {attendance_log} l
               JOIN {attendance_sessions} s ON s.id = l.sessionid
              WHERE l.studentid = :userid
                AND s.attendanceid = :aid",
            ['userid' => $userid, 'aid' => $attendanceid]
        );
        if ($hasany) {
            return [
                'required' => true,
                'passed' => false,
                'pending' => false,
                'warning' => null,
                'score' => null,
            ];
        }

        return $empty;
    }

    /**
     * All status ids that count as 〔參〕/Present for an attendance activity.
     *
     * @return int[]
     */
    public static function present_status_ids(int $attendanceid): array {
        return self::status_ids_for_semantic($attendanceid, true);
    }

    /**
     * All status ids that count as 〔缺〕/Absent for an attendance activity.
     *
     * @return int[]
     */
    public static function absent_status_ids(int $attendanceid): array {
        return self::status_ids_for_semantic($attendanceid, false);
    }

    /**
     * Whether a status row is semantic Present (〔參〕).
     * Target Status Set confirmed: 〔參〕／〔缺〕 only.
     */
    public static function status_row_is_present(\stdClass $row): bool {
        $acronym = trim((string)($row->acronym ?? ''));
        foreach (['參', 'PR', 'Pr', 'P', 'Present', '出席'] as $want) {
            if (strcasecmp($acronym, $want) === 0) {
                return true;
            }
        }
        $desc = trim((string)($row->description ?? ''));
        $descl = \core_text::strtolower($desc);
        return $desc === '出席' || $desc === '參' || $descl === 'present'
            || strpos($desc, '〔參〕') !== false;
    }

    /**
     * Whether a status row is semantic Absent (〔缺〕).
     */
    public static function status_row_is_absent(\stdClass $row): bool {
        $acronym = trim((string)($row->acronym ?? ''));
        foreach (['缺', 'Ab', 'Absent', 'A', '缺席'] as $want) {
            if (strcasecmp($acronym, $want) === 0) {
                return true;
            }
        }
        $desc = trim((string)($row->description ?? ''));
        $descl = \core_text::strtolower($desc);
        return $desc === '缺席' || $desc === '缺' || $descl === 'absent'
            || strpos($desc, '〔缺〕') !== false;
    }

    /**
     * @return int[]
     */
    private static function status_ids_for_semantic(int $attendanceid, bool $present): array {
        global $DB;

        if ($attendanceid <= 0) {
            return [];
        }

        $rows = $DB->get_records('attendance_statuses', [
            'attendanceid' => $attendanceid,
            'deleted' => 0,
        ]);
        if (empty($rows)) {
            return [];
        }

        $ids = [];
        foreach ($rows as $row) {
            if ($present ? self::status_row_is_present($row) : self::status_row_is_absent($row)) {
                $ids[] = (int)$row->id;
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Resolve Present/Absent status id via central Status Mapping (〔參〕／〔缺〕).
     */
    public static function resolve_status_id(int $attendanceid, bool $present): int {
        global $DB;

        $ids = $present
            ? self::present_status_ids($attendanceid)
            : self::absent_status_ids($attendanceid);
        if (!empty($ids)) {
            return (int)$ids[0];
        }

        $rows = $DB->get_records('attendance_statuses', [
            'attendanceid' => $attendanceid,
            'deleted' => 0,
        ]);
        if (empty($rows)) {
            return 0;
        }

        // Fallback: present = highest grade; absent = unmarked or lowest grade.
        $best = null;
        foreach ($rows as $row) {
            if ($present) {
                if ($best === null || (float)$row->grade > (float)$best->grade) {
                    $best = $row;
                }
            } else {
                if (!empty($row->setunmarked)) {
                    return (int)$row->id;
                }
                if ($best === null || (float)$row->grade < (float)$best->grade) {
                    $best = $row;
                }
            }
        }
        return $best ? (int)$best->id : 0;
    }

    private static function statusset_csv(int $attendanceid): string {
        global $DB;
        $rows = $DB->get_records('attendance_statuses', [
            'attendanceid' => $attendanceid,
            'deleted' => 0,
        ], 'id ASC', 'id');
        return implode(',', array_keys($rows));
    }
}
