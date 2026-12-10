<?php
/**
 * AICC material center. Lists Moodle resources without exposing pluginfile URLs.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/permissions_manager.php');
require_once(__DIR__ . '/classes/dashboard_helper.php');
require_once(__DIR__ . '/classes/material_access.php');
require_once(__DIR__ . '/classes/material_catalog.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\material_access;
use local_tm_certification\material_catalog;
use local_tm_certification\permissions_manager;

require_login();
permissions_manager::require_view_access();

$scope = optional_param('scope', 'levels', PARAM_ALPHA);
if ($scope !== 'instructor') {
    $scope = 'levels';
}
$level = optional_param('level', '', PARAM_ALPHANUMEXT);

$context = context_system::instance();
$PAGE->set_context($context);
$pageurl = new moodle_url('/local/tm_certification/materials.php');
if ($scope === 'instructor') {
    $pageurl->param('scope', 'instructor');
}
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('standard');
$title = $scope === 'instructor'
    ? get_string('materials_instructor_title', 'local_tm_certification')
    : get_string('materials_page_title', 'local_tm_certification');
$intro = $scope === 'instructor'
    ? get_string('materials_instructor_intro', 'local_tm_certification')
    : get_string('materials_page_intro', 'local_tm_certification');
$PAGE->set_title($title);
$PAGE->set_heading($title);
$PAGE->requires->css(new moodle_url('/local/tm_certification/styles/materials.css'));
dashboard_helper::prepare_shell_page();

$active = $scope === 'instructor' ? 'instructor_resources' : 'materials';

echo $OUTPUT->header();
echo dashboard_helper::open_shell($title, $intro, $active);

if ($scope === 'instructor') {
        if (!material_access::may_read_instructor_library($USER)) {
        echo dashboard_helper::render_alert(get_string('materials_instructor_denied', 'local_tm_certification'), 'warn');
    } else {
        $pack = material_catalog::instructor_rows($USER);
        echo local_tm_certification_render_instructor_state($pack['state'], $pack['items'], $pack['sections']);
    }
} else {
    $rows = material_catalog::level_rows($USER);
    $anymapped = false;
    foreach ($rows as $row) {
        if ((int)$row['courseid'] > 0) {
            $anymapped = true;
        }
        echo local_tm_certification_render_level($row, $level);
    }
    if (!$anymapped) {
        echo dashboard_helper::render_empty_state(get_string('materials_empty_all', 'local_tm_certification'));
    }
}

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();

/**
 * @param array $row
 * @param string $focuslevel
 * @return string
 */
function local_tm_certification_render_level(array $row, string $focuslevel): string {
    $classes = 'aicc-panel aicc-material-level';
    if ($focuslevel !== '' && $focuslevel === $row['level']) {
        $classes .= ' is-focus';
    }
    $html = html_writer::start_div($classes, ['id' => 'aicc-level-' . $row['level']]);
    $html .= html_writer::start_div('aicc-material-level__head');
    $html .= html_writer::tag('h2', s($row['label']), ['class' => 'aicc-panel__title']);
    if (empty($row['granted'])) {
        $html .= html_writer::span(get_string('materials_locked', 'local_tm_certification'), 'aicc-pill');
    }
    $html .= html_writer::end_div();

    if ((int)$row['courseid'] <= 0 || $row['state'] === 'missing') {
        $html .= dashboard_helper::render_empty_state(get_string('materials_empty_course', 'local_tm_certification'));
    } else if ($row['state'] === 'hidden') {
        $html .= dashboard_helper::render_empty_state(get_string('materials_empty_course', 'local_tm_certification'));
    } else if (empty($row['granted'])) {
        $html .= html_writer::div(
            s(get_string('materials_locked_desc', 'local_tm_certification')),
            'aicc-material-lock'
        );
    } else if (empty($row['items'])) {
        $html .= dashboard_helper::render_empty_state(get_string('materials_empty_course', 'local_tm_certification'));
    } else {
        $html .= local_tm_certification_render_items($row['items']);
    }
    $html .= html_writer::end_div();
    return $html;
}

/**
 * @param string $state
 * @param array $items
 * @param array $sections
 * @return string
 */
function local_tm_certification_render_instructor_state(string $state, array $items, array $sections = []): string {
    if ($state === 'unset') {
        return dashboard_helper::render_empty_state(get_string('materials_instructor_unset', 'local_tm_certification'));
    }
    if ($state === 'missing' || $state === 'hidden' || $state === 'overlap') {
        return dashboard_helper::render_empty_state(get_string('materials_instructor_missing', 'local_tm_certification'));
    }
    if (empty($sections) && empty($items)) {
        return dashboard_helper::render_empty_state(get_string('materials_instructor_empty', 'local_tm_certification'));
    }
    if (!empty($sections)) {
        return local_tm_certification_render_sections($sections);
    }
    return local_tm_certification_render_items($items);
}

/**
 * @param array $sections
 * @return string
 */
function local_tm_certification_render_sections(array $sections): string {
    $html = '';
    foreach ($sections as $section) {
        $html .= html_writer::start_div('aicc-panel aicc-material-section');
        if (!empty($section['name'])) {
            $html .= html_writer::tag('h2', s($section['name']), ['class' => 'aicc-material-section__title']);
        }
        if (!empty($section['summaryhtml'])) {
            $html .= html_writer::div($section['summaryhtml'], 'aicc-material-section__summary');
        }
        if (!empty($section['items'])) {
            $html .= local_tm_certification_render_items($section['items']);
        }
        $html .= html_writer::end_div();
    }
    return $html;
}

/**
 * @param array $items
 * @return string
 */
