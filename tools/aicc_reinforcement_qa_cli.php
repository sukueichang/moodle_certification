<?php
/**
 * Local QA CLI for 0.31.0-AICC reinforcement R01-R03 and parts of R06/R07.
 *
 * Run from Moodle root:
 *   php tools is not used; this file is invoked with Moodle config via:
 *   php C:\...\tools\aicc_reinforcement_qa_cli.php
 *
 * This script bootstraps the local QA Moodle. It is not a production tool.
 */

define('CLI_SCRIPT', true);
require('D:/aicc-moodle-qa/moodle/config.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/catalog_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/session_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/enrolment_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/assessment_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/prerequisite_helper.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/instructor_cert_helper.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/instructor_cert_stats.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/instructor_stats.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/instructor_video_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/instructor_certificate_engine.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/certificate_helper.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/candidate_manager.php');
require_once($CFG->libdir . '/enrollib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/course/lib.php');

use local_tm_certification\assessment_manager;
use local_tm_certification\catalog_manager;
use local_tm_certification\certificate_helper;
use local_tm_certification\enrolment_manager;
use local_tm_certification\instructor_cert_helper;
use local_tm_certification\instructor_cert_stats;
use local_tm_certification\instructor_certificate_engine;
use local_tm_certification\instructor_stats;
use local_tm_certification\instructor_video_manager;
use local_tm_certification\prerequisite_helper;
use local_tm_certification\session_manager;
use local_tm_certification\candidate_manager;

$fail = 0;
$pass = 0;
function qa_assert($ok, $label) {
    global $fail, $pass;
    if ($ok) {
        $pass++;
        echo "PASS  $label\n";
    } else {
        $fail++;
        echo "FAIL  $label\n";
    }
}

function qa_user($username) {
    global $DB;
    return $DB->get_record('user', ['username' => $username, 'deleted' => 0], '*', MUST_EXIST);
}

function qa_ensure_course_enrol($userid, $courseid) {
    global $DB;
    $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual'], '*', IGNORE_MULTIPLE);
    if (!$instance) {
        throw new moodle_exception('manual enrol missing');
    }
    if (!is_enrolled(context_course::instance($courseid), $userid)) {
        $plugin = enrol_get_plugin('manual');
        $plugin->enrol_user($instance, $userid, 5);
    }
}

function qa_set_quiz_grade($userid, $grade) {
    global $DB;
    qa_ensure_course_enrol($userid, 2);
    $item = grade_item::fetch([
        'itemtype' => 'mod',
        'itemmodule' => 'quiz',
        'iteminstance' => 1,
        'courseid' => 2,
    ]);
    if (!$item) {
        throw new moodle_exception('quiz grade item missing');
    }
    $item->update_final_grade($userid, $grade, 'quiz');
}

function qa_create_session($level, $kind, $instructorid, $venueid) {
    $start = time() + 120;
    $end = time() + 7200;
    return session_manager::create_session([
        'certlevel' => $level,
        'sessionkind' => $kind,
        'venueid' => $venueid,
        'starttime' => $start,
        'endtime' => $end,
        'instructorid' => $instructorid,
        'status' => session_manager::STATUS_OPEN,
        'createdby' => 2,
    ]);
}

$admin = qa_user('qaadmin');
\core\session\manager::set_user($admin);

echo "plugin=" . get_config('local_tm_certification', 'version') . "\n";

// R01
$pending = qa_user('qa0241rev');
qa_assert(catalog_manager::instructor_missing_stored_expiry((int)$pending->id),
    'R01 pending instructor is missing stored expiry');
$status = catalog_manager::get_instructor_unified_status((int)$pending->id);
qa_assert(($status['status'] ?? '') === catalog_manager::INSTR_STATUS_PENDING,
    'R01 missing expiry stays pending');
qa_assert(!catalog_manager::instructor_validity_covers_session((int)$pending->id, 'basic', time(), time() + 3600),
    'R01 pending instructor cannot teach');
$beforeprofile = $DB->get_record('local_tm_cert_instrcert', ['userid' => $pending->id]);
catalog_manager::save_instructor_cert_profile((int)$pending->id, time(), null);
qa_assert(!catalog_manager::instructor_missing_stored_expiry((int)$pending->id),
    'R01 filling dates clears missing-expiry state');
$filled = catalog_manager::get_instructor_unified_status((int)$pending->id);
qa_assert(($filled['status'] ?? '') === catalog_manager::INSTR_STATUS_VALID && !empty($filled['expiresat']),
    'R01 filled instructor becomes valid with stored expiry');
// Restore pending fixture after the helper check. UI fill is verified separately.
if ($beforeprofile) {
    $beforeprofile->certifiedat = null;
    $beforeprofile->renewedat = null;
    $DB->update_record('local_tm_cert_instrcert', $beforeprofile);
    catalog_manager::sync_instructor_expiry_from_dates((int)$pending->id);
}

