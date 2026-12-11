<?php
/**
 * Local checks for Google Maps link parsing. No network.
 */
define('CLI_SCRIPT', true);
require 'D:/aicc-moodle-qa/moodle/config.php';
require_once($CFG->dirroot . '/local/tm_certification/classes/map_url.php');

use local_tm_certification\map_url;

$failures = 0;
function check_case($label, $result, $ok, $precision) {
    global $failures;
    $gotok = !empty($result['ok']);
    $gotprecision = isset($result['precision']) ? $result['precision'] : '';
    $reason = isset($result['reason']) ? $result['reason'] : '';
    if ($gotok !== $ok || ($ok && $gotprecision !== $precision) || (!$ok && $reason !== $precision)) {
        $failures++;
        echo "FAIL $label " . json_encode($result) . "\n";
        return;
    }
    echo "PASS $label\n";
}

$place = 'https://www.google.com/maps/place/Kaohsiung/@22.6000,120.3000,17z/data=!3d22.627300!4d120.301400';
$parsed = map_url::parse($place);
check_case('place-pin', $parsed, true, 'place');
if (!empty($parsed['ok']) && (abs($parsed['latitude'] - 22.6273) > 0.0001 || abs($parsed['longitude'] - 120.3014) > 0.0001)) {
    $failures++;
    echo "FAIL place-pin-values\n";
} else {
    echo "PASS place-pin-values\n";
}

check_case('map-center', map_url::parse('https://www.google.com/maps/@22.627300,120.301400,17z'), true, 'center');
check_case('query-pair', map_url::parse('https://www.google.com/maps/search/?api=1&query=22.6273,120.3014'), true, 'place');
check_case('text-query', map_url::parse('https://www.google.com/maps/search/?api=1&query=Kaohsiung+Harbor'), false, 'nocoords');
check_case('short', map_url::parse('https://maps.app.goo.gl/abc123'), false, 'short');
check_case('http', map_url::parse('http://www.google.com/maps/@22.6,120.3,17z'), false, 'rejected');
check_case('other-host', map_url::parse('https://evil.example/maps/@22.6,120.3,17z'), false, 'rejected');
check_case('userinfo', map_url::parse('https://user:pass@www.google.com/maps/@22.6,120.3,17z'), false, 'rejected');
check_case('lookalike', map_url::parse('https://google.com.evil.test/maps/@22.6,120.3,17z'), false, 'rejected');

$expanded = map_url::resolve('https://maps.app.goo.gl/abc123', function () {
    return 'https://www.google.com/maps/place/Test/@22.1,120.1,17z/data=!3d22.500000!4d120.250000';
});
check_case('expand-to-place', $expanded, true, 'place');

$blocked = map_url::resolve('https://maps.app.goo.gl/abc123', function () {
    return 'https://evil.example/steal';
});
check_case('expand-rejects-other-host', $blocked, false, 'rejected');

$offline = map_url::resolve('https://maps.app.goo.gl/abc123', function () {
    return '';
});
check_case('expand-offline', $offline, false, 'offline');

if ($failures > 0) {
    echo "RESULT FAIL $failures\n";
    exit(1);
}
echo "RESULT PASS\n";
exit(0);
