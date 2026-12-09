<?php
/**
 * AICC custom login page (plugin-scoped).
 *
 * Activated only when login_page_manager::is_enabled() sets alternateloginurl.
 * Uses Moodle core authenticate_user_login + logintoken — does not rewrite auth.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/authlib.php');
require_once(__DIR__ . '/classes/login_page_manager.php');
require_once(__DIR__ . '/classes/appearance_manager.php');
require_once(__DIR__ . '/classes/dashboard_helper.php');

use local_tm_certification\appearance_manager;
use local_tm_certification\dashboard_helper;
use local_tm_certification\login_page_manager;

// Already logged in → site home (avoid login loop). Custom page remains
// reachable when disabled (preview); only alternateloginurl takeover when enabled.
if (isloggedin() && !isguestuser()) {
    redirect(dashboard_helper::dashboard_landing_url());
}

$customenabled = login_page_manager::is_enabled();

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(login_page_manager::login_url());
$PAGE->set_pagelayout('login');
$PAGE->set_title(get_string('aicc_login_page_title', 'local_tm_certification'));
$PAGE->add_body_class('aicc-login-page');
$PAGE->requires->css(new moodle_url('/local/tm_certification/styles/fonts.css'));
$PAGE->requires->css(new moodle_url('/local/tm_certification/styles/design_system.css'));
$PAGE->requires->css(new moodle_url('/local/tm_certification/styles_dashboard.css'));
$PAGE->requires->css(new moodle_url('/local/tm_certification/styles/login.css'));

$settings = appearance_manager::get_settings();
$brand = appearance_manager::brand_copy();

$errorcode = optional_param('errorcode', 0, PARAM_INT);
$errormsg = '';
$frm = (object)[
    'username' => optional_param('username', '', PARAM_RAW),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && confirm_sesskey()) {
    $username = trim(core_text::strtolower(required_param('username', PARAM_RAW)));
    $password = required_param('password', PARAM_RAW);
    $logintoken = optional_param('logintoken', '', PARAM_ALPHANUM);

    $user = null;
    $autherror = 0;
    if ($username === 'guest' && empty($CFG->guestloginbutton)) {
        $errormsg = get_string('aicc_login_error_guest', 'local_tm_certification');
    } else {
        // Core auth — do not replace password engine.
        $user = authenticate_user_login($username, $password, false, $autherror, $logintoken);
    }

    if ($user) {
        complete_user_login($user);
        // Prevent bounce back to this login URL.
        if (!empty($SESSION->wantsurl)) {
            $wants = $SESSION->wantsurl;
            $loginout = login_page_manager::login_url()->out(false);
            if (strpos($wants, $loginout) === 0) {
                $SESSION->wantsurl = null;
            }
        }
        $dest = empty($SESSION->wantsurl)
            ? dashboard_helper::dashboard_landing_url()
            : new moodle_url($SESSION->wantsurl);
        redirect($dest);
    }

    $errorcode = (int)$autherror;
    $frm->username = $username;
}

if ($errorcode && $errormsg === '') {
    // Map common Moodle login error codes without inventing new auth rules.
    switch ($errorcode) {
        case 1:
            $errormsg = get_string('invalidlogin');
            break;
        case 2:
            $errormsg = get_string('username') . ': ' . get_string('invalidusername');
            break;
        case 3:
            $errormsg = get_string('cookiesnotenabled');
            break;
        case 4:
            $errormsg = get_string('invalidlogin'); // Force password change path handled by core post-login.
            break;
        default:
            $errormsg = get_string('invalidlogin');
            break;
    }
}

$logintoken = \core\session\manager::get_login_token();
$apistatusurl = (new moodle_url('/local/tm_certification/api/v1/status.php'))->out(false);

$PAGE->requires->js(new moodle_url('/local/tm_certification/javascript/aicc_login.js'), true);
$PAGE->requires->js_init_code(
    'window.AICC_LOGIN = ' . json_encode([
        'statusUrl' => $apistatusurl,
        'strings' => [
            'queryTitle' => get_string('aicc_login_query_title', 'local_tm_certification'),
            'queryHint' => get_string('aicc_login_query_hint', 'local_tm_certification'),
            'methodEmail' => get_string('aicc_login_method_email', 'local_tm_certification'),
            'methodNid' => get_string('aicc_login_method_nid', 'local_tm_certification'),
            'captcha' => get_string('aicc_login_captcha', 'local_tm_certification'),
            'refreshCaptcha' => get_string('aicc_login_captcha_refresh', 'local_tm_certification'),
            'search' => get_string('aicc_login_search', 'local_tm_certification'),
            'close' => get_string('aicc_login_close', 'local_tm_certification'),
            'resetConfirm' => get_string('aicc_login_reset_confirm', 'local_tm_certification'),
            'resetSend' => get_string('aicc_login_reset_send', 'local_tm_certification'),
            'resetCancel' => get_string('aicc_login_reset_cancel', 'local_tm_certification'),
            'resetAccepted' => get_string('aicc_login_reset_accepted', 'local_tm_certification'),
            'suspended' => get_string('aicc_login_account_suspended', 'local_tm_certification'),
            'certs' => get_string('aicc_login_certs', 'local_tm_certification'),
            'noCerts' => get_string('aicc_login_no_certs', 'local_tm_certification'),
            'incomplete50' => get_string('aicc_login_results_incomplete', 'local_tm_certification'),
            'featureOff' => get_string('aicc_login_query_disabled', 'local_tm_certification'),
            'privacy' => get_string('aicc_login_privacy_notice', 'local_tm_certification'),
            'empty' => get_string('aicc_login_query_empty', 'local_tm_certification'),
            'forgot' => get_string('aicc_login_forgot', 'local_tm_certification'),
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';'
    . 'if (window.AICC_LOGIN_BOOT) { window.AICC_LOGIN_BOOT(); }'
);

$cssvars = appearance_manager::css_variables_block($settings);
$bg = !empty($settings['login_bg_dataurl']) ? (string)$settings['login_bg_dataurl'] : '';
$logo = !empty($settings['logo_dataurl']) ? (string)$settings['logo_dataurl'] : '';

echo $OUTPUT->header();
echo html_writer::tag('style', $cssvars);

$loginattrs = ['id' => 'aicc-login'];
if ($bg !== '') {
    // data URL already validated as image/* in appearance sanitize.
    $loginattrs['style'] = '--aicc-login-bg:url("' . $bg . '")';
}
echo html_writer::start_div('aicc-login aicc-scope', $loginattrs);

echo html_writer::start_div('aicc-login__lang');
$langs = get_string_manager()->get_list_of_translations();
$currentlang = current_language();
foreach (['zh_tw', 'en'] as $want) {
    if (!isset($langs[$want])) {
        continue;
    }
    $url = new moodle_url($PAGE->url, ['lang' => $want]);
    $cls = 'aicc-login__lang-link' . ($currentlang === $want ? ' is-active' : '');
    echo html_writer::link($url, s($langs[$want]), ['class' => $cls]);
}
echo html_writer::end_div();

echo html_writer::start_div('aicc-login__stage');
echo html_writer::start_div('aicc-login__brand');
if ($logo !== '') {
    echo html_writer::empty_tag('img', [
        'src' => $logo,
        'alt' => s($brand['mark']),
        'class' => 'aicc-login__logo',
    ]);
}
echo html_writer::div(s($brand['mark']), 'aicc-login__mark');
echo html_writer::div(s($brand['sub']), 'aicc-login__sub');
echo html_writer::div(s($brand['eyebrow']), 'aicc-login__eyebrow');
echo html_writer::end_div();

echo html_writer::start_div('aicc-login__card');
echo html_writer::tag('h1', get_string('aicc_login_heading', 'local_tm_certification'), ['class' => 'aicc-login__title']);
if (!$customenabled) {
    echo html_writer::div(get_string('aicc_login_preview_only', 'local_tm_certification'), 'aicc-alert aicc-alert--info');
}

if ($errormsg !== '') {
    echo html_writer::div(s($errormsg), 'aicc-alert aicc-alert--error');
}

echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => login_page_manager::login_url()->out(false),
    'class' => 'aicc-login__form',
    'id' => 'aicc-login-form',
    'autocomplete' => 'on',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'logintoken', 'value' => $logintoken]);

echo html_writer::start_div('aicc-login__field');
echo html_writer::tag('label', get_string('username'), ['for' => 'aicc-username']);
echo html_writer::empty_tag('input', [
    'type' => 'text',
    'name' => 'username',
    'id' => 'aicc-username',
    'class' => 'aicc-login__input',
    'value' => s($frm->username),
    'autocapitalize' => 'none',
    'autocorrect' => 'off',
    'required' => 'required',
]);
echo html_writer::end_div();

echo html_writer::start_div('aicc-login__field');
echo html_writer::tag('label', get_string('password'), ['for' => 'aicc-password']);
echo html_writer::empty_tag('input', [
    'type' => 'password',
    'name' => 'password',
    'id' => 'aicc-password',
    'class' => 'aicc-login__input',
    'required' => 'required',
]);
echo html_writer::end_div();

echo html_writer::tag('button', get_string('login'), [
    'type' => 'submit',
    'class' => 'aicc-btn aicc-btn--primary aicc-login__submit',
]);
echo html_writer::end_tag('form');

echo html_writer::start_div('aicc-login__links');
echo html_writer::tag('button', get_string('aicc_login_open_query', 'local_tm_certification'), [
    'type' => 'button',
    'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm',
    'id' => 'aicc-login-open-query',
]);
echo html_writer::end_div();
echo html_writer::end_div(); // card
echo html_writer::end_div(); // stage

// Footer
$footer = (string)($settings['login_footer_text'] ?? '');
$privacyurl = trim((string)($settings['login_privacy_url'] ?? ''));
$contacturl = trim((string)($settings['login_contact_url'] ?? ''));
echo html_writer::start_tag('footer', ['class' => 'aicc-login__footer']);
if ($footer !== '') {
    echo html_writer::div(s($footer), 'aicc-login__footer-text');
} else {
    echo html_writer::div(s($brand['mark'] . ' · ' . get_string('aicc_login_copyright', 'local_tm_certification', date('Y'))),
        'aicc-login__footer-text');
}
echo html_writer::start_div('aicc-login__footer-links');
if ($privacyurl !== '') {
    echo html_writer::link($privacyurl, get_string('aicc_login_privacy_link', 'local_tm_certification'), [
        'target' => '_blank',
        'rel' => 'noopener noreferrer',
    ]);
}
if ($contacturl !== '') {
    echo html_writer::link($contacturl, get_string('aicc_login_contact_link', 'local_tm_certification'), [
        'target' => '_blank',
        'rel' => 'noopener noreferrer',
    ]);
}
echo html_writer::end_div();
echo html_writer::end_tag('footer');

// Account query modal shell (filled by JS).
echo html_writer::div('', 'aicc-login-modal', [
    'id' => 'aicc-login-modal',
    'hidden' => 'hidden',
    'role' => 'dialog',
    'aria-modal' => 'true',
    'aria-labelledby' => 'aicc-login-modal-title',
]);

echo html_writer::end_div(); // aicc-login
echo $OUTPUT->footer();
