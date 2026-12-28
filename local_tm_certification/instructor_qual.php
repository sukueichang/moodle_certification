<?php
/**
 * Instructor qualification lifecycle page.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/permissions_manager.php');
require_once(__DIR__ . '/classes/dashboard_helper.php');
require_once(__DIR__ . '/classes/catalog_manager.php');
require_once(__DIR__ . '/classes/session_manager.php');
require_once(__DIR__ . '/classes/instructor_video_manager.php');
require_once(__DIR__ . '/classes/instructor_cert_helper.php');
require_once(__DIR__ . '/classes/enrolment_manager.php');
require_once(__DIR__ . '/classes/assessment_manager.php');

use local_tm_certification\assessment_manager;
use local_tm_certification\catalog_manager;
use local_tm_certification\dashboard_helper;
use local_tm_certification\enrolment_manager;
use local_tm_certification\instructor_cert_helper;
use local_tm_certification\instructor_video_manager;
use local_tm_certification\permissions_manager;
use local_tm_certification\session_manager;

require_login();
permissions_manager::require_view_access();
if (!permissions_manager::user_can_instruct()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/instructor_qual.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('nav_instructor_qual', 'local_tm_certification'));
$PAGE->set_heading(get_string('nav_instructor_qual', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();
$PAGE->requires->js(dashboard_helper::asset_url('/local/tm_certification/javascript/instructor_qual.js'));

$userid = (int)$USER->id;
instructor_cert_helper::maybe_grant_for_userid($userid);
if (optional_param('submitvideo', 0, PARAM_INT) && confirm_sesskey()) {
    $level = required_param('videolevel', PARAM_ALPHANUMEXT);
    $url = trim(optional_param('videourl', '', PARAM_RAW_TRIMMED));
    $file = $_FILES['videofile'] ?? null;
    try {
        instructor_video_manager::submit($userid, $level, $url, $file);
        redirect($PAGE->url, get_string('video_submitted', 'local_tm_certification'), null,
            \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $e) {
        redirect($PAGE->url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

/**
 * Inline icon for the qualification page.
 *
 * @param string $name
 * @return string
 */
function local_tm_certification_qual_icon(string $name): string {
    $paths = [
        'award' => '<circle cx="12" cy="9" r="5"/><path d="M8.5 13.5 7 21l5-2.5L17 21l-1.5-7.5"/>',
        'shield' => '<path d="M12 3 5 6v6c0 4.5 3 7.5 7 9 4-1.5 7-4.5 7-9V6l-7-3z"/><path d="m9 12 2 2 4-4"/>',
        'clock' => '<circle cx="12" cy="12" r="8"/><path d="M12 8v5l3 2"/>',
        'lock' => '<rect x="6" y="11" width="12" height="9" rx="2"/><path d="M9 11V8a3 3 0 0 1 6 0v3"/>',
        'check' => '<path d="m5 12 4 4 10-10"/>',
        'upload' => '<path d="M12 16V5"/><path d="m8 9 4-4 4 4"/><path d="M5 19h14"/>',
        'link' => '<path d="M10 14a4 4 0 0 1 0-6l2-2a4 4 0 0 1 6 6l-1 1"/><path d="M14 10a4 4 0 0 1 0 6l-2 2a4 4 0 0 1-6-6l1-1"/>',
        'video' => '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3z"/>',
    ];
    $path = $paths[$name] ?? $paths['award'];
    return '<svg class="aicc-qual-icon" viewBox="0 0 24 24" width="22" height="22" fill="none" '
        . 'stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . $path . '</svg>';
}

/**
 * Display-only reason when a video slot is closed. Does not change the upload matrix.
 *
 * @param string $level
 * @param string $highest
 * @param string $status
 * @return string
 */
