<?php
/**
 * Instructor: own sessions list and create-session entry (R04 / R08).
 *
 * Historical applications remain in the database but are not shown here.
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
$PAGE->requires->css(dashboard_helper::asset_url('/local/tm_certification/styles/my_courses.css'));

echo $OUTPUT->header();
echo dashboard_helper::open_shell($title, '', 'my_courses');
echo my_courses_view::render((int)$USER->id, $state);
echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
