<?php
/**
 * AICC appearance / Design System admin (plugin-scoped settings).
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/appearance_manager.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');
require_once(__DIR__ . '/../classes/login_page_manager.php');
require_once(__DIR__ . '/../classes/login_view.php');
require_once(__DIR__ . '/../classes/account_query_service.php');

use local_tm_certification\account_query_service;
use local_tm_certification\appearance_manager;
use local_tm_certification\dashboard_helper;
use local_tm_certification\login_page_manager;
use local_tm_certification\login_view;
use local_tm_certification\permissions_manager;

require_login();
$context = context_system::instance();
$PAGE->set_context($context);

if (!permissions_manager::user_can_manage() && !has_capability('moodle/site:config', $context)) {
    throw new required_capability_exception($context, 'local/tm_certification:manage', 'nopermissions', '');
}

$PAGE->set_url(new moodle_url('/local/tm_certification/admin/appearance.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('appearance_page_title', 'local_tm_certification'));
$PAGE->set_heading(get_string('appearance_page_title', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();
$PAGE->requires->css(new moodle_url('/local/tm_certification/styles/appearance_admin.css'));
$PAGE->requires->css(new moodle_url('/local/tm_certification/styles/login.css'));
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
            'motion_ms' => optional_param('motion_ms', 280, PARAM_INT),
            'brand_mark' => optional_param('brand_mark', '', PARAM_TEXT),
            'brand_sub' => optional_param('brand_sub', '', PARAM_TEXT),
            'brand_eyebrow' => optional_param('brand_eyebrow', '', PARAM_TEXT),
            'logo_dataurl' => optional_param('logo_dataurl', '', PARAM_RAW),
            'logo_clear' => optional_param('logo_clear', 0, PARAM_INT),
            'dash_certs_enabled' => optional_param('dash_certs_enabled', 0, PARAM_INT),
            'dash_certs_thumb_width' => optional_param('dash_certs_thumb_width', 220, PARAM_INT),
            'login_footer_text' => optional_param('login_footer_text', '', PARAM_TEXT),
            'login_privacy_url' => optional_param('login_privacy_url', '', PARAM_RAW_TRIMMED),
            'login_contact_url' => optional_param('login_contact_url', '', PARAM_RAW_TRIMMED),
            'login_bg_dataurl' => optional_param('login_bg_dataurl', '', PARAM_RAW),
            'login_logo_dataurl' => optional_param('login_logo_dataurl', '', PARAM_RAW),
            'login_logo_clear' => optional_param('login_logo_clear', 0, PARAM_INT),
            'login_logo_tm_dataurl' => optional_param('login_logo_tm_dataurl', '', PARAM_RAW),
            'login_logo_tm_clear' => optional_param('login_logo_tm_clear', 0, PARAM_INT),
            'login_bg_clear' => optional_param('login_bg_clear', 0, PARAM_INT),
            'favicon_clear' => optional_param('favicon_clear', 0, PARAM_INT),
            'login_logo_height' => optional_param('login_logo_height', 72, PARAM_INT),
            // F01: height is shared; mirror TC height for stored TM key compatibility.
            'login_logo_tm_height' => optional_param('login_logo_height', 72, PARAM_INT),
            'login_bg_size' => optional_param('login_bg_size', 'cover', PARAM_ALPHA),
            'login_bg_position' => optional_param('login_bg_position', 'center', PARAM_ALPHA),
            'login_bg_overlay' => optional_param('login_bg_overlay', 45, PARAM_INT),
            'login_bg_color' => optional_param('login_bg_color', '', PARAM_TEXT),
            'login_bg_gradient_to' => optional_param('login_bg_gradient_to', '', PARAM_TEXT),
            'login_brand_mark' => optional_param('login_brand_mark', '', PARAM_TEXT),
            'login_brand_sub' => optional_param('login_brand_sub', '', PARAM_TEXT),
            'login_brand_eyebrow' => optional_param('login_brand_eyebrow', '', PARAM_TEXT),
            'login_heading' => optional_param('login_heading', '', PARAM_TEXT),
            'login_card_align' => optional_param('login_card_align', 'center', PARAM_ALPHA),
            'login_card_width' => optional_param('login_card_width', 400, PARAM_INT),
            'login_card_radius' => optional_param('login_card_radius', 12, PARAM_INT),
            'login_card_shadow' => optional_param('login_card_shadow', 'medium', PARAM_ALPHA),
            'login_card_bg' => optional_param('login_card_bg', '', PARAM_TEXT),
            'login_motion_enabled' => optional_param('login_motion_enabled', 0, PARAM_INT),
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
    } else if ($action === 'enablelogin') {
        $en = login_page_manager::enable();
        $notice = get_string('aicc_login_enabled_ok', 'local_tm_certification');
        if (!$en['ok']) {
            $notice = $en['detail'];
            $noticetype = 'warning';
        }
    } else if ($action === 'disablelogin') {
        login_page_manager::disable();
        $notice = get_string('aicc_login_disabled_ok', 'local_tm_certification');
    }
}

$loginstatus = login_page_manager::status();

$hasprev = appearance_manager::get_previous_settings() !== null;
$fontcatalog = appearance_manager::font_catalog_for_js();
$resetconfirm = get_string('appearance_reset_confirm', 'local_tm_certification');

/**
 * Select field helper.
 *
 * @param string $name
 * @param string $label
 * @param array $options
 * @param string $selected
 * @return string
 */
$selectfield = static function(string $name, string $label, array $options, string $selected): string {
    $id = 'ap_' . $name;
    $html = html_writer::start_div('aicc-appearance-field');
    $html .= html_writer::tag('label', s($label), ['for' => $id, 'class' => 'aicc-appearance-label']);
    $html .= html_writer::select($options, $name, $selected, false, [
        'id' => $id,
        'class' => 'aicc-appearance-input',
    ]);
    $html .= html_writer::end_div();
    return $html;
};

