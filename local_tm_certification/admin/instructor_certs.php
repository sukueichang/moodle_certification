<?php
/**
 * Admin instructor certificate templates.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');
require_once(__DIR__ . '/../classes/session_manager.php');
require_once(__DIR__ . '/../classes/instructor_certificate_engine.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\instructor_certificate_engine;
use local_tm_certification\permissions_manager;
use local_tm_certification\session_manager;

require_login();
if (!permissions_manager::user_can_manage()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$level = optional_param('level', 'basic', PARAM_ALPHANUMEXT);
if (!array_key_exists($level, session_manager::level_options())) {
    $level = 'basic';
}

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/instructor_certs.php', ['level' => $level]));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('nav_instructor_certs', 'local_tm_certification'));
$PAGE->set_heading(get_string('nav_instructor_certs', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();

if (optional_param('savebg', 0, PARAM_INT) && confirm_sesskey()) {
    instructor_certificate_engine::save_template(
        $level,
        instructor_certificate_engine::template_fields($level),
        $_FILES['bgfile'] ?? null,
        (int)$USER->id
    );
    redirect($PAGE->url, get_string('instructor_cert_template_saved', 'local_tm_certification'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

$levels = session_manager::level_options();
$ready = instructor_certificate_engine::template_ready($level);
$bgurl = instructor_certificate_engine::background_url($level);
$editor = new moodle_url('/local/tm_certification/admin/instructor_cert_editor.php', ['level' => $level]);
$pdf = new moodle_url('/local/tm_certification/instructor_cert.php', ['level' => $level, 'preview' => 1]);

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('nav_instructor_certs', 'local_tm_certification'),
    get_string('instructor_cert_admin_intro', 'local_tm_certification'),
    'instructor_certs'
);

echo html_writer::start_div('aicc-panel');
foreach ($levels as $lv => $label) {
    $url = new moodle_url('/local/tm_certification/admin/instructor_certs.php', ['level' => $lv]);
    $class = 'aicc-btn aicc-btn--sm ' . ($lv === $level ? 'aicc-btn--primary' : 'aicc-btn--ghost');
    echo html_writer::link($url, $label, ['class' => $class]) . ' ';
}
echo html_writer::div(
    $ready
        ? get_string('instructor_cert_template_ready', 'local_tm_certification')
        : get_string('instructor_cert_template_pending', 'local_tm_certification'),
    'aicc-panel__intro'
);

echo html_writer::tag('h3', get_string('instructor_cert_bg', 'local_tm_certification'));
echo html_writer::div(get_string('instructor_cert_bg_hint', 'local_tm_certification'), 'text-muted');
if ($bgurl) {
    echo html_writer::div(
        html_writer::empty_tag('img', [
            'src' => $bgurl->out(false),
            'alt' => get_string('instructor_cert_bg', 'local_tm_certification'),
            'class' => 'aicc-icert-bg-thumb',
        ]),
        'aicc-icert-bg-preview'
    );
}

echo html_writer::start_tag('form', [
    'method' => 'post',
    'enctype' => 'multipart/form-data',
    'action' => $PAGE->url->out(false),
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'savebg', 'value' => 1]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'level', 'value' => $level]);
echo html_writer::tag('label', get_string('instructor_cert_bg_file', 'local_tm_certification'), ['for' => 'id_bgfile']);
echo html_writer::empty_tag('input', [
    'type' => 'file',
    'name' => 'bgfile',
    'id' => 'id_bgfile',
    'accept' => 'image/png,image/jpeg',
    'class' => 'form-control mb-3',
]);
echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'class' => 'aicc-btn aicc-btn--primary',
    'value' => get_string('savechanges'),
]);
echo html_writer::end_tag('form');

echo html_writer::div(get_string('instructor_cert_editor_launch_hint', 'local_tm_certification'), 'text-muted mt-3');
echo html_writer::start_div('aicc-page-actions');
echo html_writer::link($editor, get_string('instructor_cert_preview', 'local_tm_certification'), [
    'class' => 'aicc-btn aicc-btn--primary',
    'target' => '_blank',
]);
echo ' ';
echo html_writer::link($pdf, get_string('instructor_cert_view_pdf', 'local_tm_certification'), [
    'class' => 'aicc-btn aicc-btn--ghost',
    'target' => '_blank',
]);
echo html_writer::end_div();
echo html_writer::end_div();

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
