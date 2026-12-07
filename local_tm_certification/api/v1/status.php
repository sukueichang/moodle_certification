<?php
/**
 * Account lookup feature status (guest-accessible).
 *
 * @package    local_tm_certification
 */

define('AJAX_SCRIPT', true);
define('NO_MOODLE_COOKIES', false);

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/account_query_service.php');

use local_tm_certification\account_query_service;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$PAGE->set_context(context_system::instance());

echo json_encode(account_query_service::status());
