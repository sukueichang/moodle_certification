<?php
/**
 * Student session QR self check-in (U06) — requires Moodle login.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/session_manager.php');
require_once(__DIR__ . '/classes/rollcall_manager.php');
require_once(__DIR__ . '/classes/candidate_manager.php');
require_once(__DIR__ . '/classes/dashboard_helper.php');
require_once(__DIR__ . '/classes/permissions_manager.php');

use local_tm_certification\candidate_manager;
use local_tm_certification\dashboard_helper;
use local_tm_certification\permissions_manager;
use local_tm_certification\rollcall_manager;
use local_tm_certification\session_manager;

$sessionid = required_param('sessionid', PARAM_INT);
$token = required_param('t', PARAM_ALPHANUMEXT);
$confirm = optional_param('confirm', 0, PARAM_INT);

$PAGE->set_url(new moodle_url('/local/tm_certification/checkin.php', [
    'sessionid' => $sessionid,
    't' => $token,
]));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('rollcall_checkin_title', 'local_tm_certification'));
$PAGE->set_heading(get_string('rollcall_checkin_title', 'local_tm_certification'));

require_login();
// Shell assets for logged-in users who can view plugin; still allow page if view-gated fails after login.
if (permissions_manager::user_can_view_plugin()) {
    dashboard_helper::prepare_shell_page();
    $useshell = true;
} else {
    $useshell = false;
}

$session = session_manager::get_session($sessionid);
$levels = session_manager::level_options();
$levellabel = $levels[$session->certlevel] ?? $session->certlevel;
$window = rollcall_manager::self_checkin_window($session);
$result = null;

if ($confirm && confirm_sesskey()) {
    $result = rollcall_manager::self_checkin($sessionid, (int)$USER->id, $token);
} else {
    // Preview state without writing.
    if (!rollcall_manager::validate_checkin_token($sessionid, $token)) {
        $result = ['ok' => false, 'code' => 'bad_token', 'status' => null, 'row' => null, 'window' => $window];
    } else {
        $enrol = rollcall_manager::get_active_enrol($sessionid, (int)$USER->id);
        if (!$enrol) {
            $result = ['ok' => false, 'code' => 'not_roster', 'status' => null, 'row' => null, 'window' => $window];
        } else {
            global $DB;
            $existing = $DB->get_record('local_tm_cert_rollcall', [
                'sessionid' => $sessionid,
                'enrolid' => (int)$enrol->id,
            ]);
            if ($existing) {
                $result = [
                    'ok' => true,
                    'code' => 'already',
                    'status' => (string)$existing->status,
                    'row' => $existing,
                    'window' => $window,
                ];
            } else if ($window === rollcall_manager::WINDOW_CLOSED) {
                $result = ['ok' => false, 'code' => 'closed', 'status' => null, 'row' => null, 'window' => $window];
            } else {
                $result = [
                    'ok' => true,
                    'code' => 'ready',
                    'status' => ($window === rollcall_manager::WINDOW_LATE)
                        ? rollcall_manager::STATUS_LATE
                        : rollcall_manager::STATUS_PRESENT,
                    'row' => null,
                    'window' => $window,
                ];
            }
        }
    }
}

$cid = candidate_manager::get_candidate_id((int)$USER->id)
    ?? (candidate_manager::is_candidate_id_format((string)$USER->username) ? (string)$USER->username : '');

$statuslabels = rollcall_manager::status_options();
$willlabel = '';
if (!empty($result['status']) && isset($statuslabels[$result['status']])) {
    $willlabel = $statuslabels[$result['status']];
}

$sessionlead = format_string($session->name) . ' · ' . $levellabel . ' · '
    . userdate((int)$session->starttime, get_string('strftimedatetimeshort', 'langconfig'))
    . ' – '
    . userdate((int)$session->endtime, get_string('strftimetime', 'langconfig'));

echo $OUTPUT->header();
if ($useshell) {
    echo dashboard_helper::open_shell(
        get_string('rollcall_checkin_title', 'local_tm_certification'),
        $sessionlead,
        'home'
    );
}

echo html_writer::start_div($useshell ? 'aicc-panel' : 'tm-cert-dash tm-cert-checkin');
if (!$useshell) {
    echo html_writer::start_div('tm-cert-checkin-card');
    echo html_writer::tag('h2', get_string('rollcall_checkin_title', 'local_tm_certification'));
}

echo html_writer::div(s($sessionlead), $useshell ? 'aicc-panel__intro' : 'tm-cert-checkin-lead');

$code = (string)($result['code'] ?? '');

$statusclass = function(string $mod) use ($useshell): string {
    return $useshell ? ('aicc-checkin-status aicc-checkin-status--' . $mod) : ('tm-cert-checkin-pill ' . $mod);
};

if ($code === 'bad_token') {
    echo html_writer::div(get_string('rollcall_checkin_bad_token', 'local_tm_certification'), $statusclass('dim'));
    echo $useshell
        ? dashboard_helper::render_alert(get_string('rollcall_checkin_bad_token_hint', 'local_tm_certification'), 'error')
        : html_writer::div(get_string('rollcall_checkin_bad_token_hint', 'local_tm_certification'), 'tm-cert-checkin-lead');
} else if ($code === 'not_roster') {
    echo html_writer::div(get_string('rollcall_checkin_not_roster', 'local_tm_certification'), $statusclass('bad'));
    echo html_writer::div(s(fullname($USER)), $useshell ? 'aicc-checkin-who' : 'tm-cert-checkin-who');
    echo $useshell
        ? dashboard_helper::render_alert(get_string('rollcall_checkin_not_roster_hint', 'local_tm_certification'), 'warn')
        : html_writer::div(get_string('rollcall_checkin_not_roster_hint', 'local_tm_certification'), 'tm-cert-checkin-lead');
} else if ($code === 'closed') {
    echo html_writer::div(get_string('rollcall_checkin_closed', 'local_tm_certification'), $statusclass('dim'));
    echo $useshell
        ? dashboard_helper::render_alert(get_string('rollcall_checkin_closed_hint', 'local_tm_certification'), 'warn')
        : html_writer::div(get_string('rollcall_checkin_closed_hint', 'local_tm_certification'), 'tm-cert-checkin-lead');
} else if ($code === 'already' || $code === 'marked') {
    $pillmod = 'ok';
    if ((string)$result['status'] === rollcall_manager::STATUS_LATE) {
        $pillmod = 'late';
    } else if ((string)$result['status'] === rollcall_manager::STATUS_ABSENT) {
        $pillmod = 'bad';
    }
    $title = ($code === 'marked')
        ? get_string('rollcall_checkin_done', 'local_tm_certification')
        : get_string('rollcall_checkin_already', 'local_tm_certification');
    echo html_writer::div($title, $statusclass($pillmod));
    echo html_writer::div(s(fullname($USER)), $useshell ? 'aicc-checkin-who' : 'tm-cert-checkin-who');
    $meta = $willlabel;
    if (!empty($result['row'])) {
        $meta .= ' · ' . rollcall_manager::format_meta_line($result['row']);
    }
    echo html_writer::div(s($meta), $useshell ? 'aicc-checkin-meta' : 'tm-cert-checkin-when');
    echo $useshell
        ? dashboard_helper::render_alert(get_string('rollcall_checkin_done_hint', 'local_tm_certification'), 'ok')
        : html_writer::div(get_string('rollcall_checkin_done_hint', 'local_tm_certification'), 'tm-cert-checkin-lead');
} else if ($code === 'ready') {
    $pillmod = ((string)$result['status'] === rollcall_manager::STATUS_LATE) ? 'late' : 'ok';
    echo html_writer::div(
        get_string('rollcall_checkin_will_be', 'local_tm_certification', $willlabel),
        $statusclass($pillmod)
    );
    echo html_writer::div(
        get_string('rollcall_checkin_now', 'local_tm_certification',
            userdate(time(), get_string('strftimedatetimeshort', 'langconfig'))),
        $useshell ? 'aicc-checkin-meta' : 'tm-cert-checkin-lead'
    );
    echo html_writer::div(s(fullname($USER)), $useshell ? 'aicc-checkin-who' : 'tm-cert-checkin-who');
    $sub = get_string('rollcall_checkin_logged_in', 'local_tm_certification');
    if ($cid !== '') {
        $sub = get_string('candidate_id', 'local_tm_certification') . ' ' . $cid . ' · ' . $sub;
    }
    echo html_writer::div(s($sub), $useshell ? 'aicc-checkin-meta aicc-mono' : 'tm-cert-checkin-when');

    $confirmurl = new moodle_url('/local/tm_certification/checkin.php', [
        'sessionid' => $sessionid,
        't' => $token,
        'confirm' => 1,
        'sesskey' => sesskey(),
    ]);
    echo html_writer::div(
        html_writer::link(
            $confirmurl,
            get_string('rollcall_checkin_confirm', 'local_tm_certification'),
            ['class' => $useshell ? 'aicc-btn aicc-btn--primary' : 'btn btn-primary']
        ),
        $useshell ? 'aicc-page-actions' : ''
    );
}

if (!$useshell) {
    echo html_writer::end_div();
}
echo html_writer::end_div();

if ($useshell) {
    echo html_writer::div(
        html_writer::link(
            new moodle_url('/local/tm_certification/index.php'),
            get_string('nav_dashboard', 'local_tm_certification'),
            ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
        ),
        'aicc-page-actions'
    );
    echo dashboard_helper::close_shell();
}

echo $OUTPUT->footer();
