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
require_once(__DIR__ . '/classes/instructor_qual_display.php');

use local_tm_certification\assessment_manager;
use local_tm_certification\catalog_manager;
use local_tm_certification\dashboard_helper;
use local_tm_certification\enrolment_manager;
use local_tm_certification\instructor_cert_helper;
use local_tm_certification\instructor_qual_display;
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
        'refresh' => '<path d="M20 12a8 8 0 1 1-2.2-5.5"/><path d="M20 5v5h-5"/>',
        'up' => '<path d="M12 19V6"/><path d="m7 11 5-5 5 5"/>',
    ];
    $path = $paths[$name] ?? $paths['award'];
    return '<svg class="aicc-qual-icon" viewBox="0 0 24 24" width="22" height="22" fill="none" '
        . 'stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . $path . '</svg>';
}

/**
 * Rank instructor levels for display-only comparisons.
 *
 * @param string $level
 * @return int
 */
function local_tm_certification_qual_level_rank(string $level): int {
    $order = ['basic' => 1, 'intermediate' => 2, 'advanced' => 3];
    return $order[$level] ?? 0;
}

/**
 * Display title for a video slot. Does not change the upload matrix.
 *
 * @param string $level
 * @param array $held
 * @param string $fallbackkey
 * @return string
 */
function local_tm_certification_qual_video_label(string $level, array $held, string $fallbackkey): string {
    if ($level === 'advanced' && !in_array('advanced', $held, true)) {
        return get_string('video_advanced_cert', 'local_tm_certification');
    }
    if (in_array($level, $held, true)) {
        return get_string('video_renew_' . $level, 'local_tm_certification');
    }
    return get_string($fallbackkey, 'local_tm_certification');
}

/**
 * Display-only tag and reason when a video slot is closed. Does not change the upload matrix.
 *
 * @param string $level
 * @param array $held
 * @param string $highest
 * @param string $status
 * @return array{tag:string,reason:string}
 */
function local_tm_certification_qual_closed_state(string $level, array $held, string $highest, string $status): array {
    $notopen = get_string('video_closed_not_open', 'local_tm_certification');
    if ($highest === '') {
        return [
            'tag' => $notopen,
            'reason' => get_string('video_closed_none', 'local_tm_certification'),
        ];
    }
    if ($status === catalog_manager::INSTR_STATUS_PENDING) {
        return [
            'tag' => $notopen,
            'reason' => get_string('video_closed_dates', 'local_tm_certification'),
        ];
    }
    $heldlevel = in_array($level, $held, true);
    if ($heldlevel && local_tm_certification_qual_level_rank($level) < local_tm_certification_qual_level_rank($highest)) {
        return [
            'tag' => get_string('video_closed_na', 'local_tm_certification'),
            'reason' => get_string('video_closed_highest_only', 'local_tm_certification'),
        ];
    }
    if ($heldlevel && $level === $highest && $status === catalog_manager::INSTR_STATUS_VALID) {
        return [
            'tag' => $notopen,
            'reason' => get_string('video_closed_valid', 'local_tm_certification'),
        ];
    }
    if ($status === catalog_manager::INSTR_STATUS_EXPIRED && $highest === 'basic' && $level !== 'basic') {
        return [
            'tag' => $notopen,
            'reason' => get_string('video_closed_basic_renew', 'local_tm_certification'),
        ];
    }
    if ($status === catalog_manager::INSTR_STATUS_EXPIRED && $highest === 'intermediate' && $level === 'advanced') {
        return [
            'tag' => $notopen,
            'reason' => get_string('video_closed_intermediate_renew', 'local_tm_certification'),
        ];
    }
    if (!$heldlevel && ($level === 'intermediate' || $level === 'advanced')
            && local_tm_certification_qual_level_rank($highest) < 2) {
        return [
            'tag' => $notopen,
            'reason' => get_string('video_closed_need_intermediate', 'local_tm_certification'),
        ];
    }
    return [
        'tag' => $notopen,
        'reason' => get_string('video_closed', 'local_tm_certification'),
    ];
}

