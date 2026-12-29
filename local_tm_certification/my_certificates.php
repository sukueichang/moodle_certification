<?php
/**
 * My certificates — instructor gallery + exam customcert list (U04).
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/permissions_manager.php');
require_once(__DIR__ . '/classes/catalog_manager.php');
require_once(__DIR__ . '/classes/session_manager.php');
require_once(__DIR__ . '/classes/certificate_helper.php');
require_once(__DIR__ . '/classes/candidate_manager.php');
require_once(__DIR__ . '/classes/dashboard_helper.php');
require_once(__DIR__ . '/classes/instructor_certificate_engine.php');
require_once(__DIR__ . '/classes/instructor_qual_display.php');

use local_tm_certification\candidate_manager;
use local_tm_certification\catalog_manager;
use local_tm_certification\certificate_helper;
use local_tm_certification\dashboard_helper;
use local_tm_certification\instructor_certificate_engine;
use local_tm_certification\instructor_qual_display;
use local_tm_certification\permissions_manager;
use local_tm_certification\session_manager;

require_login();
permissions_manager::require_view_access();

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/my_certificates.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('cert_page_title', 'local_tm_certification'));
$PAGE->set_heading(get_string('cert_page_title', 'local_tm_certification'));
dashboard_helper::prepare_shell_page();

$levels = session_manager::level_options();
$isinstructor = permissions_manager::user_can_instruct();
$instlevels = $isinstructor ? catalog_manager::get_user_instructor_levels((int)$USER->id) : [];
$examcerts = certificate_helper::get_user_exam_certificates((int)$USER->id);

if ($isinstructor) {
    $PAGE->requires->js(dashboard_helper::asset_url('/local/tm_certification/javascript/instructor_cert_gallery.js'));
}

/**
 * Render one certificate stage (main or thumbnail).
 *
 * @param string $level
 * @param array $values
 * @param array $fields
 * @param array $metrics
 * @param string $bgurl
 * @param string $suffix
 * @return string
 */
function local_tm_certification_gallery_stage(
    string $level,
    array $values,
    array $fields,
    array $metrics,
    string $bgurl,
    string $suffix
): string {
    $attrs = [
        'class' => 'aicc-icert-stage aicc-cgallery-stage',
        'data-page-width' => instructor_certificate_engine::PAGE_WIDTH,
        'data-page-height' => instructor_certificate_engine::PAGE_HEIGHT,
        'data-cell-pad' => instructor_certificate_engine::CELL_PAD,
        'data-cell-min-height' => instructor_certificate_engine::CELL_MIN_HEIGHT,
        'data-cell-height-ratio' => instructor_certificate_engine::CELL_HEIGHT_RATIO,
        'data-font-metrics' => json_encode($metrics),
        'data-level' => $level,
        'id' => 'aicc-cgallery-stage-' . $suffix,
    ];
    if ($bgurl !== '') {
        $attrs['style'] = 'background-image:url(' . $bgurl . ');';
        $attrs['data-bg'] = $bgurl;
    }
    $html = html_writer::start_div('', $attrs);
    foreach ($fields as $field) {
        $key = $field['key'];
        $text = $values[$key] ?? '';
        $metric = $metrics[$field['font']] ?? ['ascent' => 760, 'descent' => 240];
        $style = 'left:0;top:0;color:' . s($field['color']) . ';font-size:' . ((int)$field['size']) . 'pt;'
            . 'font-family:' . instructor_certificate_engine::font_css_family((string)$field['font']) . ';'
            . (instructor_certificate_engine::font_is_bold((string)$field['font']) ? 'font-weight:700;' : 'font-weight:400;');
        $html .= html_writer::div(s($text), 'aicc-icert-field' . (empty($field['visible']) ? ' is-hidden' : ''), [
            'data-key' => $key,
            'data-x' => $field['x'],
            'data-y' => $field['y'],
            'data-align' => $field['align'],
            'data-size' => (int)$field['size'],
            'data-font' => $field['font'],
            'data-ascent' => $metric['ascent'],
            'data-descent' => $metric['descent'],
            'data-visible' => empty($field['visible']) ? '0' : '1',
            'style' => $style,
        ]);
    }
    $html .= html_writer::end_div();
    return $html;
}

