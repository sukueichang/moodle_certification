<?php
/**
 * AICC account settings: profile (read-only), avatar, password, language.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/permissions_manager.php');
require_once(__DIR__ . '/classes/dashboard_helper.php');
require_once(__DIR__ . '/classes/account_settings.php');
require_once(__DIR__ . '/classes/login_language.php');

use local_tm_certification\account_settings;
use local_tm_certification\dashboard_helper;
use local_tm_certification\login_language;
use local_tm_certification\permissions_manager;

require_login();
permissions_manager::require_view_access();
$userid = account_settings::require_self();

$section = account_settings::normalize_section(optional_param('section', 'profile', PARAM_ALPHA));
$context = context_system::instance();
$PAGE->set_context($context);
$pageurl = account_settings::url($section);
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('standard');
$title = get_string('aicc_account_title', 'local_tm_certification');
$PAGE->set_title($title);
$PAGE->set_heading($title);
$PAGE->requires->css(new moodle_url('/local/tm_certification/styles/account.css'));
dashboard_helper::prepare_shell_page();

$notice = '';
$noticetype = 'info';

if (data_submitted() && confirm_sesskey()) {
    if (!account_settings::posted_target_is_self()) {
        $notice = get_string('aicc_account_self_only', 'local_tm_certification');
        $noticetype = 'error';
    } else {
        $action = optional_param('action', '', PARAM_ALPHANUMEXT);
        $result = null;
        if ($section === 'profile' && $action === 'profile') {
            $result = account_settings::save_own_profile(
                optional_param('firstname', '', PARAM_RAW_TRIMMED),
                optional_param('lastname', '', PARAM_RAW_TRIMMED),
                optional_param('email', '', PARAM_RAW_TRIMMED)
            );
        } else if ($section === 'avatar' && $action === 'upload') {
            $result = account_settings::save_own_avatar();
        } else if ($section === 'avatar' && $action === 'delete') {
            $result = account_settings::delete_own_avatar();
        } else if ($section === 'password' && $action === 'password') {
            $result = account_settings::change_own_password(
                optional_param('currentpassword', '', PARAM_RAW),
                optional_param('newpassword', '', PARAM_RAW),
                optional_param('confirmpassword', '', PARAM_RAW)
            );
        } else if ($section === 'language' && $action === 'language') {
            $result = account_settings::set_own_language(optional_param('lang', '', PARAM_ALPHANUMEXT));
        }
        if (is_array($result) && !empty($result['ok'])) {
            $okkeys = [
                'profile' => 'bridge_profile_saved',
                'avatar' => 'aicc_account_avatar_saved',
                'password' => 'aicc_account_password_saved',
                'language' => 'aicc_account_language_saved',
            ];
            if ($section === 'avatar' && $action === 'delete') {
                $okkeys['avatar'] = 'aicc_account_avatar_removed';
            }
            redirect(account_settings::url($section), get_string($okkeys[$section], 'local_tm_certification'));
        }
        if (is_array($result)) {
            if (!empty($result['message'])) {
                $notice = $result['message'];
            } else if (!empty($result['error'])) {
                $notice = get_string($result['error'], 'local_tm_certification');
            }
            $noticetype = 'error';
        }
    }
}

$tabs = [
    'profile' => get_string('aicc_user_profile', 'local_tm_certification'),
    'avatar' => get_string('aicc_user_avatar', 'local_tm_certification'),
    'password' => get_string('aicc_user_password', 'local_tm_certification'),
    'language' => get_string('aicc_user_language', 'local_tm_certification'),
];

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    $title,
    get_string('aicc_account_intro', 'local_tm_certification'),
    'account'
);

echo html_writer::start_tag('nav', [
    'class' => 'aicc-account-tabs',
    'aria-label' => $title,
]);
foreach ($tabs as $key => $label) {
    $cls = 'aicc-account-tabs__link';
    if ($key === $section) {
        $cls .= ' is-active';
    }
    echo html_writer::link(account_settings::url($key), s($label), ['class' => $cls]);
}
echo html_writer::end_tag('nav');

if ($notice !== '') {
    echo dashboard_helper::render_alert($notice, $noticetype);
}

if ($section === 'profile') {
    echo local_tm_certification_render_account_profile($USER);
} else if ($section === 'avatar') {
    echo local_tm_certification_render_account_avatar($USER, $OUTPUT, $userid);
} else if ($section === 'password') {
    echo local_tm_certification_render_account_password($userid);
} else {
    echo local_tm_certification_render_account_language($userid);
}

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();

/**
 * @param stdClass $user
 * @return string
 */
