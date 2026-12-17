<?php
/**
 * Minimal Moodle stubs for monthly-chart fold tests / harness.
 */

if (!defined('MOODLE_INTERNAL')) {
    define('MOODLE_INTERNAL', true);
}

if (!function_exists('s')) {
    function s($var) {
        return htmlspecialchars((string)$var, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('get_string')) {
    function get_string($identifier, $component = null, $a = null) {
        $map = [
            'dash_stat_monthly' => '檢定應考人次',
            'dash_stat_monthly_more' => '顯示更多',
            'dash_stat_monthly_collapse' => '收合',
        ];
        return isset($map[$identifier]) ? $map[$identifier] : $identifier;
    }
}

if (!class_exists('html_writer')) {
    class html_writer {
        public static function attributes(array $attrs) {
            $out = '';
            foreach ($attrs as $key => $value) {
                if ($value === null) {
                    continue;
                }
                $out .= ' ' . $key . '="' . s($value) . '"';
            }
            return $out;
        }

        public static function start_div($class = '', array $attrs = []) {
            if ($class !== '') {
                $attrs['class'] = $class;
            }
            return '<div' . self::attributes($attrs) . '>';
        }

        public static function end_div() {
            return '</div>';
        }

        public static function div($content, $class = '', array $attrs = []) {
            return self::start_div($class, $attrs) . $content . self::end_div();
        }

        public static function start_tag($tag, array $attrs = []) {
            return '<' . $tag . self::attributes($attrs) . '>';
        }

        public static function end_tag($tag) {
            return '</' . $tag . '>';
        }

        public static function tag($tag, $content, array $attrs = []) {
            return self::start_tag($tag, $attrs) . $content . self::end_tag($tag);
        }

        public static function span($content, $class = '', array $attrs = []) {
            if ($class !== '') {
                $attrs['class'] = $class;
            }
            return self::tag('span', $content, $attrs);
        }

        public static function empty_tag($tag, array $attrs = []) {
            return '<' . $tag . self::attributes($attrs) . ' />';
        }

        public static function script($content, $url = null) {
            if ($url) {
                return '<script src="' . s($url) . '"></script>';
            }
            return '<script>' . $content . '</script>';
        }
    }
}

if (!class_exists('moodle_url')) {
    class moodle_url {
        public function __construct($path, $params = []) {}
        public function out($slash = true) {
            return '/';
        }
    }
}

require_once __DIR__ . '/../local_tm_certification/classes/dashboard_helper.php';

/**
 * @param int $count
 * @return array
 */
function aicc_monthly_fixture_rows($count) {
    $rows = [];
    $count = (int)$count;
    for ($i = 0; $i < $count; $i++) {
        $month = ($i % 12) + 1;
        $year = 2025 + (int)floor($i / 12);
        $rows[] = [
            'year' => $year,
            'month' => $month,
            'attempts' => ($i === 0) ? 10 : (($i + 3) * 2),
        ];
    }
    return $rows;
}
