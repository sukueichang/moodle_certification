<?php
/**
 * Public venue directory. Listed venues and a MapLibre map inside the AICC shell.
 *
 * Sidebar highlight key is venue_directory (nav string: nav_venue_directory).
 * The shell menu itself is added elsewhere; this page still opens the shell.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/permissions_manager.php');
require_once(__DIR__ . '/classes/dashboard_helper.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\permissions_manager;

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/venue_directory.php'));

require_login();

$allowed = permissions_manager::user_can_examinee()
    || permissions_manager::user_can_instruct()
    || permissions_manager::user_can_manage();
if (!$allowed) {
    redirect(
        new moodle_url('/'),
        get_string('error_view_access_denied', 'local_tm_certification'),
        null,
        \core\output\notification::NOTIFY_WARNING
    );
}

$venueclass = __DIR__ . '/classes/venue_directory.php';
if (is_readable($venueclass)) {
    require_once($venueclass);
}

$directory = \local_tm_certification\venue_directory::search([]);
$payload = local_tm_certification_venue_dir_payload($directory);

$title = get_string('venue_dir_title', 'local_tm_certification');
$counttemplate = get_string('venue_dir_count', 'local_tm_certification', '@@COUNT@@');

$PAGE->set_pagelayout('standard');
$PAGE->set_title($title);
$PAGE->set_heading($title);
$PAGE->requires->css(new moodle_url('/local/tm_certification/thirdparty/maplibre/maplibre-gl.css'));
$PAGE->requires->css(new moodle_url('/local/tm_certification/styles/venue_map.css'));
dashboard_helper::prepare_shell_page();

$jsonflags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$json = json_encode($payload, $jsonflags);
if ($json === false) {
    $json = '{}';
}

echo $OUTPUT->header();
echo dashboard_helper::open_shell($title, '', 'venue_directory');

echo html_writer::start_div('aicc-venue-dir', [
    'id' => 'aicc-venue-directory',
    'data-no-coords' => get_string('venue_dir_no_coords', 'local_tm_certification'),
    'data-count-template' => $counttemplate,
]);

echo html_writer::start_div('aicc-panel aicc-venue-dir__toolbar');
echo html_writer::start_div('aicc-venue-dir__filters');

echo html_writer::start_div('aicc-field aicc-venue-dir__field aicc-venue-dir__field--search');
echo html_writer::label(get_string('venue_dir_search', 'local_tm_certification'), 'aicc-venue-search', false, [
    'class' => 'aicc-venue-dir__label',
]);
echo html_writer::empty_tag('input', [
    'type' => 'search',
    'id' => 'aicc-venue-search',
    'class' => 'aicc-venue-dir__search',
    'placeholder' => get_string('venue_dir_search', 'local_tm_certification'),
    'autocomplete' => 'off',
    'spellcheck' => 'false',
]);
echo html_writer::end_div();

echo local_tm_certification_venue_dir_select(
    'aicc-venue-country',
    get_string('venue_dir_filter_country', 'local_tm_certification')
);
echo local_tm_certification_venue_dir_select(
    'aicc-venue-city',
    get_string('venue_dir_filter_city', 'local_tm_certification')
);
echo local_tm_certification_venue_dir_select(
    'aicc-venue-level',
    get_string('venue_dir_filter_level', 'local_tm_certification')
);

echo html_writer::tag('button', get_string('venue_dir_clear', 'local_tm_certification'), [
    'type' => 'button',
    'id' => 'aicc-venue-clear',
    'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm aicc-venue-dir__clear',
]);
echo html_writer::end_div();

echo html_writer::div(
    get_string('venue_dir_count', 'local_tm_certification', (string)$payload['total']),
    'aicc-venue-dir__count',
    ['id' => 'aicc-venue-count', 'aria-live' => 'polite']
);

echo html_writer::start_div('aicc-venue-dir__toggle', ['role' => 'group']);
echo html_writer::tag('button', get_string('venue_dir_show_list', 'local_tm_certification'), [
    'type' => 'button',
    'id' => 'aicc-venue-show-list',
    'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm is-active',
    'aria-pressed' => 'true',
]);
echo html_writer::tag('button', get_string('venue_dir_show_map', 'local_tm_certification'), [
    'type' => 'button',
    'id' => 'aicc-venue-show-map',
    'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm',
    'aria-pressed' => 'false',
]);
echo html_writer::end_div();
echo html_writer::end_div();

echo html_writer::start_div('aicc-venue-dir__stage');

echo html_writer::start_div('aicc-panel aicc-venue-dir__list-panel');
echo html_writer::tag('ul', '', [
    'id' => 'aicc-venue-list',
    'class' => 'aicc-venue-dir__list',
    'aria-label' => $title,
]);
echo html_writer::div(
    get_string('venue_dir_empty', 'local_tm_certification'),
    'aicc-empty aicc-venue-dir__empty',
    ['id' => 'aicc-venue-empty', 'hidden' => 'hidden']
);
echo html_writer::end_div();

echo html_writer::start_div('aicc-panel aicc-venue-dir__map-panel');
echo html_writer::tag('button', get_string('venue_dir_fit_all', 'local_tm_certification'), [
    'type' => 'button',
    'id' => 'aicc-venue-fit',
    'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm aicc-venue-dir__fit',
]);
echo html_writer::div('', 'aicc-venue-dir__map', [
    'id' => 'aicc-venue-map',
    'role' => 'region',
    'aria-label' => $title,
]);
echo html_writer::div(
    get_string('venue_dir_map_unavailable', 'local_tm_certification'),
    'aicc-alert aicc-alert--warn aicc-venue-dir__unavailable',
    ['id' => 'aicc-venue-map-unavailable']
);
echo html_writer::end_div();

echo html_writer::end_div();

echo html_writer::tag('script', $json, [
    'type' => 'application/json',
    'id' => 'aicc-venue-directory-data',
]);

echo html_writer::end_div();

echo dashboard_helper::close_shell();
// MapLibre's UMD header treats Moodle's RequireJS `define` as AMD and then
// never assigns window.maplibregl. Clear only define.amd while that classic
// script is inserted, and always put the flag back before venue_map.js or
// the page footer runs. define itself stays in place.
$maplibreurl = (new moodle_url('/local/tm_certification/thirdparty/maplibre/maplibre-gl.js'))->out(false);
$venueurl = (new moodle_url('/local/tm_certification/javascript/venue_map.js'))->out(false);
$loader = '(function () {' . "\n"
    . 'var src = ' . json_encode($maplibreurl) . ';' . "\n"
    . 'var had = (typeof window.define === "function");' . "\n"
    . 'var savedDefine = had ? window.define : undefined;' . "\n"
    . 'var savedAmd;' . "\n"
    . 'var cleared = false;' . "\n"
    . 'var replaced = false;' . "\n"
    . 'if (had) {' . "\n"
    . 'savedAmd = window.define.amd;' . "\n"
    . 'try { window.define.amd = undefined; cleared = (window.define.amd === undefined); } catch (ignore) { cleared = false; }' . "\n"
    . 'if (!cleared) { window.define = undefined; replaced = true; }' . "\n"
    . '}' . "\n"
    . 'try {' . "\n"
    . 'document.write("<script src=\\"" + String(src).replace(/"/g, "") + "\\"><\\/script>");' . "\n"
    . '} finally {' . "\n"
    . 'if (cleared) { window.define.amd = savedAmd; }' . "\n"
    . 'if (replaced) { window.define = savedDefine; }' . "\n"
    . '}' . "\n"
    . '})();';
echo html_writer::script($loader);
echo html_writer::script('', $venueurl);
echo $OUTPUT->footer();

/**
 * Keep only the public directory fields. No account or staff data.
 *
 * @param mixed $result
 * @return array
 */
