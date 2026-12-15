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

    /**
     * Test-only hooks (CLI / fault injection). Keys: after_db_cancel, before_delete_session, after_lifecycle_item.
     * Must remain null in production UI paths.
     *
     * @var array<string,callable|null>
     */
    public static $testhooks = [
        'after_db_cancel' => null,
        'before_delete_session' => null,
        'after_lifecycle_item' => null,
    ];

    /**
     * Instructor owns this session (assigned instructor).
     */
    public static function instructor_owns_session(\stdClass $session, int $userid): bool {
        return $userid > 0 && (int)($session->instructorid ?? 0) === $userid;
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
        // 0.26.8: Admin and instructor share the same cert-record gates.
        $applyblocks = array_key_exists('apply_blocks', $opts) ? (bool)$opts['apply_blocks'] : true;
        $captchaok = array_key_exists('captcha_ok', $opts) ? (bool)$opts['captcha_ok'] : true;
        $expectedfp = (string)($opts['expected_fp'] ?? '');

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
                if (!empty(self::$testhooks['after_db_cancel']) && is_callable(self::$testhooks['after_db_cancel'])) {
                    (self::$testhooks['after_db_cancel'])($enrolid, $stats['enrols_processed']);
                }
            }

            $remaining = self::get_active_enrol_ids($sessionid);
            if (!empty($remaining)) {
                throw new \moodle_exception('session_delete_impact_changed', 'local_tm_certification');
            }

            if (!empty(self::$testhooks['before_delete_session']) && is_callable(self::$testhooks['before_delete_session'])) {
                (self::$testhooks['before_delete_session'])($sessionid);
            }

            // Audit before hard delete; lifecycle stats filled in Phase B (may become partial).
            self::write_log($actorid, $locked, $sessionid, $planned['enrolcount'], self::OUTCOME_SUCCESS,
                'phase_a_ok', $captchaok, [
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

        // Phase B — irreversible lifecycle only after session row is gone.
        $stats['phase'] = 'b';
        $lifecycleerrors = [];
        foreach ($lifecycleplan as $item) {
            try {
                $result = enrolment_manager::apply_roster_removal_lifecycle(
                    $item,
                    !empty($item['will_delete_user']),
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
                if (!empty(self::$testhooks['after_lifecycle_item']) && is_callable(self::$testhooks['after_lifecycle_item'])) {
                    (self::$testhooks['after_lifecycle_item'])($item, $result);
                }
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
     * Manager delete: no captcha; no instructor cert gates; same roster cleanup.
     *
     * @return array{ok:bool,message:string,code?:string}
     */
    public static function delete_as_manager(int $sessionid, int $actorid, string $expectedfp = ''): array {
        if (!permissions_manager::user_can_manage()) {
            self::write_log($actorid, null, $sessionid, 0, self::OUTCOME_DENIED, 'not_manager', true, []);
            return [
                'ok' => false,
                'message' => get_string('error_view_access_denied', 'local_tm_certification'),
            ];
        }
        // Same cert-record gates as instructor (0.26.8 scheme B).
        return self::delete_with_roster_cleanup($sessionid, $actorid, [
            'require_owner' => false,
            'apply_blocks' => true,
            'captcha_ok' => true,
            'expected_fp' => $expectedfp,
        ]);
    }

    /**
     * @param \stdClass|null $session
     * @param array $extra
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
        $role = 'instructor';
        if (permissions_manager::user_can_manage()) {
            $role = 'manager';
        } else if (permissions_manager::user_can_approve()) {
            $role = 'approver';
        } else if (permissions_manager::user_can_instruct()) {
            $role = 'instructor';
        }

        $venue = '';
        $level = '';
        $name = '';
        $starttime = 0;
        $instructorid = 0;
        if ($session) {
            $name = (string)$session->name;
            $level = (string)$session->certlevel;
            $starttime = (int)$session->starttime;
            $instructorid = (int)$session->instructorid;
            if (!empty($session->venueid)) {
                $v = catalog_manager::get_venue((int)$session->venueid);
                if ($v) {
                    $venue = trim((string)($v->venuecode ?? '') . ' ' . (string)($v->name ?? ''));
                }
            } else if (!empty($session->venue)) {
                $venue = (string)$session->venue;
            }
        }

        $record = (object)[
            'actorid' => $actorid,
            'actorusername' => (string)($USER->username ?? ''),
            'actorrole' => $role,
            'sessionid' => $sessionid,
            'sessionname' => \core_text::substr($name, 0, 200),
            'certlevel' => \core_text::substr($level, 0, 20),
            'starttime' => $starttime,
            'instructorid' => $instructorid,
            'venuename' => \core_text::substr($venue, 0, 200),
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
