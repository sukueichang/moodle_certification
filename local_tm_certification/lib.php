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
    global $PAGE;

    if (!isloggedin() || isguestuser()) {
        return '';
    }
    require_once(__DIR__ . '/classes/permissions_manager.php');
    if (!\local_tm_certification\permissions_manager::user_can_view_plugin()) {
        return '';
    }
    $href = (new moodle_url('/local/tm_certification/styles.css'))->out(false);
    $out = html_writer::empty_tag('link', [
        'rel' => 'stylesheet',
        'type' => 'text/css',
        'href' => $href,
    ]);

    // Industrial dashboard shell CSS on site home / My home / full dashboard.
    $layout = (string)($PAGE->pagelayout ?? '');
    $pagetype = (string)($PAGE->pagetype ?? '');
    $path = (string)($PAGE->url ? $PAGE->url->get_path() : '');
    $needdash = ($layout === 'frontpage'
        || $layout === 'mydashboard'
        || $pagetype === 'my-index'
        || strpos($path, '/local/tm_certification/index.php') !== false);
    if ($needdash) {
        $dashhref = (new moodle_url('/local/tm_certification/styles_dashboard.css'))->out(false);
        $out .= html_writer::empty_tag('link', [
            'rel' => 'stylesheet',
            'type' => 'text/css',
            'href' => $dashhref,
        ]);
    }
    return $out;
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

    $out = \local_tm_certification\dashboard_helper::render_home_panel($view);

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
