<?php
/**
 * Permission and save behaviour shared by edit_session.php and My courses.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/session_form.php');
require_once(__DIR__ . '/session_required.php');
require_once(__DIR__ . '/session_manager.php');
require_once(__DIR__ . '/catalog_manager.php');
require_once(__DIR__ . '/permissions_manager.php');
require_once(__DIR__ . '/dashboard_helper.php');

class session_edit {

    /**
     * Managers may open any session. Instructors may create, and may edit
     * only a session assigned to themselves.
     *
     * @param \stdClass|null $session null when creating
     * @return bool
     */
    public static function user_can_open($session) {
        global $USER;
        if (permissions_manager::user_can_manage()) {
            return true;
        }
        if (!permissions_manager::user_can_instruct()) {
            return false;
        }
        if ($session === null) {
            return true;
        }
        return (int)$session->instructorid === (int)$USER->id;
    }

    /**
     * Render the form. Redirects on cancel and on a successful save.
     *
     * @param \stdClass|null $session
     * @param \moodle_url $actionurl
     * @param \moodle_url $cancelurl
     * @param bool $preselectself
     * @param bool $showdirectintro Instructor create copy. Omit on the admin screen.
     * @return string
     */
    public static function render_inner(
        $session,
        \moodle_url $actionurl,
        \moodle_url $cancelurl,
        $preselectself,
        $showdirectintro
    ) {
        global $USER;

        $mform = new \local_tm_certification_session_form($actionurl, array('session' => $session));
        if ($session) {
            $mform->set_data(array(
                'id' => $session->id,
                'certlevel' => $session->certlevel,
                'starttime' => $session->starttime,
                'endtime' => $session->endtime,
                'venueid' => (int)(isset($session->venueid) ? $session->venueid : 0),
                'instructorid' => $session->instructorid,
                'status' => $session->status,
            ));
        } else {
            $defaults = array(
                'id' => 0,
                'starttime' => time() + DAYSECS,
                'endtime' => time() + DAYSECS + 4 * HOURSECS,
                'status' => session_manager::STATUS_OPEN,
                'certlevel' => session_manager::LEVEL_BASIC,
                'venueid' => 0,
                'instructorid' => 0,
            );
            if ($preselectself) {
                $defaults['instructorid'] = (int)$USER->id;
            }
            $mform->set_data($defaults);
        }

        if ($mform->is_cancelled()) {
            redirect($cancelurl);
        }

        if ($data = $mform->get_data()) {
            try {
                self::save($data);
            } catch (\moodle_exception $e) {
                if (!empty($e->errorcode) && $e->errorcode === 'error_view_access_denied') {
                    throw $e;
                }
                \core\notification::error($e->getMessage());
                $mform->set_data($data);
            }
        }

        $html = '';
        if ($showdirectintro && !$session) {
            $html .= dashboard_helper::render_alert(
                get_string('session_create_direct_intro', 'local_tm_certification'),
                'info'
            );
        }
        $html .= dashboard_helper::render_alert(
            get_string('session_name_fixed_rule', 'local_tm_certification'),
            'info'
        );

        $summary = (string)$mform->requirementmessage;
        $attrs = array(
            'id' => 'aicc-session-required-summary',
            'role' => 'alert',
            'aria-live' => 'assertive',
        );
        if ($summary === '') {
            $attrs['hidden'] = 'hidden';
        }
        $html .= \html_writer::div(s($summary), 'aicc-alert aicc-alert--error', $attrs);
        $html .= $mform->render();
        $html .= self::client_script();
        return $html;
    }

    /**
     * @param \stdClass $data
     * @return void
     */
    private static function save($data) {
        global $USER;

        $id = (int)$data->id;
        if ($id > 0) {
            $existing = session_manager::get_session($id);
            if (!self::user_can_open($existing)) {
                throw new \moodle_exception('error_view_access_denied', 'local_tm_certification');
            }
        } else if (!self::user_can_open(null)) {
            throw new \moodle_exception('error_view_access_denied', 'local_tm_certification');
        }

        $payload = array(
            'certlevel' => $data->certlevel,
            'starttime' => $data->starttime,
            'endtime' => $data->endtime,
            'venueid' => (int)$data->venueid,
            'instructorid' => (int)$data->instructorid,
            'status' => (int)$data->status,
        );

        if ($id > 0) {
            session_manager::update_session($id, $payload);
            $sid = $id;
        } else {
            $sid = session_manager::create_session($payload);
            require_once(__DIR__ . '/attendance_helper.php');
            attendance_helper::ensure_attendance_slot_for_session($sid);
        }

        $rosterparams = array('sessionid' => $sid);
        if (!permissions_manager::user_can_manage()) {
            $rosterparams['returnurl'] = (new \moodle_url('/local/tm_certification/my_courses.php'))->out_as_local_url(false);
        }
        $roster = new \moodle_url('/local/tm_certification/admin/roster.php', $rosterparams);
        if (permissions_manager::user_can_manage() || (int)$payload['instructorid'] === (int)$USER->id) {
            redirect(
                $roster,
                get_string('session_saved', 'local_tm_certification'),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
        }
        redirect(
            new \moodle_url('/local/tm_certification/my_courses.php'),
            get_string('session_saved', 'local_tm_certification'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }

    /**
     * Keep id maps as JSON objects even when the ids are sequential.
     *
     * @param mixed $value
     * @return mixed
     */
    private static function object_tree($value) {
        if (!is_array($value)) {
            return $value;
        }
        $obj = new \stdClass();
        foreach ($value as $key => $item) {
            $obj->{(string)$key} = self::object_tree($item);
        }
        return $obj;
    }

    /**
     * Client checks mirror session_required::missing_keys() and time_order_invalid().
     *
     * @return string
     */
    private static function client_script() {
        $levels = session_manager::level_options();
        $payload = array(
            'venueMap' => self::object_tree(catalog_manager::venue_options_by_level()),
            'instructorMap' => self::object_tree(catalog_manager::instructor_options_by_level()),
            'venueLabels' => self::object_tree(catalog_manager::venue_options_all_active()),
            'instructorLabels' => self::object_tree(catalog_manager::instructor_options_all()),
            'levelNames' => self::object_tree($levels),
            'levelKeys' => array_keys($levels),
            'labels' => self::object_tree(array(
                'certlevel' => get_string('session_level', 'local_tm_certification'),
                'starttime' => get_string('session_start', 'local_tm_certification'),
                'endtime' => get_string('session_end', 'local_tm_certification'),
                'venueid' => get_string('session_venue', 'local_tm_certification'),
                'instructorid' => get_string('session_instructor', 'local_tm_certification'),
            )),
            'order' => session_required::field_order(),
            'listsep' => get_string('listsep', 'langconfig'),
            'template' => get_string('error_session_fields_missing', 'local_tm_certification', '___A___'),
            'timeInvalid' => get_string('error_session_time_invalid', 'local_tm_certification'),
            'chooseVenue' => get_string('session_venue_choose', 'local_tm_certification'),
            'chooseInstructor' => get_string('session_instructor_choose', 'local_tm_certification'),
            'prefix' => get_string('session_name_prefix', 'local_tm_certification'),
            'suffix' => get_string('session_name_suffix', 'local_tm_certification'),
        );
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        if ($json === false) {
            $json = '{}';
        }

        return \html_writer::script(
            "(function() {\n"
            . "  try {\n"
            . "  var cfg = $json || {};\n"
            . "  var levelSel = document.getElementById('id_certlevel');\n"
            . "  var venueSel = document.getElementById('id_venueid');\n"
            . "  var insSel = document.getElementById('id_instructorid');\n"
            . "  var preview = document.getElementById('id_name_preview');\n"
            . "  var summary = document.getElementById('aicc-session-required-summary');\n"
            . "  function fillSelect(sel, options, chooseText, labels) {\n"
            . "    if (!sel) return;\n"
            . "    var current = sel.value;\n"
            . "    sel.innerHTML = '';\n"
            . "    var opt = document.createElement('option');\n"
            . "    opt.value = '0';\n"
            . "    opt.textContent = chooseText;\n"
            . "    sel.appendChild(opt);\n"
            . "    Object.keys(options || {}).forEach(function(k) {\n"
            . "      var o = document.createElement('option');\n"
            . "      o.value = k;\n"
            . "      o.textContent = options[k];\n"
            . "      sel.appendChild(o);\n"
            . "    });\n"
            . "    var found = false;\n"
            . "    for (var i = 0; i < sel.options.length; i++) {\n"
            . "      if (sel.options[i].value === current) { found = true; break; }\n"
            . "    }\n"
            . "    if (!found && current && current !== '0') {\n"
            . "      var keep = document.createElement('option');\n"
            . "      keep.value = current;\n"
            . "      keep.textContent = (labels && labels[current]) ? labels[current] : current;\n"
            . "      sel.appendChild(keep);\n"
            . "      found = true;\n"
            . "    }\n"
            . "    sel.value = found ? current : '0';\n"
            . "  }\n"
            . "  function refreshByLevel() {\n"
            . "    if (!levelSel) return;\n"
            . "    var lv = levelSel.value;\n"
            . "    fillSelect(venueSel, (cfg.venueMap || {})[lv] || {}, cfg.chooseVenue, cfg.venueLabels);\n"
            . "    fillSelect(insSel, (cfg.instructorMap || {})[lv] || {}, cfg.chooseInstructor, cfg.instructorLabels);\n"
            . "    if (preview) {\n"
            . "      var label = (cfg.levelNames || {})[lv] || lv;\n"
            . "      preview.textContent = (cfg.prefix || '') + label + ']' + (cfg.suffix || '');\n"
            . "    }\n"
            . "  }\n"
            . "  function readPart(prefix, part) {\n"
            . "    var el = document.querySelector('[name=\"' + prefix + '[' + part + ']\"]');\n"
            . "    if (!el) return null;\n"
            . "    var n = parseInt(el.value, 10);\n"
            . "    return isNaN(n) ? null : n;\n"
            . "  }\n"
            . "  function readStamp(prefix) {\n"
            . "    var enabled = document.querySelector('[name=\"' + prefix + '[enabled]\"]');\n"
            . "    if (enabled && !enabled.checked) return 0;\n"
            . "    var year = readPart(prefix, 'year');\n"
            . "    var month = readPart(prefix, 'month');\n"
            . "    var day = readPart(prefix, 'day');\n"
            . "    var hour = readPart(prefix, 'hour');\n"
            . "    var minute = readPart(prefix, 'minute');\n"
            . "    if (year === null || month === null || day === null) return null;\n"
            . "    if (!year || !month || !day) return 0;\n"
            . "    return new Date(year, month - 1, day, hour || 0, minute || 0, 0, 0).getTime();\n"
            . "  }\n"
            . "  function levelAllowed(value) {\n"
            . "    var keys = cfg.levelKeys || [];\n"
            . "    for (var i = 0; i < keys.length; i++) {\n"
            . "      if (keys[i] === value) return true;\n"
            . "    }\n"
            . "    return false;\n"
            . "  }\n"
            . "  function missingKeys() {\n"
            . "    var missing = [];\n"
            . "    var level = levelSel ? levelSel.value : '';\n"
            . "    if (!level || !levelAllowed(level)) missing.push('certlevel');\n"
            . "    var start = readStamp('starttime');\n"
            . "    var end = readStamp('endtime');\n"
            . "    var orderbad = false;\n"
            . "    if (start !== null && end !== null) {\n"
            . "      orderbad = start > 0 && end > 0 && end <= start;\n"
            . "      if (start <= 0 || orderbad) missing.push('starttime');\n"
            . "      if (end <= 0 || orderbad) missing.push('endtime');\n"
            . "    }\n"
            . "    if (!venueSel || String(venueSel.value) === '0' || String(venueSel.value) === '') missing.push('venueid');\n"
            . "    if (!insSel || String(insSel.value) === '0' || String(insSel.value) === '') missing.push('instructorid');\n"
            . "    return {keys: missing, orderbad: orderbad};\n"
            . "  }\n"
            . "  function summaryText(found) {\n"
            . "    var labels = cfg.labels || {};\n"
            . "    var order = cfg.order || [];\n"
            . "    var names = [];\n"
            . "    for (var i = 0; i < order.length; i++) {\n"
            . "      if (found.keys.indexOf(order[i]) !== -1 && labels[order[i]]) names.push(labels[order[i]]);\n"
            . "    }\n"
            . "    var text = '';\n"
            . "    if (names.length && cfg.template) {\n"
            . "      text = String(cfg.template).split('___A___').join(names.join(cfg.listsep || ', '));\n"
            . "    }\n"
            . "    if (found.orderbad && cfg.timeInvalid) {\n"
            . "      text = text ? (text + ' ' + cfg.timeInvalid) : cfg.timeInvalid;\n"
            . "    }\n"
            . "    return text;\n"
            . "  }\n"
            . "  function onSubmit(ev) {\n"
            . "    var submitter = (ev && ev.submitter) ? ev.submitter : document.activeElement;\n"
            . "    if (submitter && (submitter.name === 'cancel' || submitter.id === 'id_cancel')) return;\n"
            . "    var found = missingKeys();\n"
            . "    var text = summaryText(found);\n"
            . "    if (!text) return;\n"
            . "    if (summary) {\n"
            . "      summary.hidden = false;\n"
            . "      summary.textContent = text;\n"
            . "    }\n"
            . "    if (ev) {\n"
            . "      ev.preventDefault();\n"
            . "      if (ev.stopImmediatePropagation) ev.stopImmediatePropagation();\n"
            . "    }\n"
            . "  }\n"
            . "  if (levelSel) levelSel.addEventListener('change', refreshByLevel);\n"
            . "  refreshByLevel();\n"
            . "  var form = levelSel;\n"
            . "  while (form && form.tagName !== 'FORM') form = form.parentNode;\n"
            . "  if (form) form.addEventListener('submit', onSubmit, true);\n"
            . "  } catch (e) {\n"
            . "    if (window.console && console.error) console.error('tm_certification session form script failed:', e);\n"
            . "  }\n"
            . "})();\n"
        );
    }
}
