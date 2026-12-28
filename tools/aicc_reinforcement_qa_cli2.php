<?php
/**
 * Local QA CLI part 2: video lifecycle, expiry restore, certificates, attempt counting.
 */

define('CLI_SCRIPT', true);
require('D:/aicc-moodle-qa/moodle/config.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/catalog_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/session_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/enrolment_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/assessment_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/instructor_cert_helper.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/instructor_video_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/instructor_certificate_engine.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/certificate_helper.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/r02_stats.php');
require_once($CFG->libdir . '/enrollib.php');

use local_tm_certification\assessment_manager;
use local_tm_certification\catalog_manager;
use local_tm_certification\certificate_helper;
use local_tm_certification\enrolment_manager;
use local_tm_certification\instructor_cert_helper;
use local_tm_certification\instructor_certificate_engine;
use local_tm_certification\instructor_video_manager;
use local_tm_certification\r02_stats;
use local_tm_certification\session_manager;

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

$admin = $DB->get_record('user', ['username' => 'qaadmin'], '*', MUST_EXIST);
\core\session\manager::set_user($admin);

$valid = $DB->get_record('user', ['username' => 'qa_inst_b'], '*', MUST_EXIST);
qa_assert(!instructor_video_manager::can_submit((int)$valid->id, 'basic'),
    'R06 valid basic instructor cannot submit renewal video');

$midstatus = catalog_manager::get_instructor_unified_status(121);
qa_assert(($midstatus['status'] ?? '') === catalog_manager::INSTR_STATUS_VALID,
    'R06 intermediate instructor is currently valid');
qa_assert(instructor_video_manager::can_submit(121, 'advanced'),
    'R06 valid intermediate instructor can submit advanced video');
qa_assert(!instructor_video_manager::can_submit(121, 'intermediate'),
    'R06 valid intermediate instructor cannot submit renewal video');

$venue = $DB->get_record('local_tm_cert_venues', ['certlevel' => 'advanced', 'name' => 'QA Adv Venue']);
if (!$venue) {
    $venueid = catalog_manager::save_venue([
        'venuecode' => 'QA-ADV',
        'name' => 'QA Adv Venue',
        'certlevel' => 'advanced',
        'passedat' => time(),
        'active' => 1,
        'website' => 'https://example.test/qa-adv',
    ]);
} else {
    $venueid = (int)$venue->id;
}

// Grant the intermediate teacher advanced so the advanced exam session can be assigned.
$teacher = $DB->get_record('user', ['username' => 'qa0242inst'], '*', MUST_EXIST);
catalog_manager::set_instructor_qualification((int)$teacher->id, 'advanced', true);
catalog_manager::save_instructor_cert_profile((int)$teacher->id, time() - 60, null);

$advsession = session_manager::create_session([
    'certlevel' => 'advanced',
    'sessionkind' => 'exam',
    'venueid' => $venueid,
    'starttime' => time() + 120,
    'endtime' => time() + 7200,
    'instructorid' => (int)$teacher->id,
    'status' => session_manager::STATUS_OPEN,
    'createdby' => 2,
]);
$courseid = (int)get_config('local_tm_certification', 'mapping_course_advanced');
$instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual'], '*', IGNORE_MULTIPLE);
if ($instance && !is_enrolled(context_course::instance($courseid), 121)) {
    enrol_get_plugin('manual')->enrol_user($instance, 121, 5);
}
$advenrol = enrolment_manager::add_to_session($advsession, 121, 2, enrolment_manager::ENROL_APPROVED, true);
assessment_manager::save_practical_score($advenrol, 95, 2);
$adveval = assessment_manager::evaluate_overall($advenrol);
qa_assert(!empty($adveval['overall']), 'R06 intermediate instructor passed advanced exam');
qa_assert(instructor_video_manager::meets_advanced_exam_condition(121),
    'R06 advanced exam condition is met');

$beforepending = instructor_video_manager::pending_count();
$videoid = instructor_video_manager::submit(121, 'advanced', 'https://youtu.be/qa031adv', null);
qa_assert(instructor_video_manager::pending_count() === $beforepending + 1,
    'R06 pending badge increases after advanced video submit');
instructor_video_manager::review($videoid, true, '', 2);
qa_assert(instructor_video_manager::pending_count() === $beforepending,
    'R06 pending badge decreases after review');
