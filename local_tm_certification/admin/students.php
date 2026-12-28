<?php
/**
 * Read-only student statistics list for Admin.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');
require_once(__DIR__ . '/../classes/dashboard_date_filter.php');
require_once(__DIR__ . '/../classes/r02_admin_stats.php');

use local_tm_certification\dashboard_date_filter;
use local_tm_certification\dashboard_helper;
use local_tm_certification\permissions_manager;
use local_tm_certification\r02_admin_stats;

require_login();
if (!permissions_manager::user_can_manage()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/students.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('dash_admin_students', 'local_tm_certification'));
$PAGE->set_heading(get_string('dash_admin_students', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();

$filter = dashboard_date_filter::from_request();
$q = trim(optional_param('q', '', PARAM_TEXT));
$onlynew = optional_param('new', 0, PARAM_INT) ? 1 : 0;
$asof = $onlynew ? 0 : (optional_param('asof', 1, PARAM_INT) ? 1 : 0);
$rows = r02_admin_stats::student_rows($q, $filter['fromts'], $filter['tots'], (bool)$onlynew, (bool)$asof);

$exportparams = array_merge(['kind' => 'students', 'q' => $q, 'new' => $onlynew, 'asof' => $asof], dashboard_date_filter::url_params($filter, false));
$exporturl = new moodle_url('/local/tm_certification/admin/stats_export.php', $exportparams);
$clearurl = new moodle_url('/local/tm_certification/admin/students.php');

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('dash_admin_students', 'local_tm_certification'),
    get_string('dash_admin_students_hint', 'local_tm_certification'),
    'students'
);
echo html_writer::start_div('aicc-panel');
echo dashboard_date_filter::render_form($PAGE->url, $filter, ['q' => $q, 'new' => $onlynew, 'asof' => $asof]);
if ($asof && $filter['tots'] !== null) {
    echo html_writer::div(get_string('dash_admin_asof_limit', 'local_tm_certification'), 'text-muted');
}

echo html_writer::start_tag('form', ['method' => 'get', 'action' => $PAGE->url->out(false), 'class' => 'aicc-filter-row']);
foreach (dashboard_date_filter::url_params($filter, false) as $name => $value) {
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
}
echo html_writer::tag('label', get_string('dash_admin_search_student', 'local_tm_certification'), [
    'for' => 'id_admin_student_search_q',
]);
echo html_writer::empty_tag('input', [
    'type' => 'text',
    'name' => 'q',
    'id' => 'id_admin_student_search_q',
    'value' => $q,
    'placeholder' => get_string('dash_admin_search_student', 'local_tm_certification'),
    'class' => 'form-control',
]);
echo html_writer::start_div('form-check');
echo html_writer::empty_tag('input', [
    'type' => 'checkbox',
    'name' => 'new',
    'id' => 'id_student_new',
    'value' => 1,
    'checked' => $onlynew ? 'checked' : null,
    'class' => 'form-check-input',
]);
echo html_writer::tag('label', get_string('dash_admin_students_new_only', 'local_tm_certification'), [
    'class' => 'form-check-label',
    'for' => 'id_student_new',
]);
echo html_writer::end_div();
echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'value' => get_string('search'),
    'class' => 'aicc-btn aicc-btn--primary',
]);
echo html_writer::link($clearurl, get_string('dash_filter_clear', 'local_tm_certification'), ['class' => 'aicc-btn aicc-btn--ghost']);
echo html_writer::link($exporturl, get_string('dash_stat_export_xlsx', 'local_tm_certification'), ['class' => 'aicc-btn aicc-btn--ghost']);
echo html_writer::end_tag('form');

echo html_writer::div(
    get_string('dash_admin_result_count', 'local_tm_certification', count($rows)),
    'text-muted'
);
echo html_writer::div(get_string('dash_admin_table_scroll', 'local_tm_certification'), 'aicc-table-scroll-hint');

$table = new html_table();
$table->attributes['class'] = 'aicc-table aicc-table--sources';
$table->head = [
    get_string('fullname'),
    get_string('username'),
    get_string('dash_admin_candidateid', 'local_tm_certification'),
    get_string('dash_admin_first_seen', 'local_tm_certification'),
    get_string('dash_stat_export_source', 'local_tm_certification'),
];
$table->data = [];
foreach ($rows as $row) {
    $when = ((int)$row['first_ts'] > 0)
        ? userdate((int)$row['first_ts'], get_string('strftimedate', 'langconfig'))
        : get_string('dash_admin_date_unknown', 'local_tm_certification');
    $table->data[] = [
        s($row['fullname']),
        s($row['username']),
        $row['candidateid'] !== '' ? s($row['candidateid']) : '-',
        $when,
        s($row['sources']),
    ];
}
if (empty($table->data)) {
    echo dashboard_helper::render_empty_state(get_string('dash_admin_students_empty', 'local_tm_certification'));
} else {
    echo dashboard_helper::render_data_table($table);
}
echo html_writer::end_div();
echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
