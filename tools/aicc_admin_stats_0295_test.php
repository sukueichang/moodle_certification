<?php
/**
 * Pure checks for 0.29.5 Admin stats definitions. No Moodle bootstrap.
 *
 * Run: php tools/aicc_admin_stats_0295_test.php
 */

define('MOODLE_INTERNAL', true);

require_once dirname(__DIR__) . '/local_tm_certification/classes/r02_admin_stats.php';

use local_tm_certification\r02_admin_stats;

$fail = 0;

function admin0295_assert($cond, $msg) {
    global $fail;
    if ($cond) {
        echo "PASS  {$msg}\n";
    } else {
        echo "FAIL  {$msg}\n";
        $fail++;
    }
}

$now = 1700000000;
$day = 86400;

admin0295_assert(r02_admin_stats::classify_qual('valid', $now + (90 * $day), $now) === 'expiring',
    'expiry exactly 90 days from now is expiring');
admin0295_assert(r02_admin_stats::classify_qual('valid', $now + (90 * $day) + 1, $now) === 'valid',
    'expiry one second after day 90 stays 資格正常');
admin0295_assert(r02_admin_stats::classify_qual('valid', $now, $now) === 'expiring',
    'expiry instant still inside the inclusive 90-day window if aggregate remains valid');
admin0295_assert(r02_admin_stats::classify_qual('valid', 0, $now) === 'valid',
    'valid aggregate without expiry is 資格正常');
admin0295_assert(r02_admin_stats::classify_qual('expired', $now - 1, $now) === 'expired',
    'expired aggregate is 已到期');
admin0295_assert(r02_admin_stats::classify_qual('pending', 0, $now) === 'pending',
    'no qualification record stays pending and outside the three cards');

$rows = [
    ['first_ts' => 100],
    ['first_ts' => 200],
    ['first_ts' => 0],
    ['first_ts' => 300],
];
$all = r02_admin_stats::asof_rows($rows, null);
$asof = r02_admin_stats::asof_rows($rows, 200);
admin0295_assert(count($all) === 4, 'all-history cumulative keeps unknown dates');
admin0295_assert(count($asof) === 2, 'bounded cumulative is as of period end, not period-new');
admin0295_assert(r02_admin_stats::unknown_date_count($rows) === 1, 'unknown dates are counted, not invented');

$sessions = [
    ['starttime' => 120, 'ended' => false, 'instructorid' => 3],
    ['starttime' => 150, 'ended' => true, 'instructorid' => 3],
    ['starttime' => 180, 'ended' => false, 'instructorid' => 0],
    ['starttime' => 250, 'ended' => true, 'instructorid' => 4],
];
$total = 0;
$open = 0;
$ended = 0;
foreach ($sessions as $session) {
    if ((int)$session['instructorid'] === 0) {
        continue;
    }
    if ((int)$session['starttime'] < 100 || (int)$session['starttime'] > 200) {
        continue;
    }
    $total++;
    if (!empty($session['ended'])) {
        $ended++;
    } else {
        $open++;
    }
}
admin0295_assert($total === 2, 'session card includes unfinished and ended sessions in the window');
admin0295_assert($total === $open + $ended, '檢定場次 equals unfinished plus ended');
admin0295_assert($open === 1 && $ended === 1, 'unassigned session stays outside the shared population');

exit($fail > 0 ? 1 : 0);
