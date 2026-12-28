<?php
/**
 * Full-size instructor certificate editor.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');
require_once(__DIR__ . '/../classes/session_manager.php');
require_once(__DIR__ . '/../classes/instructor_certificate_engine.php');

use local_tm_certification\dashboard_helper;
use local_tm_certification\instructor_certificate_engine;
use local_tm_certification\permissions_manager;
use local_tm_certification\session_manager;

require_login();
if (!permissions_manager::user_can_manage()) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$level = optional_param('level', 'basic', PARAM_ALPHANUMEXT);
if (!array_key_exists($level, session_manager::level_options())) {
    $level = 'basic';
}

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/instructor_cert_editor.php', ['level' => $level]));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('instructor_cert_editor_title', 'local_tm_certification'));
$PAGE->set_heading(get_string('instructor_cert_editor_title', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();
$PAGE->requires->js(dashboard_helper::asset_url('/local/tm_certification/javascript/instructor_cert_editor.js'));

if (optional_param('savetemplate', 0, PARAM_INT) && confirm_sesskey()) {
    $fields = [];
    foreach (instructor_certificate_engine::field_keys() as $key) {
        $fields[] = [
            'key' => $key,
            'x' => optional_param('x_' . $key, 20, PARAM_FLOAT),
            'y' => optional_param('y_' . $key, 20, PARAM_FLOAT),
            'font' => optional_param('font_' . $key, 'notosanstc', PARAM_ALPHANUMEXT),
            'size' => optional_param('size_' . $key, 12, PARAM_INT),
            'color' => optional_param('color_' . $key, '#12343d', PARAM_TEXT),
            'align' => optional_param('align_' . $key, 'L', PARAM_ALPHA),
            'visible' => optional_param('visible_' . $key, 0, PARAM_INT) ? 1 : 0,
        ];
    }
    instructor_certificate_engine::save_template($level, $fields, null, (int)$USER->id);
    redirect($PAGE->url, get_string('instructor_cert_template_saved', 'local_tm_certification'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

$fields = instructor_certificate_engine::template_fields($level);
$fonts = instructor_certificate_engine::font_options();
$metrics = instructor_certificate_engine::font_metrics_map();
$bgurl = instructor_certificate_engine::background_url($level);
$previewvalues = instructor_certificate_engine::preview_values($level);
$back = new moodle_url('/local/tm_certification/admin/instructor_certs.php', ['level' => $level]);
$pdf = new moodle_url('/local/tm_certification/instructor_cert.php', ['level' => $level, 'preview' => 1]);

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('instructor_cert_editor_title', 'local_tm_certification'),
    get_string('instructor_cert_editor_hint', 'local_tm_certification'),
    'instructor_certs'
);

echo html_writer::start_div('aicc-panel aicc-icert-editor-page');
echo html_writer::div(
    html_writer::link($back, get_string('instructor_cert_back_template', 'local_tm_certification'), [
        'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm',
    ]) . ' ' .
    html_writer::link($pdf, get_string('instructor_cert_view_pdf', 'local_tm_certification'), [
        'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm',
        'target' => '_blank',
    ]),
    'aicc-page-actions'
);

echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => $PAGE->url->out(false),
    'id' => 'aicc-icert-form',
    'class' => 'aicc-icert-editor',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'savetemplate', 'value' => 1]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'level', 'value' => $level]);

echo html_writer::start_div('aicc-icert-chips', ['id' => 'aicc-icert-chips']);
foreach ($fields as $field) {
    $key = $field['key'];
    echo html_writer::tag('button', get_string('instructor_cert_field_' . $key, 'local_tm_certification'), [
        'type' => 'button',
        'class' => 'aicc-btn aicc-btn--sm aicc-btn--ghost aicc-icert-chip',
        'data-key' => $key,
    ]);
}
echo html_writer::end_div();

$stageattrs = [
    'id' => 'aicc-icert-stage',
    'class' => 'aicc-icert-stage',
    'data-page-width' => instructor_certificate_engine::PAGE_WIDTH,
    'data-page-height' => instructor_certificate_engine::PAGE_HEIGHT,
    'data-cell-pad' => instructor_certificate_engine::CELL_PAD,
    'data-cell-min-height' => instructor_certificate_engine::CELL_MIN_HEIGHT,
    'data-cell-height-ratio' => instructor_certificate_engine::CELL_HEIGHT_RATIO,
    'data-font-metrics' => json_encode($metrics),
];
if ($bgurl) {
    $stageattrs['style'] = 'background-image:url(' . s($bgurl->out(false)) . ');';
}
echo html_writer::start_div('aicc-icert-stage-scroll');
echo html_writer::start_div('', $stageattrs);
foreach ($fields as $field) {
    $key = $field['key'];
    $text = $previewvalues[$key] ?? $key;
    $metric = $metrics[$field['font']] ?? ['ascent' => 760, 'descent' => 240];
    $style = 'left:0;top:0;color:' . s($field['color']) . ';font-size:' . ((int)$field['size']) . 'pt;'
        . 'font-family:' . instructor_certificate_engine::font_css_family((string)$field['font']) . ';'
        . (instructor_certificate_engine::font_is_bold((string)$field['font']) ? 'font-weight:700;' : 'font-weight:400;');
    echo html_writer::div(s($text), 'aicc-icert-field' . (empty($field['visible']) ? ' is-hidden' : ''), [
        'id' => 'aicc-icert-field-' . $key,
        'data-key' => $key,
        'data-x' => $field['x'],
        'data-y' => $field['y'],
        'data-align' => $field['align'],
        'data-size' => (int)$field['size'],
        'data-font' => $field['font'],
        'data-ascent' => $metric['ascent'],
        'data-descent' => $metric['descent'],
        'data-visible' => empty($field['visible']) ? '0' : '1',
        'tabindex' => '0',
        'role' => 'button',
        'aria-label' => get_string('instructor_cert_field_' . $key, 'local_tm_certification'),
        'style' => $style,
    ]);
}
echo html_writer::end_div();
echo html_writer::end_div();

echo html_writer::start_div('aicc-icert-dock', ['id' => 'aicc-icert-dock', 'hidden' => 'hidden']);
echo html_writer::div(get_string('instructor_cert_dock_hint', 'local_tm_certification'), 'aicc-icert-dock__hint');
foreach ($fields as $field) {
    $key = $field['key'];
    $fieldlabel = get_string('instructor_cert_field_' . $key, 'local_tm_certification');
    echo html_writer::start_div('aicc-icert-card', ['data-key' => $key, 'id' => 'aicc-icert-card-' . $key]);
    echo html_writer::start_div('aicc-icert-card__head');
    echo html_writer::tag('strong', s($fieldlabel));
    echo html_writer::start_tag('label', ['class' => 'aicc-icert-visible', 'for' => 'id_visible_' . $key]);
    echo html_writer::empty_tag('input', [
        'type' => 'checkbox',
        'name' => 'visible_' . $key,
        'id' => 'id_visible_' . $key,
        'value' => 1,
        'checked' => empty($field['visible']) ? null : 'checked',
        'data-visible-for' => $key,
    ]);
    echo ' ' . get_string('instructor_cert_show_field', 'local_tm_certification');
    echo html_writer::end_tag('label');
    echo html_writer::end_div();

    echo html_writer::start_div('aicc-icert-grid');
    echo html_writer::start_div();
    echo html_writer::tag('label', 'X', ['for' => 'id_x_' . $key]);
    echo html_writer::empty_tag('input', [
        'type' => 'number', 'step' => '0.1', 'name' => 'x_' . $key, 'id' => 'id_x_' . $key,
        'value' => $field['x'], 'class' => 'form-control', 'data-sync' => 'x',
    ]);
    echo html_writer::end_div();
    echo html_writer::start_div();
    echo html_writer::tag('label', 'Y', ['for' => 'id_y_' . $key]);
    echo html_writer::empty_tag('input', [
        'type' => 'number', 'step' => '0.1', 'name' => 'y_' . $key, 'id' => 'id_y_' . $key,
        'value' => $field['y'], 'class' => 'form-control', 'data-sync' => 'y',
    ]);
    echo html_writer::end_div();
    echo html_writer::start_div();
    echo html_writer::tag('label', get_string('instructor_cert_font', 'local_tm_certification'), ['for' => 'id_font_' . $key]);
    echo html_writer::select($fonts, 'font_' . $key, $field['font'], false, [
        'class' => 'custom-select', 'id' => 'id_font_' . $key, 'data-sync' => 'font',
    ]);
    echo html_writer::end_div();
    echo html_writer::start_div();
    echo html_writer::tag('label', get_string('instructor_cert_size', 'local_tm_certification'), ['for' => 'id_size_' . $key]);
    echo html_writer::empty_tag('input', [
        'type' => 'number', 'name' => 'size_' . $key, 'id' => 'id_size_' . $key,
        'value' => $field['size'], 'min' => 6, 'max' => 72, 'class' => 'form-control', 'data-sync' => 'size',
    ]);
    echo html_writer::end_div();
    echo html_writer::start_div();
    echo html_writer::tag('label', get_string('instructor_cert_color', 'local_tm_certification'), ['for' => 'id_color_' . $key]);
    echo html_writer::empty_tag('input', [
        'type' => 'color', 'name' => 'color_' . $key, 'id' => 'id_color_' . $key,
        'value' => $field['color'], 'data-sync' => 'color',
    ]);
    echo html_writer::end_div();
    echo html_writer::start_div();
    echo html_writer::tag('label', get_string('instructor_cert_align', 'local_tm_certification'), ['for' => 'id_align_' . $key]);
    echo html_writer::select([
        'L' => get_string('instructor_cert_align_l', 'local_tm_certification'),
        'C' => get_string('instructor_cert_align_c', 'local_tm_certification'),
        'R' => get_string('instructor_cert_align_r', 'local_tm_certification'),
    ], 'align_' . $key, $field['align'], false, [
        'class' => 'custom-select', 'id' => 'id_align_' . $key, 'data-sync' => 'align',
    ]);
    echo html_writer::end_div();
    echo html_writer::end_div();
    echo html_writer::end_div();
}
echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'class' => 'aicc-btn aicc-btn--primary',
    'value' => get_string('savechanges'),
]);
echo html_writer::end_div();
echo html_writer::end_tag('form');
echo html_writer::end_div();

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
