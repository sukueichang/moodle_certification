<?php
/**
 * Instructor student search. Site-wide read-only lookup. Managers use Admin student details.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/permissions_manager.php');
require_once(__DIR__ . '/classes/dashboard_helper.php');
require_once(__DIR__ . '/classes/session_manager.php');
require_once(__DIR__ . '/classes/student_search_service.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\permissions_manager;
use local_tm_certification\session_manager;
use local_tm_certification\student_search_service;

require_login();
permissions_manager::require_view_access();

if (permissions_manager::user_can_manage()) {
    redirect(new moodle_url('/local/tm_certification/admin/students.php'));
}
if (!permissions_manager::user_can_instruct()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/student_search.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('nav_student_search', 'local_tm_certification'));
$PAGE->set_heading(get_string('nav_student_search', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();
$PAGE->requires->js(new moodle_url('/local/tm_certification/javascript/student_search.js', [
    'v' => get_config('local_tm_certification', 'version'),
]));

$filters = [
    'q' => trim(optional_param('q', '', PARAM_TEXT)),
    'school' => trim(optional_param('school', '', PARAM_TEXT)),
    'passed' => student_search_service::normalise_passed_filter(optional_param('passed', '', PARAM_ALPHANUMEXT)),
    'scope' => student_search_service::normalise_scope(optional_param('scope', student_search_service::SCOPE_ALL, PARAM_ALPHA)),
];
$page = max(0, optional_param('page', 0, PARAM_INT));
$detailid = optional_param('userid', 0, PARAM_INT);
$instructorid = (int)$USER->id;
$levels = session_manager::level_options();
$schools = student_search_service::school_options();

/**
 * @param string $status
 * @return string
 */
function local_tm_certification_student_search_status_html(string $status): string {
    if ($status === student_search_service::STATUS_NONE) {
        return html_writer::span('—', 'aicc-stu-status aicc-stu-status--none');
    }
    $map = [
        student_search_service::STATUS_PASSED => ['student_search_status_passed', 'aicc-stu-status--passed'],
        student_search_service::STATUS_FAILED => ['student_search_status_failed', 'aicc-stu-status--failed'],
        student_search_service::STATUS_INPROGRESS => ['student_search_status_inprogress', 'aicc-stu-status--progress'],
    ];
    if (!isset($map[$status])) {
        return html_writer::span('—', 'aicc-stu-status aicc-stu-status--none');
    }
    return html_writer::span(get_string($map[$status][0], 'local_tm_certification'), 'aicc-stu-status ' . $map[$status][1]);
}

/**
 * @return string
 */
function local_tm_certification_student_search_noscore_html(): string {
    return html_writer::span(
        get_string('student_search_no_score', 'local_tm_certification'),
        'aicc-stu-noscore'
    );
}

/**
 * @return string
 */
function local_tm_certification_student_search_dash_html(): string {
    return html_writer::span('—', 'aicc-stu-status aicc-stu-status--none');
}

/**
 * Written score display. Missing score is not the same as no record.
 *
 * @param float|null $score
 * @param string $level
 * @param bool $hasrecord
 * @param string $source
 * @return string
 */
function local_tm_certification_student_search_written_html($score, string $level, bool $hasrecord, string $source = ''): string {
    if ($source === 'certificate') {
        return ($score !== null)
            ? get_string('student_search_written_score', 'local_tm_certification', format_float((float)$score, 1))
            : local_tm_certification_student_search_dash_html();
    }
    if (!$hasrecord || !student_search_service::written_applies($level)) {
        return ($score !== null)
            ? get_string('student_search_written_score', 'local_tm_certification', format_float((float)$score, 1))
            : local_tm_certification_student_search_dash_html();
    }
    if ($score === null) {
        return local_tm_certification_student_search_noscore_html();
    }
    return get_string('student_search_written_score', 'local_tm_certification', format_float((float)$score, 1));
}

/**
 * Practical result display. In-progress is reserved for qualification and final result.
 *
 * @param array $practical
 * @param string $level
 * @param string $source
 * @return string
 */
