<?php
/**
 * Instructor bridge CLI (run ON the Moodle host).
 *
 * Usage (from Moodle root):
 *   php local/tm_certification/cli/bridge_tools.php --status
 *   php local/tm_certification/cli/bridge_tools.php --health
 *   php local/tm_certification/cli/bridge_tools.php --seed [--dry-run]
 *   php local/tm_certification/cli/bridge_tools.php --verify-seeded
 *   php local/tm_certification/cli/bridge_tools.php --integrity     (username / password / auth reconcile)
 *   php local/tm_certification/cli/bridge_tools.php --process       (one run of the 5-minute worker)
 *   php local/tm_certification/cli/bridge_tools.php --selftest      (crypto self-test, no network)
 *
 * Never prints secrets, passwords or tickets.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_tm_certification\bridge\admin;
use local_tm_certification\bridge\config;
use local_tm_certification\bridge\crypto;
use local_tm_certification\bridge\idlink;
use local_tm_certification\bridge\integrity;
use local_tm_certification\bridge\link_manager;
use local_tm_certification\bridge\processor;

list($options, $unrecognized) = cli_get_params([
    'help' => false,
    'status' => false,
    'health' => false,
    'seed' => false,
    'dry-run' => false,
    'verify-seeded' => false,
    'integrity' => false,
    'process' => false,
    'selftest' => false,
], ['h' => 'help']);

if (!empty($options['help']) || !array_filter([$options['status'], $options['health'], $options['seed'],
        $options['verify-seeded'], $options['integrity'], $options['process'], $options['selftest']])) {
    echo "local_tm_certification bridge tools\n"
        . "  --status  --health  --seed [--dry-run]  --verify-seeded  --integrity  --process  --selftest\n";
    exit(0);
}

if ($options['selftest']) {
    // Reference vectors shared with the TM line: wire format must match byte for byte.
    $secret = str_repeat('k', 64);
    $body = '{"a":1}';
    $canon = crypto::canonical('post', 'profile/update', 1700000000, 'abcdefghijklmnop', '', $body);
    $expectedcanon = "POST\nprofile/update\n1700000000\nabcdefghijklmnop\n\n" . hash('sha256', $body);
    $ok = ($canon === $expectedcanon);
    $sig = crypto::sign($secret, 'POST', 'profile/update', 1700000000, 'abcdefghijklmnop', '', $body);
    $ok = $ok && crypto::verify($secret, $sig, 'POST', 'profile/update', 1700000000, 'abcdefghijklmnop', '', $body)
        && !crypto::verify($secret, $sig, 'POST', 'profile/get', 1700000000, 'abcdefghijklmnop', '', $body);
    $ticket = crypto::make_ticket($secret, ['jti' => 'j1', 'sub' => 5, 'usr' => 'x', 'ret' => 'r'], 1700000000);
    $ok = $ok && is_array(crypto::parse_ticket($secret, $ticket, 1700000010))
        && crypto::parse_ticket($secret, $ticket, 1700000100) === null
        && crypto::parse_ticket(str_repeat('z', 64), $ticket, 1700000010) === null;
    echo $ok ? "selftest OK\n" : "selftest FAILED\n";
    exit($ok ? 0 : 1);
}

if ($options['status']) {
    $st = admin::status();
    foreach (['configured', 'local', 'peer_ack', 'active', 'auth_installed', 'auth_enabled', 'health_ok', 'health_code'] as $k) {
        echo str_pad($k, 16) . ': ' . var_export($st[$k], true) . "\n";
    }
    echo 'links           : ' . json_encode($st['links']) . "\n";
    echo 'pending         : ' . json_encode($st['pending']) . "\n";
}
if ($options['health']) {
    $r = admin::test();
    echo 'health: ' . ($r['ok'] ? 'ok' : 'FAILED ' . $r['code']) . "\n";
    if ($r['ok']) {
        echo json_encode($r['data']) . "\n";
    }
}
if ($options['seed']) {
    $rep = idlink::seed_from_mig_map(!empty($options['dry-run']));
    echo json_encode($rep) . "\n";
}
if ($options['verify-seeded']) {
    echo json_encode(link_manager::verify_seeded(500)) . "\n";
}
if ($options['integrity']) {
    echo json_encode(integrity::scan()) . "\n";
}
if ($options['process']) {
    echo json_encode(processor::run()) . "\n";
}
