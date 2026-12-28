<?php
/**
 * AICC custom login page (plugin-scoped, full-viewport shell).
 *
 * Activated only when login_page_manager::is_enabled() sets alternateloginurl.
 * Uses Moodle core authenticate_user_login + logintoken — does not rewrite auth.
 * Renders a standalone HTML document (no Moodle theme chrome / footer).
 *
 * Language: explicit login choice (default zh_tw) is copied onto $SESSION->lang
 * and this user's lang field so later pages follow the login screen.
 * Other accounts are not updated.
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
require_once(__DIR__ . '/classes/login_language.php');

use local_tm_certification\account_query_service;
use local_tm_certification\appearance_manager;
use local_tm_certification\dashboard_helper;
use local_tm_certification\login_page_manager;
use local_tm_certification\login_language;
use local_tm_certification\login_view;

// Already logged in → site home (avoid login loop). Does not alter logged-in lang prefs here.
if (isloggedin() && !isguestuser()) {
    redirect(dashboard_helper::dashboard_landing_url());
}

/**
 * Guest login language.
 * Site language, browser autodetect, and a pre-filled $SESSION->lang are not a
 * choice. Default is zh_tw until the user hits a language control (langset=1)
 * or already has the aicc_lang_choice cookie.
 */
$langparam = optional_param('lang', '', PARAM_ALPHANUMEXT);
$explicit = optional_param('langset', 0, PARAM_BOOL);
// Language already fixed by setup.php for this request, before we override the session.
$loadedlang = current_language();
$cookie = isset($_COOKIE[login_language::COOKIE]) ? (string)$_COOKIE[login_language::COOKIE] : '';
if (!empty($SESSION->aicc_login_lang) && $cookie === ''
        && login_language::is_allowed((string)$SESSION->aicc_login_lang)) {
    $cookie = (string)$SESSION->aicc_login_lang;
    login_language::persist_choice($cookie);
}
unset($SESSION->aicc_login_lang);

$loginlang = login_language::resolve($langparam, $cookie, (bool)$explicit);
if ($explicit && login_language::is_allowed($langparam)) {
    login_language::persist_choice($loginlang);
}
$SESSION->lang = $loginlang;
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $loadedlang !== $loginlang) {
    $redirectparams = ['lang' => $loginlang];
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

$customenabled = login_page_manager::is_enabled();
$querystatus = account_query_service::status();
$showqueryentry = !empty($querystatus['enabled']);
$showforgotentry = true;

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(login_page_manager::login_url());
$PAGE->set_pagelayout('embedded');
$PAGE->set_title(get_string('aicc_site_title', 'local_tm_certification'));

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
        // Core login clears $SESSION->lang when the account already has a lang.
        // Keep the login-page choice for this user only. Other accounts are untouched.
        complete_user_login($user);
        $SESSION->lang = $loginlang;
        $USER->lang = $loginlang;
        if ((int)$user->id > 0 && (string)$user->lang !== $loginlang) {
            $DB->set_field('user', 'lang', $loginlang, ['id' => (int)$user->id]);
        }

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
    // Instructor bridge (auth_tm_instructor): operational failures (TM Online Training unreachable,
    // bridge off, ...) are reported through $SESSION->loginerrormsg, which core login/index.php
    // would show. Show the same text here instead of a misleading "invalid login".
    if (!empty($SESSION->loginerrormsg) && is_string($SESSION->loginerrormsg)) {
        $errormsg = $SESSION->loginerrormsg;
    }
    unset($SESSION->loginerrormsg);
    $bridgefail = \local_tm_certification\bridge\service::last_failure();
    if (is_array($bridgefail) && ($bridgefail['detail'] ?? '') === 'username_drift') {
        $errormsg = get_string('bridge_err_username_drift', 'local_tm_certification');
    }
    if ($errormsg === '') {
        // Same wording policy as core login/index.php. $autherror holds AUTH_LOGIN_* values, which are
        // NOT the `errorcode` URL parameter scheme used by the switch below (before this fix a wrong
        // password, AUTH_LOGIN_FAILED = 3, was reported as "cookies are not enabled").
        $errormsg = ((int)$autherror === AUTH_LOGIN_UNAUTHORISED)
            ? get_string('unauthorisedlogin', '', $username)
            : get_string('invalidlogin');
    }
    $frm->username = $username;
    // Failed login: keep $SESSION->lang ($loginlang) for re-render.
    $SESSION->lang = $loginlang;
}

$bridgeerr = optional_param('bridgeerr', '', PARAM_ALPHANUMEXT);
if ($bridgeerr !== '' && $errormsg === '') {
    $errmsgkey = 'bridge_login_err_' . $bridgeerr;
    $errormsg = get_string_manager()->string_exists($errmsgkey, 'local_tm_certification')
        ? get_string($errmsgkey, 'local_tm_certification')
        : get_string('bridge_login_err_failed', 'local_tm_certification');
}

if ($errorcode && $errormsg === '') {
    // Core login/index.php redirects to alternateloginurl before it consumes $SESSION->loginerrormsg,
    // so a bridge operational message (TM unreachable, bridge off) is still pending here.
    if ($_SERVER['REQUEST_METHOD'] !== 'POST'
            && !empty($SESSION->loginerrormsg) && is_string($SESSION->loginerrormsg)) {
        $errormsg = $SESSION->loginerrormsg;
    }
    unset($SESSION->loginerrormsg);
}

if ($errorcode && $errormsg === '') {
    // Moodle 3.10 core login/index.php `errorcode` URL parameter scheme.
    switch ($errorcode) {
        case 1:
            $errormsg = get_string('cookiesnotenabled');
            break;
        case 2:
            $errormsg = get_string('username') . ': ' . get_string('invalidusername');
            break;
        case 3:
            $errormsg = get_string('invalidlogin');
            break;
        case 4:
            $errormsg = get_string('sessionerroruser', 'error');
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
$title = get_string('aicc_site_title', 'local_tm_certification');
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
    'showssoentry' => \local_tm_certification\bridge\sso::entry_available(),
    'ssourl' => \local_tm_certification\bridge\sso::start_url()->out(false),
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
$favicontags = appearance_manager::favicon_link_tags();
if ($favicontags !== '') {
    echo $favicontags . "\n";
}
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
