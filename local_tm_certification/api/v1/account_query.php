<?php
/**
 * Public account lookup endpoint.
 *
 * POST JSON or form: method, value, captchaToken, captchaInput, sesskey
 *
 * @package    local_tm_certification
 */

define('AJAX_SCRIPT', true);
define('NO_MOODLE_COOKIES', false);

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/account_query_service.php');
require_once(__DIR__ . '/api_lib.php');

use local_tm_certification\account_query_service;

$PAGE->set_context(context_system::instance());

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    local_tm_certification_api_json([
        'ok' => false,
        'code' => 'method_not_allowed',
        'message' => 'POST required',
        'resultCount' => 0,
        'results' => [],
    ], 405);
}

$input = local_tm_certification_api_read_input([
    'method' => PARAM_ALPHANUMEXT,
    'value' => 'raw',
    'captchaToken' => PARAM_ALPHANUMEXT,
    'captchaInput' => 'raw',
    'sesskey' => PARAM_RAW,
]);

local_tm_certification_api_require_sesskey();

$result = account_query_service::query(
    (string)$input['method'],
    (string)$input['value'],
    (string)$input['captchaToken'],
    (string)$input['captchaInput']
);
local_tm_certification_api_json($result, 200);
