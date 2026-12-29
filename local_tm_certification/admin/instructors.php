<?php
/**
 * Instructor level authorization + certificate validity settings.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/session_manager.php');
require_once(__DIR__ . '/../classes/catalog_manager.php');
require_once(__DIR__ . '/../classes/course_access_helper.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');
require_once(__DIR__ . '/../classes/dashboard_date_filter.php');
require_once(__DIR__ . '/../classes/r02_admin_stats.php');
require_once(__DIR__ . '/../classes/instructor_video_manager.php');
require_once(__DIR__ . '/../classes/instructor_qual_display.php');

use local_tm_certification\catalog_manager;
use local_tm_certification\course_access_helper;
use local_tm_certification\dashboard_date_filter;
use local_tm_certification\dashboard_helper;
use local_tm_certification\instructor_qual_display;
use local_tm_certification\instructor_video_manager;
use local_tm_certification\permissions_manager;
use local_tm_certification\r02_admin_stats;
use local_tm_certification\session_manager;

require_login();
if (!permissions_manager::user_can_manage()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/instructors.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('nav_instructor_levels', 'local_tm_certification'));
$PAGE->set_heading(get_string('nav_instructor_levels', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();

$levels = session_manager::level_options();

if (optional_param('save_validity', 0, PARAM_INT) && confirm_sesskey()) {
    $extend = optional_param('instructor_extend_by_teaching', 0, PARAM_INT) ? 1 : 0;
    set_config('instructor_extend_by_teaching', $extend, 'local_tm_certification');
    foreach ($levels as $lv => $label) {
        $months = optional_param('validity_months_' . $lv, 12, PARAM_INT);
        if ($months < 1) {
            $months = 12;
        }
        set_config('instructor_validity_months_' . $lv, $months, 'local_tm_certification');
    }
    catalog_manager::recompute_all_instructor_expiries();
    redirect($PAGE->url, get_string('instructor_validity_saved', 'local_tm_certification'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

if (optional_param('reviewvideo', 0, PARAM_INT) && confirm_sesskey()) {
    $reviewid = required_param('reviewid', PARAM_INT);
    $result = required_param('reviewresult', PARAM_ALPHA);
    $note = trim(optional_param('reviewnote', '', PARAM_TEXT));
    try {
        instructor_video_manager::review($reviewid, $result === 'pass', $note, (int)$USER->id);
        redirect($PAGE->url, get_string('video_reviewed', 'local_tm_certification'), null,
            \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $e) {
        redirect($PAGE->url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

if (data_submitted() && confirm_sesskey() && !optional_param('save_validity', 0, PARAM_INT)
        && !optional_param('reviewvideo', 0, PARAM_INT)) {
    $userid = required_param('userid', PARAM_INT);
    $selected = optional_param_array('levels', [], PARAM_ALPHANUMEXT);
    $certifiedraw = trim(optional_param('certifiedat', '', PARAM_TEXT));
    $renewraw = trim(optional_param('renewedat', '', PARAM_TEXT));
    $certifiedat = $certifiedraw === '' ? null : strtotime($certifiedraw . ' 00:00:00');
    $renewedat = $renewraw === '' ? null : strtotime($renewraw . ' 00:00:00');
    if ($certifiedat === false || $renewedat === false) {
        throw new moodle_exception('error_instructor_cert_date_invalid', 'local_tm_certification');
    }
    $beforelevels = catalog_manager::get_user_instructor_levels($userid);
    foreach ($levels as $lv => $label) {
        $active = in_array($lv, $selected, true);
        catalog_manager::set_instructor_qualification($userid, $lv, $active);
    }
    $afterlevels = catalog_manager::get_user_instructor_levels($userid);
    $obtainedday = 0;
    if (!empty($certifiedat)) {
        $obtainedday = max($obtainedday, (int)$certifiedat);
    }
    if (!empty($renewedat)) {
        $obtainedday = max($obtainedday, (int)$renewedat);
    }
    $renewedat = catalog_manager::promotion_renewedat(
        $beforelevels,
        $afterlevels,
        $certifiedat,
        $renewedat,
        $obtainedday
    );
    catalog_manager::save_instructor_cert_profile($userid, $certifiedat, $renewedat);
    require_once(__DIR__ . '/../classes/instructor_certificate_engine.php');
    \local_tm_certification\instructor_certificate_engine::ensure_for_user($userid);
    // Open all mapped level courses + instructor zone while instruct identity holds.
    course_access_helper::sync_instructor_access($userid);
    redirect($PAGE->url, get_string('instructor_levels_saved', 'local_tm_certification'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

$users = catalog_manager::get_instructor_users_from_mapping(0);
$datefilter = dashboard_date_filter::from_request();
$iq = trim(optional_param('q', '', PARAM_TEXT));
$ilevel = optional_param('level', '', PARAM_ALPHANUMEXT);
if ($ilevel !== '' && !array_key_exists($ilevel, session_manager::level_options())) {
    $ilevel = '';
}
$iqual = optional_param('qual', '', PARAM_ALPHA);
if (!in_array($iqual, ['valid', 'expiring', 'expired', 'pending'], true)) {
    $iqual = '';
}
$iactivity = optional_param('activity', '', PARAM_ALPHA);
if ($iactivity !== 'active' && $iactivity !== 'inactive') {
    $iactivity = '';
}
$ionlynew = optional_param('new', 0, PARAM_INT) ? 1 : 0;
$iasof = optional_param('asof', 0, PARAM_INT) ? 1 : 0;
$matched = [];
foreach (r02_admin_stats::instructor_rows($iq, $datefilter['fromts'], $datefilter['tots'], $ilevel, $iqual, $iactivity, (bool)$ionlynew, (bool)$iasof) as $row) {
    $matched[(int)$row['userid']] = $row;
}
$matrix = catalog_manager::instructor_level_matrix();
$profiles = catalog_manager::get_instructor_cert_profiles(array_map(static function(\stdClass $u): int {
    return (int)$u->id;
}, $users));

$extendteaching = catalog_manager::instructor_extend_by_teaching();

echo $OUTPUT->header();
echo dashboard_helper::open_shell(get_string('nav_instructor_levels', 'local_tm_certification'), '', 'instructors');
$pendingjump = instructor_video_manager::pending_count();
if ($pendingjump > 0) {
    echo html_writer::div(
        html_writer::link('#video-review', get_string('video_review_jump', 'local_tm_certification', $pendingjump)),
        'mb-3'
    );
}

$pendingreviews = instructor_video_manager::pending_reviews();
echo html_writer::start_div('aicc-panel', ['id' => 'video-review']);
echo html_writer::tag('h3', get_string('video_review_heading', 'local_tm_certification'),
    ['class' => 'aicc-panel__title']);
echo html_writer::div(get_string('video_review_intro', 'local_tm_certification'), 'text-muted mb-3');
if (empty($pendingreviews)) {
    echo dashboard_helper::render_empty_state(get_string('video_review_empty', 'local_tm_certification'));
} else {
    foreach ($pendingreviews as $review) {
        $person = $DB->get_record('user', ['id' => (int)$review->userid], '*', IGNORE_MISSING);
        $name = $person ? fullname($person) : ('#' . (int)$review->userid);
        echo html_writer::start_div('tm-cert-card mb-3');
        echo html_writer::tag('h4', s($name));
        $purpose = ((string)$review->purpose === instructor_video_manager::PURPOSE_ADVANCED)
            ? get_string('video_purpose_advanced', 'local_tm_certification')
            : get_string('video_purpose_renew', 'local_tm_certification');
        echo html_writer::div(
            s(($levels[$review->certlevel] ?? $review->certlevel) . ' · ' . $purpose . ' · '
                . userdate((int)$review->timecreated)),
            'text-muted mb-2'
        );
        if ((string)$review->sourcetype === 'url' && !empty($review->videourl)) {
            echo html_writer::div(html_writer::link($review->videourl, $review->videourl, [
                'target' => '_blank',
                'rel' => 'noopener noreferrer',
            ]));
        } else {
            $fileurl = instructor_video_manager::file_url((int)$review->id);
            if ($fileurl) {
                echo html_writer::div(html_writer::link($fileurl, get_string('video_open_file', 'local_tm_certification')));
            }
        }
        $advancedexamblocked = ((string)$review->purpose === instructor_video_manager::PURPOSE_ADVANCED
            && !instructor_video_manager::meets_advanced_exam_condition((int)$review->userid));
        $advancedlevelblocked = ((string)$review->purpose === instructor_video_manager::PURPOSE_ADVANCED
            && !instructor_video_manager::meets_advanced_intermediate_condition((int)$review->userid));
        $advancedblocked = $advancedexamblocked || $advancedlevelblocked;
        if ($advancedexamblocked) {
            echo dashboard_helper::render_alert(
                get_string('error_video_advanced_exam_required', 'local_tm_certification'),
                'warn'
            );
        }
        if ($advancedlevelblocked) {
            echo dashboard_helper::render_alert(
                get_string('error_video_advanced_intermediate_required', 'local_tm_certification'),
                'warn'
            );
        }
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false), 'class' => 'mt-2']);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'reviewvideo', 'value' => 1]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'reviewid', 'value' => (int)$review->id]);
        $noteid = 'id_reviewnote_' . (int)$review->id;
        echo html_writer::tag('label', get_string('video_fail_reason', 'local_tm_certification'), ['for' => $noteid]);
        echo html_writer::empty_tag('input', [
            'type' => 'text',
            'name' => 'reviewnote',
            'id' => $noteid,
            'class' => 'form-control mb-2',
            'placeholder' => get_string('video_fail_reason', 'local_tm_certification'),
        ]);
        $passattrs = [
            'type' => 'submit',
            'name' => 'reviewresult',
            'value' => 'pass',
            'class' => 'aicc-btn aicc-btn--primary aicc-btn--sm mr-2',
        ];
        if ($advancedblocked) {
            $passattrs['disabled'] = 'disabled';
        }
        echo html_writer::tag('button', get_string('video_review_pass', 'local_tm_certification'), $passattrs);
        echo html_writer::tag('button', get_string('video_review_fail', 'local_tm_certification'), [
            'type' => 'submit',
            'name' => 'reviewresult',
            'value' => 'fail',
            'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm',
        ]);
        echo html_writer::end_tag('form');
        echo html_writer::end_div();
    }
}
echo html_writer::end_div();

echo html_writer::start_div('aicc-panel');
echo html_writer::tag('h3', get_string('setting_instr_validity_heading', 'local_tm_certification'),
    ['class' => 'aicc-panel__title']);
echo html_writer::start_div('aicc-admin-rules');
foreach (instructor_qual_display::admin_rule_cards() as $rule) {
    echo html_writer::start_div('aicc-admin-rule');
    echo html_writer::div(s($rule['title']), 'aicc-admin-rule__title');
    echo html_writer::div(s($rule['body']), 'aicc-admin-rule__body');
    echo html_writer::end_div();
}
echo html_writer::end_div();
echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => $PAGE->url->out(false),
    'class' => 'mform mb-4',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'save_validity', 'value' => 1]);

echo html_writer::start_div('form-group form-check mb-3');
echo html_writer::empty_tag('input', [
    'type' => 'checkbox',
    'class' => 'form-check-input',
    'name' => 'instructor_extend_by_teaching',
    'id' => 'id_instructor_extend_by_teaching',
    'value' => 1,
    'checked' => $extendteaching ? 'checked' : null,
]);
echo html_writer::tag('label', get_string('setting_instr_extend_teaching', 'local_tm_certification'), [
    'class' => 'form-check-label',
    'for' => 'id_instructor_extend_by_teaching',
]);
echo html_writer::div(get_string('setting_instr_extend_teaching_desc', 'local_tm_certification'), 'form-text text-muted');
echo html_writer::div(
    get_string('admin_instr_extend_mode', 'local_tm_certification') . ': '
        . get_string($extendteaching ? 'admin_instr_extend_mode_on' : 'admin_instr_extend_mode_off', 'local_tm_certification'),
    'aicc-admin-rule__mode'
);
echo html_writer::end_div();

foreach ($levels as $lv => $label) {
    $months = catalog_manager::instructor_validity_months($lv);
    echo html_writer::start_div('form-group row mb-2');
    echo html_writer::tag('label',
        get_string('setting_instr_validity_months', 'local_tm_certification', $label),
        ['class' => 'col-md-3 col-form-label', 'for' => 'id_validity_months_' . $lv]
    );
    echo html_writer::start_div('col-md-3');
    echo html_writer::empty_tag('input', [
        'type' => 'number',
        'min' => 1,
        'step' => 1,
        'name' => 'validity_months_' . $lv,
        'id' => 'id_validity_months_' . $lv,
        'value' => $months,
        'class' => 'form-control',
    ]);
    echo html_writer::div(get_string('setting_instr_validity_months_desc', 'local_tm_certification'), 'form-text text-muted');
    echo html_writer::end_div();
    echo html_writer::end_div();
}

echo html_writer::start_div('form-group row');
echo html_writer::start_div('col-md-9 offset-md-3');
echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'value' => get_string('instructor_validity_save', 'local_tm_certification'),
    'class' => 'aicc-btn aicc-btn--primary',
]);
echo html_writer::end_div();
echo html_writer::end_div();
echo html_writer::end_tag('form');
echo html_writer::end_div(); // aicc-panel (validity)

echo html_writer::start_div('aicc-panel');
echo html_writer::tag('h3', get_string('instructor_levels_section', 'local_tm_certification'),
    ['class' => 'aicc-panel__title']);
echo html_writer::tag('p', get_string('instructor_levels_intro', 'local_tm_certification'), ['class' => 'text-muted']);
echo html_writer::tag('p', get_string('instructor_levels_validity_hint', 'local_tm_certification'), ['class' => 'text-muted']);
echo html_writer::tag('p', get_string('dash_admin_instructor_scope_note', 'local_tm_certification'), ['class' => 'text-muted']);
foreach ($levels as $lv => $label) {
    $months = catalog_manager::instructor_validity_months($lv);
    echo dashboard_helper::render_pill([
        'label' => get_string('instructor_levels_validity_item', 'local_tm_certification', (object)[
            'level' => $label,
            'months' => $months,
        ]),
        'mod' => 'dim',
    ]) . ' ';
}
echo html_writer::empty_tag('br');
echo html_writer::empty_tag('br');

$hidden = array_merge(
    ['q' => $iq, 'level' => $ilevel, 'qual' => $iqual, 'activity' => $iactivity, 'new' => $ionlynew, 'asof' => $iasof],
    dashboard_date_filter::url_params($datefilter, false)
);
echo dashboard_date_filter::render_form($PAGE->url, $datefilter, [
    'q' => $iq,
    'level' => $ilevel,
    'qual' => $iqual,
    'activity' => $iactivity,
    'new' => $ionlynew,
    'asof' => $iasof,
]);
if ($iasof && $datefilter['tots'] !== null) {
    echo html_writer::div(get_string('dash_admin_asof_limit', 'local_tm_certification'), 'text-muted');
}
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $PAGE->url->out(false)]);
foreach (dashboard_date_filter::url_params($datefilter, false) as $name => $value) {
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
}
if ($iasof) {
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'asof', 'value' => 1]);
}
echo html_writer::empty_tag('input', [
    'type' => 'text',
    'name' => 'q',
    'value' => $iq,
    'placeholder' => get_string('dash_admin_search_instructor', 'local_tm_certification'),
    'class' => 'form-control',
]);
echo html_writer::select(session_manager::level_options(), 'level', $ilevel, ['' => get_string('all')], ['class' => 'custom-select']);
echo html_writer::select([
    'valid' => get_string('dash_admin_qual_valid', 'local_tm_certification'),
    'expiring' => get_string('dash_admin_qual_expiring', 'local_tm_certification'),
    'expired' => get_string('dash_admin_qual_expired', 'local_tm_certification'),
    'pending' => get_string('dash_admin_qual_pending', 'local_tm_certification'),
], 'qual', $iqual, ['' => get_string('dash_admin_qual', 'local_tm_certification')], ['class' => 'custom-select']);
echo html_writer::select([
    'active' => get_string('dash_admin_active', 'local_tm_certification'),
    'inactive' => get_string('dash_admin_inactive', 'local_tm_certification'),
], 'activity', $iactivity, ['' => get_string('dash_admin_activity', 'local_tm_certification')], ['class' => 'custom-select']);
echo html_writer::start_div('form-check');
echo html_writer::empty_tag('input', [
    'type' => 'checkbox',
    'name' => 'new',
    'id' => 'id_instructor_new',
    'value' => 1,
    'checked' => $ionlynew ? 'checked' : null,
    'class' => 'form-check-input',
]);
echo html_writer::tag('label', get_string('dash_admin_new_only', 'local_tm_certification'), [
    'class' => 'form-check-label',
    'for' => 'id_instructor_new',
]);
echo html_writer::end_div();
echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('search'), 'class' => 'aicc-btn aicc-btn--primary']);
echo html_writer::link(new moodle_url('/local/tm_certification/admin/instructors.php'), get_string('dash_filter_clear', 'local_tm_certification'), ['class' => 'aicc-btn aicc-btn--ghost']);
echo html_writer::link(
    new moodle_url('/local/tm_certification/admin/stats_export.php', array_merge(['kind' => 'instructors'], $hidden)),
    get_string('dash_stat_export_xlsx', 'local_tm_certification'),
    ['class' => 'aicc-btn aicc-btn--ghost']
);
echo html_writer::end_tag('form');

if (empty($matched)) {
    echo dashboard_helper::render_empty_state(get_string('instructor_levels_empty', 'local_tm_certification'));
}

foreach ($users as $u) {
    if (!isset($matched[(int)$u->id])) {
        continue;
    }
    $stat = $matched[(int)$u->id];
    $current = $matrix[(int)$u->id] ?? [];
    $profile = $profiles[(int)$u->id] ?? null;
    $certdate = !empty($profile->certifiedat) ? date('Y-m-d', (int)$profile->certifiedat) : '';
    $renewdate = !empty($profile->renewedat) ? date('Y-m-d', (int)$profile->renewedat) : '';
    echo html_writer::start_tag('form', ['method' => 'post', 'class' => 'tm-cert-card mb-3']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'userid', 'value' => (int)$u->id]);
    echo html_writer::tag('h4', fullname($u) . ' (' . s($u->email) . ')');
    $rate = ($stat['rate'] === null)
        ? get_string('dash_stat_rate_na', 'local_tm_certification')
        : number_format(((float)$stat['rate']) * 100, 1) . '%';
    echo html_writer::div(
        get_string('dash_admin_qual', 'local_tm_certification') . '：'
        . get_string('dash_admin_qual_' . $stat['qual'], 'local_tm_certification')
        . ' · '
        . get_string('cert_renewal_deadline_label', 'local_tm_certification')
        . catalog_manager::format_renewal_deadline_label([
            'status' => ($stat['qual'] === 'expired')
                ? catalog_manager::INSTR_STATUS_EXPIRED
                : (($stat['qual'] === 'pending')
                    ? catalog_manager::INSTR_STATUS_PENDING
                    : catalog_manager::INSTR_STATUS_VALID),
            'expiresat' => (int)$stat['expiresat'],
        ])
        . ' · '
        . (!empty($stat['active'])
            ? get_string('dash_admin_active', 'local_tm_certification')
            : (!empty($stat['in_pool'])
                ? get_string('dash_admin_inactive', 'local_tm_certification')
                : get_string('dash_admin_out_of_pool', 'local_tm_certification')))
        . ' · '
        . get_string('dash_stat_sessions_scope', 'local_tm_certification') . ' ' . (int)$stat['sessions']
        . ' · '
        . get_string('dash_stat_attempts_scope', 'local_tm_certification') . ' ' . (int)$stat['attempts']
        . ' · '
        . get_string('dash_stat_passed_scope', 'local_tm_certification') . ' ' . (int)$stat['passed']
        . ' · '
        . get_string('dash_stat_rate_scope', 'local_tm_certification') . ' ' . $rate,
        'text-muted mb-2'
    );
    if (catalog_manager::instructor_missing_stored_expiry((int)$u->id)) {
        echo html_writer::div(
            html_writer::span('!', 'aicc-qual-missing-expiry__mark', ['aria-hidden' => 'true'])
            . ' '
            . get_string('instructor_missing_expiry_warn', 'local_tm_certification'),
            'aicc-qual-missing-expiry',
            ['role' => 'status']
        );
    }
    foreach ($levels as $lv => $label) {
        $checked = !empty($current[$lv]) ? 'checked' : null;
        echo html_writer::start_div('form-check form-check-inline');
        echo '<label class="form-check-label">';
        echo '<input class="form-check-input" type="checkbox" name="levels[]" value="' . s($lv) . '" ' . $checked . '> ';
        echo s($label);
        echo '</label>';
        echo html_writer::end_div();
    }
    $certdateid = 'id_certifiedat_' . (int)$u->id;
    $renewdateid = 'id_renewedat_' . (int)$u->id;
    echo html_writer::start_div('mt-2 mb-2');
    echo html_writer::tag('label', get_string('instructor_certifiedat', 'local_tm_certification'), [
        'class' => 'mr-2',
        'for' => $certdateid,
    ]);
    echo html_writer::empty_tag('input', [
        'type' => 'date',
        'name' => 'certifiedat',
        'id' => $certdateid,
        'value' => $certdate,
        'class' => 'form-control d-inline-block mr-3',
        'style' => 'width: 180px;',
    ]);
    echo html_writer::tag('label', get_string('instructor_renewedat', 'local_tm_certification'), [
        'class' => 'mr-2',
        'for' => $renewdateid,
    ]);
    echo html_writer::empty_tag('input', [
        'type' => 'date',
        'name' => 'renewedat',
        'id' => $renewdateid,
        'value' => $renewdate,
        'class' => 'form-control d-inline-block',
        'style' => 'width: 180px;',
    ]);
    echo html_writer::end_div();
    echo html_writer::empty_tag('input', [
        'type' => 'submit',
        'class' => 'aicc-btn aicc-btn--primary aicc-btn--sm ml-2',
        'value' => get_string('savechanges'),
    ]);
    echo html_writer::end_tag('form');
}
echo html_writer::end_div(); // aicc-panel (levels)

$reviewhistory = instructor_video_manager::review_history(50);
echo html_writer::start_div('aicc-panel');
echo html_writer::tag('h3', get_string('instructor_qual_history', 'local_tm_certification'),
    ['class' => 'aicc-panel__title']);
if (empty($reviewhistory)) {
    echo dashboard_helper::render_empty_state(get_string('instructor_qual_history_empty', 'local_tm_certification'));
} else {
    echo html_writer::start_tag('ul', ['class' => 'aicc-instr-list']);
    foreach ($reviewhistory as $row) {
        $person = $DB->get_record('user', ['id' => (int)$row->userid], '*', IGNORE_MISSING);
        $reviewer = !empty($row->reviewedby)
            ? $DB->get_record('user', ['id' => (int)$row->reviewedby], '*', IGNORE_MISSING)
            : null;
        $line = ($person ? fullname($person) : ('#' . (int)$row->userid))
            . ' · ' . ($levels[$row->certlevel] ?? $row->certlevel)
            . ' · ' . get_string('video_status_' . $row->status, 'local_tm_certification')
            . ' · ' . userdate((int)$row->reviewedat);
        if ($reviewer) {
            $line .= ' · ' . fullname($reviewer);
        }
        if (!empty($row->reviewnote)) {
            $line .= ' · ' . $row->reviewnote;
        }
        echo html_writer::tag('li', s($line));
    }
    echo html_writer::end_tag('ul');
}
echo html_writer::end_div();

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
