<?php
/**
 * Public account lookup endpoint.
 *
 * POST JSON or form: method, value, captchaToken, captchaInput, sesskey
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

$method = optional_param('method', '', PARAM_ALPHANUMEXT);
$value = optional_param('value', '', PARAM_RAW_TRIMMED);
$captchatoken = optional_param('captchaToken', '', PARAM_ALPHANUMEXT);
$captchainput = optional_param('captchaInput', '', PARAM_RAW_TRIMMED);

// Also accept JSON body (including sesskey).
$contenttype = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';
if (stripos($contenttype, 'application/json') !== false) {
    $raw = file_get_contents('php://input');
    $json = json_decode($raw, true);
    if (is_array($json)) {
        if ($method === '' && isset($json['method'])) {
            $method = clean_param($json['method'], PARAM_ALPHANUMEXT);
        }
        if ($value === '' && isset($json['value'])) {
            $value = trim((string)$json['value']);
        }
        if ($captchatoken === '' && isset($json['captchaToken'])) {
            $captchatoken = clean_param($json['captchaToken'], PARAM_ALPHANUMEXT);
        }
        if ($captchainput === '' && isset($json['captchaInput'])) {
            $captchainput = trim((string)$json['captchaInput']);
        }
        if (isset($json['sesskey']) && !optional_param('sesskey', '', PARAM_RAW)) {
            $_POST['sesskey'] = clean_param($json['sesskey'], PARAM_RAW);
        }
    }
}

require_sesskey();

$result = account_query_service::query($method, $value, $captchatoken, $captchainput);
$result['apiVersion'] = account_query_service::API_VERSION;
echo json_encode($result);
