<?php
/**
 * Site B Certification Data Migration Import page (Site Admin ONLY).
 *
 * Provides dry-run preview, confirmed batch import, encrypted archive download,
 * permanent import history, and two-step safe batch restoration.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/migration/archive_store.php');
require_once(__DIR__ . '/../classes/migration/package_validator.php');
require_once(__DIR__ . '/../classes/migration/context_matcher.php');
require_once(__DIR__ . '/../classes/migration/preview_engine.php');
require_once(__DIR__ . '/../classes/migration/importer.php');
require_once(__DIR__ . '/../classes/migration/restorer.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\migration\archive_store;
use local_tm_certification\migration\importer;
use local_tm_certification\migration\package_validator;
use local_tm_certification\migration\preview_engine;
use local_tm_certification\migration\restorer;

require_login();
if (!is_siteadmin()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$context = context_system::instance();
$pageurl = new moodle_url('/local/tm_certification/admin/migration_import.php');
$PAGE->set_context($context);
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('nav_migration_import', 'local_tm_certification'));
$PAGE->set_heading(get_string('nav_migration_import', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();

/**
 * Safely delete any staged ZIP file belonging to the current session preview
 * and clear $SESSION->tm_cert_mig_preview.
 *
 * @param string $stagedir
 * @return void
 */
$cleanup_stage = function (string $stagedir): void {
    global $SESSION;
    if (isset($SESSION->tm_cert_mig_preview) && is_array($SESSION->tm_cert_mig_preview)) {
        $oldpath = isset($SESSION->tm_cert_mig_preview['stagepath'])
            ? (string)$SESSION->tm_cert_mig_preview['stagepath']
            : '';
        if ($oldpath !== '' && is_file($oldpath)) {
            $realdir = realpath($stagedir);
            $realfile = realpath($oldpath);
            if ($realdir !== false && $realfile !== false && strpos($realfile, $realdir . DIRECTORY_SEPARATOR) === 0) {
                @unlink($realfile);
            }
        }
    }
    unset($SESSION->tm_cert_mig_preview);
};

$stagedir = rtrim($CFG->tempdir, '/\\') . DIRECTORY_SEPARATOR . 'tm_cert_mig_stage';
$action = optional_param('action', '', PARAM_ALPHANUMEXT);
$formerror = '';
$restorecheckid = 0;

// -------------------------------------------------------------------------
// Action (a): Download encrypted archived ZIP (GET + sesskey).
// -------------------------------------------------------------------------
if ($action === 'download') {
    require_sesskey();
    $impid = required_param('id', PARAM_INT);
    $record = $DB->get_record('local_tm_cert_mig_imp', ['id' => $impid], '*', MUST_EXIST);
    if (empty($record->archivepath) || !archive_store::archive_exists('imports', (string)$record->archivepath)) {
        throw new moodle_exception('mig_imp_err_archive_missing', 'local_tm_certification');
    }
    $downloadname = (string)$record->packageid . '.zip';
    archive_store::stream_decrypted_download('imports', (string)$record->archivepath, $downloadname, 'application/zip');
    exit;
}

// -------------------------------------------------------------------------
// Action (b): Upload & dry-run preview (POST + sesskey + execution gate).
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'preview') {
    require_sesskey();
    if (!importer::MIGRATION_EXECUTION_ENABLED) {
        redirect(
            $pageurl,
            get_string('mig_imp_err_disabled', 'local_tm_certification'),
            null,
            \core\output\notification::NOTIFY_WARNING
        );
    }

    if (!isset($_FILES['migration_zip']) || !is_array($_FILES['migration_zip'])) {
        $formerror = get_string('mig_imp_err_upload_missing', 'local_tm_certification');
    } else {
        $file = $_FILES['migration_zip'];
        $errcode = isset($file['error']) ? (int)$file['error'] : UPLOAD_ERR_NO_FILE;
        $tmpname = isset($file['tmp_name']) ? (string)$file['tmp_name'] : '';
        $origname = isset($file['name']) ? (string)$file['name'] : '';
        $filesize = isset($file['size']) ? (int)$file['size'] : 0;
        $ext = strtolower((string)pathinfo($origname, PATHINFO_EXTENSION));

        if ($errcode !== UPLOAD_ERR_OK || $tmpname === '' || !is_uploaded_file($tmpname) || $filesize <= 0) {
            $formerror = get_string('mig_imp_err_upload_failed', 'local_tm_certification');
        } else if ($ext !== 'zip') {
            $formerror = get_string('mig_imp_err_upload_ext', 'local_tm_certification');
        } else {
            if (!is_dir($stagedir)) {
                if (!@mkdir($stagedir, 0700, true) && !is_dir($stagedir)) {
                    $formerror = get_string('mig_imp_err_stage_dir', 'local_tm_certification');
                }
            }
            @chmod($stagedir, 0700);

            if ($formerror === '') {
                $cleanup_stage($stagedir);
                $stagepath = $stagedir . DIRECTORY_SEPARATOR . 'stage_' . (int)$USER->id . '_' . bin2hex(random_bytes(12)) . '.zip';
                if (!@move_uploaded_file($tmpname, $stagepath)) {
                    $formerror = get_string('mig_imp_err_stage_move', 'local_tm_certification');
                } else {
                    @chmod($stagepath, 0600);
                    $validated = package_validator::validate_and_load($stagepath, true);
                    if (empty($validated['ok'])) {
                        @unlink($stagepath);
                        $formerror = get_string(
                            'mig_imp_err_invalid_zip',
                            'local_tm_certification',
                            implode('; ', $validated['errors'])
                        );
                    } else {
                        try {
                            $preview = preview_engine::build_preview($validated['manifest'], $validated['data']);
                            $SESSION->tm_cert_mig_preview = [
                                'token' => bin2hex(random_bytes(16)),
                                'userid' => (int)$USER->id,
                                'stagepath' => $stagepath,
                                'manifest' => $validated['manifest'],
                                'zipsha256' => (string)$validated['zipsha256'],
                                'zipsize' => (int)$validated['zipsize'],
                                'state_fingerprint' => (string)$preview['state_fingerprint'],
                                'authorized_skip' => [],
                                'preview' => [
                                    'summary' => $preview['summary'],
                                    'totals' => $preview['totals'],
                                    'structural_errors' => $preview['structural_errors'],
                                    'warnings' => $preview['warnings'],
                                    'conflicts' => $preview['conflicts'],
                                    'stale_items' => $preview['stale_items'],
                                    'unmapped_grade_items' => isset($preview['unmapped_grade_items']) ? $preview['unmapped_grade_items'] : [],
                                    'authorized_skipped_items' => isset($preview['authorized_skipped_items']) ? $preview['authorized_skipped_items'] : [],
                                    'candidate_conflicts' => isset($preview['candidate_conflicts']) ? $preview['candidate_conflicts'] : [],
                                    'unresolved_conflicts' => (int)($preview['unresolved_conflicts'] ?? 0),
                                    'block_reasons' => isset($preview['block_reasons']) ? $preview['block_reasons'] : [],
                                    'can_import' => !empty($preview['can_import']),
                                ],
                                'created' => time(),
                            ];
                            redirect(
                                $pageurl,
                                get_string('mig_imp_preview_ready', 'local_tm_certification'),
                                null,
                                \core\output\notification::NOTIFY_INFO
                            );
                        } catch (\Throwable $e) {
                            @unlink($stagepath);
                            $formerror = $e->getMessage();
                        }
                    }
                }
            }
        }
    }
}