qa_assert(in_array('advanced', catalog_manager::get_user_instructor_levels(121), true),
    'R06 advanced video pass grants advanced instructor qualification');
instructor_certificate_engine::ensure_for_user(121);
qa_assert($DB->record_exists('local_tm_cert_icert', ['userid' => 121, 'certlevel' => 'advanced']),
    'R06 advanced instructor certificate issued');
$advstatus = catalog_manager::get_instructor_unified_status(121);
qa_assert(($advstatus['status'] ?? '') === catalog_manager::INSTR_STATUS_VALID
        && (string)($advstatus['level'] ?? '') === 'advanced',
    'R06 advanced grant updates unified qualification');

// Expire the new advanced instructor and restore via renewal video.
$DB->set_field('local_tm_cert_instrcert', 'expiresat', time() - 86400, ['userid' => 121]);
$expired = catalog_manager::get_instructor_unified_status(121);
qa_assert(($expired['status'] ?? '') === catalog_manager::INSTR_STATUS_EXPIRED,
    'R06 instructor can be placed in expired state');
qa_assert(instructor_video_manager::can_submit(121, 'advanced'),
    'R06 expired advanced instructor can submit renewal video');
$renewid = instructor_video_manager::submit(121, 'advanced', 'https://youtu.be/qa031renew', null);
instructor_video_manager::review($renewid, true, '', 2);
$restored = catalog_manager::get_instructor_unified_status(121);
qa_assert(($restored['status'] ?? '') === catalog_manager::INSTR_STATUS_VALID && (int)$restored['expiresat'] > time(),
    'R06 expired instructor renewal restores valid qualification');

// Admin manual extension.
$beforeexp = (int)$restored['expiresat'];
catalog_manager::save_instructor_cert_profile(121, time() - 86400, time());
$extended = catalog_manager::get_instructor_unified_status(121);
qa_assert((int)$extended['expiresat'] >= $beforeexp,
    'R06 admin manual extension keeps or updates expiry');
instructor_certificate_engine::ensure_for_user(121);
$pdf = instructor_certificate_engine::render_pdf(121, 'advanced', false);
qa_assert(strpos($pdf, '%PDF') === 0, 'R07 advanced instructor certificate PDF renders');
$pdfbasic = instructor_certificate_engine::render_pdf(119, 'basic', false);
qa_assert(strpos($pdfbasic, '%PDF') === 0, 'R07 basic instructor certificate PDF renders');
$pdfmid = instructor_certificate_engine::render_pdf(121, 'intermediate', false);
qa_assert(strpos($pdfmid, '%PDF') === 0, 'R07 intermediate instructor certificate PDF renders');

// Student Customcert actual PDF bytes.
$studentpdf = certificate_helper::generate_pdf_for_user(119, 'basic');
qa_assert(is_string($studentpdf) && strpos($studentpdf, '%PDF') === 0,
    'R06 student Customcert PDF generated for passed learner');
$failpdf = certificate_helper::generate_pdf_for_user(120, 'basic');
qa_assert(is_string($failpdf) && strpos($failpdf, '%PDF') === 0,
    'R06 student Customcert PDF generated for teach-fail learner');

// Instructor-cert attempt counting: mark practical on session 33 enrol 102 if still incomplete.
$before = r02_stats::summary(0, null, null, false);
assessment_manager::save_practical_score(102, 80, 2);
$after = r02_stats::summary(0, null, null, false);
echo 'attempts before=' . $before['attempts'] . ' after=' . $after['attempts'] . "\n";
qa_assert((int)$after['attempts'] >= (int)$before['attempts'],
    'R02 instructor-cert scoring does not drop attempt totals');

$outdir = 'D:/aicc-moodle-qa/reinforcement-evidence';
if (!is_dir($outdir)) {
    mkdir($outdir, 0777, true);
}
file_put_contents($outdir . '/student-115023.pdf', $studentpdf);
file_put_contents($outdir . '/instructor-basic-119.pdf', $pdfbasic);
file_put_contents($outdir . '/instructor-intermediate-121.pdf', $pdfmid);
file_put_contents($outdir . '/instructor-advanced-121.pdf', $pdf);

echo "adv_session=$advsession\n";
echo "\nPASS=$pass FAIL=$fail\n";
exit($fail > 0 ? 1 : 0);