function local_tm_certification_render_items(array $items): string {
    $html = html_writer::start_tag('ul', ['class' => 'aicc-material-list']);
    foreach ($items as $item) {
        $html .= html_writer::start_tag('li', ['class' => 'aicc-material-item']);
        $html .= html_writer::start_div('aicc-material-item__main');
        if ($item['mod'] !== 'label') {
            $kindkey = 'materials_type_' . $item['kind'];
            if (get_string_manager()->string_exists($kindkey, 'local_tm_certification')) {
                $html .= html_writer::span(
                    get_string($kindkey, 'local_tm_certification'),
                    'aicc-material-kind'
                );
            }
            $html .= html_writer::span(s($item['name']), 'aicc-material-name');
        }
        $html .= html_writer::end_div();
        if (!empty($item['introhtml'])) {
            $html .= html_writer::div($item['introhtml'], $item['mod'] === 'label' ? 'aicc-material-label' : 'aicc-material-item__intro');
        }
        if (!empty($item['modified'])) {
            $html .= html_writer::span(
                get_string('materials_updated', 'local_tm_certification', userdate((int)$item['modified'])),
                'aicc-material-item__when'
            );
        }
        if ($item['mod'] === 'label') {
            $html .= html_writer::end_tag('li');
            continue;
        }
        if ($item['mod'] === 'url') {
            if ($item['url'] !== '') {
                $html .= html_writer::link($item['url'], get_string('materials_action_open', 'local_tm_certification'), [
                    'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm',
                    'target' => '_blank',
                    'rel' => 'noopener noreferrer',
                ]);
            }
        } else if ($item['mod'] === 'folder') {
            $html .= local_tm_certification_render_folder((int)$item['cmid'], $item['files']);
        } else {
            $html .= local_tm_certification_render_file_actions((int)$item['cmid'], $item['files']);
        }
        $html .= html_writer::end_tag('li');
    }
    $html .= html_writer::end_tag('ul');
    return $html;
}

/**
 * @param int $cmid
 * @param array $files
 * @return string
 */
function local_tm_certification_render_file_actions(int $cmid, array $files): string {
    if (empty($files)) {
        return html_writer::div(s(get_string('materials_folder_empty', 'local_tm_certification')), 'aicc-material-lock');
    }
    $html = html_writer::start_div('aicc-material-actions');
    foreach ($files as $file) {
        $html .= local_tm_certification_render_one_file($cmid, $file);
    }
    $html .= html_writer::end_div();
    return $html;
}

/**
 * @param int $cmid
 * @param array $files
 * @return string
 */
function local_tm_certification_render_folder(int $cmid, array $files): string {
    if (empty($files)) {
        return html_writer::div(s(get_string('materials_folder_empty', 'local_tm_certification')), 'aicc-material-lock');
    }
    $tree = ['dirs' => [], 'files' => []];
    foreach ($files as $file) {
        $path = trim((string)$file['filepath'], '/');
        $parts = $path === '' ? [] : explode('/', $path);
        $cursor = &$tree;
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                continue;
            }
            if (!isset($cursor['dirs'][$part])) {
                $cursor['dirs'][$part] = ['dirs' => [], 'files' => []];
            }
            $cursor = &$cursor['dirs'][$part];
        }
        $cursor['files'][] = $file;
        unset($cursor);
    }
    return local_tm_certification_render_tree($cmid, $tree);
}

/**
 * @param int $cmid
 * @param array $node
 * @return string
 */
function local_tm_certification_render_tree(int $cmid, array $node): string {
    $html = html_writer::start_tag('ul', ['class' => 'aicc-folder']);
    if (!empty($node['dirs'])) {
        ksort($node['dirs']);
        foreach ($node['dirs'] as $name => $child) {
            $html .= html_writer::start_tag('li', ['class' => 'aicc-folder__dir']);
            $html .= html_writer::span(s($name), 'aicc-folder__label');
            $html .= local_tm_certification_render_tree($cmid, $child);
            $html .= html_writer::end_tag('li');
        }
    }
    if (!empty($node['files'])) {
        foreach ($node['files'] as $file) {
            $html .= html_writer::start_tag('li', ['class' => 'aicc-folder__file']);
            $html .= html_writer::span(s($file['filename']), 'aicc-material-name');
            $html .= local_tm_certification_render_one_file($cmid, $file);
            $html .= html_writer::end_tag('li');
        }
    }
    $html .= html_writer::end_tag('ul');
    return $html;
}

/**
 * @param int $cmid
 * @param array $file
 * @return string
 */
function local_tm_certification_render_one_file(int $cmid, array $file): string {
    $html = '';
    $download = material_catalog::file_url($cmid, $file['filepath'], $file['filename'], true);
    if (!empty($file['preview'])) {
        $preview = material_catalog::file_url($cmid, $file['filepath'], $file['filename'], false);
        if ($file['kind'] === 'image') {
            $html .= html_writer::empty_tag('img', [
                'src' => $preview->out(false),
                'alt' => $file['filename'],
                'class' => 'aicc-material-preview',
            ]);
        } else if ($file['kind'] === 'video') {
            $html .= html_writer::tag('video', '', [
                'controls' => 'controls',
                'preload' => 'metadata',
                'class' => 'aicc-material-preview',
                'src' => $preview->out(false),
            ]);
        } else {
            $html .= html_writer::link(
                $preview,
                get_string('materials_action_preview', 'local_tm_certification'),
                ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm', 'target' => '_blank', 'rel' => 'noopener']
            );
        }
    }
    $html .= html_writer::link(
        $download,
        get_string('materials_action_download', 'local_tm_certification'),
        ['class' => 'aicc-btn aicc-btn--primary aicc-btn--sm']
    );
    return html_writer::div($html, 'aicc-material-actions');
}
