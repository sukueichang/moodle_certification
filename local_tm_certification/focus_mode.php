<?php
/**
 * Toggle Admin AICC focus mode. Requires login, manager identity, and sesskey.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/permissions_manager.php');
require_once(__DIR__ . '/classes/focus_mode.php');
require_once(__DIR__ . '/classes/dashboard_helper.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\focus_mode;
use local_tm_certification\permissions_manager;

require_login();
require_sesskey();

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/focus_mode.php'));

if (!focus_mode::can_toggle()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$enable = optional_param('enable', 0, PARAM_INT) ? true : false;
focus_mode::set_enabled($enable);

$return = optional_param('return', '', PARAM_LOCALURL);
if ($return === '') {
    redirect(dashboard_helper::dashboard_landing_url());
}
redirect(new moodle_url($return));