function local_tm_certification_qual_closed_reason(string $level, string $highest, string $status): string {
    if ($highest === '') {
        return get_string('video_closed_none', 'local_tm_certification');
    }
    if ($status === catalog_manager::INSTR_STATUS_PENDING) {
        return get_string('video_closed_dates', 'local_tm_certification');
    }
    if ($status === catalog_manager::INSTR_STATUS_VALID) {
        if ($highest === 'intermediate' && $level !== 'advanced') {
            return get_string('video_closed_advanced_open', 'local_tm_certification', get_string('level_' . $level, 'local_tm_certification'));
        }
        return get_string('video_closed_valid', 'local_tm_certification');
    }
    if ($highest === 'basic' && $level !== 'basic') {
        return get_string('video_closed_basic_renew', 'local_tm_certification');
    }
    if ($highest === 'intermediate' && $level === 'advanced') {
        return get_string('video_closed_intermediate_renew', 'local_tm_certification');
    }
    if ($highest === 'intermediate' && $level === 'basic') {
        return get_string('video_closed_other_level', 'local_tm_certification');
    }
    if ($highest === 'advanced' && $level !== 'advanced') {
        return get_string('video_closed_other_level', 'local_tm_certification');
    }
    return get_string('video_closed', 'local_tm_certification');
}

$levels = session_manager::level_options();
$held = catalog_manager::get_user_instructor_levels($userid);
$unified = catalog_manager::get_instructor_unified_status($userid);
$matrix = instructor_video_manager::upload_matrix($userid);
$history = instructor_video_manager::history_for_user($userid);
$examinee = enrolment_manager::get_examinee_sessions($userid);
$highest = (string)($unified['level'] ?? '');
$status = (string)($unified['status'] ?? catalog_manager::INSTR_STATUS_PENDING);
$maxbytes = instructor_video_manager::effective_max_bytes();
$teachsessions = [];
if ($highest !== '' && !empty($unified['expiresat']) && !empty($unified['anchor'])) {
    $teachsessions = catalog_manager::instructor_qualifying_teaching_sessions($userid, (object)[
        'periodstart' => $unified['anchor'],
        'expiresat' => $unified['expiresat'],
    ]);
}
$extendon = catalog_manager::instructor_extend_by_teaching();
$eligible = $extendon && !empty($unified['expiresat']) && !empty($teachsessions);

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('nav_instructor_qual', 'local_tm_certification'),
    get_string('instructor_qual_intro', 'local_tm_certification'),
    'instructor_qual'
);

echo html_writer::start_div('aicc-qual');

echo html_writer::start_div('aicc-qual-summary');
$summary = [
    [
        'icon' => 'award',
        'label' => get_string('instructor_qual_highest', 'local_tm_certification'),
        'value' => $highest !== '' ? ($levels[$highest] ?? $highest) : get_string('instructor_qual_none_short', 'local_tm_certification'),
        'tone' => $highest !== '' ? 'neutral' : 'muted',
    ],
    [
        'icon' => 'shield',
        'label' => get_string('instructor_qual_validity', 'local_tm_certification'),
        'value' => empty($held)
            ? get_string('instructor_qual_none_short', 'local_tm_certification')
            : get_string('cert_instr_status_' . $status, 'local_tm_certification'),
        'tone' => empty($held) ? 'muted' : $status,
    ],
    [
        'icon' => 'clock',
        'label' => get_string('instructor_qual_expiry', 'local_tm_certification'),
        'value' => empty($held)
            ? get_string('instructor_qual_none_short', 'local_tm_certification')
            : (!empty($unified['expiresat'])
                ? catalog_manager::format_renewal_deadline_label($unified)
                : get_string('cert_renewal_deadline_pending', 'local_tm_certification')),
        'tone' => $status === catalog_manager::INSTR_STATUS_EXPIRED ? 'expired' : 'neutral',
    ],
];
foreach ($summary as $card) {
    echo html_writer::start_div('aicc-qual-metric aicc-qual-metric--' . $card['tone']);
    echo html_writer::div(local_tm_certification_qual_icon($card['icon']), 'aicc-qual-metric__icon');
    echo html_writer::div(s($card['label']), 'aicc-qual-metric__label');
    echo html_writer::div(s($card['value']), 'aicc-qual-metric__value');
    echo html_writer::end_div();
}
echo html_writer::end_div();

