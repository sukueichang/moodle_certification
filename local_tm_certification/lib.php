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
    if (!isloggedin() || isguestuser()) {
        return '';
    }
    require_once(__DIR__ . '/classes/permissions_manager.php');
    if (!\local_tm_certification\permissions_manager::user_can_view_plugin()) {
        return '';
    }
    // Always load both sheets for plugin viewers. Do NOT gate styles_dashboard.css on
    // $PAGE->pagelayout here — head runs before layout is reliable on site home.
    $href = (new moodle_url('/local/tm_certification/styles.css'))->out(false);
    $dashhref = (new moodle_url('/local/tm_certification/styles_dashboard.css'))->out(false);
    return html_writer::empty_tag('link', [
            'rel' => 'stylesheet',
            'type' => 'text/css',
            'href' => $href,
        ])
        . html_writer::empty_tag('link', [
            'rel' => 'stylesheet',
            'type' => 'text/css',
            'href' => $dashhref,
        ]);
}

/**
 * Inject certification dashboard onto site home (and My home) — same approach as local_tm_course.
 *
 * @return string
 */
function local_tm_certification_before_standard_top_of_body_html(): string {
    global $PAGE;

    if (!isloggedin() || isguestuser()) {
        return '';
    }
    if (empty($PAGE)) {
        return '';
    }

    $layout = (string)($PAGE->pagelayout ?? '');
    $pagetype = (string)($PAGE->pagetype ?? '');
    $onfrontpage = ($layout === 'frontpage');
    $onmyhome = ($layout === 'mydashboard' || $pagetype === 'my-index');
    if (!$onfrontpage && !$onmyhome) {
        return '';
    }

    require_once(__DIR__ . '/classes/permissions_manager.php');
    require_once(__DIR__ . '/classes/dashboard_helper.php');

    if (!\local_tm_certification\permissions_manager::user_can_view_plugin()) {
        return '';
    }
    if (!\local_tm_certification\permissions_manager::is_dashboard_globally_enabled()) {
        if (!\local_tm_certification\permissions_manager::user_can_manage()) {
            return '';
        }
        // Managers still see a hint when globally disabled.
        $settingsurl = (new moodle_url('/admin/settings.php', ['section' => 'local_tm_certification_dashboard']))->out(false);
        return html_writer::div(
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
            return html_writer::div(
                get_string('error_dashboard_view_none', 'local_tm_certification')
                . ' '
                . html_writer::link($rolesurl, get_string('setting_roles_heading', 'local_tm_certification')),
                'tm-cert-home-dashboard-wrapper alert alert-info'
            );
        }
        return '';
    }

    $dashhref = (new moodle_url('/local/tm_certification/styles_dashboard.css'))->out(false);
    // Belt-and-suspenders: body-time <link> + critical inline CSS.
    // Head-time layout detection previously skipped the sheet on site home.
    $out = html_writer::empty_tag('link', [
        'rel' => 'stylesheet',
        'type' => 'text/css',
        'href' => $dashhref,
    ]);
    $out .= html_writer::tag('style', local_tm_certification_aicc_shell_critical_css());
    $out .= \local_tm_certification\dashboard_helper::render_home_panel($view);

    // Move industrial shell into region-main (Plan A, no core patch) + collapse toggle.
    $jsurl = (new moodle_url('/local/tm_certification/javascript/dashboard_shell.js'))->out(false);
    $out .= html_writer::script('', ['src' => $jsurl]);
    $out .= html_writer::script("
        (function() {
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

    return $out;
}

/**
 * Critical industrial-shell CSS inlined with the home injection.
 * Ensures visual shell even if styles_dashboard.css is delayed / cached stale.
 *
 * @return string
 */
function local_tm_certification_aicc_shell_critical_css(): string {
    return <<<'CSS'
.aicc-home-wrap,.aicc-shell{--aicc-blue:#005f7e;--aicc-green:#74b42a;--aicc-frame:#0b1c24;--aicc-work:#e6ebef;--aicc-work-card:#f4f6f8;--aicc-ink:#14242b;--aicc-muted:#5d717a;--aicc-line:#c9d5db;--aicc-font:"Noto Sans TC","Segoe UI",sans-serif;--aicc-font-en:Geist,"Noto Sans TC","Segoe UI",sans-serif}
.aicc-home-wrap{margin:0 0 1.25rem}
.aicc-shell{display:grid!important;grid-template-columns:232px minmax(0,1fr)!important;min-height:72vh;margin:0 0 1.5rem;border:1px solid #1a3340;border-radius:10px;overflow:hidden;background:var(--aicc-work);box-shadow:0 10px 28px rgba(8,24,32,.18);color:var(--aicc-ink);font-family:var(--aicc-font)}
.aicc-shell.is-collapsed{grid-template-columns:72px minmax(0,1fr)!important}
.aicc-shell__nav{background:linear-gradient(180deg,rgba(0,95,126,.18),transparent 42%),var(--aicc-frame);color:#d7e6ec;display:flex;flex-direction:column;min-height:100%;border-right:1px solid #1e3a46}
.aicc-shell__brand{padding:18px 16px 14px;border-bottom:1px solid rgba(255,255,255,.06)}
.aicc-shell__mark{font-family:var(--aicc-font-en);font-size:1.05rem;font-weight:700;letter-spacing:.08em;color:#fff}
.aicc-shell__mark-sub{margin-top:4px;font-size:.72rem;color:#8eacb8}
.aicc-shell__menu{display:flex;flex-direction:column;gap:2px;padding:12px 10px;flex:1 1 auto}
.aicc-shell__link{display:block!important;padding:10px 12px;border-radius:6px;color:#c5d7df!important;text-decoration:none!important;font-size:.88rem;font-weight:600;border-left:2px solid transparent}
.aicc-shell__link.is-active{background:rgba(0,95,126,.35);color:#fff!important;border-left-color:var(--aicc-green)}
.aicc-shell__nav-foot{padding:12px 10px 14px;border-top:1px solid rgba(255,255,255,.06)}
.aicc-shell__toggle{width:100%;min-height:36px;border:1px solid rgba(255,255,255,.12);border-radius:6px;background:rgba(255,255,255,.04);color:#b7cbd4;font-size:.78rem;font-weight:600;cursor:pointer}
.aicc-shell__main{display:flex;flex-direction:column;min-width:0;background:linear-gradient(180deg,#dfe6ea 0%,var(--aicc-work) 120px)}
.aicc-shell__top{display:flex;flex-wrap:wrap;gap:14px 24px;justify-content:space-between;align-items:flex-start;padding:18px 20px 16px;background:linear-gradient(90deg,rgba(0,95,126,.12),transparent 48%),linear-gradient(180deg,#10262f,#16323d);color:#e8f1f5;border-bottom:1px solid #1e3f4c}
.aicc-shell__eyebrow{font-family:var(--aicc-font-en);font-size:.7rem;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:#7fad48;margin-bottom:6px}
.aicc-shell__title{margin:0;font-size:1.35rem;font-weight:700;line-height:1.25;color:#fff!important}
.aicc-shell__hello{margin-top:6px;font-size:.92rem;color:#b7cbd4}
.aicc-shell__top-meta{display:flex;flex-direction:column;align-items:flex-end;gap:8px;text-align:right}
.aicc-shell__role{display:inline-flex;align-items:center;min-height:28px;padding:0 10px;border-radius:4px;background:rgba(116,180,42,.18);border:1px solid rgba(116,180,42,.45);color:#c6e59a;font-size:.78rem;font-weight:700}
.aicc-shell__user{font-size:.9rem;font-weight:600;color:#fff}
.aicc-shell__full-link{font-size:.78rem;font-weight:600;color:#9fc0cc!important;text-decoration:none!important}
.aicc-shell__work{padding:16px 18px 20px}
.aicc-shell .tm-cert-home-kpis{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:0 0 12px}
.aicc-shell .tm-cert-home-kpi{background:var(--aicc-work-card);border:1px solid var(--aicc-line);border-radius:8px;padding:10px;position:relative}
.aicc-shell .tm-cert-home-kpi::before{content:"";position:absolute;left:0;top:0;bottom:0;width:3px;background:linear-gradient(180deg,var(--aicc-blue),var(--aicc-green))}
.aicc-shell .tm-cert-home-kpi .n{font-size:1.45rem;font-weight:700;color:var(--aicc-blue);font-family:var(--aicc-font-en)}
.aicc-shell .tm-cert-home-section-label{margin:10px 0 6px;font-size:.72rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:var(--aicc-muted)}
.aicc-shell .tm-cert-home-list{border:1px solid var(--aicc-line);border-radius:8px;overflow:hidden;background:#fafbfc}
.aicc-shell .tm-cert-home-item{display:grid;grid-template-columns:1fr auto;gap:8px;align-items:center;padding:10px 12px;border-bottom:1px solid var(--aicc-line)}
.aicc-shell .tm-cert-home-empty{padding:14px 12px;text-align:center;font-size:.85rem;color:var(--aicc-muted);border:1px dashed #c5d4db;border-radius:8px;background:#f0f4f6}
.aicc-shell .tm-cert-home-actions{margin-top:12px;padding-top:12px;border-top:1px solid var(--aicc-line);display:flex;flex-wrap:wrap;gap:6px}
.aicc-shell .tm-cert-facts{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end}
.aicc-shell .tm-cert-pill{background:rgba(228,238,242,.12)!important;color:#d5e8ef!important;border:1px solid rgba(255,255,255,.12)}
@media (max-width:900px){.aicc-shell,.aicc-shell.is-collapsed{grid-template-columns:1fr!important}.aicc-shell__nav{border-right:0;border-bottom:1px solid #1e3a46}.aicc-shell__menu{flex-direction:row;flex-wrap:wrap}.aicc-shell__top-meta{align-items:flex-start;text-align:left}}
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

    $node = $nav->add(
        get_string('nav_main', 'local_tm_certification'),
        new moodle_url('/local/tm_certification/index.php'),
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

    $node = $settingsnav->add(
        get_string('nav_main', 'local_tm_certification'),
        new moodle_url('/local/tm_certification/index.php'),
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
