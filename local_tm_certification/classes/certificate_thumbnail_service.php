<?php
/**
 * Issued-certificate PDF page-1 thumbnails for dashboard gallery.
 *
 * - Never issues certificates (issued rows only).
 * - Caches JPEG via Moodle file API; dashboard must not regenerate every load.
 * - Rasterizer: Imagick (+ Ghostscript for PDF). If unavailable, gallery still
 *   renders metadata cards without fake certificate artwork.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/certificate_helper.php');
require_once(__DIR__ . '/appearance_manager.php');
require_once(__DIR__ . '/permissions_manager.php');

class certificate_thumbnail_service {

    public const FILEAREA = 'certificate_thumbnail';
    public const COMPONENT = 'local_tm_certification';

    /**
     * @return array{available:bool,engine:string,detail:string}
     */
    public static function rasterizer_status(): array {
        if (!extension_loaded('imagick') || !class_exists('\\Imagick')) {
            return [
                'available' => false,
                'engine' => 'none',
                'detail' => 'PHP Imagick extension not loaded',
            ];
        }
        try {
            $im = new \Imagick();
            $formats = $im->queryFormats('PDF');
            if (empty($formats)) {
                return [
                    'available' => false,
                    'engine' => 'imagick',
                    'detail' => 'Imagick loaded but PDF format not supported (Ghostscript usually required)',
                ];
            }
        } catch (\Throwable $e) {
            return [
                'available' => false,
                'engine' => 'imagick',
                'detail' => $e->getMessage(),
            ];
        }
        return [
            'available' => true,
            'engine' => 'imagick',
            'detail' => 'Imagick PDF OK',
        ];
    }

    public static function gallery_enabled(): bool {
        $s = appearance_manager::get_settings();
        return !empty($s['dash_certs_enabled']);
    }

    public static function thumb_width(): int {
        $s = appearance_manager::get_settings();
        $w = (int)($s['dash_certs_thumb_width'] ?? 220);
        if ($w < 120) {
            $w = 120;
        }
        if ($w > 480) {
            $w = 480;
        }
        return $w;
    }

    /**
     * Issued exam certificates only (never receivable).
     *
     * @return \stdClass[]
     */
    public static function get_issued_for_user(int $userid): array {
        if ($userid <= 0 || !certificate_helper::is_customcert_installed()) {
            return [];
        }
        $out = [];
        foreach (certificate_helper::get_user_exam_certificates($userid) as $row) {
            if ((int)($row->issueid ?? 0) <= 0) {
                continue;
            }
            if ((string)($row->status ?? '') !== certificate_helper::STATUS_ISSUED) {
                continue;
            }
            $out[] = $row;
        }
        return $out;
    }

    /**
     * Fingerprint for cache invalidation (issue + template identity).
     */
    public static function fingerprint(\stdClass $issue, int $width): string {
        global $DB;
        $templateid = 0;
        $templatetime = 0;
        try {
            $cc = $DB->get_record('customcert', ['id' => (int)$issue->customcertid], 'id,templateid');
            if ($cc) {
                $templateid = (int)$cc->templateid;
                $tpl = $DB->get_record('customcert_templates', ['id' => $templateid], 'id,timemodified');
                if ($tpl) {
                    $templatetime = (int)($tpl->timemodified ?? 0);
                }
            }
        } catch (\Throwable $e) {
            // Keep zeros.
        }
        $raw = implode('|', [
            'v1',
            (int)$issue->issueid,
            (int)$issue->userid,
            (int)$issue->customcertid,
            (string)($issue->code ?? ''),
            (int)($issue->timecreated ?? 0),
            $templateid,
            $templatetime,
            $width,
        ]);
        return substr(sha1($raw), 0, 16);
    }

    /**
     * Ensure cached thumbnail exists; never blocks dashboard on failure.
     *
     * @return \stored_file|null
     */
    public static function ensure_thumbnail(\stdClass $issue, int $width = 0): ?\stored_file {
        global $CFG;

        try {
            if ((int)($issue->issueid ?? 0) <= 0 || (int)($issue->userid ?? 0) <= 0) {
                return null;
            }
            $width = $width > 0 ? $width : self::thumb_width();
            $fp = self::fingerprint($issue, $width);
            $filename = 'p1-w' . $width . '-' . $fp . '.jpg';

            $fs = get_file_storage();
            $ctx = \context_system::instance();
            $existing = $fs->get_file($ctx->id, self::COMPONENT, self::FILEAREA, (int)$issue->issueid, '/', $filename);
            if ($existing) {
                return $existing;
            }

            // Drop stale fingerprints for this issue.
            self::purge_issue_files((int)$issue->issueid);

            $status = self::rasterizer_status();
            if (!$status['available']) {
                return null;
            }

            $pdf = self::pdf_bytes_for_issued($issue);
            if ($pdf === null || $pdf === '') {
                return null;
            }

            $jpeg = self::rasterize_pdf_first_page($pdf, $width);
            if ($jpeg === null || $jpeg === '') {
                return null;
            }

            $record = [
                'contextid' => $ctx->id,
                'component' => self::COMPONENT,
                'filearea' => self::FILEAREA,
                'itemid' => (int)$issue->issueid,
                'filepath' => '/',
                'filename' => $filename,
            ];
            return $fs->create_file_from_string($record, $jpeg);
        } catch (\Throwable $e) {
            debugging('certificate_thumbnail_service::ensure_thumbnail: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        }
    }

    /**
     * Generate PDF for an already-issued certificate only (never calls issue_certificate).
     */
    public static function pdf_bytes_for_issued(\stdClass $issue): ?string {
        global $CFG, $DB;

        $issueid = (int)($issue->issueid ?? 0);
        $userid = (int)($issue->userid ?? 0);
        $customcertid = (int)($issue->customcertid ?? 0);
        if ($issueid <= 0 || $userid <= 0 || $customcertid <= 0) {
            return null;
        }

        // Re-verify ownership row exists.
        $ci = $DB->get_record('customcert_issues', [
            'id' => $issueid,
            'userid' => $userid,
            'customcertid' => $customcertid,
        ], 'id,userid,customcertid,code,timecreated');
        if (!$ci) {
            return null;
        }

        $customcert = $DB->get_record('customcert', ['id' => $customcertid], '*');
        if (!$customcert || empty($customcert->templateid)) {
            return null;
        }
        $templaterec = $DB->get_record('customcert_templates', ['id' => (int)$customcert->templateid], '*');
        if (!$templaterec) {
            return null;
        }

        require_once($CFG->dirroot . '/mod/customcert/classes/template.php');
        $template = new \mod_customcert\template($templaterec);
        $pdf = $template->generate_pdf(false, $userid, true);
        return is_string($pdf) && $pdf !== '' ? $pdf : null;
    }

    /**
     * @return string|null JPEG binary
     */
    public static function rasterize_pdf_first_page(string $pdfbytes, int $width): ?string {
        if (!extension_loaded('imagick') || !class_exists('\\Imagick')) {
            return null;
        }
        try {
            $im = new \Imagick();
            $im->setResolution(144, 144);
            $im->readImageBlob($pdfbytes);
            $im->setIteratorIndex(0);
            $page = $im->getImage();
            $im->clear();
            $im->destroy();

            $page->setImageFormat('jpeg');
            $page->setImageCompression(\Imagick::COMPRESSION_JPEG);
            $page->setImageCompressionQuality(82);
            $page->setImageBackgroundColor('white');
            if (defined('Imagick::ALPHACHANNEL_REMOVE')) {
                @$page->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
            }
            $geo = $page->getImageGeometry();
            $srcw = max(1, (int)($geo['width'] ?? 1));
            if ($srcw > $width) {
                $page->resizeImage($width, 0, \Imagick::FILTER_LANCZOS, 1);
            }
            $blob = $page->getImageBlob();
            $page->clear();
            $page->destroy();
            return is_string($blob) && $blob !== '' ? $blob : null;
        } catch (\Throwable $e) {
            debugging('rasterize_pdf_first_page: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        }
    }

    public static function purge_issue_files(int $issueid): void {
        if ($issueid <= 0) {
            return;
        }
        $fs = get_file_storage();
        $ctx = \context_system::instance();
        $fs->delete_area_files($ctx->id, self::COMPONENT, self::FILEAREA, $issueid);
    }

    /**
     * Pluginfile URL for a stored thumb (requires login + ownership in pluginfile).
     */
    public static function pluginfile_url(\stored_file $file): \moodle_url {
        return \moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $file->get_itemid(),
            $file->get_filepath(),
            $file->get_filename()
        );
    }

    /**
     * Verify current user may view this issue thumbnail.
     */
    public static function user_can_view_issue(int $issueid, ?\stdClass $user = null): bool {
        global $DB, $USER;
        $user = $user ?? $USER;
        if (empty($user->id) || $issueid <= 0) {
            return false;
        }
        $ci = $DB->get_record('customcert_issues', ['id' => $issueid], 'id,userid');
        if (!$ci) {
            return false;
        }
        if ((int)$ci->userid === (int)$user->id) {
            return true;
        }
        return permissions_manager::user_can_manage($user)
            || has_capability('moodle/site:config', \context_system::instance(), $user);
    }
}
