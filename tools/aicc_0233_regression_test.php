<?php
/**
 * 0.23.3-AICC regression: AICC account page, frontpage hide scope,
 * instructor section cards, no GET enrolment, course-path matching.
 *
 * Usage: php tools/aicc_0233_regression_test.php
 *
 * @package    local_tm_certification
 */

define('MOODLE_INTERNAL', true);
if (!defined('SITEID')) {
    define('SITEID', 1);
}

require_once __DIR__ . '/../local_tm_certification/classes/request_path.php';
require_once __DIR__ . '/../local_tm_certification/classes/material_guard.php';
require_once __DIR__ . '/../local_tm_certification/classes/material_policy.php';
require_once __DIR__ . '/../local_tm_certification/classes/login_page_manager.php';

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

$pluginroot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'local_tm_certification';
$dash = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'dashboard_helper.php');
$accountphp = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'account.php');
$accountcls = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'account_settings.php');
$lib = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'lib.php');
$guard = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'material_guard.php');
$access = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'material_access.php');
$frame = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'app_frame.php');
$catalog = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'material_catalog.php');
$materials = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'materials.php');
$matcss = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'styles' . DIRECTORY_SEPARATOR . 'materials.css');
$framecss = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'styles' . DIRECTORY_SEPARATOR . 'aicc_app_frame.css');
$dashcss = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'styles_dashboard.css');
$studentcss = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'styles' . DIRECTORY_SEPARATOR . 'student_pages.css');
$version = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'version.php');

aicc_check(
    'VER-0233',
    strpos($version, '2026121007') !== false && strpos($version, '0.23.4-AICC') !== false,
    'plugin version remains 0.23.4-AICC / 2026121007 after 0.23.3 checks'
);

aicc_check(
    'BUG003-ACCOUNT-PAGE',
    file_exists($pluginroot . DIRECTORY_SEPARATOR . 'account.php')
        && strpos($accountphp, 'account_settings::require_self') !== false
        && strpos($accountphp, 'open_shell') !== false
        && strpos($accountphp, 'confirm_sesskey') !== false,
    'account.php uses shared shell, sesskey, and self-only settings'
);

aicc_check(
    'BUG003-MENU-AICC',
    strpos($dash, 'account_settings::url(\'profile\')') !== false
        && strpos($dash, 'account_settings::url(\'avatar\')') !== false
        && strpos($dash, 'account_settings::url(\'password\')') !== false
        && strpos($dash, 'account_settings::url(\'language\')') !== false
        && strpos($dash, '/login/logout.php') !== false
        && strpos($dash, 'sesskey') !== false
        && strpos($dash, '/user/language.php') === false
        && strpos($dash, '/user/edit.php') === false,
    'user menu points at AICC account tabs; logout stays native+sesskey'
);

aicc_check(
    'BUG003-NO-CAP-GRANT',
    strpos($accountphp, "require_capability('moodle/user:editownprofile") === false
        && strpos($accountcls, 'assign_capability') === false
        && strpos($lib, "moodle/user:editownprofile") === false,
    'does not grant moodle/user:editownprofile'
);

aicc_check(
    'BUG003-PROTECTED',
    strpos($accountcls, 'nationalid') !== false
        && strpos($accountcls, 'candidateid') !== false
        && strpos($accountcls, "'instructor'") !== false
        && strpos($accountcls, 'user_update_user') === false
        && strpos($accountphp, 'section === \'profile\'') !== false,
    'identity fields stay read-only; profile POST does not update user records'
);

aicc_check(
    'BUG003-AVATAR-SELF',
    strpos($accountcls, 'process_new_icon') !== false
        && strpos($accountcls, 'posted_target_is_self') !== false
        && strpos($accountcls, 'IMAGETYPE_JPEG') !== false
        && strpos($accountcls, 'disableuserimages') !== false
        && strpos($accountcls, 'delete_area_files') !== false,
    'avatar uses Moodle File/GD API and rejects other user ids'
);

