<?php
/**
 * Emergency restore of Moodle native login entry (no browser login required).
 *
 * Usage (from Moodle root, as web or cli user):
 *   php local/tm_certification/cli/emergency_restore_login.php
 *   php local/tm_certification/cli/emergency_restore_login.php --status=1
 *
 * Effects:
 *   - Sets aicc_custom_login_enabled = 0
 *   - Clears $CFG->alternateloginurl when it points at this plugin login.php
 *   - Does NOT uninstall the plugin or alter unrelated config
 *
 * @package    local_tm_certification
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/login_page_manager.php');

use local_tm_certification\login_page_manager;

list($options, $unrecognized) = cli_get_params([
    'help' => false,
    'status' => false,
], ['h' => 'help']);

if ($unrecognized) {
    $unrecognized = implode("\n  ", $unrecognized);
    cli_error(get_string('cliunknowoption', 'admin', $unrecognized));
}

if (!empty($options['help'])) {
    echo "Emergency restore native Moodle login (clear AICC alternateloginurl takeover).\n";
    echo "  --status=1   Show status only\n";
    exit(0);
}

$before = login_page_manager::status();
cli_writeln('before.enabled=' . ($before['enabled'] ? '1' : '0'));
cli_writeln('before.pointingHere=' . ($before['pointingHere'] ? '1' : '0'));
cli_writeln('before.alternateLoginUrl=' . $before['alternateLoginUrl']);

if (!empty($options['status'])) {
    exit(0);
}

$result = login_page_manager::emergency_restore_native();
$after = login_page_manager::status();

cli_writeln('result=' . $result['detail']);
cli_writeln('after.enabled=' . ($after['enabled'] ? '1' : '0'));
cli_writeln('after.pointingHere=' . ($after['pointingHere'] ? '1' : '0'));
cli_writeln('after.alternateLoginUrl=' . $after['alternateLoginUrl']);
cli_writeln('nativeLoginUrl=' . $after['nativeLoginUrl']);
cli_writeln('OK — open native login URL in a browser to sign in.');
exit(0);
