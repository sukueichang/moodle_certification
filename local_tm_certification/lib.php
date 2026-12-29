<?php
/**
 * Library callbacks for local_tm_certification.
 *
 * @package    local_tm_certification
 */

defined('MOODLE_INTERNAL') || die();

/**
 * @return array{release:string,version:int,label:string}
 */
function local_tm_certification_plugin_version_info(): array {
    $plugin = new stdClass();
    include(__DIR__ . '/version.php');
    $release = isset($plugin->release) ? (string)$plugin->release : '';
    $version = isset($plugin->version) ? (int)$plugin->version : 0;
    $label = $release !== '' ? $release : (string)$version;
    if ($release !== '' && $version > 0) {
        $label = $release . ' (' . $version . ')';
    }
    return [
        'release' => $release,
        'version' => $version,
        'label' => $label,
    ];
}

/**
 * Inject stylesheet when user may view the plugin.
 *
 * @return string
 */
function local_tm_certification_before_standard_html_head(): string {
    require_once(__DIR__ . '/classes/appearance_manager.php');
    $favicon = \local_tm_certification\appearance_manager::favicon_link_tags();
    if (!isloggedin() || isguestuser()) {
        return $favicon;
    }
    require_once(__DIR__ . '/classes/permissions_manager.php');
    if (!\local_tm_certification\permissions_manager::user_can_view_plugin()) {
        return $favicon;
    }
    // Design System + legacy + dashboard shell. Scoped rules; no Moodle/Theme pollution.
    // Cache-bust query (?v=&m=) — home Dashboard does not use Moodle theme CSS revision.
    require_once(__DIR__ . '/classes/dashboard_helper.php');
    $sheets = [
        '/local/tm_certification/styles/fonts.css',
        '/local/tm_certification/styles/design_system.css',
        '/local/tm_certification/styles.css',
        '/local/tm_certification/styles_dashboard.css',
    ];
    $out = '';
    foreach ($sheets as $path) {
        $href = \local_tm_certification\dashboard_helper::asset_url($path)->out(false);
        $out .= html_writer::empty_tag('link', [
            'rel' => 'stylesheet',
            'type' => 'text/css',
            'href' => $href,
        ]);
    }
    $out .= html_writer::tag(
        'style',
        \local_tm_certification\appearance_manager::css_variables_block(),
        ['id' => 'aicc-appearance-vars']
    );
    require_once(__DIR__ . '/classes/app_frame.php');
    $out .= \local_tm_certification\app_frame::head_markup();
    return $favicon . $out;
}

/**
 * Learner/instructor course-home redirect and full-frame body class.
 * Admin views stay on native chrome unless that Admin enabled AICC focus mode.
 * Focus mode does not redirect Admin or change roles. Native /admin/ pages stay reachable.
 */
function local_tm_certification_before_http_headers() {
    require_once(__DIR__ . '/classes/app_frame.php');
    \local_tm_certification\app_frame::before_headers();
    // Boost prints <title> before standard_head_html and before body injection.
    // Rewrite the home tab title here, while $PAGE->title can still change the header.
    if (!isloggedin() || isguestuser() || empty($GLOBALS['PAGE'])) {
        return;
    }
    require_once(__DIR__ . '/classes/permissions_manager.php');
    require_once(__DIR__ . '/classes/dashboard_helper.php');
    require_once(__DIR__ . '/classes/request_path.php');
    if (!\local_tm_certification\permissions_manager::user_can_view_plugin()) {
        return;
    }
    $page = $GLOBALS['PAGE'];
    $layout = (string)($page->pagelayout ?? '');
    $pagetype = (string)($page->pagetype ?? '');
    $path = \local_tm_certification\request_path::current();
    $onaicc = (strpos($path, '/local/tm_certification/') !== false);
    $onhome = ($layout === 'frontpage' || $pagetype === 'site-index'
        || $layout === 'mydashboard' || $pagetype === 'my-index');
    if ($onaicc || $onhome) {
        \local_tm_certification\dashboard_helper::apply_aicc_document_title();
    }
}

/**
 * Moodle 3.8+ callback, runs on every request right after setup. Must stay cheap (no DB)
 * except the native forgot-password request path, which may look up the posted account.
 *
 * Instructor bridge: admin/tool/uploaduser (web index.php and cli/uploaduser.php) can rename
 * integrated accounts with a raw set_field that fires no event; reconcile at the end of that
 * same request instead of waiting for the next cron run.
 */