echo html_writer::start_div('aicc-qual-levels');
foreach (['basic', 'intermediate', 'advanced'] as $level) {
    $owned = in_array($level, $held, true);
    $cardclass = 'aicc-qual-level' . ($owned ? ' is-held' : ' is-locked');
    if ($owned && $level === $highest) {
        $cardclass .= ' is-highest';
    }
    if ($owned && $status === catalog_manager::INSTR_STATUS_EXPIRED) {
        $cardclass .= ' is-expired';
    }
    echo html_writer::start_div($cardclass);
    echo html_writer::div(
        local_tm_certification_qual_icon($owned ? 'check' : 'lock'),
        'aicc-qual-level__icon'
    );
    echo html_writer::div(s($levels[$level] ?? $level), 'aicc-qual-level__name');
    $badge = $owned
        ? get_string('instructor_qual_held', 'local_tm_certification')
        : get_string('instructor_qual_unheld', 'local_tm_certification');
    echo html_writer::span($badge, 'aicc-qual-badge ' . ($owned ? 'aicc-qual-badge--held' : 'aicc-qual-badge--locked'));
    if ($owned && $level === $highest) {
        echo html_writer::span(
            get_string('instructor_qual_highest_badge', 'local_tm_certification'),
            'aicc-qual-badge aicc-qual-badge--highest'
        );
    }
    echo html_writer::end_div();
}
echo html_writer::end_div();

echo html_writer::start_div('aicc-qual-renew' . ($eligible ? ' is-met' : ' is-open'));
echo html_writer::start_div('aicc-qual-renew__head');
echo html_writer::tag('h2', get_string('instructor_qual_renew_title', 'local_tm_certification'), ['class' => 'aicc-qual-title']);
echo html_writer::span(
    get_string($eligible ? 'instructor_qual_renew_met' : 'instructor_qual_renew_unmet', 'local_tm_certification'),
    'aicc-qual-badge ' . ($eligible ? 'aicc-qual-badge--held' : 'aicc-qual-badge--warn')
);
echo html_writer::end_div();
echo html_writer::div(
    get_string($eligible ? 'instructor_qual_extend_yes' : 'instructor_qual_extend_no', 'local_tm_certification'),
    'aicc-qual-renew__lead'
);
echo html_writer::start_div('aicc-qual-renew__grid');
echo html_writer::start_div('aicc-qual-renew__stat');
echo html_writer::div((string)count($teachsessions), 'aicc-qual-renew__num');
echo html_writer::div(get_string('instructor_qual_renew_count', 'local_tm_certification'), 'aicc-qual-renew__caption');
echo html_writer::end_div();
echo html_writer::start_tag('ul', ['class' => 'aicc-qual-checks']);
$checks = [
    [$extendon, get_string($extendon ? 'instructor_qual_check_setting' : 'instructor_qual_check_setting_off', 'local_tm_certification')],
    [!empty($unified['expiresat']), get_string('instructor_qual_check_expiry', 'local_tm_certification')],
    [!empty($teachsessions), get_string('instructor_qual_check_teaching', 'local_tm_certification',
        $highest !== '' ? ($levels[$highest] ?? $highest) : get_string('instructor_qual_none_short', 'local_tm_certification'))],
];
foreach ($checks as $check) {
    echo html_writer::tag(
        'li',
        html_writer::span($check[0] ? '✓' : '–', 'aicc-qual-checks__mark') . s($check[1]),
        ['class' => $check[0] ? 'is-done' : 'is-todo']
    );
}
echo html_writer::end_tag('ul');
echo html_writer::end_div();
if (!empty($teachsessions)) {
    echo html_writer::start_tag('ul', ['class' => 'aicc-qual-teach']);
    foreach ($teachsessions as $session) {
        echo html_writer::tag('li', s(($session->name ?? '') . ' · ' . session_manager::format_period((int)$session->starttime, (int)($session->endtime ?? 0))));
    }
    echo html_writer::end_tag('ul');
}
echo html_writer::end_div();

echo html_writer::start_div('aicc-qual-videos');
echo html_writer::start_div('aicc-qual-sectionhead');
echo html_writer::tag('h2', get_string('instructor_qual_videos', 'local_tm_certification'), ['class' => 'aicc-qual-title']);
echo html_writer::div(
    get_string('video_upload_limit_hint', 'local_tm_certification', display_size($maxbytes)),
    'aicc-qual-hint'
);
echo html_writer::end_div();

$openlevels = [];
$lockedlevels = [];
foreach ($matrix as $level => $rule) {
    if (!empty($rule['open']) || instructor_video_manager::pending_for_user_level($userid, $level)) {
        $openlevels[$level] = $rule;
    } else {
        $lockedlevels[$level] = $rule;
    }
}

