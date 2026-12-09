<?php
/**
 * Unit tests for Attendance Binary Grade helpers.
 *
 * @package    local_tm_certification
 * @category   test
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../classes/attendance_helper.php');

/**
 * @coversDefaultClass \local_tm_certification\attendance_helper
 */
class attendance_binary_grade_test extends \advanced_testcase {

    /**
     * @covers ::status_row_is_present
     * @covers ::status_row_is_absent
     */
    public function test_status_row_semantic_mapping(): void {
        $present = (object)['acronym' => '參', 'description' => '〔參〕'];
        $absent = (object)['acronym' => '缺', 'description' => '〔缺〕'];

        $this->assertTrue(attendance_helper::status_row_is_present($present));
        $this->assertFalse(attendance_helper::status_row_is_absent($present));

        $this->assertTrue(attendance_helper::status_row_is_absent($absent));
        $this->assertFalse(attendance_helper::status_row_is_present($absent));
    }

    /**
     * @covers ::compute_binary_attendance_rawgrade
     */
    public function test_compute_binary_rawgrade_skips_non_numeric(): void {
        $attendance = (object)['id' => 1, 'grade' => 0, 'course' => 1];
        $this->assertNull(attendance_helper::compute_binary_attendance_rawgrade($attendance, 2));

        $attendance->grade = -1;
        $this->assertNull(attendance_helper::compute_binary_attendance_rawgrade($attendance, 2));
    }

    /**
     * @covers ::compute_binary_attendance_rawgrade
     * @covers ::user_has_present_on_attendance_activity
     * @covers ::sync_binary_attendance_grade_for_user
     */
    public function test_binary_grade_full_marks_or_zero(): void {
        global $DB;

        $this->resetAfterTest(true);

        if (!$DB->get_manager()->table_exists('attendance')) {
            $this->markTestSkipped('mod_attendance not installed');
        }

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');

        /** @var \mod_attendance_generator $attgen */
        $attgen = $generator->get_plugin_generator('mod_attendance');
        $attendance = $attgen->create_instance(['course' => $course->id, 'grade' => 10]);

        $statuses = $DB->get_records('attendance_statuses', [
            'attendanceid' => $attendance->id,
            'deleted' => 0,
        ]);
        $presentid = 0;
        $absentid = 0;
        foreach ($statuses as $st) {
            // Prefer plugin semantic 〔參〕／〔缺〕 if generator created EN defaults — remap acronyms.
            if (attendance_helper::status_row_is_present($st) || strcasecmp((string)$st->acronym, 'P') === 0) {
                $st->acronym = '參';
                $st->description = '〔參〕';
                $DB->update_record('attendance_statuses', $st);
                $presentid = (int)$st->id;
            } else if (attendance_helper::status_row_is_absent($st)
                    || strcasecmp((string)$st->acronym, 'A') === 0
                    || !empty($st->setunmarked)) {
                $st->acronym = '缺';
                $st->description = '〔缺〕';
                $DB->update_record('attendance_statuses', $st);
                if ($absentid === 0) {
                    $absentid = (int)$st->id;
                }
            }
        }
        $this->assertGreaterThan(0, $presentid, 'Present status required');
        $this->assertGreaterThan(0, $absentid, 'Absent status required');

        $sess = new \stdClass();
        $sess->attendanceid = $attendance->id;
        $sess->groupid = 0;
        $sess->sessdate = time();
        $sess->duration = 3600;
        $sess->lasttaken = 0;
        $sess->lasttakenby = 0;
        $sess->timemodified = time();
        $sess->description = 'binary_grade_test';
        $sess->descriptionformat = FORMAT_HTML;
        $sess->studentscanmark = 0;
        $sess->autoassignstatus = 0;
        $sess->subnet = '';
        $sess->studentpassword = '';
        $sess->includeqrcode = 0;
        $sessid = (int)$DB->insert_record('attendance_sessions', $sess);

        $statusset = implode(',', array_keys($statuses));
        $now = time();

        // Absent only → 0.
        $log = (object)[
            'sessionid' => $sessid,
            'studentid' => $student->id,
            'statusid' => $absentid,
            'statusset' => $statusset,
            'timetaken' => $now,
            'takenby' => $student->id,
            'remarks' => 'absent',
            'ipaddress' => '',
            'timemodified' => $now,
        ];
        $logid = (int)$DB->insert_record('attendance_log', $log);

        $attrow = $DB->get_record('attendance', ['id' => $attendance->id], '*', MUST_EXIST);
        $this->assertFalse(attendance_helper::user_has_present_on_attendance_activity(
            (int)$attendance->id,
            (int)$student->id
        ));
        $this->assertSame(0.0, attendance_helper::compute_binary_attendance_rawgrade(
            $attrow,
            (int)$student->id
        ));

        attendance_helper::sync_binary_attendance_grade_for_user(
            (int)$attendance->id,
            (int)$student->id,
            (int)$course->id
        );
        $grades = grade_get_grades($course->id, 'mod', 'attendance', $attendance->id, $student->id);
        $this->assertEquals(0, (float)$grades->items[0]->grades[$student->id]->grade);

        // Remake to Present → Full marks (10, not 100).
        $upd = $DB->get_record('attendance_log', ['id' => $logid], '*', MUST_EXIST);
        $upd->statusid = $presentid;
        $upd->remarks = 'present';
        $upd->timemodified = time();
        $DB->update_record('attendance_log', $upd);

        $this->assertTrue(attendance_helper::user_has_present_on_attendance_activity(
            (int)$attendance->id,
            (int)$student->id
        ));
        $this->assertSame(10.0, attendance_helper::compute_binary_attendance_rawgrade(
            $attrow,
            (int)$student->id
        ));

        attendance_helper::sync_binary_attendance_grade_for_user(
            (int)$attendance->id,
            (int)$student->id,
            (int)$course->id
        );
        $grades = grade_get_grades($course->id, 'mod', 'attendance', $attendance->id, $student->id);
        $this->assertEquals(10, (float)$grades->items[0]->grades[$student->id]->grade);

        // Last Present → Absent → 0.
        $upd = $DB->get_record('attendance_log', ['id' => $logid], '*', MUST_EXIST);
        $upd->statusid = $absentid;
        $upd->timemodified = time();
        $DB->update_record('attendance_log', $upd);

        attendance_helper::sync_binary_attendance_grade_for_user(
            (int)$attendance->id,
            (int)$student->id,
            (int)$course->id
        );
        $grades = grade_get_grades($course->id, 'mod', 'attendance', $attendance->id, $student->id);
        $this->assertEquals(0, (float)$grades->items[0]->grades[$student->id]->grade);
    }
}