function local_tm_certification_after_config() {
    global $SCRIPT;
    $path = str_replace('\\', '/', (string)$SCRIPT);
    if ($path === '' && isset($_SERVER['SCRIPT_FILENAME'])) {
        $path = str_replace('\\', '/', (string)$_SERVER['SCRIPT_FILENAME']);
    }
    try {
        \local_tm_certification\bridge\hooks::maybe_redirect_core_forgot_request();
    } catch (\Throwable $e) {
        debugging('local_tm_certification forgot-password redirect: ' . get_class($e), DEBUG_DEVELOPER);
    }
    if (strpos($path, 'admin/tool/uploaduser/') === false) {
        return;
    }
    \core_shutdown_manager::register_function(['\local_tm_certification\bridge\integrity', 'scan_at_shutdown']);
}

/**
 * Moodle 3.7+ callback. Intercept native resource/folder/url after require_login,
 * including pluginfile.php and tokenpluginfile.php. Does not change enrolments.
 *
 * @param mixed $courseorid
 * @param mixed $autologinguest
 * @param mixed $cm
 * @param mixed $setwantsurltome
 * @param mixed $preventredirect
 */
function local_tm_certification_after_require_login($courseorid = null, $autologinguest = false, $cm = null, $setwantsurltome = true, $preventredirect = false) {
    // Instructor bridge: periodic entitlement revalidation of signed-in integrated instructors.
    // Never throws; a TM outage never logs anybody out.
    try {
        \local_tm_certification\bridge\hooks::after_require_login();
    } catch (\Throwable $e) {
        debugging('local_tm_certification bridge after_require_login: ' . get_class($e), DEBUG_DEVELOPER);
    }
    require_once(__DIR__ . '/classes/material_guard.php');
    \local_tm_certification\material_guard::after_login($courseorid, $cm, $preventredirect);
}

/**
 * Inject certification dashboard onto site home (and My home) — same approach as local_tm_course.
 *
 * @return string
 */
