<?php
/**
 * Instructor: apply to open a certification course (session only, no roster).
 *
 * The form class and local_tm_certification_apply_render() are shared with
 * my_courses.php. Define LOCAL_TM_CERT_APPLY_EMBED before including this file
 * to skip the standalone page. Submit still goes through application_manager::submit().
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/formslib.php');
require_once(__DIR__ . '/classes/permissions_manager.php');
require_once(__DIR__ . '/classes/session_manager.php');
require_once(__DIR__ . '/classes/catalog_manager.php');
require_once(__DIR__ . '/classes/application_manager.php');
require_once(__DIR__ . '/classes/dashboard_helper.php');

use local_tm_certification\application_manager;
use local_tm_certification\catalog_manager;
use local_tm_certification\dashboard_helper;
use local_tm_certification\permissions_manager;
use local_tm_certification\session_manager;

class local_tm_certification_apply_form extends moodleform {
    protected function definition() {
        $mform = $this->_form;
        $levels = $this->_customdata['levels'];
        $initiallevel = session_manager::LEVEL_BASIC;
        foreach ($levels as $k => $unused) {
            $initiallevel = $k;
            break;
        }

        $mform->addElement('select', 'certlevel', get_string('session_level', 'local_tm_certification'), $levels);
        $mform->setType('certlevel', PARAM_ALPHANUMEXT);
        $mform->addRule('certlevel', null, 'required', null, 'client');
        $mform->setDefault('certlevel', $initiallevel);

        $mform->addElement('date_time_selector', 'starttime', get_string('session_start', 'local_tm_certification'));
        $mform->addElement('date_time_selector', 'endtime', get_string('session_end', 'local_tm_certification'));

        $venuesbylevel = catalog_manager::venue_options_by_level();
        $forlevel = array();
        if (isset($venuesbylevel[$initiallevel]) && is_array($venuesbylevel[$initiallevel])) {
            $forlevel = $venuesbylevel[$initiallevel];
        }
        $venueopts = array(0 => get_string('session_venue_choose', 'local_tm_certification')) + $forlevel;
        $mform->addElement('select', 'venueid', get_string('session_venue', 'local_tm_certification'), $venueopts);
        $mform->setType('venueid', PARAM_INT);
        $mform->addRule('venueid', null, 'required', null, 'client');

        $instructoropts = catalog_manager::instructor_options_all();
        if (empty($instructoropts)) {
            $instructoropts = [(int)$this->_customdata['userid'] => fullname($this->_customdata['user'])];
        }
        $mform->addElement('select', 'instructorid', get_string('session_instructor', 'local_tm_certification'), $instructoropts);
        $mform->setType('instructorid', PARAM_INT);
        $mform->setDefault('instructorid', (int)$this->_customdata['userid']);

        $mform->addElement('textarea', 'applicantnote', get_string('app_applicant_note', 'local_tm_certification'),
            'wrap="virtual" rows="3" cols="50"');
        $mform->setType('applicantnote', PARAM_TEXT);

        $this->add_action_buttons(true, get_string('app_submit', 'local_tm_certification'));
    }
}

/**
 * Same qualification gate as the standalone page. Unqualified non-managers
 * do not reach application_manager::submit().
 *
 * @param moodle_url $actionurl
 * @param moodle_url $cancelurl
 * @param moodle_url $successurl
 * @param bool $introinside Show the apply intro inside the form panel.
 * @return array{blocked:bool,html:string}
 */
