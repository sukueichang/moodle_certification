<?php
/**
 * Static / pure checks for R05 expiry-date core.
 *
 * Run: php tools/aicc_p2_expiry_static_check.php
 */

define('MOODLE_INTERNAL', true);
require_once dirname(__DIR__) . '/local_tm_certification/classes/catalog_manager.php';

use local_tm_certification\catalog_manager;

$fail = 0;
$pass = 0;

function p2_assert($ok, $label) {
    global $fail, $pass;
    if ($ok) {
        $pass++;
        echo "PASS  $label\n";
    } else {
        $fail++;
        echo "FAIL  $label\n";
    }
}

$passday = strtotime('2026-03-01 00:00:00');
$expiry = catalog_manager::instructor_expiry_timestamp($passday, 12);
p2_assert($expiry === strtotime('2027-03-01 00:00:00'), 'first qualification expires 12 months after pass date');
p2_assert(
    catalog_manager::instructor_expiry_timestamp($expiry, 12) === strtotime('2028-03-01 00:00:00'),
    'teaching extension adds 12 months from the original expiry'
);

$root = dirname(__DIR__) . '/local_tm_certification';
$catalog = file_get_contents($root . '/classes/catalog_manager.php');
$session = file_get_contents($root . '/classes/session_manager.php');
$task = file_get_contents($root . '/classes/task/refresh_instructor_expiry.php');
$upgrade = file_get_contents($root . '/db/upgrade.php');
$install = file_get_contents($root . '/db/install.xml');

p2_assert(strpos($catalog, 'max($anchor, self::get_instructor_last_taught_at') === false,
    'live status no longer takes the later of dates and last teaching');
p2_assert(strpos($catalog, 'process_due_instructor_extensions') !== false,
    'due-date extension processor exists');
p2_assert(strpos($catalog, 'extendcheckedat') !== false,
    'extension processor records the processed expiry instant');
p2_assert(strpos($catalog, 'instructor_validity_covers_session') !== false,
    'session window helper exists');
p2_assert(strpos($session, 'instructor_validity_covers_session') !== false,
    'session save checks assigned instructor validity window');
p2_assert(strpos($session, "array_key_exists('starttime', \$data)") !== false,
    'session time changes retrigger instructor validity checks');
p2_assert(strpos($task, 'process_due_instructor_extensions') !== false,
    'daily task runs due-date extension and can catch up');
p2_assert(strpos($upgrade, '2026122301') !== false, 'upgrade savepoint 2026122301 exists');
p2_assert(strpos($install, 'NAME="expiresat"') !== false, 'install.xml stores expiresat');
p2_assert(strpos($install, 'NAME="periodstart"') !== false, 'install.xml stores periodstart');

foreach (['en', 'zh_tw', 'zh_cn'] as $lang) {
    $strings = file_get_contents($root . '/lang/' . $lang . '/local_tm_certification.php');
    p2_assert(strpos($strings, "\$string['error_session_instructor_outside_validity']") !== false,
        "lang $lang has outside-validity error");
}

echo "\nPASS=$pass FAIL=$fail\n";
exit($fail > 0 ? 1 : 0);