function local_tm_certification_render_account_profile(stdClass $user): string {
    $html = html_writer::start_div('aicc-panel aicc-account-panel');
    $html .= html_writer::tag('h2', get_string('aicc_user_profile', 'local_tm_certification'), [
        'class' => 'aicc-panel__title',
    ]);
    $html .= html_writer::div(
        s(get_string('aicc_account_readonly_note', 'local_tm_certification')),
        'aicc-panel__intro'
    );
    $html .= html_writer::start_tag('dl', ['class' => 'aicc-account-dl']);
    foreach (account_settings::profile_rows($user) as $row) {
        $html .= html_writer::tag('dt', s($row['label']));
        $html .= html_writer::tag('dd', s($row['value']));
    }
    $html .= html_writer::end_tag('dl');
    $bridge = account_settings::bridge_profile_state($user);
    if ($bridge['integrated']) {
        $html .= local_tm_certification_render_bridge_profile_form($user, $bridge);
    } else {
        $html .= html_writer::div(
            s(get_string('aicc_account_editable_none', 'local_tm_certification')),
            'aicc-account-note'
        );
    }
    $html .= html_writer::end_div();
    return $html;
}

/**
 * @param stdClass $user
 * @param renderer_base $output
 * @param int $userid
 * @return string
 */
function local_tm_certification_render_account_avatar(stdClass $user, $output, int $userid): string {
    global $CFG;
    $html = html_writer::start_div('aicc-panel aicc-account-panel');
    $html .= html_writer::tag('h2', get_string('aicc_user_avatar', 'local_tm_certification'), [
        'class' => 'aicc-panel__title',
    ]);
    if (!empty($CFG->disableuserimages)) {
        $html .= dashboard_helper::render_alert(
            get_string('aicc_account_avatar_disabled', 'local_tm_certification'),
            'warn'
        );
        $html .= html_writer::end_div();
        return $html;
    }
    $html .= html_writer::div(
        s(get_string('aicc_account_avatar_help', 'local_tm_certification')),
        'aicc-panel__intro'
    );
    $picture = '';
    if (is_object($output) && method_exists($output, 'user_picture')) {
        $picture = $output->user_picture($user, [
            'size' => 100,
            'link' => false,
            'class' => 'aicc-account-avatar__photo',
            'alt' => fullname($user),
        ]);
    }
    $html .= html_writer::div($picture, 'aicc-account-avatar__preview');

    $html .= html_writer::start_tag('form', [
        'method' => 'post',
        'action' => account_settings::url('avatar')->out(false),
        'enctype' => 'multipart/form-data',
        'class' => 'aicc-account-form',
    ]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'userid', 'value' => $userid]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'upload']);
    $html .= html_writer::start_div('aicc-field');
    $html .= html_writer::tag('label', get_string('aicc_account_avatar_file', 'local_tm_certification'), [
        'for' => 'aicc-avatar-file',
    ]);
    $html .= html_writer::empty_tag('input', [
        'type' => 'file',
        'name' => 'avatarfile',
        'id' => 'aicc-avatar-file',
        'accept' => 'image/jpeg,image/png,image/gif',
        'required' => 'required',
    ]);
    $html .= html_writer::end_div();
    $html .= html_writer::tag('button', get_string('aicc_account_avatar_save', 'local_tm_certification'), [
        'type' => 'submit',
        'class' => 'aicc-btn aicc-btn--primary',
    ]);
    $html .= html_writer::end_tag('form');

    if (!empty($user->picture)) {
        $html .= html_writer::start_tag('form', [
            'method' => 'post',
            'action' => account_settings::url('avatar')->out(false),
            'class' => 'aicc-account-form aicc-account-form--inline',
        ]);
        $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'userid', 'value' => $userid]);
        $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'delete']);
        $html .= html_writer::tag('button', get_string('aicc_account_avatar_delete', 'local_tm_certification'), [
            'type' => 'submit',
            'class' => 'aicc-btn aicc-btn--ghost',
        ]);
        $html .= html_writer::end_tag('form');
    }
    $html .= html_writer::end_div();
    return $html;
}

