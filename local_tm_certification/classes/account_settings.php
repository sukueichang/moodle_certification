<?php
/**
 * Self-service AICC account settings. Never grants moodle/user:editownprofile.
 *
 * Profile identity fields stay read-only. Avatar and language update only the
 * signed-in user. Password changes go through the authentication plugin.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class account_settings {

    const SECTIONS = ['profile', 'avatar', 'password', 'language'];

    const AVATAR_MAX_BYTES = 2097152;

    /**
     * @return string[]
     */
    public static function sections(): array {
        return self::SECTIONS;
    }

    public static function normalize_section(string $section): string {
        return in_array($section, self::SECTIONS, true) ? $section : 'profile';
    }

    public static function url(string $section = 'profile'): \moodle_url {
        return new \moodle_url('/local/tm_certification/account.php', [
            'section' => self::normalize_section($section),
        ]);
    }

    public static function current_userid(): int {
        global $USER;
        if (empty($USER->id) || isguestuser()) {
            return 0;
        }
        return (int)$USER->id;
    }

    public static function require_self(): int {
        $userid = self::current_userid();
        if ($userid <= 0) {
            throw new \moodle_exception('error_view_access_denied', 'local_tm_certification');
        }
        return $userid;
    }

    /**
     * Posted userid is advisory only. A mismatch is always rejected.
     */
    public static function posted_target_is_self(): bool {
        $posted = optional_param('userid', 0, PARAM_INT);
        if ($posted === 0) {
            return true;
        }
        return $posted === self::current_userid();
    }

    /**
     * Read-only snapshot. Certification identity is never writable here.
     *
     * @return array<int,array{key:string,label:string,value:string,protected:bool}>
     */
    public static function profile_rows(\stdClass $user): array {
        require_once(__DIR__ . '/permissions_manager.php');
        require_once(__DIR__ . '/candidate_manager.php');
        require_once(__DIR__ . '/national_id_manager.php');
        require_once(__DIR__ . '/catalog_manager.php');
        require_once(__DIR__ . '/session_manager.php');
        require_once(__DIR__ . '/dashboard_helper.php');

        $empty = get_string('aicc_account_empty', 'local_tm_certification');
        $view = permissions_manager::resolve_dashboard_view();
        $role = dashboard_helper::role_label_for_view($view === 'none' ? 'examinee' : $view);

        $nid = national_id_manager::get_for_viewer((int)$user->id, $user);
        if ($nid === null || $nid === '') {
            $niddisplay = $empty;
        } else {
            $niddisplay = $nid;
        }

        $candidate = candidate_manager::get_candidate_id((int)$user->id);
        $candidatedisplay = $candidate ? $candidate : $empty;

        $levels = catalog_manager::get_user_instructor_levels((int)$user->id);
        $levelopts = session_manager::level_options();
        $levellabels = [];
        foreach ($levels as $code) {
            $levellabels[] = isset($levelopts[$code]) ? $levelopts[$code] : $code;
        }
        $leveldisplay = empty($levellabels)
            ? $empty
            : implode('、', $levellabels);

        $countries = get_string_manager()->get_list_of_countries(false);
        $country = '';
        if (!empty($user->country) && isset($countries[$user->country])) {
            $country = $countries[$user->country];
        }

        $rows = [
            ['key' => 'fullname', 'label' => get_string('aicc_account_field_name', 'local_tm_certification'),
                'value' => fullname($user), 'protected' => true],
            ['key' => 'username', 'label' => get_string('username'),
                'value' => (string)$user->username, 'protected' => true],
            ['key' => 'email', 'label' => get_string('email'),
                'value' => (string)$user->email, 'protected' => true],
            ['key' => 'nationalid', 'label' => get_string('nationalid_field_name', 'local_tm_certification'),
                'value' => $niddisplay, 'protected' => true],
            ['key' => 'candidateid', 'label' => get_string('aicc_account_field_candidate', 'local_tm_certification'),
                'value' => $candidatedisplay, 'protected' => true],
            ['key' => 'role', 'label' => get_string('aicc_account_field_role', 'local_tm_certification'),
                'value' => $role, 'protected' => true],
            ['key' => 'instructor', 'label' => get_string('aicc_account_field_instructor', 'local_tm_certification'),
                'value' => $leveldisplay, 'protected' => true],
            ['key' => 'institution', 'label' => get_string('institution'),
                'value' => self::plain_or_empty($user->institution ?? '', $empty), 'protected' => true],
            ['key' => 'department', 'label' => get_string('department'),
                'value' => self::plain_or_empty($user->department ?? '', $empty), 'protected' => true],
            ['key' => 'city', 'label' => get_string('city'),
                'value' => self::plain_or_empty($user->city ?? '', $empty), 'protected' => true],
            ['key' => 'country', 'label' => get_string('country'),
                'value' => self::plain_or_empty($country, $empty), 'protected' => true],
            ['key' => 'phone1', 'label' => get_string('phone1'),
                'value' => self::plain_or_empty($user->phone1 ?? '', $empty), 'protected' => true],
        ];
        return $rows;
    }

    /**
     * D6: may this user edit the shared profile (firstname, lastname, email) here?
     *
     * @return array{integrated:bool,ok:bool,reason:string}
     */
    public static function bridge_profile_state(\stdClass $user): array {
        $link = \local_tm_certification\bridge\idlink::get_by_aicc((int)$user->id);
        if (!$link || $link->status !== \local_tm_certification\bridge\idlink::STATUS_ACTIVE) {
            return ['integrated' => false, 'ok' => false, 'reason' => 'notintegrated'];
        }
        $s = \local_tm_certification\bridge\profile_sync::edit_state($user);
        $locked = [];
        if (!empty($s['ok'])) {
            $locked = \local_tm_certification\bridge\profile_sync::fetch_locked_fields($link);
        }
        return ['integrated' => true, 'ok' => $s['ok'], 'reason' => $s['reason'], 'locked_fields' => $locked];
    }

    /**
     * Save the shared profile of an integrated instructor (TM first, then local).
     *
     * @return array{ok:bool,error?:string}
     */
    public static function save_own_profile(string $firstname, string $lastname, string $email): array {
        global $USER, $DB;
        self::require_self();
        if (!self::posted_target_is_self()) {
            return ['ok' => false, 'error' => 'aicc_account_self_only'];
        }
        $user = $DB->get_record('user', ['id' => $USER->id, 'deleted' => 0], '*', MUST_EXIST);
        $link = \local_tm_certification\bridge\idlink::get_by_aicc((int)$user->id);
        $locked = $link ? \local_tm_certification\bridge\profile_sync::fetch_locked_fields($link) : [];
        if (in_array('firstname', $locked, true)) {
            $firstname = (string)$user->firstname;
        }
        if (in_array('lastname', $locked, true)) {
            $lastname = (string)$user->lastname;
        }
        if (in_array('email', $locked, true)) {
            $email = (string)$user->email;
        }
        $res = \local_tm_certification\bridge\profile_sync::edit_own($user, [
            'firstname' => $firstname, 'lastname' => $lastname, 'email' => $email,
        ]);
        if (!empty($res['ok'])) {
            $USER->firstname = $DB->get_field('user', 'firstname', ['id' => $user->id]);
            $USER->lastname = $DB->get_field('user', 'lastname', ['id' => $user->id]);
            $USER->email = $DB->get_field('user', 'email', ['id' => $user->id]);
        }
        return $res;
    }
    /**
     * @return string locked|external|internal|bridge_down|ldap_mis
     */
    public static function password_mode(): string {
        global $USER;
        $userauth = get_auth_plugin($USER->auth);
        if (\local_tm_certification\bridge\idlink::owns_credentials($USER)
                && !\local_tm_certification\bridge\service::password_change_state($USER)['ok']) {
            // Shared password lives at TM Online Training: no change while TM is unreachable / bridge off.
            return 'bridge_down';
        }
        if (self::integrated_parent_auth() === 'ldap') {
            return 'ldap_mis';
        }
        if (!$userauth->can_change_password()) {
            return 'locked';
        }
        if (self::external_password_url_for($userauth)) {
            return 'external';
        }
        return 'internal';
    }

    /**
     * TM auth of an integrated instructor. Empty when unknown. LDAP is never inspected beyond this label.
     */
    public static function integrated_parent_auth(): string {
        global $USER;
        if (!\local_tm_certification\bridge\idlink::owns_credentials($USER)
                || !\local_tm_certification\bridge\idlink::is_integrated($USER)) {
            return '';
        }
        $link = \local_tm_certification\bridge\idlink::get_by_aicc((int)$USER->id);
        if (!$link) {
            return '';
        }
        $live = \local_tm_certification\bridge\entitlement::fetch((int)$link->parent_userid);
        if (empty($live['ok'])) {
            return '';
        }
        return (string)$live['auth'];
    }

    /**
     * External change-password URL of an auth plugin, or null.
     *
     * Bridge-owned instructor accounts (auth_tm_instructor) point core /login/change_password.php to
     * this very AICC page; that URL is not an "external" system, so it is ignored here and the
     * internal form (and its TM-down panel) is shown.
     *
     * @return \moodle_url|string|null
     */
    private static function external_password_url_for($userauth) {
        global $USER;
        if (\local_tm_certification\bridge\idlink::owns_credentials($USER)) {
            return null;
        }
        return $userauth->change_password_url();
    }
    /**
     * @return \moodle_url|string|null
     */
    public static function password_external_url() {
        global $USER;
        $userauth = get_auth_plugin($USER->auth);
        return self::external_password_url_for($userauth);
    }

    /**
     * @return array{ok:bool,error?:string,message?:string}
     */
    public static function change_own_password(string $current, string $new, string $confirm): array {
        global $USER, $CFG;
        self::require_self();
        if (!self::posted_target_is_self()) {
            return ['ok' => false, 'error' => 'aicc_account_self_only'];
        }
        require_once($CFG->libdir . '/moodlelib.php');
        $userauth = get_auth_plugin($USER->auth);
        if (\local_tm_certification\bridge\idlink::owns_credentials($USER)
                && !\local_tm_certification\bridge\service::password_change_state($USER)['ok']) {
            return ['ok' => false, 'error' => 'bridge_password_peerdown'];
        }
        if (self::integrated_parent_auth() === 'ldap') {
            return ['ok' => false, 'message' => get_string('bridge_err_ldap_password_contact_mis', 'local_tm_certification')];
        }
        if (!$userauth->can_change_password() || self::external_password_url_for($userauth)) {
            return ['ok' => false, 'error' => 'aicc_account_password_locked'];
        }
        if ($new !== $confirm) {
            return ['ok' => false, 'error' => 'aicc_account_password_mismatch'];
        }
        if ($current === '' || $new === '') {
            return ['ok' => false, 'error' => 'aicc_account_password_required'];
        }
        if (!$userauth->user_login($USER->username, $current)) {
            $fail = \local_tm_certification\bridge\service::last_failure();
            if ($fail !== null && $fail['code'] !== 'invalid_credentials'
                    && \local_tm_certification\bridge\idlink::owns_credentials($USER)) {
                // TM went away (or refused for another reason) between the health check and the call.
                return ['ok' => false, 'message' => $fail['message']];
            }
            return ['ok' => false, 'error' => 'aicc_account_password_current'];
        }
        $errmsg = '';
        if (!check_password_policy($new, $errmsg, $USER)) {
            if (is_string($errmsg) && $errmsg !== '') {
                $plain = trim(html_entity_decode(strip_tags($errmsg), ENT_QUOTES, 'UTF-8'));
                if ($plain !== '') {
                    return ['ok' => false, 'message' => $plain];
                }
            }
            return ['ok' => false, 'error' => 'aicc_account_password_policy'];
        }
        if ($current === $new) {
            return ['ok' => false, 'error' => 'aicc_account_password_same'];
        }
        if (!$userauth->user_update_password($USER, $new)) {
            $fail = \local_tm_certification\bridge\service::last_failure();
            if ($fail !== null && \local_tm_certification\bridge\idlink::owns_credentials($USER)) {
                return ['ok' => false, 'message' => $fail['message']];
            }
            return ['ok' => false, 'error' => 'aicc_account_password_failed'];
        }
        unset_user_preference('auth_forcepasswordchange', $USER);
        return ['ok' => true];
    }

    /**
     * @return array{ok:bool,error?:string}
     */
    public static function save_own_avatar(): array {
        global $USER, $CFG, $DB;
        $userid = self::require_self();
        if (!self::posted_target_is_self()) {
            return ['ok' => false, 'error' => 'aicc_account_self_only'];
        }
        if (!empty($CFG->disableuserimages)) {
            return ['ok' => false, 'error' => 'aicc_account_avatar_disabled'];
        }
        require_once($CFG->libdir . '/gdlib.php');
        require_once($CFG->libdir . '/filelib.php');
        if (empty($_FILES['avatarfile']) || !is_array($_FILES['avatarfile'])) {
            return ['ok' => false, 'error' => 'aicc_account_avatar_missing'];
        }
        $file = $_FILES['avatarfile'];
        if (!empty($file['error']) && (int)$file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'aicc_account_avatar_missing'];
        }
        $max = (int)min(get_max_upload_file_size(), self::AVATAR_MAX_BYTES);
        if ((int)$file['size'] > $max) {
            return ['ok' => false, 'error' => 'aicc_account_avatar_size'];
        }
        $tmp = (string)$file['tmp_name'];
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'error' => 'aicc_account_avatar_missing'];
        }
        $info = @getimagesize($tmp);
        if ($info === false || empty($info[2])) {
            return ['ok' => false, 'error' => 'aicc_account_avatar_type'];
        }
        $allowed = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF];
        if (!in_array((int)$info[2], $allowed, true)) {
            return ['ok' => false, 'error' => 'aicc_account_avatar_type'];
        }
        $context = \context_user::instance($userid);
        $icon = process_new_icon($context, 'user', 'icon', 0, $tmp);
        if (!$icon) {
            return ['ok' => false, 'error' => 'aicc_account_avatar_failed'];
        }
        $picture = is_numeric($icon) ? (int)$icon : 1;
        if ($picture <= 0) {
            $picture = 1;
        }
        $DB->set_field('user', 'picture', $picture, ['id' => $userid]);
        $USER->picture = $picture;
        return ['ok' => true];
    }

    /**
     * @return array{ok:bool,error?:string}
     */
    public static function delete_own_avatar(): array {
        global $USER, $CFG, $DB;
        $userid = self::require_self();
        if (!self::posted_target_is_self()) {
            return ['ok' => false, 'error' => 'aicc_account_self_only'];
        }
        if (!empty($CFG->disableuserimages)) {
            return ['ok' => false, 'error' => 'aicc_account_avatar_disabled'];
        }
        $context = \context_user::instance($userid);
        $fs = get_file_storage();
        $fs->delete_area_files($context->id, 'user', 'icon');
        $DB->set_field('user', 'picture', 0, ['id' => $userid]);
        $USER->picture = 0;
        return ['ok' => true];
    }

    /**
     * Writes only user.lang (+ session and choice cookie). No other profile fields.
     *
     * @return array{ok:bool,error?:string}
     */
    public static function set_own_language(string $lang): array {
        global $USER, $SESSION, $DB;
        require_once(__DIR__ . '/login_language.php');
        $userid = self::require_self();
        if (!self::posted_target_is_self()) {
            return ['ok' => false, 'error' => 'aicc_account_self_only'];
        }
        if (!login_language::is_allowed($lang)) {
            return ['ok' => false, 'error' => 'aicc_account_language_invalid'];
        }
        $SESSION->lang = $lang;
        $USER->lang = $lang;
        $DB->set_field('user', 'lang', $lang, ['id' => $userid]);
        login_language::persist_choice($lang);
        return ['ok' => true];
    }

    protected static function plain_or_empty(string $value, string $empty): string {
        $value = trim($value);
        return $value === '' ? $empty : $value;
    }
}
