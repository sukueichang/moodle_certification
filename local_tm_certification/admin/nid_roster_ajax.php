<?php
/**
 * AJAX preview/confirm for session-roster national ID backfill.
 *
 * @package    local_tm_certification
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/national_id_roster.php');

use local_tm_certification\national_id_roster;

require_login();
$PAGE->set_context(context_system::instance());
require_sesskey();

header('Content-Type: application/json; charset=utf-8');

$action = required_param('naction', PARAM_ALPHANUMEXT);
$sessionid = required_param('sessionid', PARAM_INT);
$userid = required_param('userid', PARAM_INT);

try {
    if ($action === 'preview') {
        $raw = optional_param('nationalid', '', PARAM_RAW_TRIMMED);
        $payload = national_id_roster::preview($sessionid, $userid, $raw, $USER);
    } else if ($action === 'confirm') {
        $token = required_param('token', PARAM_ALPHANUMEXT);
        $payload = national_id_roster::confirm($sessionid, $userid, $token, $USER);
    } else {
        throw new moodle_exception('invalidparameter');
    }
    echo json_encode($payload);
} catch (moodle_exception $e) {
    $component = $e->module !== '' ? $e->module : 'error';
    if (!empty($e->errorcode) && get_string_manager()->string_exists($e->errorcode, $component)) {
        $message = get_string($e->errorcode, $component, $e->a);
    } else {
        $message = get_string('nationalid_roster_error', 'local_tm_certification');
    }
    echo json_encode([
        'ok' => false,
        'error' => $message,
    ]);
} catch (Throwable $e) {
    echo json_encode([
        'ok' => false,
        'error' => get_string('nationalid_roster_error', 'local_tm_certification'),
    ]);
}
