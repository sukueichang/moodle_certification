<?php
/**
 * Personal instructor R02 Excel export. Own sessions only.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/excellib.class.php');
require_once(__DIR__ . '/classes/permissions_manager.php');
require_once(__DIR__ . '/classes/dashboard_date_filter.php');
require_once(__DIR__ . '/classes/r02_stats.php');
require_once(__DIR__ . '/classes/session_manager.php');
require_once(__DIR__ . '/classes/national_id_helper.php');

use local_tm_certification\dashboard_date_filter;
use local_tm_certification\national_id_helper;
use local_tm_certification\permissions_manager;
use local_tm_certification\r02_stats;
use local_tm_certification\session_manager;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);

if (!permissions_manager::user_can_instruct() && !permissions_manager::user_can_manage()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$userid = (int)$USER->id;
if ($userid <= 0) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$filter = dashboard_date_filter::from_request();
$rows = r02_stats::export_rows($userid, $filter['fromts'], $filter['tots']);
$levels = session_manager::level_options();

$filename = 'aicc_my_courses_' . userdate(time(), '%Y%m%d') . '.xlsx';
$workbook = new MoodleExcelWorkbook('-');
$workbook->send($filename);
$sheet = $workbook->add_worksheet(get_string('nav_my_courses', 'local_tm_certification'));

$headers = [
    get_string('fullname'),
    get_string('session_level', 'local_tm_certification'),
    get_string('dash_stat_export_first_attempt', 'local_tm_certification'),
    get_string('session_name', 'local_tm_certification'),
    get_string('dash_stat_export_first_pass', 'local_tm_certification'),
    get_string('dash_stat_detail_result', 'local_tm_certification'),
    get_string('dash_stat_export_source', 'local_tm_certification'),
];
$col = 0;
foreach ($headers as $header) {
    $sheet->write_string(0, $col, national_id_helper::csv_neutralize((string)$header));
    $col++;
}

$r = 1;
foreach ($rows as $row) {
    if (!empty($row['ever_passed'])) {
        $result = get_string('dash_stat_result_pass', 'local_tm_certification');
    } else if (!empty($row['has_fail'])) {
        $result = get_string('dash_stat_result_fail', 'local_tm_certification');
    } else {
        $result = get_string('dash_stat_result_pending', 'local_tm_certification');
    }
    $firstpass = '';
    if (!empty($row['first_pass_ts'])) {
        $firstpass = userdate((int)$row['first_pass_ts'], get_string('strftimedatetimeshort', 'langconfig'));
    }
    $values = [
        (string)$row['fullname'],
        $levels[$row['certlevel']] ?? (string)$row['certlevel'],
        userdate((int)$row['first_attempt_ts'], get_string('strftimedatetimeshort', 'langconfig')),
        (string)$row['first_attempt_sessionname'],
        $firstpass,
        $result,
        (string)$row['first_attempt_source'],
    ];
    $c = 0;
    foreach ($values as $value) {
        $sheet->write_string($r, $c, national_id_helper::csv_neutralize((string)$value));
        $c++;
    }
    $r++;
}

$workbook->close();
exit;