// -------------------------------------------------------------------------
// Action (c): Cancel active preview (POST + sesskey).
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'cancel_preview') {
    require_sesskey();
    $cleanup_stage($stagedir);
    redirect(
        $pageurl,
        get_string('mig_imp_preview_cancelled', 'local_tm_certification'),
        null,
        \core\output\notification::NOTIFY_INFO
    );
}

// -------------------------------------------------------------------------
// Action (c2): Apply Authorized Skip for Unmapped Grade Items & Re-evaluate (POST + sesskey).
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'apply_auth_skip') {
    require_sesskey();
    if (!importer::MIGRATION_EXECUTION_ENABLED) {
        redirect(
            $pageurl,
            get_string('mig_imp_err_disabled', 'local_tm_certification'),
            null,
            \core\output\notification::NOTIFY_WARNING
        );
    }

    $posttoken = optional_param('preview_token', '', PARAM_ALPHANUMEXT);
    $stage = (isset($SESSION->tm_cert_mig_preview) && is_array($SESSION->tm_cert_mig_preview))
        ? $SESSION->tm_cert_mig_preview
        : null;

    if ($stage === null || (int)($stage['userid'] ?? 0) !== (int)$USER->id) {
        $formerror = get_string('mig_imp_err_preview_expired', 'local_tm_certification');
    } else if ($posttoken === '' || !hash_equals((string)($stage['token'] ?? ''), $posttoken)) {
        $formerror = get_string('mig_imp_err_preview_token', 'local_tm_certification');
    } else if (empty($stage['stagepath']) || !is_file((string)$stage['stagepath'])) {
        $cleanup_stage($stagedir);
        $formerror = get_string('mig_imp_err_preview_expired', 'local_tm_certification');
    } else {
        $rawids = optional_param_array('skip_grade_item_ids', [], PARAM_INT);
        $cleanids = [];
        foreach ($rawids as $rid) {
            $rid = (int)$rid;
            if ($rid > 0) {
                $cleanids[$rid] = $rid;
            }
        }
        $cleanids = array_values($cleanids);
        $reason = trim((string)optional_param('auth_skip_reason', '', PARAM_TEXT));

        $manifest = isset($stage['manifest']) && is_array($stage['manifest']) ? $stage['manifest'] : [];
        $authorizedskip = [
            'package_id' => (string)($manifest['package_id'] ?? ''),
            'source_wwwroot' => isset($manifest['source_site']['wwwroot']) ? (string)$manifest['source_site']['wwwroot'] : '',
            'grade_item_ids' => $cleanids,
            'reason' => $reason,
        ];

        $validated = package_validator::validate_and_load((string)$stage['stagepath'], false);
        if (empty($validated['ok'])) {
            $cleanup_stage($stagedir);
            $formerror = get_string(
                'mig_imp_err_invalid_zip',
                'local_tm_certification',
                implode('; ', $validated['errors'])
            );
        } else {
            try {
                $preview = preview_engine::build_preview($validated['manifest'], $validated['data'], null, $authorizedskip);
                $SESSION->tm_cert_mig_preview['state_fingerprint'] = (string)$preview['state_fingerprint'];
                $SESSION->tm_cert_mig_preview['authorized_skip'] = $authorizedskip;
                $SESSION->tm_cert_mig_preview['preview'] = [
                    'summary' => $preview['summary'],
                    'totals' => $preview['totals'],
                    'structural_errors' => $preview['structural_errors'],
                    'warnings' => $preview['warnings'],
                    'conflicts' => $preview['conflicts'],
                    'stale_items' => $preview['stale_items'],
                    'unmapped_grade_items' => isset($preview['unmapped_grade_items']) ? $preview['unmapped_grade_items'] : [],
                    'authorized_skipped_items' => isset($preview['authorized_skipped_items']) ? $preview['authorized_skipped_items'] : [],
                    'candidate_conflicts' => isset($preview['candidate_conflicts']) ? $preview['candidate_conflicts'] : [],
                    'unresolved_conflicts' => (int)($preview['unresolved_conflicts'] ?? 0),
                    'block_reasons' => isset($preview['block_reasons']) ? $preview['block_reasons'] : [],
                    'can_import' => !empty($preview['can_import']),
                ];
                redirect(
                    $pageurl,
                    'Authorized skip rules updated and Dry-run Preview re-evaluated (' . count($cleanids) . ' grade item(s) authorized).',
                    null,
                    \core\output\notification::NOTIFY_INFO
                );
            } catch (\Throwable $e) {
                $formerror = $e->getMessage();
            }
        }
    }
}

