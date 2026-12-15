<?php
/**
 * Instructor bridge: minimal sync log (counts, dead letters, recent bridge events).
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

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
    pending::discard($discard);
    redirect($url);
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);

echo $OUTPUT->heading(get_string('bridge_status_links', 'local_tm_certification'), 3);
echo html_writer::div(s(json_encode(idlink::counts())), 'mb-3');
echo $OUTPUT->heading(get_string('bridge_status_pending', 'local_tm_certification'), 3);
echo html_writer::div(s(json_encode(pending::counts())), 'mb-3');

// Dead letters / recent queue rows (no passwords exist here; only the three shared fields).
$rows = pending::recent([pending::STATUS_DEAD_LETTER, pending::STATUS_UNCERTAIN, pending::STATUS_PENDING], 100);
echo $OUTPUT->heading(get_string('bridge_log_queue', 'local_tm_certification'), 3);
if (empty($rows)) {
    echo html_writer::div(get_string('bridge_links_none', 'local_tm_certification'), 'text-muted mb-3');
} else {
    $t = new html_table();
    $t->attributes['class'] = 'generaltable';
    $t->head = ['#', get_string('bridge_col_parent', 'local_tm_certification'), 'field', 'status', 'attempts',
        get_string('bridge_col_note', 'local_tm_certification'), get_string('time'), ''];
    foreach ($rows as $r) {
        $btn = '';
        if ($r->status === pending::STATUS_DEAD_LETTER) {
            $btn = html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)])
                . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()])
                . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'discard', 'value' => (int)$r->id])
                . html_writer::tag('button', get_string('bridge_btn_discard', 'local_tm_certification'),
                    ['type' => 'submit', 'class' => 'btn btn-sm btn-outline-secondary'])
                . html_writer::end_tag('form');
        }
        $t->data[] = [(int)$r->id, (int)$r->parent_userid, s($r->fieldname), s($r->status), (int)$r->attempts,
            s((string)$r->lasterror), userdate((int)$r->timemodified), $btn];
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
    $t->head = [get_string('time'), 'action', 'outcome', 'code / detail', 'parent', 'user'];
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
echo $OUTPUT->footer();
