<?php
/**
 * Local UI harness for 0.29.5 card, certificate, and focus-mode presentation.
 */
header('Content-Type: text/html; charset=utf-8');
$view = isset($_GET['view']) ? (string)$_GET['view'] : 'cards';
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>AICC檢定</title>
<link rel="stylesheet" href="../local_tm_certification/styles/design_system.css">
<link rel="stylesheet" href="../local_tm_certification/styles_dashboard.css">
<link rel="stylesheet" href="../local_tm_certification/styles/aicc_app_frame.css">
<style>
  body { margin: 0; background: #e4eaee; }
  .harness-note { padding: 10px 16px; font: 14px/1.4 sans-serif; background: #102028; color: #fff; }
  .harness-note a { color: #d7f0c2; margin-right: 12px; }
</style>
</head>
<body class="aicc-dash-page aicc-plugin-page">
<div class="harness-note">
  <a href="?view=cards">管理統計卡</a>
  <a href="?view=cert">學員證書下載</a>
  <a href="?view=focus-off">專注模式關閉</a>
  <a href="?view=focus-on">專注模式開啟</a>
</div>
<div class="aicc-shell aicc-scope">
  <aside class="aicc-shell__nav"><div class="aicc-shell__brand"><div class="aicc-shell__mark">AICC</div></div></aside>
  <div class="aicc-shell__main">
    <header class="aicc-shell__top">
      <div class="aicc-shell__top-text"><h1 class="aicc-shell__title"><?php echo $view === 'cert' ? '學員證書下載' : '檢定儀表板'; ?></h1></div>
      <div class="aicc-shell__top-meta">
        <span class="aicc-shell__role">Admin</span>
        <?php if ($view === 'focus-on') { ?>
          <a class="aicc-btn aicc-btn--ghost aicc-focus-restore" href="?view=focus-off">恢復 Moodle 管理模式</a>
        <?php } ?>
        <div class="aicc-user-menu<?php echo !empty($_GET['menu']) ? ' is-open' : ''; ?>">
          <button type="button" class="aicc-user-menu__btn" aria-expanded="true"><span class="aicc-user-menu__name">Admin</span></button>
          <ul class="aicc-user-menu__list" role="menu">
            <li><a class="aicc-user-menu__link" href="#">個人資料</a></li>
            <li><a class="aicc-user-menu__link" href="#"><?php echo $view === 'focus-on' ? 'AICC 專注模式：開啟' : 'AICC 專注模式：關閉'; ?></a></li>
            <li><a class="aicc-user-menu__link aicc-user-menu__link--logout" href="#">登出</a></li>
          </ul>
        </div>
      </div>
    </header>
    <div class="aicc-shell__work aicc-page-work">
      <?php if ($view === 'cert') { ?>
        <div class="aicc-alert">請先選擇證書等級，再搜尋學員。</div>
        <div class="aicc-panel"><h3 class="aicc-panel__title">搜尋並挑選</h3><p>搜尋、等級選擇與已選名單維持在此。</p></div>
        <div class="aicc-panel"><h3 class="aicc-panel__title">預計下載名單</h3><p>ZIP 下載維持在此。</p></div>
      <?php } else { ?>
        <h3 class="aicc-panel__title">管理統計</h3>
        <div class="aicc-stat-grid">
          <?php
          $cards = [
            ['累計學生人數', '12', ''],
            ['期間新增學生', '2', ''],
            ['累計講師人數', '5', ''],
            ['期間新增講師', '1', ''],
            ['即將到期', '1', '講師資格將於90天內到期'],
            ['已到期', '1', ''],
            ['活躍講師', '4', ''],
            ['非活躍講師', '1', ''],
            ['累計考場數', '6', ''],
            ['期間新增考場', '1', ''],
            ['活躍考場', '4', ''],
            ['非活躍考場', '2', ''],
            ['未結束場次', '3', ''],
            ['已結束場次', '7', ''],
          ];
          foreach ($cards as $card) {
              echo '<div class="aicc-panel aicc-stat-card"><div class="aicc-stat-card__label">' . htmlspecialchars($card[0], ENT_QUOTES, 'UTF-8') . '</div>';
              echo '<div class="aicc-stat-card__value">' . htmlspecialchars($card[1], ENT_QUOTES, 'UTF-8') . '</div>';
              if ($card[2] !== '') {
                  echo '<div class="aicc-stat-card__note">' . htmlspecialchars($card[2], ENT_QUOTES, 'UTF-8') . '</div>';
              }
              echo '</div>';
          }
          ?>
        </div>
        <div class="aicc-stat-charts aicc-admin-breakdown">
          <div class="aicc-panel aicc-stat-panel"><h3 class="aicc-panel__title">各級別場次數</h3></div>
          <div class="aicc-panel aicc-stat-panel"><h3 class="aicc-panel__title">各縣市考場數</h3><ul class="aicc-stat-levels"><li><span class="aicc-stat-levels__name">台北市</span><span class="aicc-stat-levels__value">3</span></li><li><span class="aicc-stat-levels__name">未填縣市</span><span class="aicc-stat-levels__value">1</span></li></ul></div>
        </div>
      <?php } ?>
    </div>
  </div>
</div>
</body>
</html>
