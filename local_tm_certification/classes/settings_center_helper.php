<?php
/**
 * AICC Settings Center helpers — same plugin config keys as settings.php.
 *
 * Native Moodle admin_settingpage sections remain the canonical registration /
 * validation path. AICC pages read/write the identical local_tm_certification/*
 * config keys (no second storage).
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/permissions_manager.php');
require_once(__DIR__ . '/notification_helper.php');
require_once(__DIR__ . '/course_access_helper.php');
require_once(__DIR__ . '/national_id_backfill.php');
require_once(__DIR__ . '/session_manager.php');

class settings_center_helper {

    public const NATIVE_DASHBOARD = 'local_tm_certification_dashboard';
    public const NATIVE_COURSEMAP = 'local_tm_certification_coursemap';
    public const NATIVE_ROLES = 'local_tm_certification_roles';
    public const NATIVE_NOTIFY = 'local_tm_certification_notify';
    public const NATIVE_ABOUT = 'local_tm_certification_about';

    /**
     * Require site:config (same gate as Moodle admin setting pages).
     */
    public static function require_siteconfig(): \context {
        require_login();
        $context = \context_system::instance();
        require_capability('moodle/site:config', $context);
        return $context;
    }

    public static function native_url(string $section): \moodle_url {
        return new \moodle_url('/admin/settings.php', ['section' => $section]);
    }

    /**
     * Hub cards for U24–U29 + Appearance (discoverability only).
     *
     * @return array<int,array{key:string,title:string,desc:string,url:\moodle_url,native:?\moodle_url}>
     */
    public static function hub_cards(): array {
        return [
            [
                'key' => 'settings_center',
                'title' => get_string('nav_settings_center', 'local_tm_certification'),
                'desc' => get_string('settings_center_intro', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/admin/settings_center.php'),
                'native' => null,
            ],
            [
                'key' => 'appearance',
                'title' => get_string('nav_appearance', 'local_tm_certification'),
                'desc' => get_string('settings_card_appearance_desc', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/admin/appearance.php'),
                'native' => null,
            ],
            [
                'key' => 'dashboard',
                'title' => get_string('setting_dashboard_heading', 'local_tm_certification'),
                'desc' => get_string('settings_card_dashboard_desc', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/admin/settings_dashboard.php'),
                'native' => self::native_url(self::NATIVE_DASHBOARD),
            ],
            [
                'key' => 'coursemap',
                'title' => get_string('setting_coursemap_heading', 'local_tm_certification'),
                'desc' => get_string('settings_card_coursemap_desc', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/admin/settings_coursemap.php'),
                'native' => self::native_url(self::NATIVE_COURSEMAP),
            ],
            [
                'key' => 'roles',
                'title' => get_string('setting_roles_heading', 'local_tm_certification'),
                'desc' => get_string('settings_card_roles_desc', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/admin/settings_roles.php'),
                'native' => self::native_url(self::NATIVE_ROLES),
            ],
            [
                'key' => 'notify',
                'title' => get_string('setting_notify_heading', 'local_tm_certification'),
                'desc' => get_string('settings_card_notify_desc', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/admin/settings_notify.php'),
                'native' => self::native_url(self::NATIVE_NOTIFY),
            ],
            [
                'key' => 'about',
                'title' => get_string('nav_plugin_about', 'local_tm_certification'),
                'desc' => get_string('settings_card_about_desc', 'local_tm_certification'),
                'url' => new \moodle_url('/local/tm_certification/admin/settings_about.php'),
                'native' => self::native_url(self::NATIVE_ABOUT),
            ],
        ];
    }

    /**
     * Banner: shared storage + link to Moodle native settings page.
     */
    public static function render_shared_storage_banner(?\moodle_url $nativeurl = null): string {
        $html = \html_writer::div(
            get_string('settings_shared_storage_hint', 'local_tm_certification'),
            'aicc-panel__intro'
        );
        if ($nativeurl !== null) {
            $html .= \html_writer::div(
                \html_writer::link(
                    $nativeurl,
                    get_string('settings_open_moodle_native', 'local_tm_certification'),
                    ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
                ),
                'aicc-page-actions'
            );
        }
        return $html;
    }

    public static function cfg_bool(string $name, bool $default = true): bool {
        $raw = get_config('local_tm_certification', $name);
        if ($raw === false || $raw === null || $raw === '') {
            return $default;
        }
        return ((int)$raw === 1);
    }

    public static function save_bool(string $name, bool $value): void {
        set_config($name, $value ? 1 : 0, 'local_tm_certification');
    }

    public static function cfg_int(string $name, int $default = 0): int {
        $raw = get_config('local_tm_certification', $name);
        if ($raw === false || $raw === null || $raw === '') {
            return $default;
        }
        return (int)$raw;
    }

    public static function save_int(string $name, int $value): void {
        set_config($name, $value, 'local_tm_certification');
    }

    /**
     * Persist role multiselect as comma-separated ids (admin_setting_configmultiselect format).
     *
     * @param int[] $roleids
     */
    public static function save_roleids(string $name, array $roleids): void {
        $clean = [];
        foreach ($roleids as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $clean[$id] = $id;
            }
        }
        set_config($name, implode(',', array_values($clean)), 'local_tm_certification');
    }

    /**
     * Course options for mapping selects (same shape as settings.php).
     *
     * @return array<int,string>
     */
    public static function course_options(): array {
        global $DB;
        $courses = $DB->get_records_menu('course', null, 'fullname ASC', 'id, fullname', 0, 1000);
        unset($courses[SITEID]);
        return [0 => get_string('session_course_none', 'local_tm_certification')] + $courses;
    }

    /**
     * @return array{release:string,version:int|string,label:string}
     */
    public static function plugin_version_info(): array {
        return local_tm_certification_plugin_version_info();
    }
}
