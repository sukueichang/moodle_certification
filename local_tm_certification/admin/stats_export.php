<?php
/**
 * Admin R02 Excel export. Managers only.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/dashboard_date_filter.php');
require_once(__DIR__ . '/../classes/r02_admin_stats.php');
require_once(__DIR__ . '/../classes/r02_stats.php');
require_once(__DIR__ . '/../classes/session_manager.php');
require_once(__DIR__ . '/../classes/catalog_manager.php');

use local_tm_certification\dashboard_date_filter;
use local_tm_certification\permissions_manager;
use local_tm_certification\r02_admin_stats;
use local_tm_certification\r02_stats;
use local_tm_certification\catalog_manager;
use local_tm_certification\session_manager;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);

if (!permissions_manager::user_can_manage()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$kind = optional_param('kind', '', PARAM_ALPHA);
$allowed = ['shared', 'students', 'instructors', 'venues', 'sessions'];
if (!in_array($kind, $allowed, true)) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$filter = dashboard_date_filter::from_request();
$q = trim(optional_param('q', '', PARAM_TEXT));
$stamp = userdate(time(), '%Y%m%d');

if ($kind === 'shared') {
    // Shared cards follow the current date filter. The workbook matches that attempt cohort.
    $rows = r02_stats::export_rows(0, $filter['fromts'], $filter['tots']);
    $levels = session_manager::level_options();
    $out = [];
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
        $out[] = [
            (string)$row['fullname'],
            $levels[$row['certlevel']] ?? (string)$row['certlevel'],
            userdate((int)$row['first_attempt_ts'], get_string('strftimedatetimeshort', 'langconfig')),
            (string)$row['first_attempt_sessionname'],
            $firstpass,
            $result,
            (string)$row['first_attempt_source'],
        ];
    }
    r02_admin_stats::send_xlsx(
        'aicc_admin_shared_' . $stamp . '.xlsx',
        get_string('dash_admin_shared', 'local_tm_certification'),
        [
            get_string('fullname'),
            get_string('session_level', 'local_tm_certification'),
            get_string('dash_stat_export_first_attempt', 'local_tm_certification'),
            get_string('session_name', 'local_tm_certification'),
            get_string('dash_stat_export_first_pass', 'local_tm_certification'),
            get_string('dash_stat_detail_result', 'local_tm_certification'),
            get_string('dash_stat_export_source', 'local_tm_certification'),
        ],
        $out
    );
    exit;
}

if ($kind === 'students') {
    $onlynew = optional_param('new', 0, PARAM_INT) ? true : false;
    $asof = $onlynew ? false : (optional_param('asof', 1, PARAM_INT) ? true : false);
    $rows = r02_admin_stats::student_rows($q, $filter['fromts'], $filter['tots'], $onlynew, $asof);
    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            $row['fullname'],
            $row['username'],
            $row['candidateid'],
            ((int)$row['first_ts'] > 0) ? userdate((int)$row['first_ts'], get_string('strftimedate', 'langconfig')) : '',
            $row['sources'],
        ];
    }
    r02_admin_stats::send_xlsx(
        'aicc_admin_students_' . $stamp . '.xlsx',
        get_string('dash_admin_students', 'local_tm_certification'),
        [
            get_string('fullname'),
            get_string('username'),
            get_string('dash_admin_candidateid', 'local_tm_certification'),
            get_string('dash_admin_first_seen', 'local_tm_certification'),
            get_string('dash_stat_export_source', 'local_tm_certification'),
        ],
        $out
    );
    exit;
}

if ($kind === 'instructors') {
    $level = optional_param('level', '', PARAM_ALPHANUMEXT);
    $qual = optional_param('qual', '', PARAM_ALPHA);
    $activity = optional_param('activity', '', PARAM_ALPHA);
    $onlynew = optional_param('new', 0, PARAM_INT) ? true : false;
    $asof = optional_param('asof', 0, PARAM_INT) ? true : false;
    $rows = r02_admin_stats::instructor_rows($q, $filter['fromts'], $filter['tots'], $level, $qual, $activity, $onlynew, $asof);
    $out = [];
    foreach ($rows as $row) {
        $rate = ($row['rate'] === null)
            ? get_string('dash_stat_rate_na', 'local_tm_certification')
            : number_format(((float)$row['rate']) * 100, 1) . '%';
        $out[] = [
            $row['fullname'],
            $row['email'],
            $row['levels'],
            get_string('dash_admin_qual_' . $row['qual'], 'local_tm_certification'),
            catalog_manager::format_renewal_deadline_label([
                'status' => ($row['qual'] === 'expired')
                    ? catalog_manager::INSTR_STATUS_EXPIRED
                    : (($row['qual'] === 'pending')
                        ? catalog_manager::INSTR_STATUS_PENDING
                        : catalog_manager::INSTR_STATUS_VALID),
                'expiresat' => (int)$row['expiresat'],
            ]),
            !empty($row['active'])
                ? get_string('dash_admin_active', 'local_tm_certification')
                : (!empty($row['in_pool'])
                    ? get_string('dash_admin_inactive', 'local_tm_certification')
                    : get_string('dash_admin_out_of_pool', 'local_tm_certification')),
            (string)$row['sessions'],
            (string)$row['attempts'],
            (string)$row['passed'],
            $rate,
        ];
    }
    r02_admin_stats::send_xlsx(
        'aicc_admin_instructors_' . $stamp . '.xlsx',
        get_string('nav_instructor_levels', 'local_tm_certification'),
        [
            get_string('fullname'),
            get_string('email'),
            get_string('session_level', 'local_tm_certification'),
            get_string('dash_admin_qual', 'local_tm_certification'),
            get_string('cert_renewal_deadline_label', 'local_tm_certification'),
            get_string('dash_admin_activity', 'local_tm_certification'),
            get_string('dash_stat_sessions_scope', 'local_tm_certification'),
            get_string('dash_stat_attempts_scope', 'local_tm_certification'),
            get_string('dash_stat_passed_scope', 'local_tm_certification'),
            get_string('dash_stat_rate_scope', 'local_tm_certification'),
        ],
        $out
    );
    exit;
}

if ($kind === 'venues') {
    $city = trim(optional_param('city', '', PARAM_TEXT));
    $activity = optional_param('activity', '', PARAM_ALPHA);
    $enabled = optional_param('enabled', '', PARAM_ALPHA);
    $onlynew = optional_param('new', 0, PARAM_INT) ? true : false;
    $asof = optional_param('asof', 0, PARAM_INT) ? true : false;
    $rows = r02_admin_stats::venue_rows($q, $filter['fromts'], $filter['tots'], $city, $activity, $enabled, $onlynew, $asof);
    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            $row['code'],
            $row['name'],
            $row['city'],
            $row['levels'],
            !empty($row['enabled']) ? get_string('yes') : get_string('no'),
            !empty($row['active'])
                ? get_string('dash_admin_active', 'local_tm_certification')
                : (!empty($row['in_pool'])
                    ? get_string('dash_admin_inactive', 'local_tm_certification')
                    : get_string('dash_admin_out_of_pool', 'local_tm_certification')),
            (string)$row['sessions'],
            (string)$row['attempts'],
        ];
    }
    r02_admin_stats::send_xlsx(
        'aicc_admin_venues_' . $stamp . '.xlsx',
        get_string('nav_venues', 'local_tm_certification'),
        [
            get_string('venue_code', 'local_tm_certification'),
            get_string('venue_name', 'local_tm_certification'),
            get_string('venue_city', 'local_tm_certification'),
            get_string('session_level', 'local_tm_certification'),
            get_string('dash_admin_venue_enabled', 'local_tm_certification'),
            get_string('dash_admin_activity', 'local_tm_certification'),
            get_string('dash_stat_sessions_scope', 'local_tm_certification'),
            get_string('dash_stat_attempts_scope', 'local_tm_certification'),
        ],
        $out
    );
    exit;
}

$level = optional_param('level', '', PARAM_ALPHANUMEXT);
$status = optional_param('status', '', PARAM_ALPHA);
if ($status !== 'open' && $status !== 'ended') {
    $status = '';
}
$statscope = optional_param('stats', 0, PARAM_INT) ? true : false;
$rows = r02_admin_stats::session_rows($q, $filter['fromts'], $filter['tots'], $level, $status, $statscope);
$out = [];
foreach ($rows as $row) {
    $out[] = [
        (string)$row['id'],
        $row['name'],
        $row['levellabel'],
        userdate((int)$row['starttime'], get_string('strftimedatetimeshort', 'langconfig')),
        $row['venue'],
        (string)$row['enrols'],
        $row['statuslabel'],
    ];
}
r02_admin_stats::send_xlsx(
    'aicc_admin_sessions_' . $stamp . '.xlsx',
    get_string('nav_sessions', 'local_tm_certification'),
    [
        get_string('id'),
        get_string('session_name', 'local_tm_certification'),
        get_string('session_level', 'local_tm_certification'),
        get_string('session_time', 'local_tm_certification'),
        get_string('session_venue', 'local_tm_certification'),
        get_string('session_enrol_count', 'local_tm_certification'),
        get_string('session_status', 'local_tm_certification'),
    ],
    $out
);
exit;
