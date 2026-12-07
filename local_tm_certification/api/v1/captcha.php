<?php
/**
 * Issue CAPTCHA token or render PNG image.
 *
 * GET ?action=issue → JSON {token,expires,imageUrl}
 * GET ?action=image&token=… → PNG
 *
 * Uses the same Moodle session cookies as status / query / password_reset.
 *
 * @package    local_tm_certification
 */

define('AJAX_SCRIPT', true);
define('NO_MOODLE_COOKIES', false);

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/captcha_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/account_query_service.php');
require_once(__DIR__ . '/api_lib.php');

use local_tm_certification\account_query_service;
use local_tm_certification\captcha_manager;

$PAGE->set_context(context_system::instance());

$action = optional_param('action', 'issue', PARAM_ALPHA);

if ($action === 'image') {
    $token = required_param('token', PARAM_ALPHANUMEXT);
    $bin = captcha_manager::render_png($token);
    if ($bin === null) {
        header('HTTP/1.1 404 Not Found');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        exit;
    }
    header('Content-Type: image/png');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    echo $bin;
    exit;
}

$issued = captcha_manager::issue();
$imageurl = (new moodle_url('/local/tm_certification/api/v1/captcha.php', [
    'action' => 'image',
    'token' => $issued['token'],
]))->out(false);

local_tm_certification_api_json([
    'apiVersion' => account_query_service::API_VERSION,
    'token' => $issued['token'],
    'expires' => $issued['expires'],
    'imageUrl' => $imageurl,
    'sesskey' => sesskey(),
], 200);
