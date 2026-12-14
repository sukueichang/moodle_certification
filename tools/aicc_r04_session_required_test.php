<?php
/**
 * Required-field checks for the shared session form. No Moodle bootstrap.
 *
 * @package    local_tm_certification
 */

define('MOODLE_INTERNAL', true);

require_once(__DIR__ . '/../local_tm_certification/classes/session_required.php');

use local_tm_certification\session_required;

$failures = 0;

/**
 * @param bool $ok
 * @param string $label
 */
function check($ok, $label) {
    global $failures;
    if ($ok) {
        echo "PASS $label\n";
        return;
    }
    $failures++;
    echo "FAIL $label\n";
}

$levels = array(
    'basic' => 'Basic',
    'intermediate' => 'Intermediate',
    'advanced' => 'Advanced',
);

$valid = array(
    'certlevel' => 'basic',
    'starttime' => 100,
    'endtime' => 200,
    'venueid' => 4,
    'instructorid' => 9,
);
check(session_required::missing_keys($valid, $levels) === array(), 'complete payload has no missing fields');
check(session_required::time_order_invalid($valid) === false, 'later end is a valid order');

$missingvenue = $valid;
$missingvenue['venueid'] = 0;
$missingvenue['instructorid'] = 0;
check(
    session_required::missing_keys($missingvenue, $levels) === array('venueid', 'instructorid'),
    'zero venue and instructor are named'
);

$badorder = $valid;
$badorder['endtime'] = 100;
check(session_required::time_order_invalid($badorder) === true, 'equal end is out of order');
check(
    session_required::missing_keys($badorder, $levels) === array('starttime', 'endtime'),
    'out-of-order times name start and end'
);

$notimes = $valid;
$notimes['starttime'] = 0;
$notimes['endtime'] = 0;
check(
    session_required::missing_keys($notimes, $levels) === array('starttime', 'endtime'),
    'empty times are required'
);
check(session_required::time_order_invalid($notimes) === false, 'empty times are not an order error');

$badlevel = $valid;
$badlevel['certlevel'] = '';
$badlevel['venueid'] = 0;
check(
    session_required::missing_keys($badlevel, $levels) === array('certlevel', 'venueid'),
    'missing level stays ahead of venue'
);

$summary = session_required::compose(
    array('Venue', 'Assigned instructor'),
    ', ',
    'Complete these required fields: {$a}.',
    'End time must be after start time.',
    false
);
check(
    $summary === 'Complete these required fields: Venue, Assigned instructor.',
    'summary lists only the missing names'
);

$timesummary = session_required::compose(
    array('Start', 'End'),
    ', ',
    'Complete these required fields: {$a}.',
    'End time must be after start time.',
    true
);
check(
    $timesummary === 'Complete these required fields: Start, End. End time must be after start time.',
    'out-of-order times keep the existing time sentence'
);

check(session_required::field_order() === array(
    'certlevel', 'starttime', 'endtime', 'venueid', 'instructorid',
), 'field order matches the form');

$need = array(
    'error_session_fields_missing',
    'session_instructor_choose',
    'session_create_direct_intro',
    'app_apply_retired',
    'app_review_retired',
    'my_courses_tab_create',
);
foreach (array('en', 'zh_tw', 'zh_cn') as $lang) {
    $string = array();
    include(__DIR__ . '/../local_tm_certification/lang/' . $lang . '/local_tm_certification.php');
    foreach ($need as $key) {
        check(isset($string[$key]) && $string[$key] !== '', "$lang has $key");
    }
    check(strpos($string['error_session_fields_missing'], '{$a}') !== false, "$lang names the missing fields");
}

if ($failures > 0) {
    echo "FAILED $failures\n";
    exit(1);
}
echo "OK\n";
exit(0);