function local_tm_certification_student_search_practical_html(array $practical, string $level, string $source = ''): string {
    $label = (string)($practical['label'] ?? student_search_service::STATUS_NONE);
    $score = $practical['score'] ?? null;
    if ($source === 'certificate') {
        return local_tm_certification_student_search_dash_html();
    }
    $hasresult = ($label === student_search_service::STATUS_PASSED || $label === student_search_service::STATUS_FAILED);
    if ($hasresult) {
        $html = local_tm_certification_student_search_status_html($label);
        if ($score !== null) {
            $html .= html_writer::div(
                get_string('student_search_practical_score', 'local_tm_certification', format_float((float)$score, 1)),
                'aicc-stu-score'
            );
        } else {
            $html .= html_writer::div('—', 'aicc-stu-score');
        }
        return $html;
    }
    if (!student_search_service::practical_applies($level)) {
        return local_tm_certification_student_search_dash_html();
    }
    return local_tm_certification_student_search_noscore_html();
}

/**
 * @param array $snapshot
 * @param string $level
 * @return string
 */
function local_tm_certification_student_search_level_cell(array $snapshot, string $level): string {
    $html = html_writer::div(local_tm_certification_student_search_status_html((string)$snapshot['status']), 'aicc-stu-level');
    if (!student_search_service::written_applies($level)) {
        return $html;
    }
    if ($snapshot['score'] !== null) {
        $html .= html_writer::div(
            get_string('student_search_written_score', 'local_tm_certification', format_float((float)$snapshot['score'], 1)),
            'aicc-stu-score'
        );
    } else if ((string)$snapshot['status'] !== student_search_service::STATUS_NONE) {
        $html .= html_writer::div(local_tm_certification_student_search_noscore_html(), 'aicc-stu-score');
    }
    return $html;
}

/**
 * @param array $filters
 * @param int $page
 * @return moodle_url
 */
function local_tm_certification_student_search_url(array $filters, int $page = 0): moodle_url {
    $params = [];
    if ($filters['q'] !== '') {
        $params['q'] = $filters['q'];
    }
    if ($filters['school'] !== '') {
        $params['school'] = $filters['school'];
    }
    if ($filters['passed'] !== '') {
        $params['passed'] = $filters['passed'];
    }
    if ($filters['scope'] !== student_search_service::SCOPE_ALL) {
        $params['scope'] = $filters['scope'];
    }
    if ($page > 0) {
        $params['page'] = $page;
    }
    return new moodle_url('/local/tm_certification/student_search.php', $params);
}

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('nav_student_search', 'local_tm_certification'),
    get_string('student_search_intro', 'local_tm_certification'),
    'student_search'
);
echo html_writer::start_div('aicc-panel aicc-stu-search');
echo html_writer::div(get_string('student_search_loading', 'local_tm_certification'), 'aicc-stu-loading', ['hidden' => 'hidden']);