foreach ($openlevels as $level => $rule) {
    $pending = instructor_video_manager::pending_for_user_level($userid, $level);
    if ($pending) {
        echo html_writer::start_div('aicc-qual-video is-open is-pending');
        echo html_writer::start_div('aicc-qual-video__head');
        echo html_writer::div(local_tm_certification_qual_icon('video'), 'aicc-qual-video__icon');
        echo html_writer::tag('h3', get_string($rule['labelkey'], 'local_tm_certification'));
        echo html_writer::span(
            get_string('video_status_pending', 'local_tm_certification'),
            'aicc-qual-badge aicc-qual-badge--warn'
        );
        echo html_writer::end_div();
        echo html_writer::div(get_string('video_pending_wait', 'local_tm_certification'), 'aicc-qual-video__note');
        echo html_writer::end_div();
        continue;
    }
    echo html_writer::start_tag('details', ['class' => 'aicc-qual-video is-open']);
    echo html_writer::start_tag('summary', ['class' => 'aicc-qual-video__head']);
    echo html_writer::div(local_tm_certification_qual_icon('video'), 'aicc-qual-video__icon');
    echo html_writer::tag('h3', get_string($rule['labelkey'], 'local_tm_certification'));
    echo html_writer::span(get_string('video_upload_expand', 'local_tm_certification'), 'aicc-qual-video__hint aicc-qual-video__hint--closed');
    echo html_writer::span(get_string('video_upload_collapse', 'local_tm_certification'), 'aicc-qual-video__hint aicc-qual-video__hint--open');
    echo html_writer::span(
        get_string('instructor_qual_video_open', 'local_tm_certification'),
        'aicc-qual-badge aicc-qual-badge--open'
    );
    echo html_writer::end_tag('summary');
    $fileid = 'id_videofile_' . $level;
    $urlid = 'id_videourl_' . $level;
    echo html_writer::start_tag('form', [
        'method' => 'post',
        'enctype' => 'multipart/form-data',
        'action' => $PAGE->url->out(false),
        'class' => 'aicc-qual-upload',
        'data-max-bytes' => $maxbytes,
        'data-too-large' => get_string('error_video_too_large', 'local_tm_certification'),
        'data-need-source' => get_string('video_need_source', 'local_tm_certification'),
        'data-uploading' => get_string('video_uploading', 'local_tm_certification'),
    ]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'submitvideo', 'value' => 1]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'videolevel', 'value' => $level]);
    echo html_writer::div(get_string('video_file_or_url', 'local_tm_certification'), 'aicc-qual-video__note');
    echo html_writer::start_div('aicc-qual-switch', ['role' => 'tablist']);
    echo html_writer::tag('button', get_string('video_file_label', 'local_tm_certification'), [
        'type' => 'button',
        'class' => 'aicc-qual-switch__btn is-active',
        'data-mode' => 'file',
    ]);
    echo html_writer::tag('button', get_string('video_url_label', 'local_tm_certification'), [
        'type' => 'button',
        'class' => 'aicc-qual-switch__btn',
        'data-mode' => 'url',
    ]);
    echo html_writer::end_div();
    echo html_writer::start_div('aicc-qual-drop', ['data-mode-panel' => 'file']);
    echo html_writer::div(local_tm_certification_qual_icon('upload'), 'aicc-qual-drop__icon');
    echo html_writer::div(get_string('video_drop_hint', 'local_tm_certification'), 'aicc-qual-drop__title');
    echo html_writer::div(get_string('video_drop_types', 'local_tm_certification'), 'aicc-qual-drop__meta');
    echo html_writer::tag('label', get_string('video_choose_file', 'local_tm_certification'), [
        'class' => 'aicc-btn aicc-btn--ghost',
        'for' => $fileid,
    ]);
    echo html_writer::empty_tag('input', [
        'type' => 'file',
        'name' => 'videofile',
        'id' => $fileid,
        'accept' => 'video/mp4,video/webm,video/quicktime,.mp4,.webm,.mov,.m4v',
        'class' => 'aicc-qual-file',
    ]);
    echo html_writer::div('', 'aicc-qual-filepicked');
    echo html_writer::end_div();
    echo html_writer::start_div('aicc-qual-url', ['data-mode-panel' => 'url', 'hidden' => 'hidden']);
    echo html_writer::tag('label', get_string('video_url_label', 'local_tm_certification'), ['for' => $urlid]);
    echo html_writer::empty_tag('input', [
        'type' => 'url',
        'name' => 'videourl',
        'id' => $urlid,
        'placeholder' => get_string('video_url_placeholder', 'local_tm_certification'),
        'class' => 'aicc-qual-input',
        'disabled' => 'disabled',
    ]);
    echo html_writer::end_div();
    echo html_writer::start_div('aicc-qual-progress', ['hidden' => 'hidden']);
    echo html_writer::div('', 'aicc-qual-progress__bar');
    echo html_writer::div('0%', 'aicc-qual-progress__text');
    echo html_writer::end_div();
    echo html_writer::div('', 'aicc-qual-upload__error');
    echo html_writer::tag('button', get_string('video_submit', 'local_tm_certification'), [
        'type' => 'submit',
        'class' => 'aicc-btn aicc-btn--primary',
    ]);
    echo html_writer::end_tag('form');
    echo html_writer::end_tag('details');
}