aicc_check(
    'BUG003-PASSWORD-CORE',
    strpos($accountcls, 'can_change_password') !== false
        && strpos($accountcls, 'check_password_policy') !== false
        && strpos($accountcls, 'strip_tags') !== false
        && strpos($accountcls, 'user_update_password') !== false
        && strpos($accountcls, 'user_login') !== false
        && strpos($accountcls, 'password') !== false
        && strpos($accountcls, '$DB->set_field(\'user\', \'password\'') === false,
    'password goes through auth plugin and policy; no direct hash write'
);

aicc_check(
    'BUG003-LANG-ONLY',
    strpos($accountcls, 'set_field(\'user\', \'lang\'') !== false
        && strpos($accountcls, 'login_language::persist_choice') !== false
        && substr_count($accountcls, 'set_field(\'user\'') === 3,
    'language writes only user.lang (plus picture field elsewhere)'
);

aicc_check(
    'BUG005-SCOPE',
    strpos($lib, 'hideNativeFrontpage') !== false
        && strpos($lib, 'aicc-plugin-page') !== false
        && strpos($lib, 'pagelayout-frontpage') !== false
        && strpos($framecss, 'pagelayout-frontpage') !== false
        && strpos($framecss, '#frontpage-category-names') !== false
        && strpos($dashcss, 'aicc-plugin-page.pagelayout-frontpage') !== false
        && strpos($framecss, 'body.aicc-plugin-page .navbar') !== false,
    'frontpage hide is scoped to learner home, not site-wide'
);

aicc_check(
    'BUG006-NO-CLIP',
    strpos($matcss, 'overflow: visible') !== false
        && strpos($matcss, 'flex: 0 0 auto') !== false
        && strpos($studentcss, 'aicc-page-work > *') !== false
        && strpos($studentcss, 'flex: 0 0 auto') !== false,
    'section cards do not shrink or clip actions'
);

aicc_check(
    'ENH001-SIMPLE-SECTIONS',
    strpos($catalog, 'function sections_for_course') !== false
        && strpos($catalog, 'get_section_name') !== false
        && strpos($catalog, 'url_item($cm, false)') !== false
        && strpos($catalog, 'file_item($cm, false)') !== false
        && strpos($catalog, 'self::label_item') === false
        && strpos($materials, 'render_items($section[\'items\'], true)') !== false
        && strpos($materials, 'aicc-material-section__summary') === false
        && strpos($catalog, '最新資訊') === false
        && strpos($materials, '管理辦法') === false,
    'instructor library is section title + supported files only; names not hardcoded'
);

aicc_check(
    'SEC-NO-GET-ENROL',
    strpos($access, 'function reconcile') === false
        && strpos($guard, 'unenrol') === false
        && strpos($guard, 'sync_moodle_enrolment') === false
        && strpos($frame, 'sync_moodle_enrolment') === false,
    'GET path still does not create or remove enrolments'
);

aicc_check(
    'BUG002-PATH',
    request_path::is_course_view('/mymoodle/course/view.php')
        && request_path::is_course_view('/course/view.php')
        && !request_path::is_course_view('/course/index.php')
        && request_path::is_quiz_or_attendance('/mod/quiz/view.php'),
    'course-home matching and quiz exception still hold'
);

aicc_check(
    'SEC-POLICY',
    material_policy::may_read_level(false, [], false) === false
        && material_policy::may_read_instructor_library(false, false) === false
        && material_policy::may_read_level(false, [1], false) === true,
    'material grants unchanged'
);

aicc_check(
    'ENH002-NO-CFG',
    strpos(file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'login_page_manager.php'), "set_config('forgottenpasswordurl'") === false
        && login_page_manager::class !== '',
    'forgottenpasswordurl is still not written'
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
    $evidenceDir . DIRECTORY_SEPARATOR . '0233_regression.json',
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
