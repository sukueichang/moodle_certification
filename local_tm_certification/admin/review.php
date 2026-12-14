<?php
/**
 * Retired application review page.
 *
 * Historical applications are left unchanged. This URL no longer approves,
 * rejects, or deletes them.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\permissions_manager;

require_login();
if (!permissions_manager::user_can_approve() && !permissions_manager::user_can_manage()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/review.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('app_review_title', 'local_tm_certification'));
$PAGE->set_heading(get_string('app_review_title', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('app_review_title', 'local_tm_certification'),
    '',
    'sessions'
);
echo html_writer::start_div('aicc-panel');
echo dashboard_helper::render_alert(get_string('app_review_retired', 'local_tm_certification'), 'warn');
echo html_writer::div(
    html_writer::link(
        new moodle_url('/local/tm_certification/admin/edit_session.php'),
        get_string('session_create', 'local_tm_certification'),
        array('class' => 'aicc-btn aicc-btn--primary')
    )
    . html_writer::link(
        new moodle_url('/local/tm_certification/admin/sessions.php'),
        get_string('nav_sessions', 'local_tm_certification'),
        array('class' => 'aicc-btn aicc-btn--ghost')
    ),
    'aicc-page-actions'
);
echo html_writer::end_div();
echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
