<?php
/**
 * A/B + fault-injection checks for session delete (0.26.8).
 *
 *   php admin/cli/cfg.php  # (ensure Moodle CLI env)
 *   php local/tm_certification/cli/aicc_session_delete_ab_test.php
 *   php local/tm_certification/cli/aicc_session_delete_ab_test.php --run
 *
 * Without --run: writes NOT VERIFIED plan JSON only.
 *
 * @package local_tm_certification
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/session_delete_service.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/enrolment_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/session_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/rollcall_manager.php');

use local_tm_certification\enrolment_manager;
use local_tm_certification\rollcall_manager;
use local_tm_certification\session_delete_service;
use local_tm_certification\session_manager;

list($options, $unrecognized) = cli_get_params([
    'run' => false,
    'help' => false,
], ['h' => 'help']);

if (!empty($options['help'])) {
    echo "AICC 0.26.8 session delete A/B + fault injection\n  --run  Execute DB fixtures\n";
    exit(0);
}

$report = [
    'version' => '0.26.8-AICC',
    'when' => date('c'),
    'moodle' => $CFG->version ?? null,
    'results' => [],
];

function aicc_ab_result(array &$report, string $name, bool $ok, string $detail = '', string $status = ''): void {
    if ($status === '') {
        $status = $ok ? 'PASS' : 'FAIL';
    }
    $report['results'][] = [
        'name' => $name,
        'ok' => $ok,
        'detail' => $detail,
        'status' => $status,
    ];
    cli_writeln('[' . $status . '] ' . $name . ($detail !== '' ? " — $detail" : ''));
}

function aicc_ab_write_report(array $report): string {
    global $CFG;
    $outdir = $CFG->dataroot . '/temp/aicc_session_delete_ab';
    @mkdir($outdir, 0777, true);
    $path = $outdir . '/report_' . date('Ymd_His') . '.json';
    file_put_contents($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    return $path;
}

if (empty($options['run'])) {
    cli_writeln('NOT VERIFIED on this host (no --run).');
    foreach ([
        'legacy_sessions_php_delete_denied',
        'manager_apply_blocks_true',
        'gates_block_with_rollcall',
        'phase_a_fault_no_irreversible',
        'ab_empty_session_delete',
        'ab_roster_only_path_b',
    ] as $name) {
        aicc_ab_result($report, $name, false, 'Requires --run on Moodle', 'NOT VERIFIED');
    }
    cli_writeln('Report: ' . aicc_ab_write_report($report));
    exit(0);
}

if (!is_siteadmin()) {
    // CLI cron user is often admin; otherwise refuse.
    cli_error('Run as site administrator.');
}

global $DB, $USER;

$legacy = file_get_contents($CFG->dirroot . '/local/tm_certification/admin/sessions.php');
aicc_ab_result(
    $report,
    'legacy_sessions_php_delete_denied',
    strpos($legacy, 'session_delete_legacy_denied') !== false,
    'sessions.php hard-denies action=delete'
);

$svc = file_get_contents($CFG->dirroot . '/local/tm_certification/classes/session_delete_service.php');
aicc_ab_result(
    $report,
    'manager_apply_blocks_true',
    (bool)preg_match("/function delete_as_manager.*?apply_blocks'\\s*=>\\s*true/s", $svc),
    'delete_as_manager forces shared gates'
);

/**
 * Disposable session (+ optional unused examinee accounts). Bypasses catalog gates for test isolation.
 *
 * @return array{sessionid:int,enrolids:int[],userids:int[]}
 */
function aicc_ab_make_session(int $instructorid, int $rostercount = 0): array {
    global $DB, $USER;

    $now = time();
    $row = (object)[
        'courseid' => 1,
        'name' => 'AICC-AB-' . $now . '-' . random_string(4),
        'certlevel' => 'basic',
        'venueid' => null,
        'venue' => 'AB-TEST',
        'starttime' => $now + DAYSECS,
        'endtime' => $now + DAYSECS + HOURSECS,
        'instructorid' => $instructorid > 0 ? $instructorid : (int)$USER->id,
        'status' => session_manager::STATUS_OPEN,
        'attendancecmid' => null,
        'attendancesessid' => null,
        'timecreated' => $now,
        'timemodified' => $now,
        'createdby' => (int)$USER->id,
    ];
    $sid = (int)$DB->insert_record('local_tm_cert_sessions', $row);

    $enrolids = [];
    $userids = [];
    for ($i = 0; $i < $rostercount; $i++) {
        $uname = '9' . str_pad((string)random_int(10000, 99999), 5, '0', STR_PAD_LEFT);
        while ($DB->record_exists('user', ['username' => $uname])) {
            $uname = '9' . str_pad((string)random_int(10000, 99999), 5, '0', STR_PAD_LEFT);
        }
        $user = create_user_record($uname, 'TestPass1!', 'manual');
        $user->firstname = 'AB';
        $user->lastname = 'T' . $i;
        $user->email = $uname . '@example.invalid';
        user_update_user($user, false);
        // Never logged in.
        $DB->set_field('user', 'firstaccess', 0, ['id' => $user->id]);
        $DB->set_field('user', 'lastaccess', 0, ['id' => $user->id]);
        $eid = enrolment_manager::add_to_session(
            $sid,
            (int)$user->id,
            (int)$USER->id,
            enrolment_manager::ENROL_APPROVED,
            false
        );
        $enrolids[] = $eid;
        $userids[] = (int)$user->id;
    }
    return ['sessionid' => $sid, 'enrolids' => $enrolids, 'userids' => $userids];
}

