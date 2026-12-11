<?php
/**
 * Read coordinates from a Google Maps link.
 *
 * A full link that already contains coordinates is parsed locally.
 * Only maps.app.goo.gl is expanded, and only across Google Maps hosts.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class map_url {

    /**
     * Parse a link. A short link is expanded only when $expand is provided.
     *
     * The callback receives the current URL and returns the next URL, or ''.
     * Returning the same URL means the hop did not move.
     *
     * @param string $url
     * @param callable|null $expand
     * @return array{ok:bool,latitude?:float,longitude?:float,precision?:string,reason:string}
     */
    public static function resolve($url, $expand = null) {
        $url = trim((string)$url);
        $parsed = self::parse($url);
        if (!empty($parsed['ok']) || $parsed['reason'] !== 'short') {
            return $parsed;
        }
        if ($expand === null) {
            $expand = array(self::class, 'next_location');
        }
        $current = $url;
        $seen = array($current => true);
        for ($hop = 0; $hop < 4; $hop++) {
            $next = call_user_func($expand, $current);
            $next = is_string($next) ? trim($next) : '';
            if ($next === '' || isset($seen[$next])) {
                return array('ok' => false, 'reason' => 'offline');
            }
            $seen[$next] = true;
            $parsed = self::parse($next);
            if (!empty($parsed['ok'])) {
                return $parsed;
            }
            if ($parsed['reason'] !== 'short') {
                return $parsed;
            }
            $current = $next;
        }
        return array('ok' => false, 'reason' => 'offline');
    }

    /**
     * @param string $url
     * @return array{ok:bool,latitude?:float,longitude?:float,precision?:string,reason:string}
     */
    public static function parse($url) {
        $url = trim((string)$url);
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return array('ok' => false, 'reason' => 'rejected');
        }
        if (strtolower((string)$parts['scheme']) !== 'https') {
            return array('ok' => false, 'reason' => 'rejected');
        }
        if (isset($parts['user']) || isset($parts['pass']) || !empty($parts['port'])) {
            return array('ok' => false, 'reason' => 'rejected');
        }
        $host = strtolower((string)$parts['host']);
        if (substr($host, -1) === '.') {
            $host = substr($host, 0, -1);
        }
        $path = isset($parts['path']) ? (string)$parts['path'] : '';
        if (!self::host_allowed($host, $path)) {
            return array('ok' => false, 'reason' => 'rejected');
        }

        if (preg_match('/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/', $url, $place)) {
            $point = self::point($place[1], $place[2], 'place');
            if ($point['ok']) {
                return $point;
            }
        }

        $query = array();
        if (!empty($parts['query'])) {
            parse_str((string)$parts['query'], $query);
        }
        foreach (array('query', 'q') as $key) {
            if (empty($query[$key]) || !is_string($query[$key])) {
                continue;
            }
            if (preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/', $query[$key], $explicit)) {
                $point = self::point($explicit[1], $explicit[2], 'place');
                if ($point['ok']) {
                    return $point;
                }
            }
        }

        if (preg_match('#/@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)#', $url, $center)) {
            return self::point($center[1], $center[2], 'center');
        }
        if (!empty($query['ll']) && is_string($query['ll'])
                && preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/', $query['ll'], $ll)) {
            return self::point($ll[1], $ll[2], 'center');
        }
        if ($host === 'maps.app.goo.gl') {
            return array('ok' => false, 'reason' => 'short');
        }
        return array('ok' => false, 'reason' => 'nocoords');
    }

    /**
     * @param string $host
     * @param string $path
     * @return bool
     */
    public static function host_allowed($host, $path) {
        if ($host === 'maps.app.goo.gl') {
            return $path !== '' && $path !== '/';
        }
        if ($host === 'maps.google.com') {
            return true;
        }
        if (!preg_match('/^(?:www\.)?google\.(?:com|com\.[a-z]{2}|co\.[a-z]{2}|[a-z]{2})$/', $host)) {
            return false;
        }
        return strpos($path, '/maps') === 0;
    }

    /**
     * Next redirect target. Empty when the hop is not a Google Maps URL.
     *
     * @param string $url
     * @return string
     */
    public static function next_location($url) {
        if (!function_exists('curl_init')) {
            return '';
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return '';
        }
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, true);
        curl_setopt($ch, CURLOPT_NOBODY, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 4);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        if (defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
        }
        curl_setopt($ch, CURLOPT_USERAGENT, 'AICC-local_tm_certification/0.24.3 (map link)');
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $location = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);
        if ($location === '' && is_string($raw) && preg_match('/\r?\nLocation:\s*(\S+)/i', $raw, $match)) {
            $location = trim($match[1]);
        }
        if ($code < 300 || $code > 399 || $location === '') {
            return '';
        }
        $check = self::parse($location);
        if ($check['reason'] === 'rejected') {
            return '';
        }
        return $location;
    }

    /**
     * @param string $lat
     * @param string $lng
     * @param string $precision place or center
     * @return array{ok:bool,latitude?:float,longitude?:float,precision?:string,reason:string}
     */
    private static function point($lat, $lng, $precision) {
        if (!is_numeric($lat) || !is_numeric($lng)) {
            return array('ok' => false, 'reason' => 'nocoords');
        }
        $latf = (float)$lat;
        $lngf = (float)$lng;
        if ($latf < -90 || $latf > 90 || $lngf < -180 || $lngf > 180) {
            return array('ok' => false, 'reason' => 'nocoords');
        }
        return array(
            'ok' => true,
            'latitude' => $latf,
            'longitude' => $lngf,
            'precision' => $precision,
            'reason' => $precision,
        );
    }
}
