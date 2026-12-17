<?php
/**
 * Static checks for monthly chart expand/collapse (0.29.4-AICC).
 *
 * Run: php tools/aicc_stat_monthly_fold_static_check.php
 */

$root = dirname(__DIR__);
$plugin = $root . '/local_tm_certification';
$fail = 0;

function fold_static_assert($cond, $msg) {
    global $fail;
    if ($cond) {
        echo "PASS  {$msg}\n";
    } else {
        echo "FAIL  {$msg}\n";
        $fail++;
    }
}

$version = file_get_contents($plugin . '/version.php');
$dash = file_get_contents($plugin . '/classes/dashboard_helper.php');
$lib = file_get_contents($plugin . '/lib.php');
$js = file_get_contents($plugin . '/javascript/stat_monthly_fold.js');
$css = file_get_contents($plugin . '/styles_dashboard.css');
$zh = file_get_contents($plugin . '/lang/zh_tw/local_tm_certification.php');
$en = file_get_contents($plugin . '/lang/en/local_tm_certification.php');
$cn = file_get_contents($plugin . '/lang/zh_cn/local_tm_certification.php');
$mycourses = file_get_contents($plugin . '/my_courses.php');

fold_static_assert(strpos($version, '0.29.9-AICC') !== false, 'release is 0.29.9-AICC');
fold_static_assert(strpos($version, '2026121708') !== false, 'plugin version is 2026121708');
fold_static_assert(strpos($dash, 'function render_stat_monthly') !== false, 'shared monthly renderer exists');
fold_static_assert(strpos($dash, '$preview = 5') !== false, 'preview limit is 5');
fold_static_assert(strpos($dash, 'render_r02_monthly') !== false, 'My courses still uses the shared monthly renderer');
fold_static_assert(substr_count($dash, 'render_stat_monthly($stats[\'monthly\'])') === 2,
    'Admin and instructor dashboards share the same monthly renderer');
fold_static_assert(strpos($dash, 'monthly_fold_js_url') !== false, 'fold JS URL helper exists');
fold_static_assert(strpos($dash, '$PAGE->requires->js(self::monthly_fold_js_url())') !== false,
    'plugin shell pages load the fold script');
fold_static_assert(strpos($lib, 'monthly_fold_js_url()') !== false, 'home injection loads the fold script');
fold_static_assert(strpos($lib, 'AICC_STAT_MONTHLY.refresh') !== false, 'home DOM move refreshes fold state');
fold_static_assert(strpos($js, 'window.AICC_STAT_MONTHLY') !== false, 'fold script exposes a singleton');
fold_static_assert(strpos($js, 'MAX_STAGGER_MS = 220') !== false, 'stagger delay is capped');
fold_static_assert(strpos($js, 'applyMaxHeight') !== false, 'fold script animates measured max-height');
fold_static_assert(strpos($js, 'prefers-reduced-motion') !== false, 'fold script honours reduced motion');
fold_static_assert(strpos($js, 'keepToggleVisible') !== false && strpos($js, 'scrollIntoView') !== false,
    'collapse restores the chart and toggle into view');
fold_static_assert(strpos($css, 'max-height: 0') !== false && strpos($css, 'max-height 480ms') !== false,
    'CSS uses adaptive max-height collapse');
fold_static_assert(strpos($css, 'cubic-bezier(0.22, 1, 0.36, 1)') !== false, 'CSS uses the specified easing');
fold_static_assert(strpos($css, 'scale(0.96)') !== false, 'button active scale is present');
fold_static_assert(strpos($css, '.aicc-shell .aicc-stat-monthly__toggle') !== false
    && strpos($css, 'min-height: 40px') !== false,
    'mobile toggle keeps a 40px tap target against shell button rules');
fold_static_assert(strpos($zh, "\$string['dash_stat_monthly_more'] = '顯示更多'") !== false, 'zh_tw more label');
fold_static_assert(strpos($zh, "\$string['dash_stat_monthly_collapse'] = '收合'") !== false, 'zh_tw collapse label');
fold_static_assert(strpos($en, "\$string['dash_stat_monthly_more'] = 'Show more'") !== false, 'en more label');
fold_static_assert(strpos($cn, "\$string['dash_stat_monthly_more'] = '显示更多'") !== false, 'zh_cn more label');
fold_static_assert(strpos($mycourses, 'prepare_shell_page()') !== false, 'My courses still loads shell assets');

echo 'FAIL=' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