if (!empty($lockedlevels)) {
    echo html_writer::start_div('aicc-qual-locked');
    foreach ($lockedlevels as $level => $rule) {
        echo html_writer::start_div('aicc-qual-lockcard');
        echo html_writer::div(local_tm_certification_qual_icon('lock'), 'aicc-qual-lockcard__icon');
        echo html_writer::start_div('aicc-qual-lockcard__body');
        echo html_writer::start_div('aicc-qual-lockcard__head');
        echo html_writer::div(s(get_string($rule['labelkey'], 'local_tm_certification')), 'aicc-qual-lockcard__title');
        echo html_writer::span(get_string('video_closed', 'local_tm_certification'), 'aicc-qual-badge aicc-qual-badge--locked');
        echo html_writer::end_div();
        echo html_writer::div(
            s(local_tm_certification_qual_closed_reason($level, $highest, $status)),
            'aicc-qual-lockcard__reason'
        );
        echo html_writer::end_div();
        echo html_writer::end_div();
    }
    echo html_writer::end_div();
}
echo html_writer::end_div();

echo html_writer::start_div('aicc-qual-split');

echo html_writer::start_div('aicc-qual-panel');
echo html_writer::tag('h2', get_string('instructor_qual_sessions', 'local_tm_certification'), ['class' => 'aicc-qual-title']);
$sessionrows = [];
foreach ($examinee as $session) {
    if (!instructor_cert_helper::is_instructor_session($session)) {
        continue;
    }
    $eval = assessment_manager::evaluate_overall((int)$session->enrolid);
    $teach = (int)($session->teachstatus ?? instructor_cert_helper::TEACH_PENDING);
    $teachkey = 'teach_pending';
    if ($teach === instructor_cert_helper::TEACH_PASS) {
        $teachkey = 'teach_pass';
    } else if ($teach === instructor_cert_helper::TEACH_FAIL) {
        $teachkey = 'teach_fail';
    }
    $sessionrows[] = [
        'name' => (string)($session->name ?? ''),
        'level' => (string)($levels[$session->certlevel] ?? $session->certlevel),
        'when' => session_manager::format_period((int)$session->starttime, (int)($session->endtime ?? 0)),
        'exam' => !empty($eval['overall'])
            ? get_string('instructor_qual_exam_pass', 'local_tm_certification')
            : get_string('instructor_qual_exam_pending', 'local_tm_certification'),
        'examok' => !empty($eval['overall']),
        'teach' => get_string($teachkey, 'local_tm_certification'),
        'teachok' => $teach === instructor_cert_helper::TEACH_PASS,
        'teachfail' => $teach === instructor_cert_helper::TEACH_FAIL,
    ];
}
if (empty($sessionrows)) {
    echo html_writer::div(get_string('instructor_qual_sessions_empty', 'local_tm_certification'), 'aicc-qual-empty');
} else {
    echo html_writer::start_div('aicc-qual-tablewrap');
    echo html_writer::start_tag('table', ['class' => 'aicc-qual-table']);
    echo html_writer::start_tag('thead');
    echo html_writer::start_tag('tr');
    foreach (['instructor_qual_col_session', 'instructor_qual_col_level', 'instructor_qual_col_when',
            'instructor_qual_col_exam', 'teach_col'] as $col) {
        echo html_writer::tag('th', get_string($col, 'local_tm_certification'));
    }
    echo html_writer::end_tag('tr');
    echo html_writer::end_tag('thead');
    echo html_writer::start_tag('tbody');
    foreach ($sessionrows as $row) {
        echo html_writer::start_tag('tr');
        echo html_writer::tag('td', s($row['name']));
        echo html_writer::tag('td', s($row['level']));
        echo html_writer::tag('td', s($row['when']));
        echo html_writer::tag('td', html_writer::span(s($row['exam']),
            'aicc-qual-badge ' . ($row['examok'] ? 'aicc-qual-badge--held' : 'aicc-qual-badge--warn')));
        $teachclass = 'aicc-qual-badge--locked';
        if ($row['teachok']) {
            $teachclass = 'aicc-qual-badge--held';
        } else if ($row['teachfail']) {
            $teachclass = 'aicc-qual-badge--fail';
        }
        echo html_writer::tag('td', html_writer::span(s($row['teach']), 'aicc-qual-badge ' . $teachclass));
        echo html_writer::end_tag('tr');
    }
    echo html_writer::end_tag('tbody');
    echo html_writer::end_tag('table');
    echo html_writer::end_div();
}
echo html_writer::end_div();

