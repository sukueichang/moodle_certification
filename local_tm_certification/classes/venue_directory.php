<?php
/**
 * Public venue directory search. Listed venues only; active and passedat are ignored.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class venue_directory {

    /**
     * Search listed venues and return unfiltered facets.
     *
     * @param array $filters q, country, city, level
     * @return array venues, total, countries, cities, levels
     */
    public static function search(array $filters): array {
        global $DB;

        $q = self::filter_text($filters, 'q', 255);
        $country = self::filter_text($filters, 'country', 100);
        $city = self::filter_text($filters, 'city', 100);
        $level = self::filter_text($filters, 'level', 20);

        $facetrows = $DB->get_records_sql(
            "SELECT id, country, city, certlevel
               FROM {local_tm_cert_venues}
              WHERE listed = 1"
        );
        if (!$facetrows) {
            $facetrows = [];
        }

        $where = ['listed = 1'];
        $params = [];
        if ($q !== '') {
            $pattern = '%' . $DB->sql_like_escape($q) . '%';
            $likename = $DB->sql_like('name', ':qname', false);
            $likecode = $DB->sql_like('venuecode', ':qcode', false);
            $likeaddress = $DB->sql_like('address', ':qaddress', false);
            $where[] = '(' . $likename . ' OR ' . $likecode . ' OR ' . $likeaddress . ')';
            $params['qname'] = $pattern;
            $params['qcode'] = $pattern;
            $params['qaddress'] = $pattern;
        }
        if ($country !== '') {
            $where[] = 'TRIM(country) = :country';
            $params['country'] = $country;
        }
        if ($city !== '') {
            $where[] = 'TRIM(city) = :city';
            $params['city'] = $city;
        }
        if ($level !== '') {
            $where[] = 'certlevel = :certlevel';
            $params['certlevel'] = $level;
        }

        $sql = "SELECT id, name, venuecode, certlevel, country, city, address,
                       latitude, longitude, website, contact
                  FROM {local_tm_cert_venues}
                 WHERE " . implode(' AND ', $where) . "
              ORDER BY name ASC, id ASC";
        $rows = $DB->get_records_sql($sql, $params);
        if (!$rows) {
            $rows = [];
        }

        $levelopts = catalog_manager::venue_level_options();
        $venues = [];
        foreach ($rows as $row) {
            $levelcode = trim((string)$row->certlevel);
            $venues[] = [
                'id' => (int)$row->id,
                'name' => (string)$row->name,
                'code' => self::public_text($row->venuecode),
                'level' => $levelcode,
                'levellabel' => isset($levelopts[$levelcode]) ? (string)$levelopts[$levelcode] : $levelcode,
                'country' => self::public_text($row->country),
                'city' => self::public_text($row->city),
                'address' => self::public_text($row->address),
                'latitude' => self::public_coord($row->latitude),
                'longitude' => self::public_coord($row->longitude),
                'website' => catalog_manager::public_website($row->website),
                'contact' => self::public_text($row->contact),
            ];
        }

        $countries = [];
        $cities = [];
        $present = [];
        foreach ($facetrows as $row) {
            $facetcountry = trim((string)$row->country);
            if ($facetcountry !== '') {
                $countries[$facetcountry] = $facetcountry;
            }
            $facetcity = trim((string)$row->city);
            if ($facetcity !== '') {
                $cities[$facetcity] = $facetcity;
            }
            $facetlevel = trim((string)$row->certlevel);
            if ($facetlevel !== '') {
                $present[$facetlevel] = true;
            }
        }
        \core_collator::asort($countries);
        \core_collator::asort($cities);

        $levels = [];
        foreach (array_keys($levelopts) as $code) {
            if (isset($present[$code])) {
                $levels[] = $code;
                unset($present[$code]);
            }
        }
        $extra = array_keys($present);
        sort($extra, SORT_STRING);
        foreach ($extra as $code) {
            $levels[] = $code;
        }

        return [
            'venues' => $venues,
            'total' => count($venues),
            'countries' => array_values($countries),
            'cities' => array_values($cities),
            'levels' => $levels,
        ];
    }

    /**
     * @param array $filters
     * @param string $key
     * @param int $max
     * @return string
     */
    private static function filter_text(array $filters, string $key, int $max): string {
        if (!isset($filters[$key]) || is_array($filters[$key]) || is_object($filters[$key])) {
            return '';
        }
        $text = trim((string)$filters[$key]);
        if ($text === '') {
            return '';
        }
        if (\core_text::strlen($text) > $max) {
            $text = \core_text::substr($text, 0, $max);
        }
        return $text;
    }

    /**
     * @param mixed $value
     * @return string
     */
    private static function public_text($value): string {
        if ($value === null) {
            return '';
        }
        return trim((string)$value);
    }

    /**
     * @param mixed $value
     * @return float|null
     */
    private static function public_coord($value) {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            return null;
        }
        return (float)$value;
    }
}
