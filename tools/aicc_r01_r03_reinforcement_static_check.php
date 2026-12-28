<?php
/**
 * Static checks for 0.31.0-AICC reinforcement R01-R03.
 *
 * Run: php tools/aicc_r01_r03_reinforcement_static_check.php
 */

$root = dirname(__DIR__) . '/local_tm_certification';
$fail = 0;
$pass = 0;
function r_assert($ok, $label) {
    global $fail, $pass;
    if ($ok) {
        $pass++;
        echo "PASS  $label\n";
    } else {
        $fail++;
        echo "FAIL  $label\n";
    }
}

$instructors = file_get_contents($root . '/admin/instructors.php');
$catalog = file_get_contents($root . '/classes/catalog_manager.php');
$stats = file_get_contents($root . '/classes/instructor_stats.php');
$certstats = file_get_contents($root . '/classes/instructor_cert_stats.php');
$r02 = file_get_contents($root . '/classes/r02_stats.php');
$prereq = file_get_contents($root . '/classes/prerequisite_helper.php');
$batch = file_get_contents($root . '/classes/batch_helper.php');
$grant = file_get_contents($root . '/classes/instructor_cert_helper.php');
$video = file_get_contents($root . '/classes/instructor_video_manager.php');
$dash = file_get_contents($root . '/classes/dashboard_helper.php');
$zh = file_get_contents($root . '/lang/zh_tw/local_tm_certification.php');
$en = file_get_contents($root . '/lang/en/local_tm_certification.php');
$version = file_get_contents($root . '/version.php');

r_assert(strpos($catalog, 'function instructor_missing_stored_expiry') !== false,
    'missing expiry helper exists');
r_assert(strpos($instructors, 'instructor_missing_stored_expiry') !== false
    && strpos($instructors, 'instructor_missing_expiry_warn') !== false,
    'admin instructor list shows the missing-expiry warning');
r_assert(strpos($zh, "instructor_missing_expiry_warn'] = '尚未設定資格到期日'") !== false,
    'zh_tw warning text matches Owner wording');
r_assert(strpos($stats, "sessionkind = 'exam'") === false,
    'exam session scope no longer excludes instructor-cert sessions');
r_assert(strpos($r02, "kind === 'instructor'") !== false,
    'instructor-cert attempts do not block historical exam fill');
r_assert(strpos($dash, 'render_instructor_cert_stat_cards') !== false,
    'dashboard renders independent instructor-cert cards');
r_assert(strpos($prereq, 'function evaluate_instructor_cert_row') !== false
    && strpos($prereq, 'user_ever_held_instructor_level') !== false,
    'intermediate instructor-cert requires prior basic instructor qualification');
r_assert(strpos($batch, 'evaluate_instructor_cert_row') !== false,
    'roster preview uses the instructor-cert prerequisite');
r_assert(strpos($en, 'basic_instructor_required') !== false, 'English prerequisite reason exists');
r_assert(strpos($grant, 'meets_grant_prerequisite') !== false
    && strpos($grant, 'user_ever_held_instructor_level') !== false,
    'intermediate instructor grant re-checks prior basic instructor qualification');
r_assert(strpos($video, 'meets_advanced_intermediate_condition') !== false,
    'advanced video review re-checks valid intermediate instructor qualification');
r_assert(strpos($en, 'error_video_advanced_intermediate_required') !== false, 'English advanced intermediate gate exists');
r_assert(strpos($zh, 'error_video_advanced_intermediate_required') !== false, 'zh_tw advanced intermediate gate exists');
r_assert(strpos($certstats, 'local_tm_cert_instlvl') !== false,
    'instructor-cert pass cards count Admin grants and historical qualifications');
r_assert(strpos($certstats, 'renewedat') !== false,
    'instructor-cert pass cards treat qualification renewal as passed');
r_assert(strpos($certstats, 'PURPOSE_ADVANCED') !== false,
    'advanced instructor-cert passes still include approved advanced videos');
r_assert(strpos($version, '2026122801') !== false, 'plugin version is 2026122801');

echo "\nPASS=$pass FAIL=$fail\n";
exit($fail > 0 ? 1 : 0);
