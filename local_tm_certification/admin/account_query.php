<?php
/**
 * AICC account lookup management hub (Admin).
 *
 * Master switch requires explicit privacy/legal acknowledgement. CAPTCHA and
 * rate limits do not replace that gate.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/account_query_service.php');
require_once(__DIR__ . '/../classes/national_id_helper.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');

use local_tm_certification\account_query_service;
use local_tm_certification\dashboard_helper;
use local_tm_certification\permissions_manager;

require_login();
$context = context_system::instance();
require_capability('moodle/site:config', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/account_query.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('nav_account_query', 'local_tm_certification'));
$PAGE->set_heading(get_string('nav_account_query', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();

$action = optional_param('action', '', PARAM_ALPHA);

if ($action === 'save' && confirm_sesskey()) {
    $privacyack = optional_param('privacy_ack', 0, PARAM_INT) ? 1 : 0;
    $enabled = optional_param('enabled', 0, PARAM_INT) ? 1 : 0;
    $blockedenable = false;
    // Enforce: cannot enable public PII without privacy ack.
    if ($enabled && !$privacyack) {
        $enabled = 0;
        $blockedenable = true;
    }
    set_config(account_query_service::CFG_PRIVACY_ACK, $privacyack, 'local_tm_certification');
    set_config(account_query_service::CFG_ENABLED, $enabled, 'local_tm_certification');
    set_config(account_query_service::CFG_EMAIL, optional_param('email_enabled', 0, PARAM_INT) ? 1 : 0, 'local_tm_certification');
    set_config(account_query_service::CFG_NID, optional_param('nid_enabled', 0, PARAM_INT) ? 1 : 0, 'local_tm_certification');
    set_config(account_query_service::CFG_CAPTCHA, optional_param('captcha_enabled', 0, PARAM_INT) ? 1 : 0, 'local_tm_certification');
    $permin = max(1, optional_param('rate_per_min', 5, PARAM_INT));
    $perhour = max(1, optional_param('rate_per_hour', 30, PARAM_INT));
    set_config(account_query_service::CFG_RATE_MIN, $permin, 'local_tm_certification');
    set_config(account_query_service::CFG_RATE_HOUR, $perhour, 'local_tm_certification');
    $roles = optional_param_array('roles', [], PARAM_INT);
    $roles = array_values(array_filter(array_map('intval', $roles), static function($id) {
        return $id > 0;
    }));
    set_config(account_query_service::CFG_ROLES, implode(',', $roles), 'local_tm_certification');
    if ($blockedenable) {
        redirect($PAGE->url, get_string('acctquery_privacy_ack_required', 'local_tm_certification'), null,
            \core\output\notification::NOTIFY_ERROR);
    }
    redirect($PAGE->url, get_string('acctquery_saved', 'local_tm_certification'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

$status = account_query_service::status();
$privacyacked = !empty($status['privacyAcked']);
$masterraw = (int)get_config('local_tm_certification', account_query_service::CFG_ENABLED) === 1;
$emailraw = (int)get_config('local_tm_certification', account_query_service::CFG_EMAIL) === 1;
$nidraw = (int)get_config('local_tm_certification', account_query_service::CFG_NID) === 1;
$captcharaw = get_config('local_tm_certification', account_query_service::CFG_CAPTCHA);
$captcharaw = ($captcharaw === false || $captcharaw === '' || $captcharaw === null) ? true : ((int)$captcharaw === 1);

// Moodle 3.10.4 lib/accesslib.php:
//   role_get_names(context $context = null, $rolenamedisplay = ROLENAME_ALIAS, $returnmenu = null)
//   role_fix_names($roleoptions, context $context = null, ...)
// Never call role_fix_names(null, true) — arg2 must be context|null (TypeError).
$allroles = role_get_names($context, ROLENAME_ORIGINAL);
$selected = permissions_manager::parse_roleids((string)get_config('local_tm_certification', account_query_service::CFG_ROLES));

$logs = $DB->get_records('local_tm_cert_acctqlog', null, 'timecreated DESC', '*', 0, 50);
$audits = $DB->get_records('local_tm_cert_nidaudit', null, 'timecreated DESC', '*', 0, 50);

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('nav_account_query', 'local_tm_certification'),
    '',
    'account_query'
);

echo dashboard_helper::render_alert(get_string('acctquery_privacy_banner', 'local_tm_certification'), 'warn');

if (!$privacyacked) {
    echo dashboard_helper::render_alert(get_string('acctquery_privacy_ack_hint', 'local_tm_certification'), 'info');
}

echo html_writer::start_div('aicc-panel');

echo html_writer::tag('p',
    get_string('acctquery_effective_status', 'local_tm_certification') . ': ' .
    ($status['enabled'] ? get_string('yes') : get_string('no'))
);

echo html_writer::div(
    html_writer::link(
        new moodle_url('/local/tm_certification/admin/nationalid_backfill.php'),
        get_string('nav_nationalid_backfill', 'local_tm_certification'),
        ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
    ),
    'aicc-page-actions'
);

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'save']);

echo html_writer::div(
    html_writer::checkbox('privacy_ack', 1, $privacyacked,
        ' ' . get_string('acctquery_privacy_ack', 'local_tm_certification'))
);
echo html_writer::div(
    html_writer::checkbox('enabled', 1, $masterraw,
        ' ' . get_string('acctquery_enabled', 'local_tm_certification'))
);
echo html_writer::div(
    html_writer::checkbox('email_enabled', 1, $emailraw,
        ' ' . get_string('acctquery_email_enabled', 'local_tm_certification'))
);
echo html_writer::div(
    html_writer::checkbox('nid_enabled', 1, $nidraw,
        ' ' . get_string('acctquery_nid_enabled', 'local_tm_certification'))
);
echo html_writer::div(
    html_writer::checkbox('captcha_enabled', 1, $captcharaw,
        ' ' . get_string('acctquery_captcha_enabled', 'local_tm_certification'))
);

echo html_writer::div(get_string('acctquery_rate_per_min', 'local_tm_certification') . ' ' .
    html_writer::empty_tag('input', [
        'type' => 'number', 'name' => 'rate_per_min', 'min' => 1,
        'value' => (int)$status['ratePerMinute'],
    ]));
echo html_writer::div(get_string('acctquery_rate_per_hour', 'local_tm_certification') . ' ' .
    html_writer::empty_tag('input', [
        'type' => 'number', 'name' => 'rate_per_hour', 'min' => 1,
        'value' => (int)$status['ratePerHour'],
    ]));

echo html_writer::tag('h3', get_string('acctquery_roles', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
echo html_writer::tag('p', get_string('acctquery_roles_desc', 'local_tm_certification'), ['class' => 'aicc-panel__intro']);
foreach ($allroles as $role) {
    $id = (int)$role->id;
    echo html_writer::div(
        html_writer::checkbox('roles[]', $id, in_array($id, $selected, true), ' ' . $role->localname)
    );
}

echo html_writer::start_div('aicc-page-actions');
echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'class' => 'aicc-btn aicc-btn--primary',
    'value' => get_string('savechanges'),
]);
echo html_writer::end_div();
echo html_writer::end_tag('form');
echo html_writer::end_div(); // Settings panel.

echo html_writer::start_div('aicc-panel');
echo html_writer::tag('h3', get_string('acctquery_logs', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
$table = new html_table();
$table->head = ['time', 'ip', 'method', 'query', 'count', 'captcha', 'rate', 'denied'];
foreach ($logs as $log) {
    $table->data[] = [
        userdate((int)$log->timecreated),
        s($log->ip),
        s($log->method),
        s($log->querymasked),
        (int)$log->resultcount,
        (int)$log->captchaok,
        (int)$log->ratelimok,
        s((string)$log->deniedreason),
    ];
}
echo dashboard_helper::render_data_table($table);
echo html_writer::end_div();

echo html_writer::start_div('aicc-panel');
echo html_writer::tag('h3', get_string('nationalid_audit_logs', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
$atable = new html_table();
$atable->head = ['time', 'actor', 'target', 'action', 'old', 'new', 'ip'];
foreach ($audits as $a) {
    $atable->data[] = [
        userdate((int)$a->timecreated),
        (int)$a->actorid,
        (int)$a->targetuserid,
        s($a->action),
        s((string)$a->oldmasked),
        s((string)$a->newmasked),
        s((string)$a->ip),
    ];
}
echo dashboard_helper::render_data_table($atable);
echo html_writer::end_div();

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
