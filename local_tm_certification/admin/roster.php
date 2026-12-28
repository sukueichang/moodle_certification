<?php
/**
 * Session roster (list + on-site rollcall + cert actions).
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/session_manager.php');
require_once(__DIR__ . '/../classes/enrolment_manager.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');
require_once(__DIR__ . '/../classes/assessment_manager.php');
require_once(__DIR__ . '/../classes/rollcall_manager.php');
require_once(__DIR__ . '/../classes/national_id_manager.php');
require_once(__DIR__ . '/../classes/instructor_cert_helper.php');

use local_tm_certification\assessment_manager;
use local_tm_certification\dashboard_helper;
use local_tm_certification\enrolment_manager;
use local_tm_certification\instructor_cert_helper;
use local_tm_certification\national_id_manager;
use local_tm_certification\permissions_manager;
use local_tm_certification\rollcall_manager;
use local_tm_certification\session_manager;

require_login();
$sessionid = required_param('sessionid', PARAM_INT);
$session = session_manager::get_session($sessionid);
$canaddenrol = session_manager::can_add_examinees($session);

$canmanage = permissions_manager::user_can_manage() || permissions_manager::user_can_approve();
$caninstruct = permissions_manager::user_can_instruct()
    && session_manager::instructor_can_manage_session($session, (int)$USER->id);
if (!$canmanage && !$caninstruct) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/roster.php', ['sessionid' => $sessionid])));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('session_roster', 'local_tm_certification'));
$PAGE->set_heading(format_string($session->name));
dashboard_helper::prepare_shell_page();
$nidjs = __DIR__ . '/../javascript/nid_roster.js';
$PAGE->requires->js(new moodle_url('/local/tm_certification/javascript/nid_roster.js', [
    't' => file_exists($nidjs) ? filemtime($nidjs) : time(),
]));

$cancelid = optional_param('cancelid', 0, PARAM_INT);
$confirmremove = optional_param('confirmremove', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHANUMEXT);
$canremove = $canmanage || $caninstruct;
$rosterurl = dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/roster.php', ['sessionid' => $sessionid]));
$enrolurl = dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/enrol.php', ['sessionid' => $sessionid]));
$dashurl = dashboard_helper::plugin_return_url();
if (!$dashurl) {
    // R09: instructors return to My courses; managers keep Dashboard landing.
    $dashurl = (!$canmanage && permissions_manager::user_can_instruct())
        ? new moodle_url('/local/tm_certification/my_courses.php')
        : dashboard_helper::dashboard_landing_url();
}
$qrurl = dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/rollcall_qr.php', ['sessionid' => $sessionid]));
$certbatchurl = dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/cert_batch.php', ['sessionid' => $sessionid]));

// Staff rollcall mark / mark-all.
if ($action !== '' && confirm_sesskey()) {
    if ($action === 'rollcall') {
        $enrolid = required_param('enrolid', PARAM_INT);
        $status = required_param('status', PARAM_ALPHANUMEXT);
        rollcall_manager::mark($sessionid, $enrolid, $status, (int)$USER->id, rollcall_manager::SOURCE_STAFF);
        redirect($rosterurl);
    }
    if ($action === 'rollcall_all_present') {
        rollcall_manager::mark_all_present($sessionid, (int)$USER->id);
        redirect($rosterurl, get_string('rollcall_all_present_done', 'local_tm_certification'),
            null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($action === 'teach' && $canmanage && instructor_cert_helper::is_instructor_session($session)) {
        $enrolid = required_param('enrolid', PARAM_INT);
        $teachstatus = required_param('teachstatus', PARAM_INT);
        instructor_cert_helper::save_teaching_result($enrolid, $teachstatus);
        redirect($rosterurl, get_string('teach_saved', 'local_tm_certification'),
            null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

// Step 2: confirmed remove.
if ($cancelid && $confirmremove && confirm_sesskey() && $canremove) {
    $assessment = enrolment_manager::assess_roster_removal($cancelid);
    if ((int)$assessment['sessionid'] !== $sessionid) {
        throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
    }
    $result = enrolment_manager::remove_from_roster($cancelid, !empty($assessment['will_delete_user']));
    if (!empty($result['deleted_user'])) {
        $msg = get_string('enrol_removed_deleted_user', 'local_tm_certification', (object)[
            'name' => $assessment['fullname'],
            'username' => $assessment['username'],
        ]);
    } else {
        $msg = get_string('enrol_removed_keep_user', 'local_tm_certification', (object)[
            'name' => $assessment['fullname'],
            'username' => $assessment['username'],
        ]);
        if (!empty($result['released_candidate_id'])) {
            $msg .= ' ' . get_string('enrol_removed_released_id', 'local_tm_certification');
        }
        if (!empty($result['restored_password'])) {
            $msg .= ' ' . get_string('enrol_removed_restored_password', 'local_tm_certification');
        }
    }
    redirect($rosterurl, $msg, null, \core\output\notification::NOTIFY_SUCCESS);
}

// Step 1: confirm page before removing.
if ($cancelid && !$confirmremove && $canremove) {
    $assessment = enrolment_manager::assess_roster_removal($cancelid);
    if ((int)$assessment['sessionid'] !== $sessionid) {
        throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
    }
    echo $OUTPUT->header();
    echo dashboard_helper::open_shell(
        get_string('enrol_remove_confirm_title', 'local_tm_certification'),
        format_string($session->name),
        'sessions'
    );
    $confirmbody = html_writer::tag('p', s(get_string('enrol_remove_user_line', 'local_tm_certification', (object)[
        'name' => $assessment['fullname'],
        'username' => $assessment['username'],
        'email' => $assessment['email'],
    ])));
    if (!empty($assessment['will_delete_user'])) {
        $confirmbody .= dashboard_helper::render_alert(
            get_string('enrol_remove_will_delete', 'local_tm_certification'), 'warn');
    } else {
        $confirmbody .= dashboard_helper::render_alert(
            get_string('enrol_remove_keep_account', 'local_tm_certification'), 'info');
        if (!empty($assessment['will_release_candidate_id'])) {
            $confirmbody .= dashboard_helper::render_alert(
                get_string('enrol_remove_will_release_id', 'local_tm_certification'), 'info');
        }
        if (!empty($assessment['will_restore_password'])) {
            $confirmbody .= dashboard_helper::render_alert(
                get_string('enrol_remove_will_restore_password', 'local_tm_certification'), 'info');
        }
    }
    $yesurl = dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/roster.php', [
        'sessionid' => $sessionid,
        'cancelid' => $cancelid,
        'confirmremove' => 1,
        'sesskey' => sesskey(),
    ]));
    echo dashboard_helper::render_confirm_panel(
        get_string('enrol_remove_confirm_title', 'local_tm_certification'),
        $confirmbody,
        $yesurl,
        $rosterurl,
        get_string('enrol_remove_continue', 'local_tm_certification'),
        get_string('cancel')
    );
    echo dashboard_helper::close_shell();
    echo $OUTPUT->footer();
    exit;
}

$roster = enrolment_manager::get_session_roster($sessionid);
if (instructor_cert_helper::is_instructor_session($session)) {
    foreach ($roster as $rosterrow) {
        instructor_cert_helper::maybe_grant_qualification((int)$rosterrow->id);
    }
}
$rosteruserids = array_map(static function ($row) {
    return (int)$row->userid;
}, $roster);
$nidfilled = national_id_manager::has_value_map($rosteruserids);
$nidedit = national_id_manager::can_edit_map($rosteruserids);
$rollmap = rollcall_manager::get_map_for_session($sessionid);
$rollcounts = rollcall_manager::count_for_roster($sessionid, $roster);
$levels = session_manager::level_options();
$statuslabels = rollcall_manager::status_options();
$ended = session_manager::is_ended($session);
$count = count($roster);

$venue = '';
if (!empty($session->venuename) || !empty($session->venuecode)) {
    $venue = trim((string)($session->venuecode ?? '') . ' ' . (string)($session->venuename ?? ''));
} else if (!empty($session->venue)) {
    $venue = (string)$session->venue;
}

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('session_roster', 'local_tm_certification'),
    format_string($session->name),
    'sessions'
);

echo html_writer::start_div('aicc-panel');
echo html_writer::start_div('tm-cert-facts');
echo dashboard_helper::render_pill([
    'label' => $levels[$session->certlevel] ?? $session->certlevel,
    'mod' => '',
]);
echo dashboard_helper::render_pill([
    'label' => session_manager::format_period((int)$session->starttime, (int)$session->endtime),
    'mod' => '',
]);
if ($venue !== '') {
    echo dashboard_helper::render_pill(['label' => $venue, 'mod' => '']);
}
echo dashboard_helper::render_pill([
    'label' => get_string('dash_session_people', 'local_tm_certification', $count),
    'mod' => '',
]);
echo dashboard_helper::session_status_pill($session);
echo html_writer::end_div();

echo html_writer::start_div('aicc-page-actions');
if ($canaddenrol) {
    echo html_writer::link($enrolurl, get_string('dash_action_temp_enrol', 'local_tm_certification'),
        ['class' => 'aicc-btn aicc-btn--primary']);
}
echo html_writer::link(
    dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/practical_scores.php', ['sessionid' => $sessionid])),
    get_string('dash_action_practical', 'local_tm_certification'),
    ['class' => 'aicc-btn aicc-btn--ghost']
);
echo html_writer::link($qrurl, get_string('rollcall_qr_title', 'local_tm_certification'),
    ['class' => 'aicc-btn aicc-btn--ghost']);
echo html_writer::link($certbatchurl, get_string('cert_batch_session_title', 'local_tm_certification'),
    ['class' => 'aicc-btn aicc-btn--ghost']);
echo html_writer::link($dashurl, get_string('roster_back', 'local_tm_certification'),
    ['class' => 'aicc-btn aicc-btn--ghost']);
echo html_writer::end_div();
echo html_writer::end_div();

echo html_writer::start_div('aicc-panel');
echo html_writer::tag('h2', get_string('session_roster', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
echo html_writer::start_div('aicc-ops-row');
if (!empty($roster)) {
    echo dashboard_helper::render_pill([
        'label' => get_string('rollcall_count_present', 'local_tm_certification', $rollcounts['present']),
        'mod' => 'ok',
    ]);
    echo dashboard_helper::render_pill([
        'label' => get_string('rollcall_count_late', 'local_tm_certification', $rollcounts['late']),
        'mod' => 'late',
    ]);
    echo dashboard_helper::render_pill([
        'label' => get_string('rollcall_count_absent', 'local_tm_certification', $rollcounts['absent']),
        'mod' => 'bad',
    ]);
    echo dashboard_helper::render_pill([
        'label' => get_string('rollcall_count_unknown', 'local_tm_certification', $rollcounts['unknown']),
        'mod' => 'dim',
    ]);
    echo html_writer::link($qrurl, get_string('rollcall_qr_title', 'local_tm_certification'),
        ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']);
    echo html_writer::link(
        dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/roster.php', [
            'sessionid' => $sessionid,
            'action' => 'rollcall_all_present',
            'sesskey' => sesskey(),
        ])),
        get_string('rollcall_all_present', 'local_tm_certification'),
        ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
    );
    echo html_writer::link(
        new moodle_url('/local/tm_certification/admin/roster_export.php', ['sessionid' => $sessionid]),
        get_string('roster_export_login_csv', 'local_tm_certification'),
        ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
    );
    echo html_writer::link($certbatchurl, get_string('cert_batch_session_title', 'local_tm_certification'),
        ['class' => 'aicc-btn aicc-btn--primary aicc-btn--sm']);
}
echo html_writer::end_div();

if (empty($roster)) {
    // R16: empty state has no second「新增學員」— keep only the top page-actions entry.
    echo dashboard_helper::render_empty_state(
        get_string('enrol_empty_title', 'local_tm_certification') . ' — '
        . get_string('enrol_empty', 'local_tm_certification')
    );
} else {
    $rostertable = new html_table();
    $rostertable->attributes['class'] = 'aicc-table aicc-table--dense aicc-roster-table';
    $rostertable->head = [
        get_string('fullname'),
        get_string('candidate_id', 'local_tm_certification'),
        get_string('nationalid_field_name', 'local_tm_certification'),
        get_string('roster_col_institution', 'local_tm_certification'),
        get_string('email'),
        get_string('rollcall_col', 'local_tm_certification'),
        get_string('cert_col_pass', 'local_tm_certification'),
        get_string('cert_batch_col_action', 'local_tm_certification'),
    ];
    $isinstructorcert = instructor_cert_helper::is_instructor_session($session);
    if ($isinstructorcert) {
        array_splice($rostertable->head, 7, 0, [get_string('teach_col', 'local_tm_certification')]);
    }
    foreach ($roster as $row) {
        $ev = assessment_manager::evaluate_overall((int)$row->id);
        if ($ev['overall'] === true) {
            $passpill = dashboard_helper::render_pill([
                'label' => get_string('cert_pass_ok', 'local_tm_certification'),
                'mod' => 'ok',
            ]);
        } else if ($ev['overall'] === false) {
            $passpill = dashboard_helper::render_pill([
                'label' => get_string('cert_pass_fail', 'local_tm_certification'),
                'mod' => 'bad',
            ]);
        } else {
            $passpill = dashboard_helper::render_pill([
                'label' => get_string('cert_pass_pending', 'local_tm_certification'),
                'mod' => 'dim',
            ]);
        }

        $eid = (int)$row->id;
        $rc = $rollmap[$eid] ?? null;
        $cur = $rc ? (string)$rc->status : '';
        $toggle = html_writer::start_div('tm-cert-rc-status');
        $toggle .= html_writer::start_div('tm-cert-rc-toggle', [
            'role' => 'group',
            'aria-label' => get_string('rollcall_col', 'local_tm_certification'),
        ]);
        foreach ([
            rollcall_manager::STATUS_PRESENT => 'on-present',
            rollcall_manager::STATUS_LATE => 'on-late',
            rollcall_manager::STATUS_ABSENT => 'on-absent',
        ] as $st => $onclass) {
            $markurl = dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/roster.php', [
                'sessionid' => $sessionid,
                'action' => 'rollcall',
                'enrolid' => $eid,
                'status' => $st,
                'sesskey' => sesskey(),
            ]));
            $cls = 'tm-cert-rc-btn' . ($cur === $st ? ' ' . $onclass : '');
            $toggle .= html_writer::link($markurl, $statuslabels[$st], ['class' => $cls]);
        }
        $toggle .= html_writer::end_div();
        $toggle .= html_writer::span(rollcall_manager::format_meta_line($rc), 'tm-cert-rc-meta');
        $toggle .= html_writer::end_div();

        $ops = [];
        if ($ev['overall'] === true) {
            $ops[] = html_writer::link(
                new moodle_url('/local/tm_certification/admin/cert_download.php', [
                    'sessionid' => $sessionid,
                    'enrolid' => $eid,
                    'sesskey' => sesskey(),
                ]),
                get_string('cert_download_one', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--primary aicc-btn--sm']
            );
        }
        if ($canremove && !$ended) {
            $ops[] = html_writer::link(
                dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/roster.php', [
                    'sessionid' => $sessionid,
                    'cancelid' => $row->id,
                ])),
                get_string('enrol_cancel', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--warn aicc-btn--sm']
            );
        }

        $uid = (int)$row->userid;
        $filled = !empty($nidfilled[$uid]);
        $statushtml = html_writer::span(
            get_string($filled ? 'nationalid_roster_status_filled' : 'nationalid_roster_status_missing', 'local_tm_certification'),
            'aicc-nid-status' . ($filled ? ' is-filled' : ' is-missing')
        );
        if (!empty($nidedit[$uid])) {
            $statushtml .= ' ' . html_writer::tag('button', get_string('nationalid_roster_backfill', 'local_tm_certification'), [
                'type' => 'button',
                'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm aicc-nid-open',
                'data-userid' => $uid,
                'data-name' => fullname($row),
                'data-candidate' => (string)($row->candidateid ?? ''),
            ]);
        }
        $institution = trim((string)($row->institution ?? ''));
        if ($institution === '') {
            $institution = '—';
        }

        $cellname = new html_table_cell(fullname($row));
        $cellname->attributes['data-label'] = get_string('fullname');
        $cellcid = new html_table_cell(s((string)($row->candidateid ?? '')));
        $cellcid->attributes['class'] = 'tm-cert-id';
        $cellcid->attributes['data-label'] = get_string('candidate_id', 'local_tm_certification');
        $cellnid = new html_table_cell($statushtml);
        $cellnid->attributes['class'] = 'aicc-nid-cell';
        $cellnid->attributes['data-label'] = get_string('nationalid_field_name', 'local_tm_certification');
        $cellinst = new html_table_cell(s($institution));
        $cellinst->attributes['data-label'] = get_string('roster_col_institution', 'local_tm_certification');
        $cellmail = new html_table_cell(s($row->email));
        $cellmail->attributes['class'] = 'tm-cert-muted';
        $cellmail->attributes['data-label'] = get_string('email');
        $cellrc = new html_table_cell($toggle);
        $cellrc->attributes['class'] = 'tm-cert-rc-cell';
        $cellrc->attributes['data-label'] = get_string('rollcall_col', 'local_tm_certification');
        $cellpass = new html_table_cell($passpill);
        $cellpass->attributes['data-label'] = get_string('cert_col_pass', 'local_tm_certification');
        $cellops = new html_table_cell(html_writer::div($ops ? implode(' ', $ops) : '—', 'aicc-ops-row'));
        $cellops->attributes['data-label'] = get_string('cert_batch_col_action', 'local_tm_certification');
        $rowcells = [
            $cellname,
            $cellcid,
            $cellnid,
            $cellinst,
            $cellmail,
            $cellrc,
            $cellpass,
        ];
        if (!empty($isinstructorcert)) {
            $teach = (int)($row->teachstatus ?? 0);
            $teachhtml = '';
            if ($canmanage) {
                foreach ([
                    instructor_cert_helper::TEACH_PENDING => 'teach_pending',
                    instructor_cert_helper::TEACH_PASS => 'teach_pass',
                    instructor_cert_helper::TEACH_FAIL => 'teach_fail',
                ] as $st => $key) {
                    $url = dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/roster.php', [
                        'sessionid' => $sessionid,
                        'action' => 'teach',
                        'enrolid' => $eid,
                        'teachstatus' => $st,
                        'sesskey' => sesskey(),
                    ]));
                    $cls = 'aicc-btn aicc-btn--sm ' . ($teach === $st ? 'aicc-btn--primary' : 'aicc-btn--ghost');
                    $teachhtml .= html_writer::link($url, get_string($key, 'local_tm_certification'), ['class' => $cls]) . ' ';
                }
            } else {
                $map = [
                    instructor_cert_helper::TEACH_PASS => 'teach_pass',
                    instructor_cert_helper::TEACH_FAIL => 'teach_fail',
                ];
                $teachhtml = get_string($map[$teach] ?? 'teach_pending', 'local_tm_certification');
            }
            $cellteach = new html_table_cell($teachhtml);
            $cellteach->attributes['data-label'] = get_string('teach_col', 'local_tm_certification');
            $rowcells[] = $cellteach;
        }
        $rowcells[] = $cellops;
        $rostertable->data[] = new html_table_row($rowcells);
    }
    echo dashboard_helper::render_data_table($rostertable);
}

echo html_writer::end_div();
echo dashboard_helper::close_shell();

echo html_writer::start_div('aicc-nid-modal', [
    'id' => 'aicc-nid-modal',
    'hidden' => 'hidden',
    'role' => 'dialog',
    'aria-modal' => 'true',
    'aria-labelledby' => 'aicc-nid-title',
]);
echo html_writer::start_div('aicc-nid-modal__panel');
echo html_writer::tag('h2', get_string('nationalid_roster_backfill', 'local_tm_certification'), [
    'id' => 'aicc-nid-title',
    'class' => 'aicc-nid-modal__title',
]);
echo html_writer::div('', 'aicc-alert aicc-alert--error', ['id' => 'aicc-nid-error', 'hidden' => 'hidden']);

echo html_writer::start_div('aicc-nid-step', ['id' => 'aicc-nid-step-input']);
echo html_writer::div(
    html_writer::span(get_string('fullname') . '：', 'aicc-nid-label')
    . html_writer::span('', 'aicc-nid-value', ['id' => 'aicc-nid-name']),
    'aicc-nid-row'
);
echo html_writer::div(
    html_writer::span(get_string('candidate_id', 'local_tm_certification') . '：', 'aicc-nid-label')
    . html_writer::span('', 'aicc-nid-value', ['id' => 'aicc-nid-candidate']),
    'aicc-nid-row'
);
echo html_writer::start_div('aicc-field');
echo html_writer::tag('label', get_string('nationalid_field_name', 'local_tm_certification'), ['for' => 'aicc-nid-input']);
echo html_writer::empty_tag('input', [
    'type' => 'text',
    'id' => 'aicc-nid-input',
    'name' => 'nationalid',
    'maxlength' => 10,
    'autocomplete' => 'off',
    'class' => 'aicc-input',
    'placeholder' => get_string('nationalid_roster_placeholder', 'local_tm_certification'),
]);
echo html_writer::end_div();
echo html_writer::start_div('aicc-page-actions');
echo html_writer::tag('button', get_string('nationalid_roster_preview', 'local_tm_certification'), [
    'type' => 'button',
    'class' => 'aicc-btn aicc-btn--primary',
    'id' => 'aicc-nid-preview',
]);
echo html_writer::tag('button', get_string('cancel'), [
    'type' => 'button',
    'class' => 'aicc-btn aicc-btn--ghost',
    'data-aicc-nid-close' => '1',
]);
echo html_writer::end_div();
echo html_writer::end_div();

echo html_writer::start_div('aicc-nid-step', ['id' => 'aicc-nid-step-preview', 'hidden' => 'hidden']);
echo html_writer::div('', 'aicc-nid-preview-msg', ['id' => 'aicc-nid-preview-msg']);
echo html_writer::div(
    html_writer::span(get_string('fullname') . '：', 'aicc-nid-label')
    . html_writer::span('', 'aicc-nid-value', ['id' => 'aicc-nid-preview-name']),
    'aicc-nid-row'
);
echo html_writer::div(
    html_writer::span(get_string('candidate_id', 'local_tm_certification') . '：', 'aicc-nid-label')
    . html_writer::span('', 'aicc-nid-value', ['id' => 'aicc-nid-preview-candidate']),
    'aicc-nid-row'
);
echo html_writer::div(
    html_writer::span(get_string('nationalid_field_name', 'local_tm_certification') . '：', 'aicc-nid-label')
    . html_writer::span('', 'aicc-nid-value', ['id' => 'aicc-nid-preview-value']),
    'aicc-nid-row'
);
echo html_writer::start_div('aicc-page-actions');
echo html_writer::tag('button', get_string('nationalid_roster_confirm', 'local_tm_certification'), [
    'type' => 'button',
    'class' => 'aicc-btn aicc-btn--primary',
    'id' => 'aicc-nid-save',
]);
echo html_writer::tag('button', get_string('nationalid_roster_back', 'local_tm_certification'), [
    'type' => 'button',
    'class' => 'aicc-btn aicc-btn--ghost',
    'id' => 'aicc-nid-back',
]);
echo html_writer::tag('button', get_string('cancel'), [
    'type' => 'button',
    'class' => 'aicc-btn aicc-btn--ghost',
    'data-aicc-nid-close' => '1',
]);
echo html_writer::end_div();
echo html_writer::end_div();

echo html_writer::end_div();
echo html_writer::end_div();

$nidcfg = [
    'ajaxurl' => (new moodle_url('/local/tm_certification/admin/nid_roster_ajax.php'))->out(false),
    'sesskey' => sesskey(),
    'sessionid' => $sessionid,
    'strError' => get_string('nationalid_roster_error', 'local_tm_certification'),
    'strExpired' => get_string('nationalid_roster_preview_expired', 'local_tm_certification'),
    'strFilled' => get_string('nationalid_roster_status_filled', 'local_tm_certification'),
];
$PAGE->requires->js_init_code(
    'if (window.AICC_NID_ROSTER) { window.AICC_NID_ROSTER.init(' . json_encode($nidcfg) . '); }'
);

echo $OUTPUT->footer();
