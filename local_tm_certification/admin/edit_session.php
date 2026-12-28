<?php
/**
 * Create / edit a certification session (Admin + instructor create).
 *
 * Instructors may create sessions and may assign any qualified instructor.
 * Instructors may edit sessions they are assigned to or created. They do not
 * gain other admin capabilities through this page.
 *
 * @package    local_tm_certification
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/formslib.php');
require_once(__DIR__ . '/../classes/permissions_manager.php');
require_once(__DIR__ . '/../classes/session_manager.php');
require_once(__DIR__ . '/../classes/catalog_manager.php');
require_once(__DIR__ . '/../classes/dashboard_helper.php');

use local_tm_certification\catalog_manager;
use local_tm_certification\dashboard_helper;
use local_tm_certification\permissions_manager;
use local_tm_certification\session_manager;

require_login();

$canmanage = permissions_manager::user_can_manage();
$caninstruct = permissions_manager::user_can_instruct();
if (!$canmanage && !$caninstruct) {
    throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
}

$id = optional_param('id', 0, PARAM_INT);
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/tm_certification/admin/edit_session.php', $id ? ['id' => $id] : []));
$PAGE->set_pagelayout('standard');
$title = $id ? get_string('session_edit', 'local_tm_certification') : get_string('session_create', 'local_tm_certification');
$PAGE->set_title($title);
$PAGE->set_heading($title);
dashboard_helper::prepare_shell_page();

$session = null;
if ($id) {
    $session = session_manager::get_session($id);
    if (!$canmanage) {
        // Instructors may edit sessions they own (assigned or created).
        if (!session_manager::instructor_owns_session($session, (int)$USER->id)) {
            throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
        }
    }
}

$cancelurl = $canmanage
    ? new moodle_url('/local/tm_certification/admin/sessions.php')
    : new moodle_url('/local/tm_certification/my_courses.php');

/**
 * Shared create/edit form for Admin and instructors (R04 / R05).
 */
class local_tm_certification_session_form extends moodleform {
    protected function definition() {
        $mform = $this->_form;
        $choosetext = get_string('session_field_choose', 'local_tm_certification');
        $canmanage = !empty($this->_customdata['canmanage']);

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $levels = session_manager::level_options();
        $mform->addElement('select', 'certlevel', get_string('session_level', 'local_tm_certification'), $levels);
        $mform->setType('certlevel', PARAM_ALPHANUMEXT);
        $mform->addRule('certlevel', get_string('required'), 'required', null, 'client');

        if ($canmanage) {
            $mform->addElement('select', 'sessionkind', get_string('session_kind', 'local_tm_certification'), [
                session_manager::KIND_EXAM => get_string('session_kind_exam', 'local_tm_certification'),
                session_manager::KIND_INSTRUCTOR => get_string('session_kind_instructor', 'local_tm_certification'),
            ]);
            $mform->setType('sessionkind', PARAM_ALPHANUMEXT);
        } else {
            $existingsession = $this->_customdata['session'] ?? null;
            $lockedkind = $existingsession
                ? (string)($existingsession->sessionkind ?? session_manager::KIND_EXAM)
                : session_manager::KIND_EXAM;
            $mform->addElement('hidden', 'sessionkind', $lockedkind);
            $mform->setType('sessionkind', PARAM_ALPHANUMEXT);
        }

        $mform->addElement('static', 'name_preview', get_string('session_name', 'local_tm_certification'),
            get_string('session_name_auto_hint', 'local_tm_certification'));

        $mform->addElement('date_time_selector', 'starttime', get_string('session_start', 'local_tm_certification'));
        $mform->addElement('date_time_selector', 'endtime', get_string('session_end', 'local_tm_certification'));

        $venueopts = catalog_manager::venue_options_all_active();
        $venueopts = [0 => $choosetext] + $venueopts;
        $mform->addElement('select', 'venueid', get_string('session_venue', 'local_tm_certification'), $venueopts);
        $mform->setType('venueid', PARAM_INT);
        $mform->addRule('venueid', get_string('required'), 'nonzero', null, 'client');

        $instructoropts = catalog_manager::instructor_options_all();
        $instructoropts = [0 => $choosetext] + $instructoropts;
        $mform->addElement('select', 'instructorid', get_string('session_instructor', 'local_tm_certification'), $instructoropts);
        $mform->setType('instructorid', PARAM_INT);
        $mform->addRule('instructorid', get_string('required'), 'nonzero', null, 'client');

        // F04: instructors never see or control status; Admin keeps full control.
        if ($canmanage) {
            $mform->addElement('select', 'status', get_string('session_status', 'local_tm_certification'),
                session_manager::status_options());
            $mform->addElement('static', 'status_hint', '', get_string('session_status_hint', 'local_tm_certification'));
        }

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * List missing required fields with clear messages (R05).
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $missing = [];

        if (empty($data['certlevel']) || !array_key_exists((string)$data['certlevel'], session_manager::level_options())) {
            $missing[] = get_string('session_level', 'local_tm_certification');
            $errors['certlevel'] = get_string('error_session_field_required', 'local_tm_certification',
                get_string('session_level', 'local_tm_certification'));
        }
        $start = (int)($data['starttime'] ?? 0);
        $end = (int)($data['endtime'] ?? 0);
        if ($start <= 0) {
            $missing[] = get_string('session_start', 'local_tm_certification');
            $errors['starttime'] = get_string('error_session_field_required', 'local_tm_certification',
                get_string('session_start', 'local_tm_certification'));
        }
        if ($end <= 0) {
            $missing[] = get_string('session_end', 'local_tm_certification');
            $errors['endtime'] = get_string('error_session_field_required', 'local_tm_certification',
                get_string('session_end', 'local_tm_certification'));
        } else if ($start > 0 && $end <= $start) {
            $errors['endtime'] = get_string('error_session_time_invalid', 'local_tm_certification');
        }
        if ((int)($data['venueid'] ?? 0) <= 0) {
            $missing[] = get_string('session_venue', 'local_tm_certification');
            $errors['venueid'] = get_string('error_session_field_required', 'local_tm_certification',
                get_string('session_venue', 'local_tm_certification'));
        }
        if ((int)($data['instructorid'] ?? 0) <= 0) {
            $missing[] = get_string('session_instructor', 'local_tm_certification');
            $errors['instructorid'] = get_string('error_session_field_required', 'local_tm_certification',
                get_string('session_instructor', 'local_tm_certification'));
        }

        if (!empty($missing)) {
            $errors['_form'] = get_string('error_session_required_summary', 'local_tm_certification',
                implode('、', array_unique($missing)));
        }
        return $errors;
    }
}