echo html_writer::start_div('aicc-qual-panel');
echo html_writer::tag('h2', get_string('instructor_qual_history', 'local_tm_certification'), ['class' => 'aicc-qual-title']);
if (empty($history)) {
    echo html_writer::div(get_string('instructor_qual_history_empty', 'local_tm_certification'), 'aicc-qual-empty');
} else {
    echo html_writer::start_div('aicc-qual-tablewrap');
    echo html_writer::start_tag('table', ['class' => 'aicc-qual-table']);
    echo html_writer::start_tag('thead');
    echo html_writer::start_tag('tr');
    foreach (['instructor_qual_col_when', 'instructor_qual_col_level', 'instructor_qual_col_status',
            'instructor_qual_col_detail'] as $col) {
        echo html_writer::tag('th', get_string($col, 'local_tm_certification'));
    }
    echo html_writer::end_tag('tr');
    echo html_writer::end_tag('thead');
    echo html_writer::start_tag('tbody');
    foreach ($history as $row) {
        $statuskey = 'video_status_' . $row->status;
        $badge = 'aicc-qual-badge--warn';
        if ((string)$row->status === instructor_video_manager::STATUS_PASS) {
            $badge = 'aicc-qual-badge--held';
        } else if ((string)$row->status === instructor_video_manager::STATUS_FAIL) {
            $badge = 'aicc-qual-badge--fail';
        }
        $detail = '';
        if ((string)$row->sourcetype === 'url' && !empty($row->videourl)) {
            $detail = html_writer::link($row->videourl, s($row->videourl), ['target' => '_blank', 'rel' => 'noopener']);
        } else if ((string)$row->sourcetype === 'file') {
            $fileurl = instructor_video_manager::file_url((int)$row->id);
            if ($fileurl) {
                $detail = html_writer::link($fileurl, get_string('video_open_file', 'local_tm_certification'));
            }
        }
        if (!empty($row->reviewnote)) {
            $detail .= ($detail !== '' ? ' · ' : '') . s($row->reviewnote);
        }
        echo html_writer::start_tag('tr');
        echo html_writer::tag('td', s(userdate((int)$row->timecreated)));
        echo html_writer::tag('td', s($levels[$row->certlevel] ?? $row->certlevel));
        echo html_writer::tag('td', html_writer::span(get_string($statuskey, 'local_tm_certification'),
            'aicc-qual-badge ' . $badge));
        echo html_writer::tag('td', $detail !== '' ? $detail : '—');
        echo html_writer::end_tag('tr');
    }
    echo html_writer::end_tag('tbody');
    echo html_writer::end_tag('table');
    echo html_writer::end_div();
}
echo html_writer::end_div();

echo html_writer::end_div();
echo html_writer::end_div();

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