/**
 * @param int $userid
 * @return string
 */
function local_tm_certification_render_account_password(int $userid): string {
    $html = html_writer::start_div('aicc-panel aicc-account-panel');
    $html .= html_writer::tag('h2', get_string('aicc_user_password', 'local_tm_certification'), [
        'class' => 'aicc-panel__title',
    ]);
    $mode = account_settings::password_mode();
    if ($mode === 'locked') {
        $html .= dashboard_helper::render_alert(
            get_string('aicc_account_password_locked', 'local_tm_certification'),
            'warn'
        );
        $html .= html_writer::end_div();
        return $html;
    }
    if ($mode === 'ldap_mis') {
        $html .= dashboard_helper::render_alert(
            get_string('bridge_err_ldap_password_contact_mis', 'local_tm_certification'),
            'warn'
        );
        $html .= html_writer::end_div();
        return $html;
    }
    if ($mode === 'bridge_down') {
        $html .= dashboard_helper::render_alert(get_string('bridge_password_peerdown', 'local_tm_certification'), 'warn');
        $html .= html_writer::end_div();
        return $html;
    }
    if ($mode === 'external') {
        $ext = account_settings::password_external_url();
        $html .= dashboard_helper::render_alert(
            get_string('aicc_account_password_external', 'local_tm_certification'),
            'info'
        );
        if ($ext) {
            $html .= html_writer::link($ext, get_string('aicc_user_password', 'local_tm_certification'), [
                'class' => 'aicc-btn aicc-btn--primary',
            ]);
        }
        $html .= html_writer::end_div();
        return $html;
    }
    $html .= html_writer::div(
        s(get_string('aicc_account_password_help', 'local_tm_certification')),
        'aicc-panel__intro'
    );
    $html .= html_writer::start_tag('form', [
        'method' => 'post',
        'action' => account_settings::url('password')->out(false),
        'class' => 'aicc-account-form',
        'autocomplete' => 'off',
    ]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'userid', 'value' => $userid]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'password']);
    $fields = [
        'currentpassword' => [get_string('aicc_account_password_current_label', 'local_tm_certification'), 'current-password'],
        'newpassword' => [get_string('aicc_account_password_new_label', 'local_tm_certification'), 'new-password'],
        'confirmpassword' => [get_string('aicc_account_password_confirm_label', 'local_tm_certification'), 'new-password'],
    ];
    foreach ($fields as $name => $meta) {
        $html .= html_writer::start_div('aicc-field');
        $html .= html_writer::tag('label', s($meta[0]), ['for' => 'aicc-' . $name]);
        $html .= html_writer::empty_tag('input', [
            'type' => 'password',
            'name' => $name,
            'id' => 'aicc-' . $name,
            'class' => 'aicc-input',
            'required' => 'required',
            'autocomplete' => $meta[1],
        ]);
        $html .= html_writer::end_div();
    }
    $html .= html_writer::tag('button', get_string('aicc_account_password_save', 'local_tm_certification'), [
        'type' => 'submit',
        'class' => 'aicc-btn aicc-btn--primary',
    ]);
    $html .= html_writer::end_tag('form');
    $html .= html_writer::end_div();
    return $html;
}

/**
 * @param int $userid
 * @return string
 */