function local_tm_certification_before_standard_top_of_body_html(): string {
    global $PAGE;

    require_once(__DIR__ . '/classes/app_frame.php');
    $activitybar = \local_tm_certification\app_frame::native_activity_bar();

    if (!isloggedin() || isguestuser()) {
        return $activitybar;
    }
    if (empty($PAGE)) {
        return $activitybar;
    }

    $layout = (string)($PAGE->pagelayout ?? '');
    $pagetype = (string)($PAGE->pagetype ?? '');
    $onfrontpage = ($layout === 'frontpage');
    $onmyhome = ($layout === 'mydashboard' || $pagetype === 'my-index');
    if (!$onfrontpage && !$onmyhome) {
        return $activitybar;
    }

    require_once(__DIR__ . '/classes/permissions_manager.php');
    require_once(__DIR__ . '/classes/dashboard_helper.php');

    if (!\local_tm_certification\permissions_manager::user_can_view_plugin()) {
        return $activitybar;
    }
    if (!\local_tm_certification\permissions_manager::is_dashboard_globally_enabled()) {
        if (!\local_tm_certification\permissions_manager::user_can_manage()) {
            return $activitybar;
        }
        // Managers still see a hint when globally disabled.
        $settingsurl = (new moodle_url('/admin/settings.php', ['section' => 'local_tm_certification_dashboard']))->out(false);
        return $activitybar . html_writer::div(
            get_string('dashboard_hidden_admin_hint', 'local_tm_certification')
            . ' '
            . html_writer::link($settingsurl, get_string('setting_dashboard_heading', 'local_tm_certification')),
            'tm-cert-home-dashboard-wrapper alert alert-warning'
        );
    }

    $view = \local_tm_certification\permissions_manager::resolve_dashboard_view();
    if ($view === 'none') {
        if (is_siteadmin() || \local_tm_certification\permissions_manager::user_can_manage()) {
            $rolesurl = (new moodle_url('/admin/settings.php', ['section' => 'local_tm_certification_roles']))->out(false);
            return $activitybar . html_writer::div(
                get_string('error_dashboard_view_none', 'local_tm_certification')
                . ' '
                . html_writer::link($rolesurl, get_string('setting_roles_heading', 'local_tm_certification')),
                'tm-cert-home-dashboard-wrapper alert alert-info'
            );
        }
        return $activitybar;
    }

    // Belt-and-suspenders: versioned body-time <link> + critical inline CSS.
    // Head-time layout detection previously skipped the sheet on site home;
    // unversioned href also left browsers on a pre-F02 styles_dashboard.css.
    $dashhref = \local_tm_certification\dashboard_helper::asset_url(
        '/local/tm_certification/styles_dashboard.css'
    )->out(false);
    $out = html_writer::empty_tag('link', [
        'rel' => 'stylesheet',
        'type' => 'text/css',
        'href' => $dashhref,
    ]);
    $out .= html_writer::tag('style', local_tm_certification_aicc_shell_critical_css());
    $out .= \local_tm_certification\dashboard_helper::render_home_panel($view);

    // Move industrial shell into region-main (Plan A, no core patch).
    // Toggle bootstrap is already inlined inside render_home_panel(); external JS
    // is cache-busted. Refresh after DOM move so localStorage state applies.
    $jsurl = \local_tm_certification\dashboard_helper::shell_js_url()->out(false);
    $foldjsurl = \local_tm_certification\dashboard_helper::monthly_fold_js_url()->out(false);
    // Moodle 3.10 html_writer::script($code, $url): second argument is the script URL,
    // not an attributes array. Passing ['src' => $url] makes html_writer::attribute()
    // call s() on that array → weblib htmlspecialchars() warning (BUG-001).
    $out .= html_writer::script('', $jsurl);
    $out .= html_writer::script('', $foldjsurl);
    $out .= html_writer::script("
        (function() {
            function refreshShell() {
                if (window.AICC_DASH_SHELL && typeof window.AICC_DASH_SHELL.refresh === 'function') {
                    window.AICC_DASH_SHELL.refresh();
                }
                if (window.AICC_STAT_MONTHLY && typeof window.AICC_STAT_MONTHLY.refresh === 'function') {
                    window.AICC_STAT_MONTHLY.refresh();
                }
            }
            function isLearnerHome() {
                var b = document.body.classList;
                return b.contains('aicc-plugin-page') && (
                    b.contains('pagelayout-frontpage')
                    || b.contains('page-site-index')
                    || b.contains('pagelayout-mydashboard')
                    || b.contains('path-my')
                );
            }
            function hideNativeFrontpage(main) {
                if (!isLearnerHome() || !main) { return; }
                var kids = main.children;
                for (var i = 0; i < kids.length; i++) {
                    var el = kids[i];
                    if (el.classList && (el.classList.contains('tm-cert-home-dashboard-wrapper')
                            || el.classList.contains('aicc-home-wrap'))) {
                        continue;
                    }
                    el.setAttribute('hidden', 'hidden');
                    el.classList.add('aicc-native-frontpage-hidden');
                }
            }
            function placeCertDashboard() {
                var block = document.querySelector('.tm-cert-home-dashboard-wrapper');
                if (!block) { return false; }
                document.body.classList.add('aicc-dash-page');
                var main = document.getElementById('region-main')
                    || document.querySelector('main #region-main')
                    || document.querySelector('#region-main-box');
                if (!main) { return false; }
                if (block.parentNode !== main) {
                    main.insertBefore(block, main.firstChild);
                }
                hideNativeFrontpage(main);
                refreshShell();
                return true;
            }
            var retries = 0;
            function run() {
                if (placeCertDashboard()) { return; }
                retries += 1;
                if (retries < 20) { setTimeout(run, 120); }
            }
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', run);
            } else {
                run();
            }
        })();
    ");

    return $activitybar . $out;
}

/**
 * Critical industrial-shell CSS inlined with the home injection.
 * Ensures visual shell even if styles_dashboard.css is delayed / cached stale.
 *
 * @return string
 */
