<?php
/**
 * Add examinees to a session (single with preview + CSV batch).
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/formslib.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/session_manager.php');
require_once(__DIR__ . '/../classes/enrolment_manager.php');
require_once(__DIR__ . '/../classes/batch_helper.php');
require_once(__DIR__ . '/../classes/candidate_manager.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');
require_once(__DIR__ . '/../classes/prerequisite_helper.php');
require_once(__DIR__ . '/../classes/national_id_helper.php');
require_once(__DIR__ . '/../classes/instructor_cert_helper.php');

use local_tm_certification\batch_helper;
use local_tm_certification\candidate_manager;
use local_tm_certification\dashboard_helper;
use local_tm_certification\national_id_helper;
use local_tm_certification\permissions_manager;
use local_tm_certification\prerequisite_helper;
use local_tm_certification\instructor_cert_helper;
use local_tm_certification\session_manager;

require_login();
$sessionid = required_param('sessionid', PARAM_INT);
$session = session_manager::get_session($sessionid);
$effectivecourseid = session_manager::resolve_courseid($session, true);
$canaddenrol = session_manager::can_add_examinees($session);

$canmanage = permissions_manager::user_can_manage() || permissions_manager::user_can_approve();
$caninstruct = permissions_manager::user_can_instruct()
    && session_manager::instructor_can_manage_session($session, (int)$USER->id);
if (!$canmanage && !$caninstruct) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$rosterurl = dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/roster.php', ['sessionid' => $sessionid]));
$enrolurl = dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/enrol.php', ['sessionid' => $sessionid]));

if (!$canaddenrol) {
    redirect($rosterurl, get_string('error_session_ended_no_enrol', 'local_tm_certification'),
        null, \core\output\notification::NOTIFY_ERROR);
}

$mode = optional_param('mode', 'single', PARAM_ALPHA);
if ($mode !== 'batch') {
    $mode = 'single';
}
$batchaction = optional_param('batchaction', '', PARAM_ALPHA);

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/enrol.php', [
    'sessionid' => $sessionid,
    'mode' => $mode,
])));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('enrol_add_heading', 'local_tm_certification'));
$PAGE->set_heading(get_string('enrol_add_heading', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();

/**
 * Store preview rows and return token.
 *
 * @param array $preview from batch_helper::preview_rows
 */
$store_batch_preview = static function(array $preview, string $sourcemode) use ($sessionid): string {
    global $SESSION;
    $batchtoken = random_string(16);
    $SESSION->{'tm_cert_batch_' . $batchtoken} = [
        'sessionid' => $sessionid,
        'items' => $preview['items'],
        'mode' => $sourcemode,
        'time' => time(),
    ];
    return $batchtoken;
};