function local_tm_certification_apply_render(
    moodle_url $actionurl,
    moodle_url $cancelurl,
    moodle_url $successurl,
    $introinside = false
) {
    global $USER;

    $applylevels = application_manager::applyable_levels_for_user((int)$USER->id);
    if (empty($applylevels) && !permissions_manager::user_can_manage()) {
        return array(
            'blocked' => true,
            'html' => local_tm_certification_apply_blocked_html(),
        );
    }
    if (empty($applylevels)) {
        $applylevels = session_manager::level_options();
    }

    $mform = new local_tm_certification_apply_form($actionurl, array(
        'levels' => $applylevels,
        'userid' => (int)$USER->id,
        'user' => $USER,
    ));
    $mform->set_data(array(
        'starttime' => time() + DAYSECS,
        'endtime' => time() + DAYSECS + 4 * HOURSECS,
        'instructorid' => (int)$USER->id,
    ));

    if ($mform->is_cancelled()) {
        redirect($cancelurl);
    }

    if ($data = $mform->get_data()) {
        try {
            $payload = array(
                'certlevel' => $data->certlevel,
                'starttime' => (int)$data->starttime,
                'endtime' => (int)$data->endtime,
                'venueid' => (int)$data->venueid,
                'instructorid' => (int)$data->instructorid,
                'applicantnote' => (string)(isset($data->applicantnote) ? $data->applicantnote : ''),
                'applicantid' => (int)$USER->id,
            );
            $appid = application_manager::submit($payload);
            redirect(
                $successurl,
                get_string('app_submit_success', 'local_tm_certification', $appid),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
        } catch (moodle_exception $e) {
            \core\notification::error($e->getMessage());
            $mform->set_data($data);
        }
    }

    $panelclass = 'aicc-panel';
    if ($introinside) {
        $panelclass .= ' aicc-my-courses__form';
    }
    $html = html_writer::start_div($panelclass);
    if ($introinside) {
        $html .= html_writer::tag(
            'p',
            s(get_string('app_apply_intro', 'local_tm_certification')),
            array('class' => 'aicc-panel__intro')
        );
    }
    $html .= $mform->render();
    $html .= html_writer::end_div();
    $html .= local_tm_certification_apply_script();
    return array(
        'blocked' => false,
        'html' => $html,
    );
}

/**
 * @return string
 */
function local_tm_certification_apply_blocked_html() {
    $html = html_writer::start_div('aicc-panel');
    $html .= dashboard_helper::render_alert(get_string('error_app_no_qualified_level', 'local_tm_certification'), 'warn');
    $html .= html_writer::div(
        html_writer::link(
            dashboard_helper::dashboard_landing_url(),
            get_string('nav_dashboard', 'local_tm_certification'),
            array('class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm')
        ),
        'aicc-page-actions'
    );
    $html .= html_writer::end_div();
    return $html;
}

/**
 * Venue and instructor selects follow the chosen level. Same script as before.
 *
 * @return string
 */
function local_tm_certification_apply_script() {
    $venuesbylevel = catalog_manager::venue_options_by_level();
    $instructorsbylevel = catalog_manager::instructor_options_by_level();
    $venuesjson = json_encode($venuesbylevel, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    $instjson = json_encode($instructorsbylevel, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    $nonevenue = json_encode(get_string('session_venue_none', 'local_tm_certification'), JSON_UNESCAPED_UNICODE);
    $choosevenue = json_encode(get_string('session_venue_choose', 'local_tm_certification'), JSON_UNESCAPED_UNICODE);
    $noneins = json_encode(get_string('session_instructor_none', 'local_tm_certification'), JSON_UNESCAPED_UNICODE);

    return html_writer::script("
(function() {
  try {
  var venueMap = $venuesjson || {};
  var instructorMap = $instjson || {};
  var noneVenue = $nonevenue;
  var chooseVenue = $choosevenue;
  var noneIns = $noneins;
  var levelSel = document.getElementById('id_certlevel');
  var venueSel = document.getElementById('id_venueid');
  var insSel = document.getElementById('id_instructorid');
  function fillSelect(sel, options, noneText) {
    if (!sel) return;
    var current = sel.value;
    sel.innerHTML = '';
    if (noneText !== null) {
      var opt = document.createElement('option');
      opt.value = '0';
      opt.textContent = noneText;
      sel.appendChild(opt);
    }
    Object.keys(options || {}).forEach(function(k) {
      var o = document.createElement('option');
      o.value = k;
      o.textContent = options[k];
      sel.appendChild(o);
    });
    var found = false;
    for (var i = 0; i < sel.options.length; i++) {
      if (sel.options[i].value === current) { found = true; break; }
    }
    if (found) { sel.value = current; }
    else if (noneText !== null) { sel.value = '0'; }
    else if (sel.options.length) { sel.selectedIndex = 0; }
  }
  function refreshByLevel() {
    if (!levelSel) return;
    var lv = levelSel.value;
    fillSelect(venueSel, venueMap[lv] || {}, lv ? chooseVenue : noneVenue);
    fillSelect(insSel, instructorMap[lv] || {}, noneIns);
  }
  if (levelSel) { levelSel.addEventListener('change', refreshByLevel); }
  refreshByLevel();
  } catch (e) {
    if (window.console && console.error) { console.error('tm_certification apply form script failed:', e); }
  }
})();
");
}

/**
 * Standalone apply.php page. Skipped when my_courses.php embeds the form.
 */
function local_tm_certification_apply_page() {
    global $OUTPUT, $PAGE;

    require_login();
    $context = context_system::instance();
    $PAGE->set_context($context);
    if (!permissions_manager::user_can_instruct() && !permissions_manager::user_can_manage()) {
        throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
    }

    $PAGE->set_url(new moodle_url('/local/tm_certification/apply.php'));
    $PAGE->set_pagelayout('standard');
    $PAGE->set_title(get_string('app_apply_title', 'local_tm_certification'));
    $PAGE->set_heading(get_string('app_apply_title', 'local_tm_certification'));
    dashboard_helper::prepare_shell_page();

    $landing = dashboard_helper::dashboard_landing_url();
    $rendered = local_tm_certification_apply_render(
        new moodle_url('/local/tm_certification/apply.php'),
        $landing,
        $landing,
        false
    );
    $subtitle = '';
    if (empty($rendered['blocked'])) {
        $subtitle = get_string('app_apply_intro', 'local_tm_certification');
    }

    echo $OUTPUT->header();
    echo dashboard_helper::open_shell(
        get_string('app_apply_title', 'local_tm_certification'),
        $subtitle,
        'my_courses'
    );
    echo $rendered['html'];
    echo dashboard_helper::close_shell();
    echo $OUTPUT->footer();
}

if (!defined('LOCAL_TM_CERT_APPLY_EMBED')) {
    local_tm_certification_apply_page();
}
