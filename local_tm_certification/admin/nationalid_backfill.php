<?php
/**
 * Admin national ID backfill + gap statistics (AICC).
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/national_id_backfill.php');
require_once(__DIR__ . '/../classes/national_id_helper.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\national_id_backfill;
use local_tm_certification\national_id_helper;
use local_tm_certification\permissions_manager;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);
if (!permissions_manager::user_can_manage()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$PAGE->set_url(new moodle_url('/local/tm_certification/admin/nationalid_backfill.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('nav_nationalid_backfill', 'local_tm_certification'));
$PAGE->set_heading(get_string('nav_nationalid_backfill', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();

$action = optional_param('action', '', PARAM_ALPHANUMEXT);
$notice = null;
$noticetype = \core\output\notification::NOTIFY_INFO;
$preview = null;

/**
 * Send generated CSV content.
 */
function local_tm_certification_nid_send_csv(string $filename, string $content): void {
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($content));
    echo $content;
    exit;
}

if ($action === 'export_missing' && confirm_sesskey()) {
    $csv = national_id_backfill::missing_csv(national_id_backfill::missing_users());
    local_tm_certification_nid_send_csv('nationalid_missing.csv', $csv);
}

if ($action === 'export_exceptions' && confirm_sesskey()) {
    $token = required_param('token', PARAM_ALPHANUMEXT);
    $key = 'tm_cert_nidbf_' . $token;
    if (empty($SESSION->$key)
            || empty($SESSION->$key['items'])
            || (int)($SESSION->$key['userid'] ?? 0) !== (int)$USER->id) {
        throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
    }
    $csv = national_id_backfill::exception_csv($SESSION->$key['items'], false);
    local_tm_certification_nid_send_csv('nationalid_exceptions.csv', $csv);
}

if ($action === 'save_gap_roles' && confirm_sesskey()) {
    $roles = optional_param_array('gap_roles', [], PARAM_INT);
    $roles = array_values(array_filter(array_map('intval', $roles), static function($id) {
        return $id > 0;
    }));
    set_config(national_id_backfill::CFG_GAP_ROLES, implode(',', $roles), 'local_tm_certification');
    $notice = get_string('changessaved');
    $noticetype = \core\output\notification::NOTIFY_SUCCESS;
}

if ($action === 'upload' && confirm_sesskey()) {
    if (empty($_FILES['userfile']['tmp_name']) || !is_uploaded_file($_FILES['userfile']['tmp_name'])) {
        $notice = get_string('nationalid_backfill_error_empty', 'local_tm_certification');
        $noticetype = \core\output\notification::NOTIFY_ERROR;
    } else {
        $content = file_get_contents($_FILES['userfile']['tmp_name']);
        $parsed = national_id_backfill::parse_upload($content, $_FILES['userfile']['name']);
        if (empty($parsed['rows'])) {
            $notice = !empty($parsed['errors'])
                ? implode(' ', $parsed['errors'])
                : get_string('nationalid_backfill_error_empty', 'local_tm_certification');
            $noticetype = \core\output\notification::NOTIFY_ERROR;
        } else {
            $preview = national_id_backfill::preview($parsed['rows']);
            $token = random_string(16);
            $SESSION->{'tm_cert_nidbf_' . $token} = [
                'userid' => (int)$USER->id,
                'items' => $preview['items'],
                'rows' => $parsed['rows'],
                'time' => time(),
            ];
            $preview['token'] = $token;
            if (!empty($parsed['errors'])) {
                $notice = implode(' ', $parsed['errors']);
                $noticetype = \core\output\notification::NOTIFY_WARNING;
            }
        }
    }
}