// R02
$scope = instructor_stats::sessions_scope(0);
qa_assert(isset($scope[33]), 'R02 regular session scope includes instructor-cert session 33');
$events = instructor_stats::collect_valid_events(0);
$sawinst = false;
foreach ($events as $event) {
    if ((int)$event['sessionid'] === 33) {
        $sawinst = true;
        break;
    }
}
echo 'R02 session 33 valid events: ' . ($sawinst ? 'yes' : 'no') . "\n";
$icstats = instructor_cert_stats::summary(null, null);
qa_assert($icstats['basic_sessions'] >= 1, 'R02 basic instructor-cert session count is at least 1');
qa_assert($icstats['basic_passed'] >= 1, 'R02 basic instructor pass count is at least 1');
$beforepass = $icstats['basic_passed'];
$insta = qa_user('qa_inst_a');
catalog_manager::save_instructor_cert_profile((int)$insta->id, 1796700430, time());
$afterpass = instructor_cert_stats::summary(null, null);
qa_assert($afterpass['basic_passed'] === $beforepass, 'R02 renewal does not increase basic pass count');
catalog_manager::save_instructor_cert_profile((int)$insta->id, 1796700430, 1796700430);

// Historical fill: a learner with only instructor-cert enrol must not hide earlier exam evidence.
$examuser = qa_user('qa0242u03');
$seenbefore = false;
require_once($CFG->dirroot . '/local/tm_certification/classes/r02_stats.php');
$summarybefore = local_tm_certification\r02_stats::summary(0, null, null, false);
echo "R02 site sessions=" . $summarybefore['sessions'] . " attempts=" . $summarybefore['attempts']
    . " passed=" . $summarybefore['passed'] . "\n";
qa_assert((int)$summarybefore['sessions'] >= 18, 'R02 session card includes exam sessions plus instructor-cert sessions');

// R03
$student = qa_user('qa_stu_other');
$studenteval = prerequisite_helper::evaluate_instructor_cert_row(
    (string)$student->email, 'Stu', 'Other', '', 'intermediate'
);
qa_assert(empty($studenteval['eligible']), 'R03 student-only account cannot join intermediate instructor-cert');
$basicinst = qa_user('qa_inst_a');
$basiceval = prerequisite_helper::evaluate_instructor_cert_row(
    (string)$basicinst->email, 'Inst', 'A', '', 'intermediate'
);
qa_assert(!empty($basiceval['eligible']), 'R03 basic instructor can join intermediate instructor-cert');
$origexp = $DB->get_field('local_tm_cert_instrcert', 'expiresat', ['userid' => $basicinst->id]);
$DB->set_field('local_tm_cert_instrcert', 'expiresat', time() - 86400, ['userid' => $basicinst->id]);
$expiredeval = prerequisite_helper::evaluate_instructor_cert_row(
    (string)$basicinst->email, 'Inst', 'A', '', 'intermediate'
);
qa_assert(!empty($expiredeval['eligible']), 'R03 expired basic instructor can still join intermediate instructor-cert');
$DB->set_field('local_tm_cert_instrcert', 'expiresat', $origexp, ['userid' => $basicinst->id]);
$missing = prerequisite_helper::evaluate_instructor_cert_row(
    'nobody-r03@example.test', 'No', 'Body', '', 'intermediate'
);
qa_assert(empty($missing['eligible']), 'R03 missing account cannot join intermediate instructor-cert');

// Ensure intermediate mapping for local QA only.
if ((int)get_config('local_tm_certification', 'mapping_course_intermediate') <= 0) {
    $course = create_course((object)[
        'fullname' => 'AICC QA Intermediate Certification',
        'shortname' => 'AICC-QA-INTER',
        'category' => 1,
        'visible' => 1,
    ]);
    set_config('mapping_course_intermediate', (int)$course->id, 'local_tm_certification');
    echo "mapped intermediate course " . $course->id . "\n";
}
if ((int)get_config('local_tm_certification', 'mapping_course_advanced') <= 0) {
    $course = create_course((object)[
        'fullname' => 'AICC QA Advanced Certification',
        'shortname' => 'AICC-QA-ADV',
        'category' => 1,
        'visible' => 1,
    ]);
    set_config('mapping_course_advanced', (int)$course->id, 'local_tm_certification');
    echo "mapped advanced course " . $course->id . "\n";
}
assessment_manager::ensure_blueprint('intermediate');
assessment_manager::ensure_blueprint('advanced');

