<?php
/**
 * Pure-policy checks for material grants and login language.
 * No Moodle install required. Does not claim a live site test.
 *
 * Usage: php tools/aicc_material_center_policy_test.php
 */

define('MOODLE_INTERNAL', true);

require_once __DIR__ . '/../local_tm_certification/classes/material_policy.php';
require_once __DIR__ . '/../local_tm_certification/classes/login_language.php';
require_once __DIR__ . '/../local_tm_certification/classes/material_guard.php';
require_once __DIR__ . '/../local_tm_certification/classes/enrolment_manager.php';

use local_tm_certification\enrolment_manager;
use local_tm_certification\login_language;
use local_tm_certification\material_guard;
use local_tm_certification\material_policy;

$results = [];
$fail = 0;

/**
 * @param string $id
 * @param bool $ok
 * @param string $detail
 */
function aicc_check($id, $ok, $detail) {
    global $results, $fail;
    $results[] = [
        'id' => $id,
        'result' => $ok ? 'PASS' : 'FAIL',
        'detail' => $detail,
    ];
    if (!$ok) {
        $fail++;
    }
}

aicc_check(
    'POL-CONST',
    material_policy::ENROL_PENDING === enrolment_manager::ENROL_PENDING
        && material_policy::ENROL_APPROVED === enrolment_manager::ENROL_APPROVED
        && material_policy::ENROL_CANCELLED === enrolment_manager::ENROL_CANCELLED,
    'policy status constants match enrolment_manager'
);

aicc_check('POL-PENDING', material_policy::any_status_grants([0]) === false, 'pending does not grant');
aicc_check('POL-APPROVED', material_policy::any_status_grants([1]) === true, 'approved grants');
aicc_check('POL-CANCEL', material_policy::any_status_grants([2]) === false, 'cancelled does not grant');
aicc_check('POL-NONE', material_policy::any_status_grants([]) === false, 'no roster does not grant');
aicc_check('POL-KEEP', material_policy::any_status_grants([2, 1]) === true, 'one approved row keeps the grant');
aicc_check('POL-REVIEW', material_policy::any_status_grants([0, 2]) === false, 'pending plus cancelled does not grant');
aicc_check('POL-FAIL', material_policy::status_grants(1) === true, 'pass/fail is not an input; approved still grants');

aicc_check('POL-DEL', material_policy::account_blocks(true, false, 'manual') === true, 'deleted blocked');
aicc_check('POL-SUS', material_policy::account_blocks(false, true, 'manual') === true, 'suspended blocked');
aicc_check('POL-NOLOGIN', material_policy::account_blocks(false, false, 'nologin') === true, 'nologin blocked');
aicc_check('POL-OK', material_policy::account_blocks(false, false, 'manual') === false, 'active account allowed');

aicc_check(
    'POL-INST-LEVEL',
    material_policy::may_read_level(false, [], true) === true,
    'instructor identity reads every level without a roster and without an expiry input'
);
aicc_check(
    'POL-INST-REVOKED',
    material_policy::may_read_level(false, [], false, false) === false,
    'revoked instructor without examinee identity or roster loses level access'
);
aicc_check(
    'POL-INST-KEEP-STUDENT',
    material_policy::may_read_level(false, [1], false, false) === true,
    'revoked instructor keeps a level that still has an approved roster'
);
aicc_check(
    'POL-EXAMINEE-ALL',
    material_policy::may_read_level(false, [], false, true) === true,
    'valid examinee identity reads every level without a roster'
);
aicc_check(
    'POL-EXAMINEE-BLOCK',
    material_policy::may_read_level(true, [], false, true) === false,
    'blocked examinee cannot read level materials'
);
aicc_check(
    'POL-LIB',
    material_policy::may_read_instructor_library(false, true) === true,
    'instructor library open'
);
aicc_check(
    'POL-LIB-REVOKED',
    material_policy::may_read_instructor_library(false, false) === false,
    'revoked identity loses the instructor library'
);
aicc_check(
    'POL-LIB-SUS',
    material_policy::may_read_instructor_library(true, true) === false,
    'suspended account loses the instructor library'
);
aicc_check(
    'POL-BLOCK-LEVEL',
    material_policy::may_read_level(true, [1], true) === false,
    'blocked account loses level access even with a roster and instructor identity'
);

aicc_check('LANG-FIRST', login_language::resolve('', '', false) === 'zh_tw', 'no choice defaults to zh_tw');
aicc_check('LANG-IGNORE-PARAM', login_language::resolve('en', '', false) === 'zh_tw', 'lang without langset is not a choice');
aicc_check('LANG-EXPLICIT-EN', login_language::resolve('en', '', true) === 'en', 'langset chooses en');
aicc_check('LANG-COOKIE', login_language::resolve('', 'en', false) === 'en', 'cookie remembers en');
aicc_check('LANG-EXPLICIT-WINS', login_language::resolve('zh_tw', 'en', true) === 'zh_tw', 'new explicit choice wins');
aicc_check('LANG-BAD', login_language::resolve('fr', '', true) === 'zh_tw', 'unknown lang falls back to zh_tw');
aicc_check('LANG-BAD-COOKIE', login_language::resolve('', 'de', false) === 'zh_tw', 'unknown cookie falls back to zh_tw');

aicc_check('GRD-PLUGINFILE', material_guard::is_native_file_script('/moodle/pluginfile.php') === true, 'pluginfile is a native file script');
aicc_check('GRD-TOKEN', material_guard::is_native_file_script('/moodle/tokenpluginfile.php') === true, 'tokenpluginfile is a native file script');
aicc_check('GRD-QUIZ-FILE', material_guard::is_native_file_script('/mod/quiz/view.php') === false, 'quiz view is not a native file script');
aicc_check('GRD-RESOURCE', material_guard::is_material_view_script('/mod/resource/view.php') === true, 'resource view is guarded');
aicc_check('GRD-FOLDER', material_guard::is_material_view_script('/mod/folder/view.php') === true, 'folder view is guarded');
aicc_check('GRD-QUIZ-SKIP', material_guard::is_quiz_or_attendance('/mod/quiz/attempt.php') === true, 'quiz attempt is not a material guard target');
aicc_check('GRD-ATT-SKIP', material_guard::is_quiz_or_attendance('/mod/attendance/take.php') === true, 'attendance take is not a material guard target');
aicc_check('GRD-MOD-RES', material_guard::is_material_mod('resource') === true, 'resource is a material module');
aicc_check('GRD-MOD-QUIZ', material_guard::is_material_mod('quiz') === false, 'quiz is not a material module');

$dir = __DIR__ . '/../docs/aicc/material-center/evidence';
if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}
$payload = [
    'suite' => 'material-center-policy',
    'fail' => $fail,
    'pass' => count($results) - $fail,
    'total' => count($results),
    'results' => $results,
];
file_put_contents($dir . '/policy_test.json', json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

echo 'pass=' . (count($results) - $fail) . ' fail=' . $fail . ' total=' . count($results) . PHP_EOL;
exit($fail === 0 ? 0 : 1);
