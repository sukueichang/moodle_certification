<?php
/**
 * Browser harness for the shared monthly chart fold.
 *
 * Run from repo root:
 *   php -S 127.0.0.1:8766
 * Open:
 *   http://127.0.0.1:8766/tools/aicc_stat_monthly_fold_harness.php?page=admin&n=12
 */

require_once __DIR__ . '/aicc_stat_monthly_fold_stubs.php';

use local_tm_certification\dashboard_helper;

$page = isset($_GET['page']) ? (string)$_GET['page'] : 'admin';
if (!in_array($page, ['admin', 'instruct', 'mycourses'], true)) {
    $page = 'admin';
}
$n = isset($_GET['n']) ? (int)$_GET['n'] : 12;
if ($n < 0) {
    $n = 0;
}
if ($n > 36) {
    $n = 36;
}
$period = isset($_GET['aicc_period']) ? (string)$_GET['aicc_period'] : 'all';
$chart = dashboard_helper::render_r02_monthly(aicc_monthly_fixture_rows($n));
$levels = '<div class="aicc-panel aicc-stat-panel"><h3 class="aicc-panel__title">各檢定等級成果</h3>'
    . '<p class="aicc-stat-levels__value">下方卡片應隨圖表高度自然移動。</p></div>';

$titles = [
    'admin' => 'Admin 檢定儀表板',
    'instruct' => '講師檢定儀表板',
    'mycourses' => '講師我的開課',
];
$bodyclass = ($page === 'admin') ? 'aicc-dash-page' : 'aicc-dash-page aicc-plugin-page';
$css = '../local_tm_certification/styles/design_system.css';
$dashcss = '../local_tm_certification/styles_dashboard.css';
$js = '../local_tm_certification/javascript/stat_monthly_fold.js?v=6';
$periods = [
    'all' => '全部',
    'year' => '本年',
    'month' => '本月',
    'week' => '本週',
    'yearpick' => '特定年度',
    'monthpick' => '特定月份',
    'custom' => '自訂區間',
];
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo s($titles[$page]); ?> — monthly fold harness</title>
<link rel="stylesheet" href="<?php echo s($css); ?>">
<link rel="stylesheet" href="<?php echo s($dashcss); ?>?v=5">
<style>
  body { margin: 0; background: #dfe7eb; }
  .harness-bar { padding: 12px 16px; background: #102028; color: #fff; font: 14px/1.4 sans-serif; }
  .harness-bar a { color: #d7f0c2; margin-right: 10px; }
  #region-main { padding: 16px; }
  .aicc-shell { min-height: 0; }
</style>
</head>
<body class="<?php echo s($bodyclass); ?>">
<div class="harness-bar">
  <?php echo s($titles[$page]); ?> · n=<?php echo (int)$n; ?> · period=<?php echo s($period); ?>
  <?php foreach (['admin', 'instruct', 'mycourses'] as $key) { ?>
    <a href="?page=<?php echo s($key); ?>&amp;n=<?php echo (int)$n; ?>&amp;aicc_period=<?php echo s($period); ?>"><?php echo s($titles[$key]); ?></a>
  <?php } ?>
  <?php foreach ([0, 1, 5, 6, 12] as $count) { ?>
    <a href="?page=<?php echo s($page); ?>&amp;n=<?php echo (int)$count; ?>&amp;aicc_period=<?php echo s($period); ?>">n=<?php echo (int)$count; ?></a>
  <?php } ?>
</div>
<div id="region-main">
  <div class="aicc-shell aicc-motion-play">
    <div class="aicc-shell__main">
      <div class="aicc-shell__work aicc-page-work aicc-dash-stack">
        <div class="aicc-date-filter" role="search">
          <div class="aicc-date-filter__heading">時間篩選</div>
          <div class="aicc-date-filter__presets" role="group">
            <?php foreach ($periods as $key => $label) {
                $active = ($period === $key) ? ' is-active' : '';
                $href = '?page=' . rawurlencode($page) . '&n=' . (int)$n . '&aicc_period=' . rawurlencode($key);
                echo '<a class="aicc-date-filter__chip' . $active . '" href="' . s($href) . '">' . s($label) . '</a>';
            } ?>
          </div>
        </div>
        <div class="aicc-stat-charts">
          <?php echo $chart; ?>
          <?php echo $levels; ?>
        </div>
        <div class="aicc-panel"><h3 class="aicc-panel__title">場次清單</h3><p>圖表下方內容。</p></div>
      </div>
    </div>
  </div>
</div>
<script src="<?php echo s($js); ?>"></script>
</body>
</html>