function local_tm_certification_venue_dir_payload($result): array {
    if (!is_array($result)) {
        $result = [];
    }
    $venues = [];
    $rows = isset($result['venues']) && is_array($result['venues']) ? $result['venues'] : [];
    foreach ($rows as $row) {
        if (is_object($row)) {
            $row = (array)$row;
        }
        if (!is_array($row)) {
            continue;
        }
        $venues[] = local_tm_certification_venue_dir_public_row($row);
    }
    return [
        'venues' => $venues,
        'total' => count($venues),
        'countries' => local_tm_certification_venue_dir_strings(
            isset($result['countries']) ? $result['countries'] : []
        ),
        'cities' => local_tm_certification_venue_dir_strings(
            isset($result['cities']) ? $result['cities'] : []
        ),
        'levels' => local_tm_certification_venue_dir_strings(
            isset($result['levels']) ? $result['levels'] : []
        ),
    ];
}

/**
 * @param array $row
 * @return array
 */
function local_tm_certification_venue_dir_public_row(array $row): array {
    $lat = local_tm_certification_venue_dir_coord(
        isset($row['latitude']) ? $row['latitude'] : null,
        -90.0,
        90.0
    );
    $lng = local_tm_certification_venue_dir_coord(
        isset($row['longitude']) ? $row['longitude'] : null,
        -180.0,
        180.0
    );
    if ($lat === null || $lng === null) {
        $lat = null;
        $lng = null;
    }
    $website = local_tm_certification_venue_dir_text($row, 'website');
    if (!preg_match('#\Ahttps?://#i', $website) || preg_match('/[\s<>"\']/', $website)) {
        $website = '';
    }
    $id = isset($row['id']) && is_numeric($row['id']) ? (int)$row['id'] : 0;
    return [
        'id' => $id,
        'name' => local_tm_certification_venue_dir_text($row, 'name'),
        'code' => local_tm_certification_venue_dir_text($row, 'code'),
        'level' => local_tm_certification_venue_dir_text($row, 'level'),
        'levellabel' => local_tm_certification_venue_dir_text($row, 'levellabel'),
        'country' => local_tm_certification_venue_dir_text($row, 'country'),
        'city' => local_tm_certification_venue_dir_text($row, 'city'),
        'address' => local_tm_certification_venue_dir_text($row, 'address'),
        'latitude' => $lat,
        'longitude' => $lng,
        'website' => $website,
        'contact' => local_tm_certification_venue_dir_text($row, 'contact'),
    ];
}