echo $OUTPUT->header();
echo dashboard_helper::open_shell(
    get_string('cert_page_title', 'local_tm_certification'),
    get_string('cert_page_intro', 'local_tm_certification'),
    'certs'
);

if ($isinstructor) {
    $snap = instructor_qual_display::snapshot((int)$USER->id);
    $status = $snap['status'];
    $statuslabel = empty($instlevels)
        ? get_string('instructor_qual_none_short', 'local_tm_certification')
        : ($status === catalog_manager::INSTR_STATUS_EXPIRED
            ? get_string('cert_gallery_status_expired', 'local_tm_certification')
            : get_string('cert_instr_status_' . $status, 'local_tm_certification'));
    $expirylabel = $snap['expireslabel'] !== ''
        ? $snap['expireslabel']
        : get_string('cert_renewal_deadline_pending', 'local_tm_certification');

    echo html_writer::start_div('aicc-cgallery');
    echo html_writer::start_div('aicc-cgallery-summary');
    echo html_writer::start_div('aicc-cgallery-stat');
    echo html_writer::div(get_string('cert_gallery_count', 'local_tm_certification'), 'aicc-cgallery-stat__label');
    echo html_writer::div(get_string('cert_gallery_count_value', 'local_tm_certification', count($instlevels)),
        'aicc-cgallery-stat__value');
    echo html_writer::end_div();
    echo html_writer::start_div('aicc-cgallery-stat');
    echo html_writer::div(get_string('instructor_qual_expiry', 'local_tm_certification'), 'aicc-cgallery-stat__label');
    echo html_writer::div(s(empty($instlevels) ? get_string('instructor_qual_none_short', 'local_tm_certification') : $expirylabel),
        'aicc-cgallery-stat__value');
    echo html_writer::end_div();
    echo html_writer::start_div('aicc-cgallery-stat');
    echo html_writer::div(get_string('instructor_qual_validity', 'local_tm_certification'), 'aicc-cgallery-stat__label');
    echo html_writer::div(s($statuslabel), 'aicc-cgallery-stat__value');
    echo html_writer::end_div();
    echo html_writer::end_div();

    if (empty($instlevels)) {
        echo dashboard_helper::render_empty_state(get_string('cert_gallery_none', 'local_tm_certification'));
    } else {
        instructor_certificate_engine::ensure_for_user((int)$USER->id);
        $metrics = instructor_certificate_engine::font_metrics_map();
        $heldordered = [];
        foreach (['basic', 'intermediate', 'advanced'] as $lv) {
            if (in_array($lv, $instlevels, true)) {
                $heldordered[] = $lv;
            }
        }
        $defaultlevel = $snap['highest'] !== '' ? $snap['highest'] : $heldordered[0];
        $gallery = [];
        foreach ($heldordered as $lv) {
            $ready = instructor_certificate_engine::template_ready($lv);
            $item = [
                'level' => $lv,
                'label' => $levels[$lv] ?? $lv,
                'ready' => $ready,
                'rev' => '',
                'download' => '',
                'html' => '',
                'thumb' => '',
            ];
            if ($ready) {
                $values = instructor_certificate_engine::issued_values((int)$USER->id, $lv, false);
                $fields = instructor_certificate_engine::template_fields($lv);
                $rev = instructor_certificate_engine::preview_revision((int)$USER->id, $lv);
                $bgurl = '';
                if (instructor_certificate_engine::background_file($lv)) {
                    $bg = new moodle_url('/local/tm_certification/instructor_cert.php', [
                        'level' => $lv,
                        'asset' => 'bg',
                        'rev' => $rev,
                    ]);
                    $bgurl = $bg->out(false);
                }
                $item['rev'] = $rev;
                $item['download'] = (new moodle_url('/local/tm_certification/instructor_cert.php', [
                    'level' => $lv,
                    'download' => 1,
                ]))->out(false);
                $item['html'] = local_tm_certification_gallery_stage($lv, $values, $fields, $metrics, $bgurl, 'main-' . $lv);
                $item['thumb'] = local_tm_certification_gallery_stage($lv, $values, $fields, $metrics, $bgurl, 'thumb-' . $lv);
            }
            $gallery[$lv] = $item;
        }

        foreach ($gallery as $lv => $item) {
            $gallery[$lv]['title'] = get_string('instructor_cert_level_line', 'local_tm_certification', $item['label']);
        }
        $current = $gallery[$defaultlevel];
        echo html_writer::start_div('aicc-cgallery-layout');
        echo html_writer::start_div('aicc-cgallery-show', [
            'id' => 'aicc-cgallery',
            'data-default' => $defaultlevel,
            'data-failed' => get_string('cert_gallery_load_failed', 'local_tm_certification'),
        ]);

        echo html_writer::start_div('aicc-cgallery-toolbar');
        echo html_writer::start_div('aicc-cgallery-now');
        echo html_writer::tag('h2', s($current['title']), ['class' => 'aicc-cgallery-now__level', 'id' => 'aicc-cgallery-level']);
        echo html_writer::span(s($statuslabel), 'aicc-qual-badge ' . (
            $status === catalog_manager::INSTR_STATUS_EXPIRED ? 'aicc-qual-badge--fail' : 'aicc-qual-badge--held'
        ), ['id' => 'aicc-cgallery-status']);
        echo html_writer::span(s($expirylabel), 'aicc-cgallery-now__expiry', ['id' => 'aicc-cgallery-expiry']);
        echo html_writer::end_div();
        echo html_writer::start_div('aicc-cgallery-tools');
        $dlattrs = [
            'class' => 'aicc-btn aicc-btn--primary aicc-btn--sm',
            'id' => 'aicc-cgallery-download',
        ];
        if ($current['download'] === '') {
            $dlattrs['hidden'] = 'hidden';
            $dlattrs['href'] = '#';
        } else {
            $dlattrs['href'] = $current['download'];
        }
        echo html_writer::link($dlattrs['href'], get_string('instructor_cert_download', 'local_tm_certification'), $dlattrs);
        echo html_writer::end_div();
        echo html_writer::end_div();

        echo html_writer::start_div('aicc-cgallery-viewport', ['id' => 'aicc-cgallery-viewport']);
        echo html_writer::div(get_string('cert_gallery_loading', 'local_tm_certification'), 'aicc-cgallery-loading', [
            'id' => 'aicc-cgallery-loading',
        ]);
        echo html_writer::div('', 'aicc-cgallery-error', ['id' => 'aicc-cgallery-error', 'hidden' => 'hidden']);
        echo html_writer::start_div('aicc-cgallery-canvas', ['id' => 'aicc-cgallery-canvas']);
        foreach ($gallery as $lv => $item) {
            $panelclass = 'aicc-cgallery-panel' . ($lv === $defaultlevel ? ' is-active' : '');
            echo html_writer::start_div($panelclass, [
                'data-level' => $lv,
                'data-label' => $item['title'],
                'data-download' => $item['download'],
                'data-ready' => $item['ready'] ? '1' : '0',
                'data-rev' => $item['rev'],
            ]);
            if ($item['ready']) {
                echo $item['html'];
            } else {
                echo html_writer::div(get_string('instructor_cert_waiting_template', 'local_tm_certification'),
                    'aicc-cgallery-wait');
            }
            echo html_writer::end_div();
        }
        echo html_writer::end_div();
        echo html_writer::end_div();
        echo html_writer::end_div();

        if (count($gallery) > 1) {
            echo html_writer::start_div('aicc-cgallery-collection');
            echo html_writer::div(get_string('cert_gallery_collection', 'local_tm_certification'), 'aicc-cgallery-collection__title');
            echo html_writer::start_div('aicc-cgallery-thumbs');
            foreach ($gallery as $lv => $item) {
                $btnclass = 'aicc-cgallery-thumb aicc-cgallery-thumb--' . $lv
                    . ($lv === $defaultlevel ? ' is-selected' : '');
                echo html_writer::start_tag('button', [
                    'type' => 'button',
                    'class' => $btnclass,
                    'data-level' => $lv,
                    'aria-pressed' => $lv === $defaultlevel ? 'true' : 'false',
                ]);
                echo html_writer::start_div('aicc-cgallery-thumb__media', ['aria-hidden' => 'true']);
                if ($item['ready']) {
                    echo $item['thumb'];
                } else {
                    echo html_writer::div('', 'aicc-cgallery-thumb__fallback');
                }
                echo html_writer::end_div();
                echo html_writer::div(s($item['label']), 'aicc-cgallery-thumb__name');
                echo html_writer::end_tag('button');
            }
            echo html_writer::end_div();
            echo html_writer::end_div();
        }
        echo html_writer::end_div();
    }
    echo html_writer::end_div();
}

