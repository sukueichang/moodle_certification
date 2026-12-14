<?php
/**
 * Instructor: my sessions and create-session entry (R04).
 *
 * Historical applications remain listed read-only under the create tab.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/permissions_manager.php');
require_once(__DIR__ . '/classes/dashboard_helper.php');
require_once(__DIR__ . '/classes/my_courses_view.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\my_courses_view;
use local_tm_certification\permissions_manager;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);

if (!permissions_manager::user_can_instruct() && !permissions_manager::user_can_manage()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$state = my_courses_view::state_from_request();

$PAGE->set_url(my_courses_view::page_url($state));
$PAGE->set_pagelayout('standard');
$title = get_string('nav_my_courses', 'local_tm_certification');
$PAGE->set_title($title);
$PAGE->set_heading($title);
dashboard_helper::prepare_shell_page();
$PAGE->requires->css(new moodle_url('/local/tm_certification/styles/my_courses.css'));

$createhtml = '';
if ($state['tab'] === my_courses_view::TAB_APPLY) {
    $createurl = new moodle_url('/local/tm_certification/admin/edit_session.php');
    $createhtml = html_writer::start_div('aicc-panel aicc-my-courses__form');
    $createhtml .= html_writer::tag('p', get_string('my_courses_create_intro', 'local_tm_certification'), [
        'class' => 'aicc-panel__intro',
    ]);
    $createhtml .= html_writer::div(
        html_writer::link(
            $createurl,
            get_string('dash_action_create_session', 'local_tm_certification'),
            ['class' => 'aicc-btn aicc-btn--primary']
        ),
        'aicc-page-actions'
    );
    $createhtml .= html_writer::end_div();
}

echo $OUTPUT->header();
echo dashboard_helper::open_shell($title, '', 'my_courses');
echo my_courses_view::render((int)$USER->id, $state, $createhtml);
echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
