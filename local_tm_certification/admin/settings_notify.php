<?php
/**
 * AICC notification settings (U27).
 * Same keys as admin_settingpage local_tm_certification_notify.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../lib.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');
require_once(__DIR__ . '/../classes/notification_helper.php');
require_once(__DIR__ . '/../classes/settings_center_helper.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\notification_helper;
use local_tm_certification\settings_center_helper;

$context = settings_center_helper::require_siteconfig();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/settings_notify.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('setting_notify_heading', 'local_tm_certification'));
$PAGE->set_heading(get_string('setting_notify_heading', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();
$PAGE->requires->css(new moodle_url('/local/tm_certification/styles/settings_pages.css'));

$keys = [
    notification_helper::CFG_ENABLED => ['setting_notify_enabled', 'setting_notify_enabled_desc', true],
    notification_helper::CFG_APP_REVIEW => ['setting_notify_app_review', 'setting_notify_app_review_desc', true],
    notification_helper::CFG_NEW_ACCOUNT => ['setting_notify_new_account', 'setting_notify_new_account_desc', true],
    notification_helper::CFG_ENROL_EXISTING => ['setting_notify_enrol_existing', 'setting_notify_enrol_existing_desc', false],
];

if (optional_param('action', '', PARAM_ALPHA) === 'save' && confirm_sesskey()) {
    foreach ($keys as $name => $meta) {
        settings_center_helper::save_bool($name, (bool)optional_param($name, 0, PARAM_INT));
    }
    redirect($PAGE->url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('setting_notify_heading', 'local_tm_certification'),
    '',
    'notify'
);

echo html_writer::start_div('aicc-panel');
echo settings_center_helper::render_shared_storage_banner(
    settings_center_helper::native_url(settings_center_helper::NATIVE_NOTIFY)
);
echo html_writer::tag('p', get_string('setting_notify_desc', 'local_tm_certification'), ['class' => 'aicc-panel__intro']);

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'save']);

foreach ($keys as $name => $meta) {
    $checked = settings_center_helper::cfg_bool($name, $meta[2]);
    echo html_writer::div(
        html_writer::checkbox($name, 1, $checked, ' ' . get_string($meta[0], 'local_tm_certification'))
        . html_writer::tag('div', get_string($meta[1], 'local_tm_certification'), ['class' => 'aicc-field-hint']),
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
