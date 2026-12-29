<?php
/**
 * Read-only public venue feed for the TM Academy website.
 *
 * Reads the same listed rows as the venue directory and merges them by venue code.
 * Only the fields named in build() leave the site.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/session_manager.php');
require_once(__DIR__ . '/catalog_manager.php');
require_once(__DIR__ . '/venue_directory.php');

class venue_public_api {

    const API_VERSION = '1.0.0';

    /** Suggested client-side refresh interval. Must not exceed 300 seconds. */
    const MAX_AGE = 300;

    /**
     * Labels are part of the external contract, so they do not follow the UI language.
     *
     * @return array<string,string>
     */
    public static function level_labels(): array {
        return [
            session_manager::LEVEL_BASIC => '初級',
            session_manager::LEVEL_INTERMEDIATE => '中級',
            session_manager::LEVEL_ADVANCED => '高級',
            catalog_manager::VENUE_LEVEL_INSTITUTION => '機構版',
        ];
    }

    /**
     * @return array<string,string>
     */
    public static function region_labels(): array {
        return [
            'north' => '北部',
            'central' => '中部',
            'south' => '南部',
            'east_islands' => '東部及離島',
        ];
    }

    /**
     * @return string[]
     */
    public static function allowed_origins(): array {
        return [
            'https://www.academy.tm-robot.com',
            'https://academy.tm-robot.com',
            'https://tm-academy-35313.web.app',
            'https://tm-academy-35313.firebaseapp.com',
        ];
    }

    /**
     * CORS headers for a request origin. Credentials are never allowed.
     *
     * @param mixed $origin
     * @return string[]
     */
    public static function cors_headers($origin): array {
        $headers = ['Vary: Origin'];
        if (is_string($origin) && in_array($origin, self::allowed_origins(), true)) {
            $headers[] = 'Access-Control-Allow-Origin: ' . $origin;
            $headers[] = 'Access-Control-Allow-Methods: GET, HEAD, OPTIONS';
            $headers[] = 'Access-Control-Allow-Headers: Accept, Content-Type, Cache-Control, Pragma';
            $headers[] = 'Access-Control-Max-Age: ' . self::MAX_AGE;
        }
        return $headers;
    }

    /**
     * Build the public list from listed venue rows.
     *
     * @return array
     */
    public static function venues(): array {
        $directory = venue_directory::search([]);
        return self::build($directory['venues']);
    }

    /**
     * HTTP handling without side effects on Moodle state.
     *
     * @param string $method
     * @param callable|null $loader returns the venue list
     * @return array [int status, array|null payload]
     */
    public static function handle($method, $loader = null): array {
        $method = strtoupper((string)$method);
        if ($method === 'OPTIONS') {
            return [204, null];
        }
        if ($method !== 'GET' && $method !== 'HEAD') {
            return [405, self::error('method_not_allowed', 'venue_api_err_method')];
        }
        // Moodle only enforces admin maintenance mode inside require_login().
        global $CFG;
        if (!empty($CFG->maintenance_enabled)) {
            return [503, self::error('maintenance', 'venue_api_err_unavailable')];
        }
        try {
            $venues = $loader === null ? self::venues() : call_user_func($loader);
            if (!is_array($venues)) {
                throw new \RuntimeException('Invalid venue list.');
            }
            $payload = [
                'ok' => true,
                'code' => 'ok',
                'message' => '',
                'apiVersion' => self::API_VERSION,
                'generatedAt' => gmdate('c'),
                'maxAgeSeconds' => self::MAX_AGE,
                'resultCount' => count($venues),
                'results' => array_values($venues),
            ];
            if (json_encode($payload) === false) {
                throw new \RuntimeException('Venue list could not be encoded.');
            }
            return [200, $payload];
        } catch (\Throwable $e) {
            error_log('local_tm_certification venues API: ' . get_class($e) . ': ' . $e->getMessage());
            return [500, self::error('server_error', 'venue_api_err_unavailable')];
        }
    }

    /**
     * @param string $code
     * @param string $key
     * @return array
     */
    private static function error(string $code, string $key): array {
        try {
            $message = get_string_manager()->get_string($key, 'local_tm_certification');
        } catch (\Throwable $e) {
            $message = '';
        }
        return [
            'ok' => false,
            'code' => $code,
            'message' => (string)$message,
            'apiVersion' => self::API_VERSION,
            'resultCount' => 0,
            'results' => [],
        ];
    }

    /**
     * Merge listed rows that share a non-empty venue code. Rows without a code stay separate.
     * Values come from the first non-empty row in level order.
     *
     * @param array $rows rows from venue_directory::search()
     * @return array
     */
    public static function build(array $rows): array {
        $labels = self::level_labels();
        $rank = array_flip(array_keys($labels));

        $groups = [];
        foreach ($rows as $row) {
            $level = self::text($row, 'level');
            if (!isset($labels[$level]) || self::text($row, 'name') === '') {
                continue;
            }
            $code = strtoupper(self::text($row, 'code'));
            $id = isset($row['id']) ? (int)$row['id'] : 0;
            $key = $code !== '' ? 'code:' . $code : 'id:' . $id;
            $groups[$key][] = ['row' => $row, 'rank' => $rank[$level], 'id' => $id, 'level' => $level];
        }

        $regionlabels = self::region_labels();
        $regionrank = array_flip(array_keys($regionlabels));
        $out = [];
        foreach ($groups as $group) {
            usort($group, function ($a, $b) {
                return ($a['rank'] <=> $b['rank']) ?: ($a['id'] <=> $b['id']);
            });
            $levels = [];
            $values = ['code' => '', 'name' => '', 'country' => '', 'city' => '', 'address' => ''];
            foreach ($group as $item) {
                foreach ($values as $field => $value) {
                    if ($value === '') {
                        $values[$field] = self::text($item['row'], $field);
                    }
                }
                $levels[$item['level']] = ['code' => $item['level'], 'label' => $labels[$item['level']]];
            }
            // The address only helps to classify the region. It is not published.
            $place = self::locate($values['country'], $values['city'], $values['address']);
            $region = $place ? $place['region'] : '';
            $out[] = [
                'sort' => [$region !== '' ? $regionrank[$region] : 99, $place ? $place['order'] : 999,
                    $group[0]['id']],
                'data' => [
                    'code' => strtoupper($values['code']),
                    'name' => $values['name'],
                    'country' => $values['country'],
                    'city' => $values['city'],
                    'region' => $region !== '' ? $regionlabels[$region] : '',
                    'regionCode' => $region,
                    'levels' => array_values($levels),
                ],
            ];
        }

        usort($out, function ($a, $b) {
            $cmp = ($a['sort'][0] <=> $b['sort'][0]) ?: ($a['sort'][1] <=> $b['sort'][1]);
            if ($cmp === 0) {
                $cmp = strcmp($a['data']['code'], $b['data']['code']);
            }
            return $cmp ?: ($a['sort'][2] <=> $b['sort'][2]);
        });
        return array_column($out, 'data');
    }

    /**
     * @param string $country
     * @param string $city
     * @param string $address
     * @return array|null region and order
     */
    public static function locate($country, $city, $address = '') {
        $countrykey = self::normalize($country);
        if ($countrykey !== '' && !self::is_taiwan($countrykey)) {
            return null;
        }
        $place = self::match_place($city, false);
        if ($place === null) {
            $place = self::match_place($address, true);
        }
        return $place;
    }

    /**
     * @param string $key normalized country
     * @return bool
     */
    private static function is_taiwan(string $key): bool {
        if (strpos($key, '台灣') !== false || strpos($key, '台湾') !== false
                || strpos($key, '中華民國') !== false || strpos($key, 'taiwan') !== false) {
            return true;
        }
        return in_array($key, ['tw', 'twn', 'roc'], true);
    }

    /**
     * @param string $value
     * @param bool $isaddress
     * @return array|null
     */
    private static function match_place($value, bool $isaddress) {
        $key = self::normalize($value);
        if ($isaddress) {
            $key = (string)preg_replace('/^(\d{3,6}|台灣|taiwan|中華民國)+/u', '', $key);
        }
        if ($key === '') {
            return null;
        }
        $best = null;
        $bestlen = 0;
        foreach (self::places() as $order => $place) {
            foreach ($place[1] as $alias) {
                $len = strlen($alias);
                if ($len <= $bestlen) {
                    continue;
                }
                if (strpos($key, $alias) === 0) {
                    $best = ['region' => $place[0], 'order' => $order];
                    $bestlen = $len;
                }
            }
        }
        return $best;
    }

    /**
     * @param mixed $value
     * @return string
     */
    private static function normalize($value): string {
        $value = str_replace('臺', '台', (string)$value);
        $value = (string)preg_replace('/[\s\x{3000}\.,()\-_]+/u', '', $value);
        // Lower-case ASCII only; strtolower() can alter UTF-8 bytes under some locales on PHP 7.
        return strtr($value, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
    }

    /**
     * Taiwan counties and cities in display order. Longer aliases win on match.
     *
     * @return array
     */
    private static function places(): array {
        return [
            ['north', ['基隆', 'keelung']],
            ['north', ['台北', 'taipei']],
            ['north', ['新北', 'newtaipei']],
            ['north', ['桃園', '桃园', 'taoyuan']],
            ['north', ['新竹市', 'hsinchucity']],
            ['north', ['新竹', '新竹縣', 'hsinchu']],
            ['north', ['宜蘭', '宜兰', 'yilan', 'ilan']],
            ['central', ['苗栗', 'miaoli']],
            ['central', ['台中', 'taichung']],
            ['central', ['彰化', 'changhua']],
            ['central', ['南投', 'nantou']],
            ['central', ['雲林', '云林', 'yunlin']],
            ['south', ['嘉義市', 'chiayicity']],
            ['south', ['嘉義', '嘉义', 'chiayi']],
            ['south', ['台南', 'tainan']],
            ['south', ['高雄', 'kaohsiung']],
            ['south', ['屏東', '屏东', 'pingtung']],
            ['east_islands', ['花蓮', '花莲', 'hualien']],
            ['east_islands', ['台東', '台东', 'taitung']],
            ['east_islands', ['澎湖', 'penghu']],
            ['east_islands', ['金門', '金门', 'kinmen']],
            ['east_islands', ['連江', '连江', '馬祖', 'lienchiang', 'matsu']],
        ];
    }

    /**
     * @param array $row
     * @param string $key
     * @return string
     */
    private static function text(array $row, string $key): string {
        if (!isset($row[$key]) || !is_scalar($row[$key])) {
            return '';
        }
        return trim((string)$row[$key]);
    }
}
