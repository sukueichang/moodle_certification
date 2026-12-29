<?php
/**
 * Stream an issued exam certificate PDF inline for the owning user (R10).
 *
 * Opens in a new browser tab via target=_blank from the Dashboard gallery.
 * Uses existing customcert PDF generation; does not issue new certificates.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/permissions_manager.php');
require_once(__DIR__ . '/classes/certificate_helper.php');
require_once(__DIR__ . '/classes/certificate_thumbnail_service.php');

use local_tm_certification\certificate_helper;
use local_tm_certification\certificate_thumbnail_service;
use local_tm_certification\permissions_manager;

require_login();
permissions_manager::require_view_access();

$issueid = required_param('issueid', PARAM_INT);
if ($issueid <= 0 || !certificate_thumbnail_service::user_can_view_issue($issueid, $USER)) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$issued = null;
foreach (certificate_thumbnail_service::get_issued_for_user((int)$USER->id) as $row) {
    if ((int)($row->issueid ?? 0) === $issueid) {
        $issued = $row;
        break;
    }
}
if (!$issued) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$pdf = certificate_thumbnail_service::pdf_bytes_for_issued($issued);
if ($pdf === null || $pdf === '' || strpos($pdf, '%PDF') !== 0) {
    // Fallback: customcert module view (may download depending on site config).
    redirect(certificate_helper::get_own_download_url((int)$issued->cmid));
}

$filename = 'certificate-' . $issueid . '.pdf';
certificate_helper::discard_output_buffers();
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: public');
echo $pdf;
die;
