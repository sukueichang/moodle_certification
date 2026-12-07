<?php
/**
 * Autonomous AICC P1 engineering checks (no Moodle bootstrap).
 *
 * Covers pure logic: national ID validate/mask, CSV formula neutralise,
 * query-log masking patterns. Moodle DB/ACL/API integration remains for
 * AICC test-site verification.
 *
 * Usage: php tools/aicc_p1_acceptance_test.php
 */

define('MOODLE_INTERNAL', true);

if (!class_exists('core_text', false)) {
    class core_text {
        public static function strtoupper($t) {
            $t = (string)$t;
            return function_exists('mb_strtoupper') ? mb_strtoupper($t, 'UTF-8') : strtoupper($t);
        }
        public static function strtolower($t) {
            $t = (string)$t;
            return function_exists('mb_strtolower') ? mb_strtolower($t, 'UTF-8') : strtolower($t);
        }
        public static function strlen($t) {
            $t = (string)$t;
            return function_exists('mb_strlen') ? mb_strlen($t, 'UTF-8') : strlen($t);
        }
        public static function substr($t, $start, $len = null) {
            $t = (string)$t;
            if (function_exists('mb_substr')) {
                return $len === null ? mb_substr($t, $start, null, 'UTF-8') : mb_substr($t, $start, $len, 'UTF-8');
            }
            return $len === null ? substr($t, $start) : substr($t, $start, $len);
        }
    }
}

require_once dirname(__DIR__) . '/local_tm_certification/classes/national_id_helper.php';

use local_tm_certification\national_id_helper;

$fail = 0;
function expect_true($cond, $msg) {
    global $fail;
    if ($cond) {
        echo "OK  $msg\n";
    } else {
        echo "FAIL $msg\n";
        $fail++;
    }
}

// --- Spec #5 format / checksum ---
expect_true(national_id_helper::is_valid('A123456789'), 'valid A123456789');
expect_true(national_id_helper::normalize('a123456789') === 'A123456789', 'normalize upper');
expect_true(national_id_helper::validate('A123456788') === ['error_nationalid_checksum'], 'bad checksum');
expect_true(national_id_helper::validate('1234567890') === ['error_nationalid_format'], 'bad format');
expect_true(national_id_helper::validate('') === [], 'empty optional ok');

// --- Spec #7 / #8 mask ---
expect_true(national_id_helper::mask('A123456789') === 'A******789', 'mask national id');
expect_true(national_id_helper::mask('') === '', 'mask empty');

// --- Spec #14 query mask ---
$em = national_id_helper::mask_query_value('email', 'ming.wang@example.com');
expect_true(strpos($em, '@') !== false && strpos($em, 'ming') === false, 'email query masked local');
$nm = national_id_helper::mask_query_value('nationalid', 'A123456789');
expect_true($nm === 'A******789', 'nid query masked');

// --- Spec C6 CSV formula injection ---
expect_true(national_id_helper::csv_neutralize('=CMD()') === "'=CMD()", 'formula =');
expect_true(national_id_helper::csv_neutralize('+1234') === "'+1234", 'formula +');
expect_true(national_id_helper::csv_neutralize('-1+2') === "'-1+2", 'formula -');
expect_true(national_id_helper::csv_neutralize('@sum') === "'@sum", 'formula @');
expect_true(national_id_helper::csv_neutralize('王小明') === '王小明', 'safe name unchanged');

// --- API contract file present ---
$contract = dirname(__DIR__) . '/docs/aicc/API_INTERFACE_CONTRACT.md';
expect_true(is_file($contract), 'API contract file exists');
$cbody = file_get_contents($contract);
expect_true(strpos($cbody, 'PROPOSED') !== false || strpos($cbody, 'Proposed') !== false, 'contract marked Proposed');
expect_true(strpos($cbody, 'account_query.php') !== false, 'contract lists account_query');
expect_true(strpos($cbody, 'captcha.php') !== false, 'contract lists captcha');
expect_true(strpos($cbody, 'password_reset.php') !== false, 'contract lists password_reset');
expect_true(strpos($cbody, 'resetToken') !== false, 'contract documents resetToken');
expect_true(strpos($cbody, 'email_too_short') !== false, 'contract documents email_too_short');
expect_true(strpos($cbody, 'sesskey_invalid') !== false, 'contract documents sesskey_invalid');
expect_true(strpos($cbody, 'apiBaseUrl') !== false, 'contract documents apiBaseUrl');

// --- Critical implementation files ---
$root = dirname(__DIR__) . '/local_tm_certification';

$svc = file_get_contents($root . '/classes/account_query_service.php');
expect_true(strpos($svc, 'core_login_process_password_reset') !== false, 'service uses native reset');
expect_true(strpos($svc, 'CFG_PRIVACY_ACK') !== false, 'privacy ack gate present');
expect_true(strpos($svc, 'issue_reset_token') !== false, 'reset token issuer present');

$pwapi = file_get_contents($root . '/api/v1/password_reset.php');
expect_true(strpos($pwapi, 'resetToken') !== false, 'password_reset API takes resetToken');
expect_true(strpos($pwapi, 'usernameOrEmail') === false, 'password_reset API rejects legacy identity field');

foreach ([
    'classes/national_id_manager.php',
    'classes/national_id_backfill.php',
    'classes/account_query_service.php',
    'classes/captcha_manager.php',
    'admin/nationalid_backfill.php',
    'admin/account_query.php',
    'admin/roster.php',
    'api/v1/status.php',
    'api/v1/captcha.php',
    'api/v1/account_query.php',
    'api/v1/password_reset.php',
    'api/v1/api_lib.php',
    'version.php',
] as $rel) {
    expect_true(is_file($root . '/' . $rel), "file $rel");
}

$ver = file_get_contents($root . '/version.php');
expect_true(strpos($ver, 'AICC') !== false, 'version release labelled AICC');
expect_true(preg_match("/plugin->version\s*=\s*(\d+)/", $ver, $m) && (int)$m[1] >= 2026120704, 'version >= 2026120704');
expect_true(strpos($ver, '0.13.4-AICC') !== false, 'release 0.13.4-AICC');

// PHP lint sample
$lintfiles = [
    $root . '/classes/national_id_helper.php',
    $root . '/classes/national_id_manager.php',
    $root . '/classes/account_query_service.php',
    $root . '/api/v1/api_lib.php',
    $root . '/api/v1/password_reset.php',
    $root . '/admin/account_query.php',
    $root . '/admin/roster.php',
];
foreach ($lintfiles as $f) {
    $out = [];
    $code = 0;
    exec('php -l ' . escapeshellarg($f) . ' 2>&1', $out, $code);
    expect_true($code === 0, 'php -l ' . basename($f));
}

echo $fail === 0 ? "\nAUTONOMOUS ACCEPTANCE: PASS ($fail failures)\n" : "\nAUTONOMOUS ACCEPTANCE: FAIL ($fail failures)\n";
exit($fail === 0 ? 0 : 1);
