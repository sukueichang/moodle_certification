<?php
/**
 * AICC Settings Center hub (U24–U29 discoverability + Appearance).
 *
 * Does not store settings. Links to AICC shelled editors and Moodle native sections
 * that share the same plugin config keys.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../lib.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');
require_once(__DIR__ . '/../classes/settings_center_helper.php');
require_once(__DIR__ . '/../classes/admin_menu.php');

use local_tm_certification\admin_menu;
use local_tm_certification\dashboard_helper;
use local_tm_certification\settings_center_helper;

$context = settings_center_helper::require_siteconfig();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/settings_center.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('nav_settings_center', 'local_tm_certification'));
$PAGE->set_heading(get_string('nav_settings_center', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();
$PAGE->requires->css(new moodle_url('/local/tm_certification/styles/settings_pages.css'));

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('nav_settings_center', 'local_tm_certification'),
    get_string('settings_center_subtitle', 'local_tm_certification'),
    'settings_center'
);

echo dashboard_helper::render_alert(get_string('settings_shared_storage_hint', 'local_tm_certification'), 'info');

echo html_writer::start_div('aicc-settings-grid');
foreach (settings_center_helper::hub_cards() as $card) {
    if ($card['key'] === 'settings_center') {
        continue;
    }
    // Capability: appearance may be manage; others siteconfig (already required).
    if ($card['key'] === 'appearance') {
        $item = null;
        foreach (admin_menu::items() as $candidate) {
            if ($candidate['key'] === 'appearance') {
                $item = $candidate;
                break;
            }
        }
        if ($item !== null && !admin_menu::user_can_see($item)) {
            continue;
        }
    }
    echo html_writer::start_div('aicc-panel aicc-settings-card');
    echo html_writer::tag('h3', $card['title'], ['class' => 'aicc-panel__title']);
    echo html_writer::tag('p', $card['desc'], ['class' => 'aicc-panel__intro']);
    echo html_writer::start_div('aicc-page-actions');
    echo html_writer::link($card['url'], get_string('settings_open_aicc', 'local_tm_certification'), [
        'class' => 'aicc-btn aicc-btn--primary aicc-btn--sm',
    ]);
    if (!empty($card['native'])) {
        echo html_writer::link($card['native'], get_string('settings_open_moodle_native', 'local_tm_certification'), [
            'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm',
        ]);
    }
    echo html_writer::end_div();
    echo html_writer::end_div();
}
echo html_writer::end_div();

echo html_writer::start_div('aicc-panel');
echo html_writer::tag('h3', get_string('settings_nav_integration_title', 'local_tm_certification'), ['class' => 'aicc-panel__title']);
echo html_writer::tag('p', get_string('settings_nav_integration_desc', 'local_tm_certification'), ['class' => 'aicc-panel__intro']);
echo html_writer::end_div();

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
