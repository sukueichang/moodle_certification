<?php
/**
 * Shared create / edit session form for administrators and instructors.
 *
 * @package    local_tm_certification
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');
require_once(__DIR__ . '/session_required.php');
require_once(__DIR__ . '/session_manager.php');
require_once(__DIR__ . '/catalog_manager.php');

use local_tm_certification\catalog_manager;
use local_tm_certification\session_manager;
use local_tm_certification\session_required;

/**
 * Same fields as the administrator session screen.
 */
class local_tm_certification_session_form extends moodleform {

    /** @var string Summary of missing required fields after validation. */
    public $requirementmessage = '';

    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $levels = session_manager::level_options();
        $mform->addElement('select', 'certlevel', get_string('session_level', 'local_tm_certification'), $levels);
        $mform->setType('certlevel', PARAM_ALPHANUMEXT);
        $mform->addRule(
            'certlevel',
            get_string('error_session_level_invalid', 'local_tm_certification'),
            'required',
            null,
            'client'
        );

        $mform->addElement(
            'static',
            'name_preview',
            get_string('session_name', 'local_tm_certification'),
            get_string('session_name_auto_hint', 'local_tm_certification')
        );

        $mform->addElement('date_time_selector', 'starttime', get_string('session_start', 'local_tm_certification'));
        $mform->addElement('date_time_selector', 'endtime', get_string('session_end', 'local_tm_certification'));

        $choosevenue = get_string('session_venue_choose', 'local_tm_certification');
        $venueopts = array(0 => $choosevenue) + catalog_manager::venue_options_all_active();
        $mform->addElement('select', 'venueid', get_string('session_venue', 'local_tm_certification'), $venueopts);
        $mform->setType('venueid', PARAM_INT);
        $mform->addRule(
            'venueid',
            get_string('error_session_venue_required', 'local_tm_certification'),
            'nonzero',
            null,
            'client'
        );

        $chooseinstructor = get_string('session_instructor_choose', 'local_tm_certification');
        $instructoropts = array(0 => $chooseinstructor) + catalog_manager::instructor_options_all();
        $mform->addElement(
            'select',
            'instructorid',
            get_string('session_instructor', 'local_tm_certification'),
            $instructoropts
        );
        $mform->setType('instructorid', PARAM_INT);
        $mform->addRule(
            'instructorid',
            get_string('error_session_instructor_required', 'local_tm_certification'),
            'nonzero',
            null,
            'client'
        );

        $mform->addElement(
            'select',
            'status',
            get_string('session_status', 'local_tm_certification'),
            session_manager::status_options()
        );
        $mform->addElement('static', 'status_hint', '', get_string('session_status_hint', 'local_tm_certification'));

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $levels = session_manager::level_options();
        $this->requirementmessage = session_required::message($data, $levels);
        $keys = session_required::missing_keys($data, $levels);
        if ($this->requirementmessage === '' || !$keys) {
            return $errors;
        }

        if (in_array('certlevel', $keys, true) && empty($errors['certlevel'])) {
            $errors['certlevel'] = get_string('error_session_level_invalid', 'local_tm_certification');
        }
        if (in_array('starttime', $keys, true) || in_array('endtime', $keys, true)) {
            if (empty($errors['endtime'])) {
                $errors['endtime'] = get_string('error_session_time_invalid', 'local_tm_certification');
            }
        }
        if (in_array('venueid', $keys, true) && empty($errors['venueid'])) {
            $errors['venueid'] = get_string('error_session_venue_required', 'local_tm_certification');
        }
        if (in_array('instructorid', $keys, true) && empty($errors['instructorid'])) {
            $errors['instructorid'] = get_string('error_session_instructor_required', 'local_tm_certification');
        }
        return $errors;
    }
}
