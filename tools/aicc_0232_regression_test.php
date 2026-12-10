<?php
/**
 * 0.23.2-AICC regression: course-path matching, no GET enrolment writes,
 * user-menu / forgot-password contracts, instructor sections, mobile CSS.
 *
 * Usage: php tools/aicc_0232_regression_test.php
 *
 * @package    local_tm_certification
 */

define('MOODLE_INTERNAL', true);
if (!defined('SITEID')) {
    define('SITEID', 1);
}

require_once __DIR__ . '/../local_tm_certification/classes/request_path.php';
require_once __DIR__ . '/../local_tm_certification/classes/material_guard.php';
require_once __DIR__ . '/../local_tm_certification/classes/login_page_manager.php';
require_once __DIR__ . '/../local_tm_certification/classes/material_policy.php';

use local_tm_certification\login_page_manager;
use local_tm_certification\material_guard;
use local_tm_certification\material_policy;
use local_tm_certification\request_path;

$results = [];
$fail = 0;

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

$courseview = '/mymoodle/course/view.php';
aicc_check(
    'BUG002-OLD-LEN',
    substr($courseview, -15) !== '/course/view.php',
    'legacy substr(..., -15) cannot match /course/view.php (16 chars)'
);
aicc_check(
    'BUG002-PATH',
    request_path::is_course_view($courseview)
        && request_path::is_course_view('/course/view.php')
        && !request_path::is_course_view('/course/index.php'),
    'course/view.php matches with and without wwwroot prefix'
);
aicc_check(
    'BUG002-INDEX',
    request_path::is_course_index('/mymoodle/course/index.php')
        && !request_path::is_course_index($courseview),
    'course/index.php uses full suffix length'
);
aicc_check(
    'BUG002-QUIZ',
    request_path::is_quiz_or_attendance('/mod/quiz/view.php')
        && request_path::is_quiz_or_attendance('/mod/attendance/view.php')
        && !request_path::is_course_view('/mod/quiz/view.php'),
    'quiz/attendance are not treated as course home'
);
aicc_check(
    'BUG002-FILES',
    material_guard::is_native_file_script('/mymoodle/pluginfile.php')
        && material_guard::is_native_file_script('/tokenpluginfile.php')
        && material_guard::is_material_view_script('/mod/resource/view.php')
        && material_guard::is_material_view_script('/mod/folder/view.php')
        && !material_guard::is_native_file_script('/mod/quiz/view.php'),
    'pluginfile, tokenpluginfile, resource, folder still identified'
);

$pluginroot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'local_tm_certification';
$lib = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'lib.php');
$guard = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'material_guard.php');
$access = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'material_access.php');
$frame = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'app_frame.php');

aicc_check(
    'BUG002-CALLBACK',
    strpos($lib, 'function local_tm_certification_after_require_login') !== false
        && strpos($lib, 'function local_tm_certification_before_http_headers') !== false
        && strpos($lib, 'after_login($courseorid, $cm, $preventredirect)') !== false,
    'Moodle 3.10 lib.php callbacks keep 5-arg after_require_login and before_http_headers'
);
aicc_check(
    'SEC-NO-GET-ENROL',
    strpos($access, 'function reconcile') === false
        && strpos($guard, 'unenrol') === false
        && strpos($guard, 'sync_moodle_enrolment') === false
        && strpos($frame, 'sync_moodle_enrolment') === false,
    'GET path does not create or remove enrolments'
);
aicc_check(
    'SEC-POLICY-SELF',
    material_policy::may_read_level(false, [], false) === false
        && material_policy::may_read_instructor_library(false, false) === false
        && material_policy::may_read_level(false, [1], false) === true,
    'self-enrol without approved roster does not grant; approved roster does'
);
aicc_check(
    'SEC-REVOKED-INSTR',
    material_policy::may_read_instructor_library(false, false) === false
        && material_policy::may_read_level(false, [], false) === false,
    'revoked instructor identity loses library and ungranted levels'
);

$dash = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'dashboard_helper.php');
aicc_check(
    'BUG003-MENU',
    strpos($dash, 'function shell_user_menu') !== false
        && strpos($dash, '/user/profile.php') !== false
        && strpos($dash, '/user/edit.php') !== false
        && strpos($dash, '/login/change_password.php') !== false
        && strpos($dash, '/user/language.php') !== false
        && strpos($dash, '/login/logout.php') !== false
        && strpos($dash, 'sesskey') !== false
        && substr_count($dash, 'shell_user_menu(') >= 3,
    'shared user menu uses native profile/avatar/password/language/logout+sesskey'
);
aicc_check(
    'BUG003-SHELL',
    strpos($dash, 'aicc-shell__nav-close') !== false
        && file_exists($pluginroot . DIRECTORY_SEPARATOR . 'materials.php')
        && strpos(file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'materials.php'), 'open_shell') !== false,
    'materials.php uses shared open_shell; drawer has a close control'
);

$css = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'styles_dashboard.css');
aicc_check(
    'BUG004-NO-ROW-MENU',
    strpos($css, 'flex-direction: row;' . "\n    flex-wrap: wrap") === false
        && strpos($css, 'flex-direction: column !important') !== false
        && strpos($css, 'translateX(-105%)') !== false
        && strpos($css, '.aicc-shell__nav-close') !== false,
    'mobile CSS uses a vertical drawer, not a wrapping row menu'
);

$catalog = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'material_catalog.php');
$materials = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'materials.php');
aicc_check(
    'ENH001-SECTIONS',
    strpos($catalog, 'function sections_for_course') !== false
        && strpos($catalog, 'get_section_name') !== false
        && strpos($catalog, 'format_text') !== false
        && strpos($catalog, 'format_module_intro') !== false
        && strpos($materials, 'local_tm_certification_render_sections') !== false
        && strpos($catalog, '最新資訊') === false
        && strpos($materials, '管理辦法') === false,
    'instructor library keeps native section order/names; no hardcoded section titles'
);

$loginmgr = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'login_page_manager.php');
$forgot = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'forgot_password.php');
aicc_check(
    'ENH002-NO-CFG',
    strpos($loginmgr, "set_config('forgottenpasswordurl'") === false
        && strpos($forgot, 'core_login_process_password_reset') !== false
        && strpos($forgot, "/login/forgot_password.php") !== false
        && strpos($forgot, 'aicc_forgot_sent') !== false,
    'forgot request uses core reset; token stays native; forgottenpasswordurl is not set'
);

$lines = [];
foreach ($results as $row) {
    $line = $row['id'] . ' ' . $row['result'] . ' ' . $row['detail'];
    $lines[] = $line;
    echo $line . PHP_EOL;
}
$summary = ($fail === 0) ? 'PASS' : 'FAIL';
echo $summary . ' ' . (count($results) - $fail) . '/' . count($results) . PHP_EOL;

$evidenceDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'docs' . DIRECTORY_SEPARATOR . 'aicc'
    . DIRECTORY_SEPARATOR . 'material-center' . DIRECTORY_SEPARATOR . 'evidence';
if (!is_dir($evidenceDir)) {
    mkdir($evidenceDir, 0777, true);
}
file_put_contents(
    $evidenceDir . DIRECTORY_SEPARATOR . '0232_regression.json',
    json_encode(
        [
            'summary' => $summary,
            'pass' => count($results) - $fail,
            'fail' => $fail,
            'php' => PHP_VERSION,
            'results' => $results,
        ],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    )
);

exit($fail === 0 ? 0 : 1);