if ($detailid > 0) {
    $detail = student_search_service::detail($detailid, $instructorid);
    if (!$detail) {
        throw new moodle_exception('error_student_search_not_found', 'local_tm_certification');
    }
    echo html_writer::link(
        local_tm_certification_student_search_url($filters, $page),
        get_string('student_search_back', 'local_tm_certification'),
        ['class' => 'aicc-btn aicc-btn--ghost']
    );
    echo html_writer::tag('h2', get_string('student_search_detail_title', 'local_tm_certification'), ['class' => 'aicc-stu-detail__title']);
    echo html_writer::start_div('aicc-stu-detail__meta');
    $namehtml = html_writer::span(s($detail['fullname']), 'aicc-stu-name');
    if (!empty($detail['mine'])) {
        $namehtml .= html_writer::span(get_string('student_search_mine_tag', 'local_tm_certification'), 'aicc-stu-mine');
    }
    echo html_writer::div($namehtml, 'aicc-stu-detail__name');
    echo html_writer::div(
        get_string('dash_admin_candidateid', 'local_tm_certification') . '：'
        . ($detail['candidateid'] !== '' ? s($detail['candidateid']) : '—'),
        'aicc-stu-detail__line'
    );
    echo html_writer::div(
        get_string('student_search_school', 'local_tm_certification') . '：'
        . ($detail['institution'] !== '' ? s($detail['institution']) : '—'),
        'aicc-stu-detail__line'
    );
    echo html_writer::div(
        get_string('student_search_department', 'local_tm_certification') . '：'
        . ($detail['department'] !== '' ? s($detail['department']) : '—'),
        'aicc-stu-detail__line'
    );
    echo html_writer::end_div();

    $leveltable = new html_table();
    $leveltable->attributes['class'] = 'aicc-table aicc-table--nowrap';
    $leveltable->head = [
        get_string('cert_col_level', 'local_tm_certification'),
        get_string('student_search_qual_status', 'local_tm_certification'),
        get_string('student_search_latest_written', 'local_tm_certification'),
    ];
    foreach ($levels as $level => $label) {
        $snapshot = $detail['levels'][$level];
        $hasrecord = ((string)$snapshot['status'] !== student_search_service::STATUS_NONE) || $snapshot['score'] !== null;
        $leveltable->data[] = [
            s($label),
            local_tm_certification_student_search_status_html((string)$snapshot['status']),
            local_tm_certification_student_search_written_html($snapshot['score'], (string)$level, $hasrecord),
        ];
    }
    echo dashboard_helper::render_data_table($leveltable);

    echo html_writer::tag('h3', get_string('student_search_history_title', 'local_tm_certification'));
    if (empty($detail['history'])) {
        echo dashboard_helper::render_empty_state(get_string('student_search_history_empty', 'local_tm_certification'));
    } else {
        echo html_writer::div(get_string('dash_admin_table_scroll', 'local_tm_certification'), 'aicc-table-scroll-hint');
        $history = new html_table();
        $history->attributes['class'] = 'aicc-table aicc-table--nowrap';
        $history->head = [
            get_string('cert_col_level', 'local_tm_certification'),
            get_string('student_search_exam_date', 'local_tm_certification'),
            get_string('student_search_session', 'local_tm_certification'),
            get_string('student_search_written', 'local_tm_certification'),
            get_string('student_search_practical', 'local_tm_certification'),
            get_string('student_search_final', 'local_tm_certification'),
        ];
        foreach ($detail['history'] as $item) {
            $session = s($item['sessionname']);
            if (($item['sessionkind'] ?? '') === session_manager::KIND_INSTRUCTOR) {
                $session .= ' · ' . s(get_string('session_kind_instructor', 'local_tm_certification'));
            }
            $source = (string)($item['source'] ?? '');
            $history->data[] = [
                s($levels[$item['level']] ?? $item['level']),
                session_manager::format_period((int)$item['when'], (int)($item['endtime'] ?? 0)),
                $session,
                local_tm_certification_student_search_written_html(
                    $item['writtenscore'],
                    (string)$item['level'],
                    true,
                    $source
                ),
                local_tm_certification_student_search_practical_html($item['practical'], (string)$item['level'], $source),
                local_tm_certification_student_search_status_html((string)$item['final']),
            ];
        }
        echo dashboard_helper::render_data_table($history);
    }
    echo html_writer::end_div();
    echo dashboard_helper::close_shell();
    echo $OUTPUT->footer();
    exit;
}

echo html_writer::start_tag('form', [
    'method' => 'get',
    'action' => $PAGE->url->out(false),
    'class' => 'aicc-filter-row aicc-stu-filters',
    'id' => 'aicc-student-search-form',
]);
echo html_writer::start_div('aicc-stu-field');
echo html_writer::tag('label', get_string('student_search_keyword', 'local_tm_certification'), [
    'for' => 'id_student_search_q',
]);
echo html_writer::empty_tag('input', [
    'type' => 'text',
    'name' => 'q',
    'id' => 'id_student_search_q',
    'value' => $filters['q'],
    'placeholder' => get_string('student_search_keyword_placeholder', 'local_tm_certification'),
    'class' => 'form-control',
]);
echo html_writer::end_div();

echo html_writer::start_div('aicc-stu-field');
echo html_writer::tag('label', get_string('student_search_school', 'local_tm_certification'), [
    'for' => 'id_student_search_school',
]);
echo html_writer::empty_tag('input', [
    'type' => 'text',
    'name' => 'school',
    'id' => 'id_student_search_school',
    'value' => $filters['school'],
    'list' => 'id_student_search_schools',
    'placeholder' => get_string('student_search_school_placeholder', 'local_tm_certification'),
    'class' => 'form-control',
    'autocomplete' => 'off',
]);
$datalist = html_writer::start_tag('datalist', ['id' => 'id_student_search_schools']);
foreach ($schools as $school) {
    $datalist .= html_writer::empty_tag('option', ['value' => $school]);
}
$datalist .= html_writer::end_tag('datalist');
echo $datalist;
echo html_writer::end_div();

echo html_writer::start_div('aicc-stu-field');
echo html_writer::tag('label', get_string('student_search_passed', 'local_tm_certification'), [
    'for' => 'id_student_search_passed',
]);
$passedoptions = ['' => get_string('student_search_passed_all', 'local_tm_certification')];
foreach ($levels as $level => $label) {
    $passedoptions[$level] = get_string('student_search_passed_level', 'local_tm_certification', $label);
}
echo html_writer::select($passedoptions, 'passed', $filters['passed'], false, [
    'id' => 'id_student_search_passed',
    'class' => 'form-control',
]);
echo html_writer::end_div();

