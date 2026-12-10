<?php
/**
 * Admin Orphan Data Management page (Site Admin ONLY).
 *
 * Inspects and performs strictly guarded, single-record cleanup for deleted or
 * missing Moodle users who still hold orphan records in:
 * - local_tm_cert_candidates
 * - local_tm_cert_niduniq
 * - local_tm_cert_pwbackup
 *
 * Safety invariants:
 * - Site Admin only.
 * - All mutating actions require POST + sesskey + explicit confirmation checkbox.
 * - Single-record operations only (NO bulk one-click cleanup).
 * - Category C (C_PROTECTED_HISTORY) never renders candidate/quiz cleanup actions.
 * - Missing users are view-only by default; only CAT_A_CLEAN allows strict manual review.
 * - Never displays plaintext national ID or password hash anywhere on screen.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/orphan_cleanup_manager.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\orphan_cleanup_manager;

require_login();
if (!is_siteadmin()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$context = context_system::instance();

// Allowed GET filter parameters.
$allowedcategories = [
    orphan_cleanup_manager::CAT_A_CLEAN,
    orphan_cleanup_manager::CAT_B_INPROGRESS_ONLY,
    orphan_cleanup_manager::CAT_C_PROTECTED,
];
$allowedstates = [
    orphan_cleanup_manager::STATE_DELETED_USER,
    orphan_cleanup_manager::STATE_MISSING_USER,
];

$filtercategory = optional_param('category', '', PARAM_ALPHANUMEXT);
if (!in_array($filtercategory, $allowedcategories, true)) {
    $filtercategory = '';
}
$filterstate = optional_param('state', '', PARAM_ALPHANUMEXT);
if (!in_array($filterstate, $allowedstates, true)) {
    $filterstate = '';
}
$inspectuserid = optional_param('userid', 0, PARAM_INT);
if ($inspectuserid < 0) {
    $inspectuserid = 0;
}

$baseparams = [];
if ($filtercategory !== '') {
    $baseparams['category'] = $filtercategory;
}
if ($filterstate !== '') {
    $baseparams['state'] = $filterstate;
}
$pageparams = $baseparams;
if ($inspectuserid > 0) {
    $pageparams['userid'] = $inspectuserid;
}

$pageurl = new moodle_url('/local/tm_certification/admin/orphan_cleanup.php', $pageparams);
$listurl = new moodle_url('/local/tm_certification/admin/orphan_cleanup.php', $baseparams);
$reseturl = new moodle_url('/local/tm_certification/admin/orphan_cleanup.php');

$PAGE->set_context($context);
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('nav_orphan_cleanup', 'local_tm_certification'));
$PAGE->set_heading(get_string('nav_orphan_cleanup', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();

// -------------------------------------------------------------------------
// POST handlers (single-record only; sesskey + explicit confirmation required).
// -------------------------------------------------------------------------
$action = optional_param('action', '', PARAM_ALPHANUMEXT);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action !== '') {
    require_sesskey();

    $targetuserid = optional_param('targetuserid', 0, PARAM_INT);
    $confirmcleanup = optional_param('confirm_cleanup', 0, PARAM_INT);
    $reason = trim((string)optional_param('reason', '', PARAM_TEXT));

    $redirectparams = $baseparams;
    if ($targetuserid > 0) {
        $redirectparams['userid'] = $targetuserid;
    }
    $redirecturl = new moodle_url('/local/tm_certification/admin/orphan_cleanup.php', $redirectparams);

    if ($targetuserid <= 0) {
        redirect(
            $listurl,
            get_string('orphan_err_invalid_userid', 'local_tm_certification'),
            null,
            \core\output\notification::NOTIFY_ERROR
        );
    }

    if ($confirmcleanup !== 1) {
        redirect(
            $redirecturl,
            get_string('orphan_err_confirm_required', 'local_tm_certification'),
            null,
            \core\output\notification::NOTIFY_ERROR
        );
    }

    try {
        if ($action === 'cleanup_candidate') {
            $allowinprogress = (optional_param('allow_inprogress_quiz', 0, PARAM_INT) === 1);
            $allowmissing = (optional_param('allow_missing_user', 0, PARAM_INT) === 1);

            $precheck = orphan_cleanup_manager::inspect_user($targetuserid);
            if ($precheck['account_state'] === orphan_cleanup_manager::STATE_MISSING_USER && !$allowmissing) {
                redirect(
                    $redirecturl,
                    get_string('orphan_err_missing_confirm_required', 'local_tm_certification'),
                    null,
                    \core\output\notification::NOTIFY_ERROR
                );
            }

            $res = orphan_cleanup_manager::cleanup_candidate(
                $targetuserid,
                (int)$USER->id,
                $reason,
                $allowinprogress,
                $allowmissing
            );
            $msginfo = new stdClass();
            $msginfo->userid = (int)$res['userid'];
            $msginfo->candidateid = (string)$res['candidateid'];
            $msginfo->attempts = count($res['deleted_attempt_ids']);

            if ($res['action'] === 'cleanup_quiz_and_candidate') {
                $msg = get_string('orphan_success_cleanup_quiz_candidate', 'local_tm_certification', $msginfo);
            } else {
                $msg = get_string('orphan_success_cleanup_candidate', 'local_tm_certification', $msginfo);
            }
            redirect($redirecturl, $msg, null, \core\output\notification::NOTIFY_SUCCESS);
        } else if ($action === 'cleanup_niduniq') {
            $res = orphan_cleanup_manager::cleanup_niduniq(
                $targetuserid,
                (int)$USER->id,
                $reason
            );
            $msginfo = new stdClass();
            $msginfo->userid = (int)$res['userid'];
            $msginfo->oldmasked = (string)$res['oldmasked'];
            $msg = get_string('orphan_success_cleanup_niduniq', 'local_tm_certification', $msginfo);
            redirect($redirecturl, $msg, null, \core\output\notification::NOTIFY_SUCCESS);
        } else if ($action === 'cleanup_pwbackup') {
            $res = orphan_cleanup_manager::cleanup_pwbackup(
                $targetuserid,
                (int)$USER->id,
                $reason
            );
            $msginfo = new stdClass();
            $msginfo->userid = (int)$res['userid'];
            $msginfo->deleted_rows = (int)$res['deleted_rows'];
            $msg = get_string('orphan_success_cleanup_pwbackup', 'local_tm_certification', $msginfo);
            redirect($redirecturl, $msg, null, \core\output\notification::NOTIFY_SUCCESS);
        }
    } catch (\Throwable $e) {
        redirect(
            $redirecturl,
            $e->getMessage(),
            null,
            \core\output\notification::NOTIFY_ERROR
        );
    }
}

// -------------------------------------------------------------------------
// Read-only data loading.
// -------------------------------------------------------------------------
$scan = orphan_cleanup_manager::scan_all_orphans($filtercategory, $filterstate);
$summary = $scan['summary'];
$items = $scan['items'];
$histcfg = $summary['history_config'];

$detail = null;
if ($inspectuserid > 0) {
    $detail = orphan_cleanup_manager::inspect_user($inspectuserid);
}

$recentlogs = orphan_cleanup_manager::get_recent_logs(50);

// Resolve actor display names for audit log.
$actorids = [];
foreach ($recentlogs as $lg) {
    $aid = (int)$lg->actorid;
    if ($aid > 0) {
        $actorids[$aid] = $aid;
    }
}
$actors = [];
if (!empty($actorids)) {
    list($insql, $inparams) = $DB->get_in_or_equal(array_values($actorids), SQL_PARAMS_NAMED);
    $urows = $DB->get_records_select(
        'user',
        'id ' . $insql,
        $inparams,
        '',
        'id, username, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename'
    );
    foreach ($urows as $u) {
        $actors[(int)$u->id] = fullname($u) . ' (' . $u->username . ')';
    }
}

// Helper closures (PHP 7.2 compatible, no arrow functions).
$render_state_badge = function (string $state): string {
    if ($state === orphan_cleanup_manager::STATE_DELETED_USER) {
        return html_writer::tag(
            'span',
            get_string('orphan_state_deleted', 'local_tm_certification'),
            ['class' => 'badge badge-warning']
        );
    }
    if ($state === orphan_cleanup_manager::STATE_MISSING_USER) {
        return html_writer::tag(
            'span',
            get_string('orphan_state_missing', 'local_tm_certification'),
            ['class' => 'badge badge-secondary']
        );
    }
    return html_writer::tag(
        'span',
        get_string('orphan_state_active', 'local_tm_certification'),
        ['class' => 'badge badge-info']
    );
};

$render_category_badge = function (string $cat): string {
    if ($cat === orphan_cleanup_manager::CAT_A_CLEAN) {
        return html_writer::tag(
            'span',
            get_string('orphan_cat_a', 'local_tm_certification'),
            ['class' => 'badge badge-success']
        );
    }
    if ($cat === orphan_cleanup_manager::CAT_B_INPROGRESS_ONLY) {
        return html_writer::tag(
            'span',
            get_string('orphan_cat_b', 'local_tm_certification'),
            ['class' => 'badge badge-warning']
        );
    }
    return html_writer::tag(
        'span',
        get_string('orphan_cat_c', 'local_tm_certification'),
        ['class' => 'badge badge-danger']
    );
};

$format_log_action = function (string $act): string {
    $map = [
        'cleanup_candidate' => 'orphan_log_action_cleanup_candidate',
        'cleanup_quiz_and_candidate' => 'orphan_log_action_cleanup_quiz_and_candidate',
        'cleanup_niduniq' => 'orphan_log_action_cleanup_niduniq',
        'cleanup_pwbackup' => 'orphan_log_action_cleanup_pwbackup',
    ];
    if (isset($map[$act])) {
        return get_string($map[$act], 'local_tm_certification');
    }
    return $act;
};

$format_log_details = function ($detailsjson): string {
    if (empty($detailsjson)) {
        return '-';
    }
    $decoded = json_decode((string)$detailsjson, true);
    if (!is_array($decoded)) {
        return '-';
    }
    $parts = [];
    if (!empty($decoded['candidateid'])) {
        $parts[] = 'candidateid=' . (string)$decoded['candidateid'];
    }
    if (!empty($decoded['deleted_attempt_ids']) && is_array($decoded['deleted_attempt_ids'])) {
        $aids = array_map('intval', $decoded['deleted_attempt_ids']);
        $parts[] = 'deleted_attempts=[' . implode(',', $aids) . ']';
    }
    if (!empty($decoded['oldmasked'])) {
        $parts[] = 'nid=' . (string)$decoded['oldmasked'];
    }
    if (isset($decoded['deleted_rows'])) {
        $parts[] = 'deleted_rows=' . (int)$decoded['deleted_rows'];
    }
    if (!empty($decoded['allow_missing'])) {
        $parts[] = 'manual_missing_override=1';
    }
    if (!empty($decoded['error'])) {
        $parts[] = 'error=' . (string)$decoded['error'];
    }
    return empty($parts) ? '-' : implode('; ', $parts);
};

// -------------------------------------------------------------------------
// Render page inside AICC shell.
// -------------------------------------------------------------------------
echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('nav_orphan_cleanup', 'local_tm_certification'),
    get_string('orphan_intro', 'local_tm_certification'),
    'orphan_cleanup'
);

// 1. Site Grade History Config Banner.
$histinfo = new stdClass();
$histinfo->disable = !empty($histcfg['disablegradehistory'])
    ? get_string('orphan_hist_on', 'local_tm_certification')
    : get_string('orphan_hist_off', 'local_tm_certification');
$lifetime = (int)($histcfg['gradehistorylifetime'] ?? 0);
$histinfo->lifetime = ($lifetime === 0)
    ? get_string('orphan_hist_unlimited', 'local_tm_certification')
    : get_string('orphan_hist_days', 'local_tm_certification', $lifetime);

$histtrustworthy = !empty($histcfg['history_trustworthy']);
$histalertclass = $histtrustworthy ? 'aicc-alert aicc-alert--info' : 'aicc-alert aicc-alert--warn';
$histhtml = html_writer::tag('strong', get_string('orphan_hist_heading', 'local_tm_certification') . ': ')
    . s(get_string('orphan_hist_summary', 'local_tm_certification', $histinfo));
if ($histtrustworthy) {
    $histhtml .= ' ' . html_writer::tag(
        'span',
        get_string('orphan_hist_trustworthy', 'local_tm_certification'),
        ['class' => 'badge badge-success ml-2']
    );
} else {
    $histhtml .= html_writer::tag(
        'div',
        s(get_string('orphan_hist_untrusted_warn', 'local_tm_certification')),
        ['class' => 'mt-2 font-weight-bold']
    );
}
echo html_writer::div($histhtml, $histalertclass);

// 2. Summary KPI Cards.
$kpis = [
    [(int)$summary['total'], get_string('orphan_kpi_total', 'local_tm_certification')],
    [(int)$summary[orphan_cleanup_manager::CAT_A_CLEAN], get_string('orphan_kpi_cat_a', 'local_tm_certification')],
    [(int)$summary[orphan_cleanup_manager::CAT_B_INPROGRESS_ONLY], get_string('orphan_kpi_cat_b', 'local_tm_certification')],
    [(int)$summary[orphan_cleanup_manager::CAT_C_PROTECTED], get_string('orphan_kpi_cat_c', 'local_tm_certification')],
    [(int)$summary['missing_user'], get_string('orphan_kpi_missing', 'local_tm_certification')],
    [(int)$summary['niduniq_count'], get_string('orphan_kpi_niduniq', 'local_tm_certification')],
    [(int)$summary['pwbackup_count'], get_string('orphan_kpi_pwbackup', 'local_tm_certification')],
];
echo html_writer::start_div('tm-cert-kpis aicc-kpis');
foreach ($kpis as $kpi) {
    echo html_writer::div(
        html_writer::div((string)$kpi[0], 'n')
        . html_writer::div(s($kpi[1]), 'l'),
        'tm-cert-kpi aicc-kpi'
    );
}
echo html_writer::end_div();

// 3. Filter Bar.
echo html_writer::start_div('aicc-panel');
echo html_writer::tag('h3', get_string('orphan_filter_title', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
echo html_writer::start_tag('form', [
    'method' => 'get',
    'action' => $reseturl->out(false),
    'class' => 'form-inline',
]);

$catoptions = [
    '' => get_string('orphan_filter_all', 'local_tm_certification'),
    orphan_cleanup_manager::CAT_A_CLEAN => get_string('orphan_cat_a', 'local_tm_certification'),
    orphan_cleanup_manager::CAT_B_INPROGRESS_ONLY => get_string('orphan_cat_b', 'local_tm_certification'),
    orphan_cleanup_manager::CAT_C_PROTECTED => get_string('orphan_cat_c', 'local_tm_certification'),
];
$stateoptions = [
    '' => get_string('orphan_filter_all', 'local_tm_certification'),
    orphan_cleanup_manager::STATE_DELETED_USER => get_string('orphan_state_deleted', 'local_tm_certification'),
    orphan_cleanup_manager::STATE_MISSING_USER => get_string('orphan_state_missing', 'local_tm_certification'),
];

echo html_writer::start_div('form-group mr-3 mb-2');
echo html_writer::tag('label', get_string('orphan_filter_category', 'local_tm_certification') . ' ', [
    'for' => 'id_filter_category',
    'class' => 'mr-2 font-weight-bold',
]);
echo html_writer::select($catoptions, 'category', $filtercategory, false, [
    'id' => 'id_filter_category',
    'class' => 'custom-select',
]);
echo html_writer::end_div();

echo html_writer::start_div('form-group mr-3 mb-2');
echo html_writer::tag('label', get_string('orphan_filter_state', 'local_tm_certification') . ' ', [
    'for' => 'id_filter_state',
    'class' => 'mr-2 font-weight-bold',
]);
echo html_writer::select($stateoptions, 'state', $filterstate, false, [
    'id' => 'id_filter_state',
    'class' => 'custom-select',
]);
echo html_writer::end_div();

echo html_writer::tag('button', get_string('orphan_filter_submit', 'local_tm_certification'), [
    'type' => 'submit',
    'class' => 'aicc-btn aicc-btn--primary mb-2 mr-2',
]);
echo html_writer::link(
    $reseturl,
    get_string('orphan_filter_reset', 'local_tm_certification'),
    ['class' => 'aicc-btn aicc-btn--ghost mb-2']
);
echo html_writer::end_tag('form');
echo html_writer::end_div();

// 4. Single-User Inspection & Cleanup Panel (when ?userid=<id> is selected).
if ($detail !== null) {
    $duid = (int)$detail['userid'];
    $dstate = (string)$detail['account_state'];
    $dcat = (string)$detail['category'];
    $duser = $detail['user'];
    $drec = $detail['orphan_records'];
    $dprot = $detail['protection'];
    $dreasons = $detail['protection_reasons'];
    $dcaps = $detail['capabilities'];
    $dinprog = $detail['inprogress_attempts'];

    echo html_writer::start_div('aicc-panel');
    echo html_writer::start_div('tm-cert-ph aicc-panel__head');
    echo html_writer::tag(
        'h3',
        get_string('orphan_inspect_title', 'local_tm_certification', $duid),
        ['class' => 'aicc-panel__title']
    );
    echo html_writer::link(
        $listurl,
        get_string('orphan_inspect_close', 'local_tm_certification'),
        ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
    );
    echo html_writer::end_div();

    // Status badges row.
    $badgesline = $render_state_badge($dstate) . ' ' . $render_category_badge($dcat);
    if ($dcat === orphan_cleanup_manager::CAT_C_PROTECTED) {
        $badgesline .= ' ' . html_writer::tag(
            'span',
            get_string('orphan_inspect_protected_badge', 'local_tm_certification'),
            ['class' => 'badge badge-danger']
        );
    }
    echo html_writer::div($badgesline, 'mb-3');

    // Category C protection lock notice (NEVER allow candidate/quiz cleanup).
    if ($dcat === orphan_cleanup_manager::CAT_C_PROTECTED) {
        echo dashboard_helper::render_alert(
            get_string('orphan_inspect_protected_notice', 'local_tm_certification'),
            'error'
        );
    }

    // Protection reasons list.
    if (!empty($dreasons)) {
        $reasonlis = '';
        foreach ($dreasons as $rtext) {
            $reasonlis .= html_writer::tag('li', s((string)$rtext));
        }
        echo html_writer::div(
            html_writer::tag('strong', get_string('orphan_inspect_protection_reasons', 'local_tm_certification'))
            . html_writer::tag('ul', $reasonlis, ['class' => 'mb-0 mt-1']),
            'aicc-alert aicc-alert--warn mb-3'
        );
    }

    // Orphan Records summary table (NEVER plaintext NID or password hash).
    echo html_writer::tag('h4', get_string('orphan_inspect_records_heading', 'local_tm_certification'), ['class' => 'mt-3 mb-2']);
    $rectable = new html_table();
    $rectable->head = [
        get_string('orphan_col_userid', 'local_tm_certification'),
        get_string('orphan_col_user_info', 'local_tm_certification'),
        get_string('orphan_col_candidateid', 'local_tm_certification'),
        get_string('orphan_col_niduniq', 'local_tm_certification'),
        get_string('orphan_col_pwbackup', 'local_tm_certification'),
        get_string('orphan_col_profilenid', 'local_tm_certification'),
    ];
    $userinfolabel = '-';
    if ($dstate !== orphan_cleanup_manager::STATE_MISSING_USER) {
        $uname = (string)($duser['username'] ?? '');
        $ufull = (string)($duser['fullname'] ?? '');
        $userinfolabel = trim($ufull . ($uname !== '' ? ' (' . $uname . ')' : ''));
        if ($userinfolabel === '') {
            $userinfolabel = '-';
        }
    }
    $rectable->data = [[
        (string)$duid,
        s($userinfolabel),
        $drec['candidateid'] !== '' ? html_writer::tag('code', s((string)$drec['candidateid'])) : '-',
        $drec['niduniq_count'] > 0 ? html_writer::tag('code', s((string)$drec['niduniq_masked'])) : '-',
        (string)(int)$drec['pwbackup_count'],
        (string)(int)$drec['profile_nid_count'],
    ]];
    echo dashboard_helper::render_data_table($rectable);

    // Full protection counts table.
    echo html_writer::tag('h4', get_string('orphan_inspect_counts_heading', 'local_tm_certification'), ['class' => 'mt-3 mb-2']);
    $cnttable = new html_table();
    $cnttable->head = [
        get_string('orphan_inspect_col_metric', 'local_tm_certification'),
        get_string('orphan_inspect_col_count', 'local_tm_certification'),
    ];
    $cnttable->data = [];
    foreach ($dprot as $metric => $cnt) {
        $cntint = (int)$cnt;
        $cntcell = $cntint > 0
            ? html_writer::tag('strong', (string)$cntint, ['class' => 'text-danger'])
            : '0';
        $cnttable->data[] = [
            html_writer::tag('code', s((string)$metric)),
            $cntcell,
        ];
    }
    echo dashboard_helper::render_data_table($cnttable);

    // Category B / In-progress quiz attempts detailed table.
    if (!empty($dinprog)) {
        echo html_writer::tag(
            'h4',
            get_string('orphan_inspect_inprogress_heading', 'local_tm_certification', count($dinprog)),
            ['class' => 'mt-3 mb-2']
        );
        echo dashboard_helper::render_alert(
            get_string('orphan_inspect_inprogress_notice', 'local_tm_certification'),
            'warn'
        );
        $atttable = new html_table();
        $atttable->head = [
            get_string('orphan_att_col_id', 'local_tm_certification'),
            get_string('orphan_att_col_quiz', 'local_tm_certification'),
            get_string('orphan_att_col_quizid', 'local_tm_certification'),
            get_string('orphan_att_col_uniqueid', 'local_tm_certification'),
            get_string('orphan_att_col_timestart', 'local_tm_certification'),
            get_string('orphan_att_col_state', 'local_tm_certification'),
            get_string('orphan_att_col_timefinish', 'local_tm_certification'),
            get_string('orphan_att_col_sumgrades', 'local_tm_certification'),
        ];
        $atttable->data = [];
        foreach ($dinprog as $att) {
            $tstart = (int)$att['timestart'] > 0
                ? userdate((int)$att['timestart'], get_string('strftimedatetimeshort', 'langconfig'))
                : '0';
            $tfinish = (int)$att['timefinish'] > 0
                ? userdate((int)$att['timefinish'], get_string('strftimedatetimeshort', 'langconfig'))
                : '0';
            $sgrade = $att['sumgrades'] === null ? 'NULL' : (string)$att['sumgrades'];
            $atttable->data[] = [
                (string)(int)$att['attempt_id'],
                s((string)$att['quiz_name']),
                (string)(int)$att['quiz_id'],
                (string)(int)$att['uniqueid'],
                s($tstart),
                s((string)$att['state']),
                s($tfinish),
                s($sgrade),
            ];
        }
        echo dashboard_helper::render_data_table($atttable);
    }

    // Independent single-user action forms.
    echo html_writer::tag('h4', get_string('orphan_actions_heading', 'local_tm_certification'), ['class' => 'mt-4 mb-2']);

    $anyactionrendered = false;

    // Action form 1: Candidate / In-Progress Quiz Cleanup (NEVER rendered for Category C!).
    $showcandform = ($dcat !== orphan_cleanup_manager::CAT_C_PROTECTED)
        && (!empty($dcaps['can_clean_candidate']) || !empty($dcaps['can_clean_candidate_missing_manual']));

    if ($showcandform) {
        $anyactionrendered = true;
        $iscatb = ($dcat === orphan_cleanup_manager::CAT_B_INPROGRESS_ONLY);
        $ismissingmanual = ($dstate === orphan_cleanup_manager::STATE_MISSING_USER
            && $dcat === orphan_cleanup_manager::CAT_A_CLEAN
            && !empty($dcaps['can_clean_candidate_missing_manual']));

        echo html_writer::start_div('aicc-panel mt-2 mb-3');
        if ($ismissingmanual) {
            echo html_writer::tag('h5', get_string('orphan_action_candidate_missing_title', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
            echo dashboard_helper::render_alert(
                get_string('orphan_action_candidate_missing_warn', 'local_tm_certification'),
                'warn'
            );
        } else if ($iscatb) {
            echo html_writer::tag('h5', get_string('orphan_action_candidate_catb_title', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
        } else {
            echo html_writer::tag('h5', get_string('orphan_action_candidate_title', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
        }

        echo html_writer::start_tag('form', [
            'method' => 'post',
            'action' => $pageurl->out(false),
        ]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'cleanup_candidate']);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'targetuserid', 'value' => $duid]);
        if ($iscatb) {
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'allow_inprogress_quiz', 'value' => 1]);
        }

        echo html_writer::start_div('form-group mb-2');
        echo html_writer::tag('label', get_string('orphan_action_reason_label', 'local_tm_certification'), [
            'for' => 'id_reason_candidate',
            'class' => 'font-weight-bold d-block',
        ]);
        echo html_writer::empty_tag('input', [
            'type' => 'text',
            'id' => 'id_reason_candidate',
            'name' => 'reason',
            'maxlength' => 255,
            'placeholder' => get_string('orphan_action_reason_placeholder', 'local_tm_certification'),
            'class' => 'form-control',
            'style' => 'max-width: 560px;',
        ]);
        echo html_writer::end_div();

        if ($ismissingmanual) {
            echo html_writer::div(
                html_writer::checkbox(
                    'allow_missing_user',
                    1,
                    false,
                    ' ' . get_string('orphan_action_candidate_missing_override', 'local_tm_certification')
                ),
                'mb-2'
            );
        }

        $cmsg = new stdClass();
        $cmsg->userid = $duid;
        $cmsg->candidateid = (string)$drec['candidateid'];
        $cmsg->attempts = count($dinprog);
        $confirmlabel = $iscatb
            ? get_string('orphan_action_candidate_catb_confirm', 'local_tm_certification', $cmsg)
            : get_string('orphan_action_candidate_confirm', 'local_tm_certification', $cmsg);

        echo html_writer::div(
            html_writer::checkbox('confirm_cleanup', 1, false, ' ' . $confirmlabel),
            'mb-3'
        );

        $submitlabel = $iscatb
            ? get_string('orphan_action_candidate_catb_submit', 'local_tm_certification')
            : get_string('orphan_action_candidate_submit', 'local_tm_certification');
        echo html_writer::tag('button', $submitlabel, [
            'type' => 'submit',
            'class' => 'btn btn-danger',
        ]);
        echo html_writer::end_tag('form');
        echo html_writer::end_div();
    }

    // Action form 2: Independent niduniq cleanup.
    if (!empty($dcaps['can_clean_niduniq'])) {
        $anyactionrendered = true;
        echo html_writer::start_div('aicc-panel mt-2 mb-3');
        echo html_writer::tag('h5', get_string('orphan_action_niduniq_title', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
        echo html_writer::start_tag('form', [
            'method' => 'post',
            'action' => $pageurl->out(false),
        ]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'cleanup_niduniq']);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'targetuserid', 'value' => $duid]);

        echo html_writer::start_div('form-group mb-2');
        echo html_writer::tag('label', get_string('orphan_action_reason_label', 'local_tm_certification'), [
            'for' => 'id_reason_niduniq',
            'class' => 'font-weight-bold d-block',
        ]);
        echo html_writer::empty_tag('input', [
            'type' => 'text',
            'id' => 'id_reason_niduniq',
            'name' => 'reason',
            'maxlength' => 255,
            'placeholder' => get_string('orphan_action_reason_placeholder', 'local_tm_certification'),
            'class' => 'form-control',
            'style' => 'max-width: 560px;',
        ]);
        echo html_writer::end_div();

        $nmsg = new stdClass();
        $nmsg->userid = $duid;
        $nmsg->masked = (string)$drec['niduniq_masked'];
        echo html_writer::div(
            html_writer::checkbox(
                'confirm_cleanup',
                1,
                false,
                ' ' . get_string('orphan_action_niduniq_confirm', 'local_tm_certification', $nmsg)
            ),
            'mb-3'
        );

        echo html_writer::tag('button', get_string('orphan_action_niduniq_submit', 'local_tm_certification'), [
            'type' => 'submit',
            'class' => 'btn btn-warning',
        ]);
        echo html_writer::end_tag('form');
        echo html_writer::end_div();
    }

    // Action form 3: Independent pwbackup cleanup.
    if (!empty($dcaps['can_clean_pwbackup'])) {
        $anyactionrendered = true;
        echo html_writer::start_div('aicc-panel mt-2 mb-3');
        echo html_writer::tag('h5', get_string('orphan_action_pwbackup_title', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
        echo html_writer::start_tag('form', [
            'method' => 'post',
            'action' => $pageurl->out(false),
        ]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'cleanup_pwbackup']);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'targetuserid', 'value' => $duid]);

        echo html_writer::start_div('form-group mb-2');
        echo html_writer::tag('label', get_string('orphan_action_reason_label', 'local_tm_certification'), [
            'for' => 'id_reason_pwbackup',
            'class' => 'font-weight-bold d-block',
        ]);
        echo html_writer::empty_tag('input', [
            'type' => 'text',
            'id' => 'id_reason_pwbackup',
            'name' => 'reason',
            'maxlength' => 255,
            'placeholder' => get_string('orphan_action_reason_placeholder', 'local_tm_certification'),
            'class' => 'form-control',
            'style' => 'max-width: 560px;',
        ]);
        echo html_writer::end_div();

        $pmsg = new stdClass();
        $pmsg->userid = $duid;
        $pmsg->count = (int)$drec['pwbackup_count'];
        echo html_writer::div(
            html_writer::checkbox(
                'confirm_cleanup',
                1,
                false,
                ' ' . get_string('orphan_action_pwbackup_confirm', 'local_tm_certification', $pmsg)
            ),
            'mb-3'
        );

        echo html_writer::tag('button', get_string('orphan_action_pwbackup_submit', 'local_tm_certification'), [
            'type' => 'submit',
            'class' => 'btn btn-warning',
        ]);
        echo html_writer::end_tag('form');
        echo html_writer::end_div();
    }

    if (!$anyactionrendered) {
        echo dashboard_helper::render_alert(
            get_string('orphan_action_none_available', 'local_tm_certification'),
            'info'
        );
    }

    echo html_writer::end_div();
}

// 5. Orphan Accounts Table (NO bulk checkboxes or bulk delete buttons!).
echo html_writer::start_div('aicc-panel');
echo html_writer::tag(
    'h3',
    get_string('orphan_list_title', 'local_tm_certification', count($items)),
    ['class' => 'aicc-panel__title']
);

if (empty($items)) {
    echo dashboard_helper::render_empty_state(get_string('orphan_list_empty', 'local_tm_certification'));
} else {
    $table = new html_table();
    $table->head = [
        get_string('orphan_col_userid', 'local_tm_certification'),
        get_string('orphan_col_state', 'local_tm_certification'),
        get_string('orphan_col_category', 'local_tm_certification'),
        get_string('orphan_col_candidateid', 'local_tm_certification'),
        get_string('orphan_col_niduniq', 'local_tm_certification'),
        get_string('orphan_col_pwbackup', 'local_tm_certification'),
        get_string('orphan_col_inprogress', 'local_tm_certification'),
        get_string('orphan_col_protection', 'local_tm_certification'),
        get_string('orphan_col_action', 'local_tm_certification'),
    ];
    $table->data = [];

    foreach ($items as $it) {
        $uid = (int)$it['userid'];
        $st = (string)$it['account_state'];
        $cat = (string)$it['category'];
        $orec = $it['orphan_records'];
        $inprogcnt = (int)$it['protection']['quiz_attempts_inprogress'];

        if ($cat === orphan_cleanup_manager::CAT_C_PROTECTED) {
            $protbadge = html_writer::tag(
                'span',
                get_string('orphan_prot_locked', 'local_tm_certification'),
                ['class' => 'badge badge-danger']
            );
        } else if (empty($it['history_config']['history_trustworthy'])) {
            $protbadge = html_writer::tag(
                'span',
                get_string('orphan_prot_untrusted', 'local_tm_certification'),
                ['class' => 'badge badge-warning']
            );
        } else {
            $protbadge = html_writer::tag(
                'span',
                get_string('orphan_prot_clear', 'local_tm_certification'),
                ['class' => 'badge badge-success']
            );
        }

        $inspectparams = $baseparams;
        $inspectparams['userid'] = $uid;
        $inspecturl = new moodle_url('/local/tm_certification/admin/orphan_cleanup.php', $inspectparams);

        $table->data[] = [
            (string)$uid,
            $render_state_badge($st),
            $render_category_badge($cat),
            $orec['candidateid'] !== '' ? html_writer::tag('code', s((string)$orec['candidateid'])) : '-',
            $orec['niduniq_count'] > 0 ? html_writer::tag('code', s((string)$orec['niduniq_masked'])) : '-',
            (string)(int)$orec['pwbackup_count'],
            (string)$inprogcnt,
            $protbadge,
            html_writer::link(
                $inspecturl,
                get_string('orphan_btn_inspect', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
            ),
        ];
    }

    echo dashboard_helper::render_data_table($table);
}
echo html_writer::end_div();

// 6. Recent Cleanup Audit Log Table.
echo html_writer::start_div('aicc-panel');
echo html_writer::tag('h3', get_string('orphan_logs_title', 'local_tm_certification'), ['class' => 'aicc-panel__title']);

if (empty($recentlogs)) {
    echo dashboard_helper::render_alert(get_string('orphan_logs_empty', 'local_tm_certification'), 'info');
} else {
    $logtable = new html_table();
    $logtable->head = [
        get_string('orphan_log_col_time', 'local_tm_certification'),
        get_string('orphan_log_col_actor', 'local_tm_certification'),
        get_string('orphan_log_col_target', 'local_tm_certification'),
        get_string('orphan_log_col_state', 'local_tm_certification'),
        get_string('orphan_log_col_category', 'local_tm_certification'),
        get_string('orphan_log_col_action', 'local_tm_certification'),
        get_string('orphan_log_col_status', 'local_tm_certification'),
        get_string('orphan_log_col_reason', 'local_tm_certification'),
        get_string('orphan_log_col_details', 'local_tm_certification'),
    ];
    $logtable->data = [];

    foreach ($recentlogs as $lg) {
        $aid = (int)$lg->actorid;
        $actorname = isset($actors[$aid]) ? $actors[$aid] : ('#' . $aid);
        $statusstr = (string)$lg->status;
        if ($statusstr === 'completed') {
            $statusbadge = html_writer::tag(
                'span',
                get_string('orphan_log_status_completed', 'local_tm_certification'),
                ['class' => 'badge badge-success']
            );
        } else {
            $statusbadge = html_writer::tag(
                'span',
                get_string('orphan_log_status_failed', 'local_tm_certification'),
                ['class' => 'badge badge-danger']
            );
        }

        $logtable->data[] = [
            userdate((int)$lg->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            s($actorname),
            (string)(int)$lg->targetuserid,
            $render_state_badge((string)$lg->accountstate),
            $render_category_badge((string)$lg->category),
            s($format_log_action((string)$lg->action)),
            $statusbadge,
            $lg->reason !== null && trim((string)$lg->reason) !== '' ? s((string)$lg->reason) : '-',
            html_writer::tag('code', s($format_log_details($lg->detailsjson))),
        ];
    }

    echo dashboard_helper::render_data_table($logtable);
}
echo html_writer::end_div();

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
