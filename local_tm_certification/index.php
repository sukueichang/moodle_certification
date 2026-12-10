<?php
/**
 * Certification dashboard entry URL (compat).
 *
 * Full dashboard UI is rendered on Moodle site home / My home via
 * dashboard_helper::render_home_panel(). This script keeps historical links
 * working by redirecting to the site home (no render loop: home does not
 * link back here).
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/permissions_manager.php');
require_once(__DIR__ . '/classes/dashboard_helper.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\permissions_manager;

require_login();
permissions_manager::require_view_access();

$landing = dashboard_helper::dashboard_landing_url();

if (!permissions_manager::is_dashboard_globally_enabled() && !permissions_manager::user_can_manage()) {
    redirect($landing, get_string('error_dashboard_disabled', 'local_tm_certification'),
        null, \core\output\notification::NOTIFY_WARNING);
}

$view = permissions_manager::resolve_dashboard_view();
if ($view === 'none') {
    redirect($landing, get_string('error_dashboard_view_none', 'local_tm_certification'),
        null, \core\output\notification::NOTIFY_WARNING);
}

redirect($landing);
