<?php
/**
 * AICC instructor certificate engine.
 * Student certificates stay on Customcert. The kind column is reserved for a later student path.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/catalog_manager.php');
require_once(__DIR__ . '/session_manager.php');
require_once(__DIR__ . '/permissions_manager.php');

class instructor_certificate_engine {

    public const KIND_INSTRUCTOR = 'instructor';
    public const FILEAREA_BG = 'icertbg';
    public const PAGE_WIDTH = 297;
    public const PAGE_HEIGHT = 210;
    /** TCPDF default left/right cell padding, in millimetres. */
    public const CELL_PAD = 1.0;
    /** Minimum PDF cell height used by draw_field(), in millimetres. */
    public const CELL_MIN_HEIGHT = 8.0;
    /** TCPDF K_CELL_HEIGHT_RATIO. */
    public const CELL_HEIGHT_RATIO = 1.25;

    /**
     * @return array<int,array<string,mixed>>
     */
    public static function default_fields(): array {
        return [
            ['key' => 'fullname', 'x' => 148, 'y' => 78, 'font' => 'notosanstcb', 'size' => 28, 'color' => '#12343d', 'align' => 'C', 'visible' => 1],
            ['key' => 'level', 'x' => 148, 'y' => 98, 'font' => 'notosanstc', 'size' => 18, 'color' => '#005f7e', 'align' => 'C', 'visible' => 1],
            ['key' => 'issued', 'x' => 36, 'y' => 168, 'font' => 'notosanstc', 'size' => 12, 'color' => '#12343d', 'align' => 'L', 'visible' => 1],
            ['key' => 'expires', 'x' => 36, 'y' => 178, 'font' => 'notosanstc', 'size' => 12, 'color' => '#12343d', 'align' => 'L', 'visible' => 1],
            ['key' => 'code', 'x' => 260, 'y' => 188, 'font' => 'notosanstc', 'size' => 10, 'color' => '#4a6670', 'align' => 'R', 'visible' => 1],
        ];
    }

    /**
     * @return string[]
     */
    public static function field_keys(): array {
        return ['fullname', 'level', 'issued', 'expires', 'code'];
    }

    /**
     * @return string[]
     */
    public static function font_options(): array {
        $fonts = self::bundled_font_labels();
        foreach (self::tcpdf_font_options() as $fontid => $label) {
            if (!isset($fonts[$fontid])) {
                $fonts[$fontid] = $label;
            }
        }
        return $fonts;
    }

    /**
     * Bundled CJK fonts, listed first like the adjusted Customcert selector.
     *
     * @return array<string,string>
     */
    public static function bundled_font_map(): array {
        return [
            'msjh' => ['family' => 'msjh', 'style' => '', 'css' => 'Microsoft JhengHei, 微軟正黑, sans-serif', 'subset' => 'default'],
            'msjhb' => ['family' => 'msjh', 'style' => 'B', 'css' => 'Microsoft JhengHei, 微軟正黑, sans-serif', 'subset' => 'default'],
            'notosanstc' => ['family' => 'notosanstc', 'style' => '', 'css' => 'Noto Sans TC, sans-serif', 'subset' => false],
            'notosanstcb' => ['family' => 'notosanstc', 'style' => 'B', 'css' => 'Noto Sans TC, sans-serif', 'subset' => false],
        ];
    }

    /**
     * @return array<string,string>
     */
    public static function bundled_font_labels(): array {
        $fonts = [];
        $dir = dirname(__DIR__) . '/fonts/';
        foreach (self::bundled_font_map() as $fontid => $info) {
            $php = $dir . $fontid . '.php';
            if (!is_readable($php)) {
                continue;
            }
            $name = null;
            $displayname = null;
            include($php);
            if ($name === null) {
                continue;
            }
            $fonts[$fontid] = $displayname !== null ? $displayname : $name;
        }
        return $fonts;
    }

    /**
     * Remaining TCPDF fonts, matching Customcert's selector after the bundled CJK fonts.
     *
     * @return array<string,string>
     */
    public static function tcpdf_font_options(): array {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $fonts = [];
        $pdf = new \pdf();
        foreach ($pdf->get_font_families() as $fontfamily => $fontstyles) {
            foreach ($fontstyles as $fontstyle) {
                $fontstyle = strtolower((string)$fontstyle);
                $fontid = ($fontstyle === 'r') ? $fontfamily : $fontfamily . $fontstyle;
                $fullpath = \TCPDF_FONTS::_getfontpath() . $fontid;
                $name = null;
                $displayname = null;
                if (is_readable($fullpath . '.php')) {
                    include($fullpath . '.php');
                }
                if ($name === null) {
                    continue;
                }
                if ($displayname === null) {
                    $displayname = preg_replace('/([a-z])([A-Z])/', '$1 $2', $name);
                    $displayname = preg_replace('/([a-zA-Z])-([a-zA-Z])/', '$1 - $2', $displayname);
                }
                $fonts[$fontid] = $displayname;
            }
        }
        ksort($fonts);
        return $fonts;
    }

    /**
     * CSS font-family for the on-canvas preview.
     *
     * @param string $font
     * @return string
     */
    public static function font_css_family(string $font): string {
        $map = self::bundled_font_map();
        if (isset($map[$font])) {
            return $map[$font]['css'];
        }
        if (substr($font, -1) === 'b') {
            $regular = substr($font, 0, -1);
            if (isset($map[$regular])) {
                return $map[$regular]['css'];
            }
        }
        return $font . ', sans-serif';
    }

    /**
     * @param string $font
     * @return bool
     */
    public static function font_is_bold(string $font): bool {
        $map = self::bundled_font_map();
        if (isset($map[$font])) {
            return $map[$font]['style'] === 'B';
        }
        return substr($font, -1) === 'b';
    }

    /**
     * @param string $level
     * @return int
     */
    public static function level_itemid(string $level): int {
        $map = ['basic' => 1, 'intermediate' => 2, 'advanced' => 3];
        return $map[$level] ?? 0;
    }

    /**
     * @param string $level
     * @return \stdClass|null
     */
    public static function get_template(string $level) {
        global $DB;
        if (!$DB->get_manager()->table_exists('local_tm_cert_ictpl')) {
            return null;
        }
        $row = $DB->get_record('local_tm_cert_ictpl', [
            'kind' => self::KIND_INSTRUCTOR,
            'certlevel' => $level,
        ]);
        return $row ?: null;
    }

    /**
     * @param string $level
     * @return bool
     */
    public static function template_ready(string $level): bool {
        $tpl = self::get_template($level);
        return $tpl && !empty($tpl->configured);
    }

    /**
     * @param string $level
     * @return array<int,array<string,mixed>>
     */
    public static function template_fields(string $level): array {
        $tpl = self::get_template($level);
        if ($tpl && !empty($tpl->fieldsjson)) {
            $decoded = json_decode((string)$tpl->fieldsjson, true);
            if (is_array($decoded) && !empty($decoded)) {
                return self::normalise_fields($decoded);
            }
        }
        return self::default_fields();
    }

    /**
     * @param array $fields
     * @return array<int,array<string,mixed>>
     */
    public static function normalise_fields(array $fields): array {
        $allowedfonts = self::font_options();
        $bykey = [];
        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }
            $key = (string)($field['key'] ?? '');
            if (!in_array($key, self::field_keys(), true)) {
                continue;
            }
            $bykey[$key] = $field;
        }
        $out = [];
        foreach (self::default_fields() as $default) {
            $field = $bykey[$default['key']] ?? $default;
            $font = (string)($field['font'] ?? $default['font']);
            if (!isset($allowedfonts[$font])) {
                $font = $default['font'];
            }
            $align = strtoupper((string)($field['align'] ?? $default['align']));
            if (!in_array($align, ['L', 'C', 'R'], true)) {
                $align = $default['align'];
            }
            $color = (string)($field['color'] ?? $default['color']);
            if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
                $color = $default['color'];
            }
            $size = (int)($field['size'] ?? $default['size']);
            if ($size < 6) {
                $size = 6;
            }
            if ($size > 72) {
                $size = 72;
            }
            $visible = array_key_exists('visible', $field) ? (int)!empty($field['visible']) : 1;
            $out[] = [
                'key' => $default['key'],
                'x' => (float)($field['x'] ?? $default['x']),
                'y' => (float)($field['y'] ?? $default['y']),
                'font' => $font,
                'size' => $size,
                'color' => $color,
                'align' => $align,
                'visible' => $visible,
            ];
        }
        return $out;
    }

    /**
     * Sample values used by the template editor and PDF preview.
     *
     * @param string $level
     * @return array<string,string>
     */
    public static function preview_values(string $level): array {
        $levels = session_manager::level_options();
        return [
            'fullname' => get_string('instructor_cert_preview_name', 'local_tm_certification'),
            'level' => get_string('instructor_cert_level_line', 'local_tm_certification', $levels[$level] ?? $level),
            'issued' => userdate(time(), get_string('strftimedate', 'langconfig')),
            'expires' => get_string('instructor_cert_expires_line', 'local_tm_certification',
                get_string('cert_renewal_deadline_pending', 'local_tm_certification')),
            'code' => 'PREVIEW',
        ];
    }

    /**
     * @param string $level
     * @param array $fields
     * @param array|null $file
     * @param int $userid
     * @return void
     */
    public static function save_template(string $level, array $fields, $file, int $userid): void {
        global $DB;
        if (!array_key_exists($level, session_manager::level_options())) {
            throw new \moodle_exception('error_session_level_invalid', 'local_tm_certification');
        }
        $fields = self::normalise_fields($fields);
        $now = time();
        $existing = self::get_template($level);
        $bgfilename = $existing ? $existing->bgfilename : null;
        if (is_array($file) && !empty($file['tmp_name']) && is_uploaded_file($file['tmp_name'])) {
            $bgfilename = self::store_background($level, $file);
        }
        $record = (object)[
            'kind' => self::KIND_INSTRUCTOR,
            'certlevel' => $level,
            'bgfilename' => $bgfilename,
            'fieldsjson' => json_encode($fields),
            'configured' => 1,
            'timemodified' => $now,
            'updatedby' => $userid,
        ];
        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record('local_tm_cert_ictpl', $record);
        } else {
            $DB->insert_record('local_tm_cert_ictpl', $record);
        }
        self::issue_for_level($level);
    }

    /**
     * Issue missing certificates for every instructor who currently holds the level.
     *
     * @param string $level
     * @return int
     */
    public static function issue_for_level(string $level): int {
        global $DB;
        if (!self::template_ready($level) || !$DB->get_manager()->table_exists('local_tm_cert_icert')) {
            return 0;
        }
        $rows = $DB->get_records('local_tm_cert_instlvl', ['certlevel' => $level, 'active' => 1], '', 'id, userid');
        $count = 0;
        foreach ($rows as $row) {
            if (self::ensure_issue((int)$row->userid, $level)) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * @param int $userid
     * @return void
     */
    public static function ensure_for_user(int $userid): void {
        foreach (catalog_manager::get_user_instructor_levels($userid) as $level) {
            self::ensure_issue($userid, $level);
        }
    }

    /**
     * @param int $userid
     * @param string $level
     * @return \stdClass|null
     */
    public static function ensure_issue(int $userid, string $level) {
        global $DB;
        if ($userid <= 0 || !self::template_ready($level)) {
            return null;
        }
        if (!catalog_manager::instructor_qualified_for_level($userid, $level)) {
            return null;
        }
        if (!$DB->get_manager()->table_exists('local_tm_cert_icert')) {
            return null;
        }
        $existing = $DB->get_record('local_tm_cert_icert', ['userid' => $userid, 'certlevel' => $level]);
        if ($existing) {
            return $existing;
        }
        $record = (object)[
            'userid' => $userid,
            'certlevel' => $level,
            'code' => self::new_code($level, $userid),
            'timecreated' => time(),
        ];
        $record->id = $DB->insert_record('local_tm_cert_icert', $record);
        return $record;
    }

    /**
     * @param int $userid
     * @return \stdClass[]
     */
    public static function issued_for_user(int $userid): array {
        global $DB;
        if (!$DB->get_manager()->table_exists('local_tm_cert_icert')) {
            return [];
        }
        return array_values($DB->get_records('local_tm_cert_icert', ['userid' => $userid], 'certlevel ASC'));
    }

    /**
     * @param int $userid
     * @param string $level
     * @param int $viewerid
     * @return bool
     */
    public static function user_can_view(int $userid, string $level, int $viewerid): bool {
        if ($viewerid === $userid && catalog_manager::instructor_qualified_for_level($userid, $level)) {
            return true;
        }
        return permissions_manager::user_can_manage();
    }

    /**
     * Field values printed on the issued certificate. Preview uses sample values.
     *
     * @param int $userid
     * @param string $level
     * @param bool $preview
     * @return array<string,string>
     */
    public static function issued_values(int $userid, string $level, bool $preview = false): array {
        global $DB;
        $issue = null;
        if (!$preview) {
            $issue = self::ensure_issue($userid, $level);
            if (!$issue) {
                throw new \moodle_exception('error_instructor_cert_unavailable', 'local_tm_certification');
            }
        }
        $user = $userid > 0 ? $DB->get_record('user', ['id' => $userid], '*', IGNORE_MISSING) : null;
        $levels = session_manager::level_options();
        $status = $userid > 0 ? catalog_manager::get_instructor_unified_status($userid) : [];
        return [
            'fullname' => $user ? fullname($user) : get_string('instructor_cert_preview_name', 'local_tm_certification'),
            'level' => get_string('instructor_cert_level_line', 'local_tm_certification', $levels[$level] ?? $level),
            'issued' => userdate($issue ? (int)$issue->timecreated : time(), get_string('strftimedate', 'langconfig')),
            'expires' => get_string('instructor_cert_expires_line', 'local_tm_certification',
                !empty($status['expiresat'])
                    ? userdate((int)$status['expiresat'], get_string('strftimedate', 'langconfig'))
                    : get_string('cert_renewal_deadline_pending', 'local_tm_certification')),
            'code' => $issue ? (string)$issue->code : 'PREVIEW',
        ];
    }

    /**
     * Cache buster for gallery preview after template or expiry changes.
     *
     * @param int $userid
     * @param string $level
     * @return string
     */
    public static function preview_revision(int $userid, string $level): string {
        $tpl = self::get_template($level);
        $bg = self::background_file($level);
        $issue = self::ensure_issue($userid, $level);
        $status = catalog_manager::get_instructor_unified_status($userid);
        $values = $issue ? self::issued_values($userid, $level, false) : [];
        return sha1(json_encode([
            'tpl' => $tpl ? (int)$tpl->timemodified : 0,
            'fields' => $tpl ? (string)$tpl->fieldsjson : '',
            'bg' => $bg ? ((int)$bg->get_timemodified() . ':' . $bg->get_contenthash()) : '',
            'issue' => $issue ? ((int)$issue->id . ':' . (string)$issue->code . ':' . (int)$issue->timecreated) : '',
            'expires' => (int)($status['expiresat'] ?? 0),
            'values' => $values,
            'lang' => current_language(),
        ]));
    }

    /**
     * @param int $userid
     * @param string $level
     * @param bool $preview
     * @return string PDF bytes
     */
    public static function render_pdf(int $userid, string $level, bool $preview = false): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');

        $values = self::issued_values($userid, $level, $preview);

        $pdf = new \pdf('L', 'mm', 'A4', true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->setCellPaddings(self::CELL_PAD, 0, self::CELL_PAD, 0);
        $pdf->AddPage();
        self::register_fonts($pdf);

        $bg = self::background_file($level);
        if ($bg) {
            $tmp = $bg->copy_content_to_temp('local_tm_certification', 'icertbg_');
            $pdf->Image($tmp, 0, 0, self::PAGE_WIDTH, self::PAGE_HEIGHT, '', '', '', false, 300, '', false, false, 0);
            @unlink($tmp);
        }

        foreach (self::template_fields($level) as $field) {
            if (empty($field['visible'])) {
                continue;
            }
            $text = $values[$field['key']] ?? '';
            self::draw_field($pdf, $field, $text);
        }

        return $pdf->Output('', 'S');
    }

    /**
     * @param string $level
     * @return \stored_file|null
     */
    public static function background_file(string $level) {
        $itemid = self::level_itemid($level);
        if ($itemid <= 0) {
            return null;
        }
        $fs = get_file_storage();
        $context = \context_system::instance();
        $files = $fs->get_area_files($context->id, 'local_tm_certification', self::FILEAREA_BG, $itemid, 'filename', false);
        foreach ($files as $file) {
            if (!$file->is_directory()) {
                return $file;
            }
        }
        return null;
    }

    /**
     * @param string $level
     * @return \moodle_url|null
     */
    public static function background_url(string $level) {
        $file = self::background_file($level);
        if (!$file) {
            return null;
        }
        $url = \moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $file->get_itemid(),
            $file->get_filepath(),
            $file->get_filename()
        );
        $url->param('rev', $file->get_timemodified());
        return $url;
    }

    /**
     * @param \pdf $pdf
     * @return void
     */
    private static function register_fonts($pdf): void {
        $dir = dirname(__DIR__) . '/fonts/';
        foreach (self::bundled_font_map() as $fontid => $info) {
            $php = $dir . $fontid . '.php';
            if (!is_readable($php)) {
                continue;
            }
            $subset = array_key_exists('subset', $info) ? $info['subset'] : 'default';
            $pdf->AddFont($info['family'], $info['style'], $php, $subset);
        }
    }

    /**
     * @param \pdf $pdf
     * @param array $field
     * @param string $text
     * @return void
     */
    private static function draw_field($pdf, array $field, string $text): void {
        list($family, $style) = self::resolve_pdf_font((string)$field['font']);
        $pdf->SetFont($family, $style, (int)$field['size']);
        $rgb = self::hex_rgb((string)$field['color']);
        $pdf->SetTextColor($rgb[0], $rgb[1], $rgb[2]);
        $align = (string)$field['align'];
        $x = (float)$field['x'];
        $y = (float)$field['y'];
        $width = 120;
        if ($align === 'C') {
            $x = $x - ($width / 2);
        } else if ($align === 'R') {
            $x = $x - $width;
        }
        $pdf->SetXY($x, $y);
        $pdf->Cell($width, self::CELL_MIN_HEIGHT, $text, 0, 0, $align);
    }

    /**
     * Font ascent and descent in thousandths of the em, matching TCPDF.
     *
     * @param string $font
     * @return array{ascent:int,descent:int}
     */
    public static function font_metrics(string $font): array {
        $ascent = 760;
        $descent = 240;
        $path = self::font_definition_path($font);
        if ($path !== '' && is_readable($path)) {
            $desc = null;
            include($path);
            if (is_array($desc) && !empty($desc['Ascent'])) {
                $ascent = (int)$desc['Ascent'];
                $descent = isset($desc['Descent']) ? abs((int)$desc['Descent']) : 0;
            }
        }
        return ['ascent' => $ascent, 'descent' => $descent];
    }

    /**
     * Metrics for every font the template editor can choose.
     *
     * @return array<string,array{ascent:int,descent:int}>
     */
    public static function font_metrics_map(): array {
        $out = [];
        foreach (array_keys(self::font_options()) as $font) {
            $out[$font] = self::font_metrics($font);
        }
        return $out;
    }

    /**
     * @param string $font
     * @return string
     */
    private static function font_definition_path(string $font): string {
        global $CFG;
        $bundled = dirname(__DIR__) . '/fonts/' . $font . '.php';
        if (is_readable($bundled)) {
            return $bundled;
        }
        require_once($CFG->libdir . '/pdflib.php');
        $core = \TCPDF_FONTS::_getfontpath() . $font . '.php';
        return is_readable($core) ? $core : '';
    }

    /**
     * @param string $font
     * @return array{0:string,1:string}
     */
    public static function resolve_pdf_font(string $font): array {
        $map = self::bundled_font_map();
        if (isset($map[$font])) {
            return [$map[$font]['family'], $map[$font]['style']];
        }
        $style = '';
        $family = $font;
        $suffix = substr($font, -1);
        if (($suffix === 'b' || $suffix === 'i') && strlen($font) > 1) {
            $family = substr($font, 0, -1);
            $style = strtoupper($suffix);
        }
        return [$family, $style];
    }

    /**
     * @param string $hex
     * @return int[]
     */
    private static function hex_rgb(string $hex): array {
        $hex = ltrim($hex, '#');
        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }

    /**
     * @param string $level
     * @param array $file
     * @return string
     */
    private static function store_background(string $level, array $file): string {
        $name = strtolower((string)($file['name'] ?? ''));
        if (!preg_match('/\.(png|jpe?g)$/', $name)) {
            throw new \moodle_exception('error_instructor_cert_bg_type', 'local_tm_certification');
        }
        if ((int)($file['size'] ?? 0) <= 0 || (int)$file['size'] > 8 * 1024 * 1024) {
            throw new \moodle_exception('error_instructor_cert_bg_size', 'local_tm_certification');
        }
        $fs = get_file_storage();
        $context = \context_system::instance();
        $itemid = self::level_itemid($level);
        $fs->delete_area_files($context->id, 'local_tm_certification', self::FILEAREA_BG, $itemid);
        $filename = clean_param((string)$file['name'], PARAM_FILE);
        $fs->create_file_from_pathname([
            'contextid' => $context->id,
            'component' => 'local_tm_certification',
            'filearea' => self::FILEAREA_BG,
            'itemid' => $itemid,
            'filepath' => '/',
            'filename' => $filename,
        ], (string)$file['tmp_name']);
        return $filename;
    }

    /**
     * @param string $level
     * @param int $userid
     * @return string
     */
    private static function new_code(string $level, int $userid): string {
        global $DB;
        do {
            $code = 'AICCI-' . strtoupper(substr($level, 0, 1)) . '-' . $userid . '-' . strtoupper(bin2hex(random_bytes(3)));
        } while ($DB->record_exists('local_tm_cert_icert', ['code' => $code]));
        return $code;
    }
}