if ($action === 'confirm' && confirm_sesskey()) {
    $token = required_param('token', PARAM_ALPHANUMEXT);
    $key = 'tm_cert_nidbf_' . $token;
    if (empty($SESSION->$key)
            || empty($SESSION->$key['rows'])
            || (int)($SESSION->$key['userid'] ?? 0) !== (int)$USER->id) {
        $notice = get_string('nationalid_backfill_preview_expired', 'local_tm_certification');
        $noticetype = \core\output\notification::NOTIFY_ERROR;
    } else {
        $result = national_id_backfill::confirm($SESSION->$key['rows'], $USER);
        $SESSION->$key['items'] = $result['items'];
        $notice = get_string('nationalid_backfill_result', 'local_tm_certification', (object)[
            'written' => $result['written'],
            'same' => $result['same'],
            'skipped' => $result['skipped'],
        ]);
        $noticetype = $result['skipped'] > 0
            ? \core\output\notification::NOTIFY_WARNING
            : \core\output\notification::NOTIFY_SUCCESS;
        $preview = [
            'items' => $result['items'],
            'counts' => [],
            'token' => $token,
            'confirmed' => true,
        ];
    }
}

$stats = national_id_backfill::gap_stats();
$allroles = permissions_manager::role_options();
$selected = national_id_backfill::gap_roleids();

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('nav_nationalid_backfill', 'local_tm_certification'),
    '',
    'nationalid_backfill'
);

// Stepper (presentation only): 1 upload, 2 preview, 3 result.
if ($preview && !empty($preview['confirmed'])) {
    $stepactive = 2;
} else if ($preview) {
    $stepactive = 1;
} else {
    $stepactive = 0;
}
echo dashboard_helper::render_stepper([
    get_string('nationalid_backfill_upload_heading', 'local_tm_certification'),
    get_string('nationalid_backfill_preview_heading', 'local_tm_certification'),
    get_string('nationalid_backfill_result_heading', 'local_tm_certification'),
], $stepactive);

if ($notice) {
    $alerttype = 'info';
    if ($noticetype === \core\output\notification::NOTIFY_SUCCESS) {
        $alerttype = 'ok';
    } else if ($noticetype === \core\output\notification::NOTIFY_WARNING) {
        $alerttype = 'warn';
    } else if ($noticetype === \core\output\notification::NOTIFY_ERROR) {
        $alerttype = 'error';
    }
    echo dashboard_helper::render_alert($notice, $alerttype);
}

echo html_writer::start_div('aicc-panel');
echo html_writer::tag('p', get_string('nationalid_backfill_intro', 'local_tm_certification'),
    ['class' => 'aicc-panel__intro']);
echo dashboard_helper::render_alert(get_string('nationalid_backfill_format_note', 'local_tm_certification'), 'info');

echo html_writer::tag('h3', get_string('nationalid_backfill_upload_heading', 'local_tm_certification'),
    ['class' => 'aicc-panel__title']);
echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => $PAGE->url->out(false),
    'enctype' => 'multipart/form-data',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'upload']);
echo html_writer::start_div('aicc-page-actions');
echo html_writer::empty_tag('input', ['type' => 'file', 'name' => 'userfile', 'accept' => '.csv,.xlsx,text/csv']);
echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'class' => 'aicc-btn aicc-btn--primary',
    'value' => get_string('nationalid_backfill_preview', 'local_tm_certification'),
]);
echo html_writer::end_div();
echo html_writer::end_tag('form');
echo html_writer::end_div(); // Upload panel.

