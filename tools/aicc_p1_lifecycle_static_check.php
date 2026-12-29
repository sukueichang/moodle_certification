<?php
/**
 * Static checks for instructor-lifecycle P1 (R01 / R04 / R06).
 *
 * Usage: php tools/aicc_p1_lifecycle_static_check.php
 */

$root = dirname(__DIR__);
$plugin = $root . '/local_tm_certification';
$fail = 0;
$pass = 0;

function aicc_p1_assert($ok, $label) {
    global $fail, $pass;
    if ($ok) {
        $pass++;
        echo "PASS  $label\n";
    } else {
        $fail++;
        echo "FAIL  $label\n";
    }
}

$mycert = file_get_contents($plugin . '/my_certificates.php');
aicc_p1_assert(strpos($mycert, "resolve_dashboard_view() !== 'examinee'") !== false,
    'R06 examinee certificates page hides dashboard button');
aicc_p1_assert(strpos($mycert, "nav_dashboard") !== false,
    'R06 instructor/admin certificates page still references dashboard label');

$nav = file_get_contents($plugin . '/classes/dashboard_helper.php');
aicc_p1_assert(strpos($nav, "nav_student_search") !== false,
    'R01 instructor nav contains student search');
aicc_p1_assert(strpos($nav, "student_search.php") !== false,
    'R01 instructor nav points to student_search.php');

$search = file_get_contents($plugin . '/student_search.php');
$searchservice = file_get_contents($plugin . '/classes/student_search_service.php');
aicc_p1_assert(strpos($searchservice, 'instructorid') !== false,
    'R01 my-student tag uses assigned teaching instructor');
aicc_p1_assert(strpos($search, 'user_can_instruct') !== false,
    'R01 instructor search requires instruct identity');
aicc_p1_assert(strpos($search, 'admin/students.php') !== false,
    'R01 admin is sent to existing student details search');
aicc_p1_assert(strpos($search, 'u.email') === false && strpos($searchservice, 'u.email') === false,
    'R01 instructor search does not select email');

$students = file_get_contents($plugin . '/admin/students.php');
aicc_p1_assert(strpos($students, 'user_can_manage') !== false,
    'R01 admin student details remains manage-only');

$appearance = file_get_contents($plugin . '/classes/appearance_manager.php');
aicc_p1_assert(strpos($appearance, 'FILEAREA_FAVICON') !== false, 'R04 favicon file area exists');
aicc_p1_assert(strpos($appearance, 'favicon_link_tags') !== false, 'R04 favicon link tags helper exists');
aicc_p1_assert(strpos($appearance, '\\html_writer::empty_tag') !== false,
    'R04 namespaced favicon tags call global html_writer');
aicc_p1_assert(strpos($appearance, 'ensure_favicon_versioned_path') !== false, 'R04 favicon path includes file content id');
aicc_p1_assert(strpos($appearance, 'aicc_favicon.js') !== false, 'R04 favicon tags load icon override script');

$adminappearance = file_get_contents($plugin . '/admin/appearance.php');
aicc_p1_assert(strpos($adminappearance, 'favicon_file') !== false, 'R04 appearance form accepts favicon upload');
aicc_p1_assert(strpos($adminappearance, 'appearance_favicon_hint') !== false, 'R04 appearance form shows size/format hint');

$lib = file_get_contents($plugin . '/lib.php');
aicc_p1_assert(strpos($lib, 'favicon_link_tags') !== false, 'R04 head callback injects favicon');
aicc_p1_assert(strpos($lib, 'FILEAREA_FAVICON') !== false, 'R04 favicon pluginfile is public');

$login = file_get_contents($plugin . '/login.php');
aicc_p1_assert(strpos($login, 'favicon_link_tags') !== false, 'R04 custom login page outputs favicon');

foreach (['en', 'zh_tw', 'zh_cn'] as $lang) {
    $strings = file_get_contents($plugin . '/lang/' . $lang . '/local_tm_certification.php');
    foreach (['nav_student_search', 'appearance_favicon_heading', 'student_search_intro', 'instructor_cert_bg_file'] as $key) {
        aicc_p1_assert(strpos($strings, "\$string['$key']") !== false, "lang $lang has $key");
    }
}

echo "\nPASS=$pass FAIL=$fail\n";
exit($fail > 0 ? 1 : 0);