/**
 * Text / color input helper.
 *
 * @param string $name
 * @param string $label
 * @param string $type
 * @param mixed $value
 * @param array $attrs
 * @return string
 */
$textfield = static function(string $name, string $label, string $type, $value, array $attrs = []): string {
    $id = 'ap_' . $name;
    $html = html_writer::start_div('aicc-appearance-field');
    $html .= html_writer::tag('label', s($label), ['for' => $id, 'class' => 'aicc-appearance-label']);
    $a = array_merge([
        'type' => $type,
        'name' => $name,
        'id' => $id,
        'value' => $value,
        'class' => 'aicc-appearance-input',
    ], $attrs);
    $html .= html_writer::empty_tag('input', $a);
    $html .= html_writer::end_div();
    return $html;
};

/**
 * Range + number dual control (same name on number; range is JS-synced mirror).
 *
 * @param string $name
 * @param string $label
 * @param int $value
 * @param int $min
 * @param int $max
 * @param int $step
 * @return string
 */
$sliderfield = static function(string $name, string $label, int $value, int $min, int $max, int $step = 1): string {
    $id = 'ap_' . $name;
    $rid = $id . '_range';
    $html = html_writer::start_div('aicc-appearance-field', [
        'data-slider-field' => $name,
        'data-min' => $min,
        'data-max' => $max,
        'data-step' => $step,
    ]);
    $html .= html_writer::tag('label', s($label), ['for' => $id, 'class' => 'aicc-appearance-label']);
    $html .= html_writer::start_div('aicc-appearance-slider-row');
    $html .= html_writer::empty_tag('input', [
        'type' => 'range',
        'id' => $rid,
        'min' => $min,
        'max' => $max,
        'step' => $step,
        'value' => $value,
        'data-sync-for' => $id,
        'aria-label' => $label,
    ]);
    $html .= html_writer::empty_tag('input', [
        'type' => 'number',
        'name' => $name,
        'id' => $id,
        'min' => $min,
        'max' => $max,
        'step' => $step,
        'value' => $value,
        'data-sync-range' => $rid,
        'class' => 'aicc-appearance-input aicc-appearance-num',
    ]);
    $html .= html_writer::end_div();
    $html .= html_writer::end_div();
    return $html;
};

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('appearance_page_title', 'local_tm_certification'),
    get_string('appearance_page_intro', 'local_tm_certification'),
    'appearance'
);
if (has_capability('moodle/site:config', $context)) {
    echo html_writer::div(
        html_writer::link(
            new moodle_url('/local/tm_certification/admin/settings_center.php'),
            get_string('appearance_back_settings_center', 'local_tm_certification'),
            ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
        ),
        'aicc-page-actions'
    );
}
echo html_writer::start_div('aicc-scope aicc-appearance-admin', [
    'id' => 'aicc-appearance-admin',
    'data-font-catalog' => json_encode($fontcatalog),
    'data-saved' => json_encode($settings),
    'data-reset-confirm' => $resetconfirm,
]);

if ($notice !== '') {
    echo $OUTPUT->notification($notice, $noticetype);
}

echo html_writer::start_div('aicc-appearance-layout');

// ——— Left: settings ———
echo html_writer::start_div('aicc-appearance-pane--settings');

echo html_writer::start_div('aicc-appearance-toolbar', ['id' => 'aicc-appearance-toolbar']);
echo html_writer::span(get_string('appearance_unsaved', 'local_tm_certification'), 'aicc-appearance-dirty', [
    'id' => 'aicc-appearance-dirty',
]);
echo html_writer::tag('button', get_string('appearance_btn_apply', 'local_tm_certification'), [
    'type' => 'submit',
    'form' => 'aicc-appearance-form',
    'class' => 'aicc-btn aicc-btn--primary aicc-btn--sm',
    'id' => 'aicc-appearance-apply',
]);
echo html_writer::tag('button', get_string('appearance_btn_reset', 'local_tm_certification'), [
    'type' => 'submit',
    'form' => 'aicc-appearance-reset-form',
    'class' => 'aicc-btn aicc-btn--warn aicc-btn--sm',
    'id' => 'aicc-appearance-reset',
]);
if ($hasprev) {
    echo html_writer::tag('button', get_string('appearance_btn_undo', 'local_tm_certification'), [
        'type' => 'submit',
        'form' => 'aicc-appearance-undo-form',
        'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm',
        'id' => 'aicc-appearance-undo',
    ]);
}
echo html_writer::end_div();

// Hidden reset / undo forms (toolbar buttons target via form=).
echo html_writer::start_tag('form', [
    'method' => 'post',
    'id' => 'aicc-appearance-reset-form',
    'class' => 'aicc-appearance-aux-form',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'reset']);
echo html_writer::end_tag('form');

if ($hasprev) {
    echo html_writer::start_tag('form', [
        'method' => 'post',
        'id' => 'aicc-appearance-undo-form',
        'class' => 'aicc-appearance-aux-form',
    ]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'undo']);
    echo html_writer::end_tag('form');
}

echo html_writer::start_tag('form', [
    'method' => 'post',
    'id' => 'aicc-appearance-login-enable',
    'class' => 'aicc-appearance-aux-form',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'enablelogin']);
echo html_writer::end_tag('form');

echo html_writer::start_tag('form', [
    'method' => 'post',
    'id' => 'aicc-appearance-login-disable',
    'class' => 'aicc-appearance-aux-form',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'disablelogin']);
echo html_writer::end_tag('form');

echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => (new moodle_url('/local/tm_certification/admin/appearance.php'))->out(false),
    'class' => 'aicc-appearance-form',
    'id' => 'aicc-appearance-form',
    'enctype' => 'multipart/form-data',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'apply', 'id' => 'aicc-appearance-action']);