// -------------------------------------------------------------------------
// Action (d): Execute confirmed import (POST + sesskey + execution gate).
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'execute') {
    require_sesskey();
    if (!importer::MIGRATION_EXECUTION_ENABLED) {
        redirect(
            $pageurl,
            get_string('mig_imp_err_disabled', 'local_tm_certification'),
            null,
            \core\output\notification::NOTIFY_WARNING
        );
    }

    $posttoken = optional_param('preview_token', '', PARAM_ALPHANUMEXT);
    $confirmimport = optional_param('confirm_import', 0, PARAM_INT);
    $stage = (isset($SESSION->tm_cert_mig_preview) && is_array($SESSION->tm_cert_mig_preview))
        ? $SESSION->tm_cert_mig_preview
        : null;

    if ($stage === null || (int)($stage['userid'] ?? 0) !== (int)$USER->id) {
        $formerror = get_string('mig_imp_err_preview_expired', 'local_tm_certification');
    } else if ($posttoken === '' || !hash_equals((string)($stage['token'] ?? ''), $posttoken)) {
        $formerror = get_string('mig_imp_err_preview_token', 'local_tm_certification');
    } else if ($confirmimport !== 1) {
        $formerror = get_string('mig_imp_err_confirm_required', 'local_tm_certification');
    } else if (empty($stage['preview']['can_import']) || (int)($stage['preview']['unresolved_conflicts'] ?? 0) > 0) {
        $formerror = get_string('mig_imp_err_cannot_import', 'local_tm_certification');
    } else if (empty($stage['stagepath']) || !is_file((string)$stage['stagepath'])) {
        $cleanup_stage($stagedir);
        $formerror = get_string('mig_imp_err_preview_expired', 'local_tm_certification');
    } else {
        try {
            $authorizedskip = (isset($stage['authorized_skip']) && is_array($stage['authorized_skip']))
                ? $stage['authorized_skip']
                : [];
            $result = importer::execute_import(
                (string)$stage['stagepath'],
                (int)$USER->id,
                (string)($stage['state_fingerprint'] ?? ''),
                $authorizedskip
            );
            $cleanup_stage($stagedir);

            $status = (string)($result['status'] ?? 'failed');
            $impid = (int)($result['importid'] ?? 0);
            $pkgid = (string)($result['package_id'] ?? '');

            if ($status === 'completed') {
                $notiftype = \core\output\notification::NOTIFY_SUCCESS;
                $notifmsg = get_string('mig_imp_exec_completed', 'local_tm_certification', $pkgid);
            } else if ($status === 'partial') {
                $notiftype = \core\output\notification::NOTIFY_WARNING;
                $notifmsg = get_string('mig_imp_exec_partial', 'local_tm_certification', $pkgid);
            } else {
                $notiftype = \core\output\notification::NOTIFY_ERROR;
                $notifmsg = get_string('mig_imp_exec_failed', 'local_tm_certification', $pkgid);
            }

            redirect(
                new moodle_url('/local/tm_certification/admin/migration_import.php', ['imported' => $impid]),
                $notifmsg,
                null,
                $notiftype
            );
        } catch (\Throwable $e) {
            $cleanup_stage($stagedir);
            $formerror = $e->getMessage();
        }
    }
}

// -------------------------------------------------------------------------
// Action (e): Safe Restore Check (step 1 - GET/POST with id).
// -------------------------------------------------------------------------
if ($action === 'restore_check') {
    $restorecheckid = required_param('id', PARAM_INT);
}

// -------------------------------------------------------------------------
// Action (f): Safe Restore Execute (step 2 - POST + sesskey + confirm_restore=1).
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'restore') {
    require_sesskey();
    $restoreid = required_param('id', PARAM_INT);
    $confirmrestore = optional_param('confirm_restore', 0, PARAM_INT);
    if ($confirmrestore !== 1) {
        $formerror = get_string('mig_imp_err_confirm_restore_required', 'local_tm_certification');
        $restorecheckid = $restoreid;
    } else {
        try {
            $rres = restorer::restore_batch($restoreid, (int)$USER->id);
            $rinfo = new stdClass();
            $rinfo->id = $restoreid;
            $rinfo->deleted = (int)($rres['deleted'] ?? 0);
            $rinfo->reverted = (int)($rres['reverted'] ?? 0);
            $rinfo->files = (int)($rres['files_deleted'] ?? 0);
            redirect(
                $pageurl,
                get_string('mig_imp_restore_success', 'local_tm_certification', $rinfo),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
        } catch (\Throwable $e) {
            $formerror = $e->getMessage();
            $restorecheckid = $restoreid;
        }
    }
}

// -------------------------------------------------------------------------
// Load view state: active preview, restore check, recent import, history.
// -------------------------------------------------------------------------
$activepreview = null;
if (isset($SESSION->tm_cert_mig_preview) && is_array($SESSION->tm_cert_mig_preview)) {
    if ((int)($SESSION->tm_cert_mig_preview['userid'] ?? 0) === (int)$USER->id) {
        $sp = (string)($SESSION->tm_cert_mig_preview['stagepath'] ?? '');
        if ($sp !== '' && is_file($sp)) {
            $activepreview = $SESSION->tm_cert_mig_preview;
        } else {
            unset($SESSION->tm_cert_mig_preview);
        }
    }
}

$restorebatch = null;
$restoresafety = null;
if ($restorecheckid > 0) {
    $restorebatch = $DB->get_record('local_tm_cert_mig_imp', ['id' => $restorecheckid]);
    $restoresafety = restorer::check_restore_safety($restorecheckid);
}

$importedid = optional_param('imported', 0, PARAM_INT);
$importedrec = null;
if ($importedid > 0) {
    $importedrec = $DB->get_record('local_tm_cert_mig_imp', ['id' => $importedid]);
}

$diskstats = archive_store::get_disk_stats();
$history = $DB->get_records('local_tm_cert_mig_imp', null, 'timecreated DESC, id DESC', '*', 0, 200);

// Preload actor display names for history / result / restore cards.
$actorids = [];
foreach ($history as $h) {
    if ((int)$h->actorid > 0) {
        $actorids[(int)$h->actorid] = true;
    }
    if ((int)$h->restoredby > 0) {
        $actorids[(int)$h->restoredby] = true;
    }
}
if ($importedrec && (int)$importedrec->actorid > 0) {
    $actorids[(int)$importedrec->actorid] = true;
}
if ($restorebatch && (int)$restorebatch->actorid > 0) {
    $actorids[(int)$restorebatch->actorid] = true;
}
$actors = [];
if (!empty($actorids)) {
    list($insql, $inparams) = $DB->get_in_or_equal(array_keys($actorids), SQL_PARAMS_NAMED, 'act');
    $urows = $DB->get_records_select(
        'user',
        "id {$insql}",
        $inparams,
        '',
        'id, username, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename'
    );
    foreach ($urows as $u) {
        $actors[(int)$u->id] = fullname($u) . ' (' . $u->username . ')';
    }
}

// -------------------------------------------------------------------------
// Render page inside AICC shell.
// -------------------------------------------------------------------------
echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('nav_migration_import', 'local_tm_certification'),
    get_string('mig_imp_intro', 'local_tm_certification'),
    'migration_import'
);

if ($formerror !== '') {
    echo dashboard_helper::render_alert($formerror, 'error');
}

// 1. Disk usage summary banner.
$diskinfo = new stdClass();
$diskinfo->imp_count = (int)$diskstats['imports_count'];
$diskinfo->imp_used = display_size((int)$diskstats['imports_bytes']);
$diskinfo->bak_count = (int)$diskstats['backups_count'];
$diskinfo->bak_used = display_size((int)$diskstats['backups_bytes']);
$diskinfo->free = ((float)$diskstats['free_bytes'] >= 0)
    ? display_size((int)$diskstats['free_bytes'])
    : get_string('mig_imp_disk_unknown', 'local_tm_certification');

$diskalertclass = !empty($diskstats['low_space_warning'])
    ? 'aicc-alert aicc-alert--warn'
    : 'aicc-alert aicc-alert--info';
$diskmsg = html_writer::tag('strong', get_string('mig_imp_disk_heading', 'local_tm_certification') . ': ')
    . s(get_string('mig_imp_disk_summary', 'local_tm_certification', $diskinfo));
