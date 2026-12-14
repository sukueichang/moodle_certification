<?php
/**
 * Create / edit a certification session.
 *
 * Administrators keep the previous screen. Instructors may create a session,
 * and may edit only a session assigned to themselves. Saving creates an
 * active session; it does not go through application review.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/session_manager.php');
require_once(__DIR__ . '/../classes/session_edit.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\permissions_manager;
use local_tm_certification\session_edit;
use local_tm_certification\session_manager;

require_login();

$id = optional_param('id', 0, PARAM_INT);
$context = context_system::instance();
$PAGE->set_context($context);

$session = null;
if ($id) {
    $session = session_manager::get_session($id);
}
if (!session_edit::user_can_open($session)) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$ismanager = permissions_manager::user_can_manage();
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/edit_session.php', $id ? ['id' => $id] : []));
$PAGE->set_pagelayout('standard');
$title = $id ? get_string('session_edit', 'local_tm_certification') : get_string('session_create', 'local_tm_certification');
$PAGE->set_title($title);
$PAGE->set_heading($title);
dashboard_helper::prepare_shell_page();

$cancelurl = $ismanager
    ? new moodle_url('/local/tm_certification/admin/sessions.php')
    : new moodle_url('/local/tm_certification/my_courses.php');
$formhtml = session_edit::render_inner(
    $session,
    $PAGE->url,
    $cancelurl,
    !$ismanager,
    !$ismanager
);

echo $OUTPUT->header();
echo dashboard_helper::open_shell($title, '', $ismanager ? 'sessions' : 'my_courses');
echo html_writer::start_div('aicc-panel');
echo $formhtml;
echo html_writer::end_div();
echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
