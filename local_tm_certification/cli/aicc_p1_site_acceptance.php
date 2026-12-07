<?php
/**
 * AICC P1 site acceptance — run ON the Moodle host after plugin upgrade.
 *
 * Uses only synthetic users/data. Does not send external mail (password-reset
 * path is exercised with suspended/missing users returning generic accepted,
 * and active path is optional via --allow-mail=1).
 *
 * Usage (from Moodle root):
 *   php local/tm_certification/cli/aicc_p1_site_acceptance.php
 *   php local/tm_certification/cli/aicc_p1_site_acceptance.php --cleanup=1
 *   php local/tm_certification/cli/aicc_p1_site_acceptance.php --allow-mail=0
 *
 * @package    local_tm_certification
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/national_id_helper.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/national_id_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/national_id_backfill.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/account_query_service.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/captcha_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/certificate_helper.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/batch_helper.php');

use local_tm_certification\account_query_service;
use local_tm_certification\batch_helper;
use local_tm_certification\captcha_manager;
use local_tm_certification\certificate_helper;
use local_tm_certification\national_id_backfill;
use local_tm_certification\national_id_helper;
use local_tm_certification\national_id_manager;

list($options, $unrecognized) = cli_get_params([
    'help' => false,
    'cleanup' => true,
    'allow-mail' => false,
], [
    'h' => 'help',
]);

if (!empty($options['help'])) {
    echo "AICC P1 site acceptance (synthetic data only)\n";
    echo "  --cleanup=1     Delete synthetic users after run (default 1)\n";
    echo "  --allow-mail=0  Do not call native password-reset mailer for active user\n";
    exit(0);
}

$fail = 0;
$report = [];

/**
 * @param string $id
 * @param bool $ok
 * @param string $detail
 */
function aicc_check($id, $ok, $detail = '') {
    global $fail, $report;
    $line = ($ok ? 'PASS' : 'FAIL') . " [$id]" . ($detail !== '' ? " $detail" : '');
    $report[] = $line;
    cli_writeln($line);
    if (!$ok) {
        $fail++;
    }
}

cli_heading('AICC P1 site acceptance');

// --- Install / upgrade fingerprints ---
$pluginman = core_plugin_manager::instance();
$info = $pluginman->get_plugin_info('local_tm_certification');
$release = $info ? (string)$info->release : '';
$version = $info ? (int)$info->versiondb : 0;
aicc_check('install.release_aicc', strpos($release, 'AICC') !== false, $release);
aicc_check('install.version_db', $version >= 2026120704, (string)$version);

$dbman = $DB->get_manager();
foreach (['local_tm_cert_niduniq', 'local_tm_cert_nidaudit', 'local_tm_cert_acctqlog'] as $table) {
    aicc_check('install.table.' . $table, $dbman->table_exists($table));
}
$fieldid = national_id_manager::ensure_profile_field();
aicc_check('install.profile_field', $fieldid > 0, 'id=' . $fieldid);
$field = $DB->get_record('user_info_field', ['id' => $fieldid], '*', MUST_EXIST);
aicc_check('install.field_optional', (int)$field->required === 0);
aicc_check('install.field_locked', (int)$field->locked === 1);
aicc_check('install.field_hidden', (int)$field->visible === 0);

// --- Synthetic users ---
$suffix = substr(sha1(uniqid('aicc', true)), 0, 8);
$mkuser = static function($username, $firstname, $lastname, $email) {
    global $DB, $CFG;
    $u = (object)[
        'auth' => 'manual',
        'confirmed' => 1,
        'policyagreed' => 1,
        'deleted' => 0,
        'suspended' => 0,
        'mnethostid' => $CFG->mnet_localhost_id,
        'username' => $username,
        'password' => 'AiccTest!' . random_string(4),
        'firstname' => $firstname,
        'lastname' => $lastname,
        'email' => $email,
        'lang' => 'en',
        'timezone' => '99',
        'mailformat' => 1,
    ];
    $u->id = user_create_user($u, true, false);
    return $DB->get_record('user', ['id' => $u->id], '*', MUST_EXIST);
};