if (!empty($diskstats['low_space_warning'])) {
    $diskmsg .= ' ' . html_writer::tag(
        'span',
        get_string('mig_imp_disk_low_warning', 'local_tm_certification'),
        ['class' => 'badge badge-danger ml-2']
    );
}
echo html_writer::div($diskmsg, $diskalertclass);

// 2. Decommissioning notice (if execution disabled).
if (!importer::MIGRATION_EXECUTION_ENABLED) {
    echo dashboard_helper::render_alert(
        get_string('mig_imp_disabled_notice', 'local_tm_certification'),
        'info'
    );
}

// 3. Dedicated Safe Restore Review card (step 1 of two-step confirmation).
if ($restorecheckid > 0 && is_array($restoresafety)) {
    echo html_writer::start_div('aicc-panel');
    echo html_writer::tag(
        'h3',
        get_string('mig_imp_restore_review_title', 'local_tm_certification', $restorecheckid),
        ['class' => 'aicc-panel__title']
    );

    if ($restorebatch) {
        $bactor = isset($actors[(int)$restorebatch->actorid])
            ? $actors[(int)$restorebatch->actorid]
            : ('#' . (int)$restorebatch->actorid);
        echo html_writer::tag(
            'p',
            html_writer::tag('strong', get_string('mig_imp_col_packageid', 'local_tm_certification') . ': ')
            . html_writer::tag('code', s((string)$restorebatch->packageid))
            . ' &nbsp;|&nbsp; '
            . html_writer::tag('strong', get_string('mig_imp_col_source', 'local_tm_certification') . ': ')
            . s((string)$restorebatch->sourceurl)
            . ' &nbsp;|&nbsp; '
            . html_writer::tag('strong', get_string('mig_imp_col_actor', 'local_tm_certification') . ': ')
            . s($bactor)
            . ' &nbsp;|&nbsp; '
            . html_writer::tag('strong', get_string('mig_imp_col_time', 'local_tm_certification') . ': ')
            . userdate((int)$restorebatch->timecreated, get_string('strftimedatetimeshort', 'langconfig'))
        );
    }

    $rcounts = isset($restoresafety['counts']) && is_array($restoresafety['counts'])
        ? $restoresafety['counts']
        : ['inserts' => 0, 'updates' => 0, 'files' => 0, 'total' => 0];
    $rcinfo = new stdClass();
    $rcinfo->inserts = (int)($rcounts['inserts'] ?? 0);
    $rcinfo->updates = (int)($rcounts['updates'] ?? 0);
    $rcinfo->files = (int)($rcounts['files'] ?? 0);
    $rcinfo->total = (int)($rcounts['total'] ?? 0);
    echo html_writer::tag(
        'p',
        html_writer::tag('strong', get_string('mig_imp_restore_tracked_heading', 'local_tm_certification') . ': ')
        . s(get_string('mig_imp_restore_tracked_summary', 'local_tm_certification', $rcinfo))
    );

    if (empty($restoresafety['safe'])) {
        $blockeritems = '';
        $blockers = isset($restoresafety['blockers']) && is_array($restoresafety['blockers'])
            ? $restoresafety['blockers']
            : [];
        foreach ($blockers as $blk) {
            $blockeritems .= html_writer::tag('li', s((string)$blk));
        }
        $blockhtml = html_writer::tag(
            'strong',
            get_string('mig_imp_restore_blocked_heading', 'local_tm_certification')
        );
        if ($blockeritems !== '') {
            $blockhtml .= html_writer::tag('ul', $blockeritems, ['class' => 'mb-0 mt-2']);
        }
        echo html_writer::div($blockhtml, 'aicc-alert aicc-alert--error');
        echo html_writer::div(
            html_writer::link(
                $pageurl,
                get_string('mig_imp_back_to_list', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--ghost']
            ),
            'aicc-page-actions'
        );
    } else {
        echo dashboard_helper::render_alert(
            get_string('mig_imp_restore_safe_notice', 'local_tm_certification'),
            'ok'
        );
        echo html_writer::start_tag('form', [
            'method' => 'post',
            'action' => $pageurl->out(false),
        ]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'restore']);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $restorecheckid]);

        echo html_writer::div(
            html_writer::checkbox(
                'confirm_restore',
                1,
                false,
                ' ' . get_string('mig_imp_restore_confirm_checkbox', 'local_tm_certification', $restorecheckid)
            ),
            'mb-3'
        );

        echo html_writer::start_div('aicc-page-actions');
        echo html_writer::tag('button', get_string('mig_imp_restore_submit', 'local_tm_certification'), [
            'type' => 'submit',
            'class' => 'btn btn-danger',
        ]);
        echo ' ';
        echo html_writer::link(
            $pageurl,
            get_string('cancel'),
            ['class' => 'aicc-btn aicc-btn--ghost']
        );
        echo html_writer::end_div();
        echo html_writer::end_tag('form');
    }
    echo html_writer::end_div();
}