if ($preview) {
    echo html_writer::start_div('aicc-panel');
    echo html_writer::tag('h3', !empty($preview['confirmed'])
        ? get_string('nationalid_backfill_result_heading', 'local_tm_certification')
        : get_string('nationalid_backfill_preview_heading', 'local_tm_certification'),
        ['class' => 'aicc-panel__title']);
    $table = new html_table();
    $table->head = [
        get_string('nationalid_backfill_col_line', 'local_tm_certification'),
        get_string('fullname'),
        get_string('email'),
        get_string('nationalid_field_name', 'local_tm_certification'),
        get_string('nationalid_backfill_col_match', 'local_tm_certification'),
        get_string('nationalid_backfill_col_status', 'local_tm_certification'),
        get_string('nationalid_backfill_col_message', 'local_tm_certification'),
    ];
    foreach ($preview['items'] as $item) {
        $srcname = $item['name'] !== '' ? $item['name'] : ($item['lastname'] . $item['firstname']);
        $matchinfo = '';
        if (!empty($item['userid'])) {
            $matchinfo = s($item['matchedname']) . ' / ' . s($item['matchedemail']);
            if (!empty($item['name_mismatch'])) {
                $matchinfo .= ' [' . get_string('nationalid_backfill_name_mismatch', 'local_tm_certification') . ']';
            }
        }
        $table->data[] = [
            (int)$item['line'],
            s($srcname),
            s($item['email']),
            s(national_id_helper::mask($item['nationalid'])),
            $matchinfo,
            s(get_string('nationalid_backfill_status_' . $item['status'], 'local_tm_certification')),
            s($item['message']),
        ];
    }
    echo dashboard_helper::render_data_table($table);

    if (empty($preview['confirmed'])) {
        // Dangerous write step: confirm-panel styling around the unchanged POST form (sesskey + token + JS confirm).
        $confirmform = html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false)]);
        $confirmform .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        $confirmform .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'confirm']);
        $confirmform .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'token', 'value' => $preview['token']]);
        $confirmform .= html_writer::start_div('aicc-page-actions');
        $confirmform .= html_writer::empty_tag('input', [
            'type' => 'submit',
            'class' => 'aicc-btn aicc-btn--warn',
            'value' => get_string('nationalid_backfill_confirm', 'local_tm_certification'),
            'onclick' => 'return confirm(' . json_encode(
                get_string('nationalid_backfill_confirm_prompt', 'local_tm_certification')
            ) . ');',
        ]);
        $confirmform .= html_writer::end_div();
        $confirmform .= html_writer::end_tag('form');
        echo html_writer::div(
            html_writer::tag('h4', s(get_string('nationalid_backfill_confirm', 'local_tm_certification')),
                ['class' => 'aicc-confirm-panel__title'])
            . html_writer::div(
                html_writer::tag('p', s(get_string('nationalid_backfill_confirm_prompt', 'local_tm_certification'))),
                'aicc-confirm-panel__body'
            )
            . $confirmform,
            'aicc-confirm-panel'
        );
    }

    echo html_writer::div(html_writer::link(
        new moodle_url($PAGE->url, ['action' => 'export_exceptions', 'token' => $preview['token'], 'sesskey' => sesskey()]),
        get_string('nationalid_backfill_export_exceptions', 'local_tm_certification'),
        ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
    ), 'aicc-page-actions');
    echo html_writer::end_div(); // Preview / result panel.
}

echo html_writer::start_div('aicc-panel');
echo html_writer::tag('h3', get_string('nationalid_gap_heading', 'local_tm_certification'),
    ['class' => 'aicc-panel__title']);
$gapitems = [
    ['nationalid_gap_total', $stats['total']],
    ['nationalid_gap_filled', $stats['filled']],
    ['nationalid_gap_missing', $stats['missing']],
    ['nationalid_gap_rate', $stats['rate']],
];
$gaphtml = '';
foreach ($gapitems as [$gapkey, $gapval]) {
    $gaphtml .= html_writer::div(
        html_writer::div(s(get_string($gapkey, 'local_tm_certification', $gapval)), 'l'),
        'aicc-summary-box__item'
    );
}
echo html_writer::div($gaphtml, 'aicc-summary-box');
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'save_gap_roles']);
foreach ($allroles as $id => $rolename) {
    $id = (int)$id;
    echo html_writer::div(
        html_writer::checkbox('gap_roles[]', $id, in_array($id, $selected, true), ' ' . $rolename)
    );
}
echo html_writer::start_div('aicc-page-actions');
echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'class' => 'aicc-btn aicc-btn--primary',
    'value' => get_string('savechanges'),
]);
echo html_writer::link(
    new moodle_url($PAGE->url, ['action' => 'export_missing', 'sesskey' => sesskey()]),
    get_string('nationalid_gap_export', 'local_tm_certification'),
    ['class' => 'aicc-btn aicc-btn--ghost']
);
echo html_writer::end_div();
echo html_writer::end_tag('form');
echo html_writer::end_div(); // Gap panel.

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
