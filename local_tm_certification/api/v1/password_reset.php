<?php
/**
 * Forgot-password hand-off to Moodle native reset mailer.
 * Always returns a generic accepted status.
 *
 * @package    local_tm_certification
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/account_query_service.php');

use local_tm_certification\account_query_service;

$PAGE->set_context(context_system::instance());
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'code' => 'method_not_allowed', 'message' => 'POST required']);
    exit;
}

$identity = optional_param('usernameOrEmail', '', PARAM_RAW_TRIMMED);
$contenttype = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';
if (stripos($contenttype, 'application/json') !== false) {
    $json = json_decode(file_get_contents('php://input'), true);
    if (is_array($json)) {
        if ($identity === '' && isset($json['usernameOrEmail'])) {
            $identity = trim((string)$json['usernameOrEmail']);
        }
        if (isset($json['sesskey']) && !optional_param('sesskey', '', PARAM_RAW)) {
            $_POST['sesskey'] = clean_param($json['sesskey'], PARAM_RAW);
        }
    }
}

require_sesskey();

$result = account_query_service::request_password_reset($identity);
$result['apiVersion'] = account_query_service::API_VERSION;
echo json_encode($result);
