<?php
/**
 * Single menu registry for Site admin tree + left flat navigation.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/permissions_manager.php');

class admin_menu {

    public const GROUP_OPS = 'ops';
    public const GROUP_SETTINGS = 'settings';

    /**
     * Visible menu items (ops first, then settings). One source for both UIs.
     *
     * @return array<int,array{
     *   key:string,
     *   group:string,
     *   labelkey:string,
     *   url:\moodle_url,
     *   caps:string[],
     *   kind:string,
     *   section:string
     * }>
     */
    public static function items(): array {
        return [
            [
                'key' => 'sessions',
                'group' => self::GROUP_OPS,
                'labelkey' => 'nav_sessions',
                'url' => new \moodle_url('/local/tm_certification/admin/sessions.php'),
                'caps' => ['manage', 'approve'],
                'kind' => 'external',
                'section' => 'local_tm_certification_sessions_ext',
            ],
            // R04: course-application review entry retired. Historical rows remain in review.php.
            [
                'key' => 'venues',
                'group' => self::GROUP_OPS,
                'labelkey' => 'nav_venues',
                'url' => new \moodle_url('/local/tm_certification/admin/venues.php'),
                'caps' => ['manage'],
                'kind' => 'external',
                'section' => 'local_tm_certification_venues_ext',
            ],
            [
                'key' => 'students',
                'group' => self::GROUP_OPS,
                'labelkey' => 'dash_admin_students',
                'url' => new \moodle_url('/local/tm_certification/admin/students.php'),
                'caps' => ['manage'],
                'kind' => 'external',
                'section' => 'local_tm_certification_students_ext',
            ],
            [
                'key' => 'instructors',
                'group' => self::GROUP_OPS,
                'labelkey' => 'nav_instructor_levels',
                'url' => new \moodle_url('/local/tm_certification/admin/instructors.php'),
                'caps' => ['manage'],
                'kind' => 'external',
                'section' => 'local_tm_certification_instructors_ext',
            ],
            [
                'key' => 'instructor_certs',
                'group' => self::GROUP_OPS,
                'labelkey' => 'nav_instructor_certs',
                'url' => new \moodle_url('/local/tm_certification/admin/instructor_certs.php'),
                'caps' => ['manage'],
                'kind' => 'external',
                'section' => 'local_tm_certification_instructor_certs_ext',
            ],
            [
                'key' => 'assess',
                'group' => self::GROUP_OPS,
                'labelkey' => 'setting_assess_heading',
                'url' => new \moodle_url('/local/tm_certification/admin/assess_components.php'),
                'caps' => ['manage'],
                'kind' => 'external',
                'section' => 'local_tm_certification_assess_ext',
            ],
            [
                'key' => 'legacy_migrate',
                'group' => self::GROUP_OPS,
                'labelkey' => 'nav_legacy_migrate',
                'url' => new \moodle_url('/local/tm_certification/admin/legacy_name_migrate.php'),
                'caps' => ['manage'],
                'kind' => 'external',
                'section' => 'local_tm_certification_legacy_migrate_ext',
            ],
            [
                'key' => 'account_query',
                'group' => self::GROUP_OPS,
                'labelkey' => 'nav_account_query',
                'url' => new \moodle_url('/local/tm_certification/admin/account_query.php'),
                'caps' => ['siteconfig'],
                'kind' => 'external',
                'section' => 'local_tm_certification_account_query_ext',
            ],
            [
                'key' => 'nationalid_backfill',
                'group' => self::GROUP_OPS,
                'labelkey' => 'nav_nationalid_backfill',
                'url' => new \moodle_url('/local/tm_certification/admin/nationalid_backfill.php'),
                'caps' => ['manage'],
                'kind' => 'external',
                'section' => 'local_tm_certification_nationalid_backfill_ext',
            ],
            [
                'key' => 'migration_import',
                'group' => self::GROUP_OPS,
                'labelkey' => 'nav_migration_import',
                'url' => new \moodle_url('/local/tm_certification/admin/migration_import.php'),
                'caps' => ['siteadmin'],
                'kind' => 'external',
                'section' => 'local_tm_certification_mig_import_ext',
            ],
            [
                'key' => 'orphan_cleanup',
                'group' => self::GROUP_OPS,
                'labelkey' => 'nav_orphan_cleanup',
                'url' => new \moodle_url('/local/tm_certification/admin/orphan_cleanup.php'),
                'caps' => ['siteadmin'],
                'kind' => 'external',
                'section' => 'local_tm_certification_orphan_cleanup_ext',
            ],
            [
                'key' => 'settings_center',
                'group' => self::GROUP_SETTINGS,
                'labelkey' => 'nav_settings_center',
                'url' => new \moodle_url('/local/tm_certification/admin/settings_center.php'),
                'caps' => ['siteconfig'],
                'kind' => 'external',
                'section' => 'local_tm_certification_settings_center_ext',
            ],
            [
                'key' => 'appearance',
                'group' => self::GROUP_SETTINGS,
                'labelkey' => 'nav_appearance',
                'url' => new \moodle_url('/local/tm_certification/admin/appearance.php'),
                'caps' => ['manage', 'siteconfig'],
                'kind' => 'external',
                'section' => 'local_tm_certification_appearance_ext',
            ],
            [
                'key' => 'bridge',
                'group' => self::GROUP_SETTINGS,
                'labelkey' => 'nav_bridge',
                'url' => new \moodle_url('/local/tm_certification/admin/settings_bridge.php'),
                'caps' => ['siteconfig'],
                'kind' => 'external',
                'section' => 'local_tm_certification_bridge_ext',
            ],
            [
                'key' => 'bridge_log',
                'group' => self::GROUP_SETTINGS,
                'labelkey' => 'nav_bridge_log',
                'url' => new \moodle_url('/local/tm_certification/admin/bridge_log.php'),
                'caps' => ['siteconfig'],
                'kind' => 'external',
                'section' => 'local_tm_certification_bridge_log_ext',
            ],            [
                // AICC URL for shell/flat nav; kind=setting still registers Moodle native section.
                'key' => 'dashboard',
                'group' => self::GROUP_SETTINGS,
                'labelkey' => 'setting_dashboard_heading',
                'url' => new \moodle_url('/local/tm_certification/admin/settings_dashboard.php'),
                'caps' => ['siteconfig'],
                'kind' => 'setting',
                'section' => 'local_tm_certification_dashboard',
            ],
            [
                'key' => 'coursemap',
                'group' => self::GROUP_SETTINGS,
                'labelkey' => 'setting_coursemap_heading',
                'url' => new \moodle_url('/local/tm_certification/admin/settings_coursemap.php'),
                'caps' => ['siteconfig'],
                'kind' => 'setting',
                'section' => 'local_tm_certification_coursemap',
            ],
            [
                'key' => 'roles',
                'group' => self::GROUP_SETTINGS,
                'labelkey' => 'setting_roles_heading',
                'url' => new \moodle_url('/local/tm_certification/admin/settings_roles.php'),
                'caps' => ['siteconfig'],
                'kind' => 'setting',
                'section' => 'local_tm_certification_roles',
            ],
            [
                'key' => 'notify',
                'group' => self::GROUP_SETTINGS,
                'labelkey' => 'setting_notify_heading',
                'url' => new \moodle_url('/local/tm_certification/admin/settings_notify.php'),
                'caps' => ['siteconfig'],
                'kind' => 'setting',
                'section' => 'local_tm_certification_notify',
            ],
            [
                'key' => 'about',
                'group' => self::GROUP_SETTINGS,
                'labelkey' => 'nav_plugin_about',
                'url' => new \moodle_url('/local/tm_certification/admin/settings_about.php'),
                'caps' => ['siteconfig'],
                'kind' => 'setting',
                'section' => 'local_tm_certification_about',
            ],
        ];
    }

    /**
     * Moodle capability shortname for external admin pages.
     */
    public static function moodle_capability(array $item): string {
        $caps = $item['caps'] ?? [];
        if (in_array('approve', $caps, true) && !in_array('manage', $caps, true)) {
            return 'local/tm_certification:approve';
        }
        if (in_array('manage', $caps, true)) {
            return 'local/tm_certification:manage';
        }
        return 'moodle/site:config';
    }

    /**
     * Whether current user may see this item in flat nav.
     */
    public static function user_can_see(array $item): bool {
        $caps = $item['caps'] ?? [];
        foreach ($caps as $cap) {
            if ($cap === 'siteadmin' && is_siteadmin()) {
                return true;
            }
            if ($cap === 'siteconfig' && has_capability('moodle/site:config', \context_system::instance())) {
                return true;
            }
            if ($cap === 'manage' && permissions_manager::user_can_manage()) {
                return true;
            }
            if ($cap === 'approve' && permissions_manager::user_can_approve()) {
                return true;
            }
        }
        return false;
    }
}
