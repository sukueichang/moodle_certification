<?php
/**
 * 0.23.4-AICC regression: password lang strings, header lang switch,
 * roster institution column, national ID modal (no stored NID in list).
 *
 * Usage: php tools/aicc_0234_regression_test.php
 *
 * @package    local_tm_certification
 */

define('MOODLE_INTERNAL', true);
if (!defined('SITEID')) {
    define('SITEID', 1);
}

$results = [];
$fail = 0;

function aicc_check($id, $ok, $detail) {
    global $results, $fail;
    $results[] = [
        'id' => $id,
        'result' => $ok ? 'PASS' : 'FAIL',
        'detail' => $detail,
    ];
    if (!$ok) {
        $fail++;
    }
}

$pluginroot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'local_tm_certification';
$version = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'version.php');
$account = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'account.php');
$dash = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'dashboard_helper.php');
$roster = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'roster.php');
$ajax = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'nid_roster_ajax.php');
$nidcls = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'national_id_roster.php');
$nidmgr = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'national_id_manager.php');
$js = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'javascript' . DIRECTORY_SEPARATOR . 'nid_roster.js');
$ops = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'styles' . DIRECTORY_SEPARATOR . 'ops_pages.css');
$dashcss = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'styles_dashboard.css');
$loginview = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'login_view.php');
$enrol = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'enrol.php');
$batch = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'batch_helper.php');
$export = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'roster_export.php');
$en = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR . 'en' . DIRECTORY_SEPARATOR . 'local_tm_certification.php');
$zhtw = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR . 'zh_tw' . DIRECTORY_SEPARATOR . 'local_tm_certification.php');
$zhcn = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR . 'zh_cn' . DIRECTORY_SEPARATOR . 'local_tm_certification.php');

aicc_check(
    'VER-0234',
    strpos($version, '2026121007') !== false && strpos($version, '0.23.4-AICC') !== false,
    'plugin version is 0.23.4-AICC / 2026121007'
);

aicc_check(
    'BUG007-NO-CORE-MISSING',
    strpos($account, "get_string('newpasswordagain'") === false
        && strpos($account, "get_string('oldpassword'") === false
        && strpos($account, "get_string('newpassword'") === false,
    'account.php does not call missing Moodle 3.10 password string ids'
);

aicc_check(
    'BUG007-PLUGIN-LABELS',
    strpos($account, "get_string('aicc_account_password_current_label', 'local_tm_certification')") !== false
        && strpos($account, "get_string('aicc_account_password_new_label', 'local_tm_certification')") !== false
        && strpos($account, "get_string('aicc_account_password_confirm_label', 'local_tm_certification')") !== false
        && strpos($en, "Current password") !== false
        && strpos($en, "New password") !== false
        && strpos($en, "Confirm new password") !== false
        && strpos($zhtw, "目前密碼") !== false
        && strpos($zhtw, "新密碼") !== false
        && strpos($zhtw, "確認新密碼") !== false,
    'password field labels are plugin strings with required EN/ZH copy'
);

preg_match_all("/get_string\\('([^']+)'(?:,\\s*'([^']+)')?/", $account, $m, PREG_SET_ORDER);
$missing = [];
foreach ($m as $call) {
    $key = $call[1];
    $comp = isset($call[2]) ? $call[2] : 'moodle';
    if ($comp !== 'local_tm_certification') {
        continue;
    }
    $needle = "\$string['" . $key . "']";
    if (strpos($en, $needle) === false || strpos($zhtw, $needle) === false) {
        $missing[] = $key;
    }
}
aicc_check(
    'BUG007-ACCOUNT-KEYS',
    empty($missing),
    empty($missing) ? 'all account.php plugin get_string keys exist in en+zh_tw' : 'missing: ' . implode(', ', $missing)
);

aicc_check(
    'UI001-HEADER-NO-SWITCH',
    strpos($dash, 'aicc-lang-switch') === false
        && strpos($dash, 'lang_switch.php') === false
        && strpos($dash, 'aicc_lang_switch') === false
        && strpos($dash, 'shell_header_tools') !== false
        && strpos($dashcss, '.aicc-shell__tools') !== false,
    'shared header has no language switch; tools wrapper hidden on desktop'
);

aicc_check(
    'UI001-LOGIN-KEPT',
    strpos($loginview, 'aicc-login__lang') !== false
        && strpos($loginview, 'langset') !== false
        && strpos($account, "get_string('aicc_account_language_save'") !== false,
    'login page language switch and account language settings remain'
);

aicc_check(
    'ENH004-INSTITUTION',
    strpos($roster, "get_string('roster_col_institution'") !== false
        && strpos($roster, '$row->institution') !== false
        && strpos($roster, "u.institution") === false
        && strpos(file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'enrolment_manager.php'), 'u.institution') !== false
        && strpos($en, "\$string['roster_col_institution'] = 'Institution'") !== false
        && strpos($zhtw, "\$string['roster_col_institution'] = '所屬單位'") !== false,
    'roster shows institution from existing get_session_roster query between NID and email'
);

