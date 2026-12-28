<?php
/**
 * Static checks for P6 instructor-lifecycle defect fixes.
 *
 * Run: php tools/aicc_p6_lifecycle_fix_static_check.php
 */

$root = dirname(__DIR__) . '/local_tm_certification';
$fail = 0;
$pass = 0;
function p6_assert($ok, $label) {
    global $fail, $pass;
    if ($ok) {
        $pass++;
        echo "PASS  $label\n";
    } else {
        $fail++;
        echo "FAIL  $label\n";
    }
}

$helper = file_get_contents($root . '/classes/instructor_cert_helper.php');
$edit = file_get_contents($root . '/admin/edit_session.php');
$session = file_get_contents($root . '/classes/session_manager.php');
$catalog = file_get_contents($root . '/classes/catalog_manager.php');
$stats = file_get_contents($root . '/classes/r02_stats.php');
$adminstats = file_get_contents($root . '/classes/r02_admin_stats.php');
$batch = file_get_contents($root . '/classes/batch_helper.php');
$enrol = file_get_contents($root . '/classes/enrolment_manager.php');
$events = file_get_contents($root . '/db/events.php');
$upgrade = file_get_contents($root . '/db/upgrade.php');
$version = file_get_contents($root . '/version.php');

p6_assert(strpos($helper, 'maybe_grant_for_userid') !== false, 'quiz or later pass can recheck instructor grant');
p6_assert(strpos($helper, 'alreadyheld && !$expired') !== false, 'valid existing level is not date-rewritten on catch-up');
p6_assert(strpos($events, 'quiz_attempt_submitted') !== false, 'quiz submit observer is registered');
p6_assert(strpos($edit, 'KIND_EXAM') !== false && strpos($edit, 'lockedkind') !== false,
    'instructor session edit keeps the existing session kind');
p6_assert(strpos($session, 'error_session_instructor_kind_admin_only') !== false
    && strpos($session, '$newkind !== $currentkind') !== false,
    'backend blocks non-admin session kind changes');
p6_assert(strpos($catalog, 'expiresat <= 0 && $anchor > 0') === false,
    'missing stored expiry stays pending');
p6_assert(strpos($catalog, 'userid_has_session_quiz_attempt') !== false,
    'teaching credit uses session-window quiz attempts');
p6_assert(strpos($stats, "s.sessionkind = 'exam'") !== false,
    'historical fill ignores instructor-cert enrols');
p6_assert(strpos($adminstats, "sessionkind === 'instructor'") === false,
    'venue session counts include instructor-cert sessions');
p6_assert(strpos($batch, "if (\$instructorcert) {\n            \$certlevel = 'basic';") === false,
    'instructor-cert preview keeps the session level for prerequisite checks');
p6_assert(strpos($enrol, 'if (prerequisite_helper::requires_prerequisite($certlevel))') !== false,
    'manual roster add applies same-level prerequisite on instructor-cert');
