<?php
/**
 * AICC forgot-password request page.
 *
 * Uses Moodle core_login_process_password_reset. Token links stay on native
 * /login/forgot_password.php so $CFG->forgottenpasswordurl must remain empty.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/authlib.php');
require_once($CFG->dirroot . '/login/lib.php');
require_once(__DIR__ . '/classes/login_page_manager.php');
require_once(__DIR__ . '/classes/appearance_manager.php');
require_once(__DIR__ . '/classes/dashboard_helper.php');
require_once(__DIR__ . '/classes/login_view.php');
require_once(__DIR__ . '/classes/login_language.php');

use local_tm_certification\appearance_manager;
use local_tm_certification\dashboard_helper;
use local_tm_certification\login_language;
use local_tm_certification\login_page_manager;
use local_tm_certification\login_view;

$token = optional_param('token', '', PARAM_ALPHANUM);
if ($token !== '') {
    redirect(new moodle_url('/login/forgot_password.php', ['token' => $token]));
}

if (isloggedin() && !isguestuser()) {
    redirect(dashboard_helper::dashboard_landing_url());
}

$langparam = optional_param('lang', '', PARAM_ALPHANUMEXT);
$explicit = optional_param('langset', 0, PARAM_BOOL);
$loadedlang = current_language();
$cookie = isset($_COOKIE[login_language::COOKIE]) ? (string)$_COOKIE[login_language::COOKIE] : '';
$loginlang = login_language::resolve($langparam, $cookie, (bool)$explicit);
if ($explicit && login_language::is_allowed($langparam)) {
    login_language::persist_choice($loginlang);
}
$SESSION->lang = $loginlang;
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $loadedlang !== $loginlang) {
    redirect(new moodle_url(login_page_manager::forgot_url(), ['lang' => $loginlang]));
}

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(login_page_manager::forgot_url());
$PAGE->set_pagelayout('embedded');
$PAGE->set_title(get_string('aicc_forgot_title', 'local_tm_certification'));

$settings = appearance_manager::get_settings();
$errormsg = '';
$notice = '';
$sent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    $username = trim(optional_param('username', '', PARAM_RAW));
    $email = trim(optional_param('email', '', PARAM_RAW_TRIMMED));
    if ($username !== '') {
        $email = '';
    } else if ($email === '') {
        $errormsg = get_string('aicc_forgot_need_one', 'local_tm_certification');
    }
    if ($errormsg === '') {
        try {
            // Integrated instructors: reset only when TM is reachable and still entitles them;
            // the reset itself ends in a TM password update through auth_tm_instructor (same generic reply).
            if (\local_tm_certification\bridge\service::reset_allowed_for($username, $email)) {
                core_login_process_password_reset($username, $email);
            }
        } catch (\Throwable $e) {
            // Same copy whether mail failed or the account is unknown.
        }
        $sent = true;
        $notice = get_string('aicc_forgot_sent', 'local_tm_certification');
    }
}

$lang = current_language();
$dir = (right_to_left() ? 'rtl' : 'ltr');
$title = get_string('aicc_forgot_title', 'local_tm_certification');
$cssfiles = [
    '/local/tm_certification/styles/fonts.css',
    '/local/tm_certification/styles/design_system.css',
    '/local/tm_certification/styles/login.css',
];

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
echo login_view::render_forgot([
    'settings' => $settings,
    'errormsg' => $errormsg,
    'notice' => $notice,
    'sent' => $sent,
]);
echo '</body>' . "\n";
echo '</html>';
exit;
