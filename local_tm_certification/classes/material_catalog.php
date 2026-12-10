<?php
/**
 * Read Moodle resource, folder, and URL modules for the material center.
 *
 * Quiz, attendance, page, book, and SCORM are not listed.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class material_catalog {

    /**
     * @return string[]
     */
    public static function supported_modules(): array {
        return ['resource', 'folder', 'url'];
    }

    /**
     * @return string unset|missing|hidden|overlap|ok
     */
    public static function instructor_course_state(): string {
        global $DB;
        require_once(__DIR__ . '/course_access_helper.php');
        require_once(__DIR__ . '/material_access.php');
        $courseid = course_access_helper::get_instructor_zone_courseid();
        if ($courseid <= 0) {
            return 'unset';
        }
        if (material_access::zone_overlaps_level($courseid)) {
            return 'overlap';
        }
        $course = $DB->get_record('course', ['id' => $courseid], 'id, visible', IGNORE_MISSING);
        if (!$course || (int)$course->id === (int)SITEID) {
            return 'missing';
        }
        if (empty($course->visible)) {
            return 'hidden';
        }
        return 'ok';
    }

    /**
     * @return array<int,array>
     */
    public static function level_rows(\stdClass $user): array {
        global $DB;
        require_once(__DIR__ . '/material_access.php');
        require_once(__DIR__ . '/session_manager.php');
        require_once(__DIR__ . '/catalog_manager.php');

        $rows = [];
        foreach (session_manager::level_options() as $level => $label) {
            $courseid = (int)catalog_manager::get_moodle_courseid_for_level($level);
            $granted = material_access::may_read_level($user, (string)$level);
            $row = [
                'level' => (string)$level,
                'label' => (string)$label,
                'courseid' => $courseid,
                'granted' => $granted,
                'state' => 'unmapped',
                'items' => [],
            ];
            if ($courseid <= 0) {
                $rows[] = $row;
                continue;
            }
            $course = $DB->get_record('course', ['id' => $courseid], 'id, visible', IGNORE_MISSING);
            if (!$course) {
                $row['state'] = 'missing';
                $rows[] = $row;
                continue;
            }
            if (empty($course->visible)) {
                $row['state'] = 'hidden';
                $rows[] = $row;
                continue;
            }
            $row['state'] = 'ok';
            if ($granted) {
                $row['items'] = self::items_for_course($courseid, (int)$user->id);
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * @return array{state:string,items:array,sections:array}
     */
    public static function instructor_rows(\stdClass $user): array {
        require_once(__DIR__ . '/course_access_helper.php');
        require_once(__DIR__ . '/material_access.php');
        $state = self::instructor_course_state();
        $items = [];
        $sections = [];
        if ($state === 'ok' && material_access::may_read_instructor_library($user)) {
            $courseid = course_access_helper::get_instructor_zone_courseid();
            $sections = self::sections_for_course($courseid, (int)$user->id);
            foreach ($sections as $section) {
                foreach ($section['items'] as $item) {
                    $items[] = $item;
                }
            }
        }
        return ['state' => $state, 'items' => $items, 'sections' => $sections];
    }

    /**
     * Native course sections in course order. Names come from Moodle, not plugin constants.
     *
     * @return array<int,array{sectionnum:int,name:string,summaryhtml:string,items:array}>
     */
    public static function sections_for_course(int $courseid, int $userid): array {
        if ($courseid <= 0 || $userid <= 0) {
            return [];
        }
        $course = get_course($courseid);
        get_fast_modinfo($courseid, $userid, true);
        $modinfo = get_fast_modinfo($course, $userid);
        $out = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            if (isset($section->uservisible) && !$section->uservisible) {
                continue;
            }
            if (empty($section->visible)) {
                continue;
            }
            $summaryhtml = '';
            if (!empty($section->summary)) {
                $ctx = \context_course::instance($courseid);
                $summaryhtml = format_text(
                    $section->summary,
                    $section->summaryformat,
                    ['context' => $ctx, 'noclean' => false, 'overflowdiv' => true]
                );
            }
            $items = [];
            $cmids = [];
            if (!empty($modinfo->sections[$section->section])) {
                $cmids = $modinfo->sections[$section->section];
            }
            foreach ($cmids as $cmid) {
                $cm = $modinfo->cms[$cmid] ?? null;
                if (!$cm || !$cm->uservisible || empty($cm->visible)) {
                    continue;
                }
                if (isset($cm->available) && !$cm->available) {
                    continue;
                }
                if ($cm->modname === 'label') {
                    $items[] = self::label_item($cm);
                    continue;
                }
                if (!in_array($cm->modname, self::supported_modules(), true)) {
                    continue;
                }
                if ($cm->modname === 'url') {
                    $items[] = self::url_item($cm);
                } else {
                    $items[] = self::file_item($cm);
                }
            }
            if ($summaryhtml === '' && empty($items)) {
                continue;
            }
            $out[] = [
                'sectionnum' => (int)$section->section,
                'name' => get_section_name($course, $section),
                'summaryhtml' => $summaryhtml,
                'items' => $items,
            ];
        }
        return $out;
    }

    /**
     * @return array<int,array>
     */
    public static function items_for_course(int $courseid, int $userid): array {
        if ($courseid <= 0 || $userid <= 0) {
            return [];
        }
        get_fast_modinfo($courseid, $userid, true);
        $modinfo = get_fast_modinfo($courseid, $userid);
        $items = [];
        foreach ($modinfo->get_cms() as $cm) {
            if (!in_array($cm->modname, self::supported_modules(), true)) {
                continue;
            }
            if (!$cm->uservisible || empty($cm->visible)) {
                continue;
            }
            if (isset($cm->available) && !$cm->available) {
                continue;
            }
            $section = $modinfo->get_section_info($cm->sectionnum);
            if (!$section || empty($section->visible)) {
                continue;
            }
            if ($cm->modname === 'url') {
                $items[] = self::url_item($cm);
                continue;
            }
            $items[] = self::file_item($cm);
        }
        return $items;
    }

    /**
     * @param \cm_info $cm
     * @return array
     */
    protected static function url_item($cm): array {
        global $DB;
        $external = (string)$DB->get_field('url', 'externalurl', ['id' => $cm->instance]);
        $safe = self::safe_http_url($external);
        return [
            'cmid' => (int)$cm->id,
            'name' => (string)$cm->name,
            'mod' => 'url',
            'kind' => 'url',
            'url' => $safe,
            'files' => [],
            'introhtml' => self::formatted_intro('url', $cm),
            'modified' => self::cm_modified($cm),
        ];
    }

    /**
     * @param \cm_info $cm
     * @return array
     */
    protected static function label_item($cm): array {
        return [
            'cmid' => (int)$cm->id,
            'name' => (string)$cm->name,
            'mod' => 'label',
            'kind' => 'label',
            'url' => '',
            'files' => [],
            'introhtml' => self::formatted_intro('label', $cm),
            'modified' => self::cm_modified($cm),
        ];
    }

    /**
     * @param \cm_info $cm
     * @return array
     */
    protected static function file_item($cm): array {
        $component = $cm->modname === 'folder' ? 'mod_folder' : 'mod_resource';
        $context = \context_module::instance($cm->id);
        $fs = get_file_storage();
        $stored = $fs->get_area_files($context->id, $component, 'content', 0, 'filepath, filename', false);
        $files = [];
        foreach ($stored as $file) {
            if ($file->is_directory()) {
                continue;
            }
            $mimetype = (string)$file->get_mimetype();
            $kind = self::kind_for_mimetype($mimetype);
            $files[] = [
                'filename' => $file->get_filename(),
                'filepath' => $file->get_filepath(),
                'mimetype' => $mimetype,
                'kind' => $kind,
                'preview' => self::can_preview($kind),
            ];
        }
        $kind = 'file';
        if ($cm->modname === 'folder') {
            $kind = 'folder';
        } else if (count($files) === 1) {
            $kind = $files[0]['kind'];
        }
        return [
            'cmid' => (int)$cm->id,
            'name' => (string)$cm->name,
            'mod' => (string)$cm->modname,
            'kind' => $kind,
            'url' => '',
            'files' => $files,
            'introhtml' => self::formatted_intro((string)$cm->modname, $cm),
            'modified' => self::cm_modified($cm),
        ];
    }

    /**
     * @param \cm_info $cm
     */
    protected static function formatted_intro(string $mod, $cm): string {
        global $DB;
        if ($mod === '' || empty($cm->instance)) {
            return '';
        }
        $record = $DB->get_record($mod, ['id' => $cm->instance], 'id, intro, introformat', IGNORE_MISSING);
        if (!$record || !isset($record->intro) || trim(strip_tags((string)$record->intro)) === '') {
            return '';
        }
        return format_module_intro($mod, $record, (int)$cm->id);
    }

    /**
     * @param \cm_info $cm
     */
    protected static function cm_modified($cm): int {
        global $DB;
        if (!empty($cm->modname) && !empty($cm->instance)) {
            $t = $DB->get_field($cm->modname, 'timemodified', ['id' => (int)$cm->instance]);
            if (!empty($t)) {
                return (int)$t;
            }
        }
        return !empty($cm->added) ? (int)$cm->added : 0;
    }

    public static function kind_for_mimetype(string $mimetype): string {
        $mimetype = \core_text::strtolower($mimetype);
        if ($mimetype === 'application/pdf') {
            return 'pdf';
        }
        if (strpos($mimetype, 'image/') === 0) {
            return 'image';
        }
        if (strpos($mimetype, 'video/') === 0) {
            return 'video';
        }
        if (strpos($mimetype, 'word') !== false) {
            return 'word';
        }
        if (strpos($mimetype, 'excel') !== false || strpos($mimetype, 'spreadsheet') !== false) {
            return 'excel';
        }
        if (strpos($mimetype, 'powerpoint') !== false || strpos($mimetype, 'presentation') !== false) {
            return 'ppt';
        }
        if (strpos($mimetype, 'zip') !== false) {
            return 'zip';
        }
        return 'file';
    }

    public static function can_preview(string $kind): bool {
        return $kind === 'pdf' || $kind === 'image' || $kind === 'video';
    }

    public static function safe_http_url(string $url): string {
        $url = trim($url);
        if (!preg_match('#^https?://#i', $url)) {
            return '';
        }
        return $url;
    }

    /**
     * @param int $cmid
     * @param string $filepath
     * @param string $filename
     * @param bool $download
     * @return \moodle_url
     */
    public static function file_url(int $cmid, string $filepath, string $filename, bool $download): \moodle_url {
        return new \moodle_url('/local/tm_certification/material_file.php', [
            'cmid' => $cmid,
            'filepath' => $filepath,
            'filename' => $filename,
            'download' => $download ? 1 : 0,
        ]);
    }
}
