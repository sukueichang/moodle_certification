<?php
/**
 * Site A Certification Data Migration Export page (Site Admin ONLY).
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/migration/archive_store.php');
require_once(__DIR__ . '/../classes/migration/exporter.php');

use local_tm_certification\migration\archive_store;
use local_tm_certification\migration\exporter;

require_login();
if (!is_siteadmin()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$context = context_system::instance();
$pageurl = new moodle_url('/local/tm_certification/admin/migration_export.php');
$PAGE->set_context($context);
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('nav_migration_export', 'local_tm_certification'));
$PAGE->set_heading(get_string('nav_migration_export', 'local_tm_certification'));

$action = optional_param('action', '', PARAM_ALPHA);

// Handle authorized encrypted-archive download (Site Admin + sesskey).
if ($action === 'download') {
    require_sesskey();
    $expid = required_param('id', PARAM_INT);
    $record = $DB->get_record('local_tm_cert_mig_exp', ['id' => $expid], '*', MUST_EXIST);
    if ($record->status !== 'completed' || empty($record->archivepath)) {
        throw new moodle_exception('mig_exp_err_archive_missing', 'local_tm_certification');
    }
    $downloadname = $record->packageid . '.zip';
    archive_store::stream_decrypted_download((string)$record->archivepath, $downloadname);
    exit;
}

// Handle POST export execution (Site Admin + sesskey + decommissioning gate).
$datefrom = optional_param('date_from', '', PARAM_RAW_TRIMMED);
$dateto = optional_param('date_to', '', PARAM_RAW_TRIMMED);
$formerror = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'export') {
    require_sesskey();
    if (!exporter::MIGRATION_EXECUTION_ENABLED) {
        redirect(
            $pageurl,
            get_string('mig_exp_err_disabled', 'local_tm_certification'),
            null,
            \core\output\notification::NOTIFY_WARNING
        );
    }
    try {
        $result = exporter::export_range($datefrom, $dateto, (int)$USER->id);
        redirect(
            new moodle_url('/local/tm_certification/admin/migration_export.php', ['exported' => (int)$result['id']]),
            get_string('mig_exp_success', 'local_tm_certification', $result['package_id']),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    } catch (\Throwable $e) {
        $formerror = $e->getMessage();
    }
}

// Default date range for the form (current month start to today in site timezone).
$tz = \core_date::get_server_timezone_object();
$nowdt = new \DateTimeImmutable('now', $tz);
if ($datefrom === '') {
    $datefrom = $nowdt->format('Y-m-01');
}
if ($dateto === '') {
    $dateto = $nowdt->format('Y-m-d');
}

$exportedid = optional_param('exported', 0, PARAM_INT);
$exportedrec = null;
if ($exportedid > 0) {
    $exportedrec = $DB->get_record('local_tm_cert_mig_exp', ['id' => $exportedid]);
}

$diskstats = archive_store::get_disk_stats();
$history = $DB->get_records('local_tm_cert_mig_exp', null, 'timecreated DESC, id DESC', '*', 0, 200);

// Preload actor display names for history table.
$actorids = [];
foreach ($history as $h) {
    if ((int)$h->actorid > 0) {
        $actorids[(int)$h->actorid] = true;
    }
}
if ($exportedrec && (int)$exportedrec->actorid > 0) {
    $actorids[(int)$exportedrec->actorid] = true;
}
$actors = [];
if (!empty($actorids)) {
    list($insql, $inparams) = $DB->get_in_or_equal(array_keys($actorids), SQL_PARAMS_NAMED, 'act');
    $urows = $DB->get_records_select('user', "id {$insql}", $inparams, '', 'id, username, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename');
    foreach ($urows as $u) {
        $actors[(int)$u->id] = fullname($u) . ' (' . $u->username . ')';
    }
}

echo $OUTPUT->header();

echo html_writer::tag('h2', get_string('nav_migration_export', 'local_tm_certification'), ['class' => 'mb-2']);
echo html_writer::tag('p', get_string('mig_exp_intro', 'local_tm_certification'), ['class' => 'text-muted mb-3']);

if ($formerror !== '') {
    echo $OUTPUT->notification($formerror, \core\output\notification::NOTIFY_ERROR);
}

// Disk usage summary.
$diskclass = !empty($diskstats['low_space_warning']) ? 'alert alert-warning' : 'alert alert-secondary';
$diskinfo = new stdClass();
$diskinfo->count = (int)$diskstats['file_count'];
$diskinfo->used = display_size((int)$diskstats['archive_bytes']);
$diskinfo->free = display_size((int)$diskstats['free_bytes']);
$diskmsg = html_writer::tag('strong', get_string('mig_exp_disk_heading', 'local_tm_certification') . ': ')
    . get_string('mig_exp_disk_summary', 'local_tm_certification', $diskinfo);
if (!empty($diskstats['low_space_warning'])) {
    $diskmsg .= ' ' . html_writer::tag('span', get_string('mig_exp_disk_low_warning', 'local_tm_certification'), ['class' => 'badge badge-danger ml-2']);
}
echo html_writer::div($diskmsg, $diskclass);

// Export form (decommissioning gate #15 + Req #14: ONLY Start Date and End Date).
echo html_writer::start_div('card mb-4');
echo html_writer::div(get_string('mig_exp_form_title', 'local_tm_certification'), 'card-header font-weight-bold');
echo html_writer::start_div('card-body');

if (exporter::MIGRATION_EXECUTION_ENABLED) {
    echo html_writer::start_tag('form', [
        'method' => 'post',
        'action' => $pageurl->out(false),
        'class' => 'form-inline flex-wrap',
    ]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'export']);

    echo html_writer::start_div('form-group mr-3 mb-2');
    echo html_writer::tag('label', get_string('mig_exp_date_from', 'local_tm_certification'), [
        'for' => 'id_date_from',
        'class' => 'mr-2 font-weight-bold',
    ]);
    echo html_writer::empty_tag('input', [
        'type' => 'date',
        'id' => 'id_date_from',
        'name' => 'date_from',
        'value' => s($datefrom),
        'required' => 'required',
        'class' => 'form-control',
    ]);
    echo html_writer::end_div();

    echo html_writer::start_div('form-group mr-3 mb-2');
    echo html_writer::tag('label', get_string('mig_exp_date_to', 'local_tm_certification'), [
        'for' => 'id_date_to',
        'class' => 'mr-2 font-weight-bold',
    ]);
    echo html_writer::empty_tag('input', [
        'type' => 'date',
        'id' => 'id_date_to',
        'name' => 'date_to',
        'value' => s($dateto),
        'required' => 'required',
        'class' => 'form-control',
    ]);
    echo html_writer::end_div();

    echo html_writer::tag('button', get_string('mig_exp_submit', 'local_tm_certification'), [
        'type' => 'submit',
        'class' => 'btn btn-primary mb-2',
    ]);
    echo html_writer::end_tag('form');
} else {
    echo html_writer::div(get_string('mig_exp_disabled_notice', 'local_tm_certification'), 'alert alert-info mb-0');
}

echo html_writer::end_div();
echo html_writer::end_div();

// Export result summary card (if redirected after export).
if ($exportedrec && $exportedrec->status === 'completed') {
    $counts = json_decode((string)$exportedrec->countsjson, true);
    if (!is_array($counts)) {
        $counts = [];
    }
    $dlurl = new moodle_url('/local/tm_certification/admin/migration_export.php', [
        'action' => 'download',
        'id' => (int)$exportedrec->id,
        'sesskey' => sesskey(),
    ]);

    echo html_writer::start_div('card border-success mb-4');
    echo html_writer::div(
        html_writer::tag('span', get_string('mig_exp_result_title', 'local_tm_certification'), ['class' => 'font-weight-bold'])
        . html_writer::link($dlurl, get_string('mig_exp_download_zip', 'local_tm_certification'), ['class' => 'btn btn-sm btn-success']),
        'card-header d-flex justify-content-between align-items-center'
    );
    echo html_writer::start_div('card-body');

    $rangestr = userdate((int)$exportedrec->datefrom, '%Y-%m-%d') . ' ~ ' . userdate((int)$exportedrec->dateto, '%Y-%m-%d');
    echo html_writer::tag('p',
        html_writer::tag('strong', get_string('mig_exp_col_packageid', 'local_tm_certification') . ': ') . s($exportedrec->packageid)
        . ' &nbsp;|&nbsp; '
        . html_writer::tag('strong', get_string('mig_exp_col_range', 'local_tm_certification') . ': ') . s($rangestr)
        . ' &nbsp;|&nbsp; '
        . html_writer::tag('strong', get_string('mig_exp_col_size', 'local_tm_certification') . ': ') . display_size((int)$exportedrec->zipsize)
        . '<br>'
        . html_writer::tag('strong', 'SHA-256: ') . html_writer::tag('code', s((string)$exportedrec->zipsha256)),
        ['class' => 'mb-3']
    );

    if (!empty($counts)) {
        $ctable = new html_table();
        $ctable->attributes['class'] = 'generaltable table-sm';
        $ctable->head = [
            get_string('mig_exp_count_entity', 'local_tm_certification'),
            get_string('mig_exp_count_value', 'local_tm_certification'),
        ];
        $ctable->data = [];
        foreach ($counts as $k => $v) {
            $ctable->data[] = [s((string)$k), (int)$v];
        }
        echo html_writer::table($ctable);
    }

    echo html_writer::end_div();
    echo html_writer::end_div();
}

// Permanent export history table.
echo html_writer::tag('h3', get_string('mig_exp_history_title', 'local_tm_certification'), ['class' => 'mt-4 mb-2']);

if (empty($history)) {
    echo html_writer::div(get_string('mig_exp_history_empty', 'local_tm_certification'), 'alert alert-info');
} else {
    $htable = new html_table();
    $htable->attributes['class'] = 'generaltable';
    $htable->head = [
        get_string('mig_exp_col_time', 'local_tm_certification'),
        get_string('mig_exp_col_actor', 'local_tm_certification'),
        get_string('mig_exp_col_range', 'local_tm_certification'),
        get_string('mig_exp_col_packageid', 'local_tm_certification'),
        get_string('mig_exp_col_size', 'local_tm_certification'),
        get_string('mig_exp_col_counts', 'local_tm_certification'),
        get_string('mig_exp_col_status', 'local_tm_certification'),
        get_string('actions'),
    ];
    $htable->data = [];

    foreach ($history as $h) {
        $actorlabel = isset($actors[(int)$h->actorid]) ? $actors[(int)$h->actorid] : ('#' . (int)$h->actorid);
        $rangestr = userdate((int)$h->datefrom, '%Y-%m-%d') . ' ~ ' . userdate((int)$h->dateto, '%Y-%m-%d');
        $shaprefix = !empty($h->zipsha256) ? substr((string)$h->zipsha256, 0, 12) . '...' : '-';
        $sizecell = ((int)$h->zipsize > 0 ? display_size((int)$h->zipsize) : '-')
            . '<br>' . html_writer::tag('small', html_writer::tag('code', s($shaprefix)), ['class' => 'text-muted']);

        $countssummary = '-';
        if (!empty($h->countsjson)) {
            $c = json_decode((string)$h->countsjson, true);
            if (is_array($c)) {
                $parts = [];
                foreach (['users', 'sessions', 'enrols', 'quiz_attempts', 'grade_grades', 'customcert_issues', 'attachments'] as $key) {
                    if (isset($c[$key])) {
                        $parts[] = $key . ':' . (int)$c[$key];
                    }
                }
                $countssummary = implode(', ', $parts);
            }
        }

        if ($h->status === 'completed') {
            $statusbadge = html_writer::tag('span', get_string('mig_exp_status_completed', 'local_tm_certification'), ['class' => 'badge badge-success']);
        } else {
            $statusbadge = html_writer::tag('span', get_string('mig_exp_status_failed', 'local_tm_certification'), ['class' => 'badge badge-danger']);
            if (!empty($h->errorlog)) {
                $statusbadge .= '<br>' . html_writer::tag('small', s((string)$h->errorlog), ['class' => 'text-danger']);
            }
        }

        $actioncell = '-';
        if ($h->status === 'completed' && !empty($h->archivepath) && archive_store::archive_exists((string)$h->archivepath)) {
            $dlurl = new moodle_url('/local/tm_certification/admin/migration_export.php', [
                'action' => 'download',
                'id' => (int)$h->id,
                'sesskey' => sesskey(),
            ]);
            $actioncell = html_writer::link($dlurl, get_string('mig_exp_download_zip', 'local_tm_certification'), [
                'class' => 'btn btn-sm btn-secondary',
            ]);
        }

        $htable->data[] = [
            userdate((int)$h->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            s($actorlabel),
            s($rangestr),
            html_writer::tag('code', s((string)$h->packageid)),
            $sizecell,
            html_writer::tag('small', s($countssummary)),
            $statusbadge,
            $actioncell,
        ];
    }

    echo html_writer::table($htable);
}

echo $OUTPUT->footer();
