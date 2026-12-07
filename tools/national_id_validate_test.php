<?php
/**
 * Standalone national-ID checksum/mask tests (no Moodle bootstrap).
 *
 * Usage: php tools/national_id_validate_test.php
 */

$lettermap = [
    'A' => 10, 'B' => 11, 'C' => 12, 'D' => 13, 'E' => 14, 'F' => 15, 'G' => 16, 'H' => 17,
    'I' => 34, 'J' => 18, 'K' => 19, 'L' => 20, 'M' => 21, 'N' => 22, 'O' => 35, 'P' => 23,
    'Q' => 24, 'R' => 25, 'S' => 26, 'T' => 27, 'U' => 28, 'V' => 29, 'W' => 32, 'X' => 30,
    'Y' => 31, 'Z' => 33,
];

function nid_normalize($raw) {
    $raw = strtoupper(preg_replace('/[\s\-]/', '', trim($raw)));
    return $raw;
}

function nid_checksum_ok($value, $lettermap) {
    if (!preg_match('/^[A-Z][0-9]{9}$/', $value)) {
        return false;
    }
    if (!isset($lettermap[$value[0]])) {
        return false;
    }
    $code = $lettermap[$value[0]];
    $sum = intdiv($code, 10) * 1 + ($code % 10) * 9;
    $weights = [8, 7, 6, 5, 4, 3, 2, 1, 1];
    for ($i = 0; $i < 9; $i++) {
        $sum += ((int)$value[$i + 1]) * $weights[$i];
    }
    return ($sum % 10) === 0;
}

function nid_mask($value) {
    $value = nid_normalize($value);
    if ($value === '') {
        return '';
    }
    return $value[0] . str_repeat('*', max(0, strlen($value) - 4)) . substr($value, -3);
}

$fail = 0;
function assert_true($cond, $msg) {
    global $fail;
    if ($cond) {
        echo "OK  $msg\n";
    } else {
        echo "FAIL $msg\n";
        $fail++;
    }
}

$valid = 'A123456789';
assert_true(nid_checksum_ok($valid, $lettermap), 'A123456789 checksum');
assert_true(nid_mask($valid) === 'A******789', 'mask A******789');
assert_true(nid_normalize('a123456789') === 'A123456789', 'normalize upper');
assert_true(!nid_checksum_ok('A123456788', $lettermap), 'bad checksum rejected');
assert_true(!nid_checksum_ok('1234567890', $lettermap), 'no letter rejected');
assert_true(!nid_checksum_ok('A12345', $lettermap), 'short rejected');

echo $fail === 0 ? "\nAll tests passed.\n" : "\n$fail test(s) failed.\n";
exit($fail === 0 ? 0 : 1);
