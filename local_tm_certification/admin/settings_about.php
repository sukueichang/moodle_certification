<?php
/**
 * AICC plugin about / version (U28). Read-only; same info as native about section.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../lib.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');
require_once(__DIR__ . '/../classes/settings_center_helper.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\settings_center_helper;

$context = settings_center_helper::require_siteconfig();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/settings_about.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('nav_plugin_about', 'local_tm_certification'));
$PAGE->set_heading(get_string('nav_plugin_about', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();
$PAGE->requires->css(new moodle_url('/local/tm_certification/styles/settings_pages.css'));

$ver = settings_center_helper::plugin_version_info();

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('nav_plugin_about', 'local_tm_certification'),
    '',
    'about'
);

echo html_writer::start_div('aicc-panel');
echo settings_center_helper::render_shared_storage_banner(
    settings_center_helper::native_url(settings_center_helper::NATIVE_ABOUT)
);
echo html_writer::tag('h3', get_string('setting_plugin_version', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
echo html_writer::tag('p', get_string('setting_plugin_version_desc', 'local_tm_certification', $ver['label']), ['class' => 'aicc-panel__intro']);

$table = new html_table();
$table->head = [
    get_string('settings_about_field', 'local_tm_certification'),
    get_string('settings_about_value', 'local_tm_certification'),
];
$table->data = [
    [get_string('settings_about_release', 'local_tm_certification'), s($ver['release'])],
    [get_string('settings_about_version', 'local_tm_certification'), s((string)$ver['version'])],
    [get_string('settings_about_component', 'local_tm_certification'), 'local_tm_certification'],
    [get_string('settings_about_requires', 'local_tm_certification'), 'Moodle 3.9+ (verified 3.10.4)'],
];
echo dashboard_helper::render_data_table($table);

echo html_writer::start_div('aicc-page-actions');
echo html_writer::link(
    new moodle_url('/local/tm_certification/admin/settings_center.php'),
    get_string('nav_settings_center', 'local_tm_certification'),
    ['class' => 'aicc-btn aicc-btn--primary']
);
echo html_writer::link(
    new moodle_url('/local/tm_certification/admin/appearance.php'),
    get_string('nav_appearance', 'local_tm_certification'),
    ['class' => 'aicc-btn aicc-btn--ghost']
);
echo html_writer::end_div();
echo html_writer::end_div();

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
