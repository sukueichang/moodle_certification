<?php
/**
 * AICC custom login page (plugin-scoped, full-viewport shell).
 *
 * Activated only when login_page_manager::is_enabled() sets alternateloginurl.
 * Uses Moodle core authenticate_user_login + logintoken — does not rewrite auth.
 * Renders a standalone HTML document (no Moodle theme chrome / footer).
 *
 * Language: Moodle native $SESSION->lang (not a permanent user profile field).
 * After complete_user_login, re-apply session lang because core login/index.php
 * unsets $SESSION->lang when the user record has a lang preference.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/authlib.php');
require_once(__DIR__ . '/classes/login_page_manager.php');
require_once(__DIR__ . '/classes/appearance_manager.php');
require_once(__DIR__ . '/classes/dashboard_helper.php');
require_once(__DIR__ . '/classes/login_view.php');
require_once(__DIR__ . '/classes/account_query_service.php');

use local_tm_certification\account_query_service;
use local_tm_certification\appearance_manager;
use local_tm_certification\dashboard_helper;
use local_tm_certification\login_page_manager;
use local_tm_certification\login_view;

// Already logged in → site home (avoid login loop). Does not alter logged-in lang prefs here.
if (isloggedin() && !isguestuser()) {
    redirect(dashboard_helper::dashboard_landing_url());
}

/**
 * Guest login language via Moodle native $SESSION->lang.
 * Allowed: zh_tw (default) | en. No Admin setting; no user DB write.
 */
$allowedlang = ['zh_tw' => true, 'en' => true];
$langparam = optional_param('lang', null, PARAM_ALPHANUMEXT);

// One-time migrate from older aicc_login_lang helper → native session.
if (!empty($SESSION->aicc_login_lang) && empty($SESSION->lang)
        && isset($allowedlang[$SESSION->aicc_login_lang])) {
    $SESSION->lang = $SESSION->aicc_login_lang;
}
unset($SESSION->aicc_login_lang);

if ($langparam !== null && $langparam !== '' && isset($allowedlang[$langparam])) {
    $SESSION->lang = $langparam;
} else if (empty($SESSION->lang) || !isset($allowedlang[$SESSION->lang])) {
    $SESSION->lang = 'zh_tw';
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $redirectparams = ['lang' => 'zh_tw'];
        $u = optional_param('username', '', PARAM_RAW);
        if ($u !== '') {
            $redirectparams['username'] = $u;
        }
        $ec = optional_param('errorcode', 0, PARAM_INT);
        if ($ec) {
            $redirectparams['errorcode'] = $ec;
        }
        redirect(new moodle_url(login_page_manager::login_url(), $redirectparams));
    }
} else if (current_language() !== $SESSION->lang
        && $_SERVER['REQUEST_METHOD'] !== 'POST'
        && ($langparam === null || $langparam === '')) {
    // Keep Moodle string packs aligned with session choice.
    redirect(new moodle_url(login_page_manager::login_url(), ['lang' => $SESSION->lang]));
}

// Chosen login language for post-auth session re-apply.
$loginlang = isset($allowedlang[$SESSION->lang]) ? $SESSION->lang : 'zh_tw';

$customenabled = login_page_manager::is_enabled();
$querystatus = account_query_service::status();
$showqueryentry = !empty($querystatus['enabled']);
$showforgotentry = true;

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(login_page_manager::login_url());
$PAGE->set_pagelayout('embedded');
$PAGE->set_title(get_string('aicc_login_page_title', 'local_tm_certification'));

$settings = appearance_manager::get_settings();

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
        $user = authenticate_user_login($username, $password, false, $autherror, $logintoken);
    }

    if ($user) {
        // Moodle core login/index.php unsets $SESSION->lang when $user->lang is set,
        // so profile lang wins. We re-apply the login-page choice to $SESSION->lang
        // (session override only — never write user.lang / preferences).
        complete_user_login($user);
        $SESSION->lang = $loginlang;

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
        // Carry lang on first redirect so string packs load correctly immediately.
        if ($dest instanceof moodle_url) {
            $dest->param('lang', $loginlang);
        }
        redirect($dest);
    }

    $errorcode = (int)$autherror;
    $frm->username = $username;
    // Failed login: keep $SESSION->lang ($loginlang) for re-render.
    $SESSION->lang = $loginlang;
}

if ($errorcode && $errormsg === '') {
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
        default:
            $errormsg = get_string('invalidlogin');
            break;
    }
}

$logintoken = \core\session\manager::get_login_token();
$apistatusurl = (new moodle_url('/local/tm_certification/api/v1/status.php'))->out(false);

$cssfiles = [
    '/local/tm_certification/styles/fonts.css',
    '/local/tm_certification/styles/design_system.css',
    '/local/tm_certification/styles_dashboard.css',
    '/local/tm_certification/styles/login.css',
];

$lang = current_language();
$dir = right_to_left() ? 'rtl' : 'ltr';
$title = get_string('aicc_login_page_title', 'local_tm_certification');
$boot = 'window.AICC_LOGIN = ' . json_encode([
    'statusUrl' => $apistatusurl,
    'queryEnabled' => $showqueryentry,
    'emailEnabled' => !empty($querystatus['emailEnabled']),
    'nationalIdEnabled' => !empty($querystatus['nationalIdEnabled']),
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
        'showPassword' => get_string('aicc_login_show_password', 'local_tm_certification'),
        'hidePassword' => get_string('aicc_login_hide_password', 'local_tm_certification'),
        'methodLabel' => get_string('aicc_login_method_label', 'local_tm_certification'),
        'queryValue' => get_string('aicc_login_query_value', 'local_tm_certification'),
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';'
    . 'if (window.AICC_LOGIN_BOOT) { window.AICC_LOGIN_BOOT(); }';

$body = login_view::render([
    'settings' => $settings,
    'preview' => false,
    'errormsg' => $errormsg,
    'username' => $frm->username,
    'customenabled' => $customenabled,
    'logintoken' => $logintoken,
    'showqueryentry' => $showqueryentry,
    'showforgotentry' => $showforgotentry,
]);

@header('Content-Type: text/html; charset=utf-8');
@header('X-Frame-Options: sameorigin');

echo '<!DOCTYPE html>' . "\n";
echo '<html lang="' . s($lang) . '" dir="' . $dir . '">' . "\n";
echo '<head>' . "\n";
echo '<meta charset="utf-8" />' . "\n";
echo '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />' . "\n";
echo '<meta name="robots" content="noindex" />' . "\n";
echo '<title>' . s($title) . '</title>' . "\n";
foreach ($cssfiles as $path) {
    $href = (new moodle_url($path))->out(false);
    echo '<link rel="stylesheet" href="' . s($href) . '" />' . "\n";
}
echo '<style>' . appearance_manager::css_variables_block($settings) . '</style>' . "\n";
echo '</head>' . "\n";
echo '<body class="aicc-login-page">' . "\n";
echo $body;
$jsurl = (new moodle_url('/local/tm_certification/javascript/aicc_login.js'))->out(false);
echo '<script src="' . s($jsurl) . '"></script>' . "\n";
echo '<script>' . $boot . '</script>' . "\n";
echo '</body>' . "\n";
echo '</html>';
exit;
