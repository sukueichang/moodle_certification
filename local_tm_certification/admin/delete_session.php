<?php
/**
 * Instructor session delete: eligibility → confirm → captcha → delete.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/session_manager.php');
require_once(__DIR__ . '/../classes/session_delete_service.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');
require_once(__DIR__ . '/../classes/catalog_manager.php');

use local_tm_certification\catalog_manager;
use local_tm_certification\dashboard_helper;
use local_tm_certification\permissions_manager;
use local_tm_certification\session_delete_service;
use local_tm_certification\session_manager;

require_login();

$id = required_param('id', PARAM_INT);
$step = optional_param('step', 'check', PARAM_ALPHA);
$captchatoken = optional_param('captchatoken', '', PARAM_ALPHANUMEXT);
$captchainput = optional_param('captchainput', '', PARAM_RAW_TRIMMED);

$session = session_manager::get_session($id);
$mycourses = new moodle_url('/local/tm_certification/my_courses.php');

$caninstruct = permissions_manager::user_can_instruct()
    && session_delete_service::instructor_owns_session($session, (int)$USER->id);
if (!$caninstruct) {
    // Log denied cross-instructor attempt when posted.
    if ($step === 'delete' && confirm_sesskey()) {
        session_delete_service::write_log(
            (int)$USER->id,
            $session,
            $id,
            session_manager::count_enrols($id),
            session_delete_service::OUTCOME_DENIED,
            'not_owner',
            false,
            []
        );
    }
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/delete_session.php', ['id' => $id]));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('session_delete', 'local_tm_certification'));
$PAGE->set_heading(format_string($session->name));
dashboard_helper::prepare_shell_page();

$levels = session_manager::level_options();
$levellabel = $levels[(string)$session->certlevel] ?? (string)$session->certlevel;
$when = userdate((int)$session->starttime, get_string('strftimedatetimeshort', 'langconfig'));
$venue = '';
if (!empty($session->venueid)) {
    $v = catalog_manager::get_venue((int)$session->venueid);
    if ($v) {
        $venue = trim((string)($v->venuecode ?? '') . ' ' . (string)($v->name ?? ''));
    }
}
if ($venue === '' && !empty($session->venue)) {
    $venue = (string)$session->venue;
}
$enrolcount = session_manager::count_enrols($id);

// Captcha image endpoint (same page, AJAX-safe enough via sesskey optional).
if (optional_param('captchaimage', 0, PARAM_INT)) {
    $token = required_param('token', PARAM_ALPHANUMEXT);
    $bin = session_delete_service::render_captcha_png($token);
    if ($bin === null) {
        header('HTTP/1.1 404 Not Found');
        exit;
    }
    header('Content-Type: image/png');
    header('Cache-Control: no-store');
    echo $bin;
    exit;
}

$blocks = session_delete_service::get_block_codes($id);

// POST: confirm → captcha step.
if ($step === 'confirm' && confirm_sesskey() && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($blocks)) {
        $step = 'blocked';
    } else {
        $issued = session_delete_service::issue_captcha((int)$USER->id, $id);
        $step = 'captcha';
        $captchatoken = $issued['token'];
    }
}

// POST: captcha + delete.
if ($step === 'delete' && confirm_sesskey() && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $captchaok = session_delete_service::verify_captcha(
        $captchatoken,
        $captchainput,
        (int)$USER->id,
        $id
    );
    if (!$captchaok) {
        session_delete_service::write_log(
            (int)$USER->id,
            $session,
            $id,
            $enrolcount,
            session_delete_service::OUTCOME_DENIED,
            'captcha_failed',
            false,
            []
        );
        redirect(
            new moodle_url('/local/tm_certification/admin/delete_session.php', ['id' => $id]),
            get_string('session_delete_captcha_failed', 'local_tm_certification'),
            null,
            \core\output\notification::NOTIFY_ERROR
        );
    }
    $result = session_delete_service::delete_as_instructor($id, (int)$USER->id, true);
    if ($result['ok']) {
        redirect($mycourses, $result['message'], null, \core\output\notification::NOTIFY_SUCCESS);
    }
    redirect(
        new moodle_url('/local/tm_certification/admin/delete_session.php', ['id' => $id]),
        $result['message'],
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

if (!empty($blocks) && $step !== 'captcha') {
    $step = 'blocked';
}

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('session_delete', 'local_tm_certification'),
    format_string($session->name),
    'sessions'
);

echo html_writer::start_div('aicc-confirm aicc-session-delete');
echo html_writer::tag('h2', get_string('session_delete', 'local_tm_certification'), [
    'class' => 'aicc-confirm__title',
]);

echo html_writer::start_div('aicc-meta-grid aicc-session-delete__meta');
$meta = [
    [get_string('enrol_meta_sessionid', 'local_tm_certification'), (string)$id],
    [get_string('session_name', 'local_tm_certification'), format_string($session->name)],
    [get_string('session_level', 'local_tm_certification'), $levellabel],
    [get_string('result_meta_when', 'local_tm_certification'), $when],
    [get_string('result_meta_venue', 'local_tm_certification'), $venue !== '' ? $venue : '—'],
    [get_string('session_enrol_count', 'local_tm_certification'),
        get_string('dash_session_people', 'local_tm_certification', $enrolcount)],
];
foreach ($meta as $pair) {
    echo html_writer::start_div('aicc-meta-item');
    echo html_writer::div(s($pair[0]), 'aicc-meta-item__label');
    echo html_writer::div(s($pair[1]), 'aicc-meta-item__value');
    echo html_writer::end_div();
}
echo html_writer::end_div();

if ($step === 'blocked') {
    echo html_writer::tag('h3', get_string('session_delete_blocked_title', 'local_tm_certification'));
    echo html_writer::tag('p', session_delete_service::block_message($blocks));
    echo html_writer::div(
        html_writer::link($mycourses, get_string('cancel'), ['class' => 'aicc-btn aicc-btn--ghost']),
        'aicc-page-actions'
    );
} else if ($step === 'captcha') {
    $imgurl = new moodle_url('/local/tm_certification/admin/delete_session.php', [
        'id' => $id,
        'captchaimage' => 1,
        'token' => $captchatoken,
    ]);
    echo html_writer::tag('h3', get_string('session_delete_captcha_title', 'local_tm_certification'));
    echo html_writer::tag('p', get_string('session_delete_captcha_hint', 'local_tm_certification'));
    echo html_writer::empty_tag('img', [
        'src' => $imgurl->out(false),
        'alt' => get_string('aicc_login_captcha', 'local_tm_certification'),
        'class' => 'aicc-session-delete__captcha-img',
    ]);
    echo html_writer::start_tag('form', [
        'method' => 'post',
        'action' => (new moodle_url('/local/tm_certification/admin/delete_session.php'))->out(false),
        'class' => 'aicc-session-delete__form',
    ]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $id]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'step', 'value' => 'delete']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'captchatoken', 'value' => $captchatoken]);
    echo html_writer::tag('label', get_string('aicc_login_captcha', 'local_tm_certification'), [
        'for' => 'aicc-sessdel-captcha',
        'class' => 'aicc-session-delete__label',
    ]);
    echo html_writer::empty_tag('input', [
        'type' => 'text',
        'name' => 'captchainput',
        'id' => 'aicc-sessdel-captcha',
        'class' => 'aicc-input',
        'autocomplete' => 'off',
        'required' => 'required',
    ]);
    echo html_writer::start_div('aicc-page-actions');
    echo html_writer::link($mycourses, get_string('cancel'), ['class' => 'aicc-btn aicc-btn--ghost']);
    echo html_writer::empty_tag('input', [
        'type' => 'submit',
        'value' => get_string('session_delete_confirm_btn', 'local_tm_certification'),
        'class' => 'aicc-btn aicc-btn--danger',
    ]);
    echo html_writer::end_div();
    echo html_writer::end_tag('form');
} else {
    // Default confirm step.
    $impact = session_delete_service::impact_summary($id);
    echo html_writer::tag('h3', get_string('session_delete_confirm_title', 'local_tm_certification'));
    echo html_writer::tag('p', get_string('session_delete_confirm_lead', 'local_tm_certification'));
    echo html_writer::start_tag('ul', ['class' => 'aicc-session-delete__impact']);
    foreach ($impact['lines'] as $line) {
        echo html_writer::tag('li', $line);
    }
    echo html_writer::end_tag('ul');
    echo html_writer::start_tag('form', [
        'method' => 'post',
        'action' => (new moodle_url('/local/tm_certification/admin/delete_session.php'))->out(false),
    ]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $id]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'step', 'value' => 'confirm']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::start_div('aicc-page-actions');
    echo html_writer::link($mycourses, get_string('cancel'), ['class' => 'aicc-btn aicc-btn--ghost']);
    echo html_writer::empty_tag('input', [
        'type' => 'submit',
        'value' => get_string('session_delete_confirm_btn', 'local_tm_certification'),
        'class' => 'aicc-btn aicc-btn--danger',
    ]);
    echo html_writer::end_div();
    echo html_writer::end_tag('form');
}

echo html_writer::end_div();
echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