echo html_writer::empty_tag('input', [
    'type' => 'hidden',
    'name' => 'login_logo_dataurl',
    'id' => 'ap_login_logo_dataurl',
    'value' => '',
]);
echo html_writer::empty_tag('input', [
    'type' => 'hidden',
    'name' => 'login_logo_tm_dataurl',
    'id' => 'ap_login_logo_tm_dataurl',
    'value' => '',
]);
echo html_writer::empty_tag('input', [
    'type' => 'hidden',
    'name' => 'login_bg_dataurl',
    'id' => 'ap_login_bg_dataurl',
    'value' => '',
]);

$tabs = [
    'brand' => get_string('appearance_tab_brand', 'local_tm_certification'),
    'login' => get_string('appearance_tab_login', 'local_tm_certification'),
    'fonts' => get_string('appearance_tab_fonts', 'local_tm_certification'),
    'colors' => get_string('appearance_tab_colors', 'local_tm_certification'),
    'layout' => get_string('appearance_tab_layout', 'local_tm_certification'),
    'certs' => get_string('appearance_tab_certs', 'local_tm_certification'),
    'motion' => get_string('appearance_tab_motion', 'local_tm_certification'),
];
echo html_writer::start_div('aicc-appearance-tabs', ['role' => 'tablist']);
$first = true;
foreach ($tabs as $key => $label) {
    $cls = 'aicc-appearance-tab' . ($first ? ' is-active' : '');
    echo html_writer::tag('button', s($label), [
        'type' => 'button',
        'class' => $cls,
        'role' => 'tab',
        'data-tab' => $key,
        'aria-selected' => $first ? 'true' : 'false',
        'id' => 'ap-tab-' . $key,
    ]);
    $first = false;
}
echo html_writer::end_div();

// Tab: brand
echo html_writer::start_div('aicc-appearance-tabpanel is-active', [
    'data-tabpanel' => 'brand',
    'role' => 'tabpanel',
]);
echo $textfield('brand_mark', get_string('appearance_brand_mark', 'local_tm_certification'), 'text', $settings['brand_mark'], ['maxlength' => 40]);
echo $textfield('brand_sub', get_string('appearance_brand_sub', 'local_tm_certification'), 'text', $settings['brand_sub'], ['maxlength' => 80]);
echo $textfield('brand_eyebrow', get_string('appearance_brand_eyebrow', 'local_tm_certification'), 'text', $settings['brand_eyebrow'], ['maxlength' => 80]);
echo html_writer::tag('h3', get_string('appearance_favicon_heading', 'local_tm_certification'), [
    'class' => 'aicc-form-section__title',
]);
echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('appearance_favicon_file', 'local_tm_certification'), [
    'for' => 'ap_favicon_file',
    'class' => 'aicc-appearance-label',
]);
echo html_writer::empty_tag('input', [
    'type' => 'file',
    'name' => 'favicon_file',
    'id' => 'ap_favicon_file',
    'class' => 'aicc-appearance-input',
    'accept' => 'image/png,image/x-icon,image/vnd.microsoft.icon,.ico',
]);
echo html_writer::div(get_string('appearance_favicon_hint', 'local_tm_certification'), 'aicc-appearance-help');
$faviconurl = appearance_manager::favicon_url();
if ($faviconurl !== '') {
    echo html_writer::div(
        html_writer::empty_tag('img', [
            'src' => $faviconurl,
            'alt' => get_string('appearance_favicon_preview', 'local_tm_certification'),
            'width' => 32,
            'height' => 32,
            'class' => 'aicc-appearance-favicon-preview',
        ]),
        'aicc-appearance-favicon-preview-wrap'
    );
    echo html_writer::start_div('aicc-appearance-check');
    echo html_writer::checkbox('favicon_clear', 1, false, get_string('appearance_favicon_remove', 'local_tm_certification'), [
        'id' => 'ap_favicon_clear',
    ]);
    echo html_writer::end_div();
}
echo html_writer::end_div();
echo html_writer::end_div();

// Tab: fonts
echo html_writer::start_div('aicc-appearance-tabpanel', ['data-tabpanel' => 'fonts', 'role' => 'tabpanel']);
echo $selectfield('font_zh', get_string('appearance_font_zh', 'local_tm_certification'),
    appearance_manager::font_options_for_role('zh'), (string)$settings['font_zh']);
echo $selectfield('font_en', get_string('appearance_font_en', 'local_tm_certification'),
    appearance_manager::font_options_for_role('en'), (string)$settings['font_en']);
echo $selectfield('font_num', get_string('appearance_font_num', 'local_tm_certification'),
    appearance_manager::font_options_for_role('num'), (string)$settings['font_num']);
echo $selectfield('font_mono', get_string('appearance_font_mono', 'local_tm_certification'),
    appearance_manager::font_options_for_role('mono'), (string)$settings['font_mono']);
echo $sliderfield('font_size_base', get_string('appearance_font_size', 'local_tm_certification'),
    (int)$settings['font_size_base'], 12, 22, 1);
echo $sliderfield('font_weight_body', get_string('appearance_font_weight_body', 'local_tm_certification'),
    (int)$settings['font_weight_body'], 400, 700, 100);
echo $sliderfield('font_weight_bold', get_string('appearance_font_weight_bold', 'local_tm_certification'),
    (int)$settings['font_weight_bold'], 400, 700, 100);
echo html_writer::end_div();

