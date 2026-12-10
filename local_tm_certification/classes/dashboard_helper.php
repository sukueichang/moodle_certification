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
     * Product title for dashboard / home-card (same for all roles).
     */
    public static function title_for_view(string $view): string {
        return get_string('dash_product_title', 'local_tm_certification');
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

        if ($view === 'examinee') {
            $items[] = [
                'key' => 'materials',
                'label' => get_string('nav_materials', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/materials.php'),
                'active' => false,
                'group' => 'personal',
                'icon' => 'materials',
            ];
            $items[] = [
                'key' => 'certs',
                'label' => get_string('nav_my_certificates', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/my_certificates.php'),
                'active' => false,
                'group' => 'personal',
                'icon' => 'cert',
            ];
            return self::mark_nav_active($items, $activekey);
        }

        if ($view === 'instruct') {
            $items[] = [
                'key' => 'materials',
                'label' => get_string('nav_materials', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/materials.php'),
                'active' => false,
                'group' => 'personal',
                'icon' => 'materials',
            ];
            require_once(__DIR__ . '/material_catalog.php');
            if (material_catalog::instructor_course_state() === 'ok') {
                $items[] = [
                    'key' => 'instructor_resources',
                    'label' => get_string('nav_instructor_resources', 'local_tm_certification'),
                    'url' => new \moodle_url('/local/tm_certification/materials.php', ['scope' => 'instructor']),
                    'active' => false,
                    'group' => 'personal',
                    'icon' => 'materials',
                ];
            }
            $items[] = [
                'key' => 'apply',
                'label' => get_string('dash_action_apply', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/apply.php'),
                'active' => false,
                'group' => 'personal',
                'icon' => 'apply',
            ];
            $items[] = [
                'key' => 'certs',
                'label' => get_string('nav_my_certificates', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/my_certificates.php'),
                'active' => false,
                'group' => 'personal',
                'icon' => 'cert',
            ];
            if (permissions_manager::user_can_batch_download_certs()) {
                $items[] = [
                    'key' => 'cert_batch',
                    'label' => get_string('dash_action_cert_batch', 'local_tm_certification'),
                    'url' => new \moodle_url('/local/tm_certification/admin/cert_batch_site.php'),
                    'active' => false,
                    'group' => 'certs',
                    'icon' => 'batch',
                ];
            }
            return self::mark_nav_active($items, $activekey);
        }

        $iconmap = [
            'sessions' => 'sessions',
            'applications' => 'apps',
            'venues' => 'venue',
            'instructors' => 'instructors',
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
            $items[] = [
                'key' => $key,
                'label' => get_string((string)$menuitem['labelkey'], 'local_tm_certification'),
                'url' => $menuitem['url'],
                'active' => false,
                'group' => 'ops',
                'icon' => $iconmap[$key] ?? 'default',
            ];
        }
        if (permissions_manager::user_can_batch_download_certs()) {
            $items[] = [
                'key' => 'cert_batch',
                'label' => get_string('dash_action_cert_batch', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/admin/cert_batch_site.php'),
                'active' => false,
                'group' => 'certs',
                'icon' => 'batch',
            ];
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
     * @param array $items
     * @param string $activekey
     * @return array
     */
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
     * Cache-busted URL for dashboard_shell.js (plugin version + filemtime).
     */
    public static function shell_js_url(): \moodle_url {
        $path = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'javascript' . DIRECTORY_SEPARATOR . 'dashboard_shell.js';
        $ver = 0;
        $plugin = new \stdClass();
        include dirname(__DIR__) . DIRECTORY_SEPARATOR . 'version.php';
        if (!empty($plugin->version)) {
            $ver = (int)$plugin->version;
        }
        $mtime = is_readable($path) ? (int)filemtime($path) : 0;
        return new \moodle_url('/local/tm_certification/javascript/dashboard_shell.js', [
            'v' => $ver,
            'm' => $mtime,
        ]);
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
     * Mobile menu control and learner language switch. Hidden for Admin by CSS / view.
     *
     * @param string $controls Shell element id
     */
    public static function shell_header_tools(string $controls): string {
        global $PAGE;
        require_once(__DIR__ . '/permissions_manager.php');
        $menu = \html_writer::tag(
            'button',
            \html_writer::span(get_string('aicc_shell_open_menu', 'local_tm_certification'), 'aicc-shell__menu-label'),
            [
                'type' => 'button',
                'class' => 'aicc-shell__menu-btn',
                'aria-expanded' => 'false',
                'aria-controls' => $controls,
                'onclick' => 'return window.AICC_DASH_SHELL && window.AICC_DASH_SHELL.toggleNav ? window.AICC_DASH_SHELL.toggleNav(this) : false;',
            ]
        );
        $lang = '';
        $view = permissions_manager::resolve_dashboard_view();
        if ($view === 'instruct' || $view === 'examinee') {
            $current = current_language();
            $back = '';
            if (!empty($PAGE->url) && $PAGE->url instanceof \moodle_url) {
                $back = $PAGE->url->out_as_local_url(false);
            }
            $lang .= \html_writer::start_div('aicc-lang-switch', [
                'aria-label' => get_string('aicc_lang_switch', 'local_tm_certification'),
            ]);
            $labels = ['zh_tw' => '繁體中文', 'en' => 'English'];
            foreach ($labels as $code => $label) {
                $url = new \moodle_url('/local/tm_certification/lang_switch.php', [
                    'lang' => $code,
                    'sesskey' => sesskey(),
                    'redirect' => $back,
                ]);
                $lang .= \html_writer::link($url, $label, [
                    'class' => $current === $code ? 'is-active' : '',
                ]);
            }
            $lang .= \html_writer::end_div();
        }
        return \html_writer::div($menu . $lang, 'aicc-shell__tools');
    }

    /**
     * Shared user menu: native Moodle profile, avatar, password, language, logout.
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

        $items = [
            [
                'url' => new \moodle_url('/user/profile.php', ['id' => $userid]),
                'label' => get_string('aicc_user_profile', 'local_tm_certification'),
            ],
            [
                'url' => new \moodle_url('/user/edit.php', ['id' => $userid, 'course' => SITEID]),
                'label' => get_string('aicc_user_avatar', 'local_tm_certification'),
            ],
            [
                'url' => new \moodle_url('/login/change_password.php'),
                'label' => get_string('aicc_user_password', 'local_tm_certification'),
            ],
            [
                'url' => new \moodle_url('/user/language.php'),
                'label' => get_string('aicc_user_language', 'local_tm_certification'),
            ],
            [
                'url' => new \moodle_url('/login/logout.php', ['sesskey' => sesskey()]),
                'label' => get_string('aicc_user_logout', 'local_tm_certification'),
                'mod' => 'logout',
            ],
        ];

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
        $PAGE->requires->css(new \moodle_url('/local/tm_certification/styles_dashboard.css'));
        $PAGE->requires->css(new \moodle_url('/local/tm_certification/styles/student_pages.css'));
        $PAGE->requires->css(new \moodle_url('/local/tm_certification/styles/ops_pages.css'));
        // Versioned URL avoids sticky Moodle/browser JS caches after plugin upgrades.
        $PAGE->requires->js(self::shell_js_url());
        $PAGE->requires->js_init_code(
            'if (window.AICC_DASH_SHELL && typeof window.AICC_DASH_SHELL.refresh === "function") {'
            . ' window.AICC_DASH_SHELL.refresh(); }'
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
        $out .= \html_writer::tag(
            'button',
            \html_writer::span(get_string('aicc_shell_collapse', 'local_tm_certification'), 'aicc-shell__toggle-label'),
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
            $levelstatuses = catalog_manager::get_instructor_levels_status((int)$user->id);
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

            $anyexpired = false;
            $anyvalid = false;
            $earliest = null;
            foreach ($levelstatuses as $st) {
                $status = $st['status'] ?? '';
                if ($status === catalog_manager::INSTR_STATUS_EXPIRED) {
                    $anyexpired = true;
                }
                if ($status === catalog_manager::INSTR_STATUS_VALID) {
                    $anyvalid = true;
                    if (!empty($st['expiresat'])) {
                        if ($earliest === null || (int)$st['expiresat'] < $earliest) {
                            $earliest = (int)$st['expiresat'];
                        }
                    }
                }
            }
            if ($anyexpired) {
                $badges[] = [
                    'label' => get_string('dash_badge_status_expired', 'local_tm_certification'),
                    'mod' => 'bad',
                ];
            } else if ($anyvalid) {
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
            if ($anyexpired) {
                $meta = get_string('cert_renewal_deadline_label', 'local_tm_certification')
                    . get_string('cert_renewal_deadline_urgent', 'local_tm_certification');
                $urgent = true;
            } else if ($earliest) {
                $meta = get_string('cert_renewal_deadline_label', 'local_tm_certification')
                    . get_string('cert_renewal_deadline_until', 'local_tm_certification',
                        userdate($earliest, get_string('strftimedate', 'langconfig')));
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

        $pending = application_manager::get_applications(['status' => application_manager::STATUS_PENDING]);
        $opensessions = session_manager::get_sessions(['status' => session_manager::STATUS_OPEN]);
        $pendingn = count($pending);
        $openn = count($opensessions);

        return [
            'title' => self::title_for_view('manage'),
            'subtitle' => get_string('dash_hello', 'local_tm_certification', $fullname),
            'badges' => [
                [
                    'label' => get_string('dash_badge_kpi_pending', 'local_tm_certification', $pendingn),
                    'mod' => '',
                ],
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
        $out .= \html_writer::tag(
            'button',
            \html_writer::span(get_string('aicc_shell_collapse', 'local_tm_certification'), 'aicc-shell__toggle-label'),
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
        $statusopts = application_manager::status_options();
        $out = '';

        if ($view === 'instruct' || $view === 'examinee') {
            $out .= self::render_my_certificates_gallery($userid);
        }

        $out .= \html_writer::start_div('aicc-actions');
        if ($view === 'manage') {
            $out .= \html_writer::link(
                new \moodle_url('/local/tm_certification/admin/edit_session.php'),
                get_string('dash_action_create_session', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--primary']
            );
            $out .= \html_writer::link(
                new \moodle_url('/local/tm_certification/admin/sessions.php'),
                get_string('dash_action_manage_sessions', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--ghost']
            );
            $out .= \html_writer::link(
                new \moodle_url('/local/tm_certification/admin/review.php'),
                get_string('dash_action_review_apps', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--ghost']
            );
        } else if ($view === 'instruct') {
            $out .= \html_writer::link(
                new \moodle_url('/local/tm_certification/apply.php'),
                get_string('dash_action_apply', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--primary']
            );
        }
        if (permissions_manager::user_can_batch_download_certs()
                && ($view === 'manage' || $view === 'instruct')) {
            $out .= \html_writer::link(
                new \moodle_url('/local/tm_certification/admin/cert_batch_site.php'),
                get_string('dash_action_cert_batch', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--ghost']
            );
        }
        $out .= \html_writer::end_div();

        if ($view === 'manage') {
            $out .= self::render_dashboard_manage_panels($levels);
        } else if ($view === 'instruct') {
            $out .= self::render_dashboard_instruct_panels($userid, $levels, $statusopts);
        } else {
            $out .= self::render_dashboard_examinee_panels($userid);
        }

        return $out;
    }

    /**
     * @param array $levels
     */
    private static function render_dashboard_manage_panels(array $levels): string {
        $pending = application_manager::get_applications(['status' => application_manager::STATUS_PENDING]);
        $opensessions = session_manager::get_sessions();
        $openonly = session_manager::get_sessions(['status' => session_manager::STATUS_OPEN]);
        $weekcount = self::count_enrols_since(time() - (7 * DAYSECS));

        $out = \html_writer::start_div('tm-cert-kpis aicc-kpis');
        $out .= \html_writer::div(
            \html_writer::div((string)count($pending), 'n')
            . \html_writer::div(get_string('dash_kpi_pending', 'local_tm_certification'), 'l'),
            'tm-cert-kpi aicc-kpi'
        );
        $out .= \html_writer::div(
            \html_writer::div((string)count($openonly), 'n')
            . \html_writer::div(get_string('dash_kpi_open', 'local_tm_certification'), 'l'),
            'tm-cert-kpi aicc-kpi'
        );
        $out .= \html_writer::div(
            \html_writer::div((string)$weekcount, 'n')
            . \html_writer::div(get_string('dash_kpi_week', 'local_tm_certification'), 'l'),
            'tm-cert-kpi aicc-kpi'
        );
        $out .= \html_writer::end_div();

        $out .= \html_writer::start_div('tm-cert-panel aicc-panel');
        $out .= \html_writer::start_div('tm-cert-ph aicc-panel__head');
        $out .= \html_writer::tag('h3', get_string('dash_section_pending', 'local_tm_certification'));
        $out .= \html_writer::link(
            new \moodle_url('/local/tm_certification/admin/review.php'),
            get_string('dash_action_review', 'local_tm_certification'),
            ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
        );
        $out .= \html_writer::end_div();
        if (empty($pending)) {
            $out .= self::render_empty_state(get_string('app_empty_list', 'local_tm_certification'));
        } else {
            $out .= \html_writer::start_tag('table', ['class' => 'tm-cert-data']);
            $out .= \html_writer::start_tag('thead');
            $out .= \html_writer::tag('tr',
                \html_writer::tag('th', get_string('app_col_applicant', 'local_tm_certification'))
                . \html_writer::tag('th', get_string('app_col_session', 'local_tm_certification'))
                . \html_writer::tag('th', '')
            );
            $out .= \html_writer::end_tag('thead');
            $out .= \html_writer::start_tag('tbody');
            foreach (array_slice($pending, 0, 8) as $app) {
                $venue = self::format_venue($app);
                $level = $levels[$app->certlevel] ?? $app->certlevel;
                $sessionlabel = '[' . $level . ']' . get_string('session_name_suffix', 'local_tm_certification');
                $when = userdate((int)$app->starttime, get_string('strftimedatetimeshort', 'langconfig'));
                $sub = $when . ($venue !== '' ? ' · ' . s($venue) : '');
                $ops = \html_writer::start_div('tm-cert-ops');
                $ops .= \html_writer::link(
                    new \moodle_url('/local/tm_certification/admin/review.php', [
                        'action' => 'approve',
                        'id' => $app->id,
                    ]),
                    get_string('app_action_approve', 'local_tm_certification'),
                    ['class' => 'aicc-btn aicc-btn--accent aicc-btn--sm']
                );
                $ops .= \html_writer::link(
                    new \moodle_url('/local/tm_certification/admin/review.php', [
                        'action' => 'reject',
                        'id' => $app->id,
                    ]),
                    get_string('app_action_reject', 'local_tm_certification'),
                    ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
                );
                $ops .= \html_writer::end_div();

                $anote = trim((string)($app->applicantnote ?? ''));
                $sessioncell = \html_writer::div(s($sessionlabel), 'tm-cert-row-name')
                    . \html_writer::div($sub, 'tm-cert-row-sub');
                if ($anote !== '') {
                    $sessioncell .= \html_writer::div(
                        get_string('app_applicant_note_short', 'local_tm_certification') . '：' . s($anote),
                        'tm-cert-row-sub'
                    );
                }
                $out .= \html_writer::start_tag('tr');
                $out .= \html_writer::tag('td', fullname($app->applicant));
                $out .= \html_writer::tag('td', $sessioncell);
                $out .= \html_writer::tag('td', $ops);
                $out .= \html_writer::end_tag('tr');
            }
            $out .= \html_writer::end_tag('tbody');
            $out .= \html_writer::end_tag('table');
        }
        $out .= \html_writer::end_div();

        $out .= \html_writer::start_div('tm-cert-panel aicc-panel');
        $out .= \html_writer::start_div('tm-cert-ph aicc-panel__head');
        $out .= \html_writer::tag('h3', get_string('dash_section_sessions_manage', 'local_tm_certification'));
        $out .= \html_writer::end_div();
        if (empty($opensessions)) {
            $out .= self::render_empty_state(get_string('dash_empty_sessions', 'local_tm_certification'));
        } else {
            $out .= \html_writer::start_div('tm-cert-pb');
            foreach (array_slice($opensessions, 0, 12) as $s) {
                $out .= self::render_manage_session_row($s, 'manage');
            }
            $out .= \html_writer::end_div();
        }
        $out .= \html_writer::end_div();

        return $out;
    }

    /**
     * @param array $levels
     * @param array $statusopts
     */
    private static function render_dashboard_instruct_panels(int $userid, array $levels, array $statusopts): string {
        $mysessions = session_manager::get_sessions(['instructorid' => $userid]);
        $myapps = application_manager::get_applications(['applicantid' => $userid]);

        $out = \html_writer::start_div('tm-cert-panel aicc-panel');
        $out .= \html_writer::start_div('tm-cert-ph aicc-panel__head');
        $out .= \html_writer::tag('h3', get_string('dash_section_my_sessions', 'local_tm_certification'));
        $out .= \html_writer::end_div();
        if (empty($mysessions)) {
            $out .= self::render_empty_state(get_string('dash_empty_sessions', 'local_tm_certification'));
        } else {
            $out .= \html_writer::start_div('tm-cert-pb');
            foreach ($mysessions as $s) {
                $out .= self::render_manage_session_row($s, 'instruct');
            }
            $out .= \html_writer::end_div();
        }
        $out .= \html_writer::end_div();

        $out .= \html_writer::start_div('tm-cert-panel aicc-panel');
        $out .= \html_writer::start_div('tm-cert-ph aicc-panel__head');
        $out .= \html_writer::tag('h3', get_string('dash_section_my_applications', 'local_tm_certification'));
        $out .= \html_writer::end_div();
        if (empty($myapps)) {
            $out .= self::render_empty_state(get_string('dash_empty_applications', 'local_tm_certification'));
        } else {
            $out .= \html_writer::start_div('tm-cert-pb');
            foreach (array_slice($myapps, 0, 10) as $app) {
                $venue = self::format_venue($app);
                $level = $levels[$app->certlevel] ?? $app->certlevel;
                $name = '[' . $level . ']' . get_string('session_name_suffix', 'local_tm_certification');
                $when = userdate((int)$app->starttime, get_string('strftimedatetimeshort', 'langconfig'));
                $statuslabel = $statusopts[(int)$app->status] ?? '';
                $subparts = array_filter([
                    $when,
                    $venue !== '' ? s($venue) : null,
                ]);
                $sub = implode(' · ', $subparts) . ' · ' . self::render_pill([
                    'label' => $statuslabel,
                    'mod' => ((int)$app->status === application_manager::STATUS_PENDING) ? '' : 'dim',
                ]);
                $anote = trim((string)($app->applicantnote ?? ''));
                $mnote = trim((string)($app->managernote ?? ''));

                $out .= \html_writer::start_div('tm-cert-row aicc-data-row aicc-session-card');
                $out .= \html_writer::start_div();
                $out .= \html_writer::div(s($name), 'tm-cert-row-name');
                $out .= \html_writer::div($sub, 'tm-cert-row-sub');
                if ($anote !== '') {
                    $out .= \html_writer::div(
                        get_string('app_applicant_note_short', 'local_tm_certification') . '：' . s($anote),
                        'tm-cert-row-sub'
                    );
                }
                if ($mnote !== '') {
                    $out .= \html_writer::div(
                        get_string('app_manager_note_short', 'local_tm_certification') . '：' . s($mnote),
                        'tm-cert-row-sub'
                    );
                }
                $out .= \html_writer::end_div();
                $out .= \html_writer::end_div();
            }
            $out .= \html_writer::end_div();
        }
        $out .= \html_writer::end_div();

        return $out;
    }

    private static function render_dashboard_examinee_panels(int $userid): string {
        $mysessions = enrolment_manager::get_examinee_sessions($userid);
        [$opensessions, $endedsessions] = self::partition_examinee_sessions($mysessions);

        $out = \html_writer::start_div('tm-cert-panel aicc-panel aicc-panel--accent');
        $out .= \html_writer::start_div('tm-cert-ph aicc-panel__head');
        $out .= \html_writer::tag('h3', get_string('dash_section_upcoming_exams', 'local_tm_certification'));
        $out .= \html_writer::end_div();
        if (empty($opensessions)) {
            $out .= self::render_empty_state(get_string('dash_empty_next_exam', 'local_tm_certification'));
        } else {
            $out .= \html_writer::start_div('tm-cert-pb');
            foreach ($opensessions as $s) {
                $out .= self::render_examinee_session_row($s);
            }
            $out .= \html_writer::end_div();
        }
        $out .= \html_writer::end_div();

        $out .= \html_writer::start_div('tm-cert-panel aicc-panel');
        $out .= \html_writer::start_div('tm-cert-ph aicc-panel__head');
        $out .= \html_writer::tag('h3', get_string('dash_section_past_exams', 'local_tm_certification'));
        $out .= \html_writer::end_div();
        if (empty($endedsessions)) {
            $out .= self::render_empty_state(get_string('dash_empty_past_exams', 'local_tm_certification'));
        } else {
            $out .= \html_writer::start_div('tm-cert-pb');
            foreach ($endedsessions as $s) {
                $out .= self::render_examinee_session_row($s);
            }
            $out .= \html_writer::end_div();
        }
        $out .= \html_writer::end_div();

        return $out;
    }

    /**
     * Session row for manage / instruct dashboards.
     */
    private static function render_manage_session_row(\stdClass $s, string $view): string {
        $when = userdate((int)$s->starttime, get_string('strftimedatetimeshort', 'langconfig'));
        $venue = self::format_venue($s);
        $people = get_string('dash_session_people', 'local_tm_certification', session_manager::count_enrols((int)$s->id));
        $subparts = array_filter([$when, $venue !== '' ? s($venue) : null, $people]);
        $sub = implode(' · ', $subparts) . ' · ' . self::session_status_pill($s);

        $ended = session_manager::is_ended($s);
        $ops = \html_writer::start_div('tm-cert-ops');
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
        $scoreclass = ($view === 'instruct') ? 'aicc-btn aicc-btn--primary aicc-btn--sm' : 'aicc-btn aicc-btn--ghost aicc-btn--sm';
        $ops .= \html_writer::link(
            new \moodle_url('/local/tm_certification/admin/practical_scores.php', ['sessionid' => $s->id]),
            get_string('dash_action_practical', 'local_tm_certification'),
            ['class' => $scoreclass]
        );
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

        [$opshtml, $hint] = self::examinee_session_actions($s);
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
            $listurl = new \moodle_url('/local/tm_certification/my_certificates.php');

            $out = \html_writer::start_div('aicc-cert-gallery', [
                'aria-label' => get_string('dash_certs_gallery_label', 'local_tm_certification'),
            ]);
            $out .= \html_writer::div(get_string('dash_certs_gallery_heading', 'local_tm_certification'),
                'tm-cert-home-section-label aicc-cert-gallery__heading');
            $out .= \html_writer::start_div('aicc-cert-gallery__grid');

            foreach ($issued as $row) {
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

                $out .= \html_writer::link($listurl, $cardinner, [
                    'class' => 'aicc-cert-gallery__card',
                    'title' => get_string('dash_certs_open_mine', 'local_tm_certification'),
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