// Confirm commit of previewed single / CSV batch.
if ($batchaction === 'confirm' && confirm_sesskey()) {
    $token = required_param('batchtoken', PARAM_ALPHANUMEXT);
    $key = 'tm_cert_batch_' . $token;
    if (empty($SESSION->$key) || (int)($SESSION->$key['sessionid'] ?? 0) !== $sessionid) {
        redirect($enrolurl, get_string('error_batch_preview_expired', 'local_tm_certification'), null,
            \core\output\notification::NOTIFY_ERROR);
    }
    $items = $SESSION->$key['items'];
    $sourcemode = (string)($SESSION->$key['mode'] ?? 'batch');
    unset($SESSION->$key);
    $result = batch_helper::commit_to_session($sessionid, $items, (int)$USER->id);

    if ($sourcemode === 'single' && (int)$result['ok'] === 1) {
        $detail = null;
        foreach ($result['details'] as $d) {
            if (!empty($d['ok'])) {
                $detail = $d;
                break;
            }
        }
        $email = (string)($detail['email'] ?? '');
        if (!empty($detail['created'])) {
            $msg = get_string('enrol_added_created', 'local_tm_certification', $email);
        } else if (!empty($detail['initial_password'])) {
            $msg = get_string('enrol_added_linked', 'local_tm_certification', $email);
        } else if (instructor_cert_helper::is_instructor_session($session)) {
            $msg = get_string('enrol_added_linked_keep_password', 'local_tm_certification', $email);
        } else {
            $msg = get_string('enrol_added_linked_keep_auth', 'local_tm_certification', $email);
        }
        if (!empty($detail['candidateid'])) {
            $msg .= ' ' . get_string('enrol_candidate_id', 'local_tm_certification', $detail['candidateid']);
        }
        if (!empty($detail['initial_password'])) {
            $msg .= ' ' . get_string('enrol_initial_password', 'local_tm_certification', $detail['initial_password']);
        }
        $nidstatus = (string)($detail['nationalid_status'] ?? batch_helper::NID_STATUS_EMPTY);
        $niderror = (string)($detail['nationalid_error'] ?? '');
        $notifytype = \core\output\notification::NOTIFY_SUCCESS;
        if ($nidstatus === batch_helper::NID_STATUS_WRITTEN) {
            $msg .= ' ' . get_string('enrol_nid_result_written', 'local_tm_certification');
        } else if ($nidstatus === batch_helper::NID_STATUS_SAME) {
            $msg .= ' ' . get_string('enrol_nid_result_same', 'local_tm_certification');
        } else if ($niderror !== '') {
            $msg .= ' ' . get_string('enrol_nid_result_failed', 'local_tm_certification', $niderror);
            $notifytype = \core\output\notification::NOTIFY_WARNING;
        }
        redirect($rosterurl, $msg, null, $notifytype);
    }

    $msg = get_string('batch_commit_result', 'local_tm_certification', (object)[
        'ok' => $result['ok'],
        'failed' => $result['failed'],
    ]);
    if (!empty($result['skipped'])) {
        $msg .= ' ' . get_string('batch_commit_skipped', 'local_tm_certification', $result['skipped']);
    }
    $nidtotal = (int)($result['nid_written'] ?? 0) + (int)($result['nid_same'] ?? 0) + (int)($result['nid_failed'] ?? 0);
    if ($nidtotal > 0) {
        $msg .= ' ' . get_string('batch_commit_nid_summary', 'local_tm_certification', (object)[
            'written' => (int)($result['nid_written'] ?? 0),
            'same' => (int)($result['nid_same'] ?? 0),
            'failed' => (int)($result['nid_failed'] ?? 0),
        ]);
    }
    if ((int)$result['ok'] > 0) {
        $gotpassword = false;
        foreach ($result['details'] as $detail) {
            if (!empty($detail['ok']) && !empty($detail['initial_password'])) {
                $gotpassword = true;
                $msg .= ' ' . get_string('batch_commit_passwords_note', 'local_tm_certification');
                $msg .= ' ' . get_string('enrol_initial_password', 'local_tm_certification', $detail['initial_password']);
                if ((int)$result['ok'] > 1) {
                    $msg .= ' ' . get_string('batch_commit_password_more', 'local_tm_certification',
                        (int)$result['ok'] - 1);
                }
                break;
            }
        }
        if (!$gotpassword) {
            $msg .= ' ' . get_string('batch_commit_keep_auth_note', 'local_tm_certification');
        }
    }
    if (!empty($result['details'])) {
        $shown = 0;
        foreach ($result['details'] as $detail) {
            $rowerror = '';
            if (empty($detail['ok']) && !empty($detail['error'])) {
                $rowerror = (string)$detail['error'];
            } else if (!empty($detail['nationalid_error'])) {
                $rowerror = (string)$detail['nationalid_error'];
            }
            if ($rowerror !== '') {
                $msg .= ' ' . get_string('batch_commit_first_error', 'local_tm_certification', (object)[
                    'email' => (string)($detail['email'] ?? ''),
                    'error' => $rowerror,
                ]);
                $shown++;
                if ($shown >= 3) {
                    break;
                }
            }
        }
    }
    $hasissues = ($result['failed'] > 0 || !empty($result['nid_failed']) || !empty($result['warnings']) || $result['ok'] === 0);
    redirect($rosterurl, $msg, null, $hasissues
        ? \core\output\notification::NOTIFY_WARNING
        : \core\output\notification::NOTIFY_SUCCESS);
}