$snap = instructor_qual_display::snapshot($userid);
$levels = $snap['levels'];
$held = $snap['held'];
$unified = $snap['unified'];
$matrix = instructor_video_manager::upload_matrix($userid);
$history = instructor_video_manager::history_for_user($userid);
$examinee = enrolment_manager::get_examinee_sessions($userid);
$highest = $snap['highest'];
$status = $snap['status'];
$maxbytes = instructor_video_manager::effective_max_bytes();
$teachsessions = $snap['teachsessions'];
$extendon = $snap['extendon'];
$eligible = $snap['eligible'];
$banner = $snap['banner'];

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('nav_instructor_qual', 'local_tm_certification'),
    get_string('instructor_qual_intro', 'local_tm_certification'),
    'instructor_qual'
);

echo html_writer::start_div('aicc-qual');

$statuslabel = empty($held)
    ? get_string('instructor_qual_none_short', 'local_tm_certification')
    : ($status === catalog_manager::INSTR_STATUS_EXPIRED
        ? get_string('instructor_qual_banner_expired_tag', 'local_tm_certification')
        : get_string('cert_instr_status_' . $status, 'local_tm_certification'));
$expirylabel = empty($held)
    ? get_string('instructor_qual_none_short', 'local_tm_certification')
    : ($snap['expireslabel'] !== ''
        ? $snap['expireslabel']
        : get_string('cert_renewal_deadline_pending', 'local_tm_certification'));

echo html_writer::start_div('aicc-qual-hero aicc-qual-hero--' . $banner['tone']);
echo html_writer::start_div('aicc-qual-hero__main');
echo html_writer::div(local_tm_certification_qual_icon('award'), 'aicc-qual-hero__icon');
echo html_writer::start_div('aicc-qual-hero__copy');
echo html_writer::div(get_string('instructor_qual_highest', 'local_tm_certification'), 'aicc-qual-metric__label');
echo html_writer::div(
    s($highest !== '' ? ($levels[$highest] ?? $highest) : get_string('instructor_qual_none_short', 'local_tm_certification')),
    'aicc-qual-hero__level'
);
echo html_writer::end_div();
echo html_writer::end_div();
echo html_writer::start_div('aicc-qual-hero__meta');
echo html_writer::start_div('aicc-qual-hero__chip');
echo html_writer::div(get_string('instructor_qual_validity', 'local_tm_certification'), 'aicc-qual-metric__label');
echo html_writer::span(s($statuslabel), 'aicc-qual-badge aicc-qual-badge--' . ($banner['tone'] === 'valid' ? 'held' : ($banner['tone'] === 'expired' ? 'fail' : ($banner['tone'] === 'warn' ? 'warn' : 'locked'))));
echo html_writer::end_div();
echo html_writer::start_div('aicc-qual-hero__chip');
echo html_writer::div(get_string('instructor_qual_expiry', 'local_tm_certification'), 'aicc-qual-metric__label');
echo html_writer::div(s($expirylabel), 'aicc-qual-hero__date');
echo html_writer::end_div();
echo html_writer::start_div('aicc-qual-hero__chip');
echo html_writer::div(get_string('instructor_qual_renew_title', 'local_tm_certification'), 'aicc-qual-metric__label');
echo html_writer::span(
    get_string($extendon ? 'instructor_qual_extend_on' : 'instructor_qual_extend_off', 'local_tm_certification'),
    'aicc-qual-badge ' . ($extendon ? 'aicc-qual-badge--open' : 'aicc-qual-badge--locked')
);
echo html_writer::end_div();
echo html_writer::end_div();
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
    echo html_writer::end_div();
}
echo html_writer::end_div();

echo html_writer::start_div('aicc-qual-board');
echo html_writer::start_div('aicc-qual-renew aicc-qual-renew--' . $banner['tone']);
echo html_writer::start_div('aicc-qual-renew__head');
echo html_writer::tag('h2', get_string('instructor_qual_next', 'local_tm_certification'), ['class' => 'aicc-qual-title']);
echo html_writer::span(s($banner['tag']), 'aicc-qual-badge aicc-qual-badge--' . (
    $banner['tone'] === 'valid' ? 'held' : ($banner['tone'] === 'expired' ? 'fail' : ($banner['tone'] === 'warn' ? 'warn' : 'locked'))
));
echo html_writer::end_div();
echo html_writer::div(s($banner['title']), 'aicc-qual-renew__title');
echo html_writer::div(s($banner['body']), 'aicc-qual-renew__lead');
echo html_writer::end_div();

