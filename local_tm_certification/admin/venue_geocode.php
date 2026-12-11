<?php
/**
 * Fill latitude and longitude from a venue address. Does not write the database.
 *
 * @package    local_tm_certification
 */

use local_tm_certification\permissions_manager;

if (!defined('LOCAL_TM_CERT_GEOCODE_LIBRARY')) {
define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/filelib.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');

require_login();
$PAGE->set_context(context_system::instance());
require_sesskey();

if (!permissions_manager::user_can_manage()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

header('Content-Type: application/json; charset=utf-8');

$address = trim(optional_param('address', '', PARAM_TEXT));
$city = trim(optional_param('city', '', PARAM_TEXT));
$country = trim(optional_param('country', '', PARAM_TEXT));

if ($address === '') {
    echo json_encode(['ok' => false]);
    exit;
}

$pieces = [$address];
if ($city !== '') {
    $pieces[] = $city;
}
if ($country !== '') {
    $pieces[] = $country;
}

$query = [
    'format' => 'jsonv2',
    'limit' => 1,
    'q' => implode(', ', $pieces),
];
$url = 'https://nominatim.openstreetmap.org/search?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);

$decoded = null;
try {
    $decoded = local_tm_certification_geocode_lookup($url);
} catch (Throwable $e) {
    $decoded = null;
}

if ($decoded === 'busy') {
    echo json_encode(['ok' => false, 'busy' => true]);
    exit;
}

$lat = null;
$lng = null;
if (is_array($decoded) && isset($decoded[0]) && is_array($decoded[0])) {
    $lat = isset($decoded[0]['lat']) ? $decoded[0]['lat'] : null;
    $lng = isset($decoded[0]['lon']) ? $decoded[0]['lon'] : null;
}

if (!is_numeric($lat) || !is_numeric($lng)) {
    echo json_encode(['ok' => false]);
    exit;
}

$latf = (float)$lat;
$lngf = (float)$lng;
if (!is_finite($latf) || !is_finite($lngf) || $latf < -90 || $latf > 90 || $lngf < -180 || $lngf > 180) {
    echo json_encode(['ok' => false]);
    exit;
}

echo json_encode([
    'ok' => true,
    'latitude' => round($latf, 6),
    'longitude' => round($lngf, 6),
]);
exit;
}

/**
 * Same-address cache plus a site-wide pause so outbound Nominatim stays
 * at about one request per second across admins. A cache hit does not
 * call the service. Nothing is written to the venue tables.
 *
 * @param string $url
 * @return array|null|string busy when the shared lock cannot be taken
 */
function local_tm_certification_geocode_lookup($url) {
    $key = sha1($url);
    $cache = null;
    try {
        $cache = \cache::make('local_tm_certification', 'geocode');
        $hit = $cache->get($key);
        if (is_array($hit) && isset($hit[0]['lat'])) {
            return $hit;
        }
    } catch (Throwable $e) {
        $cache = null;
    }

    $lockfactory = \core\lock\lock_config::get_lock_factory('local_tm_certification');
    $lock = $lockfactory->get_lock('nominatim', 4);
    if (!$lock) {
        return 'busy';
    }
    try {
        if ($cache) {
            $hit = $cache->get($key);
            if (is_array($hit) && isset($hit[0]['lat'])) {
                return $hit;
            }
            $last = $cache->get('nominatimlast');
            if (is_numeric($last)) {
                $wait = 1.1 - (microtime(true) - (float)$last);
                if ($wait > 0 && $wait < 3) {
                    usleep((int)ceil($wait * 1000000));
                }
            }
        }
        $decoded = local_tm_certification_geocode_fetch($url);
        if ($cache) {
            $cache->set('nominatimlast', microtime(true));
            if (is_array($decoded) && isset($decoded[0]['lat'], $decoded[0]['lon'])) {
                $decoded = [[
                    'lat' => (string)$decoded[0]['lat'],
                    'lon' => (string)$decoded[0]['lon'],
                ]];
                $cache->set($key, $decoded);
            }
        }
        return $decoded;
    } finally {
        $lock->release();
    }
}

/**
 * Nominatim HTTPS only. Redirects to any other scheme or host are refused.
 *
 * @param string $url
 * @return array|null
 */
function local_tm_certification_geocode_fetch($url) {
    if (isset($GLOBALS['local_tm_cert_geocode_fetcher'])
            && is_callable($GLOBALS['local_tm_cert_geocode_fetcher'])) {
        return call_user_func($GLOBALS['local_tm_cert_geocode_fetcher'], $url);
    }
    if (!function_exists('curl_init')) {
        return null;
    }
    $current = $url;
    $deadline = microtime(true) + 5;
    $attempt = 0;

    while ($attempt < 2) {
        $attempt++;
        if (!local_tm_certification_geocode_url_allowed($current)) {
            return null;
        }
        $remaining = $deadline - microtime(true);
        if ($remaining < 1) {
            return null;
        }
        $timeout = (int)ceil($remaining);
        if ($timeout > 5) {
            $timeout = 5;
        }

        $curl = new curl();
        $curl->setHeader(['Accept: application/json']);
        $body = $curl->get($current, [], [
            'CURLOPT_TIMEOUT' => $timeout,
            'CURLOPT_CONNECTTIMEOUT' => $timeout,
            'CURLOPT_FOLLOWLOCATION' => false,
            'CURLOPT_MAXREDIRS' => 0,
            'CURLOPT_USERAGENT' => 'AICC-local_tm_certification/0.24.2 (admin geocode)',
        ]);
        $info = $curl->get_info();
        if (!is_array($info)) {
            $info = [];
        }
        $code = isset($info['http_code']) ? (int)$info['http_code'] : 0;

        if ($code >= 300 && $code < 400) {
            $headers = $curl->getResponse();
            if (!is_array($headers)) {
                $headers = [];
            }
            $next = local_tm_certification_geocode_next_url($current, $info, $headers);
            if ($next === null) {
                return null;
            }
            $current = $next;
            continue;
        }

        if ($code !== 200 || !is_string($body) || $body === '') {
            return null;
        }
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            return null;
        }
        return $decoded;
    }

    return null;
}

