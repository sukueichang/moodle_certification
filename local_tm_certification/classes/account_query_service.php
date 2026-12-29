<?php
/**
 * Public account lookup backend (Email / national ID) + rate limit + logging.
 *
 * Public PII query defaults OFF until Owner privacy review + explicit ack.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/national_id_helper.php');
require_once(__DIR__ . '/national_id_manager.php');
require_once(__DIR__ . '/certificate_helper.php');
require_once(__DIR__ . '/captcha_manager.php');
require_once(__DIR__ . '/permissions_manager.php');

class account_query_service {

    public const API_VERSION = '1.0.0';

    public const CFG_ENABLED = 'acctquery_enabled';
    public const CFG_EMAIL = 'acctquery_email_enabled';
    public const CFG_NID = 'acctquery_nid_enabled';
    public const CFG_CAPTCHA = 'acctquery_captcha_enabled';
    public const CFG_RATE_MIN = 'acctquery_rate_per_min';
    public const CFG_RATE_HOUR = 'acctquery_rate_per_hour';
    public const CFG_ROLES = 'acctquery_roles';
    /** Explicit privacy/legal ack required before master switch can take effect. */
    public const CFG_PRIVACY_ACK = 'acctquery_privacy_ack';

    public const SESSION_RESET_KEY = 'tm_cert_acctq_resets';
    public const RESET_TOKEN_TTL = 600;
    public const EMAIL_MIN_LENGTH = 5;

    /**
     * Feature flags + guest bootstrap fields for Theme / Grok front-end.
     *
     * @return array
     */
    public static function status(): array {
        global $CFG;
        $privacyacked = self::flag(self::CFG_PRIVACY_ACK, false);
        $master = self::flag(self::CFG_ENABLED, false);
        $enabled = $master && $privacyacked;
        $apibase = (new \moodle_url('/local/tm_certification/api/v1/'))->out(false);

        return [
            'apiVersion' => self::API_VERSION,
            'enabled' => $enabled,
            'emailEnabled' => $enabled && self::flag(self::CFG_EMAIL),
            'nationalIdEnabled' => $enabled && self::flag(self::CFG_NID),
            'captchaEnabled' => self::flag(self::CFG_CAPTCHA, true),
            'ratePerMinute' => self::rate_limit(self::CFG_RATE_MIN, 5),
            'ratePerHour' => self::rate_limit(self::CFG_RATE_HOUR, 30),
            'emailMinLength' => self::EMAIL_MIN_LENGTH,
            'privacyAcked' => $privacyacked,
            'privacyAckRequired' => !$privacyacked,
            'privacyReviewRequired' => !$privacyacked,
            'publicPiiDefaultOff' => !$enabled,
            'sesskey' => sesskey(),
            'wwwroot' => rtrim((string)$CFG->wwwroot, '/'),
            'apiBaseUrl' => $apibase,
            'endpoints' => [
                'status' => (new \moodle_url('/local/tm_certification/api/v1/status.php'))->out(false),
                'captcha' => (new \moodle_url('/local/tm_certification/api/v1/captcha.php'))->out(false),
                'accountQuery' => (new \moodle_url('/local/tm_certification/api/v1/account_query.php'))->out(false),
                'passwordReset' => (new \moodle_url('/local/tm_certification/api/v1/password_reset.php'))->out(false),
            ],
        ];
    }

    /**
     * Master switch is effective only when privacy ack is also set.
     */
    public static function is_enabled(): bool {
        return self::flag(self::CFG_ENABLED, false) && self::flag(self::CFG_PRIVACY_ACK, false);
    }

    /**
     * @return array{ok:bool,code?:string,message?:string,results?:array,resultCount?:int}
     */
    public static function query(string $method, string $value, string $captchatoken, string $captchainput): array {
        $method = \core_text::strtolower(trim($method));
        $ip = national_id_manager::client_ip();
        if ($ip === '') {
            $ip = '0.0.0.0';
        }

        $captchaenabled = self::flag(self::CFG_CAPTCHA, true);
        $captchaok = true;
        if ($captchaenabled) {
            $captchaok = captcha_manager::verify($captchatoken, $captchainput, true);
        }

        $ratelimok = self::check_rate_limit($ip);
        $denied = '';
        $results = [];

        if (!self::is_enabled()) {
            $denied = 'feature_disabled';
        } else if ($method === 'email' && !self::flag(self::CFG_EMAIL)) {
            $denied = 'email_disabled';
        } else if ($method === 'nationalid' && !self::flag(self::CFG_NID)) {
            $denied = 'nationalid_disabled';
        } else if ($method !== 'email' && $method !== 'nationalid') {
            $denied = 'invalid_method';
        } else if ($captchaenabled && !$captchaok) {
            $denied = 'captcha_failed';
        } else if (!$ratelimok) {
            $denied = 'rate_limited';
        } else if ($method === 'email' && \core_text::strlen(trim($value)) < self::EMAIL_MIN_LENGTH) {
            $denied = 'email_too_short';
        } else {
            $roleids = permissions_manager::parse_roleids((string)get_config('local_tm_certification', self::CFG_ROLES));
            if (empty($roleids)) {
                $denied = 'no_roles_configured';
            } else if ($method === 'email') {
                $results = self::search_by_email($value, $roleids);
            } else {
                $errors = national_id_helper::validate($value);
                if (!empty($errors)) {
                    $denied = 'invalid_nationalid';
                } else {
                    $results = self::search_by_nationalid($value, $roleids);
                }
            }
        }

        self::log_query($ip, $method, $value, count($results), $captchaok ? 1 : 0, $ratelimok ? 1 : 0, $denied);

        if ($denied !== '') {
            return [
                'ok' => false,
                'code' => $denied,
                'message' => self::error_message($denied),
                'resultCount' => 0,
                'results' => [],
            ];
        }

        return [
            'ok' => true,
            'code' => 'ok',
            'message' => '',
            'resultCount' => count($results),
            'results' => $results,
        ];
    }

    /**
     * Trigger Moodle native password reset using a short-lived session-bound opaque token
     * issued with a prior successful lookup. Never trusts client email / username /
     * passwordResetAllowed flags.
     *
     * @return array{ok:bool,code:string,message:string}
     */
    public static function request_password_reset(string $resettoken): array {
        global $CFG, $DB;

        $token = trim($resettoken);
        $userid = self::consume_reset_token($token);
        // Always generic — do not reveal validity of token or account.
        if ($userid <= 0) {
            return self::pw_result('accepted');
        }

        $user = $DB->get_record('user', ['id' => $userid], '*', IGNORE_MISSING);
        if (!$user || (int)$user->deleted === 1) {
            return self::pw_result('accepted');
        }
        // Spec: suspended accounts must not recover password.
        if (!empty($user->suspended)) {
            return self::pw_result('accepted');
        }
        if (empty($user->confirmed)) {
            return self::pw_result('accepted');
        }
        if ((int)$user->mnethostid !== (int)$CFG->mnet_localhost_id) {
            return self::pw_result('accepted');
        }

        require_once($CFG->dirroot . '/login/lib.php');
        require_once($CFG->libdir . '/authlib.php');

        // Integrated instructors: no reset mail unless TM is reachable and still entitles them
        // (same gate as forgot_password.php; the final write always goes to TM, never a local hash).
        try {
            if (!\local_tm_certification\bridge\service::reset_allowed_for((string)$user->username, '')) {
                return self::pw_result('accepted');
            }
        } catch (\Throwable $e) {
            return self::pw_result('accepted');
        }

        // Full native Moodle 3.10 path: auth/capability checks, user_password_resets
        // generate/reuse/re-request rules, send_password_change_confirmation_email /
        // send_password_change_info. Catch print_error (mail failure) so AJAX stays JSON.
        try {
            \core_login_process_password_reset($user->username, '');
        } catch (\Throwable $e) {
            // Swallow — response stays generic accepted.
        }

        return self::pw_result('accepted');
    }

    /**
     * @deprecated Prefer request_password_reset(resetToken). Kept for CLI transition only.
     * @return array{ok:bool,code:string,message:string}
     */
    public static function request_password_reset_legacy_identity(string $usernameoremail): array {
        // Intentionally does not send mail — forces callers onto resetToken path.
        unset($usernameoremail);
        return self::pw_result('accepted');
    }

    private static function pw_result(string $code): array {
        return [
            'ok' => true,
            'code' => $code,
            'message' => get_string('acctquery_pwreset_accepted', 'local_tm_certification'),
        ];
    }

    /**
     * Issue opaque reset tokens into the current Moodle session.
     *
     * @return string token or ''
     */
    private static function issue_reset_token(int $userid): string {
        global $SESSION;
        if ($userid <= 0) {
            return '';
        }
        $bag = [];
        if (!empty($SESSION->{self::SESSION_RESET_KEY}) && is_array($SESSION->{self::SESSION_RESET_KEY})) {
            $bag = $SESSION->{self::SESSION_RESET_KEY};
        }
        $now = time();
        foreach ($bag as $k => $meta) {
            if (!is_array($meta) || empty($meta['expires']) || (int)$meta['expires'] < $now || !empty($meta['used'])) {
                unset($bag[$k]);
            }
        }
        $token = random_string(40);
        $bag[$token] = [
            'userid' => $userid,
            'expires' => $now + self::RESET_TOKEN_TTL,
            'used' => 0,
        ];
        // Cap bag size to avoid session bloat.
        if (count($bag) > 30) {
            $bag = array_slice($bag, -20, null, true);
        }
        $SESSION->{self::SESSION_RESET_KEY} = $bag;
        return $token;
    }

    /**
     * Validate + single-use consume. Returns userid or 0.
     */
    private static function consume_reset_token(string $token): int {
        global $SESSION;
        if ($token === '' || empty($SESSION->{self::SESSION_RESET_KEY}) || !is_array($SESSION->{self::SESSION_RESET_KEY})) {
            return 0;
        }
        $bag = $SESSION->{self::SESSION_RESET_KEY};
        if (empty($bag[$token]) || !is_array($bag[$token])) {
            return 0;
        }
        $meta = $bag[$token];
        $userid = isset($meta['userid']) ? (int)$meta['userid'] : 0;
        $expires = isset($meta['expires']) ? (int)$meta['expires'] : 0;
        $used = !empty($meta['used']);
        // Consume regardless of validity to enforce single-use.
        $meta['used'] = 1;
        $bag[$token] = $meta;
        $SESSION->{self::SESSION_RESET_KEY} = $bag;
        if ($used || $expires < time() || $userid <= 0) {
            return 0;
        }
        return $userid;
    }

    /**
     * Re-evaluate reset eligibility server-side (never trust client flags).
     */
    public static function user_may_reset_password(\stdClass $user): bool {
        global $CFG;
        if (empty($user->id) || !empty($user->deleted) || !empty($user->suspended) || empty($user->confirmed)) {
            return false;
        }
        if ((int)$user->mnethostid !== (int)$CFG->mnet_localhost_id) {
            return false;
        }
        require_once($CFG->libdir . '/authlib.php');
        $userauth = get_auth_plugin($user->auth);
        if (!$userauth || !$userauth->can_reset_password() || !is_enabled_auth($user->auth)) {
            return false;
        }
        $systemcontext = \context_system::instance();
        if (!has_capability('moodle/user:changeownpassword', $systemcontext, $user->id)) {
            return false;
        }
        try {
            if (!\local_tm_certification\bridge\service::reset_allowed_for((string)$user->username, '')) {
                return false;
            }
        } catch (\Throwable $e) {
            return false;
        }
        return true;
    }

    /**
     * @param int[] $roleids
     * @return array
     */
    private static function search_by_email(string $partial, array $roleids): array {
        global $DB, $CFG;
        $partial = trim($partial);
        if (\core_text::strlen($partial) < self::EMAIL_MIN_LENGTH) {
            return [];
        }
        $like = $DB->sql_like('u.email', ':q', false, false);
        $params = [
            'q' => '%' . $DB->sql_like_escape($partial) . '%',
            'mnet' => $CFG->mnet_localhost_id,
        ];
        [$rinsql, $rparams] = $DB->get_in_or_equal($roleids, SQL_PARAMS_NAMED, 'r');
        $params += $rparams;
        $sysctx = \context_system::instance()->id;

        $namefields = \get_all_user_name_fields(true, 'u');
        $sql = "SELECT DISTINCT u.id, {$namefields}, u.email, u.suspended, u.confirmed, u.deleted,
                       u.auth, u.mnethostid
                  FROM {user} u
                  JOIN {role_assignments} ra ON ra.userid = u.id AND ra.contextid = :sysctx AND ra.roleid $rinsql
                 WHERE u.deleted = 0
                   AND u.confirmed = 1
                   AND u.mnethostid = :mnet
                   AND $like
              ORDER BY u.lastname ASC, u.firstname ASC, u.id ASC";
        $params['sysctx'] = $sysctx;
        $users = $DB->get_records_sql($sql, $params, 0, 50);
        return self::format_users($users);
    }

    /**
     * @param int[] $roleids
     * @return array
     */
    private static function search_by_nationalid(string $raw, array $roleids): array {
        global $DB, $CFG;
        $ids = national_id_manager::find_userids_by_nationalid($raw);
        if (empty($ids)) {
            return [];
        }
        $userid = $ids[0];
        $user = $DB->get_record('user', ['id' => $userid], '*', IGNORE_MISSING);
        if (!$user || (int)$user->deleted === 1 || (int)$user->confirmed !== 1) {
            return [];
        }
        if ((int)$user->mnethostid !== (int)$CFG->mnet_localhost_id) {
            return [];
        }
        if (!self::user_has_any_role($userid, $roleids)) {
            return [];
        }
        return self::format_users([$user]);
    }

    /**
     * @param int[] $roleids
     */
    private static function user_has_any_role(int $userid, array $roleids): bool {
        global $DB;
        if (empty($roleids)) {
            return false;
        }
        [$insql, $params] = $DB->get_in_or_equal($roleids, SQL_PARAMS_NAMED, 'r');
        $params['uid'] = $userid;
        $params['ctx'] = \context_system::instance()->id;
        return $DB->record_exists_select(
            'role_assignments',
            "userid = :uid AND contextid = :ctx AND roleid $insql",
            $params
        );
    }

    /**
     * Public certificates = issued rows on mapped exam courses only.
     * Excludes receivable (issueid empty) and does not apply exam/instructor expiry.
     *
     * @param \stdClass[] $users
     * @return array
     */
    private static function format_users($users): array {
        $out = [];
        foreach ($users as $user) {
            $certs = self::issued_certificates_for_public_api((int)$user->id);
            $status = !empty($user->suspended) ? 'suspended' : 'active';
            $mayreset = self::user_may_reset_password($user);
            $row = [
                'fullName' => fullname($user),
                'email' => (string)$user->email,
                'accountStatus' => $status,
                'passwordResetAllowed' => $mayreset,
                'certificates' => $certs,
            ];
            // Opaque token only when reset is currently allowed; binds session + userid.
            if ($mayreset) {
                $row['resetToken'] = self::issue_reset_token((int)$user->id);
            } else {
                $row['resetToken'] = null;
            }
            $out[] = $row;
        }
        return $out;
    }

    /**
     * @return array<int,array{name:string,acquiredAt:string,acquiredAtUnix:int}>
     */
    public static function issued_certificates_for_public_api(int $userid): array {
        $certs = [];
        foreach (certificate_helper::get_user_exam_certificates($userid) as $row) {
            // Business rule: only issued (customcert_issues present via helper issueid).
            // Receivable / instructor-course validity / exam expiry are out of scope.
            if (empty($row->issueid)) {
                continue;
            }
            if (isset($row->status) && $row->status !== certificate_helper::STATUS_ISSUED) {
                continue;
            }
            $certs[] = [
                'name' => (string)$row->coursename,
                'acquiredAt' => userdate((int)$row->timecreated, get_string('strftimedatefullshort', 'langconfig')),
                'acquiredAtUnix' => (int)$row->timecreated,
            ];
        }
        return $certs;
    }

    private static function check_rate_limit(string $ip): bool {
        global $DB;
        $permin = self::rate_limit(self::CFG_RATE_MIN, 5);
        $perhour = self::rate_limit(self::CFG_RATE_HOUR, 30);
        $now = time();
        $mincount = $DB->count_records_select(
            'local_tm_cert_acctqlog',
            'ip = :ip AND timecreated >= :t',
            ['ip' => $ip, 't' => $now - 60]
        );
        if ($mincount >= $permin) {
            return false;
        }
        $hourcount = $DB->count_records_select(
            'local_tm_cert_acctqlog',
            'ip = :ip AND timecreated >= :t',
            ['ip' => $ip, 't' => $now - 3600]
        );
        return $hourcount < $perhour;
    }

    private static function log_query(
        string $ip,
        string $method,
        string $value,
        int $resultcount,
        int $captchaok,
        int $ratelimok,
        string $denied
    ): void {
        global $DB;
        $DB->insert_record('local_tm_cert_acctqlog', (object)[
            'timecreated' => time(),
            'ip' => \core_text::substr($ip, 0, 45),
            'method' => \core_text::substr($method, 0, 20),
            'querymasked' => \core_text::substr(national_id_helper::mask_query_value($method, $value), 0, 255),
            'resultcount' => $resultcount,
            'captchaok' => $captchaok,
            'ratelimok' => $ratelimok,
            'deniedreason' => $denied === '' ? null : \core_text::substr($denied, 0, 40),
        ]);
    }

    private static function flag(string $key, bool $default = false): bool {
        $raw = get_config('local_tm_certification', $key);
        if ($raw === false || $raw === null || $raw === '') {
            return $default;
        }
        return (bool)(int)$raw;
    }

    private static function rate_limit(string $key, int $default): int {
        $raw = get_config('local_tm_certification', $key);
        if ($raw === false || $raw === null || $raw === '') {
            return $default;
        }
        $n = (int)$raw;
        return $n > 0 ? $n : $default;
    }

    private static function error_message(string $code): string {
        $key = 'acctquery_err_' . $code;
        if (get_string_manager()->string_exists($key, 'local_tm_certification')) {
            return get_string($key, 'local_tm_certification');
        }
        return $code;
    }
}
