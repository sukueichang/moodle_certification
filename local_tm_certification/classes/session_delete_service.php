<?php
/**
 * Instructor session delete: eligibility, captcha, audit (reuses Admin delete_session).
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
    public const CAPTCHA_TTL = 300;

    public const OUTCOME_SUCCESS = 'success';
    public const OUTCOME_DENIED = 'denied';
    public const OUTCOME_FAILED = 'failed';

    /**
     * Instructor owns this session (assigned instructor).
     */
    public static function instructor_owns_session(\stdClass $session, int $userid): bool {
        return $userid > 0 && (int)($session->instructorid ?? 0) === $userid;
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
            // Any assess_res row (even null score) blocks — avoids orphan score shells.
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
     * Natural-language block message for UI (zh uses lang string).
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
     * Impact lines + counts for confirm dialog (natural language).
     *
     * @return array{enrolcount:int,lines:string[]}
     */
    public static function impact_summary(int $sessionid): array {
        $enrolcount = session_manager::count_enrols($sessionid);
        $lines = [
            get_string('session_delete_impact_session', 'local_tm_certification'),
            get_string('session_delete_impact_roster', 'local_tm_certification', $enrolcount),
            get_string('session_delete_impact_accounts', 'local_tm_certification'),
            get_string('session_delete_impact_other', 'local_tm_certification'),
            get_string('session_delete_impact_irreversible', 'local_tm_certification'),
        ];
        return ['enrolcount' => $enrolcount, 'lines' => $lines];
    }

    /**
     * Issue image captcha bound to actor + session (reuses captcha_manager renderer).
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
     * Perform instructor delete. Captcha is verified inside the service (cannot be bypassed by caller flag).
     *
     * @return array{ok:bool,message:string,code?:string}
     */
    public static function delete_as_instructor(
        int $sessionid,
        int $actorid,
        string $captchatoken,
        string $captchainput
    ): array {
        global $DB;

        $captchaok = self::verify_captcha($captchatoken, $captchainput, $actorid, $sessionid);
        if (!$captchaok) {
            self::write_log($actorid, null, $sessionid, 0, self::OUTCOME_DENIED, 'captcha_failed', false, []);
            return [
                'ok' => false,
                'code' => 'captcha_failed',
                'message' => get_string('session_delete_captcha_failed', 'local_tm_certification'),
            ];
        }

        if (!$DB->get_manager()->table_exists('local_tm_cert_sessdellog')) {
            return [
                'ok' => false,
                'code' => 'audit_unavailable',
                'message' => get_string('session_delete_failed', 'local_tm_certification'),
            ];
        }

        $enrolcount = 0;
        $session = null;
        $impact = ['enrolcount' => 0, 'lines' => []];
        $userids = [];

        $transaction = $DB->start_delegated_transaction();
        try {
            // Lock session row for TOCTOU (Security Review #3).
            $session = $DB->get_record_sql(
                'SELECT * FROM {local_tm_cert_sessions} WHERE id = :id FOR UPDATE',
                ['id' => $sessionid]
            );
            if (!$session) {
                $transaction->allow_commit();
                self::write_log($actorid, null, $sessionid, 0, self::OUTCOME_DENIED, 'not_found', true, []);
                return [
                    'ok' => false,
                    'message' => get_string('error_view_access_denied', 'local_tm_certification'),
                ];
            }
            if (!self::instructor_owns_session($session, $actorid)) {
                $transaction->allow_commit();
                self::write_log($actorid, $session, $sessionid, 0, self::OUTCOME_DENIED, 'not_owner', true, []);
                return [
                    'ok' => false,
                    'message' => get_string('error_view_access_denied', 'local_tm_certification'),
                ];
            }

            $enrolcount = session_manager::count_enrols($sessionid);
            $impact = self::impact_summary($sessionid);
            $userids = $DB->get_fieldset_select(
                'local_tm_cert_enrols',
                'userid',
                'sessionid = :sid',
                ['sid' => $sessionid]
            );
            $userids = array_values(array_unique(array_map('intval', $userids ?: [])));

            $blocks2 = self::get_block_codes($sessionid);
            if (!empty($blocks2)) {
                $transaction->allow_commit();
                self::write_log($actorid, $session, $sessionid, $enrolcount, self::OUTCOME_DENIED,
                    implode(',', $blocks2), true, ['blocks' => $blocks2]);
                return ['ok' => false, 'message' => self::block_message($blocks2)];
            }

            // Audit row inside same transaction (fail-closed if insert fails).
            self::write_log($actorid, $session, $sessionid, $enrolcount, self::OUTCOME_SUCCESS, '', true, [
                'enrols_deleted' => $enrolcount,
                'userids' => $userids,
                'impact' => $impact['lines'],
            ], true);

            session_manager::delete_session($sessionid);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            // Delegated txn rolls back on exception; log failure outside the txn.
            if (!empty($DB) && $DB->is_transaction_started()) {
                try {
                    $DB->force_transaction_rollback();
                } catch (\Throwable $ignored) {
                    // Already closed.
                }
            }
            self::write_log($actorid, $session, $sessionid, $enrolcount, self::OUTCOME_FAILED,
                'exception', true, ['error_code' => 'delete_failed']);
            return ['ok' => false, 'message' => get_string('session_delete_failed', 'local_tm_certification')];
        }

        return ['ok' => true, 'message' => get_string('session_deleted', 'local_tm_certification')];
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
        // Fail-closed when written exam is enabled but quiz is unmapped / missing (Security Review #5).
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
