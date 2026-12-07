<?php
/**
 * Issue CAPTCHA token or render PNG image.
 *
 * GET ?action=issue → JSON {token,expires,imageUrl}
 * GET ?action=image&token=… → PNG
 *
 * @package    local_tm_certification
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/captcha_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/account_query_service.php');

use local_tm_certification\account_query_service;
use local_tm_certification\captcha_manager;

$PAGE->set_context(context_system::instance());

$action = optional_param('action', 'issue', PARAM_ALPHA);

if ($action === 'image') {
    $token = required_param('token', PARAM_ALPHANUMEXT);
    $bin = captcha_manager::render_png($token);
    if ($bin === null) {
        header('HTTP/1.1 404 Not Found');
        exit;
    }
    header('Content-Type: image/png');
    header('Cache-Control: no-store');
    echo $bin;
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!account_query_service::is_enabled() && !is_siteadmin()) {
    // Still allow issuing when disabled so Theme can render disabled UX; status gate is separate.
}

$issued = captcha_manager::issue();
$imageurl = (new moodle_url('/local/tm_certification/api/v1/captcha.php', [
    'action' => 'image',
    'token' => $issued['token'],
]))->out(false);

echo json_encode([
    'apiVersion' => account_query_service::API_VERSION,
    'token' => $issued['token'],
    'expires' => $issued['expires'],
    'imageUrl' => $imageurl,
]);
