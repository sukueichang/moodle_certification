<?php
/**
 * Forgot-password hand-off to Moodle native reset mailer.
 *
 * Requires opaque resetToken issued by a prior successful account_query in the
 * same Moodle session. Always returns a generic accepted status.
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
    ], 405);
}

$input = local_tm_certification_api_read_input([
    'resetToken' => PARAM_ALPHANUMEXT,
    'sesskey' => PARAM_RAW,
]);

local_tm_certification_api_require_sesskey();

$result = account_query_service::request_password_reset((string)$input['resetToken']);
local_tm_certification_api_json($result, 200);
