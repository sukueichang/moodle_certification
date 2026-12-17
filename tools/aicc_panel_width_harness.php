<?php
/**
 * Browser harness for left panel width measurement.
 *
 * php -S 127.0.0.1:8767
 * http://127.0.0.1:8767/tools/aicc_panel_width_harness.php?page=admin-home
 */

$pages = [
    'admin-home' => ['Admin 檢定儀表板', 'aicc-dash-page', true],
    'instruct-home' => ['講師檢定儀表板', 'aicc-dash-page aicc-plugin-page', true],
    'examinee-home' => ['學員檢定儀表板', 'aicc-dash-page aicc-plugin-page', true],
    'venues' => ['合格考場', 'aicc-dash-page aicc-plugin-page', false],
    'materials' => ['教材中心', 'aicc-dash-page aicc-plugin-page', false],
    'mycourses' => ['我的開課', 'aicc-dash-page aicc-plugin-page', false],
    'certs' => ['我的證書', 'aicc-dash-page aicc-plugin-page', false],
    'certdownload' => ['學員證書下載', 'aicc-dash-page aicc-plugin-page', false],
    'focus-admin' => ['Admin 專注模式', 'aicc-dash-page aicc-plugin-page', true],
];
$page = isset($_GET['page']) ? (string)$_GET['page'] : 'admin-home';
if (!isset($pages[$page])) {
    $page = 'admin-home';
}
$meta = $pages[$page];
$collapsed = !empty($_GET['collapsed']);
$before = !empty($_GET['before']);
$dashcss = $before
    ? '../artifacts/aicc-admin-stats-0295/styles_dashboard.before.css'
    : '../local_tm_certification/styles_dashboard.css';
$dscss = $before
    ? '../artifacts/aicc-admin-stats-0295/design_system.before.css'
    : '../local_tm_certification/styles/design_system.css';
$framecss = $before
    ? '../artifacts/aicc-admin-stats-0295/aicc_app_frame.before.css'
    : '../local_tm_certification/styles/aicc_app_frame.css';
$shellclass = 'aicc-shell aicc-scope' . ($meta[2] ? ' aicc-shell--home' : '') . ($collapsed ? ' is-collapsed' : '');
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo htmlspecialchars($meta[0], ENT_QUOTES, 'UTF-8'); ?> panel harness</title>
<link rel="stylesheet" href="<?php echo htmlspecialchars($dscss, ENT_QUOTES, 'UTF-8'); ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars($dashcss, ENT_QUOTES, 'UTF-8'); ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars($framecss, ENT_QUOTES, 'UTF-8'); ?>">
<style>
  html, body { margin: 0; }
  body.measure-admin { background: #f4f4f4; }
  body.measure-admin #page { padding: 0; }
  body.measure-admin .navbar-sim { height: 50px; background: #1d2125; color: #fff; padding: 12px 16px; font: 14px sans-serif; }
  body.measure-admin #region-main { max-width: 1200px; margin: 16px auto; padding: 16px; background: #fff; }
  #measure { position: fixed; right: 8px; bottom: 8px; z-index: 50; background: #102028; color: #fff; padding: 8px 10px; font: 12px/1.4 Consolas, monospace; }
</style>
</head>
<body class="<?php echo htmlspecialchars($meta[1] . ($page === 'admin-home' ? ' measure-admin' : ''), ENT_QUOTES, 'UTF-8'); ?>">
<?php if ($page === 'admin-home') { ?>
<div class="navbar-sim">Moodle navbar simulation</div>
<?php } ?>
<div id="page">
<div id="region-main">
<div class="<?php echo htmlspecialchars($shellclass, ENT_QUOTES, 'UTF-8'); ?>" id="aicc-shell">
  <aside class="aicc-shell__nav" id="aicc-nav">
    <div class="aicc-shell__brand"><div class="aicc-shell__mark">AICC</div></div>
    <nav class="aicc-shell__links"><a class="aicc-shell__link" href="#"><span class="aicc-shell__link-text"><?php echo htmlspecialchars($meta[0], ENT_QUOTES, 'UTF-8'); ?></span></a></nav>
  </aside>
  <div class="aicc-shell__main">
    <header class="aicc-shell__top"><h1 class="aicc-shell__title"><?php echo htmlspecialchars($meta[0], ENT_QUOTES, 'UTF-8'); ?></h1></header>
    <div class="aicc-shell__work aicc-page-work"><div class="aicc-panel"><p>Panel width harness.</p></div></div>
  </div>
</div>
</div>
</div>
<div id="measure">measuring…</div>
<script>
(function () {
  function report() {
    var nav = document.getElementById('aicc-nav');
    var main = document.querySelector('.aicc-shell__main');
    var cs = window.getComputedStyle(nav);
    var box = nav.getBoundingClientRect();
    var mainbox = main.getBoundingClientRect();
    var payload = {
      page: <?php echo json_encode($page); ?>,
      collapsed: <?php echo $collapsed ? 'true' : 'false'; ?>,
      viewport: window.innerWidth + 'x' + window.innerHeight,
      zoom: window.devicePixelRatio,
      computedWidth: cs.width,
      computedFlexBasis: cs.flexBasis,
      computedFlexShrink: cs.flexShrink,
      boxWidth: Math.round(box.width * 100) / 100,
      boxLeft: Math.round(box.left * 100) / 100,
      mainLeft: Math.round(mainbox.left * 100) / 100
    };
    document.getElementById('measure').textContent = JSON.stringify(payload);
    window.__AICC_PANEL_MEASURE__ = payload;
  }
  report();
  window.addEventListener('resize', report);
})();
</script>
</body>
</html>