/**
 * @param array $row
 * @param string $key
 * @return string
 */
function local_tm_certification_venue_dir_text(array $row, string $key): string {
    if (!isset($row[$key]) || is_array($row[$key]) || is_object($row[$key])) {
        return '';
    }
    return trim((string)$row[$key]);
}

/**
 * @param mixed $value
 * @param float $min
 * @param float $max
 * @return float|null
 */
function local_tm_certification_venue_dir_coord($value, float $min, float $max) {
    if ($value === null || is_array($value) || is_object($value)) {
        return null;
    }
    if (is_string($value)) {
        $value = trim($value);
    }
    if ($value === '' || !is_numeric($value)) {
        return null;
    }
    $number = (float)$value;
    if ($number < $min || $number > $max) {
        return null;
    }
    return $number;
}

/**
 * @param mixed $value
 * @return string[]
 */
function local_tm_certification_venue_dir_strings($value): array {
    if (!is_array($value)) {
        return [];
    }
    $out = [];
    foreach ($value as $item) {
        if (is_array($item) || is_object($item)) {
            continue;
        }
        $text = trim((string)$item);
        if ($text !== '') {
            $out[$text] = $text;
        }
    }
    return array_values($out);
}

/**
 * @param string $id
 * @param string $label
 * @return string
 */
function local_tm_certification_venue_dir_select(string $id, string $label): string {
    $html = html_writer::start_div('aicc-field aicc-venue-dir__field');
    $html .= html_writer::label($label, $id, false, ['class' => 'aicc-venue-dir__label']);
    $html .= html_writer::start_tag('select', [
        'id' => $id,
        'class' => 'aicc-venue-dir__select',
    ]);
    $html .= html_writer::tag(
        'option',
        get_string('venue_dir_filter_all', 'local_tm_certification'),
        ['value' => '']
    );
    $html .= html_writer::end_tag('select');
    $html .= html_writer::end_div();
    return $html;
}
