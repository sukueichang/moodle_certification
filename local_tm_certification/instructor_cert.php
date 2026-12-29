<?php
/**
 * View or download an instructor certificate PDF.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/permissions_manager.php');
require_once(__DIR__ . '/classes/instructor_certificate_engine.php');
require_once(__DIR__ . '/classes/session_manager.php');

use local_tm_certification\instructor_certificate_engine;
use local_tm_certification\permissions_manager;
use local_tm_certification\session_manager;

require_login();
permissions_manager::require_view_access();

$level = required_param('level', PARAM_ALPHANUMEXT);
$preview = optional_param('preview', 0, PARAM_INT);
$download = optional_param('download', 0, PARAM_INT);
$asset = optional_param('asset', '', PARAM_ALPHA);
$userid = optional_param('userid', (int)$USER->id, PARAM_INT);

if (!array_key_exists($level, session_manager::level_options())) {
    throw new moodle_exception('error_session_level_invalid', 'local_tm_certification');
}

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/instructor_cert.php', ['level' => $level]));

if ($asset === 'bg') {
    if ($preview) {
        if (!permissions_manager::user_can_manage()) {
            throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
        }
    } else if (!instructor_certificate_engine::user_can_view($userid, $level, (int)$USER->id)) {
        throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
    }
    $bg = instructor_certificate_engine::background_file($level);
    if (!$bg) {
        send_file_not_found();
    }
    send_stored_file($bg, 0, 0, false);
}

if ($preview) {
    if (!permissions_manager::user_can_manage()) {
        throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
    }
    $pdf = instructor_certificate_engine::render_pdf(0, $level, true);
} else {
    if (!instructor_certificate_engine::user_can_view($userid, $level, (int)$USER->id)) {
        throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
    }
    $pdf = instructor_certificate_engine::render_pdf($userid, $level, false);
}

$filename = 'instructor-certificate-' . $level . '.pdf';
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/pdf');
header('Content-Length: ' . strlen($pdf));
if ($download) {
    header('Content-Disposition: attachment; filename="' . $filename . '"');
} else {
    header('Content-Disposition: inline; filename="' . $filename . '"');
}
echo $pdf;
die;
