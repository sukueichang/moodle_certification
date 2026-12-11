<?php
/**
 * Resolve a Google Maps link into coordinates. Does not write the venue.
 *
 * @package    local_tm_certification
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/map_url.php');

use local_tm_certification\map_url;
use local_tm_certification\permissions_manager;

require_login();
$PAGE->set_context(context_system::instance());
require_sesskey();

header('Content-Type: application/json; charset=utf-8');

if (!permissions_manager::user_can_manage($USER)) {
    echo json_encode(array('ok' => false, 'reason' => 'rejected'));
    exit;
}

$url = trim(optional_param('url', '', PARAM_RAW_TRIMMED));
if ($url === '' || strlen($url) > 2000) {
    echo json_encode(array('ok' => false, 'reason' => 'rejected'));
    exit;
}

$result = map_url::resolve($url);
if (empty($result['ok'])) {
    echo json_encode(array(
        'ok' => false,
        'reason' => isset($result['reason']) ? $result['reason'] : 'nocoords',
    ));
    exit;
}

echo json_encode(array(
    'ok' => true,
    'latitude' => round((float)$result['latitude'], 6),
    'longitude' => round((float)$result['longitude'], 6),
    'precision' => $result['precision'],
));
exit;