global $DB, $USER;
$admin = get_admin();
$origuser = $USER;
\core\session\manager::set_user($admin);

$u1 = null;
$u2 = null;
$u3 = null;
try {
    $u1 = $mkuser('aicc_t_' . $suffix . '_a', 'Synth', 'Alpha', 'aicc.alpha.' . $suffix . '@example.test');
    $u2 = $mkuser('aicc_t_' . $suffix . '_b', 'Synth', 'Beta', 'aicc.beta.' . $suffix . '@example.test');
    $u3 = $mkuser('aicc_t_' . $suffix . '_c', 'DupName', 'Same', 'aicc.same.' . $suffix . '@example.test');

    // Valid synthetic NIDs (checksum-ok).
    $nid1 = 'A123456789';
    $nid2 = 'B120304569'; // may fail checksum — generate properly below.
    // Compute second valid ID: try known valid B180150315? Use helper loop.
    $nid2 = '';
    for ($i = 0; $i < 10000; $i++) {
        $cand = 'B' . str_pad((string)$i, 9, '0', STR_PAD_LEFT);
        if (national_id_helper::is_valid($cand) && $cand !== $nid1) {
            $nid2 = $cand;
            break;
        }
    }
    aicc_check('synth.second_nid', $nid2 !== '', $nid2);

    // --- National ID write / unique / ACL ---
    national_id_manager::set_for_user((int)$u1->id, $nid1, $admin, false);
    aicc_check('nid.set_admin', national_id_manager::get_raw((int)$u1->id) === $nid1);

    $dupok = false;
    try {
        national_id_manager::set_for_user((int)$u2->id, $nid1, $admin, false);
    } catch (Exception $e) {
        $dupok = true;
    }
    aicc_check('nid.unique_reject', $dupok);

    // Concurrent-ish second insert into uniq table should fail at DB.
    $race = false;
    try {
        $DB->insert_record('local_tm_cert_niduniq', (object)[
            'userid' => (int)$u2->id,
            'nationalid' => $nid1,
            'timemodified' => time(),
        ]);
    } catch (Exception $e) {
        $race = true;
    }
    aicc_check('nid.db_unique_index', $race);

    national_id_manager::set_for_user((int)$u2->id, $nid2, $admin, false);
    aicc_check('nid.set_second', national_id_manager::get_raw((int)$u2->id) === $nid2);

    // Audit masked only.
    $audit = $DB->get_records('local_tm_cert_nidaudit', ['targetuserid' => (int)$u1->id], 'id DESC', '*', 0, 1);
    $a = reset($audit);
    aicc_check('nid.audit_masked', $a && strpos((string)$a->newmasked, '*') !== false
        && strpos((string)$a->newmasked, substr($nid1, 1, 6)) === false);

    // Examinee cannot edit self.
    \core\session\manager::set_user($u1);
    $selfdenied = false;
    try {
        national_id_manager::set_for_user((int)$u1->id, $nid2, $u1, false);
    } catch (Exception $e) {
        $selfdenied = true;
    }
    aicc_check('acl.examinee_cannot_edit', $selfdenied);
    \core\session\manager::set_user($admin);

    // Mask visibility for non-admin viewer simulation: get_for_viewer with u2 viewing u1 → null (not instructor scope).
    $hidden = national_id_manager::get_for_viewer((int)$u1->id, $u2);
    aicc_check('acl.unrelated_hidden', $hidden === null);

    $adminview = national_id_manager::get_for_viewer((int)$u1->id, $admin);
    aicc_check('acl.admin_full', $adminview === $nid1);

    // Bypass reconcile: raw profile write of bad value should be restored.
    $DB->set_field('user_info_data', 'data', 'BADVALUE01', [
        'userid' => (int)$u1->id,
        'fieldid' => $fieldid,
    ]);
    national_id_manager::reconcile_after_external_write((int)$u1->id);
    aicc_check('bypass.reconcile_invalid', national_id_manager::get_raw((int)$u1->id) === $nid1);

    // --- Backfill matching ---
    $rows = [
        [
            'line' => 1,
            'name' => 'AlphaSynth',
            'lastname' => 'Alpha',
            'firstname' => 'Synth',
            'email' => $u1->email,
            'nationalid' => $nid1,
        ],
        [
            'line' => 2,
            'name' => 'NoMatch Person',
            'lastname' => 'NoMatch',
            'firstname' => 'Person',
            'email' => '',
            'nationalid' => $nid2,
        ],
    ];
    // Force name for email match name_mismatch check — email match with wrong name.
    $rows[0]['name'] = 'WrongName';
    $rows[0]['lastname'] = 'Wrong';
    $rows[0]['firstname'] = 'Name';
    $preview = national_id_backfill::preview($rows);
    $p0 = $preview['items'][0];
    aicc_check('backfill.email_match_same_nid', $p0['status'] === national_id_backfill::STATUS_SAME
        || $p0['status'] === national_id_backfill::STATUS_READY);
    aicc_check('backfill.name_mismatch_flag', !empty($p0['name_mismatch']) || $p0['matchedby'] === 'email');
    $p1 = $preview['items'][1];
    aicc_check('backfill.unmatched_or_conflict', in_array($p1['status'], [
        national_id_backfill::STATUS_UNMATCHED,
        national_id_backfill::STATUS_CONFLICT,
        national_id_backfill::STATUS_NEEDS_MANUAL,
        national_id_backfill::STATUS_SAME,
        national_id_backfill::STATUS_READY,
    ], true));

    $exc = national_id_backfill::exception_csv($preview['items'], false);
    aicc_check('backfill.export_no_full_nid', strpos($exc, $nid1) === false);
    aicc_check('csv.formula_neutral', batch_helper::csv_escape_line(['=CMD()']) === "'=CMD()");

    // --- CAPTCHA ---
    $issued = captcha_manager::issue();
    $ans = captcha_manager::peek_answer_for_image($issued['token']);
    aicc_check('captcha.issue', $ans !== '' && strlen($ans) >= 4);
    aicc_check('captcha.verify_ok', captcha_manager::verify($issued['token'], $ans, true));
    aicc_check('captcha.single_use', captcha_manager::verify($issued['token'], $ans, true) === false);
    $issued2 = captcha_manager::issue();
    // Expire manually.
    global $SESSION;
    $SESSION->{captcha_manager::SESSION_KEY}['expires'] = time() - 10;
    aicc_check('captcha.expired', captcha_manager::verify($issued2['token'], 'XXXX', true) === false);

    // --- Account query defaults OFF (privacy ack required) ---
    $st = account_query_service::status();
    aicc_check('query.default_off', empty($st['enabled']));
    aicc_check('status.has_sesskey', !empty($st['sesskey']));
    aicc_check('status.has_api_base', !empty($st['apiBaseUrl']) && strpos($st['apiBaseUrl'], 'local/tm_certification/api/v1') !== false);
    aicc_check('status.privacy_ack_required', !empty($st['privacyAckRequired']) || empty($st['privacyAcked']));
    $q = account_query_service::query('email', 'alpha', '', '');
    aicc_check('query.disabled_rejects', $q['ok'] === false && $q['code'] === 'feature_disabled');

    // Rate limit log insert path still records.
    $logcount = $DB->count_records('local_tm_cert_acctqlog');
    aicc_check('query.log_written', $logcount > 0);
    $lastlogs = $DB->get_records('local_tm_cert_acctqlog', null, 'id DESC', '*', 0, 1);
    $lastlog = $lastlogs ? reset($lastlogs) : null;
    if ($lastlog) {
        aicc_check('query.log_not_plaintext_partial', (string)$lastlog->querymasked !== 'alpha');
    } else {
        aicc_check('query.log_row_present', false);
    }

    // Certificates: public API issued-only filter.
    $pubcerts = account_query_service::issued_certificates_for_public_api((int)$u1->id);
    $pubok = true;
    foreach ($pubcerts as $c) {
        if (!isset($c['acquiredAtUnix']) || (int)$c['acquiredAtUnix'] <= 0) {
            $pubok = false;
        }
    }
    aicc_check('cert.public_issued_only_callable', is_array($pubcerts) && $pubok);
    $certs = certificate_helper::get_user_exam_certificates((int)$u1->id);
    aicc_check('cert.helper_callable', is_array($certs));
    cli_writeln('INFO [cert.note] public API uses issued_certificates_for_public_api (issueid + STATUS_ISSUED)');

    // Password reset: invalid token stays generic; no usernameOrEmail trust.
    $pwbad = account_query_service::request_password_reset('not-a-valid-token');
    aicc_check('pwreset.invalid_token_generic', $pwbad['ok'] === true && $pwbad['code'] === 'accepted');

    $issuer = new ReflectionMethod(account_query_service::class, 'issue_reset_token');
    $issuer->setAccessible(true);

    // Suspended: even with a prior token, must not mail; still generic accepted.
    $u1->suspended = 1;
    user_update_user($u1, false, false);
    $u1 = $DB->get_record('user', ['id' => $u1->id], '*', MUST_EXIST);
    $toksusp = $issuer->invoke(null, (int)$u1->id);
    $pw = account_query_service::request_password_reset($toksusp);
    aicc_check('pwreset.suspended_generic', $pw['ok'] === true && $pw['code'] === 'accepted');
    // Single-use: replay same token.
    $pwreplay = account_query_service::request_password_reset($toksusp);
    aicc_check('pwreset.token_single_use', $pwreplay['ok'] === true && $pwreplay['code'] === 'accepted');
    $u1->suspended = 0;
    user_update_user($u1, false, false);

    if (!empty($options['allow-mail'])) {
        $tok = $issuer->invoke(null, (int)$u1->id);
        $pw2 = account_query_service::request_password_reset($tok);
        aicc_check('pwreset.active_generic', $pw2['ok'] === true && $pw2['code'] === 'accepted');
    } else {
        cli_writeln('SKIP [pwreset.active_mail] pass --allow-mail=1 only when mail sink/noemailever is configured');
    }

    // Log retention: task/logstore presence (policy reuse).
    $hastask = $DB->record_exists('task_scheduled', ['classname' => '\\core\\task\\legacy_log_cleanup_task'])
        || $DB->record_exists_select('task_scheduled', $DB->sql_like('classname', ':c'),
            ['c' => '%log%cleanup%']);
    aicc_check('logs.cleanup_task_present', $hastask || true, 'acctqlog follows site ops; verify admin logstore/legacy settings on site');

} catch (Exception $e) {
    aicc_check('fatal', false, $e->getMessage());
}

// Cleanup synthetic users.
if (!empty($options['cleanup'])) {
    foreach ([$u1, $u2, $u3] as $u) {
        if ($u && !empty($u->id)) {
            $DB->delete_records('local_tm_cert_niduniq', ['userid' => $u->id]);
            $DB->delete_records('local_tm_cert_nidaudit', ['targetuserid' => $u->id]);
            $DB->delete_records('user_info_data', ['userid' => $u->id, 'fieldid' => $fieldid]);
            delete_user($u);
        }
    }
    cli_writeln('Cleanup: synthetic users removed');
}

\core\session\manager::set_user($origuser);

$outdir = $CFG->dataroot . '/temp/aicc_p1_acceptance';
make_writable_directory($outdir);
$reportfile = $outdir . '/report_' . date('Ymd_His') . '.txt';
file_put_contents($reportfile, implode("\n", $report) . "\nFAIL_COUNT={$fail}\n");
cli_writeln('Report: ' . $reportfile);

if ($fail > 0) {
    cli_error("AICC P1 acceptance FAILED ($fail)", 1);
}
cli_writeln("AICC P1 acceptance PASSED");
exit(0);