function aicc_ab_purge_session(array $fx): void {
    global $DB;
    if ($DB->get_manager()->table_exists('local_tm_cert_rollcall')) {
        $DB->delete_records('local_tm_cert_rollcall', ['sessionid' => $fx['sessionid']]);
    }
    $DB->delete_records('local_tm_cert_enrols', ['sessionid' => $fx['sessionid']]);
    $DB->delete_records('local_tm_cert_sessions', ['id' => $fx['sessionid']]);
    foreach ($fx['userids'] as $uid) {
        $u = $DB->get_record('user', ['id' => $uid]);
        if ($u && empty($u->deleted)) {
            delete_user($u);
        }
    }
}

try {
    $fix = aicc_ab_make_session((int)$USER->id, 1);
    rollcall_manager::mark(
        $fix['sessionid'],
        $fix['enrolids'][0],
        rollcall_manager::STATUS_PRESENT,
        (int)$USER->id,
        rollcall_manager::SOURCE_STAFF
    );
    $blocks = session_delete_service::get_block_codes($fix['sessionid']);
    aicc_ab_result($report, 'gates_block_with_rollcall', in_array('rollcall', $blocks, true), implode(',', $blocks));
    aicc_ab_purge_session($fix);

    $fx = aicc_ab_make_session((int)$USER->id, 2);
    $uids = $fx['userids'];
    $impact = session_delete_service::impact_summary($fx['sessionid']);
    session_delete_service::store_impact_fingerprint(
        (int)$USER->id,
        $fx['sessionid'],
        $impact['fingerprint'],
        $impact['enrolids']
    );
    session_delete_service::$testhooks['after_db_cancel'] = static function ($enrolid, $n) {
        if ((int)$n >= 1) {
            throw new \Exception('injected phase_a failure');
        }
    };
    $res = session_delete_service::delete_with_roster_cleanup($fx['sessionid'], (int)$USER->id, [
        'require_owner' => false,
        'apply_blocks' => true,
        'captcha_ok' => true,
        'expected_fp' => $impact['fingerprint'],
    ]);
    session_delete_service::$testhooks['after_db_cancel'] = null;
    $sessionstill = $DB->record_exists('local_tm_cert_sessions', ['id' => $fx['sessionid']]);
    $usersok = true;
    foreach ($uids as $uid) {
        if (!$DB->record_exists('user', ['id' => $uid, 'deleted' => 0])) {
            $usersok = false;
        }
    }
    // Active enrols should be restored by txn rollback.
    $active = session_delete_service::get_active_enrol_ids($fx['sessionid']);
    aicc_ab_result(
        $report,
        'phase_a_fault_no_irreversible',
        $sessionstill && $usersok && empty($res['ok']) && count($active) === 2,
        'session=' . (int)$sessionstill . ' users=' . (int)$usersok . ' active=' . count($active)
    );
    aicc_ab_purge_session($fx);

    $empty = aicc_ab_make_session((int)$USER->id, 0);
    $impact = session_delete_service::impact_summary($empty['sessionid']);
    session_delete_service::store_impact_fingerprint(
        (int)$USER->id,
        $empty['sessionid'],
        $impact['fingerprint'],
        $impact['enrolids']
    );
    $res = session_delete_service::delete_with_roster_cleanup($empty['sessionid'], (int)$USER->id, [
        'require_owner' => false,
        'apply_blocks' => true,
        'captcha_ok' => true,
        'expected_fp' => $impact['fingerprint'],
    ]);
    aicc_ab_result(
        $report,
        'ab_empty_session_delete',
        !empty($res['ok']) && !$DB->record_exists('local_tm_cert_sessions', ['id' => $empty['sessionid']]),
        (string)($res['message'] ?? '')
    );

    $b = aicc_ab_make_session((int)$USER->id, 2);
    $planned = session_delete_service::assess_roster_cleanup($b['sessionid']);
    $impact = session_delete_service::impact_summary($b['sessionid']);
    session_delete_service::store_impact_fingerprint(
        (int)$USER->id,
        $b['sessionid'],
        $impact['fingerprint'],
        $impact['enrolids']
    );
    $res = session_delete_service::delete_with_roster_cleanup($b['sessionid'], (int)$USER->id, [
        'require_owner' => false,
        'apply_blocks' => true,
        'captcha_ok' => true,
        'expected_fp' => $impact['fingerprint'],
    ]);
    $ok = !empty($res['ok']) && !$DB->record_exists('local_tm_cert_sessions', ['id' => $b['sessionid']]);
    foreach ($planned['items'] as $item) {
        $uid = (int)$item['userid'];
        $u = $DB->get_record('user', ['id' => $uid]);
        $gone = !$u || !empty($u->deleted);
        if (!empty($item['will_delete_user']) && !$gone) {
            $ok = false;
        }
        if (empty($item['will_delete_user']) && $gone) {
            $ok = false;
        }
        if ($gone && $u) {
            // Soft-deleted examinee — leave as Moodle deleted.
        } else if (!$gone) {
            delete_user($u);
        }
    }
    aicc_ab_result($report, 'ab_roster_only_path_b', $ok, (string)($res['code'] ?? $res['message'] ?? ''));

} catch (Throwable $e) {
    aicc_ab_result($report, 'fixture_error', false, $e->getMessage());
}

$fail = 0;
foreach ($report['results'] as $r) {
    if (($r['status'] ?? '') === 'FAIL' || (empty($r['ok']) && ($r['status'] ?? '') !== 'NOT VERIFIED')) {
        if (($r['status'] ?? '') === 'FAIL') {
            $fail++;
        }
    }
}
cli_writeln('Report: ' . aicc_ab_write_report($report));
exit($fail > 0 ? 1 : 0);