if ($batchaction === 'cancelpreview' && confirm_sesskey()) {
    $token = required_param('batchtoken', PARAM_ALPHANUMEXT);
    $key = 'tm_cert_batch_' . $token;
    $backmode = 'batch';
    if (!empty($SESSION->$key['mode']) && in_array($SESSION->$key['mode'], ['single', 'batch'], true)) {
        $backmode = $SESSION->$key['mode'];
    }
    unset($SESSION->$key);
    redirect(dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/enrol.php', [
        'sessionid' => $sessionid,
        'mode' => $backmode,
    ])));
}

class local_tm_certification_add_examinee_form extends moodleform {
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'sessionid');
        $mform->setType('sessionid', PARAM_INT);
        $mform->addElement('hidden', 'mode', 'single');
        $mform->setType('mode', PARAM_ALPHA);
        $mform->addElement('hidden', 'batchaction', 'preview');
        $mform->setType('batchaction', PARAM_ALPHA);

        $mform->addElement('text', 'email', get_string('email'), ['size' => 40]);
        $mform->setType('email', PARAM_EMAIL);
        $mform->addRule('email', null, 'required', null, 'client');

        $mform->addElement('text', 'firstname', get_string('firstname'), ['size' => 20]);
        $mform->setType('firstname', PARAM_TEXT);
        $mform->addRule('firstname', null, 'required', null, 'client');

        $mform->addElement('text', 'lastname', get_string('lastname'), ['size' => 20]);
        $mform->setType('lastname', PARAM_TEXT);
        $mform->addRule('lastname', null, 'required', null, 'client');

        $mform->addElement('text', 'institution', get_string('institution'), ['size' => 40]);
        $mform->setType('institution', PARAM_TEXT);

        $mform->addElement('text', 'department', get_string('department'), ['size' => 40]);
        $mform->setType('department', PARAM_TEXT);
        $mform->addRule('department', get_string('required'), 'required', null, 'client');

        $mform->addElement('text', 'nationalid', get_string('batch_csv_nationalid', 'local_tm_certification'), [
            'size' => 20,
            'maxlength' => 10,
            'placeholder' => get_string('nationalid_roster_placeholder', 'local_tm_certification'),
            'autocomplete' => 'off',
        ]);
        $mform->setType('nationalid', PARAM_RAW_TRIMMED);

        // R12: plain submit — do not wrap in aicc-sticky-actions (causes double chrome).
        $mform->addElement('submit', 'submitbutton', get_string('batch_preview', 'local_tm_certification'));
    }
}

class local_tm_certification_batch_form extends moodleform {
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'sessionid');
        $mform->setType('sessionid', PARAM_INT);
        $mform->addElement('hidden', 'mode', 'batch');
        $mform->setType('mode', PARAM_ALPHA);
        $mform->addElement('hidden', 'batchaction', 'preview');
        $mform->setType('batchaction', PARAM_ALPHA);

        $mform->addElement('filepicker', 'batchcsv', get_string('batch_upload_file', 'local_tm_certification'), null,
            ['accepted_types' => ['.csv', '.txt']]);
        $mform->addRule('batchcsv', null, 'required', null, 'client');

        // R12: plain submit — sticky-actions chrome belongs to multi-button bars only.
        $mform->addElement('submit', 'submitbutton', get_string('batch_preview', 'local_tm_certification'));
    }
}

$mform = new local_tm_certification_add_examinee_form($enrolurl);
$mform->set_data(['sessionid' => $sessionid, 'mode' => 'single', 'batchaction' => 'preview']);

