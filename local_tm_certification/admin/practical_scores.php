<?php
/**
 * Enter / view practical assessment for a certification session.
 * Manual components: score entry. Attendance components: read 〔參〕/〔缺〕 status.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/session_manager.php');
require_once(__DIR__ . '/../classes/enrolment_manager.php');
require_once(__DIR__ . '/../classes/assessment_manager.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');

use local_tm_certification\assessment_manager;
use local_tm_certification\dashboard_helper;
use local_tm_certification\enrolment_manager;
use local_tm_certification\permissions_manager;
use local_tm_certification\session_manager;

require_login();
$sessionid = required_param('sessionid', PARAM_INT);
$session = session_manager::get_session($sessionid);

$canmanage = permissions_manager::user_can_manage() || permissions_manager::user_can_approve();
$caninstruct = permissions_manager::user_can_instruct()
    && session_manager::instructor_can_manage_session($session, (int)$USER->id);
if (!$canmanage && !$caninstruct) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/practical_scores.php', ['sessionid' => $sessionid])));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('practical_page_title', 'local_tm_certification'));
$PAGE->set_heading(get_string('practical_page_title', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();

$level = (string)$session->certlevel;
assessment_manager::ensure_blueprint($level);
$manuals = assessment_manager::get_components($level, assessment_manager::TYPE_MANUAL);
$attendances = assessment_manager::get_components($level, assessment_manager::TYPE_ATTENDANCE);
$practicals = array_merge($attendances, $manuals);
$haswritten = assessment_manager::has_written_exam($level);
$rosterurl = dashboard_helper::with_plugin_return(new moodle_url('/local/tm_certification/admin/roster.php', ['sessionid' => $sessionid]));

if (optional_param('save', 0, PARAM_INT) && confirm_sesskey()) {
    $ok = 0;
    $fail = 0;
    $attwarn = 0;
    foreach ($manuals as $comp) {
        $scores = optional_param_array('score_' . (int)$comp->id, [], PARAM_RAW);
        foreach ($scores as $enrolid => $raw) {
            $enrolid = (int)$enrolid;
            $raw = trim((string)$raw);
            if ($raw === '') {
                continue;
            }
            if (!is_numeric($raw)) {
                $fail++;
                continue;
            }
            $score = (float)$raw;
            if ($score < 0 || $score > 100) {
                $fail++;
                continue;
            }
            try {
                $result = assessment_manager::save_component_score(
                    $enrolid,
                    (int)$comp->id,
                    $score,
                    (int)$USER->id
                );
                $ok++;
                require_once(__DIR__ . '/../classes/instructor_cert_helper.php');
                \local_tm_certification\instructor_cert_helper::maybe_grant_qualification($enrolid);
                if (!empty($result['attendance']) && empty($result['attendance']['ok'])) {
                    $attwarn++;
                }
            } catch (Throwable $e) {
                $fail++;
            }
        }
    }
    $msg = get_string('practical_save_result', 'local_tm_certification', (object)[
        'ok' => $ok,
        'fail' => $fail,
    ]);
    if ($attwarn > 0) {
        $msg .= ' ' . get_string('practical_attendance_partial', 'local_tm_certification', $attwarn);
    }
    redirect($PAGE->url, $msg, null, $fail > 0
        ? \core\output\notification::NOTIFY_WARNING
        : \core\output\notification::NOTIFY_SUCCESS);
}

$roster = enrolment_manager::get_session_roster($sessionid);
$count = count($roster);

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('practical_page_title', 'local_tm_certification'),
    format_string($session->name),
    'sessions'
);

echo html_writer::start_div('aicc-panel');
echo html_writer::start_div('tm-cert-facts');
echo dashboard_helper::render_pill(['label' => format_string($session->name), 'mod' => '']);
echo dashboard_helper::render_pill([
    'label' => session_manager::format_period((int)$session->starttime, (int)$session->endtime),
    'mod' => '',
]);
echo dashboard_helper::render_pill([
    'label' => get_string('dash_session_people', 'local_tm_certification', $count),
    'mod' => '',
]);
foreach ($attendances as $comp) {
    echo dashboard_helper::render_pill([
        'label' => $comp->label . ' · ' . get_string('assess_pass_via_present', 'local_tm_certification'),
        'mod' => 'info',
    ]);
}
foreach ($manuals as $comp) {
    $th = format_float((float)$comp->passscore, ((float)$comp->passscore == floor((float)$comp->passscore)) ? 0 : 1);
    echo dashboard_helper::render_pill([
        'label' => $comp->label . ' ≥ ' . $th,
        'mod' => '',
    ]);
}
if ($haswritten) {
    echo dashboard_helper::render_pill([
        'label' => get_string('practical_needs_written', 'local_tm_certification'),
        'mod' => 'info',
    ]);
} else {
    echo dashboard_helper::render_pill([
        'label' => get_string('written_not_required', 'local_tm_certification'),
        'mod' => 'dim',
    ]);
}
echo html_writer::end_div();
echo html_writer::start_div('aicc-page-actions');
echo html_writer::link($rosterurl, get_string('roster_back_list', 'local_tm_certification'),
    ['class' => 'aicc-btn aicc-btn--ghost']);
echo html_writer::end_div();
echo html_writer::end_div();

if (!empty($attendances)) {
    echo dashboard_helper::render_alert(get_string('practical_attendance_readonly_hint', 'local_tm_certification'), 'info');
}
if ($haswritten) {
    echo dashboard_helper::render_alert(get_string('practical_written_hint_short', 'local_tm_certification'), 'info');
}

echo html_writer::start_div('aicc-panel');
echo html_writer::tag('h2', get_string('practical_section_title', 'local_tm_certification'),
    ['class' => 'aicc-panel__title']);

if (empty($practicals)) {
    echo dashboard_helper::render_alert(get_string('practical_no_manuals', 'local_tm_certification'), 'info');
} else if (empty($roster)) {
    echo dashboard_helper::render_empty_state(
        get_string('enrol_empty_title', 'local_tm_certification') . ' — '
        . get_string('practical_empty_hint', 'local_tm_certification')
    );
    echo html_writer::div(
        html_writer::link($rosterurl, get_string('practical_goto_roster', 'local_tm_certification'),
            ['class' => 'aicc-btn aicc-btn--primary']),
        'aicc-page-actions'
    );
} else {
    $hasmanual = !empty($manuals);
    if ($hasmanual) {
        echo html_writer::start_tag('form', [
            'method' => 'post',
            'action' => $PAGE->url->out(false),
            'class' => 'tm-cert-score-form',
        ]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'save', 'value' => 1]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sessionid', 'value' => $sessionid]);
    }

    $mkcell = static function(string $html, string $class = ''): html_table_cell {
        $cell = new html_table_cell($html);
        if ($class !== '') {
            $cell->attributes['class'] = $class;
        }
        return $cell;
    };

    $scoretable = new html_table();
    $scoretable->attributes['class'] = 'aicc-table aicc-table--dense tm-cert-score-table';
    $scoretable->head = [
        get_string('fullname'),
        get_string('candidate_id', 'local_tm_certification'),
    ];
    foreach ($practicals as $comp) {
        $scoretable->head[] = s($comp->label);
        $scoretable->head[] = get_string('practical_result_short', 'local_tm_certification');
    }
    if ($haswritten) {
        $scoretable->head[] = get_string('written_result_short', 'local_tm_certification');
    }

    foreach ($roster as $row) {
        $cells = [];
        $cells[] = $mkcell(s(trim((string)$row->lastname . (string)$row->firstname)), 'tm-cert-row-name');
        $cells[] = $mkcell(s((string)($row->candidateid ?? $row->username)), 'tm-cert-id');

        foreach ($practicals as $comp) {
            if ((string)$comp->type === assessment_manager::TYPE_ATTENDANCE) {
                $r = assessment_manager::check_attendance_component((int)$row->userid, $comp, $session);
                $cell = html_writer::span(get_string('assess_type_attendance', 'local_tm_certification'), 'text-muted');
                if (!empty($r['pending'])) {
                    $passpill = dashboard_helper::render_pill([
                        'label' => get_string('practical_pending', 'local_tm_certification'),
                        'mod' => 'dim',
                    ]);
                } else if (!empty($r['passed'])) {
                    $passpill = dashboard_helper::render_pill([
                        'label' => get_string('practical_pass', 'local_tm_certification'),
                        'mod' => 'ok',
                    ]);
                } else {
                    $passpill = dashboard_helper::render_pill([
                        'label' => get_string('practical_fail', 'local_tm_certification'),
                        'mod' => 'bad',
                    ]);
                }
                $cells[] = $mkcell($cell);
                $cells[] = $mkcell($passpill);
                continue;
            }

            $r = assessment_manager::get_manual_result((int)$row->id, (int)$comp->id);
            if ($r['pending'] && (string)$comp->code === assessment_manager::CODE_PRACTICAL
                    && $row->practicalscore !== null && $row->practicalscore !== '') {
                $r = [
                    'score' => (float)$row->practicalscore,
                    'passed' => ((int)$row->practicalpass === 1),
                    'pending' => false,
                ];
            }
            $scoreval = !$r['pending']
                ? format_float((float)$r['score'], 2, true, true)
                : '';

            if (!$r['pending']) {
                $passpill = dashboard_helper::render_pill([
                    'label' => !empty($r['passed'])
                        ? get_string('practical_pass', 'local_tm_certification')
                        : get_string('practical_fail', 'local_tm_certification'),
                    'mod' => !empty($r['passed']) ? 'ok' : 'bad',
                ]);
            } else {
                $passpill = dashboard_helper::render_pill([
                    'label' => get_string('practical_pending', 'local_tm_certification'),
                    'mod' => 'dim',
                ]);
            }

            $input = html_writer::empty_tag('input', [
                'type' => 'number',
                'name' => 'score_' . (int)$comp->id . '[' . (int)$row->id . ']',
                'value' => $scoreval,
                'class' => 'tm-cert-score-input',
                'min' => '0',
                'max' => '100',
                'step' => 'any',
                'inputmode' => 'decimal',
                'autocomplete' => 'off',
            ]);
            $cells[] = $mkcell($input, 'tm-cert-num');
            $cells[] = $mkcell($passpill);
        }

        if ($haswritten) {
            $written = assessment_manager::check_written_result((int)$row->userid, $level);
            if ($written['score'] === null) {
                $writtenpill = dashboard_helper::render_pill([
                    'label' => get_string('written_no_score_short', 'local_tm_certification'),
                    'mod' => 'dim',
                ]);
            } else if (!empty($written['passed'])) {
                $writtenpill = dashboard_helper::render_pill([
                    'label' => get_string('written_pass_short', 'local_tm_certification',
                        format_float($written['score'], 1)),
                    'mod' => 'ok',
                ]);
            } else {
                $writtenpill = dashboard_helper::render_pill([
                    'label' => get_string('written_fail_short', 'local_tm_certification',
                        format_float($written['score'], 1)),
                    'mod' => 'bad',
                ]);
            }
            $cells[] = $mkcell($writtenpill);
        }
        $scoretable->data[] = new html_table_row($cells);
    }

    echo dashboard_helper::render_data_table($scoretable);

    echo html_writer::start_div('aicc-sticky-actions');
    if ($hasmanual) {
        echo html_writer::span(get_string('practical_blank_skip', 'local_tm_certification'), 'tm-cert-foot-note');
    }
    echo html_writer::link($rosterurl, get_string('roster_back_list', 'local_tm_certification'),
        ['class' => 'aicc-btn aicc-btn--ghost']);
    if ($hasmanual) {
        echo html_writer::empty_tag('input', [
            'type' => 'submit',
            'value' => get_string('practical_save', 'local_tm_certification'),
            'class' => 'aicc-btn aicc-btn--primary',
        ]);
    }
    echo html_writer::end_div();

    if ($hasmanual) {
        echo html_writer::end_tag('form');
    }
}

echo html_writer::end_div();
echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