// Tab: colors
echo html_writer::start_div('aicc-appearance-tabpanel', ['data-tabpanel' => 'colors', 'role' => 'tabpanel']);
foreach ([
    'color_primary' => 'appearance_color_primary',
    'color_primary_mid' => 'appearance_color_primary_mid',
    'color_accent' => 'appearance_color_accent',
    'color_frame' => 'appearance_color_frame',
    'color_work' => 'appearance_color_work',
    'color_ink' => 'appearance_color_ink',
    'color_muted' => 'appearance_color_muted',
] as $ck => $lk) {
    echo $textfield($ck, get_string($lk, 'local_tm_certification'), 'color', $settings[$ck]);
}
echo html_writer::end_div();

// Tab: layout
echo html_writer::start_div('aicc-appearance-tabpanel', ['data-tabpanel' => 'layout', 'role' => 'tabpanel']);
echo $sliderfield('sidebar_width', get_string('appearance_sidebar_width', 'local_tm_certification'),
    (int)$settings['sidebar_width'], 200, 320, 1);
echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('appearance_sidebar_collapsed', 'local_tm_certification'), [
    'for' => 'ap_sidebar_collapsed_default',
    'class' => 'aicc-appearance-label',
]);
echo html_writer::start_div('aicc-appearance-check');
echo html_writer::checkbox('sidebar_collapsed_default', 1, !empty($settings['sidebar_collapsed_default']), '', [
    'id' => 'ap_sidebar_collapsed_default',
]);
echo html_writer::end_div();
echo html_writer::end_div();
echo $sliderfield('content_max_width', get_string('appearance_content_max', 'local_tm_certification'),
    (int)$settings['content_max_width'], 0, 1600, 20);
echo $sliderfield('radius', get_string('appearance_radius', 'local_tm_certification'),
    (int)$settings['radius'], 0, 20, 1);
echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('appearance_shadow', 'local_tm_certification'), [
    'for' => 'ap_shadow',
    'class' => 'aicc-appearance-label',
]);
echo html_writer::select(
    [
        'none' => get_string('appearance_shadow_none', 'local_tm_certification'),
        'soft' => get_string('appearance_shadow_soft', 'local_tm_certification'),
        'medium' => get_string('appearance_shadow_medium', 'local_tm_certification'),
    ],
    'shadow',
    $settings['shadow'],
    false,
    ['id' => 'ap_shadow', 'class' => 'aicc-appearance-input']
);
echo html_writer::end_div();
echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('appearance_density', 'local_tm_certification'), [
    'for' => 'ap_density',
    'class' => 'aicc-appearance-label',
]);
echo html_writer::select(
    [
        'comfortable' => get_string('appearance_density_comfortable', 'local_tm_certification'),
        'compact' => get_string('appearance_density_compact', 'local_tm_certification'),
    ],
    'density',
    $settings['density'],
    false,
    ['id' => 'ap_density', 'class' => 'aicc-appearance-input']
);
echo html_writer::end_div();
echo html_writer::end_div();

// Tab: dashboard certificates gallery
echo html_writer::start_div('aicc-appearance-tabpanel', ['data-tabpanel' => 'certs', 'role' => 'tabpanel']);
echo html_writer::div(get_string('appearance_certs_hint', 'local_tm_certification'), 'aicc-alert aicc-alert--info');
echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('appearance_certs_enabled', 'local_tm_certification'), [
    'for' => 'ap_dash_certs_enabled',
    'class' => 'aicc-appearance-label',
]);
echo html_writer::start_div('aicc-appearance-check');
echo html_writer::checkbox('dash_certs_enabled', 1, !empty($settings['dash_certs_enabled']), '', [
    'id' => 'ap_dash_certs_enabled',
]);
echo html_writer::end_div();
echo html_writer::end_div();
echo $sliderfield('dash_certs_thumb_width', get_string('appearance_certs_thumb_width', 'local_tm_certification'),
    (int)$settings['dash_certs_thumb_width'], 120, 480, 10);
require_once(__DIR__ . '/../classes/certificate_thumbnail_service.php');
$raster = \local_tm_certification\certificate_thumbnail_service::rasterizer_status();
$rastermsg = !empty($raster['available'])
    ? get_string('appearance_certs_raster_ok', 'local_tm_certification', $raster['detail'])
    : get_string('appearance_certs_raster_missing', 'local_tm_certification', $raster['detail']);
echo html_writer::div(s($rastermsg), 'aicc-alert ' . (!empty($raster['available']) ? 'aicc-alert--info' : 'aicc-alert--warning'));
echo html_writer::end_div();

// Tab: login page
echo html_writer::start_div('aicc-appearance-tabpanel', ['data-tabpanel' => 'login', 'role' => 'tabpanel']);
echo html_writer::div(get_string('aicc_login_admin_hint', 'local_tm_certification'), 'aicc-alert aicc-alert--info');
$statusclass = !empty($loginstatus['enabled']) ? 'aicc-alert--warn' : 'aicc-alert--info';
$statusmsg = !empty($loginstatus['enabled'])
    ? get_string('aicc_login_status_on', 'local_tm_certification')
    : get_string('aicc_login_status_off', 'local_tm_certification');
echo html_writer::div(s($statusmsg), 'aicc-alert ' . $statusclass);
echo html_writer::start_div('aicc-page-actions');
if (empty($loginstatus['enabled'])) {
    echo html_writer::tag('button', get_string('aicc_login_enable_btn', 'local_tm_certification'), [
        'type' => 'submit',
        'form' => 'aicc-appearance-login-enable',
        'class' => 'aicc-btn aicc-btn--primary aicc-btn--sm',
        'onclick' => 'return confirm(' . json_encode(get_string('aicc_login_enable_confirm', 'local_tm_certification')) . ');',
    ]);
} else {
    echo html_writer::tag('button', get_string('aicc_login_disable_btn', 'local_tm_certification'), [
        'type' => 'submit',
        'form' => 'aicc-appearance-login-disable',
        'class' => 'aicc-btn aicc-btn--warn aicc-btn--sm',
    ]);
}
echo html_writer::link($loginstatus['loginUrl'], get_string('aicc_login_preview_link', 'local_tm_certification'), [
    'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm',
    'target' => '_blank',
    'rel' => 'noopener',
]);
echo html_writer::end_div();