$batchform = new local_tm_certification_batch_form(dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/enrol.php', [
    'sessionid' => $sessionid,
    'mode' => 'batch',
])));
$batchform->set_data(['sessionid' => $sessionid, 'mode' => 'batch', 'batchaction' => 'preview']);

$preview = null;
$batchtoken = '';
$previewmode = $mode;

if ($data = $mform->get_data()) {
    $mode = 'single';
    $previewmode = 'single';
    $rawnid = trim((string)($data->nationalid ?? ''));
    $nid = $rawnid !== '' ? national_id_helper::normalize($rawnid) : '';
    $row = [
        'email' => \core_text::strtolower(trim((string)$data->email)),
        'firstname' => trim((string)$data->firstname),
        'lastname' => trim((string)$data->lastname),
        'institution' => trim((string)($data->institution ?? '')),
        'department' => trim((string)($data->department ?? '')),
        'nationalid' => $nid,
    ];
    $mform->set_data([
        'sessionid' => $sessionid,
        'mode' => 'single',
        'batchaction' => 'preview',
        'email' => $row['email'],
        'firstname' => $row['firstname'],
        'lastname' => $row['lastname'],
        'institution' => $row['institution'],
        'department' => $row['department'],
        'nationalid' => $rawnid,
    ]);
    if ($row['email'] === '' || !validate_email($row['email'])) {
        \core\notification::error(get_string('error_batch_email_invalid', 'local_tm_certification'));
    } else if ($row['firstname'] === '' || $row['lastname'] === '') {
        \core\notification::error(get_string('error_batch_name_required', 'local_tm_certification'));
    } else if ($row['department'] === '') {
        \core\notification::error(get_string('error_batch_department_required', 'local_tm_certification'));
    } else if ($nid !== '' && !empty($niderrs = national_id_helper::validate($nid))) {
        \core\notification::error(get_string($niderrs[0], 'local_tm_certification'));
    } else {
        require_once(__DIR__ . '/../classes/instructor_cert_helper.php');
        $preview = batch_helper::preview_rows(
            [$row],
            (string)$session->certlevel,
            \local_tm_certification\instructor_cert_helper::is_instructor_session($session)
        );
        $batchtoken = $store_batch_preview($preview, 'single');
    }
}

if ($batchdata = $batchform->get_data()) {
    $mode = 'batch';
    $previewmode = 'batch';
    $content = $batchform->get_file_content('batchcsv');
    if ($content === false || $content === '') {
        \core\notification::error(get_string('error_batch_csv_empty', 'local_tm_certification'));
    } else {
        $parsed = batch_helper::parse_csv_string($content);
        foreach ($parsed['errors'] as $err) {
            \core\notification::warning($err);
        }
        if (!empty($parsed['rows'])) {
            require_once(__DIR__ . '/../classes/instructor_cert_helper.php');
            $preview = batch_helper::preview_rows(
                $parsed['rows'],
                (string)$session->certlevel,
                \local_tm_certification\instructor_cert_helper::is_instructor_session($session)
            );
            $batchtoken = $store_batch_preview($preview, 'batch');
        } else if (empty($parsed['errors'])) {
            \core\notification::error(get_string('error_batch_csv_empty', 'local_tm_certification'));
        }
    }
}

$scenariolabels = [
    candidate_manager::SCENARIO_NEW => get_string('batch_scenario_new', 'local_tm_certification'),
    candidate_manager::SCENARIO_ISSUE_ID => get_string('batch_scenario_issue_id', 'local_tm_certification'),
    candidate_manager::SCENARIO_KEEP_ID => get_string('batch_scenario_keep_id', 'local_tm_certification'),
    prerequisite_helper::SCENARIO_PREREQ_OK => get_string('batch_scenario_prereq_ok', 'local_tm_certification'),
    prerequisite_helper::SCENARIO_PREREQ_FAIL => get_string('batch_scenario_prereq_fail', 'local_tm_certification'),
];

