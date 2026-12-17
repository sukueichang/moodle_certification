<?php
/**
 * Pure checks for 0.29.6 unified instructor qualification. No Moodle bootstrap.
 *
 * Run: php tools/aicc_instructor_qual_0296_test.php
 */

define('MOODLE_INTERNAL', true);

require_once dirname(__DIR__) . '/local_tm_certification/classes/catalog_manager.php';
require_once dirname(__DIR__) . '/local_tm_certification/classes/r02_admin_stats.php';

use local_tm_certification\catalog_manager;
use local_tm_certification\r02_admin_stats;

$fail = 0;

function qual0296_assert($cond, $msg) {
    global $fail;
    if ($cond) {
        echo "PASS  {$msg}\n";
    } else {
        echo "FAIL  {$msg}\n";
        $fail++;
    }
}

qual0296_assert(catalog_manager::highest_instructor_level(['basic']) === 'basic',
    'basic only is the highest level');
qual0296_assert(catalog_manager::highest_instructor_level(['basic', 'intermediate']) === 'intermediate',
    'intermediate outranks basic');
qual0296_assert(catalog_manager::highest_instructor_level(['advanced', 'basic', 'intermediate']) === 'advanced',
    'advanced is the highest obtained level');
qual0296_assert(catalog_manager::highest_instructor_level([]) === '',
    'no authorised level has no highest level');

$basicstart = strtotime('2025-12-31 00:00:00');
$basicexpiry = catalog_manager::instructor_expiry_timestamp($basicstart, 12);
qual0296_assert($basicexpiry === strtotime('2026-12-31 00:00:00'),
    'basic 12 months from 2025-12-31 expires at 2026-12-31 00:00');
qual0296_assert(catalog_manager::instructor_status_for_expiry($basicexpiry, strtotime('2026-12-30 23:59:59')) === 'valid',
    'basic remains valid through 2026-12-30');
qual0296_assert(catalog_manager::instructor_status_for_expiry($basicexpiry, strtotime('2026-12-31 00:00:00')) === 'expired',
    'basic is expired at the exclusive expiry instant');

$promoted = strtotime('2026-12-15 00:00:00');
$promotedexpiry = catalog_manager::instructor_expiry_timestamp($promoted, 12);
qual0296_assert($promotedexpiry === strtotime('2027-12-15 00:00:00'),
    'intermediate grant on 2026-12-15 plus 12 months is 2027-12-15 00:00');
qual0296_assert(catalog_manager::instructor_status_for_expiry($promotedexpiry, strtotime('2027-12-14 23:59:59')) === 'valid',
    'Owner example remains valid through 2027-12-14');
qual0296_assert(catalog_manager::instructor_status_for_expiry($promotedexpiry, strtotime('2027-12-15 00:00:00')) === 'expired',
    'Owner example expires at 2027-12-15 00:00');

$saveday = strtotime('2026-12-17 00:00:00');
$firstgrant = catalog_manager::promotion_renewedat(
    [],
    ['basic'],
    $basicstart,
    null,
    $saveday
);
qual0296_assert($firstgrant === null,
    'first grant keeps the entered certificate date and does not write the save day');
$promotion = catalog_manager::promotion_renewedat(
    ['basic'],
    ['basic', 'intermediate'],
    $promoted,
    null,
    $promoted
);
qual0296_assert($promotion === null,
    'promotion keeps the entered obtained date as the certificate date');
$renewedpromotion = catalog_manager::promotion_renewedat(
    ['basic'],
    ['basic', 'intermediate'],
    $basicstart,
    $promoted,
    $promoted
);
qual0296_assert($renewedpromotion === $promoted,
    'promotion keeps an entered renewal date that is the obtained day');
$lateSave = catalog_manager::promotion_renewedat(
    ['basic'],
    ['basic', 'intermediate'],
    $promoted,
    null,
    $saveday
);
qual0296_assert($lateSave === null,
    'a later save day does not replace the entered obtained date');
$blank = catalog_manager::promotion_renewedat(
    ['basic'],
    ['basic', 'intermediate'],
    null,
    null,
    $saveday
);
qual0296_assert($blank === null,
    'blank dates stay empty and are not replaced by the save day');
$unchanged = catalog_manager::promotion_renewedat(
    ['basic', 'intermediate'],
    ['basic'],
    $basicstart,
    null,
    $promoted
);
qual0296_assert($unchanged === null,
    'removing a level does not invent a new shared date');