function local_tm_certification_render_account_language(int $userid): string {
    $html = html_writer::start_div('aicc-panel aicc-account-panel');
    $html .= html_writer::tag('h2', get_string('aicc_user_language', 'local_tm_certification'), [
        'class' => 'aicc-panel__title',
    ]);
    $current = current_language();
    $html .= html_writer::start_tag('form', [
        'method' => 'post',
        'action' => account_settings::url('language')->out(false),
        'class' => 'aicc-account-form',
    ]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'userid', 'value' => $userid]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'language']);
    $labels = ['zh_tw' => '繁體中文', 'en' => 'English'];
    $html .= html_writer::start_div('aicc-account-langs');
    foreach ($labels as $code => $label) {
        if (!login_language::is_allowed($code)) {
            continue;
        }
        $id = 'aicc-lang-' . $code;
        $attrs = [
            'type' => 'radio',
            'name' => 'lang',
            'id' => $id,
            'value' => $code,
        ];
        if ($current === $code) {
            $attrs['checked'] = 'checked';
        }
        $html .= html_writer::start_div('aicc-account-lang');
        $html .= html_writer::empty_tag('input', $attrs);
        $html .= html_writer::tag('label', s($label), ['for' => $id]);
        $html .= html_writer::end_div();
    }
    $html .= html_writer::end_div();
    $html .= html_writer::tag('button', get_string('aicc_account_language_save', 'local_tm_certification'), [
        'type' => 'submit',
        'class' => 'aicc-btn aicc-btn--primary',
    ]);
    $html .= html_writer::end_tag('form');
    $html .= html_writer::end_div();
    return $html;
}

/**
 * D6: integrated instructors edit firstname / lastname / email (synced with TM Online Training).
 *
 * @param stdClass $user
 * @param array $state from account_settings::bridge_profile_state()
 * @return string
 */
function local_tm_certification_render_bridge_profile_form(stdClass $user, array $state): string {
    $html = html_writer::tag('h3', get_string('bridge_profile_title', 'local_tm_certification'), [
        'class' => 'aicc-panel__subtitle',
    ]);
    $html .= html_writer::div(s(get_string('bridge_profile_intro', 'local_tm_certification')), 'aicc-panel__intro');
    if (!$state['ok']) {
        $html .= dashboard_helper::render_alert(
            get_string('bridge_edit_' . $state['reason'], 'local_tm_certification'),
            'warn'
        );
        return $html;
    }
    $html .= html_writer::start_tag('form', [
        'method' => 'post',
        'action' => account_settings::url('profile')->out(false),
        'class' => 'aicc-account-form',
        'autocomplete' => 'off',
    ]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'userid', 'value' => (int)$user->id]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'profile']);
    $fields = [
        'firstname' => ['firstname', 'text', 'given-name'],
        'lastname' => ['lastname', 'text', 'family-name'],
        'email' => ['email', 'email', 'email'],
    ];
    $locked = isset($state['locked_fields']) && is_array($state['locked_fields']) ? $state['locked_fields'] : [];
    if ($locked) {
        $html .= dashboard_helper::render_alert(
            get_string('bridge_profile_field_locked', 'local_tm_certification'),
            'info'
        );
    }
    foreach ($fields as $name => $meta) {
        $islocked = in_array($name, $locked, true);
        $html .= html_writer::start_div('aicc-field');
        $html .= html_writer::tag('label', get_string($meta[0]), ['for' => 'aicc-bridge-' . $name]);
        $attrs = [
            'type' => $meta[1],
            'name' => $name,
            'id' => 'aicc-bridge-' . $name,
            'class' => 'aicc-input',
            'required' => 'required',
            'maxlength' => 100,
            'value' => (string)$user->{$name},
            'autocomplete' => $meta[2],
        ];
        if ($islocked) {
            $attrs['readonly'] = 'readonly';
            $attrs['aria-readonly'] = 'true';
        }
        $html .= html_writer::empty_tag('input', $attrs);
        $html .= html_writer::end_div();
    }
    $html .= html_writer::tag('button', get_string('savechanges'), [
        'type' => 'submit',
        'class' => 'aicc-btn aicc-btn--primary',
    ]);
    $html .= html_writer::end_tag('form');
    return $html;
}