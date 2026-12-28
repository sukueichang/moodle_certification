<?php
/**
 * Dashboard view helpers.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class dashboard_helper {

    /**
     * Canonical dashboard landing (Moodle site home). Sidebar + back-links use this.
     * index.php redirects here for URL compatibility without a render loop.
     */
    public static function dashboard_landing_url(): \moodle_url {
        return new \moodle_url('/');
    }

    /**
     * Date-filter action URL for the injected home / My home dashboard.
     * Moodle may send a logged-in user from /?query to /my/ and drop the query.
     * Chips must stay on the page that is actually rendering the dashboard.
     *
     * @return \moodle_url
     */
    public static function dashboard_filter_url(): \moodle_url {
        global $PAGE;
        $layout = '';
        $pagetype = '';
        if (!empty($PAGE)) {
            $layout = (string)($PAGE->pagelayout ?? '');
            $pagetype = (string)($PAGE->pagetype ?? '');
        }
        if ($layout === 'mydashboard' || $pagetype === 'my-index') {
            return new \moodle_url('/my/');
        }
        return self::dashboard_landing_url();
    }

    /**
     * Product title for dashboard / home-card (same for all roles).
     */
    public static function title_for_view(string $view): string {
        return get_string('dash_product_title', 'local_tm_certification');
    }

    /**
     * Replace a Moodle sitename or TM Online Training page title with the AICC site identity.
     * Moodle may still append the configured site short name. This does not change sitename.
     */
    public static function apply_aicc_document_title(): void {
        global $PAGE, $SITE;
        if (empty($PAGE)) {
            return;
        }
        $site = get_string('aicc_site_title', 'local_tm_certification');
        $current = trim((string)$PAGE->title);
        $fullname = !empty($SITE->fullname) ? format_string($SITE->fullname) : '';
        $shortname = !empty($SITE->shortname) ? format_string($SITE->shortname) : '';
        if ($current === '' || $current === $fullname || $current === $shortname
                || stripos($current, 'TM Online Training') !== false) {
            $PAGE->set_title($site);
        }
    }

    /**
     * Human-readable role label for the active dashboard view.
     */
    public static function role_label_for_view(string $view): string {
        if ($view === 'instruct') {
            return get_string('dash_view_instruct', 'local_tm_certification');
        }
        if ($view === 'examinee') {
            return get_string('dash_view_examinee', 'local_tm_certification');
        }
        return get_string('dash_view_manage', 'local_tm_certification');
    }

    /**
     * Collapsible shell nav items (home injection + full dashboard).
     *
     * @return array<int,array{
     *   key:string,
     *   label:string,
     *   url:\moodle_url,
     *   active:bool,
     *   group:string,
     *   icon:string
     * }>
     */
    public static function shell_nav_for_view(string $view, string $activekey = 'home'): array {
        require_once(__DIR__ . '/admin_menu.php');
        require_once(__DIR__ . '/permissions_manager.php');

        $homeurl = self::dashboard_landing_url();
        $items = [
            [
                'key' => 'home',
                'label' => get_string('nav_dashboard', 'local_tm_certification'),
                'url' => $homeurl,
                'active' => false,
                'group' => 'overview',
                'icon' => 'home',
            ],
        ];

        // Shared overview / personal / student items. Visibility stays on the
        // previous view rules so regrouping does not grant new menu access.
        $items[] = self::venue_directory_nav_item('overview');

        if ($view === 'instruct') {
            require_once(__DIR__ . '/material_catalog.php');
            if (material_catalog::instructor_course_state() === 'ok') {
                $items[] = [
                    'key' => 'instructor_resources',
                    'label' => get_string('nav_instructor_resources', 'local_tm_certification'),
                    'url' => new \moodle_url('/local/tm_certification/materials.php', ['scope' => 'instructor']),
                    'active' => false,
                    'group' => 'overview',
                    'icon' => 'materials',
                ];
            }
        }

        if ($view === 'examinee' || $view === 'instruct') {
            $items[] = [
                'key' => 'materials',
                'label' => get_string('nav_materials', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/materials.php'),
                'active' => false,
                'group' => 'overview',
                'icon' => 'materials',
            ];
        }

        if ($view === 'instruct') {
            $items[] = [
                'key' => 'my_courses',
                'label' => get_string('nav_my_courses', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/my_courses.php'),
                'active' => false,
                'group' => 'personal',
                'icon' => 'apply',
            ];
        }

        if ($view === 'examinee' || $view === 'instruct') {
            $items[] = [
                'key' => 'certs',
                'label' => get_string('nav_my_certificates', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/my_certificates.php'),
                'active' => false,
                'group' => 'personal',
                'icon' => 'cert',
            ];
        }

        if ($view === 'instruct') {
            $items[] = [
                'key' => 'instructor_qual',
                'label' => get_string('nav_instructor_qual', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/instructor_qual.php'),
                'active' => false,
                'group' => 'personal',
                'icon' => 'instructors',
            ];
        }

        if ($view === 'instruct') {
            $items[] = [
                'key' => 'student_search',
                'label' => get_string('nav_student_search', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/student_search.php'),
                'active' => false,
                'group' => 'certs',
                'icon' => 'search',
            ];
        }

        if (($view === 'instruct' || $view === 'manage')
                && permissions_manager::user_can_batch_download_certs()) {
            $items[] = [
                'key' => 'cert_batch',
                'label' => get_string('dash_action_cert_batch', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/admin/cert_batch_site.php'),
                'active' => false,
                'group' => 'certs',
                'icon' => 'batch',
            ];
        }

        if ($view !== 'manage') {
            return self::mark_nav_active($items, $activekey);
        }

        $iconmap = [
            'sessions' => 'sessions',
            'applications' => 'apps',
            'venues' => 'venue',
            'students' => 'default',
            'instructors' => 'instructors',
            'instructor_certs' => 'cert',
            'assess' => 'assess',
            'legacy_migrate' => 'migrate',
            'account_query' => 'search',
            'nationalid_backfill' => 'id',
            'migration_import' => 'default',
            'orphan_cleanup' => 'default',
            'settings_center' => 'default',
            'appearance' => 'default',
            'dashboard' => 'default',
            'coursemap' => 'default',
            'roles' => 'default',
            'notify' => 'default',
            'about' => 'default',
        ];
        foreach (admin_menu::items() as $menuitem) {
            if (($menuitem['group'] ?? '') !== admin_menu::GROUP_OPS) {
                continue;
            }
            if (!admin_menu::user_can_see($menuitem)) {
                continue;
            }
            $key = (string)$menuitem['key'];
            $navitem = [
                'key' => $key,
                'label' => get_string((string)$menuitem['labelkey'], 'local_tm_certification'),
                'url' => $menuitem['url'],
                'active' => false,
                'group' => 'ops',
                'icon' => $iconmap[$key] ?? 'default',
            ];
            if ($key === 'instructors') {
                require_once(__DIR__ . '/instructor_video_manager.php');
                $pending = instructor_video_manager::pending_count();
                if ($pending > 0) {
                    $navitem['badge'] = $pending;
                }
            }
            $items[] = $navitem;
        }
        // U24–U29 + Appearance: Settings group from admin_menu (AICC URLs; native Moodle sections remain).
        foreach (admin_menu::items() as $menuitem) {
            if (($menuitem['group'] ?? '') !== admin_menu::GROUP_SETTINGS) {
                continue;
            }
            if (!admin_menu::user_can_see($menuitem)) {
                continue;
            }
            $key = (string)$menuitem['key'];
            $items[] = [
                'key' => $key,
                'label' => get_string((string)$menuitem['labelkey'], 'local_tm_certification'),
                'url' => $menuitem['url'],
                'active' => false,
                'group' => 'settings',
                'icon' => $iconmap[$key] ?? 'default',
            ];
        }
        return self::mark_nav_active($items, $activekey);
    }

    /**
     * Local return target for session tools opened from 我的開課.
     *
     * Only the My courses page is accepted. External hosts, other plugin
     * scripts, and action parameters are dropped. A missing or rejected value
     * leaves the caller on its previous dashboard back link.
     *
     * @return \moodle_url|null
     */
    public static function plugin_return_url() {
        $raw = optional_param('returnurl', '', PARAM_LOCALURL);
        if ($raw === '') {
            return null;
        }
        try {
            $url = new \moodle_url($raw);
        } catch (\moodle_exception $e) {
            return null;
        }
        if ($url->get_path() !== '/local/tm_certification/my_courses.php') {
            return null;
        }
        $clean = new \moodle_url('/local/tm_certification/my_courses.php');
        // R08: tabs removed; ignore legacy tab= query values.
        $q = $url->get_param('q');
        if (is_string($q) && $q !== '') {
            $q = clean_param($q, PARAM_TEXT);
            if (\core_text::strlen($q) > 200) {
                $q = \core_text::substr($q, 0, 200);
            }
            if ($q !== '') {
                $clean->param('q', $q);
            }
        }
        $status = $url->get_param('status');
        if ($status === 'open' || $status === 'ended' || $status === 'all') {
            $clean->param('status', $status);
        }
        $level = $url->get_param('level');
        if (is_string($level) && $level !== '') {
            $level = clean_param($level, PARAM_ALPHANUMEXT);
            if ($level !== '') {
                $clean->param('level', $level);
            }
        }
        $year = $url->get_param('year');
        if ($year !== null && $year !== '') {
            $year = (int)clean_param($year, PARAM_INT);
            if ($year > 0) {
                $clean->param('year', $year);
            }
        }
        return $clean;
    }

    /**
     * Keep a validated returnurl on links between session tools.
     *
     * @param \moodle_url $url
     * @return \moodle_url
     */
    public static function with_plugin_return(\moodle_url $url) {
        $return = self::plugin_return_url();
        if ($return) {
            $url->param('returnurl', $return->out_as_local_url(false));
        }
        return $url;
    }

    private static function venue_directory_nav_item(string $group): array {
        return [
            'key' => 'venue_directory',
            'label' => get_string('nav_venue_directory', 'local_tm_certification'),
            'url' => new \moodle_url('/local/tm_certification/venue_directory.php'),
            'active' => false,
            'group' => $group,
            'icon' => 'venue',
        ];
    }

    public static function mark_nav_active(array $items, string $activekey): array {
        $found = false;
        foreach ($items as &$item) {
            $on = ((string)($item['key'] ?? '') === $activekey);
            $item['active'] = $on;
            if ($on) {
                $found = true;
            }
        }
        unset($item);
        if (!$found && !empty($items)) {
            // Fall back to first item (usually dashboard home).
            $items[0]['active'] = true;
        }
        return $items;
    }

    /**
     * Cache-busted URL for a plugin stylesheet or script (plugin version + filemtime).
     *
     * Home Dashboard injects styles_dashboard.css outside Moodle's theme CSS
     * pipeline; without ?v=&m= browsers keep serving a pre-upgrade sheet and
     * new rules (e.g. date filter chips) never apply.
     *
     * @param string $relpath Path under /local/tm_certification/ (leading slash ok)
     * @return \moodle_url
     */
    public static function asset_url(string $relpath): \moodle_url {
        $relpath = '/' . ltrim(str_replace('\\', '/', $relpath), '/');
        if (strpos($relpath, '/local/tm_certification/') !== 0) {
            $relpath = '/local/tm_certification/' . ltrim($relpath, '/');
        }
        $local = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace(
            '/',
            DIRECTORY_SEPARATOR,
            substr($relpath, strlen('/local/tm_certification/'))
        );
        $ver = 0;
        $plugin = new \stdClass();
        include dirname(__DIR__) . DIRECTORY_SEPARATOR . 'version.php';
        if (!empty($plugin->version)) {
            $ver = (int)$plugin->version;
        }
        $mtime = is_readable($local) ? (int)filemtime($local) : 0;
        return new \moodle_url($relpath, [
            'v' => $ver,
            'm' => $mtime,
        ]);
    }

    /**
     * Cache-busted URL for dashboard_shell.js (plugin version + filemtime).
     */
    public static function shell_js_url(): \moodle_url {
        return self::asset_url('/local/tm_certification/javascript/dashboard_shell.js');
    }

    /**
     * Cache-busted URL for the shared monthly chart expand/collapse script.
     */
    public static function monthly_fold_js_url(): \moodle_url {
        return self::asset_url('/local/tm_certification/javascript/stat_monthly_fold.js');
    }

    /**
     * Inline bootstrap for sidebar toggle.
     *
     * Emitted next to shell HTML so first-click works even when Moodle/browser
     * still serve a stale external dashboard_shell.js (jsrev / disk cache).
     */
    public static function shell_toggle_bootstrap_script(): string {
        // Keep compact; mirrors javascript/dashboard_shell.js API v2 core.
        $js = <<<'JS'
(function(){if(window.AICC_DASH_SHELL&&window.AICC_DASH_SHELL.version>=3){return;}
var K='aicc_dash_shell_collapsed';
function read(){try{var s=localStorage.getItem(K);if(s==='1'||s==='0')return s==='1';}catch(e){}return null;}
function apply(shell,c){if(!shell)return;if(c)shell.classList.add('is-collapsed');else shell.classList.remove('is-collapsed');var b=shell.querySelector('.aicc-shell__toggle');if(b){b.setAttribute('aria-expanded',c?'false':'true');var lab=c?(b.getAttribute('data-label-expand')||'Expand'):(b.getAttribute('data-label-collapse')||'Collapse');var n=b.querySelector('.aicc-shell__toggle-label');if(n)n.textContent=lab;else b.textContent=lab;}try{localStorage.setItem(K,c?'1':'0');}catch(e){}}
function sync(){var list=document.querySelectorAll('.aicc-shell');for(var i=0;i<list.length;i++){var st=read();apply(list[i],st!==null?st:list[i].getAttribute('data-collapsed-default')==='1');}}
function toggleFrom(btn){if(!btn||!btn.closest)return false;var shell=btn.closest('.aicc-shell');if(!shell)return false;apply(shell,!shell.classList.contains('is-collapsed'));return false;}
function toggleNav(btn){if(!btn||!btn.closest)return false;var shell=btn.closest('.aicc-shell');if(!shell)return false;var open=shell.classList.toggle('is-nav-open');btn.setAttribute('aria-expanded',open?'true':'false');return false;}
function closeNav(btn){if(!btn||!btn.closest)return false;var shell=btn.closest('.aicc-shell');if(!shell)return false;shell.classList.remove('is-nav-open');var b=shell.querySelector('.aicc-shell__menu-btn');if(b)b.setAttribute('aria-expanded','false');return false;}
function closeUserMenus(keep){var all=document.querySelectorAll('.aicc-user-menu.is-open');for(var i=0;i<all.length;i++){if(all[i]===keep)continue;all[i].classList.remove('is-open');var b=all[i].querySelector('.aicc-user-menu__btn');if(b)b.setAttribute('aria-expanded','false');}}
document.addEventListener('click',function(e){var m=e.target&&e.target.closest?e.target.closest('.aicc-user-menu'):null;closeUserMenus(m);});
/* Collapse click path = button onclick only (no document listener on toggleFrom). */
window.AICC_DASH_SHELL={version:3,clickBound:'onclick',refresh:sync,toggleFrom:toggleFrom,toggleNav:toggleNav,closeNav:closeNav,apply:function(c){var list=document.querySelectorAll('.aicc-shell');for(var i=0;i<list.length;i++)apply(list[i],!!c);},diagnose:function(){var shell=document.querySelector('.aicc-shell');var btn=shell&&shell.querySelector('.aicc-shell__toggle');var nav=shell&&shell.querySelector('.aicc-shell__nav');var rect=btn&&btn.getBoundingClientRect();var top=rect?document.elementFromPoint(rect.left+rect.width/2,rect.top+rect.height/2):null;return{version:3,shellCount:document.querySelectorAll('.aicc-shell').length,collapsed:shell?shell.classList.contains('is-collapsed'):null,storage:read(),navWidth:nav?Math.round(nav.getBoundingClientRect().width):null,mq900:window.matchMedia('(max-width:900px)').matches,topElement:top?(top.id||top.className||top.tagName):null,blockedByOverlay:!!(btn&&top&&top!==btn&&!btn.contains(top)),hasOnclick:!!(btn&&btn.getAttribute('onclick'))};}};
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',sync);else sync();
})();
JS;
        return \html_writer::script($js);
    }

    /**
     * Attributes for the shell collapse button (inline onclick fallback).
     *
     * @param string $controls Id of shell element for aria-controls
     * @param bool $collapseddefault
     * @return array
     */
    public static function shell_toggle_button_attrs(string $controls, bool $collapseddefault): array {
        return [
            'type' => 'button',
            'class' => 'aicc-shell__toggle',
            'aria-expanded' => $collapseddefault ? 'false' : 'true',
            'aria-controls' => $controls,
            'data-label-collapse' => get_string('aicc_shell_collapse', 'local_tm_certification'),
            'data-label-expand' => get_string('aicc_shell_expand', 'local_tm_certification'),
            // Inline handler: works even if external JS file is stale/missing.
            'onclick' => 'return window.AICC_DASH_SHELL ? window.AICC_DASH_SHELL.toggleFrom(this) : false;',
        ];
    }

    /**
     * Mobile menu control. Language switching lives on login and account settings.
     *
     * @param string $controls Shell element id
     */
    public static function shell_header_tools(string $controls): string {
        $burgersvg = '<svg class="aicc-icon-morph aicc-icon-morph--burger" width="16" height="16" viewBox="0 0 18 18" aria-hidden="true" focusable="false">'
            . '<line class="aicc-burger-top" x1="3" y1="5" x2="15" y2="5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>'
            . '<line class="aicc-burger-mid" x1="3" y1="9" x2="15" y2="9" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>'
            . '<line class="aicc-burger-bot" x1="3" y1="13" x2="15" y2="13" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>'
            . '</svg>';
        $menu = \html_writer::tag(
            'button',
            $burgersvg . \html_writer::span(get_string('aicc_shell_open_menu', 'local_tm_certification'), 'aicc-shell__menu-label'),
            [
                'type' => 'button',
                'class' => 'aicc-shell__menu-btn',
                'aria-expanded' => 'false',
                'aria-controls' => $controls,
                'onclick' => 'return window.AICC_DASH_SHELL && window.AICC_DASH_SHELL.toggleNav ? window.AICC_DASH_SHELL.toggleNav(this) : false;',
            ]
        );
        return \html_writer::div($menu, 'aicc-shell__tools');
    }

    /**
     * Shared user menu: AICC account tabs plus native sesskey logout.
     */
    public static function shell_user_menu(?\stdClass $user = null, string $menuid = 'aicc-user-menu-list'): string {
        global $USER, $OUTPUT;
        $user = $user ?? $USER;
        if (empty($user->id)) {
            return '';
        }
        $userid = (int)$user->id;
        $fullname = fullname($user);
        $avatar = '';
        if (!empty($OUTPUT) && is_object($OUTPUT) && method_exists($OUTPUT, 'user_picture')) {
            $avatar = $OUTPUT->user_picture($user, [
                'size' => 32,
                'link' => false,
                'class' => 'aicc-user-menu__photo',
                'alt' => $fullname,
            ]);
        }
        if ($avatar === '') {
            $avatar = \html_writer::span(
                \core_text::strtoupper(\core_text::substr($fullname, 0, 1)),
                'aicc-user-menu__fallback',
                ['aria-hidden' => 'true']
            );
        }

        require_once(__DIR__ . '/account_settings.php');
        $items = [
            [
                'url' => account_settings::url('profile'),
                'label' => get_string('aicc_user_profile', 'local_tm_certification'),
            ],
            [
                'url' => account_settings::url('avatar'),
                'label' => get_string('aicc_user_avatar', 'local_tm_certification'),
            ],
            [
                'url' => account_settings::url('password'),
                'label' => get_string('aicc_user_password', 'local_tm_certification'),
            ],
            [
                'url' => account_settings::url('language'),
                'label' => get_string('aicc_user_language', 'local_tm_certification'),
            ],
            [
                'url' => new \moodle_url('/login/logout.php', ['sesskey' => sesskey()]),
                'label' => get_string('aicc_user_logout', 'local_tm_certification'),
                'mod' => 'logout',
            ],
        ];
        require_once(__DIR__ . '/focus_mode.php');
        if (focus_mode::can_toggle()) {
            global $PAGE;
            $return = (!empty($PAGE) && !empty($PAGE->url)) ? $PAGE->url->out_as_local_url(false) : '/';
            array_splice($items, -1, 0, [[
                'url' => focus_mode::toggle_url(!focus_mode::enabled(), $return),
                'label' => focus_mode::enabled()
                    ? get_string('aicc_focus_mode_on', 'local_tm_certification')
                    : get_string('aicc_focus_mode_off', 'local_tm_certification'),
            ]]);
        }

        $out = \html_writer::start_div('aicc-user-menu');
        $out .= \html_writer::start_tag('button', [
            'type' => 'button',
            'class' => 'aicc-user-menu__btn',
            'aria-expanded' => 'false',
            'aria-haspopup' => 'true',
            'aria-controls' => $menuid,
            'onclick' => 'var m=this.closest(".aicc-user-menu");if(!m)return false;var on=m.classList.toggle("is-open");this.setAttribute("aria-expanded",on?"true":"false");return false;',
        ]);
        $out .= \html_writer::span($avatar, 'aicc-user-menu__avatar');
        $out .= \html_writer::span(s($fullname), 'aicc-user-menu__name aicc-shell__user');
        $out .= '<svg class="aicc-icon-morph aicc-icon-morph--caret" width="14" height="14" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M4 6l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        $out .= \html_writer::end_tag('button');
        $out .= \html_writer::start_tag('ul', [
            'class' => 'aicc-user-menu__list',
            'id' => $menuid,
            'role' => 'menu',
        ]);
        foreach ($items as $item) {
            $cls = 'aicc-user-menu__link';
            if (!empty($item['mod'])) {
                $cls .= ' aicc-user-menu__link--' . $item['mod'];
            }
            $out .= \html_writer::tag(
                'li',
                \html_writer::link($item['url'], s($item['label']), ['class' => $cls, 'role' => 'menuitem']),
                ['role' => 'none']
            );
        }
        $out .= \html_writer::end_tag('ul');
        $out .= \html_writer::end_div();
        return $out;
    }

    /**
     * Shared assets for full AICC shell pages (Dashboard V2 + Design System).
     */
    public static function prepare_shell_page(): void {
        global $PAGE;
        $PAGE->add_body_class('aicc-dash-page');
        self::apply_aicc_document_title();
        $PAGE->requires->css(self::asset_url('/local/tm_certification/styles_dashboard.css'));
        $PAGE->requires->css(self::asset_url('/local/tm_certification/styles/student_pages.css'));
        $PAGE->requires->css(self::asset_url('/local/tm_certification/styles/ops_pages.css'));
        // Versioned URL avoids sticky Moodle/browser JS caches after plugin upgrades.
        $PAGE->requires->js(self::shell_js_url());
        $PAGE->requires->js(self::monthly_fold_js_url());
        $PAGE->requires->js_init_code(
            'if (window.AICC_DASH_SHELL && typeof window.AICC_DASH_SHELL.refresh === "function") {'
            . ' window.AICC_DASH_SHELL.refresh(); }'
            . 'if (window.AICC_STAT_MONTHLY && typeof window.AICC_STAT_MONTHLY.refresh === "function") {'
            . ' window.AICC_STAT_MONTHLY.refresh(); }'
        );
    }

    /**
     * Render html_table with AICC table chrome (scroll wrapper).
     *
     * @param \html_table $table
     * @return string
     */
    public static function render_data_table(\html_table $table): string {
        $cls = (string)($table->attributes['class'] ?? '');
        if (strpos($cls, 'aicc-table') === false) {
            $table->attributes['class'] = trim($cls . ' aicc-table');
        }
        return \html_writer::div(\html_writer::table($table), 'aicc-table-wrap');
    }

    /**
     * Destructive confirm panel (UI only; caller still uses sesskey + backend checks).
     *
     * @param string $title
     * @param string $bodyhtml Already safe HTML (notifications / lists)
     * @param \moodle_url $confirmurl
     * @param \moodle_url $cancelurl
     * @param string $confirmlabel
     * @param string $cancellabel
     * @return string
     */
    public static function render_confirm_panel(
        string $title,
        string $bodyhtml,
        \moodle_url $confirmurl,
        \moodle_url $cancelurl,
        string $confirmlabel,
        string $cancellabel
    ): string {
        $out = \html_writer::start_div('aicc-confirm-panel');
        $out .= \html_writer::tag('h2', s($title), ['class' => 'aicc-confirm-panel__title']);
        $out .= \html_writer::div($bodyhtml, 'aicc-confirm-panel__body');
        $out .= \html_writer::start_div('aicc-page-actions');
        $out .= \html_writer::link($confirmurl, $confirmlabel, ['class' => 'aicc-btn aicc-btn--warn']);
        $out .= \html_writer::link($cancelurl, $cancellabel, ['class' => 'aicc-btn aicc-btn--ghost']);
        $out .= \html_writer::end_div();
        $out .= \html_writer::end_div();
        return $out;
    }

    /**
     * Simple stepper strip for multi-step ops (enrol batch, etc.).
     *
     * @param array $steps list of labels
     * @param int $active zero-based index
     * @return string
     */
    public static function render_stepper(array $steps, int $active): string {
        $out = \html_writer::start_div('aicc-stepper', [
            'aria-label' => get_string('aicc_stepper_label', 'local_tm_certification'),
        ]);
        foreach ($steps as $i => $label) {
            $cls = 'aicc-stepper__item';
            if ($i < $active) {
                $cls .= ' is-done';
            } else if ($i === $active) {
                $cls .= ' is-active';
            }
            $out .= \html_writer::div(
                \html_writer::span((string)($i + 1), 'aicc-stepper__num')
                . \html_writer::span(s((string)$label), 'aicc-stepper__label'),
                $cls
            );
        }
        $out .= \html_writer::end_div();
        return $out;
    }

    /**
     * Open App Shell (Sidebar + Header). Caller echoes page body, then close_shell().
     *
     * @param string $pagetitle Header title
     * @param string $pagesubtitle Header subtitle / hello line
     * @param string $activekey Nav key to highlight
     * @return string
     */
    public static function open_shell(string $pagetitle, string $pagesubtitle = '', string $activekey = 'home'): string {
        global $USER;
        require_once(__DIR__ . '/appearance_manager.php');
        require_once(__DIR__ . '/permissions_manager.php');

        $view = permissions_manager::resolve_dashboard_view();
        if ($view === 'none') {
            $view = 'examinee';
        }
        $brand = appearance_manager::brand_copy();
        $collapseddefault = appearance_manager::sidebar_collapsed_default();
        $navitems = self::shell_nav_for_view($view, $activekey);
        $rolelabel = self::role_label_for_view($view);

        $shellclass = 'aicc-shell aicc-scope aicc-motion-play' . ($collapseddefault ? ' is-collapsed' : '');
        // Inline bootstrap before shell markup — not subject to external JS file cache.
        $out = self::shell_toggle_bootstrap_script();
        $out .= \html_writer::start_div($shellclass, [
            'id' => 'aicc-shell',
            'data-view' => $view,
            'data-collapsed-default' => $collapseddefault ? '1' : '0',
        ]);

        $out .= \html_writer::start_tag('aside', [
            'class' => 'aicc-shell__nav',
            'aria-label' => get_string('aicc_shell_nav_label', 'local_tm_certification'),
        ]);
        $out .= \html_writer::start_div('aicc-shell__brand');
        $out .= \html_writer::div(s($brand['mark']), 'aicc-shell__mark');
        $out .= \html_writer::div(s($brand['sub']), 'aicc-shell__mark-sub');
        $out .= \html_writer::tag('button', get_string('aicc_shell_close_menu', 'local_tm_certification'), [
            'type' => 'button',
            'class' => 'aicc-shell__nav-close',
            'onclick' => 'return window.AICC_DASH_SHELL && window.AICC_DASH_SHELL.closeNav ? window.AICC_DASH_SHELL.closeNav(this) : false;',
        ]);
        $out .= \html_writer::end_div();
        $out .= self::render_shell_nav($navitems);
        $out .= \html_writer::start_div('aicc-shell__nav-foot');
        $toggleattrs = self::shell_toggle_button_attrs('aicc-shell', (bool)$collapseddefault);
        $toggleattrs['id'] = 'aicc-shell-toggle';
        $chevronsvg = '<svg class="aicc-icon-morph aicc-icon-morph--chevron" width="14" height="14" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M10 3.5L5.5 8 10 12.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        $out .= \html_writer::tag(
            'button',
            $chevronsvg . \html_writer::span(get_string('aicc_shell_collapse', 'local_tm_certification'), 'aicc-shell__toggle-label'),
            $toggleattrs
        );
        $out .= \html_writer::end_div();
        $out .= \html_writer::end_tag('aside');
        $out .= \html_writer::tag('button', '', [
            'type' => 'button',
            'class' => 'aicc-shell__backdrop',
            'aria-label' => get_string('aicc_shell_close_menu', 'local_tm_certification'),
            'onclick' => 'return window.AICC_DASH_SHELL && window.AICC_DASH_SHELL.closeNav ? window.AICC_DASH_SHELL.closeNav(this) : false;',
        ]);

        $out .= \html_writer::start_div('aicc-shell__main');
        $out .= \html_writer::start_tag('header', ['class' => 'aicc-shell__top']);
        $out .= \html_writer::start_div('aicc-shell__top-text');
        $out .= self::shell_header_tools('aicc-shell');
        $out .= \html_writer::div(s($brand['eyebrow']), 'aicc-shell__eyebrow');
        $out .= \html_writer::tag('h1', s($pagetitle), ['class' => 'aicc-shell__title']);
        if ($pagesubtitle !== '') {
            $out .= \html_writer::div(s($pagesubtitle), 'aicc-shell__hello');
        }
        $out .= \html_writer::end_div();
        $out .= \html_writer::start_div('aicc-shell__top-meta');
        $out .= \html_writer::span(s($rolelabel), 'aicc-shell__role');
        require_once(__DIR__ . '/focus_mode.php');
        if (focus_mode::enabled()) {
            global $PAGE;
            $return = (!empty($PAGE) && !empty($PAGE->url)) ? $PAGE->url->out_as_local_url(false) : '/';
            $out .= \html_writer::link(
                focus_mode::toggle_url(false, $return),
                get_string('aicc_focus_restore', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--ghost aicc-focus-restore']
            );
        }
        $out .= self::shell_user_menu($USER, 'aicc-user-menu-shell');
        $out .= \html_writer::end_div();
        $out .= \html_writer::end_tag('header');
        $out .= \html_writer::start_div('aicc-shell__work aicc-page-work');
        return $out;
    }

    /**
     * Close App Shell opened by open_shell().
     */
    public static function close_shell(): string {
        $out = \html_writer::end_div(); // work
        $out .= \html_writer::end_div(); // main
        $out .= \html_writer::end_div(); // shell
        return $out;
    }

    /**
     * Alert / status banner inside shell work area.
     */
    public static function render_alert(string $message, string $type = 'info'): string {
        $allowed = ['info', 'ok', 'warn', 'error'];
        if (!in_array($type, $allowed, true)) {
            $type = 'info';
        }
        return \html_writer::div(s($message), 'aicc-alert aicc-alert--' . $type);
    }

    /**
     * Render grouped shell navigation (shared by index.php + home panel).
     *
     * @param array $navitems From shell_nav_for_view()
     */
    public static function render_shell_nav(array $navitems): string {
        $groups = [];
        foreach ($navitems as $item) {
            $g = (string)($item['group'] ?? 'overview');
            $groups[$g][] = $item;
        }
        $labels = [
            'overview' => get_string('aicc_nav_group_overview', 'local_tm_certification'),
            'personal' => get_string('aicc_nav_group_personal', 'local_tm_certification'),
            'ops' => get_string('aicc_nav_group_ops', 'local_tm_certification'),
            'certs' => get_string('aicc_nav_group_certs', 'local_tm_certification'),
            'settings' => get_string('aicc_nav_group_settings', 'local_tm_certification'),
        ];

        $out = \html_writer::start_tag('nav', ['class' => 'aicc-shell__menu']);
        foreach ($groups as $gkey => $items) {
            $out .= \html_writer::start_div('aicc-shell__group');
            if (isset($labels[$gkey])) {
                $out .= \html_writer::div(s($labels[$gkey]), 'aicc-shell__group-label');
            }
            foreach ($items as $item) {
                $classes = 'aicc-shell__link';
                if (!empty($item['active'])) {
                    $classes .= ' is-active';
                }
                $icon = self::shell_nav_icon_svg((string)($item['icon'] ?? 'default'));
                $label = \html_writer::span($icon, 'aicc-shell__ico', ['aria-hidden' => 'true'])
                    . \html_writer::span(s($item['label']), 'aicc-shell__link-text');
                if (!empty($item['badge']) && (int)$item['badge'] > 0) {
                    $label .= \html_writer::span((string)(int)$item['badge'], 'aicc-shell__badge', [
                        'aria-label' => get_string('video_pending_badge', 'local_tm_certification', (int)$item['badge']),
                    ]);
                }
                $out .= \html_writer::link($item['url'], $label, [
                    'class' => $classes,
                    'title' => $item['label'],
                    'onclick' => "var s=this.closest('.aicc-shell');if(s){s.classList.remove('is-nav-open');}",
                ]);
            }
            $out .= \html_writer::end_div();
        }
        $out .= \html_writer::end_tag('nav');
        return $out;
    }

    /**
     * Inline SVG icon for shell nav (no external icon font).
     */
    public static function shell_nav_icon_svg(string $icon): string {
        $paths = [
            'home' => '<path d="M4 10.5 12 4l8 6.5V20a1 1 0 0 1-1 1h-5v-6H10v6H5a1 1 0 0 1-1-1v-9.5z"/>',
            'cert' => '<path d="M8 3h8a2 2 0 0 1 2 2v14l-6-3-6 3V5a2 2 0 0 1 2-2zm2 5h4M10 12h4"/>',
            'apply' => '<path d="M5 12h10M12 7l5 5-5 5M4 19h16"/>',
            'sessions' => '<path d="M7 3v3M17 3v3M4 8h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z"/>',
            'apps' => '<path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01"/>',
            'venue' => '<path d="M12 21s7-5.2 7-11a7 7 0 1 0-14 0c0 5.8 7 11 7 11zm0-8a3 3 0 1 0 0-6 3 3 0 0 0 0 6z"/>',
            'instructors' => '<path d="M16 19v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1M17 11a3 3 0 1 0 0-6M21 19v-1a4 4 0 0 0-3-3.87M9.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7z"/>',
            'assess' => '<path d="M9 11l3 3L20 6M5 20h14a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1z"/>',
            'migrate' => '<path d="M4 12a8 8 0 0 1 13.7-5.7L20 8M20 4v4h-4M20 12a8 8 0 0 1-13.7 5.7L4 16M4 20v-4h4"/>',
            'search' => '<path d="M11 18a7 7 0 1 1 0-14 7 7 0 0 1 0 14zm6-2 4 4"/>',
            'id' => '<path d="M4 6h16v12H4V6zm3 3h4M7 13h6M15 12.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3z"/>',
            'batch' => '<path d="M12 3v12M8 11l4 4 4-4M5 19h14"/>',
            'materials' => '<path d="M6 4h9l3 3v13a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1zM15 4v4h4M8 12h8M8 16h6"/>',
            'default' => '<path d="M6 12h12M6 7h12M6 17h8"/>',
        ];
        $path = $paths[$icon] ?? $paths['default'];
        return '<svg class="aicc-shell__svg" viewBox="0 0 24 24" width="18" height="18" fill="none" '
            . 'stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'
            . $path . '</svg>';
    }

    /**
     * Empty-state block for dashboard modules.
     */
    public static function render_empty_state(string $message): string {
        $icon = '<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" '
            . 'stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . '<path d="M8 4h8l4 4v12a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1z"/>'
            . '<path d="M14 4v5h5M9 13h6M9 17h4"/></svg>';
        return \html_writer::div(
            \html_writer::div($icon, 'aicc-empty__icon')
            . \html_writer::div(s($message), 'aicc-empty__text'),
            'aicc-empty'
        );
    }

    /**
     * Cover summary for manage / instruct / examinee views.
     *
     * @return array{
     *   title:string,
     *   subtitle:string,
     *   badges:array<int,array{label:string,mod:string}>,
     *   meta:string,
     *   meta_urgent:bool
     * }
     */
    public static function cover_for_view(string $view, ?\stdClass $user = null): array {
        global $USER;
        require_once(__DIR__ . '/catalog_manager.php');
        require_once(__DIR__ . '/session_manager.php');
        require_once(__DIR__ . '/certificate_helper.php');
        require_once(__DIR__ . '/candidate_manager.php');
        require_once(__DIR__ . '/application_manager.php');

        $user = $user ?? $USER;
        $fullname = fullname($user);

        if ($view === 'instruct') {
            $levelopts = session_manager::level_options();
            $active = catalog_manager::get_user_instructor_levels((int)$user->id);
            $badges = [];
            foreach ($active as $lv) {
                $badges[] = [
                    'label' => $levelopts[$lv] ?? $lv,
                    'mod' => '',
                ];
            }
            if (empty($badges)) {
                $badges[] = [
                    'label' => get_string('dash_badge_instructor_level_none', 'local_tm_certification'),
                    'mod' => 'dim',
                ];
            }

            $unified = catalog_manager::get_instructor_certificate_status((int)$user->id);
            $unifiedstatus = (string)($unified['status'] ?? catalog_manager::INSTR_STATUS_PENDING);
            if ($unifiedstatus === catalog_manager::INSTR_STATUS_EXPIRED) {
                $badges[] = [
                    'label' => get_string('dash_badge_status_expired', 'local_tm_certification'),
                    'mod' => 'bad',
                ];
            } else if ($unifiedstatus === catalog_manager::INSTR_STATUS_VALID) {
                $badges[] = [
                    'label' => get_string('dash_badge_status_valid', 'local_tm_certification'),
                    'mod' => 'ok',
                ];
            } else if (!empty($active)) {
                $badges[] = [
                    'label' => get_string('dash_badge_status_pending', 'local_tm_certification'),
                    'mod' => 'dim',
                ];
            }

            $meta = '';
            $urgent = false;
            if ($unifiedstatus === catalog_manager::INSTR_STATUS_EXPIRED) {
                $meta = get_string('cert_renewal_deadline_label', 'local_tm_certification')
                    . get_string('cert_renewal_deadline_urgent', 'local_tm_certification');
                $urgent = true;
            } else if (!empty($unified['expiresat'])) {
                $meta = get_string('cert_renewal_deadline_label', 'local_tm_certification')
                    . get_string('cert_renewal_deadline_until', 'local_tm_certification',
                        userdate((int)$unified['expiresat'], get_string('strftimedate', 'langconfig')));
            }

            return [
                'title' => self::title_for_view('instruct'),
                'subtitle' => get_string('dash_hello', 'local_tm_certification', $fullname),
                'badges' => $badges,
                'meta' => $meta,
                'meta_urgent' => $urgent,
            ];
        }

        if ($view === 'examinee') {
            $levelopts = session_manager::level_options();
            // Same pattern as instructor: one pill/tab per held exam level.
            $examlevels = certificate_helper::get_user_exam_levels((int)$user->id);
            $badges = [];
            foreach ($examlevels as $lv) {
                $badges[] = [
                    'label' => $levelopts[$lv] ?? $lv,
                    'mod' => '',
                ];
            }
            if (empty($badges)) {
                $badges[] = [
                    'label' => get_string('dash_badge_exam_level_none', 'local_tm_certification'),
                    'mod' => 'dim',
                ];
            }
            $candidateid = candidate_manager::get_candidate_id((int)$user->id);
            if ($candidateid) {
                $badges[] = [
                    'label' => get_string('dash_badge_candidate_id', 'local_tm_certification', $candidateid),
                    'mod' => '',
                ];
            }
            return [
                'title' => self::title_for_view('examinee'),
                'subtitle' => get_string('dash_hello', 'local_tm_certification', $fullname),
                'badges' => $badges,
                'meta' => '',
                'meta_urgent' => false,
            ];
        }

        // R04: pending-application badge retired.
        $opensessions = session_manager::get_sessions(['status' => session_manager::STATUS_OPEN]);
        $openn = count($opensessions);

        return [
            'title' => self::title_for_view('manage'),
            'subtitle' => get_string('dash_hello', 'local_tm_certification', $fullname),
            'badges' => [
                [
                    'label' => get_string('dash_badge_kpi_open', 'local_tm_certification', $openn),
                    'mod' => '',
                ],
            ],
            'meta' => '',
            'meta_urgent' => false,
        ];
    }

    /**
     * Unified dashboard shell for Moodle site home / My home injection.
     * Same work-area content for all roles (no separate "simple" vs "full" body).
     */
    public static function render_home_panel(string $view): string {
        global $USER;

        require_once(__DIR__ . '/session_manager.php');
        require_once(__DIR__ . '/application_manager.php');
        require_once(__DIR__ . '/enrolment_manager.php');
        require_once(__DIR__ . '/assessment_manager.php');
        require_once(__DIR__ . '/appearance_manager.php');
        require_once(__DIR__ . '/permissions_manager.php');
        self::apply_aicc_document_title();

        if ($view === 'instruct') {
            require_once(__DIR__ . '/course_access_helper.php');
            course_access_helper::sync_instructor_access((int)$USER->id);
        }

        $cover = self::cover_for_view($view);
        $navitems = self::shell_nav_for_view($view, 'home');
        $rolelabel = self::role_label_for_view($view);
        $fullname = fullname($USER);
        $hello = !empty($cover['subtitle'])
            ? $cover['subtitle']
            : get_string('dash_hello', 'local_tm_certification', $fullname);

        $brand = appearance_manager::brand_copy();
        $collapseddefault = appearance_manager::sidebar_collapsed_default() ? '1' : '0';

        $out = self::shell_toggle_bootstrap_script();
        $out .= \html_writer::start_div('tm-cert-home-dashboard-wrapper aicc-home-wrap aicc-scope');
        $shellclass = 'aicc-shell aicc-shell--home aicc-motion-play' . ($collapseddefault === '1' ? ' is-collapsed' : '');
        $out .= \html_writer::start_div($shellclass, [
            'id' => 'aicc-shell-home',
            'data-view' => $view,
            'data-collapsed-default' => $collapseddefault,
        ]);

        $out .= \html_writer::start_tag('aside', [
            'class' => 'aicc-shell__nav',
            'aria-label' => get_string('aicc_shell_nav_label', 'local_tm_certification'),
        ]);
        $out .= \html_writer::start_div('aicc-shell__brand');
        $out .= \html_writer::div(s($brand['mark']), 'aicc-shell__mark');
        $out .= \html_writer::div(s($brand['sub']), 'aicc-shell__mark-sub');
        $out .= \html_writer::tag('button', get_string('aicc_shell_close_menu', 'local_tm_certification'), [
            'type' => 'button',
            'class' => 'aicc-shell__nav-close',
            'onclick' => 'return window.AICC_DASH_SHELL && window.AICC_DASH_SHELL.closeNav ? window.AICC_DASH_SHELL.closeNav(this) : false;',
        ]);
        $out .= \html_writer::end_div();
        $out .= self::render_shell_nav($navitems);
        $out .= \html_writer::start_div('aicc-shell__nav-foot');
        $toggleattrs = self::shell_toggle_button_attrs('aicc-shell-home', $collapseddefault === '1');
        $toggleattrs['id'] = 'aicc-shell-home-toggle';
        $chevronsvg = '<svg class="aicc-icon-morph aicc-icon-morph--chevron" width="14" height="14" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M10 3.5L5.5 8 10 12.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        $out .= \html_writer::tag(
            'button',
            $chevronsvg . \html_writer::span(get_string('aicc_shell_collapse', 'local_tm_certification'), 'aicc-shell__toggle-label'),
            $toggleattrs
        );
        $out .= \html_writer::end_div();
        $out .= \html_writer::end_tag('aside');
        $out .= \html_writer::tag('button', '', [
            'type' => 'button',
            'class' => 'aicc-shell__backdrop',
            'aria-label' => get_string('aicc_shell_close_menu', 'local_tm_certification'),
            'onclick' => 'return window.AICC_DASH_SHELL && window.AICC_DASH_SHELL.closeNav ? window.AICC_DASH_SHELL.closeNav(this) : false;',
        ]);

        $out .= \html_writer::start_div('aicc-shell__main');
        $out .= \html_writer::start_tag('header', ['class' => 'aicc-shell__top']);
        $out .= \html_writer::start_div('aicc-shell__top-text');
        $out .= self::shell_header_tools('aicc-shell-home');
        $out .= \html_writer::div(s($brand['eyebrow']), 'aicc-shell__eyebrow');
        $out .= \html_writer::tag('h1', s($cover['title']), ['class' => 'aicc-shell__title']);
        $out .= \html_writer::div(s($hello), 'aicc-shell__hello');
        $out .= \html_writer::end_div();
        $out .= \html_writer::start_div('aicc-shell__top-meta');
        $out .= \html_writer::span(s($rolelabel), 'aicc-shell__role');
        require_once(__DIR__ . '/focus_mode.php');
        if (focus_mode::enabled()) {
            global $PAGE;
            $return = (!empty($PAGE) && !empty($PAGE->url)) ? $PAGE->url->out_as_local_url(false) : '/';
            $out .= \html_writer::link(
                focus_mode::toggle_url(false, $return),
                get_string('aicc_focus_restore', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--ghost aicc-focus-restore']
            );
        }
        $out .= self::shell_user_menu($USER, 'aicc-user-menu-home');
        // Level / candidate id / deadline — once in header only (not repeated in work body).
        if (!empty($cover['badges'])) {
            $out .= \html_writer::start_div('tm-cert-facts aicc-shell__facts');
            foreach ($cover['badges'] as $badge) {
                $out .= self::render_pill($badge);
            }
            $out .= \html_writer::end_div();
        }
        if (!empty($cover['meta'])) {
            $metacls = 'tm-cert-deadline aicc-shell__deadline';
            if (!empty($cover['meta_urgent'])) {
                $metacls .= ' urgent';
            }
            $out .= \html_writer::div(s($cover['meta']), $metacls);
        }
        $out .= \html_writer::end_div();
        $out .= \html_writer::end_tag('header');

        $out .= \html_writer::start_div('aicc-shell__work tm-cert-dash');
        $out .= self::render_dashboard_work($view, (int)$USER->id);
        $out .= \html_writer::end_div();
        $out .= \html_writer::end_div(); // main
        $out .= \html_writer::end_div(); // shell
        $out .= \html_writer::end_div(); // wrapper

        return $out;
    }

    /**
     * Full dashboard work area shared by home injection (and formerly index.php).
     * Includes cert gallery for instruct/examinee; no duplicate "My certificates" CTA
     * (Sidebar keeps that entry).
     */
    public static function render_dashboard_work(string $view, int $userid): string {
        require_once(__DIR__ . '/session_manager.php');
        require_once(__DIR__ . '/application_manager.php');
        require_once(__DIR__ . '/enrolment_manager.php');
        require_once(__DIR__ . '/permissions_manager.php');

        $levels = session_manager::level_options();
        $out = '';

        if ($view === 'instruct' || $view === 'examinee') {
            $out .= self::render_my_certificates_gallery($userid);
        }

        $actions = '';
        if ($view === 'manage') {
            $actions .= \html_writer::link(
                new \moodle_url('/local/tm_certification/admin/edit_session.php'),
                get_string('dash_action_create_session', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--primary']
            );
            $actions .= \html_writer::link(
                new \moodle_url('/local/tm_certification/admin/sessions.php'),
                get_string('dash_action_manage_sessions', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--ghost']
            );
            // R04: review-applications action retired.
        }
        if ($view === 'manage' && permissions_manager::user_can_batch_download_certs()) {
            $actions .= \html_writer::link(
                new \moodle_url('/local/tm_certification/admin/cert_batch_site.php'),
                get_string('dash_action_cert_batch', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--ghost']
            );
        }
        if ($view === 'manage') {
            if ($actions !== '') {
                $out .= \html_writer::div($actions, 'aicc-actions');
            }
            $out .= self::render_dashboard_manage_panels($levels);
        } else if ($view === 'instruct') {
            // One stack gap for actions → filter → cards → charts → sessions.
            $out .= \html_writer::start_div('aicc-dash-stack');
            if ($actions !== '') {
                $out .= \html_writer::div($actions, 'aicc-actions');
            }
            $out .= self::render_dashboard_instruct_stats($userid);
            $out .= \html_writer::end_div();
        } else {
            $out .= \html_writer::start_div('aicc-dash-stack');
            if ($actions !== '') {
                $out .= \html_writer::div($actions, 'aicc-actions');
            }
            $out .= self::render_dashboard_examinee_panels($userid);
            $out .= \html_writer::end_div();
        }

        return $out;
    }

    /**
     * @param array $levels
     */
    private static function render_dashboard_manage_panels(array $levels): string {
        require_once(__DIR__ . '/r02_stats.php');
        require_once(__DIR__ . '/r02_admin_stats.php');
        require_once(__DIR__ . '/dashboard_date_filter.php');

        $filter = dashboard_date_filter::from_request();
        $baseurl = self::dashboard_filter_url();
        $canmanage = permissions_manager::user_can_manage();
        $stats = r02_stats::summary(0, $filter['fromts'], $filter['tots'], true);

        $out = \html_writer::start_div('aicc-dash-stack');
        $out .= dashboard_date_filter::render_form($baseurl, $filter);
        $out .= self::render_r02_stat_cards($stats, $filter, $baseurl, $canmanage, []);
        if ($canmanage) {
            $exportparams = array_merge(['kind' => 'shared'], dashboard_date_filter::url_params($filter, false));
            $out .= \html_writer::div(
                \html_writer::link(
                    new \moodle_url('/local/tm_certification/admin/stats_export.php', $exportparams),
                    get_string('dash_stat_export_xlsx', 'local_tm_certification'),
                    ['class' => 'aicc-btn aicc-btn--ghost']
                ),
                'aicc-actions'
            );
        }
        if ($canmanage && ($filter['stat'] ?? '') !== '') {
            $detail = r02_stats::details(0, $filter['stat'], $filter['fromts'], $filter['tots'], false);
            $out .= self::render_r02_detail($filter['stat'], $detail['rows'], $filter, $baseurl, []);
        }
        if ((int)$stats['sessions'] === 0 && (int)$stats['attempts'] === 0) {
            $out .= self::render_empty_state(get_string('dash_stat_empty', 'local_tm_certification'));
        } else {
            $out .= \html_writer::start_div('aicc-stat-charts');
            $out .= self::render_stat_monthly($stats['monthly']);
            $out .= self::render_stat_levels($stats['levels']);
            $out .= \html_writer::end_div();
        }
        if ($canmanage) {
            $out .= self::render_admin_stat_cards(r02_admin_stats::summary($filter['fromts'], $filter['tots']), $filter);
            $out .= self::render_instructor_cert_stat_cards($filter);
        }
        $out .= self::render_dashboard_site_sessions('manage', 0, $filter, $baseurl);
        $out .= \html_writer::end_div();
        return $out;
    }

    /**
     * Admin-only management cards. Shared certification cards stay above.
     *
     * @param array $admin
     * @param array $filter
     * @return string
     */
    private static function render_admin_stat_cards(array $admin, array $filter): string {
        $period = dashboard_date_filter::url_params($filter, false);
        $cards = [
            ['dash_admin_students_total', (string)(int)$admin['students'], '/local/tm_certification/admin/students.php', ['asof' => 1]],
            ['dash_admin_students_new', (string)(int)$admin['students_new'], '/local/tm_certification/admin/students.php', ['new' => 1]],
            ['dash_admin_instructors', (string)(int)$admin['instructors'], '/local/tm_certification/admin/instructors.php', ['asof' => 1]],
            ['dash_admin_instructors_new', (string)(int)$admin['instructors_new'], '/local/tm_certification/admin/instructors.php', ['new' => 1]],
            ['dash_admin_instructors_expiring', (string)(int)$admin['instructors_expiring'], '/local/tm_certification/admin/instructors.php', ['qual' => 'expiring']],
            ['dash_admin_instructors_expired', (string)(int)$admin['instructors_expired'], '/local/tm_certification/admin/instructors.php', ['qual' => 'expired']],
            ['dash_admin_instructors_active', (string)(int)$admin['instructors_active'], '/local/tm_certification/admin/instructors.php', ['activity' => 'active']],
            ['dash_admin_instructors_inactive', (string)(int)$admin['instructors_inactive'], '/local/tm_certification/admin/instructors.php', ['activity' => 'inactive']],
            ['dash_admin_venues', (string)(int)$admin['venues'], '/local/tm_certification/admin/venues.php', ['asof' => 1]],
            ['dash_admin_venues_new', (string)(int)$admin['venues_new'], '/local/tm_certification/admin/venues.php', ['new' => 1]],
            ['dash_admin_venues_active', (string)(int)$admin['venues_active'], '/local/tm_certification/admin/venues.php', ['activity' => 'active']],
            ['dash_admin_venues_inactive', (string)(int)$admin['venues_inactive'], '/local/tm_certification/admin/venues.php', ['activity' => 'inactive']],
            ['dash_admin_sessions_open', (string)(int)$admin['sessions_open'], '/local/tm_certification/admin/sessions.php', ['status' => 'open', 'stats' => 1]],
            ['dash_admin_sessions_ended', (string)(int)$admin['sessions_ended'], '/local/tm_certification/admin/sessions.php', ['status' => 'ended', 'stats' => 1]],
        ];
        $iconfor = [
            'dash_admin_students_total' => 'default',
            'dash_admin_students_new' => 'default',
            'dash_admin_instructors' => 'instructors',
            'dash_admin_instructors_new' => 'instructors',
            'dash_admin_instructors_expiring' => 'instructors',
            'dash_admin_instructors_expired' => 'instructors',
            'dash_admin_instructors_active' => 'instructors',
            'dash_admin_instructors_inactive' => 'instructors',
            'dash_admin_venues' => 'venue',
            'dash_admin_venues_new' => 'venue',
            'dash_admin_venues_active' => 'venue',
            'dash_admin_venues_inactive' => 'venue',
            'dash_admin_sessions_open' => 'sessions',
            'dash_admin_sessions_ended' => 'sessions',
        ];
        $out = \html_writer::tag('h3', get_string('dash_admin_heading', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
        if (($filter['tots'] ?? null) !== null
                && ((int)($admin['students_unknown'] ?? 0) + (int)($admin['instructors_unknown'] ?? 0)
                    + (int)($admin['venues_unknown'] ?? 0)) > 0) {
            $out .= \html_writer::div(get_string('dash_admin_asof_limit', 'local_tm_certification'), 'text-muted');
        }
        $out .= \html_writer::start_div('aicc-stat-grid');
        foreach ($cards as $card) {
            $params = array_merge($period, $card[3]);
            $icon = $iconfor[$card[0]] ?? 'default';
            $inner = \html_writer::div(self::shell_nav_icon_svg($icon), 'aicc-stat-card__icon')
                . \html_writer::div(get_string($card[0], 'local_tm_certification'), 'aicc-stat-card__label')
                . \html_writer::div(self::render_stat_number((string)$card[1]), 'aicc-stat-card__value');
            if ($card[0] === 'dash_admin_instructors_expiring') {
                $inner .= \html_writer::div(
                    get_string('dash_admin_expiring_card_note', 'local_tm_certification'),
                    'aicc-stat-card__note'
                );
            }
            $out .= \html_writer::link(new \moodle_url($card[2], $params), $inner, [
                'class' => 'aicc-panel aicc-stat-card aicc-stat-card--clickable',
            ]);
        }
        $out .= \html_writer::end_div();

        $labels = session_manager::level_options();
        $out .= \html_writer::start_div('aicc-stat-charts aicc-admin-breakdown');
        $out .= \html_writer::start_div('aicc-panel aicc-stat-panel');
        $out .= \html_writer::tag('h3', get_string('dash_admin_sessions_by_level', 'local_tm_certification'), [
            'class' => 'aicc-panel__title',
        ]);
        $out .= \html_writer::start_tag('ul', ['class' => 'aicc-stat-levels']);
        foreach ($admin['sessions_by_level'] as $code => $count) {
            $out .= \html_writer::start_tag('li');
            $out .= \html_writer::span(s($labels[$code] ?? $code), 'aicc-stat-levels__name');
            $out .= \html_writer::span((string)(int)$count, 'aicc-stat-levels__value');
            $out .= \html_writer::end_tag('li');
        }
        $out .= \html_writer::end_tag('ul');
        $out .= \html_writer::end_div();
        if (!empty($admin['cities'])) {
            $out .= \html_writer::start_div('aicc-panel aicc-stat-panel');
            $out .= \html_writer::tag('h3', get_string('dash_admin_venues_by_city', 'local_tm_certification'), [
                'class' => 'aicc-panel__title',
            ]);
            $out .= \html_writer::start_tag('ul', ['class' => 'aicc-stat-levels']);
            foreach ($admin['cities'] as $city => $count) {
                $out .= \html_writer::start_tag('li');
                $out .= \html_writer::span(s($city), 'aicc-stat-levels__name');
                $out .= \html_writer::span((string)(int)$count, 'aicc-stat-levels__value');
                $out .= \html_writer::end_tag('li');
            }
            $out .= \html_writer::end_tag('ul');
            $out .= \html_writer::end_div();
        }
        $out .= \html_writer::end_div();
        return $out;
    }

    /**
     * Independent instructor-certification outcome cards. Advanced has no class sessions.
     *
     * @param array $filter
     * @return string
     */
    private static function render_instructor_cert_stat_cards(array $filter): string {
        require_once(__DIR__ . '/instructor_cert_stats.php');
        $stats = instructor_cert_stats::summary($filter['fromts'] ?? null, $filter['tots'] ?? null);
        $cards = [
            ['dash_instcert_basic_sessions', (int)$stats['basic_sessions'], 'sessions'],
            ['dash_instcert_intermediate_sessions', (int)$stats['intermediate_sessions'], 'sessions'],
            ['dash_instcert_basic_passed', (int)$stats['basic_passed'], 'cert'],
            ['dash_instcert_intermediate_passed', (int)$stats['intermediate_passed'], 'cert'],
            ['dash_instcert_advanced_passed', (int)$stats['advanced_passed'], 'cert'],
        ];
        $out = \html_writer::tag('h3', get_string('dash_instcert_heading', 'local_tm_certification'), [
            'class' => 'aicc-panel__title',
        ]);
        $out .= \html_writer::div(get_string('dash_instcert_note', 'local_tm_certification'), 'text-muted');
        $out .= \html_writer::start_div('aicc-stat-grid');
        foreach ($cards as $card) {
            $inner = \html_writer::div(self::shell_nav_icon_svg($card[2]), 'aicc-stat-card__icon')
                . \html_writer::div(get_string($card[0], 'local_tm_certification'), 'aicc-stat-card__label')
                . \html_writer::div(self::render_stat_number((string)$card[1]), 'aicc-stat-card__value');
            $out .= \html_writer::div($inner, 'aicc-panel aicc-stat-card');
        }
        $out .= \html_writer::end_div();
        return $out;
    }

    /**
     * Instructor home: site-wide R02 stats. No raw-data cards and no Excel.
     * Personal management of own sessions remains on my_courses.php.
     */
    private static function render_dashboard_instruct_stats(int $userid): string {
        require_once(__DIR__ . '/r02_stats.php');
        require_once(__DIR__ . '/dashboard_date_filter.php');
        require_once(__DIR__ . '/session_manager.php');

        $filter = dashboard_date_filter::from_request();
        $filter['stat'] = '';
        $baseurl = self::dashboard_filter_url();
        $out = dashboard_date_filter::render_form($baseurl, $filter);
        $stats = r02_stats::summary(0, $filter['fromts'], $filter['tots'], true);
        $out .= self::render_r02_stat_cards($stats, $filter, $baseurl, false, []);
        if ((int)$stats['sessions'] === 0 && (int)$stats['attempts'] === 0) {
            $out .= self::render_empty_state(get_string('dash_stat_empty', 'local_tm_certification'));
        } else {
            $out .= \html_writer::start_div('aicc-stat-charts');
            $out .= self::render_stat_monthly($stats['monthly']);
            $out .= self::render_stat_levels($stats['levels']);
            $out .= \html_writer::end_div();
        }
        $out .= self::render_dashboard_site_sessions('instruct', $userid, $filter, $baseurl);
        return $out;
    }

    /**
     * Shared R02 cards. $clickable enables personal raw-data links.
     *
     * @param array $stats
     * @param array $filter
     * @param \moodle_url $baseurl
     * @param bool $clickable
     * @param array $hidden
     * @return string
     */
    public static function render_r02_stat_cards(
        array $stats,
        array $filter,
        \moodle_url $baseurl,
        $clickable,
        array $hidden = [],
        $periodlabels = false
    ): string {
        $periodall = (($filter['fromts'] ?? null) === null && ($filter['tots'] ?? null) === null);
        $ratekey = $periodall ? 'dash_stat_rate' : 'dash_stat_rate_period';
        $sessionkey = 'dash_stat_sessions';
        $attemptkey = 'dash_stat_attempts';
        $passedkey = 'dash_stat_passed';
        // Period views must not keep the all-history "cumulative" wording.
        if ($periodlabels || !$periodall) {
            $sessionkey = 'dash_stat_sessions_scope';
            $attemptkey = 'dash_stat_attempts_scope';
            $passedkey = 'dash_stat_passed_scope';
            if ($periodlabels) {
                $ratekey = 'dash_stat_rate_scope';
            }
        }
        $cards = [
            ['metric' => 'sessions', 'key' => $sessionkey, 'icon' => 'sessions',
                'value' => (string)(int)$stats['sessions']],
            ['metric' => 'attempts', 'key' => $attemptkey, 'icon' => 'materials',
                'value' => (string)(int)$stats['attempts']],
            ['metric' => 'passed', 'key' => $passedkey, 'icon' => 'cert',
                'value' => (string)(int)$stats['passed']],
            ['metric' => 'rate', 'key' => $ratekey, 'icon' => 'assess',
                'value' => self::format_stat_rate($stats['rate'])],
        ];
        $out = \html_writer::start_div('aicc-stat-grid');
        foreach ($cards as $card) {
            $inner = \html_writer::div(self::shell_nav_icon_svg((string)$card['icon']), 'aicc-stat-card__icon')
                . \html_writer::div(get_string($card['key'], 'local_tm_certification'), 'aicc-stat-card__label')
                . \html_writer::div(self::render_stat_number((string)$card['value']), 'aicc-stat-card__value');
            if ($card['metric'] === 'rate') {
                $inner .= \html_writer::div(
                    get_string('dash_stat_rate_note', 'local_tm_certification'),
                    'aicc-stat-card__note'
                );
            }
            if ($clickable) {
                $params = array_merge($hidden, dashboard_date_filter::url_params($filter, false), [
                    dashboard_date_filter::PARAM_STAT => $card['metric'],
                ]);
                $cardurl = new \moodle_url($baseurl, $params);
                $active = (($filter['stat'] ?? '') === $card['metric']) ? ' is-active' : '';
                $inner .= \html_writer::div(get_string('dash_stat_click_hint', 'local_tm_certification'),
                    'aicc-stat-card__hint');
                $out .= \html_writer::link($cardurl, $inner, [
                    'class' => 'aicc-panel aicc-stat-card aicc-stat-card--clickable' . $active,
                    'aria-label' => get_string('dash_stat_open_detail', 'local_tm_certification',
                        get_string($card['key'], 'local_tm_certification')),
                ]);
            } else {
                $out .= \html_writer::div($inner, 'aicc-panel aicc-stat-card');
            }
        }
        $out .= \html_writer::end_div();
        return $out;
    }

    /**
     * @param array $monthly
     * @return string
     */
    public static function render_r02_monthly(array $monthly): string {
        return self::render_stat_monthly($monthly);
    }

    /**
     * @param array $levels
     * @return string
     */
    public static function render_r02_levels(array $levels): string {
        return self::render_stat_levels($levels);
    }

    /**
     * @param string $metric
     * @param array $rows
     * @param array $filter
     * @param \moodle_url $baseurl
     * @param array $hidden
     * @return string
     */
    public static function render_r02_detail(
        string $metric,
        array $rows,
        array $filter,
        \moodle_url $baseurl,
        array $hidden = []
    ): string {
        return self::render_instructor_stat_detail($metric, $rows, $filter, $baseurl, $hidden);
    }

    /**
     * @param string $metric
     * @param array $rows
     * @param array $filter
     * @param \moodle_url $baseurl
     * @return string
     */
    private static function render_instructor_stat_detail(
        string $metric,
        array $rows,
        array $filter,
        \moodle_url $baseurl,
        array $hidden = []
    ): string {
        require_once(__DIR__ . '/session_manager.php');
        $titles = [
            'sessions' => 'dash_stat_detail_sessions',
            'attempts' => 'dash_stat_detail_attempts',
            'passed' => 'dash_stat_detail_passed',
            'rate' => 'dash_stat_detail_rate',
        ];
        $titlekey = $titles[$metric] ?? 'dash_stat_detail_attempts';
        $close = new \moodle_url($baseurl, array_merge($hidden, dashboard_date_filter::url_params($filter, false)));

        $out = \html_writer::start_div('tm-cert-panel aicc-panel aicc-stat-detail', [
            'id' => 'aicc-stat-detail',
        ]);
        $out .= \html_writer::start_div('tm-cert-ph aicc-panel__head');
        $out .= \html_writer::tag('h3', get_string($titlekey, 'local_tm_certification'));
        $out .= \html_writer::link(
            $close,
            get_string('dash_stat_detail_close', 'local_tm_certification'),
            ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
        );
        $out .= \html_writer::end_div();

        if (empty($rows)) {
            $out .= self::render_empty_state(get_string('dash_stat_detail_empty', 'local_tm_certification'));
            $out .= \html_writer::end_div();
            return $out;
        }

        $levels = session_manager::level_options();
        $table = new \html_table();
        $table->attributes['class'] = 'aicc-table';
        if ($metric === 'sessions') {
            $table->head = [
                get_string('session_name', 'local_tm_certification'),
                get_string('session_level', 'local_tm_certification'),
                get_string('session_time', 'local_tm_certification'),
            ];
            foreach ($rows as $row) {
                $table->data[] = [
                    s((string)$row['name']),
                    s($levels[$row['certlevel']] ?? (string)$row['certlevel']),
                    userdate((int)$row['starttime'], get_string('strftimedatetimeshort', 'langconfig')),
                ];
            }
        } else {
            $table->head = [
                get_string('fullname'),
                get_string('session_name', 'local_tm_certification'),
                get_string('session_level', 'local_tm_certification'),
                get_string('session_time', 'local_tm_certification'),
                get_string('dash_stat_detail_result', 'local_tm_certification'),
            ];
            foreach ($rows as $row) {
                $resultmap = [
                    'pass' => 'dash_stat_result_pass',
                    'fail' => 'dash_stat_result_fail',
                    'pending' => 'dash_stat_result_pending',
                ];
                $result = isset($row['result']) ? (string)$row['result'] : 'pending';
                if ($metric === 'rate') {
                    if (!empty($row['ever_passed'])) {
                        $result = 'pass';
                    } else if (!empty($row['has_fail'])) {
                        $result = 'fail';
                    } else {
                        $result = 'pending';
                    }
                }
                $rkey = $resultmap[$result] ?? 'dash_stat_result_pending';
                $resultlabel = get_string($rkey, 'local_tm_certification');
                $when = isset($row['starttime']) ? (int)$row['starttime'] : 0;
                $table->data[] = [
                    s((string)($row['fullname'] ?? '')),
                    s((string)($row['sessionname'] ?? '')),
                    s($levels[$row['certlevel']] ?? (string)$row['certlevel']),
                    $when > 0 ? userdate($when, get_string('strftimedatetimeshort', 'langconfig')) : '—',
                    s($resultlabel),
                ];
            }
        }
        $out .= self::render_data_table($table);
        $out .= \html_writer::end_div();
        return $out;
    }

    /**
     * Site-wide session list for instructor / examinee dashboards (R06).
     * Visibility only — manage actions stay scoped to own sessions / enrolments.
     *
     * @param string $view instruct|examinee|manage
     * @param int $userid
     * @param array $filter
     * @param \moodle_url $baseurl
     * @return string
     */
    private static function render_dashboard_site_sessions(
        string $view,
        int $userid,
        array $filter,
        \moodle_url $baseurl
    ): string {
        require_once(__DIR__ . '/session_manager.php');
        require_once(__DIR__ . '/enrolment_manager.php');

        $filters = [];
        if ($filter['fromts'] !== null) {
            $filters['from'] = (int)$filter['fromts'];
        }
        if ($filter['tots'] !== null) {
            $filters['to'] = (int)$filter['tots'];
        }
        $sessions = session_manager::get_sessions($filters);
        // Newest first for browsing the full catalogue.
        usort($sessions, static function ($a, $b): int {
            $cmp = ((int)$b->starttime <=> (int)$a->starttime);
            return $cmp !== 0 ? $cmp : ((int)$b->id <=> (int)$a->id);
        });

        $enrolled = [];
        if ($view === 'examinee') {
            foreach (enrolment_manager::get_examinee_sessions($userid) as $mine) {
                $enrolled[(int)$mine->id] = $mine;
            }
        }

        // R14: examinee embeds date filter under section title (instructor keeps top-level filter).
        $panelmods = 'tm-cert-panel aicc-panel aicc-panel--site-sessions';
        if ($view === 'examinee') {
            $panelmods .= ' aicc-panel--examinee-sessions';
        }
        $out = \html_writer::start_div($panelmods);
        $out .= \html_writer::start_div('tm-cert-ph aicc-panel__head');
        $out .= \html_writer::tag('h3', get_string('dash_section_all_sessions', 'local_tm_certification'));
        $out .= \html_writer::end_div();
        if ($view === 'examinee') {
            require_once(__DIR__ . '/dashboard_date_filter.php');
            $out .= dashboard_date_filter::render_form($baseurl, $filter);
        }
        if (empty($sessions)) {
            $out .= self::render_empty_state(get_string('dash_empty_sessions', 'local_tm_certification'));
        } else {
            $out .= \html_writer::start_div('tm-cert-pb');
            foreach ($sessions as $s) {
                if ($view === 'manage') {
                    $out .= self::render_manage_session_row($s, 'manage');
                } else if ($view === 'instruct') {
                    $out .= self::render_manage_session_row($s, 'instruct', $userid);
                } else {
                    $sid = (int)$s->id;
                    if (isset($enrolled[$sid])) {
                        $row = $enrolled[$sid];
                    } else {
                        $row = self::hydrate_session_instructor($s);
                        $row->enrolid = 0;
                        $row->_not_enrolled = true;
                    }
                    $out .= self::render_examinee_session_row($row);
                }
            }
            $out .= \html_writer::end_div();
        }
        $out .= \html_writer::end_div();
        return $out;
    }

    /**
     * @param \stdClass $s
     * @return \stdClass
     */
    private static function hydrate_session_instructor(\stdClass $s): \stdClass {
        global $DB;
        if (!empty($s->instructor) || empty($s->instructorid)) {
            return $s;
        }
        $u = $DB->get_record('user', ['id' => (int)$s->instructorid, 'deleted' => 0],
            'id,firstname,lastname,middlename,alternatename,firstnamephonetic,lastnamephonetic');
        $s->instructor = $u ? $u : null;
        return $s;
    }

    /**
     * Render a non-critical Dashboard stat value with separated accessibility truth
     * and progressive-enhancement count-up visual layer (#3).
     *
     * @param string $value
     * @return string
     */
    private static function render_stat_number(string $value): string {
        $safe = s($value);
        if (!preg_match('/^[0-9,]+(?:\.[0-9]+)?%?$/', $value)) {
            return $safe;
        }
        $sr = \html_writer::span($safe, 'accesshide aicc-countup-sr');
        $vis = \html_writer::span($safe, 'aicc-countup-vis', [
            'aria-hidden' => 'true',
            'data-aicc-countup' => '1',
            'data-target' => $value,
        ]);
        return $sr . $vis;
    }

    /**
     * @param float|null $rate
     * @return string
     */
    private static function format_stat_rate($rate): string {
        if ($rate === null) {
            return get_string('dash_stat_rate_na', 'local_tm_certification');
        }
        return format_float(((float)$rate) * 100, 1) . '%';
    }

    /**
     * @param array $monthly
     * @return string
     */
    private static function render_stat_monthly(array $monthly): string {
        $max = 1;
        foreach ($monthly as $row) {
            $max = max($max, (int)$row['attempts']);
        }
        $preview = 5;
        $count = count($monthly);
        $foldable = $count > $preview;
        static $foldseq = 0;
        $foldseq++;
        $moreid = 'aicc-stat-monthly-more-' . $foldseq;
        $morelabel = get_string('dash_stat_monthly_more', 'local_tm_certification');
        $collapselabel = get_string('dash_stat_monthly_collapse', 'local_tm_certification');

        $panelclass = 'aicc-panel aicc-stat-panel aicc-stat-monthly';
        if ($foldable) {
            $panelclass .= ' is-foldable';
        }
        $out = \html_writer::start_div($panelclass, [
            'data-aicc-monthly-fold' => $foldable ? '1' : '0',
            'data-preview' => (string)$preview,
        ]);
        $out .= \html_writer::tag('h3', get_string('dash_stat_monthly', 'local_tm_certification'), [
            'class' => 'aicc-panel__title',
        ]);
        $out .= \html_writer::start_div('aicc-stat-bars aicc-stat-monthly__preview');
        $index = 0;
        foreach ($monthly as $row) {
            if ($index >= $preview) {
                break;
            }
            $out .= self::render_stat_monthly_bar($row, $max, false);
            $index++;
        }
        $out .= \html_writer::end_div();

        if ($foldable) {
            $out .= \html_writer::start_div('aicc-stat-monthly__more', [
                'id' => $moreid,
                'aria-hidden' => 'true',
            ]);
            $out .= \html_writer::start_div('aicc-stat-monthly__more-inner');
            $out .= \html_writer::start_div('aicc-stat-bars');
            $index = 0;
            foreach ($monthly as $row) {
                if ($index >= $preview) {
                    $out .= self::render_stat_monthly_bar($row, $max, true);
                }
                $index++;
            }
            $out .= \html_writer::end_div();
            $out .= \html_writer::end_div();
            $out .= \html_writer::end_div();

            $chevron = '<svg class="aicc-stat-monthly__chevron" width="14" height="14" viewBox="0 0 16 16"'
                . ' aria-hidden="true" focusable="false">'
                . '<path d="M4 6.2L8 10.2 12 6.2" fill="none" stroke="currentColor" stroke-width="1.8"'
                . ' stroke-linecap="round" stroke-linejoin="round"/></svg>';
            $out .= \html_writer::start_div('aicc-stat-monthly__footer');
            $out .= \html_writer::tag(
                'button',
                \html_writer::span($morelabel, 'aicc-stat-monthly__toggle-label') . $chevron,
                [
                    'type' => 'button',
                    'class' => 'aicc-stat-monthly__toggle',
                    'aria-expanded' => 'false',
                    'aria-controls' => $moreid,
                    'data-label-more' => $morelabel,
                    'data-label-collapse' => $collapselabel,
                ]
            );
            $out .= \html_writer::end_div();
        }
        $out .= \html_writer::end_div();
        return $out;
    }

    /**
     * One monthly bar. Width is computed from the full series max, not the preview slice.
     *
     * @param array $row
     * @param int $max
     * @param bool $extra
     * @return string
     */
    private static function render_stat_monthly_bar(array $row, $max, $extra): string {
        $label = sprintf('%04d-%02d', (int)$row['year'], (int)$row['month']);
        $width = (int)round(((int)$row['attempts'] / max(1, (int)$max)) * 100);
        $class = 'aicc-stat-bar' . ($extra ? ' aicc-stat-bar--extra' : '');
        $out = \html_writer::start_div($class);
        $out .= \html_writer::div(s($label), 'aicc-stat-bar__label');
        $out .= \html_writer::div(
            \html_writer::span('', 'aicc-stat-bar__fill', ['style' => 'width:' . $width . '%']),
            'aicc-stat-bar__track'
        );
        $out .= \html_writer::div(
            s((string)(int)$row['attempts']),
            'aicc-stat-bar__meta'
        );
        $out .= \html_writer::end_div();
        return $out;
    }

    /**
     * @param array $levels
     * @return string
     */
    private static function render_stat_levels(array $levels): string {
        require_once(__DIR__ . '/session_manager.php');
        $names = session_manager::level_options();
        $order = array_keys($names);
        uksort($levels, function ($a, $b) use ($order) {
            $ia = array_search($a, $order, true);
            $ib = array_search($b, $order, true);
            $ia = $ia === false ? 99 : $ia;
            $ib = $ib === false ? 99 : $ib;
            if ($ia === $ib) {
                return strcmp((string)$a, (string)$b);
            }
            return $ia <=> $ib;
        });
        $out = \html_writer::start_div('aicc-panel aicc-stat-panel');
        $out .= \html_writer::tag('h3', get_string('dash_stat_levels', 'local_tm_certification'), [
            'class' => 'aicc-panel__title',
        ]);
        $out .= \html_writer::start_tag('ul', ['class' => 'aicc-stat-levels']);
        foreach ($levels as $code => $row) {
            $label = $names[$code] ?? (string)$code;
            $out .= \html_writer::start_tag('li');
            $out .= \html_writer::span(s($label), 'aicc-stat-levels__name');
            $ratenum = array_key_exists('ratepassed', $row) ? (int)$row['ratepassed'] : (int)$row['passed'];
            $out .= \html_writer::span(
                s((string)$ratenum . '/' . (string)(int)$row['attempts']
                    . ' · ' . self::format_stat_rate($row['rate'])),
                'aicc-stat-levels__value'
            );
            $out .= \html_writer::end_tag('li');
        }
        $out .= \html_writer::end_tag('ul');
        $out .= \html_writer::end_div();
        return $out;
    }

    private static function render_dashboard_examinee_panels(int $userid): string {
        require_once(__DIR__ . '/dashboard_date_filter.php');
        $filter = dashboard_date_filter::from_request();
        $baseurl = self::dashboard_filter_url();
        // R14: date filter lives inside「所有檢定場次」 (not above certificates).
        // Parent home panel wraps this in .aicc-dash-stack for unified gap.
        return self::render_dashboard_site_sessions('examinee', $userid, $filter, $baseurl);
    }

    /**
     * Session row for manage / instruct dashboards.
     *
     * @param \stdClass $s
     * @param string $view
     * @param int|null $actorid When set on instruct view, assigned/created sessions get manage ops.
     */
    private static function render_manage_session_row(\stdClass $s, string $view, $actorid = null): string {
        global $USER;
        $when = session_manager::format_period((int)$s->starttime, (int)$s->endtime);
        $venue = self::format_venue($s);
        require_once(__DIR__ . '/enrolment_manager.php');
        $people = get_string('dash_session_people', 'local_tm_certification',
            session_manager::count_enrols((int)$s->id, enrolment_manager::ENROL_APPROVED));
        $levels = session_manager::level_options();
        $levellabel = $levels[$s->certlevel] ?? (string)$s->certlevel;
        $s = self::hydrate_session_instructor($s);
        $instructorlabel = !empty($s->instructor) ? fullname($s->instructor) : '';
        $subparts = array_filter([
            $when,
            s($levellabel),
            $instructorlabel !== '' ? s($instructorlabel) : null,
            $venue !== '' ? s($venue) : null,
            $people,
        ]);
        $sub = implode(' · ', $subparts) . ' · ' . self::session_status_pill($s);

        $ended = session_manager::is_ended($s);
        $ops = \html_writer::start_div('tm-cert-ops');
        $canmanage = ($view === 'manage');
        if ($view === 'instruct') {
            $actor = $actorid !== null ? (int)$actorid : (int)$USER->id;
            // Site catalogue: ops only for assigned or created sessions (not every unassigned row).
            $canmanage = session_manager::instructor_owns_session($s, $actor);
        }
        if ($canmanage) {
            if (!$ended) {
                $ops .= \html_writer::link(
                    new \moodle_url('/local/tm_certification/admin/enrol.php', ['sessionid' => $s->id]),
                    get_string('dash_action_temp_enrol', 'local_tm_certification'),
                    ['class' => 'aicc-btn aicc-btn--warn aicc-btn--sm']
                );
            }
            $ops .= \html_writer::link(
                new \moodle_url('/local/tm_certification/admin/roster.php', ['sessionid' => $s->id]),
                get_string('dash_action_roster', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
            );
            $scoreclass = ($view === 'instruct')
                ? 'aicc-btn aicc-btn--primary aicc-btn--sm'
                : 'aicc-btn aicc-btn--ghost aicc-btn--sm';
            $ops .= \html_writer::link(
                new \moodle_url('/local/tm_certification/admin/practical_scores.php', ['sessionid' => $s->id]),
                get_string('dash_action_practical', 'local_tm_certification'),
                ['class' => $scoreclass]
            );
        }
        $ops .= \html_writer::end_div();

        $html = \html_writer::start_div('tm-cert-row aicc-data-row aicc-session-card');
        $html .= \html_writer::start_div();
        $html .= \html_writer::div(format_string($s->name), 'tm-cert-row-name');
        $html .= \html_writer::div($sub, 'tm-cert-row-sub');
        $html .= \html_writer::end_div();
        $html .= $ops;
        $html .= \html_writer::end_div();
        return $html;
    }

    private static function render_examinee_session_row(\stdClass $s): string {
        $when = userdate((int)$s->starttime, get_string('strftimedatetimeshort', 'langconfig'));
        $venue = self::format_venue($s);
        $instructorlabel = '';
        if (!empty($s->instructor)) {
            $instructorlabel = get_string('examinee_session_instructor', 'local_tm_certification',
                fullname($s->instructor));
        }
        $subparts = array_filter([
            $when,
            $venue !== '' ? s($venue) : null,
            $instructorlabel !== '' ? s($instructorlabel) : null,
        ]);
        $sub = implode(' · ', $subparts) . ' · ' . self::session_status_pill($s);

        $notenrolled = !empty($s->_not_enrolled);
        if ($notenrolled) {
            $opshtml = '';
            $hint = get_string('dash_session_view_only', 'local_tm_certification');
        } else {
            [$opshtml, $hint] = self::examinee_session_actions($s);
        }
        $ops = \html_writer::start_div('tm-cert-ops') . $opshtml . \html_writer::end_div();

        $html = \html_writer::start_div('tm-cert-row aicc-data-row aicc-session-card');
        $html .= \html_writer::start_div();
        $html .= \html_writer::div(format_string($s->name), 'tm-cert-row-name');
        $html .= \html_writer::div($sub, 'tm-cert-row-sub');
        if ($hint !== '') {
            $html .= \html_writer::div(s($hint), 'tm-cert-row-sub tm-cert-muted');
        }
        $html .= \html_writer::end_div();
        $html .= $ops;
        $html .= \html_writer::end_div();
        return $html;
    }

    /**
     * Dashboard "My certificates" gallery — issued exam certs only.
     * Returns empty string when disabled or user has zero issued certificates
     * (no placeholder / no empty-state chrome).
     */
    public static function render_my_certificates_gallery(int $userid): string {
        try {
            require_once(__DIR__ . '/certificate_thumbnail_service.php');
            require_once(__DIR__ . '/session_manager.php');

            if ($userid <= 0 || !certificate_thumbnail_service::gallery_enabled()) {
                return '';
            }
            $issued = certificate_thumbnail_service::get_issued_for_user($userid);
            if (empty($issued)) {
                return '';
            }

            $levels = session_manager::level_options();
            $width = certificate_thumbnail_service::thumb_width();

            $out = \html_writer::start_div('aicc-cert-gallery', [
                'aria-label' => get_string('dash_certs_gallery_label', 'local_tm_certification'),
            ]);
            $out .= \html_writer::div(get_string('dash_certs_gallery_heading', 'local_tm_certification'),
                'tm-cert-home-section-label aicc-cert-gallery__heading');
            $out .= \html_writer::start_div('aicc-cert-gallery__grid');

            foreach ($issued as $row) {
                $issueid = (int)($row->issueid ?? 0);
                $levellabel = $levels[(string)($row->certlevel ?? '')] ?? (string)($row->certlevel ?? '');
                $issuedate = !empty($row->timecreated)
                    ? userdate((int)$row->timecreated, get_string('strftimedatefullshort', 'langconfig'))
                    : '';

                $thumbhtml = '';
                try {
                    $file = certificate_thumbnail_service::ensure_thumbnail($row, $width);
                } catch (\Throwable $e) {
                    $file = null;
                }
                if ($file) {
                    $src = certificate_thumbnail_service::pluginfile_url($file)->out(false);
                    $thumbhtml = \html_writer::empty_tag('img', [
                        'src' => $src,
                        'alt' => get_string('dash_certs_thumb_alt', 'local_tm_certification', $levellabel),
                        'class' => 'aicc-cert-gallery__img',
                        'loading' => 'lazy',
                    ]);
                } else {
                    // No fake certificate art — reserved aspect box only when rasterizer/cache fails.
                    $thumbhtml = \html_writer::div('', 'aicc-cert-gallery__img-fallback', [
                        'aria-hidden' => 'true',
                    ]);
                }

                $meta = \html_writer::div(s($levellabel), 'aicc-cert-gallery__level')
                    . ($issuedate !== ''
                        ? \html_writer::div(s($issuedate), 'aicc-cert-gallery__date')
                        : '');

                $cardinner = \html_writer::div($thumbhtml, 'aicc-cert-gallery__media')
                    . \html_writer::div($meta, 'aicc-cert-gallery__meta');

                // R10: open this certificate's PDF inline in a new tab (not My certificates list).
                $pdfurl = new \moodle_url('/local/tm_certification/cert_view.php', [
                    'issueid' => $issueid,
                ]);
                $out .= \html_writer::link($pdfurl, $cardinner, [
                    'class' => 'aicc-cert-gallery__card',
                    'title' => get_string('dash_certs_open_pdf', 'local_tm_certification'),
                    'target' => '_blank',
                    'rel' => 'noopener noreferrer',
                ]);
            }

            $out .= \html_writer::end_div();
            $out .= \html_writer::end_div();
            return $out;
        } catch (\Throwable $e) {
            debugging('render_my_certificates_gallery: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return '';
        }
    }

    /**
     * Split examinee sessions into open (soonest first) and ended (newest first).
     *
     * @param \stdClass[] $sessions
     * @return array{0:\stdClass[],1:\stdClass[]}
     */
    public static function partition_examinee_sessions(array $sessions): array {
        require_once(__DIR__ . '/session_manager.php');
        $open = [];
        $ended = [];
        foreach ($sessions as $s) {
            if (session_manager::is_ended($s)) {
                $ended[] = $s;
            } else {
                $open[] = $s;
            }
        }
        usort($open, static function ($a, $b): int {
            $cmp = ((int)$a->starttime <=> (int)$b->starttime);
            return $cmp !== 0 ? $cmp : ((int)$a->id <=> (int)$b->id);
        });
        usort($ended, static function ($a, $b): int {
            $cmp = ((int)$b->starttime <=> (int)$a->starttime);
            return $cmp !== 0 ? $cmp : ((int)$b->id <=> (int)$a->id);
        });
        return [$open, $ended];
    }

    /**
     * Action buttons for an examinee session row (home or full dashboard).
     *
     * @return array{0:string,1:string} [opshtml, hint]
     */
    public static function examinee_session_actions(\stdClass $session): array {
        require_once(__DIR__ . '/session_manager.php');
        require_once(__DIR__ . '/assessment_manager.php');

        if (session_manager::is_ended($session)) {
            $ops = \html_writer::link(
                new \moodle_url('/local/tm_certification/my_result.php', [
                    'sessionid' => (int)$session->id,
                ]),
                get_string('examinee_view_result', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
            );
            return [$ops, ''];
        }

        $btn = assessment_manager::examinee_written_button($session);
        $ops = '';
        $hint = '';
        if (!empty($btn['show'])) {
            if (!empty($btn['enabled']) && !empty($btn['url'])) {
                $ops .= \html_writer::link(
                    $btn['url'],
                    $btn['label'],
                    ['class' => 'aicc-btn aicc-btn--primary aicc-btn--sm']
                );
            } else {
                $ops .= \html_writer::span(
                    $btn['label'],
                    'aicc-btn aicc-btn--ghost aicc-btn--sm is-disabled',
                    [
                        'aria-disabled' => 'true',
                        'title' => (string)($btn['hint'] ?? ''),
                    ]
                );
                $hint = (string)($btn['hint'] ?? '');
            }
        }
        return [$ops, $hint];
    }

    /**
     * @param \stdClass $row session or application with venue fields
     */
    private static function format_venue(\stdClass $row): string {
        if (!empty($row->venuename) || !empty($row->venuecode)) {
            return trim((string)($row->venuecode ?? '') . ' ' . (string)($row->venuename ?? ''));
        }
        if (!empty($row->venue)) {
            return (string)$row->venue;
        }
        return '';
    }

    /**
     * @param array{label:string,mod?:string}|string $badge
     */
    public static function render_pill($badge): string {
        if (is_string($badge)) {
            $label = $badge;
            $mod = '';
        } else {
            $label = (string)($badge['label'] ?? '');
            $mod = (string)($badge['mod'] ?? '');
        }
        $class = 'tm-cert-pill';
        if ($mod !== '') {
            $class .= ' ' . $mod;
        }
        return \html_writer::span(s($label), $class);
    }

    /**
     * Status pill for a session row.
     */
    public static function session_status_pill(\stdClass $session): string {
        require_once(__DIR__ . '/session_manager.php');
        $ended = session_manager::is_ended($session);
        return self::render_pill([
            'label' => session_manager::status_label($session),
            'mod' => $ended ? 'dim' : 'ok',
        ]);
    }

    /**
     * Compact session context for enrol (R11). Reuses aicc-meta-grid; not a large card.
     *
     * @param \stdClass $session Current session being enrolled into
     * @param int $enrolcount Active roster count for this session
     */
    public static function render_enrol_session_summary(\stdClass $session, int $enrolcount): string {
        global $DB;
        require_once(__DIR__ . '/session_manager.php');
        require_once(__DIR__ . '/catalog_manager.php');

        $levels = session_manager::level_options();
        $levellabel = $levels[(string)($session->certlevel ?? '')] ?? (string)($session->certlevel ?? '');
        $when = session_manager::format_period((int)($session->starttime ?? 0), (int)($session->endtime ?? 0));

        $instructorname = get_string('session_instructor_none', 'local_tm_certification');
        $iid = (int)($session->instructorid ?? 0);
        if ($iid > 0) {
            $u = $DB->get_record('user', ['id' => $iid, 'deleted' => 0],
                'id,firstname,lastname,middlename,alternatename,firstnamephonetic,lastnamephonetic');
            if ($u) {
                $instructorname = fullname($u);
            }
        }

        $venue = self::format_venue($session);
        if ($venue === '' && !empty($session->venueid)) {
            $v = catalog_manager::get_venue((int)$session->venueid);
            if ($v) {
                $venue = trim((string)($v->venuecode ?? '') . ' ' . (string)($v->name ?? ''));
            }
        }
        if ($venue === '') {
            $venue = '—';
        }

        $items = [
            [get_string('enrol_meta_sessionid', 'local_tm_certification'), (string)(int)$session->id],
            [get_string('session_level', 'local_tm_certification'), $levellabel],
            [get_string('result_meta_when', 'local_tm_certification'), $when],
            [get_string('result_meta_instructor', 'local_tm_certification'), $instructorname],
            [get_string('result_meta_venue', 'local_tm_certification'), $venue],
            [get_string('session_enrol_count', 'local_tm_certification'),
                get_string('dash_session_people', 'local_tm_certification', $enrolcount)],
        ];

        $html = \html_writer::start_div('aicc-enrol-session-summary');
        $html .= \html_writer::start_div('aicc-meta-grid');
        foreach ($items as $pair) {
            $html .= \html_writer::start_div('aicc-meta-item');
            $html .= \html_writer::div(s($pair[0]), 'aicc-meta-item__label');
            $html .= \html_writer::div(s($pair[1]), 'aicc-meta-item__value');
            $html .= \html_writer::end_div();
        }
        $html .= \html_writer::end_div();
        $html .= \html_writer::end_div();
        return $html;
    }

    /**
     * Active enrolments created since $since (unix time).
     * Cancelled / removed roster rows are excluded.
     */
    public static function count_enrols_since(int $since): int {
        global $DB;
        require_once(__DIR__ . '/enrolment_manager.php');
        return (int)$DB->count_records_select(
            'local_tm_cert_enrols',
            'timecreated >= :since AND status <> :cancelled',
            [
                'since' => $since,
                'cancelled' => enrolment_manager::ENROL_CANCELLED,
            ]
        );
    }
}
