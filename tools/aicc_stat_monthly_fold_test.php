<?php
/**
 * Markup checks for the shared monthly chart fold. No Moodle install.
 *
 * Run: php tools/aicc_stat_monthly_fold_test.php
 */

require_once __DIR__ . '/aicc_stat_monthly_fold_stubs.php';

use local_tm_certification\dashboard_helper;

$fail = 0;

function fold_assert($cond, $msg) {
    global $fail;
    if ($cond) {
        echo "PASS  {$msg}\n";
    } else {
        echo "FAIL  {$msg}\n";
        $fail++;
    }
}

function fold_count($html, $needle) {
    return substr_count($html, $needle);
}

foreach ([0, 1, 5] as $count) {
    $html = dashboard_helper::render_r02_monthly(aicc_monthly_fixture_rows($count));
    fold_assert(fold_count($html, 'class="aicc-stat-bar"') === $count,
        $count . ' rows render without extra class on small sets');
    fold_assert(strpos($html, 'aicc-stat-monthly__toggle') === false, $count . ' rows have no expand button');
    fold_assert(strpos($html, 'data-aicc-monthly-fold="0"') !== false, $count . ' rows stay unfolded');
}

$html6 = dashboard_helper::render_r02_monthly(aicc_monthly_fixture_rows(6));
fold_assert(substr_count($html6, 'class="aicc-stat-bar"') === 5, '6 rows show 5 preview bars');
fold_assert(substr_count($html6, 'aicc-stat-bar aicc-stat-bar--extra') === 1, '6 rows keep 1 extra bar');
fold_assert(strpos($html6, '顯示更多') !== false, '6 rows show 顯示更多');
fold_assert(strpos($html6, 'aria-expanded="false"') !== false, '6 rows start collapsed');
fold_assert(strpos($html6, 'aria-controls="aicc-stat-monthly-more-') !== false, 'toggle points at extra region');
fold_assert(strpos($html6, 'aria-hidden="true"') !== false, 'extra region starts hidden from AT');
fold_assert(strpos($html6, 'data-label-collapse="收合"') !== false, 'expanded label is 收合');

$html12 = dashboard_helper::render_r02_monthly(aicc_monthly_fixture_rows(12));
fold_assert(substr_count($html12, 'class="aicc-stat-bar"') === 5, '12 rows show 5 preview bars');
fold_assert(substr_count($html12, 'aicc-stat-bar aicc-stat-bar--extra') === 7, '12 rows keep 7 extra bars');
fold_assert(strpos($html12, '2025-01') < strpos($html12, '2025-06'), 'month order stays chronological');

$rows = aicc_monthly_fixture_rows(12);
$max = 1;
foreach ($rows as $row) {
    $max = max($max, (int)$row['attempts']);
}
$firstwidth = (int)round(((int)$rows[0]['attempts'] / $max) * 100);
$last = $rows[11];
$lastwidth = (int)round(((int)$last['attempts'] / $max) * 100);
fold_assert(strpos($html12, 'width:' . $firstwidth . '%') !== false, 'preview bar width uses full-series max');
fold_assert(strpos($html12, 'width:' . $lastwidth . '%') !== false, 'hidden bar width uses the same full-series max');

$previewmax = 1;
for ($i = 0; $i < 5; $i++) {
    $previewmax = max($previewmax, (int)$rows[$i]['attempts']);
}
fold_assert($previewmax !== $max, 'fixture max is outside the first 5 rows so preview-only max would differ');

echo 'FAIL=' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
