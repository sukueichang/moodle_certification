<?php
/**
 * SCRIPT_NAME / $SCRIPT matching that does not hard-code suffix lengths.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class request_path {

    /**
     * Current script path with forward slashes.
     * Prefers Moodle $SCRIPT (path under wwwroot) then SCRIPT_NAME.
     */
    public static function current(): string {
        global $SCRIPT;
        if (!empty($SCRIPT)) {
            return str_replace('\\', '/', (string)$SCRIPT);
        }
        $script = isset($_SERVER['SCRIPT_NAME']) ? (string)$_SERVER['SCRIPT_NAME'] : '';
        return str_replace('\\', '/', $script);
    }

    public static function ends_with(string $path, string $suffix): bool {
        $path = str_replace('\\', '/', $path);
        $len = strlen($suffix);
        if ($len === 0) {
            return false;
        }
        return substr($path, -$len) === $suffix;
    }

    public static function is_course_view(string $path): bool {
        return self::ends_with($path, '/course/view.php');
    }

    public static function is_course_index(string $path): bool {
        return self::ends_with($path, '/course/index.php');
    }

    public static function is_pluginfile(string $path): bool {
        return self::ends_with($path, '/pluginfile.php')
            || self::ends_with($path, 'pluginfile.php');
    }

    public static function is_tokenpluginfile(string $path): bool {
        return self::ends_with($path, '/tokenpluginfile.php')
            || self::ends_with($path, 'tokenpluginfile.php');
    }

    public static function is_native_file_script(string $path): bool {
        return self::is_tokenpluginfile($path) || self::is_pluginfile($path);
    }

    public static function is_material_view_script(string $path): bool {
        return self::ends_with($path, '/mod/resource/view.php')
            || self::ends_with($path, '/mod/folder/view.php')
            || self::ends_with($path, '/mod/url/view.php');
    }

    public static function is_quiz_or_attendance(string $path): bool {
        return strpos($path, '/mod/quiz/') !== false
            || strpos($path, '/mod/attendance/') !== false;
    }
}
