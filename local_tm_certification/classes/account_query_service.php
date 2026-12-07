<?php
/**
 * Public account lookup backend (Email / national ID) + rate limit + logging.
 *
 * Public PII query defaults OFF until Owner privacy review passes.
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

    /**
     * Feature flags for Theme / Grok front-end.
     *
     * @return array
     */
    public static function status(): array {
        return [
            'apiVersion' => self::API_VERSION,
            'enabled' => self::is_enabled(),
            'emailEnabled' => self::flag(self::CFG_EMAIL),
            'nationalIdEnabled' => self::flag(self::CFG_NID),
            'captchaEnabled' => self::flag(self::CFG_CAPTCHA, true),
            'ratePerMinute' => self::rate_limit(self::CFG_RATE_MIN, 5),
            'ratePerHour' => self::rate_limit(self::CFG_RATE_HOUR, 30),
            'emailMinLength' => 5,
            'privacyReviewRequired' => true,
            'publicPiiDefaultOff' => !self::is_enabled(),
        ];
    }

    public static function is_enabled(): bool {
        return self::flag(self::CFG_ENABLED, false);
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
     * Trigger Moodle native password reset for a username/email from a prior lookup.
     * Does not accept arbitrary recipient override.
     *
     * @return array{ok:bool,code:string,message:string}
     */
    public static function request_password_reset(string $usernameorEmail): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/login/lib.php');
        require_once($CFG->libdir . '/authlib.php');

        $raw = trim($usernameorEmail);
        if ($raw === '') {
            return self::pw_result('accepted'); // Generic — do not reveal.
        }

        $user = null;
        if (strpos($raw, '@') !== false) {
            $users = $DB->get_records_select(
                'user',
                'deleted = 0 AND mnethostid = :m AND ' . $DB->sql_equal('email', ':e', false),
                ['m' => $CFG->mnet_localhost_id, 'e' => $raw],
                'id ASC',
                '*',
                0,
                2
            );
            if (count($users) === 1) {
                $user = reset($users);
            }
        } else {
            $user = $DB->get_record('user', [
                'username' => \core_text::strtolower($raw),
                'mnethostid' => $CFG->mnet_localhost_id,
                'deleted' => 0,
            ]);
        }

        // Always return generic accepted unless hard misconfiguration.
        if (!$user) {
            return self::pw_result('accepted');
        }
        if (!empty($user->suspended)) {
            // Spec #21: suspended accounts must not recover password.
            return self::pw_result('accepted');
        }
        if (empty($user->confirmed)) {
            return self::pw_result('accepted');
        }

        try {
            $auth = get_auth_plugin($user->auth);
            if ($auth && $auth->can_reset_password() && is_enabled_auth($user->auth)) {
                // Native Moodle path.
                $status = send_password_change_confirmation_email($user);
                unset($status);
            }
        } catch (\Throwable $e) {
            // Swallow — generic response.
        }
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
     * @param int[] $roleids
     * @return array
     */
    private static function search_by_email(string $partial, array $roleids): array {
        global $DB, $CFG;
        $partial = trim($partial);
        if (\core_text::strlen($partial) < 5) {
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

        $sql = "SELECT DISTINCT u.id, u.firstname, u.lastname, u.email, u.suspended, u.confirmed, u.deleted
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
     * @param \stdClass[] $users
     * @return array
     */
    private static function format_users($users): array {
        $out = [];
        foreach ($users as $user) {
            $certs = [];
            foreach (certificate_helper::get_user_exam_certificates((int)$user->id) as $row) {
                if (empty($row->issueid)) {
                    continue; // Only issued = acquired.
                }
                $certs[] = [
                    'name' => (string)$row->coursename,
                    'acquiredAt' => userdate((int)$row->timecreated, get_string('strftimedatefullshort', 'langconfig')),
                    'acquiredAtUnix' => (int)$row->timecreated,
                ];
            }
            $status = !empty($user->suspended) ? 'suspended' : 'active';
            $out[] = [
                'fullName' => fullname($user),
                'email' => (string)$user->email,
                'accountStatus' => $status,
                'passwordResetAllowed' => $status === 'active',
                'certificates' => $certs,
            ];
        }
        return $out;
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
