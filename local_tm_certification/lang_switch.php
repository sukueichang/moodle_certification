<?php
/**
 * Apply an explicit zh_tw / en choice to the session, the current user, and the choice cookie.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/login_language.php');
require_once(__DIR__ . '/classes/dashboard_helper.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\login_language;

require_login();
require_sesskey();

$lang = required_param('lang', PARAM_ALPHANUMEXT);
if (!login_language::is_allowed($lang)) {
    throw new moodle_exception('invalidparameter');
}

$SESSION->lang = $lang;
$USER->lang = $lang;
if (!empty($USER->id)) {
    $DB->set_field('user', 'lang', $lang, ['id' => (int)$USER->id]);
}
login_language::persist_choice($lang);

$redirect = optional_param('redirect', '', PARAM_LOCALURL);
if ($redirect === '') {
    $redirect = dashboard_helper::dashboard_landing_url()->out(false);
}
redirect(new moodle_url($redirect));