$needsprereq = prerequisite_helper::requires_prerequisite((string)$session->certlevel);
$count = session_manager::count_enrols($sessionid);

/**
 * Render shared preview summary + table for single / CSV batch.
 *
 * @param array $preview
 */
$render_batch_preview = static function(array $preview, string $batchtoken, string $previewmode) use (
    $sessionid,
    $needsprereq,
    $scenariolabels,
    $session
): void {
    $eligiblecount = (int)($preview['eligible_count'] ?? $preview['counts']['total']);
    $blockedcount = (int)($preview['blocked_count'] ?? 0);
    echo html_writer::start_div('tm-cert-preview-box aicc-panel');
    echo html_writer::tag('h2', get_string('batch_preview_title', 'local_tm_certification'),
        ['class' => 'aicc-panel__title']);

    $batchhint = instructor_cert_helper::is_instructor_session($session)
        ? 'batch_password_reset_hint_instructor'
        : 'batch_password_reset_hint';
    echo html_writer::div(get_string($batchhint, 'local_tm_certification'), 'tm-cert-hint-line');

    if ($needsprereq && $eligiblecount === 0) {
        echo dashboard_helper::render_alert(get_string('prereq_none_eligible', 'local_tm_certification'), 'warn');
    }
    $nidissues = (int)($preview['nid_counts']['issues'] ?? 0);
    if ($nidissues > 0) {
        echo dashboard_helper::render_alert(
            get_string('enrol_nid_preview_issues_alert', 'local_tm_certification', $nidissues),
            'warn'
        );
    }

    echo html_writer::start_div('tm-cert-preview-sum');
    echo dashboard_helper::render_pill([
        'label' => get_string('batch_preview_total', 'local_tm_certification', $preview['counts']['total']),
        'mod' => '',
    ]);
    if ($needsprereq) {
        echo dashboard_helper::render_pill([
            'label' => get_string('batch_preview_eligible', 'local_tm_certification', $eligiblecount),
            'mod' => '',
        ]);
        echo dashboard_helper::render_pill([
            'label' => get_string('batch_preview_blocked', 'local_tm_certification', $blockedcount),
            'mod' => 'dim',
        ]);
    } else {
        echo dashboard_helper::render_pill([
            'label' => get_string('batch_preview_new', 'local_tm_certification',
                $preview['counts'][candidate_manager::SCENARIO_NEW]),
            'mod' => '',
        ]);
        echo dashboard_helper::render_pill([
            'label' => get_string('batch_preview_keep', 'local_tm_certification',
                $preview['counts'][candidate_manager::SCENARIO_KEEP_ID]),
            'mod' => '',
        ]);
    }
    echo html_writer::end_div();

    $table = new html_table();
    $table->attributes['class'] = 'aicc-table aicc-table--dense';
    $table->head = [
        get_string('fullname'),
        get_string('email'),
        get_string('batch_scenario', 'local_tm_certification'),
        get_string('candidate_id', 'local_tm_certification'),
        get_string('nationalid_field_name', 'local_tm_certification'),
    ];
    if ($needsprereq) {
        $table->head[] = get_string('prereq_col_reason', 'local_tm_certification');
    }
    foreach ($preview['items'] as $item) {
        $nidstatus = (string)($item['nationalid_status'] ?? batch_helper::NID_STATUS_EMPTY);
        $nidmasked = (string)($item['nationalid_masked'] ?? '');
        $nidmsg = (string)($item['nationalid_message'] ?? '');
        if ($nidstatus === batch_helper::NID_STATUS_EMPTY) {
            $nidcellhtml = '—';
            $nidcellcls = 'tm-cert-muted';
        } else {
            $nidcellhtml = s($nidmasked) . ($nidmsg !== '' ? ' · ' . s($nidmsg) : '');
            $isissue = in_array($nidstatus, [
                batch_helper::NID_STATUS_CONFLICT,
                batch_helper::NID_STATUS_DUPLICATE,
                batch_helper::NID_STATUS_INVALID,
            ], true);
            $nidcellcls = $isissue ? 'text-danger font-weight-bold' : 'tm-cert-muted';
        }
        $nidcell = new html_table_cell($nidcellhtml);
        $nidcell->attributes['class'] = $nidcellcls;

        $cells = [
            s($item['lastname'] . $item['firstname']),
            new html_table_cell(s($item['email'])),
            $scenariolabels[$item['scenario']] ?? $item['scenario'],
            new html_table_cell(s((string)($item['candidateid'] ?? ($needsprereq
                ? '—'
                : get_string('batch_candidate_pending', 'local_tm_certification'))))),
            $nidcell,
        ];
        $cells[1]->attributes['class'] = 'tm-cert-muted';
        $cells[3]->attributes['class'] = empty($item['candidateid']) ? 'tm-cert-muted' : 'tm-cert-id';
        if ($needsprereq) {
            $reason = !empty($item['reasons'])
                ? prerequisite_helper::format_reasons($item['reasons'])
                : '—';
            $reasoncell = new html_table_cell(s($reason));
            $reasoncell->attributes['class'] = 'tm-cert-muted';
            $cells[] = $reasoncell;
        }
        $row = new html_table_row($cells);
        if (empty($item['eligible']) && $needsprereq) {
            $row->attributes['class'] = 'tm-cert-row-blocked';
        }
        $table->data[] = $row;
    }
    echo dashboard_helper::render_data_table($table);

    // Confirm / cancel actions (same sesskey GET URLs as before).
    echo html_writer::start_div('aicc-sticky-actions');
    if ($eligiblecount > 0) {
        echo html_writer::link(
            dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/enrol.php', [
                'sessionid' => $sessionid,
                'mode' => $previewmode,
                'batchaction' => 'confirm',
                'batchtoken' => $batchtoken,
                'sesskey' => sesskey(),
            ])),
            get_string('batch_confirm_commit', 'local_tm_certification'),
            ['class' => 'aicc-btn aicc-btn--accent']
        );
    }
    echo html_writer::link(
        dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/enrol.php', [
            'sessionid' => $sessionid,
            'mode' => $previewmode,
            'batchaction' => 'cancelpreview',
            'batchtoken' => $batchtoken,
            'sesskey' => sesskey(),
        ])),
        get_string('cancel'),
        ['class' => 'aicc-btn aicc-btn--ghost']
    );
    echo html_writer::end_div();
    echo html_writer::end_div();
};

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('enrol_add_heading', 'local_tm_certification'),
    format_string($session->name),
    'sessions'
);

