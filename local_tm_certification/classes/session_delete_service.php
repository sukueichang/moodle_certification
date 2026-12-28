<?php
/**
 * Session delete: eligibility, roster lifecycle cleanup, captcha, audit.
 *
 * Roster cleanup reuses enrolment_manager::assess_roster_removal / remove_from_roster
 * before session_manager::delete_session (0.26.7-AICC).
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/session_manager.php');
require_once(__DIR__ . '/enrolment_manager.php');
require_once(__DIR__ . '/catalog_manager.php');
require_once(__DIR__ . '/assessment_manager.php');
require_once(__DIR__ . '/permissions_manager.php');
require_once(__DIR__ . '/certificate_helper.php');

class session_delete_service {

    public const CAPTCHA_SESSION_KEY = 'tm_cert_sessdel_captcha';
    public const IMPACT_SESSION_KEY = 'tm_cert_sessdel_impact';
    public const CAPTCHA_TTL = 300;
    public const IMPACT_TTL = 600;

    public const OUTCOME_SUCCESS = 'success';
    public const OUTCOME_DENIED = 'denied';
    public const OUTCOME_FAILED = 'failed';
    public const OUTCOME_PARTIAL = 'partial';
    /** Phase A committed; lifecycle not finished — never treat as final success. */
    public const OUTCOME_PENDING = 'pending';

    /**
     * Test-only hooks (CLI / fault injection). Keys: after_db_cancel, before_delete_session, after_lifecycle_item.
     * Invoked only when CLI_SCRIPT or PHPUNIT_TEST is defined.
     *
     * @var array<string,callable|null>
     */
    public static $testhooks = [
        'after_db_cancel' => null,
        'before_delete_session' => null,
        'after_lifecycle_item' => null,
    ];

    /** @var string Active audit opid for the current delete_with_roster_cleanup call. */
    private static $currentopid = '';

    /** @var array|null Session snapshot for audit rows after the session row is gone. */
    private static $currentsnapshot = null;

    /**
     * List-only cache filled by warm_block_codes().
     * Delete-path get_block_codes() must stay live and must not read this cache,
     * so the under-lock recheck still sees concurrent roster / score / cert changes.
     *
     * @var array<int,string[]>
     */
    private static $blockcodecache = [];

    /**
     * CLI comparison helper. Not used by web requests.
     */
    public static function reset_block_code_cache_for_cli(): void {
        if (!defined('CLI_SCRIPT') || !CLI_SCRIPT) {
            return;
        }
        self::$blockcodecache = [];
    }

    /**
     * @param mixed $fn
     */
    private static function run_testhook(string $name, ...$args): void {
        if (!defined('CLI_SCRIPT') && !defined('PHPUNIT_TEST')) {
            return;
        }
        if (empty(self::$testhooks[$name]) || !is_callable(self::$testhooks[$name])) {
            return;
        }
        (self::$testhooks[$name])(...$args);
    }

    /**
     * Instructor owns this session (assigned instructor or creator).
     */
    public static function instructor_owns_session(\stdClass $session, int $userid): bool {
        require_once(__DIR__ . '/session_manager.php');
        return session_manager::instructor_owns_session($session, $userid);
    }

    /**
     * Active (non-cancelled) enrol ids for a session, ascending.
     *
     * @return int[]
     */
    public static function get_active_enrol_ids(int $sessionid): array {
        global $DB;
        $ids = $DB->get_fieldset_select(
            'local_tm_cert_enrols',
            'id',
            'sessionid = :sid AND status <> :cancelled',
            [
                'sid' => $sessionid,
                'cancelled' => enrolment_manager::ENROL_CANCELLED,
            ]
        );
        $ids = array_map('intval', $ids ?: []);
        sort($ids);
        return $ids;
    }

    /**
     * Predict roster cleanup outcomes for active enrols only (skip cancelled).
     *
     * @return array{
     *   enrolcount:int,
     *   delete_users:int,
     *   keep_users:int,
     *   release_ids:int,
     *   restore_passwords:int,
     *   fingerprint:string,
     *   lines:string[],
     *   items:array
     * }
     */
    public static function assess_roster_cleanup(int $sessionid): array {
        $enrolids = self::get_active_enrol_ids($sessionid);
        $items = [];
        $deleteusers = 0;
        $releaseids = 0;
        $restorepw = 0;
        $fprows = [];

        foreach ($enrolids as $enrolid) {
            $assessment = enrolment_manager::assess_roster_removal($enrolid);
            $willdelete = !empty($assessment['will_delete_user']);
            $willrelease = !empty($assessment['will_release_candidate_id']);
            $willrestore = !empty($assessment['will_restore_password']);
            if ($willdelete) {
                $deleteusers++;
            }
            if ($willrelease) {
                $releaseids++;
            }
            if ($willrestore) {
                $restorepw++;
            }
            $items[] = $assessment;
            $fprows[] = [
                (int)$enrolid,
                (int)$assessment['userid'],
                $willdelete ? 1 : 0,
                $willrelease ? 1 : 0,
                $willrestore ? 1 : 0,
            ];
        }

        $enrolcount = count($enrolids);
        $keepusers = max(0, $enrolcount - $deleteusers);
        $fingerprint = sha1(json_encode($fprows));

        $lines = [
            get_string('session_delete_impact_session', 'local_tm_certification'),
            get_string('session_delete_impact_roster', 'local_tm_certification', $enrolcount),
        ];
        if ($deleteusers > 0) {
            $lines[] = get_string('session_delete_impact_delete_users', 'local_tm_certification', $deleteusers);
        }
        if ($keepusers > 0) {
            $lines[] = get_string('session_delete_impact_keep_users', 'local_tm_certification', $keepusers);
        }
        if ($enrolcount === 0) {
            $lines[] = get_string('session_delete_impact_no_roster', 'local_tm_certification');
        }
        if ($releaseids > 0) {
            $lines[] = get_string('session_delete_impact_release_ids', 'local_tm_certification', $releaseids);
        }
        if ($restorepw > 0) {
            $lines[] = get_string('session_delete_impact_restore_pw', 'local_tm_certification', $restorepw);
        }
        $lines[] = get_string('session_delete_impact_course_unenrol', 'local_tm_certification');
        $lines[] = get_string('session_delete_impact_history_kept', 'local_tm_certification');
        $lines[] = get_string('session_delete_impact_irreversible', 'local_tm_certification');

        return [
            'enrolcount' => $enrolcount,
            'delete_users' => $deleteusers,
            'keep_users' => $keepusers,
            'release_ids' => $releaseids,
            'restore_passwords' => $restorepw,
            'fingerprint' => $fingerprint,
            'lines' => $lines,
            'items' => $items,
        ];
    }

    /**
     * Impact lines + counts for confirm dialog (natural language).
     *
     * @return array{enrolcount:int,lines:string[],fingerprint:string,delete_users:int,keep_users:int,release_ids:int,restore_passwords:int}
     */
    public static function impact_summary(int $sessionid): array {
        $a = self::assess_roster_cleanup($sessionid);
        $enrolids = [];
        foreach ($a['items'] as $item) {
            $enrolids[] = (int)($item['enrolid'] ?? 0);
        }
        $enrolids = array_values(array_filter($enrolids));
        sort($enrolids);
        return [
            'enrolcount' => $a['enrolcount'],
            'lines' => $a['lines'],
            'fingerprint' => $a['fingerprint'],
            'enrolids' => $enrolids,
            'delete_users' => $a['delete_users'],
            'keep_users' => $a['keep_users'],
            'release_ids' => $a['release_ids'],
            'restore_passwords' => $a['restore_passwords'],
        ];
    }

    /**
     * Remember confirmed impact fingerprint + enrol id snapshot (bound to actor + session).
     *
     * @param int[] $enrolids
     */
    public static function store_impact_fingerprint(
        int $userid,
        int $sessionid,
        string $fingerprint,
        array $enrolids = []
    ): void {
        global $SESSION;
        $enrolids = array_values(array_map('intval', $enrolids));
        sort($enrolids);
        $SESSION->{self::IMPACT_SESSION_KEY} = [
            'userid' => $userid,
            'sessionid' => $sessionid,
            'fingerprint' => $fingerprint,
            'enrolids' => $enrolids,
            'expires' => time() + self::IMPACT_TTL,
        ];
    }

    /**
     * Fail-closed: expected fingerprint must be non-empty and match live assessment.
     * If a session-bound store exists for this actor/session, it must also match.
     */
    public static function impact_fingerprint_matches(int $userid, int $sessionid, string $expected): bool {
        global $SESSION;
        if ($expected === '') {
            return false;
        }
        $live = self::assess_roster_cleanup($sessionid);
        if (!hash_equals($expected, (string)$live['fingerprint'])) {
            return false;
        }
        $data = isset($SESSION->{self::IMPACT_SESSION_KEY}) ? $SESSION->{self::IMPACT_SESSION_KEY} : null;
        if (!is_array($data)) {
            return true; // POST fingerprint matched live; store optional.
        }
        if ((int)($data['userid'] ?? 0) !== $userid || (int)($data['sessionid'] ?? 0) !== $sessionid) {
            // Stale store for another session — ignore, do not fail-open via store.
            return true;
        }
        if ((int)($data['expires'] ?? 0) < time()) {
            return true;
        }
        $stored = (string)($data['fingerprint'] ?? '');
        return $stored !== '' && hash_equals($stored, $expected);
    }

    public static function clear_impact_fingerprint(): void {
        global $SESSION;
        unset($SESSION->{self::IMPACT_SESSION_KEY});
    }

    /**
     * Codes that block instructor delete (empty = allowed).
     *
     * @return string[] reason codes
     */
    public static function get_block_codes(int $sessionid): array {
        global $DB;

        // Always recompute. A request cache here would skip the under-lock recheck
        // in delete_with_roster_cleanup(), because delete_session.php already
        // called get_block_codes() earlier in the same request.
        $codes = [];
        if ($sessionid <= 0 || !$DB->record_exists('local_tm_cert_sessions', ['id' => $sessionid])) {
            return ['not_found'];
        }

        $enrolids = $DB->get_fieldset_select('local_tm_cert_enrols', 'id', 'sessionid = :sid', ['sid' => $sessionid]);
        $enrolids = array_map('intval', $enrolids ?: []);
        $userids = [];
        if (!empty($enrolids)) {
            $userids = $DB->get_fieldset_select(
                'local_tm_cert_enrols',
                'userid',
                'sessionid = :sid',
                ['sid' => $sessionid]
            );
            $userids = array_values(array_unique(array_map('intval', $userids ?: [])));
        }

        if ($DB->get_manager()->table_exists('local_tm_cert_rollcall')
                && $DB->record_exists('local_tm_cert_rollcall', ['sessionid' => $sessionid])) {
            $codes[] = 'rollcall';
        }

        $session = session_manager::get_session($sessionid);
        $level = (string)($session->certlevel ?? '');
        if (!empty($userids) && self::roster_has_quiz_attempts($level, $userids)) {
            $codes[] = 'quiz_attempt';
        }

        if (!empty($enrolids)) {
            if ($DB->record_exists_select(
                'local_tm_cert_enrols',
                'sessionid = :sid AND (practicalpass = 1 OR practicalscore IS NOT NULL)',
                ['sid' => $sessionid]
            )) {
                $codes[] = 'practical';
            }
            if ($DB->get_manager()->table_exists('local_tm_cert_assess_res')
                    && $DB->record_exists_sql(
                        "SELECT 1
                           FROM {local_tm_cert_assess_res} r
                          WHERE r.enrolid IN (" . implode(',', $enrolids) . ")",
                        []
                    )) {
                $codes[] = 'assess_score';
            }
            foreach ($enrolids as $eid) {
                $overall = assessment_manager::evaluate_overall((int)$eid);
                if ($overall['overall'] !== null) {
                    $codes[] = 'result';
                    break;
                }
            }
        }

        if (!empty($userids) && self::roster_has_exam_certificate($level, $userids, (int)$session->starttime)) {
            $codes[] = 'certificate';
        }

        return array_values(array_unique($codes));
    }

    /**
     * Fill the block-code cache for a session list with the same rules as get_block_codes().
     *
     * Shared checks are loaded once. Per-enrol overall results and certificate
     * lookups still use the existing helpers so the allow/deny result stays identical.
     *
     * @param int[] $sessionids
     */
    public static function warm_block_codes(array $sessionids): void {
        global $DB;

        $sessionids = array_values(array_unique(array_filter(array_map('intval', $sessionids))));
        $pending = [];
        foreach ($sessionids as $sid) {
            if ($sid <= 0) {
                self::$blockcodecache[$sid] = ['not_found'];
                continue;
            }
            if (!array_key_exists($sid, self::$blockcodecache)) {
                $pending[] = $sid;
            }
        }
        if (empty($pending)) {
            return;
        }

        list($insql, $params) = $DB->get_in_or_equal($pending, SQL_PARAMS_NAMED, 's');
        $sessions = $DB->get_records_select('local_tm_cert_sessions', "id $insql", $params, '', 'id,certlevel,starttime');
        $enrols = $DB->get_records_select(
            'local_tm_cert_enrols',
            "sessionid $insql",
            $params,
            '',
            'id,sessionid,userid,practicalpass,practicalscore'
        );

        $enrolsby = [];
        $usersby = [];
        $practical = [];
        $enrolids = [];
        foreach ($enrols as $enrol) {
            $sid = (int)$enrol->sessionid;
            $eid = (int)$enrol->id;
            $enrolsby[$sid][] = $eid;
            $usersby[$sid][(int)$enrol->userid] = (int)$enrol->userid;
            $enrolids[] = $eid;
            if ((int)$enrol->practicalpass === 1 || $enrol->practicalscore !== null) {
                $practical[$sid] = true;
            }
        }

        $rollcall = [];
        if ($DB->get_manager()->table_exists('local_tm_cert_rollcall')) {
            $rollrows = $DB->get_records_select('local_tm_cert_rollcall', "sessionid $insql", $params, '', 'id,sessionid');
            foreach ($rollrows as $row) {
                $rollcall[(int)$row->sessionid] = true;
            }
        }

        $assess = [];
        if (!empty($enrolids) && $DB->get_manager()->table_exists('local_tm_cert_assess_res')) {
            list($einsql, $eparams) = $DB->get_in_or_equal($enrolids, SQL_PARAMS_NAMED, 'e');
            $assessrows = $DB->get_records_select('local_tm_cert_assess_res', "enrolid $einsql", $eparams, '', 'id,enrolid');
            foreach ($assessrows as $row) {
                $assess[(int)$row->enrolid] = true;
            }
        }

        foreach ($pending as $sid) {
            if (empty($sessions[$sid])) {
                self::$blockcodecache[$sid] = ['not_found'];
                continue;
            }
            $codes = [];
            $sessionenrols = isset($enrolsby[$sid]) ? $enrolsby[$sid] : [];
            $userids = isset($usersby[$sid]) ? array_values($usersby[$sid]) : [];
            if (!empty($rollcall[$sid])) {
                $codes[] = 'rollcall';
            }
            $level = (string)$sessions[$sid]->certlevel;
            if (!empty($userids) && self::roster_has_quiz_attempts($level, $userids)) {
                $codes[] = 'quiz_attempt';
            }
            if (!empty($sessionenrols)) {
                if (!empty($practical[$sid])) {
                    $codes[] = 'practical';
                }
                foreach ($sessionenrols as $eid) {
                    if (!empty($assess[$eid])) {
                        $codes[] = 'assess_score';
                        break;
                    }
                }
                foreach ($sessionenrols as $eid) {
                    $overall = assessment_manager::evaluate_overall((int)$eid);
                    if ($overall['overall'] !== null) {
                        $codes[] = 'result';
                        break;
                    }
                }
            }
            if (!empty($userids) && self::roster_has_exam_certificate($level, $userids, (int)$sessions[$sid]->starttime)) {
                $codes[] = 'certificate';
            }
            self::$blockcodecache[$sid] = array_values(array_unique($codes));
        }
    }

    /**
     * Whether the instructor session list may show the delete button.
     *
     * Managers keep the existing list behaviour. Instructors see the button only
     * when this user owns the session, the audit table is available, and the
     * same block codes used by delete_with_roster_cleanup() are empty.
     * Any uncertainty hides the button. This does not replace the delete page checks.
     *
     * @param \stdClass $session
     * @param int $userid
     * @return bool
     */
    public static function instructor_list_may_show_delete(\stdClass $session, int $userid): bool {
        $map = self::instructor_list_delete_visibility([(int)($session->id ?? 0) => $session], $userid);
        return !empty($map[(int)($session->id ?? 0)]);
    }

    /**
     * Batch visibility for instructor session lists.
     *
     * @param array $sessions session id => session record
     * @param int $userid
     * @return array<int,bool>
     */
    public static function instructor_list_delete_visibility(array $sessions, int $userid): array {
        global $DB;

        $out = [];
        $ids = [];
        foreach ($sessions as $session) {
            if ($session instanceof \stdClass) {
                $out[(int)$session->id] = false;
                $ids[] = (int)$session->id;
            }
        }
        if ($userid <= 0 || empty($out)) {
            return $out;
        }

        // Admin delete stays on the existing manager path.
        if (permissions_manager::user_can_manage()) {
            foreach ($out as $sid => $unused) {
                $out[$sid] = true;
            }
            return $out;
        }

        if (!permissions_manager::user_can_instruct()) {
            return $out;
        }

        try {
            if (!$DB->get_manager()->table_exists('local_tm_cert_sessdellog')) {
                return $out;
            }
        } catch (\Throwable $e) {
            return $out;
        }

        try {
            self::warm_block_codes($ids);
        } catch (\Throwable $e) {
            return $out;
        }

        foreach ($sessions as $session) {
            if (!($session instanceof \stdClass)) {
                continue;
            }
            $sid = (int)$session->id;
            if ($sid <= 0 || !self::instructor_owns_session($session, $userid)) {
                continue;
            }
            try {
                if (array_key_exists($sid, self::$blockcodecache)) {
                    $blocks = self::$blockcodecache[$sid];
                } else {
                    $blocks = self::get_block_codes($sid);
                }
            } catch (\Throwable $e) {
                continue;
            }
            if (!is_array($blocks) || !empty($blocks)) {
                continue;
            }
            $out[$sid] = true;
        }
        return $out;
    }

    /**
     * Natural-language block message for UI.
     */
    public static function block_message(array $codes): string {
        if (empty($codes) || in_array('not_found', $codes, true)) {
            return get_string('session_delete_blocked_generic', 'local_tm_certification');
        }
        $priority = ['certificate', 'result', 'assess_score', 'practical', 'quiz_attempt', 'rollcall'];
        foreach ($priority as $code) {
            if (in_array($code, $codes, true)) {
                return get_string('session_delete_blocked_' . $code, 'local_tm_certification');
            }
        }
        return get_string('session_delete_blocked_generic', 'local_tm_certification');
    }

    /**
     * Issue image captcha bound to actor + session.
     *
     * @return array{token:string,expires:int}
     */
    public static function issue_captcha(int $userid, int $sessionid): array {
        global $SESSION;
        require_once(__DIR__ . '/captcha_manager.php');
        $token = random_string(32);
        $expires = time() + self::CAPTCHA_TTL;
        $SESSION->{self::CAPTCHA_SESSION_KEY} = [
            'token' => $token,
            'answer' => captcha_manager::make_answer(5),
            'expires' => $expires,
            'used' => 0,
            'userid' => $userid,
            'sessionid' => $sessionid,
        ];
        return ['token' => $token, 'expires' => $expires];
    }

    /**
     * @return string|null PNG binary
     */
    public static function render_captcha_png(string $token): ?string {
        require_once(__DIR__ . '/captcha_manager.php');
        return captcha_manager::render_png_from_answer(self::peek_captcha_answer($token));
    }

    public static function peek_captcha_answer(string $token): string {
        global $SESSION;
        $data = isset($SESSION->{self::CAPTCHA_SESSION_KEY}) ? $SESSION->{self::CAPTCHA_SESSION_KEY} : null;
        if (!is_array($data)) {
            return '';
        }
        if (empty($data['token']) || !hash_equals((string)$data['token'], $token)) {
            return '';
        }
        if (!empty($data['used']) || (int)$data['expires'] < time()) {
            return '';
        }
        return (string)$data['answer'];
    }

    public static function verify_captcha(string $token, string $input, int $userid, int $sessionid): bool {
        global $SESSION;
        $data = isset($SESSION->{self::CAPTCHA_SESSION_KEY}) ? $SESSION->{self::CAPTCHA_SESSION_KEY} : null;
        if (!is_array($data)) {
            return false;
        }
        if ((int)($data['userid'] ?? 0) !== $userid || (int)($data['sessionid'] ?? 0) !== $sessionid) {
            return false;
        }
        if (empty($data['token']) || !hash_equals((string)$data['token'], $token)) {
            return false;
        }
        if (!empty($data['used']) || (int)$data['expires'] < time()) {
            return false;
        }
        $ok = hash_equals(
            \core_text::strtoupper((string)$data['answer']),
            \core_text::strtoupper(trim($input))
        );
        $data['used'] = 1;
        $SESSION->{self::CAPTCHA_SESSION_KEY} = $data;
        return $ok;
    }

    /**
     * Phase A (DB txn): cancel roster rows + rollcall + delete_session.
     * Phase B (after commit): A–D lifecycle (delete_user / ID / password / unenrol).
     *
     * Invariant: while the session row still exists, no irreversible examinee side effects.
     *
     * @param array{require_owner?:bool,apply_blocks?:bool,captcha_ok?:bool,expected_fp?:string} $opts
     * @return array{ok:bool,message:string,code?:string}
     */
    public static function delete_with_roster_cleanup(int $sessionid, int $actorid, array $opts = []): array {
        global $DB;

        $requireowner = !empty($opts['require_owner']);
        $captchaok = array_key_exists('captcha_ok', $opts) ? (bool)$opts['captcha_ok'] : true;
        $expectedfp = (string)($opts['expected_fp'] ?? '');

        self::$currentopid = bin2hex(random_bytes(16));
        self::$currentsnapshot = null;

        try {
            return self::delete_with_roster_cleanup_inner($sessionid, $actorid, $requireowner, $captchaok, $expectedfp);
        } finally {
            self::$currentopid = '';
            self::$currentsnapshot = null;
        }
    }

    /**
     * @return array{ok:bool,message:string,code?:string}
     */
    private static function delete_with_roster_cleanup_inner(
        int $sessionid,
        int $actorid,
        bool $requireowner,
        bool $captchaok,
        string $expectedfp
    ): array {
        global $DB;

        $applyblocks = true;

        if (!$DB->get_manager()->table_exists('local_tm_cert_sessdellog')) {
            return [
                'ok' => false,
                'code' => 'audit_unavailable',
                'message' => get_string('session_delete_failed', 'local_tm_certification'),
            ];
        }

        $session = $DB->get_record('local_tm_cert_sessions', ['id' => $sessionid]);
        if (!$session) {
            self::write_log($actorid, null, $sessionid, 0, self::OUTCOME_DENIED, 'not_found', $captchaok, []);
            return [
                'ok' => false,
                'message' => get_string('error_view_access_denied', 'local_tm_certification'),
            ];
        }
        self::$currentsnapshot = self::session_snapshot_from($session);
        if ($requireowner && !self::instructor_owns_session($session, $actorid)) {
            self::write_log($actorid, $session, $sessionid, 0, self::OUTCOME_DENIED, 'not_owner', $captchaok, []);
            return [
                'ok' => false,
                'message' => get_string('error_view_access_denied', 'local_tm_certification'),
            ];
        }

        if ($applyblocks) {
            $blocks = self::get_block_codes($sessionid);
            if (!empty($blocks)) {
                $enrolcount = session_manager::count_enrols($sessionid);
                self::write_log($actorid, $session, $sessionid, $enrolcount, self::OUTCOME_DENIED,
                    implode(',', $blocks), $captchaok, ['blocks' => $blocks]);
                return ['ok' => false, 'message' => self::block_message($blocks)];
            }
        }

        if ($expectedfp === '') {
            self::write_log($actorid, $session, $sessionid, session_manager::count_enrols($sessionid),
                self::OUTCOME_DENIED, 'missing_impact_fp', $captchaok, []);
            return [
                'ok' => false,
                'code' => 'impact_changed',
                'message' => get_string('session_delete_impact_changed', 'local_tm_certification'),
            ];
        }

        $planned = self::assess_roster_cleanup($sessionid);
        if (!self::impact_fingerprint_matches($actorid, $sessionid, $expectedfp)
                || !hash_equals($expectedfp, (string)$planned['fingerprint'])) {
            self::write_log($actorid, $session, $sessionid, $planned['enrolcount'], self::OUTCOME_DENIED,
                'impact_changed', $captchaok, [
                    'expected' => $expectedfp,
                    'actual' => $planned['fingerprint'],
                ]);
            return [
                'ok' => false,
                'code' => 'impact_changed',
                'message' => get_string('session_delete_impact_changed', 'local_tm_certification'),
            ];
        }

        $lifecycleplan = $planned['items'];
        $certlevel = (string)($session->certlevel ?? '');
        $stats = [
            'enrols_processed' => 0,
            'deleted_users' => 0,
            'kept_users' => 0,
            'released_ids' => 0,
            'restored_passwords' => 0,
            'course_unenrol_attempted' => 0,
            'phase' => 'a',
        ];

        $transaction = $DB->start_delegated_transaction();
        try {
            $locked = $DB->get_record_sql(
                'SELECT * FROM {local_tm_cert_sessions} WHERE id = :id FOR UPDATE',
                ['id' => $sessionid]
            );
            if (!$locked) {
                $transaction->allow_commit();
                self::write_log($actorid, null, $sessionid, 0, self::OUTCOME_DENIED, 'not_found', $captchaok, []);
                return [
                    'ok' => false,
                    'message' => get_string('error_view_access_denied', 'local_tm_certification'),
                ];
            }
            self::$currentsnapshot = self::session_snapshot_from($locked);
            if ($requireowner && !self::instructor_owns_session($locked, $actorid)) {
                $transaction->allow_commit();
                self::write_log($actorid, $locked, $sessionid, 0, self::OUTCOME_DENIED, 'not_owner', $captchaok, []);
                return [
                    'ok' => false,
                    'message' => get_string('error_view_access_denied', 'local_tm_certification'),
                ];
            }

            // Re-check gates under lock (concurrent cert activity).
            if ($applyblocks) {
                $blocks2 = self::get_block_codes($sessionid);
                if (!empty($blocks2)) {
                    $transaction->allow_commit();
                    self::write_log($actorid, $locked, $sessionid, $planned['enrolcount'], self::OUTCOME_DENIED,
                        implode(',', $blocks2), $captchaok, ['blocks' => $blocks2]);
                    return ['ok' => false, 'message' => self::block_message($blocks2)];
                }
            }

            $live = self::assess_roster_cleanup($sessionid);
            if (!hash_equals($expectedfp, (string)$live['fingerprint'])) {
                $transaction->allow_commit();
                self::write_log($actorid, $locked, $sessionid, $live['enrolcount'], self::OUTCOME_DENIED,
                    'impact_changed', $captchaok, [
                        'expected' => $expectedfp,
                        'actual' => $live['fingerprint'],
                    ]);
                return [
                    'ok' => false,
                    'code' => 'impact_changed',
                    'message' => get_string('session_delete_impact_changed', 'local_tm_certification'),
                ];
            }
            $lifecycleplan = $live['items'];
            $certlevel = (string)($locked->certlevel ?? $certlevel);

            foreach ($lifecycleplan as $item) {
                $enrolid = (int)($item['enrolid'] ?? 0);
                if ($enrolid <= 0) {
                    continue;
                }
                $row = $DB->get_record('local_tm_cert_enrols', ['id' => $enrolid], 'id,status,sessionid');
                if (!$row || (int)$row->sessionid !== $sessionid) {
                    continue;
                }
                if ((int)$row->status === enrolment_manager::ENROL_CANCELLED) {
                    continue;
                }
                enrolment_manager::cancel_roster_row_reversible($enrolid);
                $stats['enrols_processed']++;
                self::run_testhook('after_db_cancel', $enrolid, $stats['enrols_processed']);
            }

            $remaining = self::get_active_enrol_ids($sessionid);
            if (!empty($remaining)) {
                throw new \moodle_exception('session_delete_impact_changed', 'local_tm_certification');
            }

            self::run_testhook('before_delete_session', $sessionid);

            // Pending only — final success/partial written after Phase B (audit honesty).
            self::write_log($actorid, $locked, $sessionid, $planned['enrolcount'], self::OUTCOME_PENDING,
                'phase_a_committed', $captchaok, [
                    'planned' => [
                        'enrolcount' => $planned['enrolcount'],
                        'delete_users' => $planned['delete_users'],
                        'keep_users' => $planned['keep_users'],
                        'release_ids' => $planned['release_ids'],
                        'restore_passwords' => $planned['restore_passwords'],
                    ],
                    'stats' => $stats,
                    'fingerprint' => $expectedfp,
                    'lifecycle_pending' => true,
                ], true);

            session_manager::delete_session($sessionid);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            if (!empty($DB) && $DB->is_transaction_started()) {
                try {
                    $DB->force_transaction_rollback();
                } catch (\Throwable $ignored) {
                    // Already closed.
                }
            }
            self::write_log($actorid, $session, $sessionid, $planned['enrolcount'], self::OUTCOME_FAILED,
                'phase_a_failed', $captchaok, [
                    'stats' => $stats,
                    'error_code' => 'phase_a_failed',
                ]);
            return [
                'ok' => false,
                'code' => 'roster_cleanup_failed',
                'message' => get_string('session_delete_cleanup_failed', 'local_tm_certification'),
            ];
        }

        // Phase B — irreversible lifecycle only after session row is gone; live re-check inside apply.
        $stats['phase'] = 'b';
        $lifecycleerrors = [];
        foreach ($lifecycleplan as $item) {
            try {
                $result = enrolment_manager::apply_roster_removal_lifecycle(
                    $item,
                    true,
                    $certlevel,
                    (int)($item['enrolid'] ?? 0)
                );
                $stats['course_unenrol_attempted']++;
                if (!empty($result['deleted_user'])) {
                    $stats['deleted_users']++;
                } else {
                    $stats['kept_users']++;
                }
                if (!empty($result['released_candidate_id'])) {
                    $stats['released_ids']++;
                }
                if (!empty($result['restored_password'])) {
                    $stats['restored_passwords']++;
                }
                self::run_testhook('after_lifecycle_item', $item, $result);
            } catch (\Throwable $e) {
                $lifecycleerrors[] = [
                    'enrolid' => (int)($item['enrolid'] ?? 0),
                    'userid' => (int)($item['userid'] ?? 0),
                    'error_code' => 'lifecycle_item_failed',
                ];
            }
        }

        self::clear_impact_fingerprint();

        if (!empty($lifecycleerrors)) {
            self::write_log($actorid, null, $sessionid, $planned['enrolcount'], self::OUTCOME_PARTIAL,
                'lifecycle_partial', $captchaok, [
                    'planned' => [
                        'enrolcount' => $planned['enrolcount'],
                        'delete_users' => $planned['delete_users'],
                        'keep_users' => $planned['keep_users'],
                        'release_ids' => $planned['release_ids'],
                        'restore_passwords' => $planned['restore_passwords'],
                    ],
                    'stats' => $stats,
                    'lifecycle_errors' => $lifecycleerrors,
                    'session_deleted' => true,
                ]);
            return [
                'ok' => false,
                'code' => 'lifecycle_partial',
                'message' => get_string('session_delete_lifecycle_partial', 'local_tm_certification'),
            ];
        }

        self::write_log($actorid, null, $sessionid, $planned['enrolcount'], self::OUTCOME_SUCCESS, '', $captchaok, [
            'planned' => [
                'enrolcount' => $planned['enrolcount'],
                'delete_users' => $planned['delete_users'],
                'keep_users' => $planned['keep_users'],
                'release_ids' => $planned['release_ids'],
                'restore_passwords' => $planned['restore_passwords'],
            ],
            'stats' => $stats,
            'session_deleted' => true,
            'lifecycle_pending' => false,
        ]);

        return ['ok' => true, 'message' => get_string('session_deleted', 'local_tm_certification')];
    }

    /**
     * Instructor delete: captcha + ownership + cert gates + roster cleanup.
     *
     * @return array{ok:bool,message:string,code?:string}
     */
    public static function delete_as_instructor(
        int $sessionid,
        int $actorid,
        string $captchatoken,
        string $captchainput,
        string $expectedfp = ''
    ): array {
        $captchaok = self::verify_captcha($captchatoken, $captchainput, $actorid, $sessionid);
        if (!$captchaok) {
            self::write_log($actorid, null, $sessionid, 0, self::OUTCOME_DENIED, 'captcha_failed', false, []);
            return [
                'ok' => false,
                'code' => 'captcha_failed',
                'message' => get_string('session_delete_captcha_failed', 'local_tm_certification'),
            ];
        }

        return self::delete_with_roster_cleanup($sessionid, $actorid, [
            'require_owner' => true,
            'apply_blocks' => true,
            'captcha_ok' => true,
            'expected_fp' => $expectedfp,
        ]);
    }

    /**
     * Manager delete: no captcha; same shared cert gates + two-phase cleanup as instructor.
     *
     * @return array{ok:bool,message:string,code?:string}
     */
    public static function delete_as_manager(int $sessionid, int $actorid, string $expectedfp = ''): array {
        if (!permissions_manager::user_can_manage()) {
            self::write_log($actorid, null, $sessionid, 0, self::OUTCOME_DENIED, 'not_manager', false, []);
            return [
                'ok' => false,
                'message' => get_string('error_view_access_denied', 'local_tm_certification'),
            ];
        }
        return self::delete_with_roster_cleanup($sessionid, $actorid, [
            'require_owner' => false,
            'apply_blocks' => true,
            'captcha_ok' => false,
            'expected_fp' => $expectedfp,
        ]);
    }

    /**
     * Build session fields for audit when the live session object may be gone.
     *
     * @return array{name:string,certlevel:string,starttime:int,instructorid:int,venuename:string}
     */
    public static function session_snapshot_from($session): array {
        $venue = '';
        $level = '';
        $name = '';
        $starttime = 0;
        $instructorid = 0;
        if ($session) {
            $name = (string)($session->name ?? '');
            $level = (string)($session->certlevel ?? '');
            $starttime = (int)($session->starttime ?? 0);
            $instructorid = (int)($session->instructorid ?? 0);
            if (!empty($session->venueid)) {
                $v = catalog_manager::get_venue((int)$session->venueid);
                if ($v) {
                    $venue = trim((string)($v->venuecode ?? '') . ' ' . (string)($v->name ?? ''));
                }
            } else if (!empty($session->venue)) {
                $venue = (string)$session->venue;
            }
        }
        return [
            'name' => $name,
            'certlevel' => $level,
            'starttime' => $starttime,
            'instructorid' => $instructorid,
            'venuename' => $venue,
        ];
    }

    /**
     * @param \stdClass|null $session
     * @param array $extra Must include opid for multi-step ops (display groups by opid).
     * @param bool $requiretable When true, throw if audit table missing (fail-closed).
     */
    public static function write_log(
        int $actorid,
        $session,
        int $sessionid,
        int $enrolcount,
        string $outcome,
        string $reason,
        bool $captchaok,
        array $extra,
        bool $requiretable = false
    ): void {
        global $DB, $USER;

        if (!$DB->get_manager()->table_exists('local_tm_cert_sessdellog')) {
            if ($requiretable) {
                throw new \moodle_exception('session_delete_failed', 'local_tm_certification');
            }
            return;
        }
        if (self::$currentopid !== '' && empty($extra['opid'])) {
            $extra['opid'] = self::$currentopid;
        }
        if (empty($extra['opid'])) {
            $extra['opid'] = bin2hex(random_bytes(16));
        }
        if (self::$currentsnapshot && empty($extra['session_snapshot'])) {
            $extra['session_snapshot'] = self::$currentsnapshot;
        }
        $role = 'instructor';
        if (permissions_manager::user_can_manage()) {
            $role = 'manager';
        } else if (permissions_manager::user_can_approve()) {
            $role = 'approver';
        } else if (permissions_manager::user_can_instruct()) {
            $role = 'instructor';
        }

        $snap = self::session_snapshot_from($session);
        if ($snap['name'] === '' && !empty($extra['session_snapshot']) && is_array($extra['session_snapshot'])) {
            $snap = array_merge($snap, $extra['session_snapshot']);
        }
        if (empty($extra['session_snapshot']) && $snap['name'] !== '') {
            $extra['session_snapshot'] = $snap;
        }

        $record = (object)[
            'actorid' => $actorid,
            'actorusername' => (string)($USER->username ?? ''),
            'actorrole' => $role,
            'sessionid' => $sessionid,
            'sessionname' => \core_text::substr((string)($snap['name'] ?? ''), 0, 200),
            'certlevel' => \core_text::substr((string)($snap['certlevel'] ?? ''), 0, 20),
            'starttime' => (int)($snap['starttime'] ?? 0),
            'instructorid' => (int)($snap['instructorid'] ?? 0),
            'venuename' => \core_text::substr((string)($snap['venuename'] ?? ''), 0, 200),
            'enrolcount' => $enrolcount,
            'captchaok' => $captchaok ? 1 : 0,
            'outcome' => \core_text::substr($outcome, 0, 20),
            'reason' => \core_text::substr($reason, 0, 255),
            'detailjson' => json_encode($extra, JSON_UNESCAPED_UNICODE),
            'timecreated' => time(),
            'ip' => \core_text::substr(getremoteaddr(), 0, 45),
        ];
        $DB->insert_record('local_tm_cert_sessdellog', $record);
    }

    /**
     * Natural-language outcome for Admin audit UI.
     */
    public static function format_log_outcome_label(string $outcome): string {
        $map = [
            self::OUTCOME_SUCCESS => 'session_delete_log_outcome_success',
            self::OUTCOME_PENDING => 'session_delete_log_outcome_pending',
            self::OUTCOME_PARTIAL => 'session_delete_log_outcome_partial',
            self::OUTCOME_FAILED => 'session_delete_log_outcome_failed',
            self::OUTCOME_DENIED => 'session_delete_log_outcome_denied',
        ];
        $key = $map[$outcome] ?? '';
        if ($key !== '') {
            return get_string($key, 'local_tm_certification');
        }
        return $outcome;
    }

    /**
     * Natural-language processing summary for one audit row (or collapsed op).
     *
     * @param \stdClass $log
     */
    public static function format_log_summary(\stdClass $log): string {
        $outcome = (string)($log->outcome ?? '');
        $reason = trim((string)($log->reason ?? ''));
        $detail = json_decode((string)($log->detailjson ?? ''), true);
        if (!is_array($detail)) {
            $detail = [];
        }
        $enrolcount = (int)($log->enrolcount ?? 0);
        if (!empty($detail['planned']['enrolcount'])) {
            $enrolcount = max($enrolcount, (int)$detail['planned']['enrolcount']);
        }

        if ($outcome === self::OUTCOME_DENIED) {
            if ($reason !== '' && strpos($reason, ',') === false
                    && get_string_manager()->string_exists('session_delete_blocked_' . $reason, 'local_tm_certification')) {
                return get_string('session_delete_blocked_' . $reason, 'local_tm_certification');
            }
            if ($reason === 'captcha_failed') {
                return get_string('session_delete_captcha_failed', 'local_tm_certification');
            }
            if ($reason === 'impact_changed' || $reason === 'missing_impact_fp') {
                return get_string('session_delete_impact_changed', 'local_tm_certification');
            }
            if ($reason === 'not_owner' || $reason === 'not_manager' || $reason === 'not_found') {
                return get_string('error_view_access_denied', 'local_tm_certification');
            }
            if (strpos($reason, ',') !== false) {
                return self::block_message(explode(',', $reason));
            }
            return get_string('session_delete_log_summary_denied', 'local_tm_certification');
        }

        if ($outcome === self::OUTCOME_FAILED) {
            if ($reason === 'phase_a_failed' || $reason === 'roster_cleanup_failed') {
                return get_string('session_delete_cleanup_failed', 'local_tm_certification');
            }
            return get_string('session_delete_failed', 'local_tm_certification');
        }

        if ($outcome === self::OUTCOME_PENDING) {
            return get_string('session_delete_log_summary_pending', 'local_tm_certification');
        }

        if ($outcome === self::OUTCOME_PARTIAL) {
            $parts = [get_string('session_delete_lifecycle_partial', 'local_tm_certification')];
            $parts = array_merge($parts, self::format_cleanup_summary_parts($detail, $enrolcount));
            return implode(' ', array_filter($parts));
        }

        // success
        if ($enrolcount <= 0) {
            return get_string('session_delete_log_summary_no_roster', 'local_tm_certification');
        }
        $parts = self::format_cleanup_summary_parts($detail, $enrolcount);
        if (empty($parts)) {
            return get_string('session_delete_log_summary_success_generic', 'local_tm_certification', $enrolcount);
        }
        return implode(' ', $parts);
    }

    /**
     * @return string[]
     */
    private static function format_cleanup_summary_parts(array $detail, int $enrolcount): array {
        $stats = [];
        if (!empty($detail['stats']) && is_array($detail['stats'])) {
            $stats = $detail['stats'];
        }
        $planned = [];
        if (!empty($detail['planned']) && is_array($detail['planned'])) {
            $planned = $detail['planned'];
        }
        $del = (int)($stats['deleted_users'] ?? $planned['delete_users'] ?? 0);
        $keep = (int)($stats['kept_users'] ?? $planned['keep_users'] ?? 0);
        $release = (int)($stats['released_ids'] ?? $planned['release_ids'] ?? 0);
        $pw = (int)($stats['restored_passwords'] ?? $planned['restore_passwords'] ?? 0);
        $unenrol = (int)($stats['course_unenrol_attempted'] ?? 0);

        $parts = [];
        if ($enrolcount > 0) {
            $parts[] = get_string('session_delete_log_summary_roster', 'local_tm_certification', $enrolcount);
        }
        if ($del > 0) {
            $parts[] = get_string('session_delete_log_summary_deleted_users', 'local_tm_certification', $del);
        }
        if ($keep > 0) {
            $parts[] = get_string('session_delete_log_summary_kept_users', 'local_tm_certification', $keep);
        }
        if ($release > 0) {
            $parts[] = get_string('session_delete_log_summary_released_ids', 'local_tm_certification', $release);
        }
        if ($pw > 0) {
            $parts[] = get_string('session_delete_log_summary_restored_pw', 'local_tm_certification', $pw);
        }
        if ($unenrol > 0) {
            $parts[] = get_string('session_delete_log_summary_unenrol', 'local_tm_certification', $unenrol);
        }
        return $parts;
    }

    /**
     * Collapse raw audit rows: one display row per opid (final outcome wins).
     * Raw DB rows are never deleted.
     *
     * @param \stdClass[] $logs Newest-first query result.
     * @return \stdClass[] Display rows (still newest-first).
     */
    public static function collapse_audit_logs_for_display(array $logs): array {
        $groups = [];
        $order = [];
        foreach ($logs as $log) {
            $detail = json_decode((string)($log->detailjson ?? ''), true);
            $opid = '';
            if (is_array($detail) && !empty($detail['opid'])) {
                $opid = (string)$detail['opid'];
            }
            if ($opid === '') {
                $opid = 'legacy-' . (int)$log->id;
            }
            if (!isset($groups[$opid])) {
                $groups[$opid] = [];
                $order[] = $opid;
            }
            $groups[$opid][] = $log;
        }

        $priority = [
            self::OUTCOME_SUCCESS => 50,
            self::OUTCOME_PARTIAL => 40,
            self::OUTCOME_FAILED => 30,
            self::OUTCOME_DENIED => 20,
            self::OUTCOME_PENDING => 10,
        ];

        $out = [];
        foreach ($order as $opid) {
            $rows = $groups[$opid];
            $best = null;
            $bestscore = -1;
            $bestname = '';
            $bestenrol = 0;
            foreach ($rows as $row) {
                $score = $priority[(string)$row->outcome] ?? 0;
                // Prefer richer detail (has stats) when same score.
                $detail = json_decode((string)($row->detailjson ?? ''), true);
                if (is_array($detail) && !empty($detail['stats']) && empty($detail['lifecycle_pending'])) {
                    $score += 1;
                }
                if ($score > $bestscore) {
                    $bestscore = $score;
                    $best = $row;
                }
                $nm = trim((string)($row->sessionname ?? ''));
                if ($nm !== '' && ($bestname === '' || strlen($nm) > strlen($bestname))) {
                    $bestname = $nm;
                }
                $bestenrol = max($bestenrol, (int)($row->enrolcount ?? 0));
                if (is_array($detail) && !empty($detail['planned']['enrolcount'])) {
                    $bestenrol = max($bestenrol, (int)$detail['planned']['enrolcount']);
                }
                if (is_array($detail) && !empty($detail['session_snapshot']['name'])) {
                    $sn = trim((string)$detail['session_snapshot']['name']);
                    if ($sn !== '' && $bestname === '') {
                        $bestname = $sn;
                    }
                }
            }
            if (!$best) {
                continue;
            }
            // Clone display object so raw $logs untouched.
            $display = clone $best;
            if ($bestname !== '' && trim((string)$display->sessionname) === '') {
                $display->sessionname = $bestname;
            }
            if ((int)$display->enrolcount < $bestenrol) {
                $display->enrolcount = $bestenrol;
            }
            // Merge stats from success/partial row if best is pending somehow.
            if ((string)$display->outcome === self::OUTCOME_PENDING) {
                foreach ($rows as $row) {
                    if ((string)$row->outcome === self::OUTCOME_SUCCESS
                            || (string)$row->outcome === self::OUTCOME_PARTIAL) {
                        $display = clone $row;
                        if ($bestname !== '' && trim((string)$display->sessionname) === '') {
                            $display->sessionname = $bestname;
                        }
                        break;
                    }
                }
            }
            $out[] = $display;
        }
        return $out;
    }

    /**
     * @param int[] $userids
     */
    private static function roster_has_quiz_attempts(string $level, array $userids): bool {
        global $DB;
        if (empty($userids)) {
            return false;
        }
        $writtenenabled = (int)get_config('local_tm_certification', 'written_enabled_' . $level) === 1;
        if (!$writtenenabled) {
            return false;
        }
        if (!$DB->get_manager()->table_exists('quiz_attempts')) {
            return true;
        }
        $cmid = (int)get_config('local_tm_certification', 'written_quiz_cmid_' . $level);
        if ($cmid <= 0) {
            return true;
        }
        $cm = $DB->get_record('course_modules', ['id' => $cmid], 'id,instance');
        if (!$cm) {
            return true;
        }
        list($insql, $params) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        $params['quiz'] = (int)$cm->instance;
        return $DB->record_exists_sql(
            "SELECT 1 FROM {quiz_attempts} WHERE quiz = :quiz AND userid $insql",
            $params
        );
    }

    /**
     * @param int[] $userids
     */
    private static function roster_has_exam_certificate(string $level, array $userids, int $sessionstart): bool {
        if (empty($userids) || !certificate_helper::is_customcert_installed()) {
            return false;
        }
        foreach ($userids as $uid) {
            $row = certificate_helper::get_user_exam_certificate_for_level((int)$uid, $level);
            if ($row && !empty($row->timecreated) && (int)$row->timecreated >= max(0, $sessionstart - DAYSECS)) {
                return true;
            }
            if ($row && empty($row->timecreated)) {
                return true;
            }
        }
        return false;
    }
}
