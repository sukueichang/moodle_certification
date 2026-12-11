<?php
/**
 * Instructor: my sessions and course-opening applications.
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

if (!defined('LOCAL_TM_CERT_APPLY_EMBED')) {
    define('LOCAL_TM_CERT_APPLY_EMBED', true);
}
require_once(__DIR__ . '/apply.php');

$applyhtml = '';
if ($state['tab'] === my_courses_view::TAB_APPLY) {
    $rendered = local_tm_certification_apply_render(
        my_courses_view::page_url($state, my_courses_view::TAB_APPLY),
        my_courses_view::page_url($state, my_courses_view::TAB_SESSIONS),
        my_courses_view::page_url($state, my_courses_view::TAB_APPLY),
        true
    );
    $applyhtml = $rendered['html'];
}

echo $OUTPUT->header();
echo dashboard_helper::open_shell($title, '', 'my_courses');
echo my_courses_view::render((int)$USER->id, $state, $applyhtml);
echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
