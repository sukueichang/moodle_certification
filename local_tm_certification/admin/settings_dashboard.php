<?php
/**
 * AICC Dashboard visibility settings (U24).
 * Same keys as admin_settingpage local_tm_certification_dashboard.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../lib.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/settings_center_helper.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\permissions_manager;
use local_tm_certification\settings_center_helper;

$context = settings_center_helper::require_siteconfig();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/settings_dashboard.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('setting_dashboard_heading', 'local_tm_certification'));
$PAGE->set_heading(get_string('setting_dashboard_heading', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();
$PAGE->requires->css(new moodle_url('/local/tm_certification/styles/settings_pages.css'));

$keys = [
    permissions_manager::CFG_DASHBOARD_ENABLED => true,
    permissions_manager::CFG_DASHBOARD_SHOW_MANAGE => true,
    permissions_manager::CFG_DASHBOARD_SHOW_INSTRUCT => true,
    permissions_manager::CFG_DASHBOARD_SHOW_EXAMINEE => true,
];

if (optional_param('action', '', PARAM_ALPHA) === 'save' && confirm_sesskey()) {
    foreach ($keys as $name => $default) {
        settings_center_helper::save_bool($name, (bool)optional_param($name, 0, PARAM_INT));
    }
    redirect($PAGE->url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$values = [];
foreach ($keys as $name => $default) {
    $values[$name] = settings_center_helper::cfg_bool($name, $default);
}

$labels = [
    permissions_manager::CFG_DASHBOARD_ENABLED => 'setting_dashboard_enabled',
    permissions_manager::CFG_DASHBOARD_SHOW_MANAGE => 'setting_dashboard_show_manage',
    permissions_manager::CFG_DASHBOARD_SHOW_INSTRUCT => 'setting_dashboard_show_instruct',
    permissions_manager::CFG_DASHBOARD_SHOW_EXAMINEE => 'setting_dashboard_show_examinee',
];
$descs = [
    permissions_manager::CFG_DASHBOARD_ENABLED => 'setting_dashboard_enabled_desc',
    permissions_manager::CFG_DASHBOARD_SHOW_MANAGE => 'setting_dashboard_show_manage_desc',
    permissions_manager::CFG_DASHBOARD_SHOW_INSTRUCT => 'setting_dashboard_show_instruct_desc',
    permissions_manager::CFG_DASHBOARD_SHOW_EXAMINEE => 'setting_dashboard_show_examinee_desc',
];

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('setting_dashboard_heading', 'local_tm_certification'),
    '',
    'dashboard'
);

echo html_writer::start_div('aicc-panel');
echo settings_center_helper::render_shared_storage_banner(
    settings_center_helper::native_url(settings_center_helper::NATIVE_DASHBOARD)
);
echo html_writer::tag('p', get_string('setting_dashboard_where', 'local_tm_certification'), ['class' => 'aicc-panel__intro']);

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'save']);

foreach ($labels as $name => $labelkey) {
    echo html_writer::div(
        html_writer::checkbox($name, 1, $values[$name], ' ' . get_string($labelkey, 'local_tm_certification'))
        . html_writer::tag('div', get_string($descs[$name], 'local_tm_certification'), ['class' => 'aicc-field-hint']),
        'aicc-field'
    );
}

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
