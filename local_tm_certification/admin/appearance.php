<?php
/**
 * AICC appearance / Design System admin (plugin-scoped settings).
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/appearance_manager.php');

use local_tm_certification\appearance_manager;
use local_tm_certification\permissions_manager;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);

if (!permissions_manager::user_can_manage() && !has_capability('moodle/site:config', $context)) {
    throw new required_capability_exception($context, 'local/tm_certification:manage', 'nopermissions', '');
}

$PAGE->set_url(new moodle_url('/local/tm_certification/admin/appearance.php'));
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('appearance_page_title', 'local_tm_certification'));
$PAGE->set_heading(get_string('appearance_page_title', 'local_tm_certification'));
$PAGE->requires->js(new moodle_url('/local/tm_certification/javascript/appearance_admin.js'));

$action = optional_param('action', '', PARAM_ALPHA);
$notice = '';
$noticetype = 'success';
$settings = appearance_manager::get_settings();

if ($action !== '' && confirm_sesskey()) {
    if ($action === 'apply') {
        $input = [
            'font_zh' => optional_param('font_zh', '', PARAM_TEXT),
            'font_en' => optional_param('font_en', '', PARAM_TEXT),
            'font_num' => optional_param('font_num', '', PARAM_TEXT),
            'font_mono' => optional_param('font_mono', '', PARAM_TEXT),
            'font_size_base' => optional_param('font_size_base', 16, PARAM_INT),
            'font_weight_body' => optional_param('font_weight_body', 400, PARAM_INT),
            'font_weight_bold' => optional_param('font_weight_bold', 700, PARAM_INT),
            'color_primary' => optional_param('color_primary', '', PARAM_TEXT),
            'color_primary_mid' => optional_param('color_primary_mid', '', PARAM_TEXT),
            'color_accent' => optional_param('color_accent', '', PARAM_TEXT),
            'color_frame' => optional_param('color_frame', '', PARAM_TEXT),
            'color_work' => optional_param('color_work', '', PARAM_TEXT),
            'color_ink' => optional_param('color_ink', '', PARAM_TEXT),
            'color_muted' => optional_param('color_muted', '', PARAM_TEXT),
            'sidebar_width' => optional_param('sidebar_width', 248, PARAM_INT),
            'sidebar_collapsed_default' => optional_param('sidebar_collapsed_default', 0, PARAM_INT),
            'content_max_width' => optional_param('content_max_width', 0, PARAM_INT),
            'radius' => optional_param('radius', 10, PARAM_INT),
            'shadow' => optional_param('shadow', 'medium', PARAM_ALPHA),
            'density' => optional_param('density', 'comfortable', PARAM_ALPHA),
            'motion_enabled' => optional_param('motion_enabled', 0, PARAM_INT),
            'motion_ms' => optional_param('motion_ms', 320, PARAM_INT),
            'brand_mark' => optional_param('brand_mark', '', PARAM_TEXT),
            'brand_sub' => optional_param('brand_sub', '', PARAM_TEXT),
            'brand_eyebrow' => optional_param('brand_eyebrow', '', PARAM_TEXT),
            'logo_dataurl' => '',
        ];
        $result = appearance_manager::save_settings($input);
        $settings = $result['settings'];
        if ($result['ok']) {
            $notice = get_string('appearance_saved', 'local_tm_certification');
        } else {
            $notice = get_string('appearance_save_invalid', 'local_tm_certification');
            $noticetype = 'warning';
        }
    } else if ($action === 'reset') {
        $settings = appearance_manager::reset_to_defaults();
        $notice = get_string('appearance_reset_done', 'local_tm_certification');
    } else if ($action === 'undo') {
        $undone = appearance_manager::restore_previous();
        if ($undone['ok']) {
            $settings = $undone['settings'];
            $notice = get_string('appearance_undo_done', 'local_tm_certification');
        } else {
            $notice = get_string('appearance_undo_empty', 'local_tm_certification');
            $noticetype = 'warning';
        }
    }
}

$dashurl = new moodle_url('/local/tm_certification/index.php');
$hasprev = appearance_manager::get_previous_settings() !== null;

echo $OUTPUT->header();
echo html_writer::start_div('aicc-scope aicc-appearance-admin');

echo html_writer::tag('h2', get_string('appearance_page_title', 'local_tm_certification'));
echo html_writer::div(get_string('appearance_page_intro', 'local_tm_certification'), 'aicc-alert aicc-alert--info');

if ($notice !== '') {
    echo $OUTPUT->notification($notice, $noticetype);
}

echo html_writer::start_div('aicc-appearance-layout');

// ——— Form ———
echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => (new moodle_url('/local/tm_certification/admin/appearance.php'))->out(false),
    'class' => 'aicc-appearance-form',
    'id' => 'aicc-appearance-form',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'apply', 'id' => 'aicc-appearance-action']);

$field = static function(string $name, string $label, string $type, $value, array $attrs = []) {
    $id = 'ap_' . $name;
    $html = html_writer::start_div('aicc-appearance-field');
    $html .= html_writer::tag('label', s($label), ['for' => $id]);
    $a = array_merge(['type' => $type, 'name' => $name, 'id' => $id, 'value' => $value, 'class' => 'aicc-appearance-input'], $attrs);
    $html .= html_writer::empty_tag('input', $a);
    $html .= html_writer::end_div();
    return $html;
};

echo html_writer::start_div('aicc-form-section');
echo html_writer::div(get_string('appearance_section_brand', 'local_tm_certification'), 'aicc-form-section__title');
echo $field('brand_mark', get_string('appearance_brand_mark', 'local_tm_certification'), 'text', $settings['brand_mark'], ['maxlength' => 40]);
echo $field('brand_sub', get_string('appearance_brand_sub', 'local_tm_certification'), 'text', $settings['brand_sub'], ['maxlength' => 80]);
echo $field('brand_eyebrow', get_string('appearance_brand_eyebrow', 'local_tm_certification'), 'text', $settings['brand_eyebrow'], ['maxlength' => 80]);
echo html_writer::end_div();

echo html_writer::start_div('aicc-form-section');
echo html_writer::div(get_string('appearance_section_fonts', 'local_tm_certification'), 'aicc-form-section__title');
echo $field('font_zh', get_string('appearance_font_zh', 'local_tm_certification'), 'text', $settings['font_zh']);
echo $field('font_en', get_string('appearance_font_en', 'local_tm_certification'), 'text', $settings['font_en']);
echo $field('font_num', get_string('appearance_font_num', 'local_tm_certification'), 'text', $settings['font_num']);
echo $field('font_mono', get_string('appearance_font_mono', 'local_tm_certification'), 'text', $settings['font_mono']);
echo $field('font_size_base', get_string('appearance_font_size', 'local_tm_certification'), 'number', $settings['font_size_base'], ['min' => 12, 'max' => 22]);
echo $field('font_weight_body', get_string('appearance_font_weight_body', 'local_tm_certification'), 'number', $settings['font_weight_body'], ['min' => 300, 'max' => 800, 'step' => 100]);
echo $field('font_weight_bold', get_string('appearance_font_weight_bold', 'local_tm_certification'), 'number', $settings['font_weight_bold'], ['min' => 300, 'max' => 800, 'step' => 100]);
echo html_writer::end_div();

echo html_writer::start_div('aicc-form-section');
echo html_writer::div(get_string('appearance_section_colors', 'local_tm_certification'), 'aicc-form-section__title');
foreach ([
    'color_primary' => 'appearance_color_primary',
    'color_primary_mid' => 'appearance_color_primary_mid',
    'color_accent' => 'appearance_color_accent',
    'color_frame' => 'appearance_color_frame',
    'color_work' => 'appearance_color_work',
    'color_ink' => 'appearance_color_ink',
    'color_muted' => 'appearance_color_muted',
] as $ck => $lk) {
    echo $field($ck, get_string($lk, 'local_tm_certification'), 'color', $settings[$ck]);
}
echo html_writer::end_div();

echo html_writer::start_div('aicc-form-section');
echo html_writer::div(get_string('appearance_section_layout', 'local_tm_certification'), 'aicc-form-section__title');
echo $field('sidebar_width', get_string('appearance_sidebar_width', 'local_tm_certification'), 'number', $settings['sidebar_width'], ['min' => 200, 'max' => 320]);
echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('appearance_sidebar_collapsed', 'local_tm_certification'), ['for' => 'ap_sidebar_collapsed_default']);
echo html_writer::checkbox('sidebar_collapsed_default', 1, !empty($settings['sidebar_collapsed_default']), '', ['id' => 'ap_sidebar_collapsed_default']);
echo html_writer::end_div();
echo $field('content_max_width', get_string('appearance_content_max', 'local_tm_certification'), 'number', $settings['content_max_width'], ['min' => 0, 'max' => 1600]);
echo $field('radius', get_string('appearance_radius', 'local_tm_certification'), 'number', $settings['radius'], ['min' => 0, 'max' => 20]);

echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('appearance_shadow', 'local_tm_certification'), ['for' => 'ap_shadow']);
echo html_writer::select(
    ['none' => get_string('appearance_shadow_none', 'local_tm_certification'),
        'soft' => get_string('appearance_shadow_soft', 'local_tm_certification'),
        'medium' => get_string('appearance_shadow_medium', 'local_tm_certification')],
    'shadow',
    $settings['shadow'],
    ['' => ''],
    ['id' => 'ap_shadow']
);
echo html_writer::end_div();

echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('appearance_density', 'local_tm_certification'), ['for' => 'ap_density']);
echo html_writer::select(
    ['comfortable' => get_string('appearance_density_comfortable', 'local_tm_certification'),
        'compact' => get_string('appearance_density_compact', 'local_tm_certification')],
    'density',
    $settings['density'],
    ['' => ''],
    ['id' => 'ap_density']
);
echo html_writer::end_div();

echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('appearance_motion', 'local_tm_certification'), ['for' => 'ap_motion_enabled']);
echo html_writer::checkbox('motion_enabled', 1, !empty($settings['motion_enabled']), '', ['id' => 'ap_motion_enabled']);
echo html_writer::end_div();
echo $field('motion_ms', get_string('appearance_motion_ms', 'local_tm_certification'), 'number', $settings['motion_ms'], ['min' => 0, 'max' => 800]);
echo html_writer::end_div();

echo html_writer::start_div('aicc-form-actions');
echo html_writer::tag('button', get_string('appearance_btn_apply', 'local_tm_certification'), [
    'type' => 'submit',
    'class' => 'aicc-btn aicc-btn--primary',
    'id' => 'aicc-appearance-apply',
]);
echo html_writer::end_div();
echo html_writer::end_tag('form');

// Separate reset / undo forms (explicit confirm).
echo html_writer::start_div('aicc-form-actions');
echo html_writer::start_tag('form', ['method' => 'post', 'style' => 'display:inline']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'reset']);
echo html_writer::tag('button', get_string('appearance_btn_reset', 'local_tm_certification'), [
    'type' => 'submit',
    'class' => 'aicc-btn aicc-btn--warn',
    'onclick' => 'return confirm(' . json_encode(get_string('appearance_reset_confirm', 'local_tm_certification')) . ');',
]);
echo html_writer::end_tag('form');

if ($hasprev) {
    echo html_writer::start_tag('form', ['method' => 'post', 'style' => 'display:inline']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'undo']);
    echo html_writer::tag('button', get_string('appearance_btn_undo', 'local_tm_certification'), [
        'type' => 'submit',
        'class' => 'aicc-btn aicc-btn--ghost',
    ]);
    echo html_writer::end_tag('form');
}
echo html_writer::link($dashurl, get_string('appearance_open_dashboard', 'local_tm_certification'), [
    'class' => 'aicc-btn aicc-btn--ghost',
    'target' => '_blank',
]);
echo html_writer::end_div();

// ——— Live preview ———
echo html_writer::start_div('aicc-appearance-preview-wrap');
echo html_writer::div(get_string('appearance_preview_title', 'local_tm_certification'), 'aicc-form-section__title');
echo html_writer::div(get_string('appearance_preview_hint', 'local_tm_certification'), 'aicc-alert aicc-alert--info');
echo html_writer::start_div('aicc-shell aicc-shell--home aicc-appearance-preview', ['id' => 'aicc-appearance-preview']);
echo html_writer::start_div('aicc-shell__nav');
echo html_writer::div(s($settings['brand_mark']), 'aicc-shell__mark', ['id' => 'pv-mark']);
echo html_writer::div(s($settings['brand_sub']), 'aicc-shell__mark-sub', ['id' => 'pv-sub']);
echo html_writer::end_div();
echo html_writer::start_div('aicc-shell__main');
echo html_writer::start_div('aicc-shell__top');
echo html_writer::div(s($settings['brand_eyebrow']), 'aicc-shell__eyebrow', ['id' => 'pv-eyebrow']);
echo html_writer::tag('div', get_string('dash_product_title', 'local_tm_certification'), ['class' => 'aicc-shell__title']);
echo html_writer::end_div();
echo html_writer::start_div('aicc-shell__work');
echo html_writer::start_div('aicc-kpis');
echo html_writer::div(html_writer::div('3', 'n') . html_writer::div(get_string('dash_kpi_pending', 'local_tm_certification'), 'l'), 'aicc-kpi');
echo html_writer::div(html_writer::div('5', 'n') . html_writer::div(get_string('dash_kpi_open', 'local_tm_certification'), 'l'), 'aicc-kpi');
echo html_writer::div(html_writer::div('12', 'n') . html_writer::div(get_string('dash_kpi_week', 'local_tm_certification'), 'l'), 'aicc-kpi');
echo html_writer::end_div();
echo html_writer::div(
    html_writer::tag('button', get_string('appearance_btn_apply', 'local_tm_certification'), ['type' => 'button', 'class' => 'aicc-btn aicc-btn--primary aicc-btn--sm'])
    . ' '
    . html_writer::tag('button', get_string('nav_dashboard', 'local_tm_certification'), ['type' => 'button', 'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']),
    'aicc-actions'
);
echo html_writer::end_div();
echo html_writer::end_div();
echo html_writer::end_div();
echo html_writer::end_div();

echo html_writer::end_div(); // layout
echo html_writer::end_div(); // scope

echo html_writer::tag('style', '
.aicc-appearance-admin{max-width:1100px}
.aicc-appearance-layout{display:grid;grid-template-columns:minmax(0,1fr) minmax(280px,.9fr);gap:18px;align-items:start}
.aicc-appearance-field{margin-bottom:10px}
.aicc-appearance-field label{display:block;font-size:.82rem;font-weight:700;margin-bottom:4px;color:var(--aicc-muted,#4f646e)}
.aicc-appearance-input, .aicc-appearance-field select, .aicc-appearance-field input[type=color]{min-height:36px;width:100%;max-width:320px;padding:0 10px;border:1px solid #c2d0d7;border-radius:8px}
.aicc-appearance-preview{min-height:280px;max-width:100%}
.aicc-appearance-preview .aicc-shell__nav{min-height:280px;padding:14px}
@media(max-width:960px){.aicc-appearance-layout{grid-template-columns:1fr}}
');

echo $OUTPUT->footer();
