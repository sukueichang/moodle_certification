<?php
/**
 * Diagnose certificate PDF→JPEG thumbnail engines on the Moodle host (AICC VM).
 *
 * Does NOT install packages or change PHP/VM security settings.
 * Does NOT issue certificates. Optional --issueid only rasterizes an existing issue.
 *
 * Usage (from Moodle root, as web-server user when testing FPM parity):
 *   sudo -u apache php local/tm_certification/cli/diagnose_cert_thumbnails.php
 *   sudo -u apache php local/tm_certification/cli/diagnose_cert_thumbnails.php --probe-pdf=1
 *   sudo -u apache php local/tm_certification/cli/diagnose_cert_thumbnails.php --issueid=123 --width=220
 *   sudo -u apache php local/tm_certification/cli/diagnose_cert_thumbnails.php --clear-fail=123
 *
 * Also compare PHP-FPM vs CLI:
 *   php -i | grep -E 'disable_functions|imagick'
 *   # and the same via a phpinfo page under FPM
 *
 * @package    local_tm_certification
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/certificate_thumbnail_service.php');

use local_tm_certification\certificate_thumbnail_service;

list($options, $unrecognized) = cli_get_params([
    'help' => false,
    'probe-pdf' => false,
    'issueid' => 0,
    'width' => 220,
    'clear-fail' => 0,
], [
    'h' => 'help',
]);

if ($unrecognized) {
    $unrecognized = implode("\n  ", $unrecognized);
    cli_error(get_string('cliunknowoption', 'admin', $unrecognized));
}

if (!empty($options['help'])) {
    $help = <<<EOF
Diagnose cert thumbnail rasterizers (Imagick / Ghostscript CLI).

Options:
  --probe-pdf=1       Rasterize a minimal built-in PDF via the selected engine
  --issueid=N         Rasterize an existing customcert_issues.id (no new issue)
  --width=N           Thumbnail width (default 220)
  --clear-fail=N      Clear fail markers for issue id N
  -h, --help          Show this help

EOF;
    echo $help;
    exit(0);
}

cli_heading('Certificate thumbnail diagnostics');

$sapi = php_sapi_name();
cli_writeln('SAPI: ' . $sapi);
cli_writeln('PHP: ' . PHP_VERSION);
cli_writeln('disable_functions: ' . (string)ini_get('disable_functions'));

$exec = certificate_thumbnail_service::exec_capability();
cli_writeln('exec_allowed: ' . ($exec['allowed'] ? 'yes' : 'no') . ' (' . $exec['detail'] . ')');
cli_writeln('proc_open: ' . ($exec['proc_open'] ? 'yes' : 'no'));
cli_writeln('exec: ' . ($exec['exec'] ? 'yes' : 'no'));
cli_writeln('imagick_ext: ' . (extension_loaded('imagick') ? 'yes' : 'no'));
cli_writeln('gd_ext: ' . (extension_loaded('gd') ? 'yes' : 'no'));

$status = certificate_thumbnail_service::rasterizer_status();
cli_writeln('engine: ' . $status['engine']);
cli_writeln('available: ' . ($status['available'] ? 'yes' : 'no'));
cli_writeln('detail: ' . $status['detail']);
cli_writeln('gs_path: ' . ($status['gs_path'] ?? '(none)'));
cli_writeln('gs_version: ' . ($status['gs_version'] ?? '(unknown)'));
cli_writeln('gs_rpm: ' . ($status['gs_rpm'] ?? '(unknown)'));
$sec = $status['gs_security'] ?? [];
cli_writeln('gs_security_level: ' . ($sec['level'] ?? 'n/a'));
cli_writeln('gs_security_summary: ' . ($sec['summary'] ?? 'n/a'));
if (!empty($sec['notes']) && is_array($sec['notes'])) {
    foreach ($sec['notes'] as $note) {
        cli_writeln('gs_security_note: ' . $note);
    }
}

$clearfail = (int)$options['clear-fail'];
if ($clearfail > 0) {
    certificate_thumbnail_service::clear_failure_markers($clearfail);
    cli_writeln('Cleared fail markers for issueid=' . $clearfail);
}

if (!empty($options['probe-pdf'])) {
    cli_heading('Minimal PDF probe');
    // Tiny valid one-page PDF (blank).
    $pdf = "%PDF-1.1\n"
        . "1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n"
        . "2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n"
        . "3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 200] /Contents 4 0 R >>endobj\n"
        . "4 0 obj<< /Length 44 >>stream\n"
        . "BT /F1 12 Tf 100 100 Td (AICC) Tj ET\n"
        . "endstream\nendobj\n"
        . "xref\n0 5\n0000000000 65535 f \n"
        . "trailer<< /Size 5 /Root 1 0 R >>\nstartxref\n0\n%%EOF\n";
    // Note: minimal PDFs may lack fonts; GS may still produce a blank JPEG — success = JPEG magic.
    $width = max(120, min(480, (int)$options['width']));
    $t0 = microtime(true);
    $jpeg = certificate_thumbnail_service::rasterize_pdf_first_page($pdf, $width, $status['engine'] === 'none' ? 'auto' : $status['engine']);
    $ms = (int)round((microtime(true) - $t0) * 1000);
    if (is_string($jpeg) && strlen($jpeg) > 32 && substr($jpeg, 0, 2) === "\xFF\xD8") {
        cli_writeln("probe_pdf: OK jpeg_bytes=" . strlen($jpeg) . " ms={$ms} engine=" . $status['engine']);
    } else {
        cli_writeln("probe_pdf: FAIL ms={$ms} (engine={$status['engine']}). If GS rejects the stub PDF, retest with --issueid=N on a real issued cert.");
        exit(2);
    }
}

$issueid = (int)$options['issueid'];
if ($issueid > 0) {
    global $DB;
    cli_heading('Issue rasterize issueid=' . $issueid);
    $ci = $DB->get_record('customcert_issues', ['id' => $issueid], '*');
    if (!$ci) {
        cli_error('customcert_issues row not found');
    }
    $row = (object)[
        'issueid' => (int)$ci->id,
        'userid' => (int)$ci->userid,
        'customcertid' => (int)$ci->customcertid,
        'code' => (string)$ci->code,
        'timecreated' => (int)$ci->timecreated,
        'status' => 'issued',
        'certlevel' => '',
    ];
    certificate_thumbnail_service::clear_failure_markers($issueid);
    $width = max(120, min(480, (int)$options['width']));
    $t0 = microtime(true);
    $file = certificate_thumbnail_service::ensure_thumbnail($row, $width);
    $ms = (int)round((microtime(true) - $t0) * 1000);
    if ($file) {
        cli_writeln('issue_thumb: OK fileid=' . $file->get_id() . ' bytes=' . $file->get_filesize()
            . ' name=' . $file->get_filename() . " ms={$ms}");
        cli_writeln('pluginfile requires login + ownership; open dashboard as the certificate owner to view.');
    } else {
        cli_writeln("issue_thumb: FAIL ms={$ms} — check engine/detail above; fail marker stored for TTL "
            . certificate_thumbnail_service::FAIL_TTL . 's');
        exit(3);
    }
}

cli_writeln('');
cli_writeln('Done. For FPM parity, run this CLI as the same user as php-fpm (often apache/nginx) '
    . 'and confirm disable_functions matches the php-fpm pool.');
exit(0);
