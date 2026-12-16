<?php
/**
 * Instructor bridge: sync log (queue status, dead letters, recent bridge events).
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use local_tm_certification\bridge\admin;
use local_tm_certification\bridge\idlink;
use local_tm_certification\bridge\pending;

require_login();
$context = context_system::instance();
require_capability('moodle/site:config', $context);

$url = new moodle_url('/local/tm_certification/admin/bridge_log.php');
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_pagelayout('admin');
$title = get_string('nav_bridge_log', 'local_tm_certification');
$PAGE->set_title($title);
$PAGE->set_heading($title);

$discard = optional_param('discard', 0, PARAM_INT);
if ($discard > 0 && data_submitted() && confirm_sesskey()) {
    $done = pending::discard($discard);
    redirect($url, $done ? get_string('bridge_discard_done', 'local_tm_certification') : get_string('bridge_discard_missing', 'local_tm_certification'),
        null, $done ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING);
}

$attention = ['pending_admin', 'conflict', 'dead_letter', 'uncertain'];
$countlist = static function (array $counts, string $kind) use ($attention): string {
    $items = [];
    foreach ($counts as $status => $n) {
        $label = $kind === 'link' ? admin::link_status_label((string)$status) : admin::queue_status_label((string)$status);
        $cls = ((int)$n > 0 && in_array($status, $attention, true)) ? 'badge badge-warning' : 'badge badge-light';
        $items[] = html_writer::tag('span', s($label) . ': ' . (int)$n, ['class' => $cls . ' mr-1']);
    }
    return implode(' ', $items);
};
$fieldlabel = static function (string $field): string {
    $map = ['firstname' => 'firstname', 'lastname' => 'lastname', 'email' => 'email'];
    return isset($map[$field]) ? get_string($map[$field]) : $field;
};

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo html_writer::div(get_string('bridge_log_intro', 'local_tm_certification'), 'form-text text-muted mb-3');

echo $OUTPUT->heading(get_string('bridge_status_links', 'local_tm_certification'), 3);
echo html_writer::div($countlist(idlink::counts(), 'link'), 'mb-3');
echo $OUTPUT->heading(get_string('bridge_status_pending', 'local_tm_certification'), 3);
echo html_writer::div($countlist(pending::counts(), 'queue'), 'mb-3');

// Dead letters / open queue rows (no passwords exist here; only the three shared fields).
$rows = pending::recent([pending::STATUS_DEAD_LETTER, pending::STATUS_UNCERTAIN, pending::STATUS_PENDING], 100);
echo $OUTPUT->heading(get_string('bridge_log_queue', 'local_tm_certification'), 3);
echo html_writer::div(get_string('bridge_deadletter_help', 'local_tm_certification'), 'form-text text-muted mb-2');
if (empty($rows)) {
    echo html_writer::div(get_string('bridge_links_none', 'local_tm_certification'), 'text-muted mb-3');
} else {
    $t = new html_table();
    $t->attributes['class'] = 'generaltable';
    $t->head = ['#', get_string('bridge_col_parent', 'local_tm_certification'),
        get_string('bridge_col_field', 'local_tm_certification'),
        get_string('bridge_col_status', 'local_tm_certification'),
        get_string('bridge_col_attempts', 'local_tm_certification'),
        get_string('bridge_col_note', 'local_tm_certification'),
        get_string('time'),
        get_string('bridge_col_actions', 'local_tm_certification')];
    foreach ($rows as $r) {
        $btn = '';
        if ($r->status === pending::STATUS_DEAD_LETTER) {
            $btn = html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false),
                    'onsubmit' => 'return confirm(' . json_encode(get_string('bridge_confirm_discard', 'local_tm_certification'),
                        JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ');'])
                . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()])
                . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'discard', 'value' => (int)$r->id])
                . html_writer::tag('button', get_string('bridge_btn_discard', 'local_tm_certification'),
                    ['type' => 'submit', 'class' => 'btn btn-sm btn-outline-secondary'])
                . html_writer::end_tag('form');
        }
        $err = (string)$r->lasterror;
        $errtext = $err;
        if ($err !== '' && get_string_manager()->string_exists('bridge_err_' . $err, 'local_tm_certification')) {
            $errtext = get_string('bridge_err_' . $err, 'local_tm_certification') . ' (' . $err . ')';
        }
        $cls = $r->status === pending::STATUS_DEAD_LETTER ? 'badge badge-danger' : 'badge badge-warning';
        $t->data[] = [(int)$r->id, (int)$r->parent_userid, s($fieldlabel((string)$r->fieldname)),
            html_writer::tag('span', s(admin::queue_status_label((string)$r->status)), ['class' => $cls]),
            (int)$r->attempts, s($errtext), userdate((int)$r->timemodified), $btn];
    }
    echo html_writer::table($t);
}

// Recent bridge events from the standard log.
echo $OUTPUT->heading(get_string('bridge_log_events', 'local_tm_certification'), 3);
$events = [];
if ($DB->get_manager()->table_exists('logstore_standard_log')) {
    $events = $DB->get_records_select('logstore_standard_log', 'component = ? AND eventname = ?',
        ['local_tm_certification', '\\local_tm_certification\\event\\bridge_sync'], 'id DESC', '*', 0, 100);
}
if (empty($events)) {
    echo html_writer::div(get_string('bridge_links_none', 'local_tm_certification'), 'text-muted');
} else {
    $t = new html_table();
    $t->attributes['class'] = 'generaltable';
    $t->head = [get_string('time'), get_string('bridge_col_event', 'local_tm_certification'),
        get_string('bridge_col_outcome', 'local_tm_certification'),
        get_string('bridge_col_detail', 'local_tm_certification'),
        get_string('bridge_col_parent', 'local_tm_certification'),
        get_string('bridge_col_user', 'local_tm_certification')];
    foreach ($events as $e) {
        $o = json_decode((string)$e->other, true);
        $o = is_array($o) ? $o : [];
        $t->data[] = [
            userdate((int)$e->timecreated),
            s((string)($o['action'] ?? '')),
            s((string)($o['outcome'] ?? '')),
            s(trim((string)($o['code'] ?? '') . ' ' . (string)($o['detail'] ?? ''))),
            s((string)($o['parent_userid'] ?? '')),
            (int)$e->relateduserid ?: '',
        ];
    }
    echo html_writer::table($t);
}
echo html_writer::div(
    html_writer::link(new moodle_url('/local/tm_certification/admin/settings_bridge.php'),
        get_string('bridge_back_settings', 'local_tm_certification')),
    'mt-3'
);
echo $OUTPUT->footer();