$mform = new local_tm_certification_session_form(null, [
    'session' => $session,
    'canmanage' => $canmanage,
]);

if ($session) {
    $set = [
        'id' => $session->id,
        'certlevel' => $session->certlevel,
        'sessionkind' => (string)($session->sessionkind ?? session_manager::KIND_EXAM),
        'starttime' => $session->starttime,
        'endtime' => $session->endtime,
        'venueid' => (int)($session->venueid ?? 0),
        'instructorid' => $session->instructorid,
    ];
    if ($canmanage) {
        $set['status'] = $session->status;
    }
    $mform->set_data($set);
} else {
    $defaults = [
        'id' => 0,
        'starttime' => time() + DAYSECS,
        'endtime' => time() + DAYSECS + 4 * HOURSECS,
        'certlevel' => session_manager::LEVEL_BASIC,
        'sessionkind' => session_manager::KIND_EXAM,
        'venueid' => 0,
        'instructorid' => 0,
    ];
    if ($canmanage) {
        $defaults['status'] = session_manager::STATUS_OPEN;
    }
    if (!$canmanage) {
        $defaults['instructorid'] = (int)$USER->id;
    }
    $mform->set_data($defaults);
}

if ($mform->is_cancelled()) {
    redirect($cancelurl);
}

if ($data = $mform->get_data()) {
    $payload = [
        'certlevel' => $data->certlevel,
        'sessionkind' => $canmanage
            ? (string)($data->sessionkind ?? session_manager::KIND_EXAM)
            : (string)(($session && !empty($session->sessionkind))
                ? $session->sessionkind
                : session_manager::KIND_EXAM),
        'starttime' => $data->starttime,
        'endtime' => $data->endtime,
        'venueid' => (int)$data->venueid,
        'instructorid' => (int)$data->instructorid,
    ];
    try {
        // Bind posted id to the page URL id so hidden-field tampering cannot
        // turn "create" into "update other session" or switch edit targets.
        $postedid = (int)($data->id ?? 0);
        if ($postedid !== (int)$id) {
            throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
        }
        if ($postedid > 0) {
            $target = session_manager::get_session($postedid);
            if (!$canmanage && !session_manager::instructor_owns_session($target, (int)$USER->id)) {
                throw new moodle_exception('error_view_access_denied', 'local_tm_certification');
            }
            // F04: only Admin may change status; instructors keep existing status.
            if ($canmanage) {
                $payload['status'] = (int)$data->status;
            }
            session_manager::update_session($postedid, $payload);
            $sid = $postedid;
        } else {
            // F04: instructor create always opens as effective; ignore any posted status.
            $payload['status'] = $canmanage
                ? (int)$data->status
                : session_manager::STATUS_OPEN;
            $sid = session_manager::create_session($payload);
            require_once(__DIR__ . '/../classes/attendance_helper.php');
            \local_tm_certification\attendance_helper::ensure_attendance_slot_for_session($sid);
        }
        // Creator and assigned instructor both may open enrol/roster tools.
        $mycoursesurl = new moodle_url('/local/tm_certification/my_courses.php');
        $savedsession = session_manager::get_session($sid);
        $canopensessiontools = $canmanage
            || session_manager::instructor_can_manage_session($savedsession, (int)$USER->id);
        $returnlocal = $mycoursesurl->out_as_local_url(false);
        if ($postedid > 0) {
            // Edit existing: roster when allowed, else my courses.
            $successurl = $canopensessiontools
                ? new moodle_url('/local/tm_certification/admin/roster.php', [
                    'sessionid' => $sid,
                    'returnurl' => $returnlocal,
                ])
                : $cancelurl;
        } else if ($canopensessiontools) {
            $successurl = new moodle_url('/local/tm_certification/admin/enrol.php', [
                'sessionid' => $sid,
                'returnurl' => $returnlocal,
            ]);
        } else {
            $successurl = $mycoursesurl;
        }
        redirect(
            $successurl,
            get_string('session_saved', 'local_tm_certification'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    } catch (moodle_exception $e) {
        \core\notification::error($e->getMessage());
        $mform->set_data($data);
    }
}

$levelnames = session_manager::level_options();
$venuemap = catalog_manager::venue_options_by_level();
$instrmap = catalog_manager::instructor_options_by_level();

$navkey = $canmanage ? 'sessions' : 'my_courses';
echo $OUTPUT->header();
echo dashboard_helper::open_shell($title, '', $navkey);
echo html_writer::start_div('aicc-panel');
echo dashboard_helper::render_alert(get_string('session_name_fixed_rule', 'local_tm_certification'), 'info');
$mform->display();
echo html_writer::end_div();

$venuejson = json_encode($venuemap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
$instrjson = json_encode($instrmap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
$namejson = json_encode($levelnames, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
$prefix = json_encode(get_string('session_name_prefix', 'local_tm_certification'));
$suffix = json_encode(get_string('session_name_suffix', 'local_tm_certification'));
$instructorsuffix = json_encode(get_string('session_name_instructor_suffix', 'local_tm_certification'));
$choose = json_encode(get_string('session_field_choose', 'local_tm_certification'));

echo html_writer::script("
(function() {
  try {
  var venueMap = $venuejson || {};
  var instructorMap = $instrjson || {};
  var levelNames = $namejson || {};
  var prefix = $prefix;
  var suffix = $suffix;
  var instructorSuffix = $instructorsuffix;
  var chooseText = $choose;
  var kindSel = document.getElementById('id_sessionkind');

  var levelSel = document.getElementById('id_certlevel');
  var venueSel = document.getElementById('id_venueid');
  var insSel = document.getElementById('id_instructorid');
  var preview = document.getElementById('id_name_preview')
    || document.querySelector('#fitem_id_name_preview .form-control-static');

  function fillSelect(sel, options, placeholder) {
    if (!sel) return;
    var current = sel.value;
    sel.innerHTML = '';
    var opt = document.createElement('option');
    opt.value = '0';
    opt.textContent = placeholder;
    sel.appendChild(opt);
    Object.keys(options || {}).forEach(function(k) {
      var o = document.createElement('option');
      o.value = k;
      o.textContent = options[k];
      sel.appendChild(o);
    });
    var found = false;
    for (var i = 0; i < sel.options.length; i++) {
      if (sel.options[i].value === current) {
        found = true;
        break;
      }
    }
    sel.value = found ? current : '0';
  }

  function refreshByLevel() {
    if (!levelSel) return;
    var lv = levelSel.value;
    fillSelect(venueSel, venueMap[lv] || {}, chooseText);
    fillSelect(insSel, instructorMap[lv] || {}, chooseText);
    if (preview) {
      var label = levelNames[lv] || lv;
      var namesuffix = (kindSel && kindSel.value === 'instructor') ? instructorSuffix : suffix;
      preview.textContent = prefix + label + ']' + namesuffix;
    }
  }

  if (levelSel) {
    levelSel.addEventListener('change', refreshByLevel);
  }
  if (kindSel) {
    kindSel.addEventListener('change', refreshByLevel);
  }
  refreshByLevel();
  } catch (e) {
    if (window.console && console.error) {
      console.error('tm_certification session form script failed:', e);
    }
  }
})();
");

echo dashboard_helper::close_shell();
echo $OUTPUT->footer();
