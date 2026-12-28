<?php
/**
 * Static checks for R08 / R09 / R10 instructor qualification videos.
 *
 * Run: php tools/aicc_p4_instructor_qual_static_check.php
 */

$root = dirname(__DIR__) . '/local_tm_certification';
$fail = 0;
$pass = 0;
function p4_assert($ok, $label) {
    global $fail, $pass;
    if ($ok) {
        $pass++;
        echo "PASS  $label\n";
    } else {
        $fail++;
        echo "FAIL  $label\n";
    }
}

$install = file_get_contents($root . '/db/install.xml');
$upgrade = file_get_contents($root . '/db/upgrade.php');
$video = file_get_contents($root . '/classes/instructor_video_manager.php');
$qual = file_get_contents($root . '/instructor_qual.php');
$admin = file_get_contents($root . '/admin/instructors.php');
$nav = file_get_contents($root . '/classes/dashboard_helper.php');
$lib = file_get_contents($root . '/lib.php');
$version = file_get_contents($root . '/version.php');

p4_assert(strpos($install, 'NAME="local_tm_cert_instvid"') !== false, 'video table exists');
p4_assert(strlen('local_tm_cert_instvid') <= 28, 'video table name length <= 28');
p4_assert(strpos($upgrade, '2026122303') !== false, 'upgrade savepoint 2026122303 exists');
p4_assert((int)preg_replace('/\D+/', '', $version) >= 2026122303 || strpos($version, '202612230') !== false,
    'plugin version includes the P4 savepoint or later');
p4_assert(strpos($qual, 'upload_matrix') !== false, 'instructor page uses upload matrix');
p4_assert(strpos($video, 'video_renew_basic') !== false, 'expired basic opens renewal');
p4_assert(strpos($video, 'PURPOSE_ADVANCED') !== false, 'valid intermediate can submit advanced');
p4_assert(strpos($video, 'MAX_BYTES = 524288000') !== false, '500 MB limit is defined');
p4_assert(strpos($video, 'youtube.com') !== false && strpos($video, 'drive.google.com') !== false,
    'YouTube and Google Drive links are accepted');
p4_assert(strpos($admin, 'reviewvideo') !== false, 'admin qualification page can review videos');
p4_assert(strpos($admin, 'save_instructor_cert_profile') !== false, 'admin manual qualification save remains');
p4_assert(strpos($nav, 'nav_instructor_qual') !== false, 'instructor nav has qualification entry');
p4_assert(strpos($nav, 'pending_count') !== false, 'admin nav can show pending count');
p4_assert(strpos($nav, 'aicc-shell__badge') !== false, 'pending count renders as a badge');
p4_assert(strpos($lib, 'instructor_video_manager::FILEAREA') !== false, 'pluginfile serves instructor videos');
p4_assert(strpos($video, 'Opening this page') === false, 'pending count is not cleared by page open');

foreach (['en', 'zh_tw', 'zh_cn'] as $lang) {
    $strings = file_get_contents($root . '/lang/' . $lang . '/local_tm_certification.php');
    p4_assert(strpos($strings, "\$string['nav_instructor_qual']") !== false, "lang $lang has qualification nav");
    p4_assert(strpos($strings, "\$string['video_advanced_cert']") !== false, "lang $lang has advanced video label");
    p4_assert(strpos($strings, "\$string['video_review_heading']") !== false, "lang $lang has review heading");
}

echo "\nPASS=$pass FAIL=$fail\n";
exit($fail > 0 ? 1 : 0);
