<?php
/**
 * Authorized material file gateway. Does not publish Moodle pluginfile URLs.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/material_access.php');
require_once(__DIR__ . '/classes/material_catalog.php');

use local_tm_certification\material_access;
use local_tm_certification\material_catalog;

require_login();

$cmid = required_param('cmid', PARAM_INT);
$filename = required_param('filename', PARAM_FILE);
$filepath = optional_param('filepath', '/', PARAM_PATH);
$download = optional_param('download', 0, PARAM_BOOL);

$cm = get_coursemodule_from_id('', $cmid, 0, false, IGNORE_MISSING);
if (!$cm || !material_access::may_read_cm($USER, $cm)) {
    send_file_not_found();
}

$filepath = local_tm_certification_material_filepath($filepath);
$info = local_tm_certification_visible_file_cm($cmid, (int)$USER->id);
if (!$info) {
    send_file_not_found();
}

$component = $info->modname === 'folder' ? 'mod_folder' : 'mod_resource';
$context = context_module::instance($cmid);
$fs = get_file_storage();
$file = $fs->get_file($context->id, $component, 'content', 0, $filepath, $filename);
if (!$file || $file->is_directory()) {
    send_file_not_found();
}

$kind = material_catalog::kind_for_mimetype((string)$file->get_mimetype());
$force = $download || !material_catalog::can_preview($kind);
send_stored_file($file, 0, 0, $force);

/**
 * @param string $filepath
 * @return string
 */
function local_tm_certification_material_filepath(string $filepath): string {
    $filepath = trim(str_replace('\\', '/', $filepath));
    if ($filepath === '' || $filepath === '.') {
        return '/';
    }
    if ($filepath[0] !== '/') {
        $filepath = '/' . $filepath;
    }
    if (substr($filepath, -1) !== '/') {
        $filepath .= '/';
    }
    if (strpos($filepath, '..') !== false) {
        send_file_not_found();
    }
    return $filepath;
}

/**
 * @param int $cmid
 * @param int $userid
 * @return \cm_info|null
 */
function local_tm_certification_visible_file_cm(int $cmid, int $userid) {
    $cm = get_coursemodule_from_id('', $cmid, 0, false, IGNORE_MISSING);
    if (!$cm || !in_array($cm->modname, ['resource', 'folder'], true)) {
        return null;
    }
    // AICC grant already checked. Do not require Moodle enrolment visibility.
    get_fast_modinfo($cm->course, $userid, true);
    $modinfo = get_fast_modinfo($cm->course, $userid);
    try {
        $info = $modinfo->get_cm($cmid);
    } catch (\Exception $e) {
        $info = null;
    }
    if (!$info) {
        return null;
    }
    if (empty($info->visible) || !empty($info->deletioninprogress)) {
        return null;
    }
    $sectionnum = (int)$info->sectionnum;
    $section = $modinfo->get_section_info($sectionnum);
    if (!$section || empty($section->visible)) {
        return null;
    }
    if (!empty($info->modname)) {
        return $info;
    }
    $info->modname = $cm->modname;
    return $info;
}