echo html_writer::start_div('aicc-page-actions');
echo dashboard_helper::render_pill(['label' => format_string($session->name), 'mod' => '']);
echo dashboard_helper::render_pill([
    'label' => get_string('dash_session_people', 'local_tm_certification', $count),
    'mod' => '',
]);
// R09: instructor return → My courses (validated returnurl or default).
$instructback = dashboard_helper::plugin_return_url();
if (!$instructback && !$canmanage && permissions_manager::user_can_instruct()) {
    $instructback = new moodle_url('/local/tm_certification/my_courses.php');
}
if ($instructback) {
    echo html_writer::link($instructback, get_string('nav_my_courses', 'local_tm_certification'),
        ['class' => 'aicc-btn aicc-btn--ghost']);
}
echo html_writer::link($rosterurl, get_string('roster_back_list', 'local_tm_certification'),
    ['class' => 'aicc-btn aicc-btn--ghost']);
echo html_writer::end_div();

// R11: compact session context (same for single + batch; stays when switching mode).
echo dashboard_helper::render_enrol_session_summary($session, $count);

if ($effectivecourseid === 0) {
    echo dashboard_helper::render_alert(get_string('enrol_no_course_hint_short', 'local_tm_certification'), 'warn');
}

echo html_writer::start_div('aicc-tabs-inline');
echo html_writer::link(
    dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/enrol.php', ['sessionid' => $sessionid, 'mode' => 'single'])),
    get_string('enrol_mode_single', 'local_tm_certification'),
    ['class' => 'aicc-tab-link' . ($mode === 'single' ? ' is-active' : '')]
);
echo html_writer::link(
    dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/enrol.php', ['sessionid' => $sessionid, 'mode' => 'batch'])),
    get_string('enrol_mode_batch', 'local_tm_certification'),
    ['class' => 'aicc-tab-link' . ($mode === 'batch' ? ' is-active' : '')]
);
echo html_writer::end_div();

