<?php
/**
 * Issued-certificate PDF page-1 thumbnails for dashboard gallery.
 *
 * - Never issues certificates (issued rows only).
 * - Caches JPEG via Moodle file API; dashboard must not regenerate every load.
 * - Rasterizers: Imagick (preferred) → Ghostscript CLI fallback (/bin/gs).
 * - Failure markers avoid retrying broken conversions on every dashboard load.
 * - Only processes plugin-generated certificate PDFs (never arbitrary uploads).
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

    /** Trusted Ghostscript binaries only (no PATH search). */
    public const GS_TRUSTED_BINARIES = [
        '/bin/gs',
        '/usr/bin/gs',
    ];

    /** Optional timeout wrapper (CentOS/RHEL). */
    public const TIMEOUT_BIN = '/usr/bin/timeout';

    /** Soft fail TTL (seconds) before allowing another rasterize attempt. */
    public const FAIL_TTL = 21600; // 6 hours

    /** Hard limits for Ghostscript child process. */
    public const GS_TIMEOUT_SEC = 15;
    public const GS_MAX_PDF_BYTES = 15728640; // 15 MiB
    public const GS_JPEG_QUALITY = 82;
    public const GS_DPI = 144;

    /**
     * Rasterizer probe (memoized per request).
     *
     * @return array{
     *   available:bool,
     *   engine:string,
     *   detail:string,
     *   exec_allowed:bool,
     *   gs_path:?string,
     *   gs_version:?string,
     *   gs_rpm:?string,
     *   gs_security:array
     * }
     */
    public static function rasterizer_status(): array {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }

        $exec = self::exec_capability();
        $gs = self::ghostscript_probe($exec);

        // Prefer Imagick when PDF format works.
        if (extension_loaded('imagick') && class_exists('\\Imagick')) {
            try {
                $im = new \Imagick();
                $formats = $im->queryFormats('PDF');
                if (!empty($formats)) {
                    $cached = [
                        'available' => true,
                        'engine' => 'imagick',
                        'detail' => 'Imagick PDF OK',
                        'exec_allowed' => $exec['allowed'],
                        'gs_path' => $gs['path'],
                        'gs_version' => $gs['version'],
                        'gs_rpm' => $gs['rpm'],
                        'gs_security' => $gs['security'],
                    ];
                    return $cached;
                }
                $imagickdetail = 'Imagick loaded but PDF format not supported';
            } catch (\Throwable $e) {
                $imagickdetail = 'Imagick error: ' . $e->getMessage();
            }
        } else {
            $imagickdetail = 'PHP Imagick extension not loaded';
        }

        if (!empty($gs['usable'])) {
            $cached = [
                'available' => true,
                'engine' => 'ghostscript_cli',
                'detail' => 'Ghostscript CLI OK (' . $gs['path'] . '; ' . ($gs['version'] ?? 'unknown') . ')',
                'exec_allowed' => $exec['allowed'],
                'gs_path' => $gs['path'],
                'gs_version' => $gs['version'],
                'gs_rpm' => $gs['rpm'],
                'gs_security' => $gs['security'],
            ];
            return $cached;
        }

        $parts = [$imagickdetail];
        if (!$exec['allowed']) {
            $parts[] = 'PHP cannot run external programs (' . $exec['detail'] . ')';
        } else if (empty($gs['path'])) {
            $parts[] = 'Trusted Ghostscript binary not found (' . implode(', ', self::GS_TRUSTED_BINARIES) . ')';
        } else {
            $parts[] = 'Ghostscript not usable: ' . ($gs['detail'] ?? 'unknown');
        }
        if (!empty($gs['security']['summary'])) {
            $parts[] = $gs['security']['summary'];
        }

        $cached = [
            'available' => false,
            'engine' => 'none',
            'detail' => implode(' | ', $parts),
            'exec_allowed' => $exec['allowed'],
            'gs_path' => $gs['path'],
            'gs_version' => $gs['version'],
            'gs_rpm' => $gs['rpm'],
            'gs_security' => $gs['security'],
        ];
        return $cached;
    }

    /**
     * Whether PHP may spawn external processes (FPM/CLI disable_functions).
     *
     * @return array{allowed:bool,detail:string,proc_open:bool,exec:bool,shell_exec:bool}
     */
    public static function exec_capability(): array {
        $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
        $disabled = array_filter($disabled, static function($v) {
            return $v !== '';
        });
        $disabledlookup = array_change_key_case(array_flip($disabled), CASE_LOWER);

        $proc = function_exists('proc_open') && !isset($disabledlookup['proc_open']);
        $exec = function_exists('exec') && !isset($disabledlookup['exec']);
        $shell = function_exists('shell_exec') && !isset($disabledlookup['shell_exec']);

        if ($proc || $exec) {
            return [
                'allowed' => true,
                'detail' => $proc ? 'proc_open available' : 'exec available',
                'proc_open' => $proc,
                'exec' => $exec,
                'shell_exec' => $shell,
            ];
        }
        return [
            'allowed' => false,
            'detail' => 'proc_open/exec disabled by disable_functions or missing',
            'proc_open' => false,
            'exec' => false,
            'shell_exec' => $shell,
        ];
    }

    /**
     * Locate trusted GS binary + version/RPM security notes.
     *
     * Upstream Ghostscript 9.25 has known SAFER escapes (e.g. CVE-2018-18284,
     * CVE-2019-14811 family). CentOS/RHEL ship the same *version* string with
     * RPM release backports — never treat "9.25 exists" as patched.
     *
     * @param array $exec from exec_capability()
     * @return array{usable:bool,path:?string,version:?string,rpm:?string,detail:string,security:array}
     */
    public static function ghostscript_probe(array $exec = null): array {
        $exec = $exec ?? self::exec_capability();
        $security = self::ghostscript_security_assessment(null, null);

        if (!$exec['allowed']) {
            return [
                'usable' => false,
                'path' => null,
                'version' => null,
                'rpm' => null,
                'detail' => $exec['detail'],
                'security' => $security,
            ];
        }

        $path = self::resolve_trusted_gs_binary();
        if ($path === null) {
            return [
                'usable' => false,
                'path' => null,
                'version' => null,
                'rpm' => null,
                'detail' => 'No trusted gs binary at ' . implode(' or ', self::GS_TRUSTED_BINARIES),
                'security' => $security,
            ];
        }

        $version = self::run_capture($path . ' --version', 5);
        $verline = null;
        if (is_string($version) && preg_match('/Ghostscript\s+([0-9]+(?:\.[0-9]+)*)/i', $version, $m)) {
            $verline = $m[1];
        } else if (is_string($version) && trim($version) !== '') {
            $verline = trim( strtok($version, "\n") );
        }

        $rpm = null;
        if (is_executable('/usr/bin/rpm')) {
            $rpmout = self::run_capture('/usr/bin/rpm -q --qf %{NAME}-%{VERSION}-%{RELEASE} ghostscript', 5);
            if (is_string($rpmout) && strpos($rpmout, 'ghostscript-') === 0 && strpos($rpmout, 'not installed') === false) {
                $rpm = trim($rpmout);
            }
        }

        $security = self::ghostscript_security_assessment($verline, $rpm);

        return [
            'usable' => true,
            'path' => $path,
            'version' => $verline,
            'rpm' => $rpm,
            'detail' => 'OK',
            'security' => $security,
        ];
    }

    /**
     * @return array{level:string,summary:string,notes:string[]}
     */
    public static function ghostscript_security_assessment(?string $version, ?string $rpm): array {
        $notes = [
            'Upstream Ghostscript 9.25 (unpatched) had SAFER sandbox escapes (CVE-2018-17961, CVE-2018-18073, CVE-2018-18284) and later forceput issues (CVE-2019-3835/3838/3839, CVE-2019-14811/14812/14813/14817).',
            'CentOS/RHEL keep VERSION=9.25 while shipping fixes in RPM RELEASE (e.g. 9.25-2.el8_0.1, 9.25-5.el8_1.1, later 9.25-6/7). Version alone is not a security signal.',
            'This plugin only feeds Ghostscript PDFs generated by mod_customcert for already-issued rows (not user uploads), always with -dSAFER, timeouts, and temp-file isolation.',
        ];

        if ($rpm === null || $rpm === '') {
            return [
                'level' => 'unknown',
                'summary' => 'Ghostscript RPM release unknown — cannot confirm security backports from version string alone',
                'notes' => $notes,
            ];
        }

        // Parse release like ghostscript-9.25-7.el8 or ghostscript-9.25-5.el8_1.1
        $release = null;
        if (preg_match('/^ghostscript-([0-9.]+)-([0-9]+)/', $rpm, $m)) {
            $release = (int)$m[2];
            $ver = $m[1];
        } else {
            return [
                'level' => 'unknown',
                'summary' => 'Unparsed RPM string: ' . $rpm,
                'notes' => $notes,
            ];
        }

        // Heuristic floor for el8 historical advisories: releases < 5 missed 2019-148xx class fixes.
        if (version_compare($ver, '9.26', '>=') || $release >= 5) {
            return [
                'level' => 'patched_or_newer',
                'summary' => 'RPM ' . $rpm . ' meets minimum known el8 backport floor (>=9.25-5 or upstream >=9.26); still review current CESA/RHSA for this host',
                'notes' => $notes,
            ];
        }
        if ($release >= 2) {
            return [
                'level' => 'partial',
                'summary' => 'RPM ' . $rpm . ' may include early 2019 fixes but is below the 9.25-5.el8 floor for CVE-2019-148xx — Owner should verify errata',
                'notes' => $notes,
            ];
        }
        return [
            'level' => 'vulnerable',
            'summary' => 'RPM ' . $rpm . ' appears below documented el8 security update floors — do not treat as safe',
            'notes' => $notes,
        ];
    }

    /**
     * @return string|null absolute realpath
     */
    public static function resolve_trusted_gs_binary(): ?string {
        foreach (self::GS_TRUSTED_BINARIES as $candidate) {
            if (!is_string($candidate) || $candidate === '' || $candidate[0] !== '/') {
                continue;
            }
            if (!is_file($candidate) || !is_executable($candidate)) {
                continue;
            }
            $real = realpath($candidate);
            if ($real === false) {
                continue;
            }
            // Must resolve to one of the trusted absolute paths (no symlink escape to odd locations).
            $ok = false;
            foreach (self::GS_TRUSTED_BINARIES as $trusted) {
                $treal = realpath($trusted);
                if ($treal !== false && $treal === $real) {
                    $ok = true;
                    break;
                }
                // If trusted path missing, still allow exact match on candidate realpath basename gs under /bin or /usr/bin.
            }
            if (!$ok) {
                // Allow /bin/gs -> /usr/bin/gs style alias only when both dirs are system.
                $dir = dirname($real);
                $base = basename($real);
                if ($base === 'gs' && ($dir === '/bin' || $dir === '/usr/bin')) {
                    $ok = true;
                }
            }
            if ($ok) {
                return $real;
            }
        }
        return null;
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
            'v2',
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
        try {
            if ((int)($issue->issueid ?? 0) <= 0 || (int)($issue->userid ?? 0) <= 0) {
                return null;
            }
            $width = $width > 0 ? $width : self::thumb_width();
            $fp = self::fingerprint($issue, $width);
            $filename = 'p1-w' . $width . '-' . $fp . '.jpg';
            $failname = 'fail-p1-w' . $width . '-' . $fp . '.txt';

            $fs = get_file_storage();
            $ctx = \context_system::instance();
            $existing = $fs->get_file($ctx->id, self::COMPONENT, self::FILEAREA, (int)$issue->issueid, '/', $filename);
            if ($existing) {
                return $existing;
            }

            // Soft-fail cache: skip repeated rasterize attempts until TTL expires.
            if (self::has_active_failure((int)$issue->issueid, $failname)) {
                return null;
            }

            $status = self::rasterizer_status();
            if (!$status['available']) {
                self::store_failure((int)$issue->issueid, $failname, 'no_rasterizer:' . $status['detail']);
                return null;
            }

            $pdf = self::pdf_bytes_for_issued($issue);
            if ($pdf === null || $pdf === '') {
                self::store_failure((int)$issue->issueid, $failname, 'pdf_empty');
                return null;
            }
            if (strlen($pdf) > self::GS_MAX_PDF_BYTES) {
                self::store_failure((int)$issue->issueid, $failname, 'pdf_too_large');
                return null;
            }
            if (strpos($pdf, '%PDF') !== 0) {
                self::store_failure((int)$issue->issueid, $failname, 'pdf_magic');
                return null;
            }

            $jpeg = self::rasterize_pdf_first_page($pdf, $width, $status['engine']);
            if ($jpeg === null || $jpeg === '') {
                self::store_failure((int)$issue->issueid, $failname, 'rasterize_failed:' . $status['engine']);
                return null;
            }

            // Drop stale fingerprints / old fail markers for this issue, then store JPEG.
            self::purge_issue_files((int)$issue->issueid);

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
     * @param string $preferredengine imagick|ghostscript_cli|auto
     * @return string|null JPEG binary
     */
    public static function rasterize_pdf_first_page(string $pdfbytes, int $width, string $preferredengine = 'auto'): ?string {
        if ($preferredengine === 'auto') {
            $status = self::rasterizer_status();
            if (!$status['available']) {
                return null;
            }
            $preferredengine = $status['engine'];
        }

        if ($preferredengine === 'imagick') {
            $jpeg = self::rasterize_with_imagick($pdfbytes, $width);
            if ($jpeg !== null) {
                return $jpeg;
            }
            // Fall through to GS if Imagick path fails at runtime.
            return self::rasterize_with_ghostscript($pdfbytes, $width);
        }
        if ($preferredengine === 'ghostscript_cli') {
            return self::rasterize_with_ghostscript($pdfbytes, $width);
        }
        return null;
    }

    /**
     * @return string|null JPEG binary
     */
    public static function rasterize_with_imagick(string $pdfbytes, int $width): ?string {
        if (!extension_loaded('imagick') || !class_exists('\\Imagick')) {
            return null;
        }
        try {
            $im = new \Imagick();
            $im->setResolution(self::GS_DPI, self::GS_DPI);
            $im->readImageBlob($pdfbytes);
            $im->setIteratorIndex(0);
            $page = $im->getImage();
            $im->clear();
            $im->destroy();

            $page->setImageFormat('jpeg');
            $page->setImageCompression(\Imagick::COMPRESSION_JPEG);
            $page->setImageCompressionQuality(self::GS_JPEG_QUALITY);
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
            debugging('rasterize_with_imagick: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        }
    }

    /**
     * Ghostscript CLI: trusted binary + -dSAFER + timeout + temp cleanup.
     * Input must be plugin-generated certificate PDF bytes only.
     *
     * @return string|null JPEG binary
     */
    public static function rasterize_with_ghostscript(string $pdfbytes, int $width): ?string {
        $exec = self::exec_capability();
        if (!$exec['allowed']) {
            return null;
        }
        $gspath = self::resolve_trusted_gs_binary();
        if ($gspath === null) {
            return null;
        }
        if (strlen($pdfbytes) > self::GS_MAX_PDF_BYTES || strpos($pdfbytes, '%PDF') !== 0) {
            return null;
        }

        $tmpdir = null;
        $inpath = null;
        $outpath = null;
        try {
            $tmpdir = make_temp_directory('local_tm_cert_thumb_' . substr(sha1(uniqid('', true)), 0, 12));
            $inpath = $tmpdir . '/in.pdf';
            $outpath = $tmpdir . '/out.jpg';
            if (file_put_contents($inpath, $pdfbytes) === false) {
                return null;
            }
            // Restrictive perms on temp PDF.
            @chmod($inpath, 0600);

            $width = max(120, min(480, (int)$width));
            // Fit page into width × generous height (portrait or landscape).
            $height = (int)max($width, round($width * 1.5));

            $args = [
                $gspath,
                '-dSAFER',
                '-dBATCH',
                '-dNOPAUSE',
                '-dNOPROMPT',
                '-dQUIET',
                '-sDEVICE=jpeg',
                '-dJPEGQ=' . self::GS_JPEG_QUALITY,
                '-dFirstPage=1',
                '-dLastPage=1',
                '-dPDFFitPage',
                '-g' . $width . 'x' . $height,
                '-r' . self::GS_DPI,
                '-dTextAlphaBits=4',
                '-dGraphicsAlphaBits=4',
                '-dBufferSpace=1000000',
                '-dMaxBitmap=20000000',
                '-sOutputFile=' . $outpath,
                $inpath,
            ];

            // Prefer /usr/bin/timeout when present.
            if (is_executable(self::TIMEOUT_BIN)) {
                array_unshift($args, self::TIMEOUT_BIN, (string)self::GS_TIMEOUT_SEC);
            }

            $cmd = self::build_shell_command($args);
            $result = self::run_command($cmd, self::GS_TIMEOUT_SEC + 2, $tmpdir);
            if ($result['code'] !== 0 && !is_file($outpath)) {
                debugging('ghostscript_cli failed code=' . $result['code'] . ' err=' . substr($result['stderr'], 0, 300), DEBUG_DEVELOPER);
                return null;
            }
            if (!is_file($outpath) || filesize($outpath) < 32) {
                return null;
            }
            $jpeg = file_get_contents($outpath);
            if (!is_string($jpeg) || $jpeg === '' || substr($jpeg, 0, 2) !== "\xFF\xD8") {
                return null;
            }

            // Optional GD downscale if GS ignored -g (rare).
            $jpeg = self::maybe_resize_jpeg($jpeg, $width);
            return $jpeg;
        } catch (\Throwable $e) {
            debugging('rasterize_with_ghostscript: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        } finally {
            self::cleanup_temp_dir($tmpdir);
        }
    }

    /**
     * @param string[] $args
     */
    private static function build_shell_command(array $args): string {
        $parts = [];
        foreach ($args as $a) {
            $parts[] = escapeshellarg((string)$a);
        }
        return implode(' ', $parts);
    }

    /**
     * @return array{code:int,stdout:string,stderr:string}
     */
    private static function run_command(string $cmd, int $timeoutsec, ?string $cwd = null): array {
        $exec = self::exec_capability();
        if ($exec['proc_open']) {
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $pipes = [];
            $proc = @proc_open($cmd, $descriptors, $pipes, $cwd ?: null, null);
            if (!is_resource($proc)) {
                return ['code' => -1, 'stdout' => '', 'stderr' => 'proc_open failed'];
            }
            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            $stdout = '';
            $stderr = '';
            $start = microtime(true);
            while (true) {
                $status = proc_get_status($proc);
                $read = [];
                if (!feof($pipes[1])) {
                    $read[] = $pipes[1];
                }
                if (!feof($pipes[2])) {
                    $read[] = $pipes[2];
                }
                if (!empty($read)) {
                    $w = null;
                    $e = null;
                    @stream_select($read, $w, $e, 0, 200000);
                    foreach ($read as $r) {
                        $chunk = fread($r, 8192);
                        if ($chunk === false || $chunk === '') {
                            continue;
                        }
                        if ($r === $pipes[1]) {
                            $stdout .= $chunk;
                        } else {
                            $stderr .= $chunk;
                        }
                    }
                }
                if (!$status['running']) {
                    break;
                }
                if ((microtime(true) - $start) > $timeoutsec) {
                    @proc_terminate($proc, 9);
                    $stderr .= "\ntimeout after {$timeoutsec}s";
                    // Brief wait then force-kill if still running.
                    usleep(200000);
                    $check = proc_get_status($proc);
                    if (!empty($check['running'])) {
                        @proc_terminate($proc, 9);
                    }
                    break;
                }
                usleep(50000);
            }
            foreach ([1, 2] as $i) {
                if (isset($pipes[$i]) && is_resource($pipes[$i])) {
                    stream_set_blocking($pipes[$i], true);
                    $rest = stream_get_contents($pipes[$i]);
                    if ($i === 1) {
                        $stdout .= (string)$rest;
                    } else {
                        $stderr .= (string)$rest;
                    }
                    fclose($pipes[$i]);
                }
            }
            $code = proc_close($proc);
            return ['code' => (int)$code, 'stdout' => $stdout, 'stderr' => $stderr];
        }

        // Fallback: exec (no fine-grained timeout beyond GNU timeout wrapper in cmd).
        if ($exec['exec']) {
            $out = [];
            $code = 0;
            @exec($cmd . ' 2>&1', $out, $code);
            return ['code' => (int)$code, 'stdout' => implode("\n", $out), 'stderr' => ''];
        }
        return ['code' => -1, 'stdout' => '', 'stderr' => 'no exec'];
    }

    /**
     * Capture short command output (version probes).
     */
    private static function run_capture(string $cmd, int $timeoutsec): ?string {
        $r = self::run_command($cmd, $timeoutsec, null);
        $text = trim($r['stdout'] . (isset($r['stderr']) ? "\n" . $r['stderr'] : ''));
        return $text !== '' ? $text : null;
    }

    private static function maybe_resize_jpeg(string $jpeg, int $width): string {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return $jpeg;
        }
        $img = @imagecreatefromstring($jpeg);
        if (!$img) {
            return $jpeg;
        }
        $srcw = imagesx($img);
        $srch = imagesy($img);
        if ($srcw <= $width || $srcw < 1) {
            imagedestroy($img);
            return $jpeg;
        }
        $dsth = (int)max(1, round($srch * ($width / $srcw)));
        $dst = imagecreatetruecolor($width, $dsth);
        if (!$dst) {
            imagedestroy($img);
            return $jpeg;
        }
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $width, $dsth, $white);
        imagecopyresampled($dst, $img, 0, 0, 0, 0, $width, $dsth, $srcw, $srch);
        ob_start();
        imagejpeg($dst, null, self::GS_JPEG_QUALITY);
        $out = ob_get_clean();
        imagedestroy($img);
        imagedestroy($dst);
        return is_string($out) && $out !== '' ? $out : $jpeg;
    }

    private static function cleanup_temp_dir(?string $tmpdir): void {
        if ($tmpdir === null || $tmpdir === '' || !is_dir($tmpdir)) {
            return;
        }
        // Only clean under moodledata temp.
        global $CFG;
        $temproot = realpath($CFG->tempdir);
        $real = realpath($tmpdir);
        if ($temproot === false || $real === false || strpos($real, $temproot) !== 0) {
            return;
        }
        foreach (glob($real . '/*') ?: [] as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
        @rmdir($real);
    }

    private static function has_active_failure(int $issueid, string $failname): bool {
        $fs = get_file_storage();
        $ctx = \context_system::instance();
        $file = $fs->get_file($ctx->id, self::COMPONENT, self::FILEAREA, $issueid, '/', $failname);
        if (!$file) {
            return false;
        }
        $raw = $file->get_content();
        $parts = explode('|', (string)$raw, 3);
        $ts = (int)($parts[0] ?? 0);
        if ($ts <= 0 || (time() - $ts) > self::FAIL_TTL) {
            // Expired — remove and allow retry.
            $file->delete();
            return false;
        }
        return true;
    }

    private static function store_failure(int $issueid, string $failname, string $reason): void {
        try {
            $fs = get_file_storage();
            $ctx = \context_system::instance();
            $existing = $fs->get_file($ctx->id, self::COMPONENT, self::FILEAREA, $issueid, '/', $failname);
            if ($existing) {
                $existing->delete();
            }
            // Keep successful JPEGs for other fingerprints; only replace this fail marker.
            $record = [
                'contextid' => $ctx->id,
                'component' => self::COMPONENT,
                'filearea' => self::FILEAREA,
                'itemid' => $issueid,
                'filepath' => '/',
                'filename' => $failname,
            ];
            $fs->create_file_from_string($record, time() . '|' . substr($reason, 0, 200));
        } catch (\Throwable $e) {
            // Ignore marker failures.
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
     * Clear fail markers for an issue (e.g. after Owner fixes GS).
     */
    public static function clear_failure_markers(int $issueid): void {
        if ($issueid <= 0) {
            return;
        }
        $fs = get_file_storage();
        $ctx = \context_system::instance();
        $files = $fs->get_area_files($ctx->id, self::COMPONENT, self::FILEAREA, $issueid, 'filename', false);
        foreach ($files as $file) {
            $name = $file->get_filename();
            if (strpos($name, 'fail-') === 0) {
                $file->delete();
            }
        }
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