echo html_writer::start_div('aicc-panel');
echo html_writer::tag('h2', get_string('cert_section_exam', 'local_tm_certification'), [
    'class' => 'aicc-panel__title',
]);

if (!certificate_helper::is_customcert_installed()) {
    echo dashboard_helper::render_alert(get_string('cert_exam_no_plugin', 'local_tm_certification'), 'warn');
} else if (empty($examcerts)) {
    echo dashboard_helper::render_empty_state(get_string('cert_exam_empty', 'local_tm_certification'));
} else {
    $table = new html_table();
    $table->attributes['class'] = 'aicc-table aicc-table--nowrap';
    $table->head = [
        get_string('cert_col_level', 'local_tm_certification'),
        get_string('cert_col_course', 'local_tm_certification'),
        get_string('cert_col_status', 'local_tm_certification'),
        get_string('cert_col_issued', 'local_tm_certification'),
        get_string('cert_col_action', 'local_tm_certification'),
    ];
    foreach ($examcerts as $row) {
        $lv = (string)($row->certlevel ?? '');
        $levellabel = $levels[$lv] ?? ($lv !== '' ? $lv : '—');
        $statusmod = ((int)$row->issueid > 0) ? 'ok' : 'dim';
        $statuslabel = ((int)$row->issueid > 0)
            ? get_string('cert_status_issued', 'local_tm_certification')
            : get_string('cert_status_receivable', 'local_tm_certification');
        $issued = !empty($row->timecreated)
            ? userdate((int)$row->timecreated, get_string('strftimedatetimeshort', 'langconfig'))
            : '—';
        $action = html_writer::link(
            certificate_helper::get_own_download_url((int)$row->cmid),
            get_string('cert_action_view', 'local_tm_certification'),
            ['class' => 'aicc-btn aicc-btn--primary aicc-btn--sm']
        );
        $table->data[] = [
            s($levellabel),
            format_string($row->coursename),
            dashboard_helper::render_pill(['label' => $statuslabel, 'mod' => $statusmod]),
            s($issued),
            $action,
        ];
    }
    echo html_writer::div(get_string('dash_admin_table_scroll', 'local_tm_certification'), 'aicc-table-scroll-hint');
    echo html_writer::start_div('aicc-table-wrap');
    echo html_writer::table($table);
    echo html_writer::end_div();
}

$candidateid = candidate_manager::get_candidate_id((int)$USER->id);
if ($candidateid) {
    echo html_writer::div(
        get_string('cert_candidate_id_line', 'local_tm_certification', $candidateid),
        'aicc-panel__intro aicc-mono'
    );
}
echo html_writer::end_div();

if (permissions_manager::resolve_dashboard_view() !== 'examinee') {
    echo html_writer::div(
        html_writer::link(
            dashboard_helper::dashboard_landing_url(),
            get_string('nav_dashboard', 'local_tm_certification'),
            ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
        ),
        'aicc-page-actions'
    );
}

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
