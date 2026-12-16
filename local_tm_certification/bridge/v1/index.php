<?php
/**
 * Instructor account bridge HTTP API v1 (TM Online Training side).
 *
 * Routes (see docs/p1-instructor-integration/API_CONTRACT.md and BRIDGE_TM_WIRE_PROTOCOL.md):
 *   index.php?route=health | handshake | password/verify | password/update | profile/get | profile/update |
 *                  entitlement | link/register | sso/ticket
 * The same routes are also accepted as PATH_INFO (index.php/password/verify).
 *
 * JSON routes run WITHOUT a Moodle session (HMAC authenticated). sso/ticket is a browser route and needs the
 * normal TM session.
 *
 * @package    local_tm_certification
 */

$bridgeroute = '';
if (!empty($_SERVER['PATH_INFO'])) {
    $bridgeroute = trim((string)$_SERVER['PATH_INFO'], '/');
} else if (isset($_GET['route']) && is_string($_GET['route'])) {
    $bridgeroute = trim($_GET['route'], '/');
}
if (!preg_match('#^[a-z]+(/[a-z]+)?$#', $bridgeroute)) {
    $bridgeroute = '';
}
if ($bridgeroute !== 'sso/ticket') {
    define('NO_MOODLE_COOKIES', true);
    define('AJAX_SCRIPT', true);
    define('NO_DEBUG_DISPLAY', true);
}

require_once(__DIR__ . '/../../../../config.php');

\local_tm_certification\bridge\server::serve($bridgeroute);