if ($mode === 'batch') {
    // Upload -> Preview -> Confirm (confirm happens via redirect, so never the rendered step).
    echo dashboard_helper::render_stepper([
        get_string('batch_upload_file', 'local_tm_certification'),
        get_string('batch_preview_title', 'local_tm_certification'),
        get_string('batch_confirm_commit', 'local_tm_certification'),
    ], ($preview && $previewmode === 'batch') ? 1 : 0);
}

echo html_writer::start_div('tm-cert-add-panel aicc-panel');
if ($mode === 'single') {
    if ($needsprereq) {
        echo html_writer::tag('p', get_string('prereq_single_hint', 'local_tm_certification'),
            ['class' => 'tm-cert-hint-line']);
    }
    $enrolhint = instructor_cert_helper::is_instructor_session($session)
        ? 'enrol_password_hint_instructor'
        : 'enrol_password_hint';
    echo html_writer::tag('p', get_string($enrolhint, 'local_tm_certification'),
        ['class' => 'tm-cert-hint-line']);
    $previewhint = instructor_cert_helper::is_instructor_session($session)
        ? 'enrol_single_preview_hint_instructor'
        : 'enrol_single_preview_hint';
    echo html_writer::tag('p', get_string($previewhint, 'local_tm_certification'),
        ['class' => 'tm-cert-hint-line']);
    $mform->display();
    if ($preview && $previewmode === 'single') {
        $render_batch_preview($preview, $batchtoken, 'single');
    }
} else {
    // R13: structured fields + notes (not one long paragraph).
    echo html_writer::start_div('tm-cert-hint-block');
    echo html_writer::div(get_string('batch_fields_heading', 'local_tm_certification'), 'tm-cert-hint-block__title');
    echo html_writer::start_tag('ul', ['class' => 'tm-cert-hint-block__list']);
    echo html_writer::tag('li', get_string('batch_fields_required', 'local_tm_certification'));
    echo html_writer::tag('li', get_string('batch_fields_optional', 'local_tm_certification'));
    echo html_writer::end_tag('ul');
    echo html_writer::div(get_string('batch_notes_heading', 'local_tm_certification'), 'tm-cert-hint-block__title');
    $batchnotes = instructor_cert_helper::is_instructor_session($session)
        ? 'batch_notes_body_instructor'
        : 'batch_notes_body';
    echo html_writer::tag('p', get_string($batchnotes, 'local_tm_certification'), [
        'class' => 'tm-cert-hint-block__body',
    ]);
    if ($needsprereq) {
        echo html_writer::tag('p', get_string('batch_notes_prereq', 'local_tm_certification'), [
            'class' => 'tm-cert-hint-block__body',
        ]);
    }
    echo html_writer::end_div();
    echo html_writer::div(
        html_writer::link(
            new moodle_url('/local/tm_certification/batch_template.php'),
            get_string('batch_download_template', 'local_tm_certification'),
            ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
        ),
        'mb-3'
    );
    $batchform->display();
    if ($preview && $previewmode === 'batch') {
        $render_batch_preview($preview, $batchtoken, 'batch');
    }
}
echo html_writer::end_div();

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
