<?php
/**
 * Profile field locks of the user's OWN authentication plugin (D16: TM / its directory is the authority).
 *
 * Mirrors core user/edit_form.php definition_after_data(): a field is read-only when the auth plugin config
 * `field_lock_<field>` is `locked`, or `unlockedifempty` while the current value is not empty. The bridge never
 * writes a locked field on behalf of the peer; it does not change any auth plugin setting or the directory.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\bridge;

defined('MOODLE_INTERNAL') || die();

class field_lock {

    public const LOCKED = 'locked';
    public const UNLOCKED_IF_EMPTY = 'unlockedifempty';
    public const UNLOCKED = 'unlocked';

    /**
     * @param object|null $authconfig auth plugin config ($authplugin->config)
     */
    public static function mode($authconfig, string $field): string {
        $key = 'field_lock_' . $field;
        if (!is_object($authconfig) || !isset($authconfig->{$key})) {
            return self::UNLOCKED;
        }
        return (string)$authconfig->{$key};
    }

    /**
     * @param object|null $authconfig auth plugin config ($authplugin->config)
     */
    public static function is_locked($authconfig, string $field, string $currentvalue): bool {
        $mode = self::mode($authconfig, $field);
        if ($mode === self::LOCKED) {
            return true;
        }
        return $mode === self::UNLOCKED_IF_EMPTY && $currentvalue !== '';
    }

    /**
     * Config of an installed auth plugin, or null when it cannot be loaded (empty / unknown / broken plugin).
     *
     * @return object|null
     */
    public static function auth_config(string $auth) {
        global $CFG;
        require_once($CFG->libdir . '/moodlelib.php');
        if ($auth === '' || !exists_auth_plugin($auth)) {
            return null;
        }
        try {
            $plugin = get_auth_plugin($auth);
        } catch (\Throwable $e) {
            return null;
        }
        return (isset($plugin->config) && is_object($plugin->config)) ? $plugin->config : new \stdClass();
    }

    /**
     * Shared fields the peer must not overwrite for this TM user.
     * Fails closed: when the auth plugin cannot be loaded, every shared field counts as locked.
     *
     * @param object|null|false $authconfig pass a config to skip plugin loading (tests); false = load from $user->auth
     * @return string[] subset of idlink::FIELDS
     */
    public static function locked_fields(\stdClass $user, $authconfig = false): array {
        if ($authconfig === false) {
            $authconfig = self::auth_config((string)$user->auth);
            if ($authconfig === null) {
                return idlink::FIELDS;
            }
        }
        $out = [];
        foreach (idlink::FIELDS as $f) {
            if (self::is_locked($authconfig, $f, (string)$user->{$f})) {
                $out[] = $f;
            }
        }
        return $out;
    }
}