// R06 basic instructor-cert flow.
$passemail = 'qa031r06pass@example.test';
$failemail = 'qa031r06fail@example.test';
$passprov = enrolment_manager::provision_or_link_user($passemail, 'Flow', 'Pass', 'QA', 'QA');
$failprov = enrolment_manager::provision_or_link_user($failemail, 'Flow', 'Fail', 'QA', 'QA');
$passid = (int)$passprov['userid'];
$failid = (int)$failprov['userid'];
candidate_manager::ensure_candidate_id($passid, 2);
candidate_manager::ensure_candidate_id($failid, 2);
qa_set_quiz_grade($passid, 80);
qa_set_quiz_grade($failid, 80);
$basicsession = qa_create_session('basic', 'instructor', (int)$insta->id, 1);
$passenrol = enrolment_manager::provision_and_add($basicsession, $passemail, 'Flow', 'Pass', 'QA', 2, 'QA');
$failenrol = enrolment_manager::provision_and_add($basicsession, $failemail, 'Flow', 'Fail', 'QA', 2, 'QA');
assessment_manager::save_practical_score((int)$passenrol['enrolid'], 80, 2);
assessment_manager::save_practical_score((int)$failenrol['enrolid'], 80, 2);
instructor_cert_helper::save_teaching_result((int)$passenrol['enrolid'], instructor_cert_helper::TEACH_PASS);
instructor_cert_helper::save_teaching_result((int)$failenrol['enrolid'], instructor_cert_helper::TEACH_FAIL);
$passlevels = catalog_manager::get_user_instructor_levels($passid);
$faillevels = catalog_manager::get_user_instructor_levels($failid);
qa_assert(in_array('basic', $passlevels, true), 'R06 written+practical+teach grants basic instructor qualification');
qa_assert(!in_array('basic', $faillevels, true), 'R06 teach fail does not grant instructor qualification');
$passeval = assessment_manager::evaluate_overall((int)$passenrol['enrolid']);
$faileval = assessment_manager::evaluate_overall((int)$failenrol['enrolid']);
qa_assert(!empty($passeval['overall']), 'R06 teach-pass learner also passed the exam');
qa_assert(!empty($faileval['overall']), 'R06 teach-fail learner still passed the exam');
instructor_certificate_engine::ensure_for_user($passid);
$passcert = $DB->get_record('local_tm_cert_icert', ['userid' => $passid, 'certlevel' => 'basic']);
qa_assert(!empty($passcert), 'R06 new basic instructor received instructor certificate');
$studentcert = certificate_helper::get_level_certificate_availability($passid, 'basic');
qa_assert(!empty($studentcert['available']), 'R06 passed learner can receive student Customcert');
$failcert = certificate_helper::get_level_certificate_availability($failid, 'basic');
qa_assert(!empty($failcert['available']), 'R06 teach-fail learner can still receive student Customcert');
$failinstcert = $DB->get_record('local_tm_cert_icert', ['userid' => $failid, 'certlevel' => 'basic']);
qa_assert(empty($failinstcert), 'R06 teach-fail learner has no instructor certificate');

// Intermediate instructor-cert flow with expired basic instructor.
$midemail = 'qa031r06mid@example.test';
$midprov = enrolment_manager::provision_or_link_user($midemail, 'Flow', 'Mid', 'QA', 'QA');
$midid = (int)$midprov['userid'];
candidate_manager::ensure_candidate_id($midid, 2);
catalog_manager::set_instructor_qualification($midid, 'basic', true);
catalog_manager::save_instructor_cert_profile($midid, time() - 400 * 86400, null);
$DB->set_field('local_tm_cert_instrcert', 'expiresat', time() - 86400, ['userid' => $midid]);
$mideval = prerequisite_helper::evaluate_instructor_cert_row($midemail, 'Flow', 'Mid', 'QA', 'intermediate');
qa_assert(!empty($mideval['eligible']), 'R06 expired basic instructor is eligible for intermediate instructor-cert');
// Need a valid intermediate instructor to teach the class.
$teacher = qa_user('qa0242inst');
catalog_manager::save_instructor_cert_profile((int)$teacher->id, time(), null);
$midsession = qa_create_session('intermediate', 'instructor', (int)$teacher->id, 10);
$midenrol = enrolment_manager::provision_and_add($midsession, $midemail, 'Flow', 'Mid', 'QA', 2, 'QA');
assessment_manager::save_practical_score((int)$midenrol['enrolid'], 95, 2);
instructor_cert_helper::save_teaching_result((int)$midenrol['enrolid'], instructor_cert_helper::TEACH_PASS);
$midlevels = catalog_manager::get_user_instructor_levels($midid);
qa_assert(in_array('intermediate', $midlevels, true), 'R06 intermediate instructor-cert grants intermediate qualification');
$midstatus = catalog_manager::get_instructor_unified_status($midid);
qa_assert(($midstatus['status'] ?? '') === catalog_manager::INSTR_STATUS_VALID && !empty($midstatus['expiresat']),
    'R06 intermediate pass recomputes unified expiry');
instructor_certificate_engine::ensure_for_user($midid);
qa_assert($DB->record_exists('local_tm_cert_icert', ['userid' => $midid, 'certlevel' => 'intermediate']),
    'R06 intermediate instructor certificate issued');

// Student-only cannot be added to the intermediate instructor class.
try {
    enrolment_manager::provision_and_add($midsession, (string)$student->email, 'Stu', 'Other', 'QA', 2, 'QA');
    qa_assert(false, 'R06 student-only account blocked from intermediate instructor-cert');
} catch (moodle_exception $e) {
    qa_assert(true, 'R06 student-only account blocked from intermediate instructor-cert');
}

echo "basic_session=$basicsession intermediate_session=$midsession pass_userid=$passid fail_userid=$failid mid_userid=$midid\n";
echo "\nPASS=$pass FAIL=$fail\n";
exit($fail > 0 ? 1 : 0);
