<?php
/**
 * Read-only Nominatim connectivity check for the AICC server.
 * One HTTPS request unless --skip-network is passed.
 * Does not print proxy passwords.
 *
 *   php aicc_0243_geocode_diag.php /path/to/moodle
 *   php aicc_0243_geocode_diag.php /path/to/moodle --skip-network
 */
define('CLI_SCRIPT', true);

$moodleroot = '';
$skip = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--skip-network') {
        $skip = true;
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

echo "php=" . PHP_VERSION . "\n";
echo "curl_extension=" . (extension_loaded('curl') ? 'yes' : 'no') . "\n";
echo "openssl_extension=" . (extension_loaded('openssl') ? 'yes' : 'no') . "\n";
if (function_exists('curl_version')) {
    $curl = curl_version();
    echo "libcurl=" . (isset($curl['version']) ? $curl['version'] : '-') . "\n";
    echo "ssl=" . (isset($curl['ssl_version']) ? $curl['ssl_version'] : '-') . "\n";
}
echo "proxy_host=" . (empty($CFG->proxyhost) ? 'none' : 'set') . "\n";
echo "proxy_port=" . (empty($CFG->proxyport) ? 'none' : (int)$CFG->proxyport) . "\n";
echo "proxy_type=" . (empty($CFG->proxytype) ? 'none' : (string)$CFG->proxytype) . "\n";
echo "proxy_user=" . (empty($CFG->proxyuser) ? 'none' : 'set') . "\n";

$host = 'nominatim.openstreetmap.org';
$resolved = gethostbyname($host);
echo "dns=" . ($resolved === $host ? 'unresolved' : 'resolved') . "\n";

if ($skip) {
    echo "network=skipped\n";
    exit(0);
}
if (!extension_loaded('curl')) {
    echo "request=curl_missing\n";
    exit(0);
}

$url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&limit=1&q=Kaohsiung';
$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 8);
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
curl_setopt($ch, CURLOPT_USERAGENT, 'AICC-local_tm_certification/0.24.3 (connectivity check)');
if (!empty($CFG->proxyhost)) {
    curl_setopt($ch, CURLOPT_PROXY, $CFG->proxyhost);
    if (!empty($CFG->proxyport)) {
        curl_setopt($ch, CURLOPT_PROXYPORT, (int)$CFG->proxyport);
    }
}
$body = curl_exec($ch);
$errno = curl_errno($ch);
$error = curl_error($ch);
$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$verify = (int)curl_getinfo($ch, CURLINFO_SSL_VERIFYRESULT);
curl_close($ch);
echo "http=" . $code . "\n";
echo "curl_errno=" . $errno . "\n";
echo "curl_error=" . ($error === '' ? '-' : $error) . "\n";
echo "ssl_verify_result=" . $verify . "\n";
$decoded = is_string($body) ? json_decode($body, true) : null;
$haspoint = is_array($decoded) && isset($decoded[0]['lat'], $decoded[0]['lon']);
echo "nominatim_point=" . ($haspoint ? 'yes' : 'no') . "\n";
exit(0);