echo html_writer::start_div('aicc-qual-progresscard');
echo html_writer::tag('h2', get_string('instructor_qual_renew_count', 'local_tm_certification'), ['class' => 'aicc-qual-title']);
$progresspct = $snap['teachneed'] > 0 ? min(100, (int)round(($snap['teachcount'] / $snap['teachneed']) * 100)) : 0;
if (!empty($banner['showprogress'])) {
    echo html_writer::div(
        get_string('instructor_qual_progress', 'local_tm_certification', (object)[
            'done' => $snap['teachcount'],
            'need' => $snap['teachneed'],
        ]),
        'aicc-qual-progresscard__num'
    );
    echo html_writer::start_div('aicc-qual-meter', ['role' => 'progressbar', 'aria-valuemin' => '0',
        'aria-valuemax' => (string)$snap['teachneed'], 'aria-valuenow' => (string)$snap['teachcount']]);
    echo html_writer::div('', 'aicc-qual-meter__bar', ['style' => 'width:' . $progresspct . '%']);
    echo html_writer::end_div();
} else if ($highest !== '' && $snap['expiresat'] > 0) {
    echo html_writer::div((string)$snap['teachcount'], 'aicc-qual-progresscard__num');
} else {
    echo html_writer::div('—', 'aicc-qual-progresscard__num');
}
if (!empty($teachsessions)) {
    echo html_writer::start_tag('ul', ['class' => 'aicc-qual-teach']);
    foreach ($teachsessions as $session) {
        echo html_writer::tag('li', s(($session->name ?? '') . ' · ' . session_manager::format_period((int)$session->starttime, (int)($session->endtime ?? 0))));
    }
    echo html_writer::end_tag('ul');
}
echo html_writer::end_div();
echo html_writer::end_div();

echo html_writer::start_div('aicc-qual-rules');
echo html_writer::tag('h2', get_string('instructor_qual_rules_title', 'local_tm_certification'), ['class' => 'aicc-qual-title']);
echo html_writer::start_div('aicc-qual-rules__grid');
foreach ($snap['rules'] as $rule) {
    echo html_writer::start_div('aicc-qual-rule');
    echo html_writer::div(local_tm_certification_qual_icon($rule['icon']), 'aicc-qual-rule__icon');
    echo html_writer::div(s($rule['title']), 'aicc-qual-rule__title');
    echo html_writer::div(s($rule['body']), 'aicc-qual-rule__body');
    echo html_writer::end_div();
}
echo html_writer::end_div();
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
        echo html_writer::tag('h3', local_tm_certification_qual_video_label($level, $held, $rule['labelkey']));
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
    echo html_writer::tag('h3', local_tm_certification_qual_video_label($level, $held, $rule['labelkey']));
    echo html_writer::span(get_string('video_upload_expand', 'local_tm_certification'), 'aicc-qual-video__hint aicc-qual-video__hint--closed');
    echo html_writer::span(get_string('video_upload_collapse', 'local_tm_certification'), 'aicc-qual-video__hint aicc-qual-video__hint--open');
    echo html_writer::end_tag('summary');
    $fileid = 'id_videofile_' . $level;
    $urlid = 'id_videourl_' . $level;
    echo html_writer::start_tag('form', [
        'method' => 'post',
        'enctype' => 'multipart/form-data',
        'action' => $PAGE->url->out(false),
        'class' => 'aicc-qual-upload',
        'data-max-bytes' => $maxbytes,
        'data-too-large' => get_string('error_video_too_large', 'local_tm_certification', display_size($maxbytes)),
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
    echo html_writer::div(get_string('video_drop_types', 'local_tm_certification', display_size($maxbytes)), 'aicc-qual-drop__meta');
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
        $closed = local_tm_certification_qual_closed_state($level, $held, $highest, $status);
        echo html_writer::div(s(local_tm_certification_qual_video_label($level, $held, $rule['labelkey'])), 'aicc-qual-lockcard__title');
        echo html_writer::span(s($closed['tag']), 'aicc-qual-badge aicc-qual-badge--locked');
        echo html_writer::end_div();
        echo html_writer::div(
            s($closed['reason']),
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
