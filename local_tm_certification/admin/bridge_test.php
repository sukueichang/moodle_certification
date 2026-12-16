<?php
/**
 * Instructor bridge: test connection / handshake / pending queue overview (site admins only).
 *
 * Never prints the shared secret, passwords, tickets or request bodies.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_tm_certification\bridge\client;
use local_tm_certification\bridge\config;
use local_tm_certification\bridge\handshake;
use local_tm_certification\bridge\profile_sync;

require_login();
$context = context_system::instance();
require_capability('moodle/site:config', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/bridge_test.php'));
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('bridge_test_title', 'local_tm_certification'));
$PAGE->set_heading(get_string('bridge_test_title', 'local_tm_certification'));

$action = optional_param('action', '', PARAM_ALPHA);
$result = null;
$resultlabel = '';
if ($action !== '' && confirm_sesskey()) {
    if ($action === 'health') {
        $result = client::request('health', []);
        $resultlabel = get_string('bridge_test_action_health', 'local_tm_certification');
    } else if ($action === 'handshake') {
        $result = handshake::sync_with_peer();
        $resultlabel = get_string('bridge_test_action_handshake', 'local_tm_certification');
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('bridge_test_title', 'local_tm_certification'));

$yes = get_string('yes');
$no = get_string('no');
$rows = [
    [get_string('setting_bridge_peer_wwwroot', 'local_tm_certification'), s(config::peer_root() ?: '-')],
    [get_string('bridge_test_secret_set', 'local_tm_certification'), config::secret() !== '' ? $yes : $no],
    [get_string('setting_bridge_enabled', 'local_tm_certification'), config::enabled() ? $yes : $no],
    [get_string('bridge_test_peer_ack', 'local_tm_certification'), config::peer_acked() ? $yes : $no],
    [get_string('bridge_test_active', 'local_tm_certification'), config::active() ? $yes : $no],
];
$table = new html_table();
$table->data = $rows;
echo html_writer::table($table);

if ($result !== null) {
    echo $OUTPUT->heading($resultlabel, 4);
    if ($result['ok']) {
        echo $OUTPUT->notification(get_string('bridge_test_ok', 'local_tm_certification'), 'notifysuccess');
        $d = $result['data'];
        $peer = [];
        foreach (['site', 'protocol', 'release', 'version', 'bridge_enabled', 'peer_enabled_ack', 'active'] as $k) {
            if (isset($d[$k])) {
                $peer[] = [s($k), s(is_bool($d[$k]) ? ($d[$k] ? 'true' : 'false') : (string)$d[$k])];
            }
        }
        $t2 = new html_table();
        $t2->data = $peer;
        echo html_writer::table($t2);
    } else {
        $msg = get_string('bridge_test_failed', 'local_tm_certification', s($result['error'] ?: 'unknown') .
            ($result['http'] ? ' (HTTP ' . (int)$result['http'] . ')' : ''));
        echo $OUTPUT->notification($msg, 'notifyproblem');
    }
}

$base = new moodle_url('/local/tm_certification/admin/bridge_test.php', []);
echo html_writer::div(
    $OUTPUT->single_button(new moodle_url($base, ['action' => 'health']),
        get_string('bridge_test_action_health', 'local_tm_certification'), 'post')
    . ' ' .
    $OUTPUT->single_button(new moodle_url($base, ['action' => 'handshake']),
        get_string('bridge_test_action_handshake', 'local_tm_certification'), 'post'),
    'mb-3 d-flex'
);

// Pending queue overview (counts only, no values).
$counts = $DB->get_records_sql(
    "SELECT status, COUNT(1) AS total FROM {local_tm_cert_bridge_pend} GROUP BY status");
echo $OUTPUT->heading(get_string('bridge_test_pending', 'local_tm_certification'), 4);
if (!$counts) {
    echo html_writer::tag('p', get_string('bridge_test_pending_none', 'local_tm_certification'));
} else {
    $t3 = new html_table();
    foreach ($counts as $c) {
        $t3->data[] = [s($c->status), (int)$c->total];
    }
    echo html_writer::table($t3);
}
echo html_writer::tag('p', get_string('bridge_test_links', 'local_tm_certification',
    (int)$DB->count_records(\local_tm_certification\bridge\idlink::TABLE, ['status' => 'active'])));

// Username restore state (user ids only; no usernames are printed).
echo $OUTPUT->heading(get_string('bridge_test_username', 'local_tm_certification'), 4);
echo html_writer::tag('p', get_string('bridge_test_username_drifted', 'local_tm_certification',
    count(profile_sync::drifted_links())));
$alerts = profile_sync::username_alerts();
if (!$alerts) {
    echo html_writer::tag('p', get_string('bridge_test_username_alerts_none', 'local_tm_certification'));
} else {
    echo $OUTPUT->notification(get_string('bridge_test_username_alerts', 'local_tm_certification', count($alerts)),
        'notifyproblem');
    $t4 = new html_table();
    $t4->head = [get_string('bridge_test_username_userid', 'local_tm_certification'),
        get_string('bridge_test_username_outcome', 'local_tm_certification'),
        get_string('time')];
    foreach ($alerts as $userid => $a) {
        $t4->data[] = [
            html_writer::link(new moodle_url('/user/editadvanced.php', ['id' => $userid]), (int)$userid),
            s($a['outcome'] . ($a['reason'] !== '' ? ' (' . $a['reason'] . ')' : '')),
            $a['time'] ? userdate($a['time']) : '-',
        ];
    }
    echo html_writer::table($t4);
}

echo $OUTPUT->footer();
