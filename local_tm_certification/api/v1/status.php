<?php
/**
 * Account lookup feature status (guest-accessible).
 *
 * Establishes / continues a Moodle session (cookies) and returns sesskey +
 * wwwroot-relative API URLs for Theme bootstrap without hard-coding site paths.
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

local_tm_certification_api_json(account_query_service::status(), 200);
