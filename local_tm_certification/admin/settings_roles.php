<?php
/**
 * AICC logical identity ↔ Moodle role settings (U26).
 * Same keys as admin_settingpage local_tm_certification_roles.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../lib.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/national_id_backfill.php');
require_once(__DIR__ . '/../classes/settings_center_helper.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\national_id_backfill;
use local_tm_certification\permissions_manager;
use local_tm_certification\settings_center_helper;

$context = settings_center_helper::require_siteconfig();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/settings_roles.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('setting_roles_heading', 'local_tm_certification'));
$PAGE->set_heading(get_string('setting_roles_heading', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();
$PAGE->requires->css(new moodle_url('/local/tm_certification/styles/settings_pages.css'));

$roleoptions = permissions_manager::role_options();
$multikeys = [
    permissions_manager::CFG_ROLES_MANAGE => ['setting_roles_manage', 'setting_roles_manage_desc'],
    permissions_manager::CFG_ROLES_APPROVE => ['setting_roles_approve', 'setting_roles_approve_desc'],
    permissions_manager::CFG_ROLES_INSTRUCT => ['setting_roles_instruct', 'setting_roles_instruct_desc'],
    permissions_manager::CFG_ROLES_EXAMINEE => ['setting_roles_examinee', 'setting_roles_examinee_desc'],
    national_id_backfill::CFG_GAP_ROLES => ['setting_nationalid_gap_roles', 'setting_nationalid_gap_roles_desc'],
    permissions_manager::CFG_ROLES_VIEW_DASHBOARD => ['setting_roles_view_dashboard', 'setting_roles_view_dashboard_desc'],
];

if (optional_param('action', '', PARAM_ALPHA) === 'save' && confirm_sesskey()) {
    foreach (array_keys($multikeys) as $name) {
        $raw = optional_param_array($name, [], PARAM_INT);
        settings_center_helper::save_roleids($name, $raw);
    }
    settings_center_helper::save_int('auto_role_examinee', optional_param('auto_role_examinee', 0, PARAM_INT));
    redirect($PAGE->url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('setting_roles_heading', 'local_tm_certification'),
    '',
    'roles'
);

echo html_writer::start_div('aicc-panel');
echo settings_center_helper::render_shared_storage_banner(
    settings_center_helper::native_url(settings_center_helper::NATIVE_ROLES)
);
echo dashboard_helper::render_alert(get_string('setting_roles_intro', 'local_tm_certification'), 'warn');

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'save']);

foreach ($multikeys as $name => $strings) {
    $selected = permissions_manager::get_configured_roleids($name);
    echo html_writer::tag('h3', get_string($strings[0], 'local_tm_certification'), ['class' => 'aicc-panel__title']);
    echo html_writer::tag('p', get_string($strings[1], 'local_tm_certification'), ['class' => 'aicc-panel__intro']);
    echo html_writer::start_div('aicc-role-grid');
    foreach ($roleoptions as $rid => $rname) {
        echo html_writer::div(
            html_writer::checkbox($name . '[]', (int)$rid, in_array((int)$rid, $selected, true), ' ' . $rname),
            'aicc-field'
        );
    }
    echo html_writer::end_div();
}

$autorole = settings_center_helper::cfg_int('auto_role_examinee', 0);
$autoroleopts = [0 => get_string('setting_auto_role_examinee_none', 'local_tm_certification')] + $roleoptions;
$options = '';
foreach ($autoroleopts as $rid => $rname) {
    $sel = ((int)$rid === $autorole) ? ' selected="selected"' : '';
    $options .= '<option value="' . (int)$rid . '"' . $sel . '>' . s($rname) . '</option>';
}
echo html_writer::tag('h3', get_string('setting_auto_role_examinee', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
echo html_writer::tag('p', get_string('setting_auto_role_examinee_desc', 'local_tm_certification'), ['class' => 'aicc-panel__intro']);
echo html_writer::div(
    html_writer::tag('select', $options, ['name' => 'auto_role_examinee', 'id' => 'id_auto_role_examinee', 'class' => 'aicc-select']),
    'aicc-field'
);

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