// 4. Upload & Dry-run Preview card (only when execution is enabled).
if (importer::MIGRATION_EXECUTION_ENABLED) {
    echo html_writer::start_div('aicc-panel');
    echo html_writer::tag('h3', get_string('mig_imp_upload_title', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
    echo html_writer::tag('p', get_string('mig_imp_upload_intro', 'local_tm_certification'), ['class' => 'aicc-panel__intro']);

    echo html_writer::start_tag('form', [
        'method' => 'post',
        'action' => $pageurl->out(false),
        'enctype' => 'multipart/form-data',
        'class' => 'form-inline flex-wrap',
    ]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'preview']);

    echo html_writer::start_div('form-group mr-3 mb-2');
    echo html_writer::tag('label', get_string('mig_imp_zip_label', 'local_tm_certification'), [
        'for' => 'id_migration_zip',
        'class' => 'mr-2 font-weight-bold',
    ]);
    echo html_writer::empty_tag('input', [
        'type' => 'file',
        'id' => 'id_migration_zip',
        'name' => 'migration_zip',
        'accept' => '.zip,application/zip',
        'required' => 'required',
        'class' => 'form-control-file',
    ]);
    echo html_writer::end_div();

    echo html_writer::tag('button', get_string('mig_imp_preview_submit', 'local_tm_certification'), [
        'type' => 'submit',
        'class' => 'aicc-btn aicc-btn--primary mb-2',
    ]);
    echo html_writer::end_tag('form');
    echo html_writer::end_div();
}

// 5. Active Preview Results card (when current user has a staged preview and execution enabled).
if (importer::MIGRATION_EXECUTION_ENABLED && $activepreview !== null) {
    $manifest = isset($activepreview['manifest']) && is_array($activepreview['manifest'])
        ? $activepreview['manifest']
        : [];
    $pv = isset($activepreview['preview']) && is_array($activepreview['preview'])
        ? $activepreview['preview']
        : [];
    $pkgid = (string)($manifest['package_id'] ?? '');
    $srcsite = isset($manifest['source_site']['wwwroot']) ? (string)$manifest['source_site']['wwwroot'] : '';
    $dfrom = (string)($manifest['date_from'] ?? '');
    $dto = (string)($manifest['date_to'] ?? '');
    $sha256 = (string)($activepreview['zipsha256'] ?? '');
    $zipsize = (int)($activepreview['zipsize'] ?? 0);
    $canimport = !empty($pv['can_import']);

    echo html_writer::start_div('aicc-panel');
    echo html_writer::tag('h3', get_string('mig_imp_preview_title', 'local_tm_certification'), ['class' => 'aicc-panel__title']);

    echo html_writer::tag(
        'p',
        html_writer::tag('strong', get_string('mig_imp_col_packageid', 'local_tm_certification') . ': ')
        . html_writer::tag('code', s($pkgid))
        . ' &nbsp;|&nbsp; '
        . html_writer::tag('strong', get_string('mig_imp_col_source', 'local_tm_certification') . ': ')
        . s($srcsite)
        . ' &nbsp;|&nbsp; '
        . html_writer::tag('strong', get_string('mig_imp_col_range', 'local_tm_certification') . ': ')
        . s($dfrom . ' ~ ' . $dto)
        . ' &nbsp;|&nbsp; '
        . html_writer::tag('strong', get_string('mig_imp_col_size', 'local_tm_certification') . ': ')
        . display_size($zipsize)
        . '<br>'
        . html_writer::tag('strong', 'SHA-256: ')
        . html_writer::tag('code', s($sha256))
    );

    // Structural errors (fatal).
    $structerrs = isset($pv['structural_errors']) && is_array($pv['structural_errors']) ? $pv['structural_errors'] : [];
    if (!empty($structerrs)) {
        $li = '';
        foreach ($structerrs as $se) {
            $li .= html_writer::tag('li', s((string)$se));
        }
        echo html_writer::div(
            html_writer::tag('strong', get_string('mig_imp_preview_structural_errors', 'local_tm_certification'))
            . html_writer::tag('ul', $li, ['class' => 'mb-0 mt-1']),
            'aicc-alert aicc-alert--error'
        );
    }

    // Warnings.
    $warnings = isset($pv['warnings']) && is_array($pv['warnings']) ? $pv['warnings'] : [];
    if (!empty($warnings)) {
        $li = '';
        foreach ($warnings as $w) {
            $li .= html_writer::tag('li', s((string)$w));
        }
        echo html_writer::div(
            html_writer::tag('strong', get_string('mig_imp_preview_warnings', 'local_tm_certification'))
            . html_writer::tag('ul', $li, ['class' => 'mb-0 mt-1']),
            'aicc-alert aicc-alert--warn'
        );
    }

    // Per-entity counts table (6 columns: Add / Update / Skip (Duplicate) / Stale Skip / Authorized Skip / Conflict).
    $ptable = new html_table();
    $ptable->head = [
        get_string('mig_imp_entity', 'local_tm_certification'),
        get_string('mig_imp_cnt_add', 'local_tm_certification'),
        get_string('mig_imp_cnt_update', 'local_tm_certification'),
        get_string('mig_imp_cnt_skip', 'local_tm_certification') . ' (Duplicate)',
        get_string('mig_imp_cnt_stale_skip', 'local_tm_certification'),
        'Authorized Skip',
        get_string('mig_imp_cnt_conflict', 'local_tm_certification'),
    ];
    $ptable->data = [];
    $pvsummary = isset($pv['summary']) && is_array($pv['summary']) ? $pv['summary'] : [];
    $sumadd = 0;
    $sumupd = 0;
    $sumskp = 0;
    $sumstl = 0;
    $sumauth = 0;
    $sumcnf = 0;
    foreach ($pvsummary as $ent => $ec) {
        $add = (int)($ec['add'] ?? 0);
        $upd = (int)($ec['update'] ?? 0);
        $skp = (int)($ec['skip'] ?? 0);
        $stl = (int)($ec['stale_skip'] ?? 0);
        $auth = (int)($ec['authorized_skip'] ?? 0);
        $cnf = (int)($ec['conflict'] ?? 0);
        $sumadd += $add;
        $sumupd += $upd;
        $sumskp += $skp;
        $sumstl += $stl;
        $sumauth += $auth;
        $sumcnf += $cnf;
        if (($add + $upd + $skp + $stl + $auth + $cnf) === 0) {
            continue;
        }
        $ptable->data[] = [
            s((string)$ent),
            $add,
            $upd,
            $skp,
            $stl,
            $auth,
            $cnf,
        ];
    }
    $totals = isset($pv['totals']) && is_array($pv['totals']) ? $pv['totals'] : [];
    $ptable->data[] = [
        html_writer::tag('strong', get_string('mig_imp_totals', 'local_tm_certification')),
        html_writer::tag('strong', (string)(int)($totals['add'] ?? $sumadd)),
        html_writer::tag('strong', (string)(int)($totals['update'] ?? $sumupd)),
        html_writer::tag('strong', (string)(int)($totals['skip'] ?? $sumskp)),
        html_writer::tag('strong', (string)(int)($totals['stale_skip'] ?? $sumstl)),
        html_writer::tag('strong', (string)(int)($totals['authorized_skip'] ?? $sumauth)),
        html_writer::tag('strong', (string)(int)($totals['conflict'] ?? $sumcnf)),
    ];
    echo dashboard_helper::render_data_table($ptable);

    // Unmapped Grade Items (Authorized Skip) card.
    $unmappedgi = isset($pv['unmapped_grade_items']) && is_array($pv['unmapped_grade_items'])
        ? $pv['unmapped_grade_items']
        : [];
    $activeauthskip = isset($activepreview['authorized_skip']) && is_array($activepreview['authorized_skip'])
        ? $activepreview['authorized_skip']
        : [];
    $activeauthids = isset($activeauthskip['grade_item_ids']) && is_array($activeauthskip['grade_item_ids'])
        ? array_map('intval', $activeauthskip['grade_item_ids'])
        : [];
    $activeauthreason = isset($activeauthskip['reason']) ? (string)$activeauthskip['reason'] : '';

    if (!empty($unmappedgi)) {
        echo html_writer::start_div('aicc-panel mt-3');
        echo html_writer::tag('h4', 'Unmapped Grade Items (Authorized Skip)', ['class' => 'aicc-panel__title']);
        echo dashboard_helper::render_alert(
            'Warning: Authorized skip is strictly bound ONLY to this package (' . s($pkgid) . ') and source site (' . s($srcsite) . '). It will NOT carry over to any other package or site.',
            'warn'
        );

        echo html_writer::start_tag('form', [
            'method' => 'post',
            'action' => $pageurl->out(false),
        ]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'apply_auth_skip']);
        echo html_writer::empty_tag('input', [
            'type' => 'hidden',
            'name' => 'preview_token',
            'value' => s((string)($activepreview['token'] ?? '')),
        ]);

        $gitable = new html_table();
        $gitable->head = [
            'Skip?',
            'Source Grade Item ID',
            'Item Name',
            'Module',
            'Course Shortname',
            'Affected Learners',
            'Status',
        ];
        $gitable->data = [];
        foreach ($unmappedgi as $ugi) {
            $sgiid = (int)($ugi['source_grade_item_id'] ?? 0);
            $checked = in_array($sgiid, $activeauthids, true) || !empty($ugi['authorized']);
            $cb = html_writer::empty_tag('input', [
                'type' => 'checkbox',
                'name' => 'skip_grade_item_ids[]',
                'value' => $sgiid,
                'checked' => $checked ? 'checked' : null,
            ]);
            $stbadge = $checked
                ? html_writer::tag('span', 'Authorized Skip', ['class' => 'badge badge-info'])
                : html_writer::tag('span', 'Unresolved Conflict', ['class' => 'badge badge-danger']);
            $gitable->data[] = [
                $cb,
                $sgiid,
                s((string)($ugi['itemname'] ?? '')),
                s((string)($ugi['itemmodule'] ?? '')),
                s((string)($ugi['course_shortname'] ?? '')),
                (int)($ugi['count'] ?? 0),
                $stbadge,
            ];
        }
        echo dashboard_helper::render_data_table($gitable);

        echo html_writer::start_div('form-group mt-2 mb-2');
        echo html_writer::tag('label', 'Authorization Reason (audit log):', [
            'for' => 'id_auth_skip_reason',
            'class' => 'font-weight-bold d-block',
        ]);
        echo html_writer::empty_tag('input', [
            'type' => 'text',
            'id' => 'id_auth_skip_reason',
            'name' => 'auth_skip_reason',
            'value' => s($activeauthreason),
            'placeholder' => 'e.g. Legacy grade item intentionally omitted on Site B',
            'class' => 'form-control',
            'style' => 'max-width: 560px;',
        ]);
        echo html_writer::end_div();

        echo html_writer::tag('button', 'Apply Authorized Skip & Re-evaluate Preview', [
            'type' => 'submit',
            'class' => 'aicc-btn aicc-btn--secondary',
        ]);
        echo html_writer::end_tag('form');
        echo html_writer::end_div();
    }

    // Candidate ID Conflicts card (5-way classification).
    $candconflicts = isset($pv['candidate_conflicts']) && is_array($pv['candidate_conflicts'])
        ? $pv['candidate_conflicts']
        : [];
    if (!empty($candconflicts)) {
        echo html_writer::start_div('aicc-panel mt-3');
        echo html_writer::tag('h4', 'Candidate ID Conflicts (' . count($candconflicts) . ')', ['class' => 'aicc-panel__title']);

        $cctable = new html_table();
        $cctable->head = [
            'Classification',
            'Candidate ID',
            'Source User',
            'Occupier User ID',
            'Details & Attempt Info',
            'Remediation',
            'Action',
        ];
        $cctable->data = [];
        foreach ($candconflicts as $cc) {
            $ccode = (string)($cc['code'] ?? '');
            $occuid = (int)($cc['occupier_userid'] ?? 0);
            if ($ccode === preview_engine::CAND_CONFLICT_ACTIVE_USER) {
                $shortbadge = html_writer::tag('span', 'ACTIVE_USER', ['class' => 'badge badge-danger']);
            } else if ($ccode === preview_engine::CAND_CONFLICT_DELETED_CLEAN) {
                $shortbadge = html_writer::tag('span', 'DELETED_USER_CLEAN', ['class' => 'badge badge-warning']);
            } else if ($ccode === preview_engine::CAND_CONFLICT_DELETED_INPROGRESS) {
                $shortbadge = html_writer::tag('span', 'DELETED_USER_INPROGRESS_ONLY', ['class' => 'badge badge-warning']);
            } else if ($ccode === preview_engine::CAND_CONFLICT_DELETED_HISTORY) {
                $shortbadge = html_writer::tag('span', 'DELETED_USER_HAS_HISTORY', ['class' => 'badge badge-danger']);
            } else {
                $shortbadge = html_writer::tag('span', 'MISSING_USER', ['class' => 'badge badge-secondary']);
            }

            $actionhtml = '-';
            if (!empty($cc['show_orphan_cleanup_link']) && $occuid > 0) {
                $orphanurl = new moodle_url('/local/tm_certification/admin/orphan_cleanup.php', ['userid' => $occuid]);
                $actionhtml = html_writer::link(
                    $orphanurl,
                    'Open Orphan Cleanup',
                    ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm', 'target' => '_blank']
                );
            }

            $cctable->data[] = [
                $shortbadge,
                html_writer::tag('code', s((string)($cc['candidateid'] ?? ''))),
                s((string)($cc['source_user_key'] ?? '')),
                '#' . $occuid,
                s((string)($cc['details'] ?? '')),
                s((string)($cc['remediation'] ?? '')),
                $actionhtml,
            ];
        }
        echo dashboard_helper::render_data_table($cctable);
        echo html_writer::end_div();
    }

    // Conflicts list.
    $conflicts = isset($pv['conflicts']) && is_array($pv['conflicts']) ? $pv['conflicts'] : [];
    if (!empty($conflicts)) {
        $li = '';
        foreach ($conflicts as $citem) {
            $line = '[' . (string)($citem['entity'] ?? '') . '] '
                . (string)($citem['key'] ?? '') . ' — ' . (string)($citem['reason'] ?? '');
            $li .= html_writer::tag('li', s($line));
        }
        echo html_writer::div(
            html_writer::tag('strong', get_string('mig_imp_preview_conflicts', 'local_tm_certification', count($conflicts)))
            . html_writer::tag('ul', $li, ['class' => 'mb-0 mt-1']),
            'aicc-alert aicc-alert--warn mt-3'
        );
    }

    // Stale items list.
    $staleitems = isset($pv['stale_items']) && is_array($pv['stale_items']) ? $pv['stale_items'] : [];
    if (!empty($staleitems)) {
        $li = '';
        foreach ($staleitems as $sitem) {
            $line = '[' . (string)($sitem['entity'] ?? '') . '] '
                . (string)($sitem['key'] ?? '') . ' — ' . (string)($sitem['reason'] ?? '');
            $li .= html_writer::tag('li', s($line));
        }
        echo html_writer::div(
            html_writer::tag('strong', get_string('mig_imp_preview_stale_items', 'local_tm_certification', count($staleitems)))
            . html_writer::tag('ul', $li, ['class' => 'mb-0 mt-1']),
            'aicc-alert aicc-alert--info mt-3'
        );
    }

    // Pre-Import Conflict Safety Gate UI & Confirm Import / Cancel Preview forms.
    $unresolvedconflicts = (int)($pv['unresolved_conflicts'] ?? (int)($totals['conflict'] ?? $sumcnf));
    $blockreasons = isset($pv['block_reasons']) && is_array($pv['block_reasons']) ? $pv['block_reasons'] : [];
    $canimportgate = ($canimport && $unresolvedconflicts === 0);

    echo html_writer::start_div('mt-3');
    if ($canimportgate) {
        if (!empty($activeauthids)) {
            echo dashboard_helper::render_alert(
                'Active Authorized Skip: ' . count($activeauthids) . ' unmapped Grade Item ID(s) ['
                . s(implode(', ', $activeauthids)) . ']'
                . ($activeauthreason !== '' ? (' — Reason: ' . s($activeauthreason)) : '')
                . '. Please verify before clicking Confirm Import.',
                'info'
            );
        }

        echo html_writer::start_tag('form', [
            'method' => 'post',
            'action' => $pageurl->out(false),
            'class' => 'd-inline-block mr-2',
        ]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'execute']);
        echo html_writer::empty_tag('input', [
            'type' => 'hidden',
            'name' => 'preview_token',
            'value' => s((string)($activepreview['token'] ?? '')),
        ]);

        echo html_writer::div(
            html_writer::checkbox(
                'confirm_import',
                1,
                false,
                ' ' . get_string('mig_imp_confirm_checkbox', 'local_tm_certification')
            ),
            'mb-2'
        );
        echo html_writer::tag('button', get_string('mig_imp_execute_submit', 'local_tm_certification'), [
            'type' => 'submit',
            'class' => 'aicc-btn aicc-btn--primary',
        ]);
        echo html_writer::end_tag('form');
    } else {
        $brli = '';
        foreach ($blockreasons as $br) {
            $brli .= html_writer::tag('li', s((string)$br));
        }
        if ($brli === '') {
            $brli = html_writer::tag('li', s(get_string('mig_imp_err_cannot_import', 'local_tm_certification')));
        }
        echo html_writer::div(
            html_writer::tag('strong', 'Import Blocked — Pre-Import Conflict Safety Gate')
            . html_writer::tag('ul', $brli, ['class' => 'mb-0 mt-1']),
            'aicc-alert aicc-alert--error'
        );
        echo html_writer::tag('button', get_string('mig_imp_execute_submit', 'local_tm_certification'), [
            'type' => 'button',
            'class' => 'aicc-btn aicc-btn--primary mr-2',
            'disabled' => 'disabled',
        ]);
    }

    echo html_writer::start_tag('form', [
        'method' => 'post',
        'action' => $pageurl->out(false),
        'class' => 'd-inline-block',
    ]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'cancel_preview']);
    echo html_writer::tag('button', get_string('mig_imp_cancel_preview', 'local_tm_certification'), [
        'type' => 'submit',
        'class' => 'aicc-btn aicc-btn--ghost',
    ]);
    echo html_writer::end_tag('form');
    echo html_writer::end_div();

    echo html_writer::end_div();
}