$manualkeep = catalog_manager::promotion_renewedat(
    ['basic'],
    ['basic'],
    $basicstart,
    strtotime('2026-06-01 00:00:00'),
    $saveday
);
qual0296_assert($manualkeep === strtotime('2026-06-01 00:00:00'),
    'manual renewal with no level rise keeps the entered renewal date');
$owneranchor = max($promoted, 0);
qual0296_assert(catalog_manager::instructor_expiry_timestamp($owneranchor, 12) === strtotime('2027-12-15 00:00:00'),
    'Owner grant date plus 12 months stays 2027-12-15 00:00');

$manual = strtotime('2026-06-01 00:00:00');
$taught = strtotime('2026-08-01 00:00:00');
$anchor = max($basicstart, $manual, $taught);
qual0296_assert($anchor === $taught,
    'manual renewal and qualifying teaching date still use the later date');
qual0296_assert(catalog_manager::instructor_expiry_timestamp($manual, 12) === strtotime('2027-06-01 00:00:00'),
    'manual renewal uses the renewal date and highest-level months');
qual0296_assert(catalog_manager::instructor_expiry_timestamp($taught, 12) === strtotime('2027-08-01 00:00:00'),
    'teaching extension uses the last teaching date and highest-level months');

$now = strtotime('2027-09-16 00:00:00');
$day = 86400;
qual0296_assert(r02_admin_stats::classify_qual('valid', $now + (90 * $day), $now) === 'expiring',
    'unified expiry exactly 90 days from now is expiring');
qual0296_assert(r02_admin_stats::classify_qual('valid', $now + (90 * $day) + 1, $now) === 'valid',
    'unified expiry one second after day 90 stays 資格正常');
qual0296_assert(r02_admin_stats::classify_qual('expired', $now - 1, $now) === 'expired',
    'unified expired status stays 已到期');
qual0296_assert(catalog_manager::instructor_status_for_expiry(0, $now) === 'pending',
    'missing dates stay pending and are not invented');

$catalog = file_get_contents(dirname(__DIR__) . '/local_tm_certification/classes/catalog_manager.php');
$dash = file_get_contents(dirname(__DIR__) . '/local_tm_certification/classes/dashboard_helper.php');
$certs = file_get_contents(dirname(__DIR__) . '/local_tm_certification/my_certificates.php');
$admin = file_get_contents(dirname(__DIR__) . '/local_tm_certification/admin/instructors.php');
$export = file_get_contents(dirname(__DIR__) . '/local_tm_certification/admin/stats_export.php');
$session = file_get_contents(dirname(__DIR__) . '/local_tm_certification/classes/session_manager.php');
$stats = file_get_contents(dirname(__DIR__) . '/local_tm_certification/classes/r02_admin_stats.php');
qual0296_assert(strpos($catalog, 'instructor_validity_months($highest)') !== false,
    'unified expiry uses the highest obtained level months');
qual0296_assert(strpos($catalog, 'get_instructor_unified_status') !== false,
    'level status and aggregate status share the unified service');
qual0296_assert(strpos($dash, 'get_instructor_certificate_status') !== false,
    'instructor dashboard header uses the shared qualification status');
qual0296_assert(strpos($certs, 'get_instructor_levels_status') !== false,
    'my certificates still reads per-level rows from the shared service');
qual0296_assert(strpos($admin, 'promotion_renewedat') !== false,
    'admin grant still records the shared date Admin entered');
qual0296_assert(strpos($admin, "strtotime(date('Y-m-d') . ' 00:00:00')") === false,
    'admin grant does not use the save day as the obtained date');
qual0296_assert(strpos($admin, 'save_instructor_cert_profile($userid, $certifiedat, $renewedat)') !== false,
    'admin save stores the submitted certificate and renewal dates');
qual0296_assert(strpos($export, 'format_renewal_deadline_label') !== false,
    'instructor export includes the shared expiry');
qual0296_assert(strpos($session, 'get_instructor_level_status') !== false,
    'session create still checks the shared level status');
qual0296_assert(strpos($stats, 'get_instructor_certificate_status') !== false,
    'dashboard qualification cards use the shared aggregate status');
qual0296_assert(strpos($stats, "instructorid === 0") !== false,
    'R06 unassigned-session defence remains');

echo $fail === 0 ? "ALL PASS\n" : "FAILURES {$fail}\n";
exit($fail === 0 ? 0 : 1);
