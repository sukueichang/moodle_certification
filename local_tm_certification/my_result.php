<?php
/**
 * Examinee view: own scores for a rostered session (U05).
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/permissions_manager.php');
require_once(__DIR__ . '/classes/session_manager.php');
require_once(__DIR__ . '/classes/enrolment_manager.php');
require_once(__DIR__ . '/classes/assessment_manager.php');
require_once(__DIR__ . '/classes/dashboard_helper.php');
require_once(__DIR__ . '/classes/certificate_helper.php');

use local_tm_certification\assessment_manager;
use local_tm_certification\certificate_helper;
use local_tm_certification\dashboard_helper;
use local_tm_certification\enrolment_manager;
use local_tm_certification\permissions_manager;
use local_tm_certification\session_manager;

require_login();
permissions_manager::require_view_access();

$sessionid = required_param('sessionid', PARAM_INT);
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/my_result.php', ['sessionid' => $sessionid]));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('result_page_title', 'local_tm_certification'));
$PAGE->set_heading(get_string('result_page_title', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();

$session = session_manager::get_session($sessionid);
$enrol = $DB->get_record_select(
    'local_tm_cert_enrols',
    'sessionid = :sessionid AND userid = :userid AND status <> :cancelled',
    [
        'sessionid' => $sessionid,
        'userid' => (int)$USER->id,
        'cancelled' => enrolment_manager::ENROL_CANCELLED,
    ]
);
if (!$enrol) {
    throw new moodle_exception('error_result_not_enrolled', 'local_tm_certification');
}

if (!empty($session->venueid)) {
    $venuerow = $DB->get_record('local_tm_cert_venues', ['id' => (int)$session->venueid], 'name, venuecode');
    if ($venuerow) {
        $session->venuename = $venuerow->name;
        $session->venuecode = $venuerow->venuecode;
    }
}

$instructorname = '';
if (!empty($session->instructorid)) {
    $instructor = $DB->get_record('user', ['id' => (int)$session->instructorid, 'deleted' => 0]);
    if ($instructor) {
        $instructorname = fullname($instructor);
    }
}

$levels = session_manager::level_options();
$levellabel = $levels[$session->certlevel] ?? $session->certlevel;
$when = userdate((int)$session->starttime, get_string('strftimedatetimeshort', 'langconfig'));
$venue = '';
if (!empty($session->venuename) || !empty($session->venuecode)) {
    $venue = trim((string)($session->venuecode ?? '') . ' ' . (string)($session->venuename ?? ''));
} else if (!empty($session->venue)) {
    $venue = (string)$session->venue;
}
$statuslabel = session_manager::status_label($session);

$overall = assessment_manager::evaluate_overall((int)$enrol->id);
$components = $overall['components'] ?? [];

$scorerows = [];
foreach ($components as $comp) {
    if (!empty($comp['pending']) || $comp['passed'] === null) {
        $detaillabel = ($comp['type'] === assessment_manager::TYPE_QUIZ)
            ? get_string('written_no_score', 'local_tm_certification')
            : get_string('result_practical_pending', 'local_tm_certification');
        $mod = 'dim';
    } else if (!empty($comp['passed'])) {
        $scoretxt = $comp['score'] !== null ? format_float((float)$comp['score'], 2) : '';
        $detaillabel = $scoretxt !== ''
            ? get_string('written_pass_with_score', 'local_tm_certification', $scoretxt)
            : get_string('result_overall_pass', 'local_tm_certification');
        $mod = 'ok';
    } else {
        $scoretxt = $comp['score'] !== null ? format_float((float)$comp['score'], 2) : '';
        $detaillabel = $scoretxt !== ''
            ? get_string('written_fail_with_score', 'local_tm_certification', $scoretxt)
            : get_string('result_overall_fail', 'local_tm_certification');
        $mod = 'bad';
    }
    $scorerows[] = [$comp['label'], $detaillabel, $mod];
}

if ($overall['overall'] === null) {
    $overalllabel = get_string('result_overall_pending', 'local_tm_certification');
    $overallmod = 'dim';
} else if (!empty($overall['overall'])) {
    $overalllabel = get_string('result_overall_pass', 'local_tm_certification');
    $overallmod = 'ok';
} else {
    $overalllabel = get_string('result_overall_fail', 'local_tm_certification');
    $overallmod = 'bad';
}
$scorerows[] = [
    get_string('result_item_overall', 'local_tm_certification'),
    $overalllabel,
    $overallmod,
    true,
];

$passed = ($overall['overall'] === true);
$certdownloadurl = null;
if ($passed) {
    $certrow = certificate_helper::get_user_exam_certificate_for_level(
        (int)$USER->id,
        (string)$session->certlevel
    );
    if ($certrow && !empty($certrow->cmid)) {
        $certdownloadurl = certificate_helper::get_own_download_url((int)$certrow->cmid);
    }
}

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('result_page_title', 'local_tm_certification'),
    format_string($session->name),
    'home'
);

// Session summary.
echo html_writer::start_div('aicc-panel');
echo html_writer::div(get_string('result_section_session', 'local_tm_certification'), 'aicc-panel__intro');
echo html_writer::start_div('aicc-page-actions', ['style' => 'margin-bottom:10px']);
echo html_writer::tag('h2', format_string($session->name), ['class' => 'aicc-panel__title', 'style' => 'margin:0;flex:1']);
echo dashboard_helper::render_pill([
    'label' => $statuslabel,
    'mod' => session_manager::is_ended($session) ? 'dim' : 'ok',
]);
echo html_writer::end_div();

echo html_writer::start_div('aicc-meta-grid');
$metaitems = [
    [get_string('result_meta_level', 'local_tm_certification'), $levellabel],
    [get_string('result_meta_when', 'local_tm_certification'), $when],
];
if ($venue !== '') {
    $metaitems[] = [get_string('result_meta_venue', 'local_tm_certification'), $venue];
}
if ($instructorname !== '') {
    $metaitems[] = [get_string('result_meta_instructor', 'local_tm_certification'), $instructorname];
}
foreach ($metaitems as $pair) {
    echo html_writer::start_div('aicc-meta-item');
    echo html_writer::div(s($pair[0]), 'aicc-meta-item__label');
    echo html_writer::div(s($pair[1]), 'aicc-meta-item__value');
    echo html_writer::end_div();
}
echo html_writer::end_div();
echo html_writer::end_div();

// Scores.
echo html_writer::start_div('aicc-panel');
echo html_writer::tag('h2', get_string('result_section_scores', 'local_tm_certification'), [
    'class' => 'aicc-panel__title',
]);
if (empty($components)) {
    echo dashboard_helper::render_empty_state(get_string('result_overall_pending', 'local_tm_certification'));
}
echo html_writer::start_div('aicc-score-stack');
foreach ($scorerows as $row) {
    $item = $row[0];
    $detail = $row[1];
    $mod = $row[2];
    $emphasize = !empty($row[3]);
    $cls = 'aicc-score-row' . ($emphasize ? ' aicc-score-row--overall' : '');
    echo html_writer::start_div($cls);
    echo html_writer::div(s($item), 'aicc-score-row__label');
    echo html_writer::div(
        dashboard_helper::render_pill(['label' => $detail, 'mod' => $mod]),
        'aicc-score-row__value'
    );
    echo html_writer::end_div();
}
echo html_writer::end_div();
echo html_writer::end_div();

// Actions.
echo html_writer::start_div('aicc-page-actions');
if ($certdownloadurl) {
    echo html_writer::link(
        $certdownloadurl,
        get_string('result_download_cert', 'local_tm_certification'),
        ['class' => 'aicc-btn aicc-btn--primary']
    );
}
echo html_writer::link(
    new moodle_url('/local/tm_certification/index.php'),
    get_string('result_back', 'local_tm_certification'),
    ['class' => 'aicc-btn aicc-btn--ghost']
);
echo html_writer::link(
    new moodle_url('/local/tm_certification/my_certificates.php'),
    get_string('nav_my_certificates', 'local_tm_certification'),
    ['class' => 'aicc-btn aicc-btn--ghost']
);
echo html_writer::end_div();

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