echo html_writer::start_div('aicc-stu-field');
echo html_writer::tag('label', get_string('student_search_scope', 'local_tm_certification'), [
    'for' => 'id_student_search_scope',
]);
echo html_writer::select([
    student_search_service::SCOPE_ALL => get_string('student_search_scope_all', 'local_tm_certification'),
    student_search_service::SCOPE_MINE => get_string('student_search_mine_tag', 'local_tm_certification'),
], 'scope', $filters['scope'], false, [
    'id' => 'id_student_search_scope',
    'class' => 'form-control',
]);
echo html_writer::end_div();

echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'value' => get_string('search'),
    'class' => 'aicc-btn aicc-btn--primary',
]);
echo html_writer::link(
    new moodle_url('/local/tm_certification/student_search.php'),
    get_string('dash_filter_clear', 'local_tm_certification'),
    ['class' => 'aicc-btn aicc-btn--ghost']
);
echo html_writer::end_tag('form');

if (!student_search_service::has_valid_criteria($filters)) {
    echo dashboard_helper::render_empty_state(get_string('student_search_need_query', 'local_tm_certification'));
} else {
    $result = student_search_service::search($filters, $instructorid, $page, student_search_service::PERPAGE);
    if ($result['total'] > 0 && empty($result['rows']) && $page > 0) {
        $lastpage = (int)ceil($result['total'] / $result['perpage']) - 1;
        redirect(local_tm_certification_student_search_url($filters, max(0, $lastpage)));
    }
    if (empty($result['rows'])) {
        echo dashboard_helper::render_empty_state(get_string('student_search_empty', 'local_tm_certification'));
    } else {
        echo html_writer::div(
            $result['total'] === 1
                ? get_string('student_search_result_one', 'local_tm_certification')
                : get_string('student_search_result_count', 'local_tm_certification', $result['total']),
            'text-muted'
        );
        echo html_writer::div(get_string('dash_admin_table_scroll', 'local_tm_certification'), 'aicc-table-scroll-hint');
        $table = new html_table();
        $table->attributes['class'] = 'aicc-table aicc-table--nowrap aicc-stu-table';
        $table->head = [
            get_string('student_search_col_student', 'local_tm_certification'),
            get_string('student_search_col_school', 'local_tm_certification'),
            get_string('level_basic', 'local_tm_certification'),
            get_string('level_intermediate', 'local_tm_certification'),
            get_string('level_advanced', 'local_tm_certification'),
        ];
        foreach ($result['rows'] as $row) {
            $detailurl = local_tm_certification_student_search_url($filters, $page);
            $detailurl->param('userid', (int)$row['userid']);
            $name = html_writer::link($detailurl, s($row['fullname']), ['class' => 'aicc-stu-link']);
            if (!empty($row['mine'])) {
                $name .= html_writer::span(get_string('student_search_mine_tag', 'local_tm_certification'), 'aicc-stu-mine');
            }
            $name .= html_writer::div(
                $row['candidateid'] !== '' ? s($row['candidateid']) : '—',
                'aicc-stu-candidate'
            );
            $school = $row['institution'] !== '' ? s($row['institution']) : '—';
            $school .= html_writer::div(
                $row['department'] !== '' ? s($row['department']) : '—',
                'aicc-stu-dept'
            );
            $table->data[] = [
                $name,
                $school,
                local_tm_certification_student_search_level_cell($row['levels'][session_manager::LEVEL_BASIC], session_manager::LEVEL_BASIC),
                local_tm_certification_student_search_level_cell($row['levels'][session_manager::LEVEL_INTERMEDIATE], session_manager::LEVEL_INTERMEDIATE),
                local_tm_certification_student_search_level_cell($row['levels'][session_manager::LEVEL_ADVANCED], session_manager::LEVEL_ADVANCED),
            ];
        }
        echo dashboard_helper::render_data_table($table);
        if ($result['total'] > $result['perpage']) {
            echo $OUTPUT->paging_bar(
                $result['total'],
                $result['page'],
                $result['perpage'],
                local_tm_certification_student_search_url($filters)
            );
        }
    }
}

echo html_writer::end_div();
echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
