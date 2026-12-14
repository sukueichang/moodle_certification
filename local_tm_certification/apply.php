<?php
/**
 * Retired course-application page.
 *
 * Instructors create sessions directly. Historical applications stay in the
 * database and are not submitted, approved, or deleted from this URL.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/permissions_manager.php');
require_once(__DIR__ . '/classes/dashboard_helper.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\permissions_manager;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);
if (!permissions_manager::user_can_instruct() && !permissions_manager::user_can_manage()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$PAGE->set_url(new moodle_url('/local/tm_certification/apply.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('app_apply_title', 'local_tm_certification'));
$PAGE->set_heading(get_string('app_apply_title', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();

$ismanager = permissions_manager::user_can_manage();
$createurl = new moodle_url('/local/tm_certification/admin/edit_session.php');

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('app_apply_title', 'local_tm_certification'),
    '',
    $ismanager ? 'sessions' : 'my_courses'
);
echo html_writer::start_div('aicc-panel');
echo dashboard_helper::render_alert(get_string('app_apply_retired', 'local_tm_certification'), 'warn');
echo html_writer::div(
    html_writer::link(
        $createurl,
        get_string('session_create', 'local_tm_certification'),
        array('class' => 'aicc-btn aicc-btn--primary')
    ),
    'aicc-page-actions'
);
echo html_writer::end_div();
echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