/**
 * @param string $url
 * @return bool
 */
function local_tm_certification_geocode_url_allowed($url) {
    if (!is_string($url) || $url === '' || strpos($url, '\\') !== false) {
        return false;
    }
    $parts = parse_url($url);
    if (!is_array($parts)) {
        return false;
    }
    if (empty($parts['scheme']) || strtolower((string)$parts['scheme']) !== 'https') {
        return false;
    }
    if (empty($parts['host']) || strtolower((string)$parts['host']) !== 'nominatim.openstreetmap.org') {
        return false;
    }
    if (isset($parts['port']) && (int)$parts['port'] !== 443) {
        return false;
    }
    if (!empty($parts['user']) || !empty($parts['pass'])) {
        return false;
    }
    return true;
}

/**
 * Absolute https Location on the Nominatim host, or a same-host path.
 *
 * @param string $current
 * @param array $info
 * @param array $headers
 * @return string|null
 */
function local_tm_certification_geocode_next_url($current, array $info, array $headers) {
    $next = '';
    if (!empty($info['redirect_url']) && is_string($info['redirect_url'])) {
        $next = trim($info['redirect_url']);
    }
    if ($next === '') {
        foreach ($headers as $key => $location) {
            if (strtolower((string)$key) !== 'location') {
                continue;
            }
            if (is_array($location)) {
                $location = end($location);
            }
            $next = trim((string)$location);
            break;
        }
    }
    if ($next === '') {
        return null;
    }
    if (preg_match('#^(javascript|data|vbscript|file|ftp):#i', $next)) {
        return null;
    }
    if (strpos($next, '/') === 0 && strpos($next, '//') !== 0) {
        $parts = parse_url($current);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }
        if (strtolower((string)$parts['scheme']) !== 'https') {
            return null;
        }
        $next = 'https://' . $parts['host'] . $next;
    }
    if (!local_tm_certification_geocode_url_allowed($next)) {
        return null;
    }
    return $next;
}