echo html_writer::tag('h3', get_string('aicc_login_section_brand', 'local_tm_certification'), ['class' => 'aicc-form-section__title']);
echo $textfield('login_brand_mark', get_string('aicc_login_brand_mark', 'local_tm_certification'), 'text',
    $settings['login_brand_mark'], ['maxlength' => 40, 'placeholder' => $settings['brand_mark']]);
echo $textfield('login_brand_sub', get_string('aicc_login_brand_sub', 'local_tm_certification'), 'text',
    $settings['login_brand_sub'], ['maxlength' => 80, 'placeholder' => $settings['brand_sub']]);
echo $textfield('login_brand_eyebrow', get_string('aicc_login_brand_eyebrow', 'local_tm_certification'), 'text',
    $settings['login_brand_eyebrow'], ['maxlength' => 80, 'placeholder' => $settings['brand_eyebrow']]);
echo $textfield('login_heading', get_string('aicc_login_heading_label', 'local_tm_certification'), 'text',
    $settings['login_heading'], ['maxlength' => 60]);

echo html_writer::tag('h3', get_string('aicc_login_section_logo', 'local_tm_certification'), ['class' => 'aicc-form-section__title']);
echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('aicc_login_logo_file', 'local_tm_certification'), [
    'for' => 'ap_login_logo_file',
    'class' => 'aicc-appearance-label',
]);
echo html_writer::empty_tag('input', [
    'type' => 'file',
    'name' => 'login_logo_file',
    'id' => 'ap_login_logo_file',
    'class' => 'aicc-appearance-input',
    'accept' => 'image/png,image/jpeg,image/gif,image/webp',
]);
echo html_writer::div(get_string('aicc_login_logo_hint', 'local_tm_certification'), 'aicc-appearance-help');
if (!empty($settings['login_has_logo_file']) || appearance_manager::login_logo_url($settings) !== '') {
    echo html_writer::start_div('aicc-appearance-check');
    echo html_writer::checkbox('login_logo_clear', 1, false, get_string('aicc_login_logo_remove', 'local_tm_certification'), [
        'id' => 'ap_login_logo_clear',
    ]);
    echo html_writer::end_div();
}
echo html_writer::end_div();
echo $sliderfield('login_logo_height', get_string('aicc_login_logo_height_shared', 'local_tm_certification'),
    (int)$settings['login_logo_height'], 40, 160, 2);

echo html_writer::tag('h3', get_string('aicc_login_section_logo_tm', 'local_tm_certification'), ['class' => 'aicc-form-section__title']);
echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('aicc_login_logo_tm_file', 'local_tm_certification'), [
    'for' => 'ap_login_logo_tm_file',
    'class' => 'aicc-appearance-label',
]);
echo html_writer::empty_tag('input', [
    'type' => 'file',
    'name' => 'login_logo_tm_file',
    'id' => 'ap_login_logo_tm_file',
    'class' => 'aicc-appearance-input',
    'accept' => 'image/png,image/jpeg,image/gif,image/webp',
]);
echo html_writer::div(get_string('aicc_login_logo_tm_hint', 'local_tm_certification'), 'aicc-appearance-help');
if (!empty($settings['login_has_logo_tm_file']) || appearance_manager::login_logo_tm_url($settings) !== '') {
    echo html_writer::start_div('aicc-appearance-check');
    echo html_writer::checkbox('login_logo_tm_clear', 1, false, get_string('aicc_login_logo_tm_remove', 'local_tm_certification'), [
        'id' => 'ap_login_logo_tm_clear',
    ]);
    echo html_writer::end_div();
}
echo html_writer::end_div();

echo html_writer::tag('h3', get_string('aicc_login_section_bg', 'local_tm_certification'), ['class' => 'aicc-form-section__title']);
echo $textfield('login_bg_color', get_string('aicc_login_bg_color', 'local_tm_certification'), 'color', $settings['login_bg_color']);
echo $textfield('login_bg_gradient_to', get_string('aicc_login_bg_gradient', 'local_tm_certification'), 'color', $settings['login_bg_gradient_to']);
echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('aicc_login_bg_file', 'local_tm_certification'), [
    'for' => 'ap_login_bg_file',
    'class' => 'aicc-appearance-label',
]);
echo html_writer::empty_tag('input', [
    'type' => 'file',
    'name' => 'login_bg_file',
    'id' => 'ap_login_bg_file',
    'class' => 'aicc-appearance-input',
    'accept' => 'image/png,image/jpeg,image/gif,image/webp',
]);
echo html_writer::div(get_string('aicc_login_bg_hint', 'local_tm_certification'), 'aicc-appearance-help');
if (!empty($settings['login_has_bg_file']) || appearance_manager::login_bg_url($settings) !== '') {
    echo html_writer::start_div('aicc-appearance-check');
    echo html_writer::checkbox('login_bg_clear', 1, false, get_string('aicc_login_bg_remove', 'local_tm_certification'), [
        'id' => 'ap_login_bg_clear',
    ]);
    echo html_writer::end_div();
}
echo html_writer::end_div();
echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('aicc_login_bg_size', 'local_tm_certification'), [
    'for' => 'ap_login_bg_size', 'class' => 'aicc-appearance-label',
]);
echo html_writer::select(
    [
        'cover' => get_string('aicc_login_bg_size_cover', 'local_tm_certification'),
        'contain' => get_string('aicc_login_bg_size_contain', 'local_tm_certification'),
    ],
    'login_bg_size',
    $settings['login_bg_size'],
    false,
    ['id' => 'ap_login_bg_size', 'class' => 'aicc-appearance-input']
);
echo html_writer::end_div();
echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('aicc_login_bg_position', 'local_tm_certification'), [
    'for' => 'ap_login_bg_position', 'class' => 'aicc-appearance-label',
]);
echo html_writer::select(
    [
        'center' => get_string('aicc_login_pos_center', 'local_tm_certification'),
        'top' => get_string('aicc_login_pos_top', 'local_tm_certification'),
        'bottom' => get_string('aicc_login_pos_bottom', 'local_tm_certification'),
        'left' => get_string('aicc_login_pos_left', 'local_tm_certification'),
        'right' => get_string('aicc_login_pos_right', 'local_tm_certification'),
    ],
    'login_bg_position',
    $settings['login_bg_position'],
    false,
    ['id' => 'ap_login_bg_position', 'class' => 'aicc-appearance-input']
);
echo html_writer::end_div();
echo $sliderfield('login_bg_overlay', get_string('aicc_login_bg_overlay', 'local_tm_certification'),
    (int)$settings['login_bg_overlay'], 0, 80, 1);

