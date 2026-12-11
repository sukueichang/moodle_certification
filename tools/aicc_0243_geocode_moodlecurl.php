<?php
/**
 * Compare the plugin's Moodle curl request with the earlier raw-curl check.
 * One Nominatim request (q=Kaohsiung). Optional second request with --address=.
 * Prints counts and error text only. Does not print coordinates or the address.
 *
 *   php aicc_0243_geocode_moodlecurl.php /usr/moodle/mymoodle
 *   php aicc_0243_geocode_moodlecurl.php /usr/moodle/mymoodle --address=THE_SAME_TEXT
 */

define('CLI_SCRIPT', true);

$moodleroot = '';
$address = '';
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--address=') === 0) {
        $address = substr($arg, 10);
        continue;
    }
    if ($arg !== '' && $arg[0] !== '-') {
        $moodleroot = $arg;
    }
}
if ($moodleroot === '' || !is_file($moodleroot . '/config.php')) {
    fwrite(STDERR, "Pass the Moodle root, the directory that contains config.php.\n");
    exit(1);
}

require $moodleroot . '/config.php';
require_once($CFG->libdir . '/filelib.php');

echo "php_sapi=" . PHP_SAPI . "\n";
echo "php=" . PHP_VERSION . "\n";

$helper = new \core\files\curl_security_helper();
$probe = 'https://nominatim.openstreetmap.org/search?format=jsonv2&limit=1&q=Kaohsiung';
echo "security_enabled=" . ($helper->is_enabled() ? 'yes' : 'no') . "\n";
echo "moodle_curl_blocked=" . ($helper->url_is_blocked($probe) ? 'yes' : 'no') . "\n";
$ports = isset($CFG->curlsecurityallowedport) ? trim((string)$CFG->curlsecurityallowedport) : '';
echo "allowed_ports=" . ($ports === '' ? 'empty' : str_replace(array("\r", "\n"), ',', $ports)) . "\n";
$blocked = isset($CFG->curlsecurityblockedhosts) ? (string)$CFG->curlsecurityblockedhosts : '';
$lines = array_filter(array_map('trim', explode("\n", $blocked)), 'strlen');
echo "blocked_host_lines=" . count($lines) . "\n";

/**
 * @param string $url
 * @param string $label
 */
function aicc_0243_probe($url, $label) {
    $curl = new curl();
    $curl->setHeader(array('Accept: application/json'));
    $body = $curl->get($url, array(), array(
        'CURLOPT_TIMEOUT' => 5,
        'CURLOPT_CONNECTTIMEOUT' => 5,
        'CURLOPT_FOLLOWLOCATION' => false,
        'CURLOPT_MAXREDIRS' => 0,
        'CURLOPT_USERAGENT' => 'AICC-local_tm_certification/0.24.2 (admin geocode)',
    ));
    $info = $curl->get_info();
    $code = (is_array($info) && isset($info['http_code'])) ? (int)$info['http_code'] : 0;
    $errno = (int)$curl->get_errno();
    $error = (string)$curl->error;
    if (strlen($error) > 160) {
        $error = substr($error, 0, 160);
    }
    $decoded = is_string($body) ? json_decode($body, true) : null;
    $count = is_array($decoded) ? count($decoded) : -1;
    $haslat = is_array($decoded) && isset($decoded[0]['lat'], $decoded[0]['lon']);
    echo $label . "_http=" . $code . "\n";
    echo $label . "_errno=" . $errno . "\n";
    echo $label . "_error=" . ($error === '' ? '-' : $error) . "\n";
    echo $label . "_result_count=" . $count . "\n";
    echo $label . "_has_lat=" . ($haslat ? 'yes' : 'no') . "\n";
}

aicc_0243_probe($probe, 'plugin_style');

if ($address !== '') {
    sleep(2);
    $query = array(
        'format' => 'jsonv2',
        'limit' => 1,
        'q' => $address,
    );
    $url = 'https://nominatim.openstreetmap.org/search?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    echo "address_chars=" . strlen($address) . "\n";
    aicc_0243_probe($url, 'address');
}
exit(0);
