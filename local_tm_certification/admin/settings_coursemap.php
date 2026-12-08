<?php
/**
 * AICC course mapping settings (U25).
 * Same keys as admin_settingpage local_tm_certification_coursemap.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../lib.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');
require_once(__DIR__ . '/../classes/session_manager.php');
require_once(__DIR__ . '/../classes/course_access_helper.php');
require_once(__DIR__ . '/../classes/settings_center_helper.php');

use local_tm_certification\course_access_helper;
use local_tm_certification\dashboard_helper;
use local_tm_certification\session_manager;
use local_tm_certification\settings_center_helper;

$context = settings_center_helper::require_siteconfig();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/settings_coursemap.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('setting_coursemap_heading', 'local_tm_certification'));
$PAGE->set_heading(get_string('setting_coursemap_heading', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();
$PAGE->requires->css(new moodle_url('/local/tm_certification/styles/settings_pages.css'));

$levels = session_manager::level_options();
$courseopts = settings_center_helper::course_options();
$instrkey = course_access_helper::CFG_MAPPING_INSTRUCTOR;

if (optional_param('action', '', PARAM_ALPHA) === 'save' && confirm_sesskey()) {
    foreach ($levels as $level => $label) {
        $key = 'mapping_course_' . $level;
        settings_center_helper::save_int($key, optional_param($key, 0, PARAM_INT));
    }
    settings_center_helper::save_int($instrkey, optional_param($instrkey, 0, PARAM_INT));
    redirect($PAGE->url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('setting_coursemap_heading', 'local_tm_certification'),
    '',
    'coursemap'
);

echo html_writer::start_div('aicc-panel');
echo settings_center_helper::render_shared_storage_banner(
    settings_center_helper::native_url(settings_center_helper::NATIVE_COURSEMAP)
);
echo html_writer::tag('p', get_string('setting_coursemap_desc', 'local_tm_certification'), ['class' => 'aicc-panel__intro']);

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'save']);

foreach ($levels as $level => $label) {
    $key = 'mapping_course_' . $level;
    $current = settings_center_helper::cfg_int($key, 0);
    $attrs = ['name' => $key, 'id' => 'id_' . $key, 'class' => 'aicc-select'];
    $options = '';
    foreach ($courseopts as $cid => $cname) {
        $sel = ((int)$cid === $current) ? ' selected="selected"' : '';
        $options .= '<option value="' . (int)$cid . '"' . $sel . '>' . s($cname) . '</option>';
    }
    echo html_writer::div(
        html_writer::tag('label', get_string('setting_coursemap_one', 'local_tm_certification', $label), ['for' => 'id_' . $key])
        . html_writer::tag('select', $options, $attrs),
        'aicc-field'
    );
}

$instrcurrent = settings_center_helper::cfg_int($instrkey, 0);
$options = '';
foreach ($courseopts as $cid => $cname) {
    $sel = ((int)$cid === $instrcurrent) ? ' selected="selected"' : '';
    $options .= '<option value="' . (int)$cid . '"' . $sel . '>' . s($cname) . '</option>';
}
echo html_writer::div(
    html_writer::tag('label', get_string('setting_coursemap_instructor', 'local_tm_certification'), ['for' => 'id_' . $instrkey])
    . html_writer::tag('select', $options, ['name' => $instrkey, 'id' => 'id_' . $instrkey, 'class' => 'aicc-select'])
    . html_writer::tag('div', get_string('setting_coursemap_instructor_desc', 'local_tm_certification'), ['class' => 'aicc-field-hint']),
    'aicc-field'
);

echo html_writer::tag('h3', get_string('setting_coursemap_access_heading', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
echo html_writer::tag('p', get_string('setting_coursemap_access_desc', 'local_tm_certification'), ['class' => 'aicc-panel__intro']);

echo html_writer::start_div('aicc-page-actions');
echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'class' => 'aicc-btn aicc-btn--primary',
    'value' => get_string('savechanges'),
]);
echo html_writer::link(
    new moodle_url('/local/tm_certification/admin/settings_center.php'),
    get_string('nav_settings_center', 'local_tm_certification'),
    ['class' => 'aicc-btn aicc-btn--ghost']
);
echo html_writer::end_div();
echo html_writer::end_tag('form');
echo html_writer::end_div();

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