aicc_check(
    'ENH004-NO-EXPORT-CHANGE',
    strpos($export, 'nationalid') === false,
    'roster export file is unchanged for national ID'
);

aicc_check(
    'ENH005-NO-INLINE-FORM',
    strpos($roster, 'save_nationalid') === false
        && strpos($roster, 'name="nationalid"') === false
        && strpos($roster, 'aicc-nid-open') !== false
        && strpos($roster, 'aicc-nid-modal') !== false
        && strpos($js, 'AICC_NID_ROSTER') !== false
        && strpos($ops, '.aicc-nid-modal') !== false,
    'per-row NID inputs removed; modal + 補登 button present'
);

aicc_check(
    'ENH005-NO-STORED-NID-HTML',
    strpos($roster, 'national_id_manager::get_raw') === false
        && strpos($roster, 'national_id_helper::mask') === false
        && strpos($roster, 'has_value_map') !== false
        && strpos($roster, 'can_edit_map') !== false
        && strpos($roster, 'national_id_manager::can_edit($uid)') === false
        && strpos($js, 'data-nationalid') === false
        && strpos($nidmgr, 'function has_value_map') !== false
        && strpos($nidmgr, 'function can_edit_map') !== false
        && strpos($nidmgr, 'SELECT userid, id') !== false,
    'list HTML has status only; presence and edit ACL are batched without NID values'
);

$previewchunk = '';
if (preg_match('/function preview\(.*?function confirm\(/s', $nidcls, $pm)) {
    $previewchunk = $pm[0];
}
aicc_check(
    'ENH005-PREVIEW-NO-WRITE',
    $previewchunk !== ''
        && strpos($previewchunk, 'set_for_user') === false
        && strpos($previewchunk, 'aicc_nid_roster_preview') !== false
        && strpos($nidcls, 'function confirm') !== false
        && strpos($nidcls, 'set_for_user') !== false
        && strpos($nidcls, 'unset($SESSION->aicc_nid_roster_preview)') !== false,
    'preview stores session token only; confirm writes via national_id_manager'
);

aicc_check(
    'ENH005-AJAX-GUARD',
    strpos($ajax, "define('AJAX_SCRIPT', true)") !== false
        && strpos($ajax, 'require_login()') !== false
        && strpos($ajax, '$PAGE->set_context') !== false
        && strpos($ajax, 'require_sesskey()') !== false
        && strpos($nidcls, 'assert_roster_target') !== false
        && strpos($nidcls, 'can_edit') !== false
        && strpos($nidcls, 'nationalid_roster_empty') !== false,
    'AJAX uses sesskey, context, roster ACL, and empty input never clears'
);

aicc_check(
    'ENH005-NO-CLEAR',
    strpos($nidcls, 'can_clear') === false
        && strpos($nidcls, "set_for_user(\$userid, '',") === false,
    'roster modal does not call clear'
);

aicc_check(
    'INV001-BATCH-FILL-ONLY',
    strpos($batch, 'function apply_optional_nationalid') !== false
        && strpos($batch, 'NID_STATUS_CONFLICT') !== false
        && strpos($enrol, "addElement('text', 'nationalid'") !== false,
    'enrol CSV/single still fill-only and never auto-overwrite'
);

aicc_check(
    'LANG-ZHCN',
    strpos($zhcn, "\$string['aicc_account_password_current_label']") !== false
        && strpos($zhcn, "\$string['roster_col_institution']") !== false
        && strpos($zhcn, "\$string['nationalid_roster_backfill']") !== false,
    'zh_cn has 0.23.4 strings'
);

$lines = [];
foreach ($results as $row) {
    $line = $row['id'] . ' ' . $row['result'] . ' ' . $row['detail'];
    $lines[] = $line;
    echo $line . PHP_EOL;
}
$summary = ($fail === 0) ? 'PASS' : 'FAIL';
echo $summary . ' ' . (count($results) - $fail) . '/' . count($results) . PHP_EOL;

$evidenceDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'docs' . DIRECTORY_SEPARATOR . 'aicc'
    . DIRECTORY_SEPARATOR . 'material-center' . DIRECTORY_SEPARATOR . 'evidence';
if (!is_dir($evidenceDir)) {
    mkdir($evidenceDir, 0777, true);
}
file_put_contents(
    $evidenceDir . DIRECTORY_SEPARATOR . '0234_regression.json',
    json_encode(
        [
            'summary' => $summary,
            'pass' => count($results) - $fail,
            'fail' => $fail,
            'php' => PHP_VERSION,
            'results' => $results,
        ],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    )
);

exit($fail === 0 ? 0 : 1);