// 6. Recent Import Result card (when ?imported=<id>).
if ($importedrec) {
    $resalert = ($importedrec->status === 'completed')
        ? 'ok'
        : (($importedrec->status === 'partial') ? 'warn' : 'error');

    echo html_writer::start_div('aicc-panel');
    echo html_writer::tag(
        'h3',
        get_string('mig_imp_result_title', 'local_tm_certification', (int)$importedrec->id),
        ['class' => 'aicc-panel__title']
    );

    $rrange = ((int)$importedrec->datefrom > 0 && (int)$importedrec->dateto > 0)
        ? (userdate((int)$importedrec->datefrom, '%Y-%m-%d') . ' ~ ' . userdate((int)$importedrec->dateto, '%Y-%m-%d'))
        : '-';
    $ressummary = !empty($importedrec->summaryjson) ? json_decode((string)$importedrec->summaryjson, true) : [];
    $resauthskipcount = (is_array($ressummary) && isset($ressummary['authorized_skipped_count']))
        ? (int)$ressummary['authorized_skipped_count']
        : 0;
    $rcountline = '+' . (int)$importedrec->addedcount
        . ' / ~' . (int)$importedrec->updatedcount
        . ' / =' . (int)$importedrec->skippedcount
        . ($resauthskipcount > 0 ? (' / auth-skip:' . $resauthskipcount) : '')
        . ' / !' . (int)$importedrec->failedcount;

    echo dashboard_helper::render_alert(
        get_string('mig_imp_result_summary_line', 'local_tm_certification', (object)[
            'packageid' => (string)$importedrec->packageid,
            'status' => (string)$importedrec->status,
            'counts' => $rcountline,
        ]),
        $resalert
    );

    echo html_writer::tag(
        'p',
        html_writer::tag('strong', get_string('mig_imp_col_source', 'local_tm_certification') . ': ')
        . s((string)$importedrec->sourceurl)
        . ' &nbsp;|&nbsp; '
        . html_writer::tag('strong', get_string('mig_imp_col_range', 'local_tm_certification') . ': ')
        . s($rrange)
        . ' &nbsp;|&nbsp; '
        . html_writer::tag('strong', get_string('mig_imp_col_size', 'local_tm_certification') . ': ')
        . display_size((int)$importedrec->zipsize)
        . '<br>'
        . html_writer::tag('strong', 'SHA-256: ')
        . html_writer::tag('code', s((string)$importedrec->zipsha256))
    );

    // Authorized-skip audit table in Recent Import Result card when present.
    $resauthitems = (is_array($ressummary) && isset($ressummary['authorized_skipped_grade_items']) && is_array($ressummary['authorized_skipped_grade_items']))
        ? $ressummary['authorized_skipped_grade_items']
        : [];
    if (!empty($resauthitems)) {
        echo html_writer::tag('h4', 'Authorized Skipped Grade Items Audit (' . count($resauthitems) . ')', ['class' => 'mt-3']);
        $astable = new html_table();
        $astable->head = [
            'Package ID',
            'Source Grade Item ID',
            'Item Name',
            'Module',
            'Source User ID',
            'Target User ID',
            'Reason',
        ];
        $astable->data = [];
        foreach ($resauthitems as $ai) {
            $astable->data[] = [
                html_writer::tag('code', s((string)($ai['package_id'] ?? $importedrec->packageid))),
                (int)($ai['source_grade_item_id'] ?? 0),
                s((string)($ai['itemname'] ?? '')),
                s((string)($ai['itemmodule'] ?? '')),
                (int)($ai['source_userid'] ?? 0),
                (int)($ai['target_userid'] ?? 0),
                s((string)($ai['reason'] ?? '')),
            ];
        }
        echo dashboard_helper::render_data_table($astable);
    }

    $reserrors = !empty($importedrec->errorjson) ? json_decode((string)$importedrec->errorjson, true) : [];
    if (is_array($reserrors) && !empty($reserrors)) {
        $li = '';
        foreach ($reserrors as $re) {
            if (is_array($re)) {
                $msg = '[' . (string)($re['group'] ?? '') . '] ' . (string)($re['error'] ?? '');
            } else {
                $msg = (string)$re;
            }
            $li .= html_writer::tag('li', s($msg));
        }
        echo html_writer::div(
            html_writer::tag('strong', get_string('mig_imp_result_errors', 'local_tm_certification'))
            . html_writer::tag('ul', $li, ['class' => 'mb-0 mt-1']),
            'aicc-alert aicc-alert--error'
        );
    }

    echo html_writer::end_div();
}

