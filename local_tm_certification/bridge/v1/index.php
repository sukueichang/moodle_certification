<?php
/**
 * Instructor account bridge HTTP API v1 (AICC side). Same shape as the TM line.
 *
 *   index.php?route=health | handshake | profile/get | profile/update      (JSON, HMAC, no session)
 *   index.php?route=sso/start | sso/redeem                                  (browser, normal session)
 *
 * The same routes are also accepted as PATH_INFO (index.php/profile/update).
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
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
if ($bridgeroute !== 'sso/start' && $bridgeroute !== 'sso/redeem') {
    define('NO_MOODLE_COOKIES', true);
    define('AJAX_SCRIPT', true);
    define('NO_DEBUG_DISPLAY', true);
}

require_once(__DIR__ . '/../../../../config.php');

\local_tm_certification\bridge\server::serve($bridgeroute);