echo html_writer::tag('h3', get_string('aicc_login_section_card', 'local_tm_certification'), ['class' => 'aicc-form-section__title']);
echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('aicc_login_card_align', 'local_tm_certification'), [
    'for' => 'ap_login_card_align', 'class' => 'aicc-appearance-label',
]);
echo html_writer::select(
    [
        'center' => get_string('aicc_login_pos_center', 'local_tm_certification'),
        'left' => get_string('aicc_login_pos_left', 'local_tm_certification'),
        'right' => get_string('aicc_login_pos_right', 'local_tm_certification'),
    ],
    'login_card_align',
    $settings['login_card_align'],
    false,
    ['id' => 'ap_login_card_align', 'class' => 'aicc-appearance-input']
);
echo html_writer::end_div();
echo $sliderfield('login_card_width', get_string('aicc_login_card_width', 'local_tm_certification'),
    (int)$settings['login_card_width'], 300, 520, 4);
echo $sliderfield('login_card_radius', get_string('aicc_login_card_radius', 'local_tm_certification'),
    (int)$settings['login_card_radius'], 0, 24, 1);
echo $textfield('login_card_bg', get_string('aicc_login_card_bg', 'local_tm_certification'), 'color', $settings['login_card_bg']);
echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('aicc_login_card_shadow', 'local_tm_certification'), [
    'for' => 'ap_login_card_shadow', 'class' => 'aicc-appearance-label',
]);
echo html_writer::select(
    [
        'none' => get_string('appearance_shadow_none', 'local_tm_certification'),
        'soft' => get_string('appearance_shadow_soft', 'local_tm_certification'),
        'medium' => get_string('appearance_shadow_medium', 'local_tm_certification'),
    ],
    'login_card_shadow',
    $settings['login_card_shadow'],
    false,
    ['id' => 'ap_login_card_shadow', 'class' => 'aicc-appearance-input']
);
echo html_writer::end_div();
echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('aicc_login_motion', 'local_tm_certification'), [
    'for' => 'ap_login_motion_enabled', 'class' => 'aicc-appearance-label',
]);
echo html_writer::start_div('aicc-appearance-check');
echo html_writer::checkbox('login_motion_enabled', 1, !empty($settings['login_motion_enabled']), '', [
    'id' => 'ap_login_motion_enabled',
]);
echo html_writer::end_div();
echo html_writer::end_div();

echo html_writer::tag('h3', get_string('aicc_login_section_footer', 'local_tm_certification'), ['class' => 'aicc-form-section__title']);
echo $textfield('login_footer_text', get_string('aicc_login_footer_text', 'local_tm_certification'), 'text',
    $settings['login_footer_text'], ['maxlength' => 200]);
echo $textfield('login_privacy_url', get_string('aicc_login_privacy_url', 'local_tm_certification'), 'url',
    $settings['login_privacy_url'], ['maxlength' => 255]);
echo $textfield('login_contact_url', get_string('aicc_login_contact_url', 'local_tm_certification'), 'url',
    $settings['login_contact_url'], ['maxlength' => 255]);
echo html_writer::end_div();

// Tab: motion
echo html_writer::start_div('aicc-appearance-tabpanel', ['data-tabpanel' => 'motion', 'role' => 'tabpanel']);
echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('label', get_string('appearance_motion', 'local_tm_certification'), [
    'for' => 'ap_motion_enabled',
    'class' => 'aicc-appearance-label',
]);
echo html_writer::start_div('aicc-appearance-check');
echo html_writer::checkbox('motion_enabled', 1, !empty($settings['motion_enabled']), '', [
    'id' => 'ap_motion_enabled',
]);
echo html_writer::end_div();
echo html_writer::end_div();
echo $sliderfield('motion_ms', get_string('appearance_motion_ms', 'local_tm_certification'),
    (int)$settings['motion_ms'], 0, 800, 20);
echo html_writer::start_div('aicc-appearance-field');
echo html_writer::tag('button', get_string('appearance_btn_replay_motion', 'local_tm_certification'), [
    'type' => 'button',
    'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm',
    'id' => 'aicc-appearance-replay-motion',
]);
echo html_writer::end_div();
echo html_writer::end_div();

echo html_writer::end_tag('form');
echo html_writer::end_div(); // settings pane

// ——— Right: sticky preview ———
echo html_writer::start_div('aicc-appearance-pane--preview aicc-appearance-preview-mode is-dash', [
    'id' => 'aicc-appearance-preview-mode',
]);
echo html_writer::start_div('aicc-appearance-preview-sticky');