// 7. Permanent Import History table.
echo html_writer::start_div('aicc-panel');
echo html_writer::tag('h3', get_string('mig_imp_history_title', 'local_tm_certification'), ['class' => 'aicc-panel__title']);

if (empty($history)) {
    echo dashboard_helper::render_alert(get_string('mig_imp_history_empty', 'local_tm_certification'), 'info');
} else {
    $htable = new html_table();
    $htable->head = [
        get_string('mig_imp_col_time', 'local_tm_certification'),
        get_string('mig_imp_col_actor', 'local_tm_certification'),
        get_string('mig_imp_col_source_range', 'local_tm_certification'),
        get_string('mig_imp_col_packageid', 'local_tm_certification'),
        get_string('mig_imp_col_size', 'local_tm_certification'),
        get_string('mig_imp_col_counts', 'local_tm_certification'),
        get_string('mig_imp_col_status', 'local_tm_certification'),
        get_string('mig_imp_col_restore', 'local_tm_certification'),
        get_string('actions'),
    ];
    $htable->data = [];

    foreach ($history as $h) {
        $actorlabel = isset($actors[(int)$h->actorid]) ? $actors[(int)$h->actorid] : ('#' . (int)$h->actorid);
        $rangestr = ((int)$h->datefrom > 0 && (int)$h->dateto > 0)
            ? (userdate((int)$h->datefrom, '%Y-%m-%d') . ' ~ ' . userdate((int)$h->dateto, '%Y-%m-%d'))
            : '-';
        $srcrangecell = s((string)$h->sourceurl)
            . '<br>' . html_writer::tag('small', s($rangestr), ['class' => 'text-muted']);

        $shaprefix = !empty($h->zipsha256) ? substr((string)$h->zipsha256, 0, 12) . '...' : '-';
        $sizecell = ((int)$h->zipsize > 0 ? display_size((int)$h->zipsize) : '-')
            . '<br>' . html_writer::tag('small', html_writer::tag('code', s($shaprefix)), ['class' => 'text-muted']);

        $hsummary = !empty($h->summaryjson) ? json_decode((string)$h->summaryjson, true) : [];
        $hauthskip = (is_array($hsummary) && isset($hsummary['authorized_skipped_count']))
            ? (int)$hsummary['authorized_skipped_count']
            : 0;
        $countsstr = '+' . (int)$h->addedcount
            . ' / ~' . (int)$h->updatedcount
            . ' / =' . (int)$h->skippedcount
            . ($hauthskip > 0 ? (' / auth-skip:' . $hauthskip) : '')
            . ' / !' . (int)$h->failedcount;

        if ($h->status === 'completed') {
            $statusbadge = html_writer::tag(
                'span',
                get_string('mig_imp_status_completed', 'local_tm_certification'),
                ['class' => 'badge badge-success']
            );
        } else if ($h->status === 'partial') {
            $statusbadge = html_writer::tag(
                'span',
                get_string('mig_imp_status_partial', 'local_tm_certification'),
                ['class' => 'badge badge-warning']
            );
        } else if ($h->status === 'running') {
            $statusbadge = html_writer::tag(
                'span',
                get_string('mig_imp_status_running', 'local_tm_certification'),
                ['class' => 'badge badge-info']
            );
        } else {
            $statusbadge = html_writer::tag(
                'span',
                get_string('mig_imp_status_failed', 'local_tm_certification'),
                ['class' => 'badge badge-danger']
            );
        }

        if ($h->restorestatus === 'restored') {
            $ractor = isset($actors[(int)$h->restoredby]) ? $actors[(int)$h->restoredby] : ('#' . (int)$h->restoredby);
            $rtime = ((int)$h->timerestored > 0)
                ? userdate((int)$h->timerestored, get_string('strftimedatetimeshort', 'langconfig'))
                : '';
            $restorebadge = html_writer::tag(
                'span',
                get_string('mig_imp_restore_status_restored', 'local_tm_certification'),
                ['class' => 'badge badge-secondary']
            ) . '<br>' . html_writer::tag('small', s($ractor . ($rtime !== '' ? (' · ' . $rtime) : '')), ['class' => 'text-muted']);
        } else {
            $restorebadge = html_writer::tag(
                'span',
                get_string('mig_imp_restore_status_none', 'local_tm_certification'),
                ['class' => 'badge badge-light']
            );
        }

        $actionlinks = [];
        if (!empty($h->archivepath) && archive_store::archive_exists('imports', (string)$h->archivepath)) {
            $dlurl = new moodle_url('/local/tm_certification/admin/migration_import.php', [
                'action' => 'download',
                'id' => (int)$h->id,
                'sesskey' => sesskey(),
            ]);
            $actionlinks[] = html_writer::link(
                $dlurl,
                get_string('mig_imp_download_zip', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
            );
        }

        if ($h->restorestatus === 'none' && in_array((string)$h->status, ['completed', 'partial'], true)) {
            $rcurl = new moodle_url('/local/tm_certification/admin/migration_import.php', [
                'action' => 'restore_check',
                'id' => (int)$h->id,
            ]);
            $actionlinks[] = html_writer::link(
                $rcurl,
                get_string('mig_imp_restore_check_btn', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
            );
        }

        $actioncell = !empty($actionlinks) ? implode(' ', $actionlinks) : '-';

        $htable->data[] = [
            userdate((int)$h->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            s($actorlabel),
            $srcrangecell,
            html_writer::tag('code', s((string)$h->packageid)),
            $sizecell,
            html_writer::tag('small', s($countsstr)),
            $statusbadge,
            $restorebadge,
            $actioncell,
        ];
    }

    echo dashboard_helper::render_data_table($htable);
}
echo html_writer::end_div();

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