p6_assert(strpos($upgrade, '2026122305') !== false, 'upgrade savepoint 2026122305 exists');
p6_assert(strpos($upgrade, '2026122306') !== false, 'upgrade savepoint 2026122306 exists');
p6_assert(strpos($upgrade, '2026122307') !== false, 'upgrade savepoint 2026122307 exists');
p6_assert(strpos($upgrade, '2026122308') !== false, 'upgrade savepoint 2026122308 exists');
p6_assert(strpos($upgrade, '2026122309') !== false, 'upgrade savepoint 2026122309 exists');
p6_assert(strpos($upgrade, '2026122310') !== false, 'upgrade savepoint 2026122310 exists');
p6_assert(strpos($upgrade, '2026122311') !== false, 'upgrade savepoint 2026122311 exists');
p6_assert(strpos($upgrade, '2026122402') !== false, 'upgrade savepoint 2026122402 exists');
p6_assert(strpos($upgrade, '2026122403') !== false, 'upgrade savepoint 2026122403 exists');
p6_assert(strpos($upgrade, '2026122404') !== false, 'upgrade savepoint 2026122404 exists');
p6_assert(strpos($upgrade, '2026122405') !== false, 'upgrade savepoint 2026122405 exists');
p6_assert(strpos($upgrade, '2026122406') !== false, 'upgrade savepoint 2026122406 exists');
p6_assert(strpos($upgrade, '2026122407') !== false, 'upgrade savepoint 2026122407 exists');
p6_assert(strpos($upgrade, '2026122408') !== false, 'upgrade savepoint 2026122408 exists');
p6_assert(strpos($upgrade, '2026122409') !== false, 'upgrade savepoint 2026122409 exists');
p6_assert(strpos($upgrade, '2026122410') !== false, 'upgrade savepoint 2026122410 exists');
p6_assert(strpos($upgrade, '2026122411') !== false, 'upgrade savepoint 2026122411 exists');
p6_assert(strpos($upgrade, '2026122412') !== false, 'upgrade savepoint 2026122412 exists');
p6_assert(strpos($upgrade, '2026122801') !== false, 'upgrade savepoint 2026122801 exists');
p6_assert(strpos($version, '2026122801') !== false, 'plugin version is 2026122801');
$certadmin = file_get_contents($root . '/admin/instructor_certs.php');
$certeditor = file_get_contents($root . '/admin/instructor_cert_editor.php');
p6_assert(strpos($certeditor, 'aicc-icert-stage') !== false, 'instructor cert editor keeps fields readable on the preview canvas');
p6_assert(strpos($certeditor, 'instructor_cert_editor_hint') !== false, 'instructor cert editor explains drag placement');
p6_assert(strpos($certadmin, 'instructor_cert_editor.php') !== false, 'template page opens the PDF-size editor');
$mycerts = file_get_contents($root . '/my_certificates.php');
p6_assert(strpos($mycerts, 'aicc-table--nowrap') !== false, 'my certificates exam table does not crush columns');
$searchpage = file_get_contents($root . '/student_search.php');
p6_assert(strpos($searchpage, 'id_student_search_q') !== false, 'student search input has a label target');
$certpage = file_get_contents($root . '/admin/instructor_certs.php');
p6_assert(strpos($certpage, 'id_bgfile') !== false, 'instructor cert background input has a label target');
p6_assert(strpos($certeditor, 'aicc-icert-dock') !== false, 'instructor cert editor layout is present');
$instructorspage = file_get_contents($root . '/admin/instructors.php');
p6_assert(strpos($instructorspage, 'id_certifiedat_') !== false, 'manual grant date inputs are labelled');
p6_assert(strpos($instructorspage, "['id' => 'video-review']") !== false
    && strpos($instructorspage, 'aicc-panel (levels)') !== false
    && strpos($instructorspage, "['id' => 'video-review']") < strpos($instructorspage, 'aicc-panel (levels)'),
    'video review panel is placed before the instructor grant list');
$opscss = file_get_contents($root . '/styles/ops_pages.css');
p6_assert(strpos($opscss, '.aicc-shell .aicc-filter-row') !== false, 'filter row layout CSS exists');
p6_assert(strpos($edit, 'fitem_id_name_preview') !== false,
    'session name preview writes into the Moodle static field');
$enrolpage = file_get_contents($root . '/admin/enrol.php');
p6_assert(strpos($enrolpage, 'enrol_password_hint_instructor') !== false,
    'instructor-cert enrol page uses the keep-password hint');
p6_assert(strpos($enrolpage, 'enrol_single_preview_hint_instructor') !== false,
    'instructor-cert enrol preview hint does not claim a password reset');
$en = file_get_contents($root . '/lang/en/local_tm_certification.php');
p6_assert(strpos($en, "\$string['session_name_instructor_suffix'] = ' Instructor certification class'") !== false,
    'English instructor session name has a space after the level');
$appearance = file_get_contents($root . '/classes/appearance_manager.php');
p6_assert(strpos($appearance, '\\html_writer::empty_tag') !== false,
    'favicon link tags use global html_writer');

echo "\nPASS=$pass FAIL=$fail\n";
exit($fail > 0 ? 1 : 0);
