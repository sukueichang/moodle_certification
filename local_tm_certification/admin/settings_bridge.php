<?php
/**
 * Instructor account bridge (TM Online Training x AICC): connection, single enable switch,
 * seeded-link verification and Admin approval of pending links.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use local_tm_certification\bridge\admin;
use local_tm_certification\bridge\config;
use local_tm_certification\bridge\idlink;
use local_tm_certification\bridge\integrity;
use local_tm_certification\bridge\link_manager;
use local_tm_certification\bridge\pending;

require_login();
$context = context_system::instance();
require_capability('moodle/site:config', $context);

$url = new moodle_url('/local/tm_certification/admin/settings_bridge.php');
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_pagelayout('admin');
$title = get_string('bridge_settings_title', 'local_tm_certification');
$PAGE->set_title($title);
$PAGE->set_heading($title);

$action = optional_param('action', '', PARAM_ALPHA);
$notices = [];
$newsecret = '';

if ($action !== '' && data_submitted() && confirm_sesskey()) {
    switch ($action) {
        case 'save':
            $err = admin::save_connection(
                optional_param('peer_url', '', PARAM_RAW_TRIMMED),
                optional_param('secret', '', PARAM_RAW_TRIMMED),
                optional_param('roleid', 0, PARAM_INT)
            );
            $notices[] = $err === ''
                ? ['success', get_string('bridge_saved', 'local_tm_certification')]
                : ['error', get_string($err, 'local_tm_certification')];
            break;
        case 'generate':
            $newsecret = admin::generate_secret();
            set_config(config::CFG_SECRET, $newsecret, config::COMPONENT);
            config::set_peer_ack(false);
            $notices[] = ['warning', get_string('bridge_secret_generated', 'local_tm_certification')];
            break;
        case 'enable':
            $r = admin::enable();
            if (!$r['ok']) {
                $notices[] = ['error', get_string('bridge_enable_failed', 'local_tm_certification',
                    admin::code_text((string)$r['code']))];
            } else if ($r['peer_on']) {
                $notices[] = ['success', get_string('bridge_enabled_active', 'local_tm_certification')];
            } else {
                $notices[] = ['warning', get_string('bridge_enabled_waiting', 'local_tm_certification')];
            }
            break;
        case 'disable':
            admin::disable();
            $notices[] = ['info', get_string('bridge_disabled_done', 'local_tm_certification')];
            break;
        case 'test':
            $r = admin::test();
            $notices[] = $r['ok']
                ? ['success', get_string('bridge_test_ok', 'local_tm_certification')]
                : ['error', get_string('bridge_test_failed', 'local_tm_certification',
                    admin::code_text((string)$r['code']))];
            break;
        case 'seed':
            $dry = optional_param('dryrun', 0, PARAM_BOOL);
            $rep = idlink::seed_from_mig_map((bool)$dry);
            $notices[] = ['info', get_string('bridge_seed_result', 'local_tm_certification', (object)[
                'seeded' => (int)$rep['seeded'],
                'candidates' => (int)$rep['candidates'],
                'skipped' => (int)array_sum($rep['skipped']),
                'dryrun' => $dry ? get_string('yes') : get_string('no'),
            ])];
            break;
        case 'verify':
            if (!config::bridge_enabled()) {
                $notices[] = ['error', get_string('bridge_need_active', 'local_tm_certification')];
                break;
            }
            $rep = link_manager::verify_seeded(200);
            $notices[] = ['info', get_string('bridge_verify_result', 'local_tm_certification', (object)$rep)];
            break;
        case 'integrity':
            $rep = integrity::scan();
            $notices[] = ['info', get_string('bridge_integrity_result', 'local_tm_certification', (object)$rep)];
            break;
        case 'approve':
            if (!config::bridge_enabled()) {
                $notices[] = ['error', get_string('bridge_need_active', 'local_tm_certification')];
                break;
            }
            $r = link_manager::admin_approve(required_param('linkid', PARAM_INT));
            $notices[] = $r['ok']
                ? ['success', get_string('bridge_approved', 'local_tm_certification')]
                : ['error', get_string('bridge_approve_failed', 'local_tm_certification',
                    admin::code_text((string)$r['code'], ['bridge_approve_err_', 'bridge_err_']))];
            break;
        case 'reject':
            link_manager::admin_reject(required_param('linkid', PARAM_INT));
            $notices[] = ['info', get_string('bridge_rejected', 'local_tm_certification')];
            break;
    }
}

$st = admin::status();
$yn = static function (bool $b): string {
    return $b ? get_string('yes') : get_string('no');
};

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
foreach ($notices as $n) {
    echo $OUTPUT->notification(s($n[1]), $n[0] === 'success' ? \core\output\notification::NOTIFY_SUCCESS
        : ($n[0] === 'error' ? \core\output\notification::NOTIFY_ERROR
        : ($n[0] === 'warning' ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_INFO)));
}
if ($newsecret !== '') {
    echo html_writer::div(
        html_writer::tag('strong', get_string('bridge_secret_once', 'local_tm_certification')) . '<br>'
        . html_writer::tag('code', s($newsecret)),
        'alert alert-warning'
    );
}

/**
 * Localised "label: n" list; entries that need an Admin are highlighted.
 */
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