echo html_writer::start_div('aicc-appearance-preview-bar');
echo html_writer::div(get_string('appearance_preview_title', 'local_tm_certification'), 'aicc-form-section__title');
echo html_writer::start_div('aicc-appearance-role-switch', ['id' => 'aicc-appearance-role-switch']);
foreach ([
    'manage' => get_string('appearance_role_admin', 'local_tm_certification'),
    'instruct' => get_string('appearance_role_instructor', 'local_tm_certification'),
    'examinee' => get_string('appearance_role_examinee', 'local_tm_certification'),
] as $role => $label) {
    $cls = 'aicc-appearance-role-btn' . ($role === 'manage' ? ' is-active' : '');
    echo html_writer::tag('button', s($label), [
        'type' => 'button',
        'class' => $cls,
        'data-preview-role' => $role,
    ]);
}
echo html_writer::end_div();
echo html_writer::start_div('aicc-appearance-role-switch', [
    'id' => 'aicc-appearance-device-switch',
]);
foreach ([
    'desktop' => get_string('aicc_login_device_desktop', 'local_tm_certification'),
    'tablet' => get_string('aicc_login_device_tablet', 'local_tm_certification'),
    'phone' => get_string('aicc_login_device_phone', 'local_tm_certification'),
] as $device => $label) {
    $cls = 'aicc-appearance-role-btn' . ($device === 'desktop' ? ' is-active' : '');
    echo html_writer::tag('button', s($label), [
        'type' => 'button',
        'class' => $cls,
        'data-preview-device' => $device,
    ]);
}
echo html_writer::end_div();
echo html_writer::end_div();
echo html_writer::div(get_string('appearance_preview_hint', 'local_tm_certification'), 'aicc-alert aicc-alert--info', [
    'id' => 'aicc-appearance-preview-hint-dash',
]);
echo html_writer::div(get_string('aicc_login_preview_hint', 'local_tm_certification'), 'aicc-alert aicc-alert--info', [
    'id' => 'aicc-appearance-preview-hint-login',
]);

echo html_writer::start_div('', ['id' => 'aicc-appearance-login-preview-wrap']);
echo html_writer::start_div('aicc-appearance-login-frame', [
    'id' => 'aicc-appearance-login-frame',
    'data-device' => 'desktop',
]);
// Preview mirrors live U22 gate: query only when public lookup effectively on; forgot always.
$pvquerystatus = account_query_service::status();
echo login_view::render([
    'settings' => $settings,
    'preview' => true,
    'customenabled' => true,
    'showqueryentry' => !empty($pvquerystatus['enabled']),
    'showforgotentry' => true,
]);
echo html_writer::end_div();
echo html_writer::end_div();

echo html_writer::start_div('aicc-shell aicc-shell--home aicc-appearance-preview aicc-motion-play', [
    'id' => 'aicc-appearance-preview',
]);

// Shared nav chrome
echo html_writer::start_div('aicc-shell__nav');
echo html_writer::div(s($settings['brand_mark']), 'aicc-shell__mark', ['id' => 'pv-mark']);
echo html_writer::div(s($settings['brand_sub']), 'aicc-shell__mark-sub', ['id' => 'pv-sub']);
echo html_writer::start_tag('ul', ['class' => 'pv-nav-list', 'id' => 'pv-nav-list']);
echo html_writer::end_tag('ul');
echo html_writer::end_div();

echo html_writer::start_div('aicc-shell__main');
echo html_writer::start_div('aicc-shell__top');
echo html_writer::div(s($settings['brand_eyebrow']), 'aicc-shell__eyebrow', ['id' => 'pv-eyebrow']);
echo html_writer::tag('div', get_string('dash_product_title', 'local_tm_certification'), [
    'class' => 'aicc-shell__title',
    'id' => 'pv-title',
]);
echo html_writer::end_div();

echo html_writer::start_div('aicc-shell__work');

// Role panels
$rolepanels = [
    'manage' => [
        'kpis' => [
            ['3', get_string('dash_kpi_pending', 'local_tm_certification')],
            ['5', get_string('dash_kpi_open', 'local_tm_certification')],
            ['12', get_string('dash_kpi_week', 'local_tm_certification')],
        ],
        'nav' => [
            get_string('nav_dashboard', 'local_tm_certification'),
            get_string('dash_action_review_apps', 'local_tm_certification'),
            get_string('nav_sessions', 'local_tm_certification'),
            get_string('nav_appearance', 'local_tm_certification'),
        ],
        'title' => get_string('appearance_preview_title_admin', 'local_tm_certification'),
    ],
    'instruct' => [
        'kpis' => [
            ['2', get_string('dash_kpi_open', 'local_tm_certification')],
            ['4', get_string('dash_kpi_week', 'local_tm_certification')],
            ['1', get_string('dash_kpi_pending', 'local_tm_certification')],
        ],
        'nav' => [
            get_string('nav_dashboard', 'local_tm_certification'),
            get_string('nav_sessions', 'local_tm_certification'),
            get_string('dash_action_roster', 'local_tm_certification'),
            get_string('dash_action_practical', 'local_tm_certification'),
        ],
        'title' => get_string('appearance_preview_title_instructor', 'local_tm_certification'),
    ],
    'examinee' => [
        'kpis' => [
            ['1', get_string('dash_kpi_week', 'local_tm_certification')],
            ['0', get_string('dash_kpi_pending', 'local_tm_certification')],
            ['3', get_string('nav_my_certificates', 'local_tm_certification')],
        ],
        'nav' => [
            get_string('nav_dashboard', 'local_tm_certification'),
            get_string('nav_my_certificates', 'local_tm_certification'),
            get_string('dash_action_apply', 'local_tm_certification'),
        ],
        'title' => get_string('appearance_preview_title_examinee', 'local_tm_certification'),
    ],
];

