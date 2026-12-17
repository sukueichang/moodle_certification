<?php
/**
 * List certification sessions (admin / approve).
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/session_manager.php');
require_once(__DIR__ . '/../classes/session_delete_service.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');
require_once(__DIR__ . '/../classes/dashboard_date_filter.php');
require_once(__DIR__ . '/../classes/r02_admin_stats.php');

use local_tm_certification\dashboard_date_filter;
use local_tm_certification\dashboard_helper;
use local_tm_certification\permissions_manager;
use local_tm_certification\r02_admin_stats;
use local_tm_certification\session_delete_service;
use local_tm_certification\session_manager;

require_login();
global $DB;
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/sessions.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('nav_sessions', 'local_tm_certification'));
$PAGE->set_heading(get_string('nav_sessions', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();

$canmanage = permissions_manager::user_can_manage();
$canapprove = permissions_manager::user_can_approve();
if (!$canmanage && !$canapprove) {
    permissions_manager::require_view_access();
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$action = optional_param('action', '', PARAM_ALPHA);
$sessionid = optional_param('id', 0, PARAM_INT);
if ($sessionid && confirm_sesskey()) {
    if ($action === 'end' || $action === 'close') {
        session_manager::end_session($sessionid);
        redirect($PAGE->url, get_string('session_ended', 'local_tm_certification'), null,
            \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($action === 'reopen' && $canmanage) {
        session_manager::reopen_session($sessionid);
        redirect($PAGE->url, get_string('session_reopened', 'local_tm_certification'), null,
            \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($action === 'delete') {
        // 0.26.8: legacy GET delete is hard-denied (shared cert gates live on delete_session.php).
        throw new moodle_exception('session_delete_legacy_denied', 'local_tm_certification');
    }
}

$datefilter = dashboard_date_filter::from_request();
$sq = trim(optional_param('q', '', PARAM_TEXT));
$slevel = optional_param('level', '', PARAM_ALPHANUMEXT);
$sstatus = optional_param('status', '', PARAM_ALPHA);
if ($sstatus !== 'open' && $sstatus !== 'ended') {
    $sstatus = '';
}
$statscope = optional_param('stats', 0, PARAM_INT) ? 1 : 0;
$levels = session_manager::level_options();
if ($slevel !== '' && !array_key_exists($slevel, $levels)) {
    $slevel = '';
}
$sessionrows = r02_admin_stats::session_rows($sq, $datefilter['fromts'], $datefilter['tots'], $slevel, $sstatus, (bool)$statscope);
$sessionids = [];
foreach ($sessionrows as $sessionrow) {
    $sessionids[(int)$sessionrow['id']] = true;
}
$sessions = [];
foreach (session_manager::get_sessions() as $session) {
    if (isset($sessionids[(int)$session->id])) {
        $sessions[] = $session;
    }
}

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('nav_sessions', 'local_tm_certification'),
    get_string('session_list_hint', 'local_tm_certification'),
    'sessions'
);
echo html_writer::start_div('aicc-panel');
$sessionhidden = array_merge(
    ['q' => $sq, 'level' => $slevel, 'status' => $sstatus, 'stats' => $statscope],
    dashboard_date_filter::url_params($datefilter, false)
);
echo dashboard_date_filter::render_form($PAGE->url, $datefilter, [
    'q' => $sq,
    'level' => $slevel,
    'status' => $sstatus,
    'stats' => $statscope,
]);
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $PAGE->url->out(false)]);
foreach (dashboard_date_filter::url_params($datefilter, false) as $name => $value) {
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
}
if ($statscope) {
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'stats', 'value' => 1]);
}
echo html_writer::empty_tag('input', [
    'type' => 'text',
    'name' => 'q',
    'value' => $sq,
    'placeholder' => get_string('dash_admin_search_session', 'local_tm_certification'),
    'class' => 'form-control',
]);
echo html_writer::select($levels, 'level', $slevel, ['' => get_string('all')], ['class' => 'custom-select']);
echo html_writer::select([
    'open' => get_string('session_status_open', 'local_tm_certification'),
    'ended' => get_string('session_status_ended', 'local_tm_certification'),
], 'status', $sstatus, ['' => get_string('all')], ['class' => 'custom-select']);
echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('search'), 'class' => 'aicc-btn aicc-btn--primary']);
echo html_writer::link(new moodle_url('/local/tm_certification/admin/sessions.php'), get_string('dash_filter_clear', 'local_tm_certification'), ['class' => 'aicc-btn aicc-btn--ghost']);
if ($canmanage) {
    echo html_writer::link(
        new moodle_url('/local/tm_certification/admin/stats_export.php', array_merge(['kind' => 'sessions'], $sessionhidden)),
        get_string('dash_stat_export_xlsx', 'local_tm_certification'),
        ['class' => 'aicc-btn aicc-btn--ghost']
    );
}
echo html_writer::end_tag('form');
echo html_writer::div(
    html_writer::link(
        new moodle_url('/local/tm_certification/admin/edit_session.php'),
        get_string('session_create', 'local_tm_certification'),
        ['class' => 'aicc-btn aicc-btn--primary']
    ),
    'aicc-page-actions'
);

$table = new html_table();
$table->attributes['class'] = 'aicc-table';
$table->head = [
    get_string('session_name', 'local_tm_certification'),
    get_string('session_level', 'local_tm_certification'),
    get_string('session_time', 'local_tm_certification'),
    get_string('session_venue', 'local_tm_certification'),
    get_string('session_enrol_count', 'local_tm_certification'),
    get_string('session_status', 'local_tm_certification'),
    get_string('actions'),
];
$table->data = [];

foreach ($sessions as $s) {
    $ended = session_manager::is_ended($s);
    $statuslabel = session_manager::status_label($s);
    $time = userdate((int)$s->starttime, get_string('strftimedatetimeshort', 'langconfig'))
        . ' - '
        . userdate((int)$s->endtime, get_string('strftimetime', 'langconfig'));
    $actions = html_writer::link(
        new moodle_url('/local/tm_certification/admin/edit_session.php', ['id' => $s->id]),
        get_string('edit'),
        ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
    );
    $actions .= ' ' . html_writer::link(
        new moodle_url('/local/tm_certification/admin/roster.php', ['sessionid' => $s->id]),
        get_string('session_roster', 'local_tm_certification'),
        ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
    );
    if (!$ended) {
        $actions .= ' ' . html_writer::link(
            new moodle_url('/local/tm_certification/admin/sessions.php', [
                'action' => 'end',
                'id' => $s->id,
                'sesskey' => sesskey(),
            ]),
            get_string('session_close', 'local_tm_certification'),
            ['class' => 'aicc-btn aicc-btn--warn aicc-btn--sm']
        );
    } else if ($canmanage) {
        $actions .= ' ' . html_writer::link(
            new moodle_url('/local/tm_certification/admin/sessions.php', [
                'action' => 'reopen',
                'id' => $s->id,
                'sesskey' => sesskey(),
            ]),
            get_string('session_reopen', 'local_tm_certification'),
            ['class' => 'aicc-btn aicc-btn--primary aicc-btn--sm']
        );
    }
    if ($canmanage) {
        $actions .= ' ' . html_writer::link(
            new moodle_url('/local/tm_certification/admin/delete_session.php', [
                'id' => $s->id,
            ]),
            get_string('session_delete', 'local_tm_certification'),
            ['class' => 'aicc-btn aicc-btn--warn aicc-btn--sm']
        );
    }
    $venue = (string)$s->venue;
    if (!empty($s->venuename)) {
        $code = trim((string)($s->venuecode ?? ''));
        $venue = $code !== '' ? ($code . ' - ' . (string)$s->venuename) : (string)$s->venuename;
    }
    $table->data[] = [
        format_string($s->name),
        $levels[$s->certlevel] ?? s($s->certlevel),
        $time,
        s($venue),
        session_manager::count_enrols((int)$s->id),
        $statuslabel,
        $actions,
    ];
}

if (empty($sessions)) {
    echo dashboard_helper::render_empty_state(get_string('session_empty', 'local_tm_certification'));
} else {
    echo dashboard_helper::render_data_table($table);
}
echo html_writer::end_div();

// R18: delete audit log (survives deleted sessions). Managers only.
if ($canmanage && $DB->get_manager()->table_exists('local_tm_cert_sessdellog')) {
    echo html_writer::start_div('aicc-panel');
    echo html_writer::tag('h2', get_string('session_delete_log_heading', 'local_tm_certification'), [
        'class' => 'aicc-panel__title',
    ]);
    // Fetch enough raw rows so collapsing pending+success still fills ~50 display ops.
    $logs = $DB->get_records('local_tm_cert_sessdellog', null, 'timecreated DESC, id DESC', '*', 0, 120);
    if (empty($logs)) {
        echo html_writer::div(get_string('session_delete_log_empty', 'local_tm_certification'), 'tm-cert-hint-line');
    } else {
        $displaylogs = session_delete_service::collapse_audit_logs_for_display($logs);
        $displaylogs = array_slice($displaylogs, 0, 50);
        $logtable = new html_table();
        $logtable->attributes['class'] = 'aicc-table aicc-table--dense';
        $logtable->head = [
            get_string('session_delete_log_when', 'local_tm_certification'),
            get_string('session_delete_log_actor', 'local_tm_certification'),
            get_string('session_delete_log_session', 'local_tm_certification'),
            get_string('session_delete_log_enrols', 'local_tm_certification'),
            get_string('session_delete_log_outcome', 'local_tm_certification'),
            get_string('session_delete_log_summary', 'local_tm_certification'),
        ];
        foreach ($displaylogs as $log) {
            $actorlabel = trim((string)($log->actorusername ?? ''));
            $actorid = (int)($log->actorid ?? 0);
            if ($actorid > 0) {
                $actoruser = $DB->get_record('user', ['id' => $actorid, 'deleted' => 0], 'id, username');
                if ($actoruser && trim((string)$actoruser->username) !== '') {
                    $actorlabel = (string)$actoruser->username;
                }
            }
            $sessionlabel = '#' . (int)$log->sessionid;
            $sname = trim((string)($log->sessionname ?? ''));
            if ($sname !== '') {
                $sessionlabel .= ' ' . $sname;
            }
            $logtable->data[] = [
                userdate((int)$log->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
                s($actorlabel),
                s($sessionlabel),
                (int)$log->enrolcount,
                s(session_delete_service::format_log_outcome_label((string)$log->outcome)),
                s(session_delete_service::format_log_summary($log)),
            ];
        }
        echo dashboard_helper::render_data_table($logtable);
    }
    echo html_writer::end_div();
}

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