// Attention banner: anything that needs a human decision.
$needlinks = (int)($st['links'][idlink::STATUS_PENDING_ADMIN] ?? 0) + (int)($st['links'][idlink::STATUS_CONFLICT] ?? 0);
$deadletters = (int)($st['pending'][pending::STATUS_DEAD_LETTER] ?? 0);
if ($needlinks > 0 || $deadletters > 0) {
    echo $OUTPUT->notification(
        get_string('bridge_attention', 'local_tm_certification', (object)['links' => $needlinks, 'dead' => $deadletters])
        . ' ' . html_writer::link(new moodle_url('/local/tm_certification/admin/settings_bridge.php', [], 'bridge-todo'),
            get_string('bridge_links_todo', 'local_tm_certification'))
        . ' | ' . html_writer::link(new moodle_url('/local/tm_certification/admin/bridge_log.php'),
            get_string('nav_bridge_log', 'local_tm_certification')),
        \core\output\notification::NOTIFY_WARNING
    );
}

// Status.
echo $OUTPUT->heading(get_string('bridge_status', 'local_tm_certification'), 3);
$rows = [
    [get_string('bridge_status_configured', 'local_tm_certification'), $yn($st['configured'])],
    [get_string('bridge_status_local', 'local_tm_certification'), $yn($st['local'])],
    [get_string('bridge_status_peer', 'local_tm_certification'), $yn($st['peer_ack'])],
    [get_string('bridge_status_active', 'local_tm_certification'), html_writer::tag('strong', $yn($st['active']))],
    [get_string('bridge_status_health', 'local_tm_certification'),
        $st['health_time'] ? s(($st['health_ok'] ? 'OK' : $st['health_code']) . ' @ ' . userdate($st['health_time'])) : '-'],
    [get_string('bridge_status_auth', 'local_tm_certification'),
        s($st['auth_installed'] ? ($st['auth_enabled'] ? get_string('bridge_auth_enabled', 'local_tm_certification')
            : get_string('bridge_auth_installed_off', 'local_tm_certification'))
            : get_string('bridge_auth_missing', 'local_tm_certification'))],
    [get_string('bridge_status_links', 'local_tm_certification'), $countlist($st['links'], 'link')],
    [get_string('bridge_status_pending', 'local_tm_certification'), $countlist($st['pending'], 'queue')],
];
$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->data = $rows;
echo html_writer::table($table);

// Connection form.
echo $OUTPUT->heading(get_string('bridge_connection', 'local_tm_certification'), 3);
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'autocomplete' => 'off']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'save']);
echo html_writer::start_div('form-group');
echo html_writer::tag('label', get_string('bridge_peer_url', 'local_tm_certification'), ['for' => 'peer_url']);
echo html_writer::empty_tag('input', ['type' => 'url', 'id' => 'peer_url', 'name' => 'peer_url',
    'class' => 'form-control', 'value' => config::peer_url(), 'placeholder' => 'https://tm.example.com']);
