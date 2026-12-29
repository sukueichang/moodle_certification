<?php
/**
 * Public read-only venue list. No login, no session, no cookies.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);
define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);
ob_start();
require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/venue_public_api.php');
require_once(__DIR__ . '/api_lib.php');

use local_tm_certification\venue_public_api;

$PAGE->set_context(context_system::instance());

$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string)$_SERVER['REQUEST_METHOD']) : 'GET';
list($status, $payload) = venue_public_api::handle($method);

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('X-Content-Type-Options: nosniff');
foreach (venue_public_api::cors_headers(isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '') as $header) {
    header($header);
}

if ($payload === null) {
    http_response_code($status);
    header('Cache-Control: no-store');
    exit;
}
if ($status === 405) {
    header('Allow: GET, HEAD, OPTIONS');
}
local_tm_certification_api_json($payload, $status);