foreach ($rolepanels as $role => $panel) {
    $active = ($role === 'manage') ? ' is-active' : '';
    echo html_writer::start_div('pv-role-panel' . $active, [
        'data-role-panel' => $role,
        'data-nav' => json_encode($panel['nav']),
        'data-title' => $panel['title'],
    ]);
    echo html_writer::start_div('aicc-kpis');
    foreach ($panel['kpis'] as $kpi) {
        echo html_writer::div(
            html_writer::div(s($kpi[0]), 'n pv-num') . html_writer::div(s($kpi[1]), 'l'),
            'aicc-kpi'
        );
    }
    echo html_writer::end_div();
    if ($role === 'instruct' || $role === 'examinee') {
        echo html_writer::start_div('aicc-cert-gallery pv-cert-gallery', [
            'id' => 'pv-cert-gallery-' . $role,
            'data-pv-cert-gallery' => '1',
        ]);
        echo html_writer::div(get_string('dash_certs_gallery_heading', 'local_tm_certification'),
            'tm-cert-home-section-label aicc-cert-gallery__heading');
        echo html_writer::start_div('aicc-cert-gallery__grid');
        $demosamples = [
            [get_string('level_basic', 'local_tm_certification'), '2026-01-12', '#005f7e'],
            [get_string('level_intermediate', 'local_tm_certification'), '2026-06-03', '#74b42a'],
        ];
        foreach ($demosamples as $sample) {
            $demotitle = s($sample[0]);
            $democolor = $sample[2];
            // Decorative sample only — no personal data.
            $demosvg = '<svg class="aicc-cert-gallery__demo" viewBox="0 0 400 283" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Demo">'
                . '<rect width="400" height="283" fill="#f4f7f9"/>'
                . '<rect x="14" y="14" width="372" height="255" fill="none" stroke="' . $democolor . '" stroke-width="3"/>'
                . '<rect x="22" y="22" width="356" height="239" fill="none" stroke="#c2d0d7" stroke-width="1"/>'
                . '<text x="200" y="58" text-anchor="middle" font-size="13" fill="#4f646e" font-family="sans-serif">SAMPLE CERTIFICATE</text>'
                . '<text x="200" y="108" text-anchor="middle" font-size="22" fill="' . $democolor . '" font-family="sans-serif" font-weight="700">' . $demotitle . '</text>'
                . '<text x="200" y="140" text-anchor="middle" font-size="12" fill="#102028" font-family="sans-serif">Demo Candidate</text>'
                . '<line x1="120" y1="168" x2="280" y2="168" stroke="#c2d0d7" stroke-width="1"/>'
                . '<circle cx="200" cy="210" r="22" fill="none" stroke="' . $democolor . '" stroke-width="2"/>'
                . '<text x="200" y="214" text-anchor="middle" font-size="9" fill="' . $democolor . '" font-family="sans-serif">DEMO</text>'
                . '</svg>';
            echo html_writer::start_div('aicc-cert-gallery__card');
            echo html_writer::div($demosvg, 'aicc-cert-gallery__media', ['aria-hidden' => 'true']);
            echo html_writer::div(
                html_writer::div(s($sample[0]), 'aicc-cert-gallery__level')
                . html_writer::div(s($sample[1]), 'aicc-cert-gallery__date'),
                'aicc-cert-gallery__meta'
            );
            echo html_writer::end_div();
        }
        echo html_writer::end_div();
        echo html_writer::end_div();
    }
    echo html_writer::div(
        html_writer::tag('button', get_string('appearance_btn_apply', 'local_tm_certification'), [
            'type' => 'button',
            'class' => 'aicc-btn aicc-btn--primary aicc-btn--sm',
        ])
        . ' '
        . html_writer::tag('button', get_string('nav_dashboard', 'local_tm_certification'), [
            'type' => 'button',
            'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm',
        ])
        . ' '
        . html_writer::tag('button', get_string('appearance_role_sample_btn', 'local_tm_certification'), [
            'type' => 'button',
            'class' => 'aicc-btn aicc-btn--accent aicc-btn--sm',
        ]),
        'aicc-actions'
    );
    echo html_writer::start_tag('table', ['class' => 'pv-sample-table aicc-table']);
    echo html_writer::start_tag('thead');
    echo html_writer::tag('tr',
        html_writer::tag('th', get_string('appearance_preview_col_id', 'local_tm_certification'))
        . html_writer::tag('th', get_string('appearance_preview_col_name', 'local_tm_certification'))
        . html_writer::tag('th', get_string('appearance_preview_col_status', 'local_tm_certification'))
    );
    echo html_writer::end_tag('thead');
    echo html_writer::start_tag('tbody');
    echo html_writer::tag('tr',
        html_writer::tag('td', 'AICC-1042', ['class' => 'pv-mono'])
        . html_writer::tag('td', get_string('appearance_preview_sample_name', 'local_tm_certification'))
        . html_writer::tag('td', html_writer::span(get_string('appearance_preview_sample_status', 'local_tm_certification'), 'aicc-pill'))
    );
    echo html_writer::tag('tr',
        html_writer::tag('td', 'AICC-1043', ['class' => 'pv-mono'])
        . html_writer::tag('td', get_string('appearance_preview_sample_name2', 'local_tm_certification'))
        . html_writer::tag('td', html_writer::span(get_string('appearance_preview_sample_status2', 'local_tm_certification'), 'aicc-pill'))
    );
    echo html_writer::end_tag('tbody');
    echo html_writer::end_tag('table');
    echo html_writer::end_div();
}

echo html_writer::end_div(); // work
echo html_writer::end_div(); // main
echo html_writer::end_div(); // preview shell

echo html_writer::end_div(); // sticky
echo html_writer::end_div(); // preview pane

echo html_writer::end_div(); // layout
echo html_writer::end_div(); // scope

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