echo html_writer::div(get_string('bridge_peer_url_help', 'local_tm_certification'), 'form-text text-muted');
echo html_writer::end_div();
echo html_writer::start_div('form-group');
echo html_writer::tag('label', get_string('bridge_secret', 'local_tm_certification'), ['for' => 'secret']);
echo html_writer::empty_tag('input', ['type' => 'password', 'id' => 'secret', 'name' => 'secret',
    'class' => 'form-control', 'autocomplete' => 'new-password',
    'placeholder' => config::secret() !== '' ? get_string('bridge_secret_set', 'local_tm_certification') : '']);
echo html_writer::div(get_string('bridge_secret_help', 'local_tm_certification'), 'form-text text-muted');
echo html_writer::end_div();
$roles = [0 => get_string('bridge_role_auto', 'local_tm_certification')];
foreach (role_get_names($context, ROLENAME_ORIGINAL) as $r) {
    $roles[(int)$r->id] = $r->localname;
}
echo html_writer::start_div('form-group');
echo html_writer::tag('label', get_string('bridge_role', 'local_tm_certification'), ['for' => 'roleid']);
echo html_writer::select($roles, 'roleid', (int)get_config(config::COMPONENT, config::CFG_INSTRUCTOR_ROLE), false,
    ['id' => 'roleid', 'class' => 'custom-select']);
echo html_writer::div(get_string('bridge_role_help', 'local_tm_certification'), 'form-text text-muted');
echo html_writer::end_div();
echo html_writer::tag('button', get_string('savechanges'), ['type' => 'submit', 'class' => 'btn btn-primary']);
echo html_writer::end_tag('form');

$btn = static function (string $act, string $label, string $cls = 'btn-secondary', array $extra = [],
        string $confirm = '') use ($url): string {
    $formattrs = ['method' => 'post', 'action' => $url->out(false), 'class' => 'd-inline mr-2'];
    if ($confirm !== '') {
        $formattrs['onsubmit'] = 'return confirm(' . json_encode($confirm, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ');';
    }
    $h = html_writer::start_tag('form', $formattrs);
    $h .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $h .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => $act]);
    foreach ($extra as $k => $v) {
        $h .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $k, 'value' => $v]);
    }
    $h .= html_writer::tag('button', $label, ['type' => 'submit', 'class' => 'btn ' . $cls]);
    return $h . html_writer::end_tag('form');
};

// Switch + tools.
echo $OUTPUT->heading(get_string('bridge_switch', 'local_tm_certification'), 3);
echo html_writer::div(
    ($st['local'] ? $btn('disable', get_string('bridge_btn_disable', 'local_tm_certification'), 'btn-danger')
        : $btn('enable', get_string('bridge_btn_enable', 'local_tm_certification'), 'btn-success'))
    . $btn('test', get_string('bridge_btn_test', 'local_tm_certification'))
    . $btn('generate', get_string('bridge_btn_generate', 'local_tm_certification'), 'btn-outline-secondary'),
    'mb-3'
);
echo html_writer::div(get_string('bridge_switch_help', 'local_tm_certification'), 'form-text text-muted mb-3');

$unalerts = integrity::username_alerts();
echo $OUTPUT->heading(get_string('bridge_username_alerts_heading', 'local_tm_certification'), 3);
if (!$unalerts) {
    echo html_writer::div(get_string('bridge_username_alerts_none', 'local_tm_certification'), 'text-muted mb-3');
} else {
    echo $OUTPUT->notification(get_string('bridge_username_alerts_count', 'local_tm_certification', count($unalerts)),
        'notifyproblem');
    $ut = new html_table();
    $ut->head = [
        get_string('bridge_username_alerts_userid', 'local_tm_certification'),
        get_string('bridge_username_alerts_outcome', 'local_tm_certification'),
        get_string('time'),
    ];
    foreach ($unalerts as $userid => $row) {
        $ut->data[] = [
            html_writer::link(new moodle_url('/user/editadvanced.php', ['id' => $userid]), (int)$userid),
            s($row['outcome'] . ($row['reason'] !== '' ? ' (' . $row['reason'] . ')' : '')),
            $row['time'] ? userdate($row['time']) : '-',
        ];
    }
    echo html_writer::table($ut);
}

echo $OUTPUT->heading(get_string('bridge_tools', 'local_tm_certification'), 3);
echo html_writer::div(
    $btn('seed', get_string('bridge_btn_seed_dry', 'local_tm_certification'), 'btn-outline-secondary', ['dryrun' => 1])
    . $btn('seed', get_string('bridge_btn_seed', 'local_tm_certification'))
    . $btn('verify', get_string('bridge_btn_verify', 'local_tm_certification'))
    . $btn('integrity', get_string('bridge_btn_integrity', 'local_tm_certification')),
    'mb-3'
);