function local_tm_certification_aicc_shell_critical_css(): string {
    return <<<'CSS'
.aicc-home-wrap,.aicc-shell{--aicc-blue:#005f7e;--aicc-blue-mid:#0a7a9c;--aicc-green:#74b42a;--aicc-frame:#0b1c24;--aicc-work:#e4eaee;--aicc-work-card:#f5f8fa;--aicc-ink:#102028;--aicc-muted:#4f646e;--aicc-line:#c2d0d7;--aicc-font:"Noto Sans TC","Segoe UI",sans-serif;--aicc-font-en:Geist,"Noto Sans TC","Segoe UI",sans-serif;--aicc-nav-w-collapsed:76px;--aicc-motion:280ms;--aicc-ease:cubic-bezier(.22,1,.36,1)}
.aicc-home-wrap{margin:0 0 1.25rem}
.aicc-shell{display:flex!important;align-items:stretch;min-height:74vh;margin:0 0 1.5rem;border:1px solid #1a3340;border-radius:12px;overflow:hidden;background:var(--aicc-work);box-shadow:0 12px 32px rgba(8,24,32,.2);color:var(--aicc-ink);font-family:var(--aicc-font)}
.aicc-shell__nav{width:var(--aicc-nav-w);flex:0 0 var(--aicc-nav-w);transition:width var(--aicc-motion,280ms) var(--aicc-ease),flex-basis var(--aicc-motion,280ms) var(--aicc-ease);background:radial-gradient(120% 60% at 0% 0%,rgba(0,95,126,.35),transparent 55%),var(--aicc-frame);color:#d7e6ec;display:flex;flex-direction:column;border-right:1px solid #1e3a46;overflow:hidden}
.aicc-shell.is-collapsed .aicc-shell__nav{width:var(--aicc-nav-w-collapsed);flex-basis:var(--aicc-nav-w-collapsed)}
.aicc-shell__brand{padding:20px 16px 16px;border-bottom:1px solid rgba(255,255,255,.07)}
.aicc-shell__mark{font-family:var(--aicc-font-en);font-size:1.2rem;font-weight:800;letter-spacing:.1em;color:#fff}
.aicc-shell__mark-sub{margin-top:6px;font-size:.78rem;color:#8eb8c6}
.aicc-shell__menu{display:flex;flex-direction:column;gap:14px;padding:14px 10px;flex:1 1 auto}
.aicc-shell__group-label{padding:0 10px 6px;font-size:.68rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:#6f93a2}
.aicc-shell__link{display:flex!important;align-items:center;gap:10px;padding:10px 12px;border-radius:8px;color:#c5d7df!important;text-decoration:none!important;font-size:.92rem;font-weight:600;border-left:2px solid transparent}
.aicc-shell__link.is-active{background:linear-gradient(90deg,rgba(0,95,126,.5),rgba(116,180,42,.12));color:#fff!important;border-left-color:var(--aicc-green)}
.aicc-shell__ico{display:inline-flex;width:22px;height:22px;flex:0 0 22px;align-items:center;justify-content:center;color:#8eb8c6}
.aicc-shell__toggle{width:100%;min-height:38px;border:1px solid rgba(255,255,255,.14);border-radius:8px;background:rgba(0,95,126,.22);color:#cfe3ea;font-size:.8rem;font-weight:700;cursor:pointer}
.aicc-shell__main{display:flex;flex-direction:column;min-width:0;flex:1 1 auto;background:linear-gradient(180deg,#d8e2e7 0%,var(--aicc-work) 140px)}
.aicc-shell__top{display:flex;flex-wrap:wrap;gap:16px 28px;justify-content:space-between;padding:22px 24px 18px;background:linear-gradient(90deg,rgba(0,95,126,.22),transparent 52%),linear-gradient(180deg,#0e2430,#15323f);color:#e8f1f5;border-bottom:1px solid #1e3f4c}
.aicc-shell__eyebrow{font-size:.78rem;font-weight:800;letter-spacing:.16em;text-transform:uppercase;color:#8bc34a;margin-bottom:8px}
.aicc-shell__title{margin:0;font-size:1.55rem;font-weight:800;color:#fff!important}
.aicc-shell__hello{margin-top:8px;font-size:1.02rem;color:#c3d7df}
.aicc-shell__role{display:inline-flex;align-items:center;min-height:30px;padding:0 12px;border-radius:6px;background:rgba(116,180,42,.2);border:1px solid rgba(116,180,42,.5);color:#d4f0a4;font-size:.84rem;font-weight:800}
.aicc-shell__user{font-size:1.02rem;font-weight:700;color:#fff}
.aicc-shell__work{padding:20px 22px 24px}
.aicc-btn{display:inline-flex!important;align-items:center;justify-content:center;min-height:40px;padding:0 16px!important;border-radius:8px!important;font-size:.9rem!important;font-weight:700!important;text-decoration:none!important;border:1px solid transparent!important}
.aicc-btn--primary{background:linear-gradient(180deg,var(--aicc-blue-mid),var(--aicc-blue))!important;border-color:#003d52!important;color:#fff!important}
.aicc-btn--ghost{background:#fff!important;border-color:#b7c9d1!important;color:var(--aicc-blue)!important}
.aicc-btn--accent{background:linear-gradient(180deg,#86c63a,var(--aicc-green))!important;color:#fff!important}
.aicc-btn--sm{min-height:34px;padding:0 12px!important;font-size:.82rem!important}
.aicc-shell .aicc-kpis,.aicc-shell .tm-cert-home-kpis{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:0 0 18px}
.aicc-shell .aicc-kpi,.aicc-shell .tm-cert-home-kpi{background:var(--aicc-work-card);border:1px solid var(--aicc-line);border-radius:10px;padding:16px;position:relative}
.aicc-shell .aicc-kpi::before,.aicc-shell .tm-cert-home-kpi::before{content:"";position:absolute;left:0;top:0;bottom:0;width:4px;background:linear-gradient(180deg,var(--aicc-blue),var(--aicc-green))}
.aicc-shell .aicc-kpi .n,.aicc-shell .tm-cert-home-kpi .n{font-family:var(--aicc-font-en);font-size:2.15rem;font-weight:800;color:var(--aicc-blue);line-height:1.05}
.aicc-shell .aicc-session-card,.aicc-shell .tm-cert-home-item{display:grid;grid-template-columns:1fr auto;gap:12px;align-items:center;padding:14px 16px;border:1px solid var(--aicc-line);border-radius:10px;background:#fff}
.aicc-empty{display:flex;flex-direction:column;align-items:center;gap:10px;padding:28px 16px;text-align:center;border:1px dashed #b7c9d1;border-radius:10px;background:#eef3f5;color:var(--aicc-muted)}
.aicc-shell .aicc-dash-stack{display:flex;flex-direction:column;gap:16px}
.aicc-shell .aicc-dash-stack>.aicc-actions,.aicc-shell .aicc-dash-stack>.aicc-date-filter,.aicc-shell .aicc-dash-stack>.aicc-stat-grid,.aicc-shell .aicc-dash-stack>.aicc-stat-detail,.aicc-shell .aicc-dash-stack>.aicc-stat-charts,.aicc-shell .aicc-dash-stack>.aicc-panel,.aicc-shell .aicc-dash-stack>.tm-cert-panel,.aicc-shell .aicc-dash-stack>.aicc-empty{margin-top:0!important;margin-bottom:0!important}
.aicc-shell .aicc-date-filter{display:block;padding:1rem 1.15rem 1.1rem;border:1px solid rgba(16,32,40,.12);border-radius:12px;background:rgba(255,255,255,.92);box-shadow:0 1px 0 rgba(16,32,40,.04)}
.aicc-shell .aicc-panel--examinee-sessions>.aicc-panel__head,.aicc-shell .aicc-panel--examinee-sessions>.tm-cert-ph{margin-bottom:10px}
.aicc-shell .aicc-panel--examinee-sessions>.aicc-date-filter{margin:0 0 12px;padding:.85rem 1rem .9rem}
.aicc-shell .aicc-date-filter__heading{margin:0 0 .75rem;font-size:.9rem;font-weight:800;color:#102028}
.aicc-shell .aicc-date-filter__presets{display:flex!important;flex-wrap:wrap;gap:.5rem .55rem}
.aicc-shell a.aicc-date-filter__chip,.aicc-shell .aicc-date-filter__chip{display:inline-flex!important;align-items:center;justify-content:center;min-height:2.25rem;padding:.35rem .85rem!important;border:1px solid rgba(16,32,40,.16)!important;border-radius:999px!important;background:#fff!important;color:#102028!important;font-size:.86rem!important;font-weight:700!important;line-height:1.2;text-decoration:none!important;box-shadow:none!important}
.aicc-shell a.aicc-date-filter__chip:hover,.aicc-shell a.aicc-date-filter__chip:focus{border-color:#005f7e!important;color:#005f7e!important;text-decoration:none!important}
.aicc-shell a.aicc-date-filter__chip.is-active,.aicc-shell .aicc-date-filter__chip.is-active{border-color:#005f7e!important;background:#005f7e!important;color:#fff!important}
.aicc-shell .aicc-date-filter__form{margin-top:.9rem}
.aicc-shell .aicc-date-filter__fields{display:flex;flex-wrap:wrap;align-items:flex-end;gap:.75rem 1rem}
.aicc-shell .aicc-date-filter__field{display:flex;flex-direction:column;gap:.35rem;min-width:9.5rem}
.aicc-shell .aicc-date-filter__label{font-size:.8rem;font-weight:700;color:#5a717c}
.aicc-shell .aicc-date-filter__input,.aicc-shell .aicc-date-filter__select{min-height:2.35rem;padding:.4rem .65rem;border:1px solid rgba(16,32,40,.18);border-radius:10px;background:#fff;color:#102028;font:inherit;font-size:.92rem}
.aicc-shell .aicc-stat-card__note{margin-top:.4rem;font-size:.72rem;font-weight:500;line-height:1.4;color:#5a717c}
@media (max-width:900px){.aicc-shell__menu-btn{display:inline-flex!important}.aicc-shell__nav{position:fixed!important;z-index:40;left:0;top:0;width:min(280px,88vw)!important;max-width:min(280px,88vw)!important;height:100vh!important;transform:translateX(-105%);overflow-x:hidden!important}.aicc-shell.is-nav-open .aicc-shell__nav{transform:none}.aicc-shell__menu{flex-direction:column!important;flex-wrap:nowrap!important;gap:4px}.aicc-shell .aicc-kpis,.aicc-shell .tm-cert-home-kpis{grid-template-columns:1fr}}
#region-main .aicc-shell .aicc-stat-grid,.aicc-shell .aicc-stat-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin:0 0 16px}
#region-main .aicc-shell .aicc-stat-grid>.aicc-stat-card.aicc-panel,.aicc-shell .aicc-stat-grid>.aicc-stat-card.aicc-panel{display:flex;flex-direction:column;align-items:flex-start;justify-content:flex-start;gap:8px;min-height:124px;margin:0;padding:20px 20px 18px 24px;position:relative;overflow:hidden;background:#fff;border:1px solid #c2d0d7;border-radius:10px;box-shadow:0 1px 0 rgba(20,36,43,.04)}
#region-main .aicc-shell .aicc-stat-card::before,.aicc-shell .aicc-stat-card::before{content:"";position:absolute;left:0;top:0;bottom:0;width:4px;background:linear-gradient(180deg,#005f7e,#74b42a)}
#region-main .aicc-shell .aicc-stat-card__icon,.aicc-shell .aicc-stat-card__icon{display:flex;align-items:center;justify-content:center;width:32px;height:32px;border-radius:8px;background:rgba(0,95,126,.1);color:#005f7e}
#region-main .aicc-shell .aicc-stat-card__icon .aicc-shell__svg,.aicc-shell .aicc-stat-card__icon .aicc-shell__svg{width:18px;height:18px}
#region-main .aicc-shell .aicc-stat-card__label,.aicc-shell .aicc-stat-card__label{margin:0;color:#4f646e;font-size:.84rem;font-weight:700;line-height:1.35}
#region-main .aicc-shell .aicc-stat-card__value,.aicc-shell .aicc-stat-card__value{margin:4px 0 0;color:#005f7e;font-size:2rem;font-weight:800;line-height:1.05}
#region-main .aicc-shell a.aicc-stat-card--clickable,.aicc-shell a.aicc-stat-card--clickable{display:block;text-decoration:none!important;color:inherit!important;cursor:pointer}
#region-main .aicc-shell .aicc-stat-charts,.aicc-shell .aicc-stat-charts{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);gap:16px}
#region-main .aicc-shell .aicc-stat-charts>.aicc-stat-panel.aicc-panel,.aicc-shell .aicc-stat-charts>.aicc-stat-panel.aicc-panel{margin:0;padding:18px 20px 16px;overflow:hidden}
#region-main .aicc-shell .aicc-stat-panel>.aicc-panel__title,.aicc-shell .aicc-stat-panel>.aicc-panel__title{margin:0 0 14px;font-size:1rem;font-weight:800;line-height:1.35;color:#102028}
@media (max-width:1100px){#region-main .aicc-shell .aicc-stat-grid,.aicc-shell .aicc-stat-grid{grid-template-columns:1fr 1fr}}
@media (max-width:900px){#region-main .aicc-shell .aicc-stat-charts,.aicc-shell .aicc-stat-charts{grid-template-columns:1fr}}
@media (max-width:640px){#region-main .aicc-shell .aicc-stat-grid,.aicc-shell .aicc-stat-grid{grid-template-columns:1fr}#region-main .aicc-shell .aicc-stat-grid>.aicc-stat-card.aicc-panel,.aicc-shell .aicc-stat-grid>.aicc-stat-card.aicc-panel{min-height:108px;padding:18px 16px 16px 20px}}
CSS;
}

/**
 * Shared child links for flat nav / settings nav (ops + admin setting shortcuts).
 *
 * @param navigation_node $node Parent node
 * @param string $keyprefix Unique key prefix (avoid collisions when both trees render)
 * @param int $nodetype navigation_node::TYPE_CUSTOM or TYPE_SETTING
 */
function local_tm_certification_add_nav_children(navigation_node $node, string $keyprefix, int $nodetype): void {
    require_once(__DIR__ . '/classes/admin_menu.php');

    foreach (\local_tm_certification\admin_menu::items() as $item) {
        if (!\local_tm_certification\admin_menu::user_can_see($item)) {
            continue;
        }
        $node->add(
            get_string($item['labelkey'], 'local_tm_certification'),
            $item['url'],
            $nodetype,
            null,
            $keyprefix . '_' . $item['key']
        );
    }
}

/**
 * Left flat navigation (Boost drawer): 檢定管理 + children.
 */
function local_tm_certification_extend_navigation(global_navigation $nav): void {
    if (!isloggedin() || isguestuser()) {
        return;
    }

    require_once(__DIR__ . '/classes/permissions_manager.php');
    if (!\local_tm_certification\permissions_manager::user_can_view_plugin()) {
        return;
    }

    require_once(__DIR__ . '/classes/dashboard_helper.php');
    $node = $nav->add(
        get_string('nav_main', 'local_tm_certification'),
        \local_tm_certification\dashboard_helper::dashboard_landing_url(),
        navigation_node::TYPE_CUSTOM,
        null,
        'tm_certification',
        new pix_icon('i/completion-manual-y', '')
    );
    $node->showinflatnavigation = true;
    $node->force_open();

    local_tm_certification_add_nav_children($node, 'tm_certification', navigation_node::TYPE_CUSTOM);
}

/**
 * Classic / Administration block on site home (and frontpage settings).
 */
function local_tm_certification_extend_settings_navigation(settings_navigation $settingsnav, context $context): void {
    global $PAGE;

    if (!isloggedin() || isguestuser()) {
        return;
    }

    require_once(__DIR__ . '/classes/permissions_manager.php');
    if (!\local_tm_certification\permissions_manager::user_can_manage() && !is_siteadmin()) {
        return;
    }

    $onfrontpage = ($context->contextlevel === CONTEXT_COURSE && (int)$context->instanceid === (int)SITEID);
    $onfpsettings = false;
    if (!empty($PAGE) && !empty($PAGE->pagetype)) {
        $onfpsettings = ($PAGE->pagetype === 'admin-setting-frontpagesettings');
        if (!$onfpsettings && strpos($PAGE->pagetype, 'admin-setting') === 0) {
            $onfpsettings = (optional_param('section', '', PARAM_ALPHANUMEXT) === 'frontpagesettings');
        }
    }
    if (!$onfrontpage && !$onfpsettings) {
        return;
    }

    require_once(__DIR__ . '/classes/dashboard_helper.php');
    $node = $settingsnav->add(
        get_string('nav_main', 'local_tm_certification'),
        \local_tm_certification\dashboard_helper::dashboard_landing_url(),
        navigation_node::TYPE_SETTING,
        null,
        'tm_certification_fp_manage',
        new pix_icon('i/settings', '')
    );
    $node->force_open();

    local_tm_certification_add_nav_children($node, 'tm_cert_fp', navigation_node::TYPE_SETTING);
}

/**
 * Inject 考生編號 into user/editadvanced.php (next to 機構), admin-only.
 *
 * @return string
 */
function local_tm_certification_before_footer(): string {
    require_once(__DIR__ . '/classes/user_edit_candidate_field.php');
    return \local_tm_certification\user_edit_candidate_field::render_inject_markup();
}

/**
 * Serve certificate thumbnail files (owner or manager only).
 *
 * @param stdClass $course
 * @param stdClass|null $cm
 * @param context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool
 */
function local_tm_certification_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    require_once(__DIR__ . '/classes/certificate_thumbnail_service.php');
    require_once(__DIR__ . '/classes/appearance_manager.php');
    require_once(__DIR__ . '/classes/instructor_video_manager.php');
    require_once(__DIR__ . '/classes/instructor_certificate_engine.php');

    if ($context->contextlevel !== CONTEXT_SYSTEM) {
        return false;
    }

    // Login brand assets must be readable by guests (custom login page).
    $publicareas = [
        \local_tm_certification\appearance_manager::FILEAREA_LOGIN_LOGO,
        \local_tm_certification\appearance_manager::FILEAREA_LOGIN_LOGO_TM,
        \local_tm_certification\appearance_manager::FILEAREA_LOGIN_BG,
        \local_tm_certification\appearance_manager::FILEAREA_FAVICON,
    ];
    if (in_array($filearea, $publicareas, true)) {
        if (empty($args) || count($args) < 2) {
            return false;
        }
        $itemid = (int)array_shift($args);
        $filename = array_pop($args);
        $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
        if ($itemid !== \local_tm_certification\appearance_manager::LOGIN_FILE_ITEMID) {
            send_file_not_found();
        }
        $fs = get_file_storage();
        $file = $fs->get_file($context->id, 'local_tm_certification', $filearea, $itemid, $filepath, $filename);
        if (!$file || $file->is_directory()) {
            send_file_not_found();
        }
        // Favicon replacements must be revalidated quickly. Other brand art can cache briefly.
        $lifetime = ($filearea === \local_tm_certification\appearance_manager::FILEAREA_FAVICON) ? 60 : 60 * 60;
        send_stored_file($file, $lifetime, 0, $forcedownload, $options);
        return true;
    }

    require_login();

    if ($filearea === \local_tm_certification\instructor_certificate_engine::FILEAREA_BG) {
        require_once(__DIR__ . '/classes/permissions_manager.php');
        if (!\local_tm_certification\permissions_manager::user_can_manage()) {
            send_file_not_found();
        }
        if (empty($args) || count($args) < 2) {
            return false;
        }
        $itemid = (int)array_shift($args);
        $filename = array_pop($args);
        $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
        $fs = get_file_storage();
        $file = $fs->get_file($context->id, 'local_tm_certification', $filearea, $itemid, $filepath, $filename);
        if (!$file || $file->is_directory()) {
            send_file_not_found();
        }
        send_stored_file($file, 0, 0, $forcedownload, $options);
        return true;
    }

    if ($filearea === \local_tm_certification\instructor_video_manager::FILEAREA) {
        require_once(__DIR__ . '/classes/instructor_video_manager.php');
        if (empty($args) || count($args) < 2) {
            return false;
        }
        $itemid = (int)array_shift($args);
        $filename = array_pop($args);
        $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
        if (!\local_tm_certification\instructor_video_manager::user_can_view($itemid, (int)$USER->id)) {
            send_file_not_found();
        }
        $fs = get_file_storage();
        $file = $fs->get_file($context->id, 'local_tm_certification', $filearea, $itemid, $filepath, $filename);
        if (!$file || $file->is_directory()) {
            send_file_not_found();
        }
        send_stored_file($file, 0, 0, $forcedownload, $options);
        return true;
    }

    if ($filearea !== \local_tm_certification\certificate_thumbnail_service::FILEAREA) {
        return false;
    }
    if (empty($args) || count($args) < 2) {
        return false;
    }

    $itemid = (int)array_shift($args);
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';

    if (!\local_tm_certification\certificate_thumbnail_service::user_can_view_issue($itemid)) {
        send_file_not_found();
    }

    $fs = get_file_storage();
    $file = $fs->get_file($context->id, 'local_tm_certification', $filearea, $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        send_file_not_found();
    }

    // Private file — force login session; do not allow public URL guessing.
    send_stored_file($file, 0, 0, $forcedownload, $options);
    return true;
}

/**
 * Capture pre-deletion inspection snapshot before Moodle core delete_user()
 * removes grade_grades, user_enrolments, role_assignments, and user_info_data.
 *
 * @param stdClass $user
 * @return void
 */
function local_tm_certification_pre_user_delete($user) {
    if (!($user instanceof \stdClass)) {
        return;
    }
    require_once(__DIR__ . '/classes/user_delete_lifecycle.php');
    \local_tm_certification\user_delete_lifecycle::handle_pre_user_delete($user);
}