// Links needing a human.
$todo = idlink::list_by_status([idlink::STATUS_PENDING_ADMIN, idlink::STATUS_CONFLICT], 200);
echo html_writer::tag('a', '', ['id' => 'bridge-todo']);
echo $OUTPUT->heading(get_string('bridge_links_todo', 'local_tm_certification'), 3);
echo html_writer::div(get_string('bridge_links_todo_help', 'local_tm_certification'), 'form-text text-muted mb-2');
if (empty($todo)) {
    echo html_writer::div(get_string('bridge_links_none', 'local_tm_certification'), 'text-muted');
} else {
    $t = new html_table();
    $t->attributes['class'] = 'generaltable';
    $t->head = [
        get_string('bridge_col_parent', 'local_tm_certification'),
        get_string('bridge_col_user', 'local_tm_certification'),
        get_string('bridge_col_status', 'local_tm_certification'),
        get_string('bridge_col_reason', 'local_tm_certification'),
        get_string('bridge_col_note', 'local_tm_certification'),
        get_string('bridge_col_actions', 'local_tm_certification'),
    ];
    foreach ($todo as $l) {
        $reasons = [];
        $guide = $l->status === idlink::STATUS_CONFLICT ? 'bridge_guide_conflict' : 'bridge_guide_pending';
        if (idlink::has_flag($l, idlink::FLAG_ROLE_ASYMMETRIC)) {
            $reasons[] = html_writer::tag('span', 'ROLE_ASYMMETRIC', ['class' => 'badge badge-warning mr-1'])
                . s(get_string('bridge_flag_asymmetric', 'local_tm_certification'));
            $guide = 'bridge_guide_asymmetric';
        }
        if (idlink::has_flag($l, idlink::FLAG_EMAIL_CONFLICT)) {
            $reasons[] = html_writer::tag('span', 'EMAIL_CONFLICT', ['class' => 'badge badge-warning mr-1'])
                . s(get_string('bridge_flag_email', 'local_tm_certification'));
        }
        if (idlink::has_flag($l, idlink::FLAG_AUTH_DRIFT)) {
            $reasons[] = html_writer::tag('span', 'AUTH_DRIFT', ['class' => 'badge badge-warning mr-1'])
                . s(get_string('bridge_flag_auth_drift', 'local_tm_certification'));
        }
        $u = (int)$l->aicc_userid > 1 ? $DB->get_record('user', ['id' => $l->aicc_userid], 'id, username, auth, deleted') : null;
        $userhtml = $u
            ? s($u->username) . ' (#' . (int)$u->id . ')<br><small class="text-muted">auth: ' . s($u->auth) . '</small>'
            : '-';
        $reasonhtml = ($reasons ? implode('<br>', $reasons) . '<br>' : '')
            . html_writer::div(s(get_string($guide, 'local_tm_certification')), 'small text-muted mt-1');
        $statuscls = $l->status === idlink::STATUS_CONFLICT ? 'badge badge-danger' : 'badge badge-warning';
        $t->data[] = [
            (int)$l->parent_userid,
            $userhtml,
            html_writer::tag('span', s(admin::link_status_label((string)$l->status)), ['class' => $statuscls]),
            $reasonhtml,
            s((string)$l->note),
            $btn('approve', get_string('bridge_btn_approve', 'local_tm_certification'), 'btn-sm btn-primary',
                ['linkid' => (int)$l->id], get_string('bridge_confirm_approve', 'local_tm_certification'))
            . $btn('reject', get_string('bridge_btn_reject', 'local_tm_certification'), 'btn-sm btn-outline-danger',
                ['linkid' => (int)$l->id], get_string('bridge_confirm_reject', 'local_tm_certification')),
        ];
    }
    echo html_writer::table($t);
}
echo html_writer::div(
    html_writer::link(new moodle_url('/local/tm_certification/admin/bridge_log.php'),
        get_string('nav_bridge_log', 'local_tm_certification')),
    'mt-3'
);
echo $OUTPUT->footer();
