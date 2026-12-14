<?php
/**
 * Instructor "My courses" page: own sessions and own applications.
 *
 * Sessions are always limited to the current user's instructorid, including
 * when that user can also manage. This matches the instructor dashboard and
 * does not list every session.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/session_manager.php');
require_once(__DIR__ . '/application_manager.php');
require_once(__DIR__ . '/dashboard_helper.php');

class my_courses_view {

    const TAB_SESSIONS = 'sessions';
    const TAB_APPLY = 'apply';

    const PATH_ENROL = '/local/tm_certification/admin/enrol.php';
    const PATH_ROSTER = '/local/tm_certification/admin/roster.php';
    const PATH_PRACTICAL = '/local/tm_certification/admin/practical_scores.php';

    /**
     * Read tab and session filters from the request.
     *
     * Status text maps only onto session_manager::STATUS_OPEN and STATUS_ENDED.
     *
     * @return array{tab:string,q:string,status:string,level:string,year:int}
     */
    public static function state_from_request() {
        $tab = optional_param('tab', self::TAB_SESSIONS, PARAM_ALPHA);
        if ($tab !== self::TAB_APPLY) {
            $tab = self::TAB_SESSIONS;
        }

        $q = trim(optional_param('q', '', PARAM_TEXT));
        if (\core_text::strlen($q) > 200) {
            $q = \core_text::substr($q, 0, 200);
        }

        $status = optional_param('status', 'all', PARAM_ALPHA);
        if ($status !== 'open' && $status !== 'ended') {
            $status = 'all';
        }

        $level = optional_param('level', '', PARAM_ALPHANUMEXT);
        if ($level !== '' && !array_key_exists($level, session_manager::level_options())) {
            $level = '';
        }

        $year = optional_param('year', 0, PARAM_INT);
        if ($year < 0) {
            $year = 0;
        }

        return array(
            'tab' => $tab,
            'q' => $q,
            'status' => $status,
            'level' => $level,
            'year' => $year,
        );
    }

    /**
     * @param array $state
     * @param string|null $tab
     * @return array
     */
    public static function query_params(array $state, $tab = null) {
        if ($tab !== self::TAB_APPLY && $tab !== self::TAB_SESSIONS) {
            $tab = (isset($state['tab']) && $state['tab'] === self::TAB_APPLY)
                ? self::TAB_APPLY
                : self::TAB_SESSIONS;
        }
        return array(
            'tab' => $tab,
            'q' => isset($state['q']) ? (string)$state['q'] : '',
            'status' => isset($state['status']) ? (string)$state['status'] : 'all',
            'level' => isset($state['level']) ? (string)$state['level'] : '',
            'year' => isset($state['year']) ? (int)$state['year'] : 0,
        );
    }

    /**
     * @param array $state
     * @param string|null $tab
     * @return \moodle_url
     */
    public static function page_url(array $state, $tab = null) {
        return new \moodle_url('/local/tm_certification/my_courses.php', self::query_params($state, $tab));
    }

    /**
     * Back link to the sessions tab, keeping the current filters.
     *
     * @param array $state
     * @return \moodle_url
     */
    public static function back_url(array $state) {
        return self::page_url($state, self::TAB_SESSIONS);
    }

    /**
     * @param int $userid
     * @return \stdClass[]
     */
    public static function load_sessions($userid) {
        $userid = (int)$userid;
        if ($userid <= 0) {
            return array();
        }
        return session_manager::get_sessions(array(
            'instructorid' => $userid,
        ));
    }

    /**
     * Calendar year of a session start, in the user's timezone.
     *
     * @param int $timestamp
     * @return int
     */
    public static function calendar_year($timestamp) {
        static $tz = null;
        if ($tz === null) {
            if (method_exists('core_date', 'get_user_timezone_object')) {
                $tz = \core_date::get_user_timezone_object();
            } else {
                $tz = new \DateTimeZone(\core_date::get_user_timezone());
            }
        }
        $dt = new \DateTime('@' . (int)$timestamp);
        $dt->setTimezone($tz);
        return (int)$dt->format('Y');
    }

    /**
     * Years present on this instructor's sessions. Nothing is dropped for age.
     *
     * @param \stdClass[] $sessions
     * @param int $selected
     * @return int[]
     */
    public static function year_options(array $sessions, $selected = 0) {
        $years = array();
        foreach ($sessions as $session) {
            $year = self::calendar_year($session->starttime);
            if ($year > 0) {
                $years[$year] = $year;
            }
        }
        $selected = (int)$selected;
        if ($selected > 0 && !isset($years[$selected])) {
            $years[$selected] = $selected;
        }
        rsort($years, SORT_NUMERIC);
        return array_values($years);
    }

    /**
     * @param \stdClass $session
     * @param string $q
     * @return bool
     */
    public static function matches_query(\stdClass $session, $q) {
        $q = trim((string)$q);
        if ($q === '') {
            return true;
        }
        $name = \core_text::strtolower((string)$session->name);
        $needle = \core_text::strtolower($q);
        if ($needle !== '' && \core_text::strpos($name, $needle) !== false) {
            return true;
        }
        if (preg_match('/^\d+$/', $q)) {
            $id = (int)$session->id;
            if ($id === (int)$q) {
                return true;
            }
            if (strpos((string)$id, $q) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Open sessions first (soonest start), then ended sessions (latest start).
     *
     * @param \stdClass[] $sessions
     * @param array $state
     * @return \stdClass[]
     */
    public static function filter_and_sort(array $sessions, array $state) {
        $status = isset($state['status']) ? (string)$state['status'] : 'all';
        if ($status !== 'open' && $status !== 'ended') {
            $status = 'all';
        }
        $level = isset($state['level']) ? (string)$state['level'] : '';
        $year = isset($state['year']) ? (int)$state['year'] : 0;
        $q = isset($state['q']) ? (string)$state['q'] : '';

        $matched = array();
        foreach ($sessions as $session) {
            if ($status === 'open' && (int)$session->status !== session_manager::STATUS_OPEN) {
                continue;
            }
            if ($status === 'ended' && (int)$session->status !== session_manager::STATUS_ENDED) {
                continue;
            }
            if ($level !== '' && (string)$session->certlevel !== $level) {
                continue;
            }
            if ($year > 0 && self::calendar_year($session->starttime) !== $year) {
                continue;
            }
            if (!self::matches_query($session, $q)) {
                continue;
            }
            $matched[] = $session;
        }

        $open = array();
        $ended = array();
        $rest = array();
        foreach ($matched as $session) {
            if ((int)$session->status === session_manager::STATUS_OPEN) {
                $open[] = $session;
            } else if ((int)$session->status === session_manager::STATUS_ENDED) {
                $ended[] = $session;
            } else {
                $rest[] = $session;
            }
        }
        usort($open, function ($a, $b) {
            $cmp = ((int)$a->starttime <=> (int)$b->starttime);
            if ($cmp !== 0) {
                return $cmp;
            }
            return ((int)$a->id <=> (int)$b->id);
        });
        usort($ended, function ($a, $b) {
            $cmp = ((int)$b->starttime <=> (int)$a->starttime);
            if ($cmp !== 0) {
                return $cmp;
            }
            return ((int)$b->id <=> (int)$a->id);
        });
        usort($rest, function ($a, $b) {
            $cmp = ((int)$b->starttime <=> (int)$a->starttime);
            if ($cmp !== 0) {
                return $cmp;
            }
            return ((int)$b->id <=> (int)$a->id);
        });
        return array_merge($open, $ended, $rest);
    }

    /**
     * Same scripts as dashboard_helper::render_manage_session_row.
     * Filter query params stay on the link, plus returnurl back to this page.
     *
     * @param string $path
     * @param int $sessionid
     * @param array $state
     * @return \moodle_url
     */
    public static function tool_url($path, $sessionid, array $state) {
        return new \moodle_url($path, array(
            'sessionid' => (int)$sessionid,
            'q' => isset($state['q']) ? (string)$state['q'] : '',
            'status' => isset($state['status']) ? (string)$state['status'] : 'all',
            'level' => isset($state['level']) ? (string)$state['level'] : '',
            'year' => isset($state['year']) ? (int)$state['year'] : 0,
            'returnurl' => self::back_url($state)->out_as_local_url(false),
        ));
    }

    /**
     * @param int $userid
     * @param array $state
     * @param string $applyhtml
     * @return string
     */
    public static function render($userid, array $state, $applyhtml) {
        $html = \html_writer::start_div('aicc-my-courses');
        $html .= self::render_tabs($state);
        if ($state['tab'] === self::TAB_APPLY) {
            $html .= $applyhtml;
            $html .= self::render_applications((int)$userid);
        } else {
            $html .= self::render_sessions((int)$userid, $state);
        }
        $html .= \html_writer::end_div();
        return $html;
    }

    /**
     * @param array $state
     * @return string
     */
    private static function render_tabs(array $state) {
        $html = \html_writer::start_tag('nav', array(
            'class' => 'aicc-my-courses__tabs',
            'aria-label' => get_string('nav_my_courses', 'local_tm_certification'),
        ));
        $tabs = array(
            self::TAB_SESSIONS => get_string('my_courses_tab_sessions', 'local_tm_certification'),
            self::TAB_APPLY => get_string('my_courses_tab_create', 'local_tm_certification'),
        );
        foreach ($tabs as $tab => $label) {
            $attrs = array(
                'class' => 'aicc-my-courses__tab',
            );
            if ($state['tab'] === $tab) {
                $attrs['class'] .= ' is-active';
                $attrs['aria-current'] = 'page';
            }
            $html .= \html_writer::link(self::page_url($state, $tab), s($label), $attrs);
        }
        $html .= \html_writer::end_tag('nav');
        return $html;
    }

    /**
     * @param int $userid
     * @param array $state
     * @return string
     */
    private static function render_sessions($userid, array $state) {
        $all = self::load_sessions($userid);
        $years = self::year_options($all, $state['year']);
        $sessions = self::filter_and_sort($all, $state);

        $html = self::render_filters($state, $years);
        if (empty($sessions)) {
            $html .= \html_writer::start_div('aicc-panel aicc-my-courses__sessions');
            $html .= dashboard_helper::render_empty_state(
                get_string('my_courses_empty', 'local_tm_certification')
            );
            $html .= \html_writer::end_div();
            return $html;
        }

        $html .= \html_writer::start_tag('ul', array('class' => 'aicc-my-courses__list'));
        foreach ($sessions as $session) {
            $html .= \html_writer::tag(
                'li',
                self::render_session_row($session, $state),
                array('class' => 'aicc-my-courses__item')
            );
        }
        $html .= \html_writer::end_tag('ul');
        return $html;
    }

    /**
     * @param array $state
     * @param int[] $years
     * @return string
     */
    private static function render_filters(array $state, array $years) {
        $html = \html_writer::start_tag('form', array(
            'method' => 'get',
            'action' => (new \moodle_url('/local/tm_certification/my_courses.php'))->out(false),
            'class' => 'aicc-my-courses__filters',
        ));
        $html .= \html_writer::empty_tag('input', array(
            'type' => 'hidden',
            'name' => 'tab',
            'value' => self::TAB_SESSIONS,
        ));

        $searchid = 'aicc-my-courses-q';
        $html .= \html_writer::start_div('aicc-my-courses__field aicc-my-courses__field--search');
        $html .= \html_writer::label(
            get_string('my_courses_search', 'local_tm_certification'),
            $searchid,
            false,
            array('class' => 'aicc-my-courses__label')
        );
        $html .= \html_writer::empty_tag('input', array(
            'type' => 'search',
            'id' => $searchid,
            'name' => 'q',
            'value' => $state['q'],
            'maxlength' => 200,
            'placeholder' => get_string('my_courses_search', 'local_tm_certification'),
            'class' => 'aicc-my-courses__search',
        ));
        $html .= \html_writer::end_div();

        $statusid = 'aicc-my-courses-status';
        $statusoptions = array(
            'all' => get_string('my_courses_filter_all', 'local_tm_certification'),
            'open' => get_string('session_status_open', 'local_tm_certification'),
            'ended' => get_string('session_status_ended', 'local_tm_certification'),
        );
        $html .= self::filter_select(
            get_string('my_courses_filter_status', 'local_tm_certification'),
            $statusid,
            'status',
            $statusoptions,
            $state['status']
        );

        $levelid = 'aicc-my-courses-level';
        $leveloptions = array(
            '' => get_string('my_courses_filter_all', 'local_tm_certification'),
        );
        foreach (session_manager::level_options() as $key => $label) {
            $leveloptions[$key] = $label;
        }
        $html .= self::filter_select(
            get_string('my_courses_filter_level', 'local_tm_certification'),
            $levelid,
            'level',
            $leveloptions,
            $state['level']
        );

        $yearid = 'aicc-my-courses-year';
        $yearoptions = array(
            0 => get_string('my_courses_filter_all', 'local_tm_certification'),
        );
        foreach ($years as $year) {
            $yearoptions[(int)$year] = (string)(int)$year;
        }
        $html .= self::filter_select(
            get_string('my_courses_filter_year', 'local_tm_certification'),
            $yearid,
            'year',
            $yearoptions,
            (int)$state['year']
        );

        $html .= \html_writer::start_div('aicc-my-courses__field aicc-my-courses__field--submit');
        $html .= \html_writer::tag('button', get_string('search'), array(
            'type' => 'submit',
            'class' => 'aicc-btn aicc-btn--accent aicc-my-courses__submit',
        ));
        $html .= \html_writer::end_div();
        $html .= \html_writer::end_tag('form');
        return $html;
    }

    /**
     * @param string $label
     * @param string $id
     * @param string $name
     * @param array $options
     * @param mixed $selected
     * @return string
     */
    private static function filter_select($label, $id, $name, array $options, $selected) {
        $html = \html_writer::start_div('aicc-my-courses__field');
        $html .= \html_writer::label($label, $id, false, array('class' => 'aicc-my-courses__label'));
        $html .= \html_writer::select($options, $name, $selected, false, array(
            'id' => $id,
            'class' => 'aicc-my-courses__select',
        ));
        $html .= \html_writer::end_div();
        return $html;
    }

    /**
     * Instructor-dashboard session row. Institution stays on the roster page.
     *
     * @param \stdClass $session
     * @param array $state
     * @return string
     */
    private static function render_session_row(\stdClass $session, array $state) {
        $ended = session_manager::is_ended($session);
        $when = userdate((int)$session->starttime, get_string('strftimedatetimeshort', 'langconfig'));
        $venue = self::format_venue($session);
        $people = get_string(
            'dash_session_people',
            'local_tm_certification',
            session_manager::count_enrols((int)$session->id)
        );
        $subparts = array(
            s('#' . (int)$session->id),
            s($when),
        );
        if ($venue !== '') {
            $subparts[] = s($venue);
        }
        $subparts[] = s($people);
        $sub = implode(' · ', $subparts) . ' · ' . dashboard_helper::session_status_pill($session);

        $ops = \html_writer::start_div('tm-cert-ops');
        if (!$ended) {
            $ops .= \html_writer::link(
                self::tool_url(self::PATH_ENROL, $session->id, $state),
                get_string('dash_action_temp_enrol', 'local_tm_certification'),
                array('class' => 'aicc-btn aicc-btn--warn aicc-btn--sm')
            );
        }
        $ops .= \html_writer::link(
            self::tool_url(self::PATH_ROSTER, $session->id, $state),
            get_string('dash_action_roster', 'local_tm_certification'),
            array('class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm')
        );
        $ops .= \html_writer::link(
            self::tool_url(self::PATH_PRACTICAL, $session->id, $state),
            get_string('dash_action_practical', 'local_tm_certification'),
            array('class' => 'aicc-btn aicc-btn--primary aicc-btn--sm')
        );
        $ops .= \html_writer::end_div();

        $class = 'tm-cert-row aicc-data-row aicc-session-card aicc-my-courses__session';
        if ((int)$session->status === session_manager::STATUS_OPEN) {
            $class .= ' is-open';
        } else if ((int)$session->status === session_manager::STATUS_ENDED) {
            $class .= ' is-ended';
        }

        $html = \html_writer::start_div($class);
        $html .= \html_writer::start_div('aicc-my-courses__session-main');
        $html .= \html_writer::div(format_string($session->name), 'tm-cert-row-name');
        $html .= \html_writer::div($sub, 'tm-cert-row-sub');
        $html .= \html_writer::end_div();
        $html .= $ops;
        $html .= \html_writer::end_div();
        return $html;
    }

    /**
     * @param int $userid
     * @return string
     */
    private static function render_applications($userid) {
        $apps = application_manager::get_applications(array(
            'applicantid' => (int)$userid,
        ));
        $levels = session_manager::level_options();
        $statusopts = application_manager::status_options();

        $html = \html_writer::start_div('aicc-panel aicc-my-courses__apps');
        $html .= \html_writer::tag(
            'h2',
            get_string('dash_section_my_applications', 'local_tm_certification'),
            array('class' => 'aicc-panel__title')
        );
        if (empty($apps)) {
            $html .= dashboard_helper::render_empty_state(
                get_string('my_courses_apply_empty', 'local_tm_certification')
            );
            $html .= \html_writer::end_div();
            return $html;
        }

        $html .= \html_writer::start_tag('ul', array('class' => 'aicc-my-courses__list'));
        foreach ($apps as $app) {
            $html .= \html_writer::tag(
                'li',
                self::render_application_row($app, $levels, $statusopts),
                array('class' => 'aicc-my-courses__item')
            );
        }
        $html .= \html_writer::end_tag('ul');
        $html .= \html_writer::end_div();
        return $html;
    }

    /**
     * @param \stdClass $app
     * @param array $levels
     * @param array $statusopts
     * @return string
     */
    private static function render_application_row(\stdClass $app, array $levels, array $statusopts) {
        $venue = self::format_venue($app);
        $level = isset($levels[$app->certlevel]) ? $levels[$app->certlevel] : $app->certlevel;
        $name = '[' . $level . ']' . get_string('session_name_suffix', 'local_tm_certification');
        $when = userdate((int)$app->starttime, get_string('strftimedatetimeshort', 'langconfig'));
        $status = (int)$app->status;
        $statuslabel = isset($statusopts[$status]) ? $statusopts[$status] : '';
        $pill = dashboard_helper::render_pill(array(
            'label' => $statuslabel,
            'mod' => ($status === application_manager::STATUS_PENDING) ? '' : 'dim',
        ));

        $subparts = array(
            s('#' . (int)$app->id),
            s($when),
        );
        if ($venue !== '') {
            $subparts[] = s($venue);
        }
        $sub = implode(' · ', $subparts) . ' · ' . $pill;

        $html = \html_writer::start_div('tm-cert-row aicc-data-row aicc-session-card aicc-my-courses__app');
        $html .= \html_writer::start_div('aicc-my-courses__session-main');
        $html .= \html_writer::div(s($name), 'tm-cert-row-name');
        $html .= \html_writer::div($sub, 'tm-cert-row-sub');

        $anote = trim((string)(isset($app->applicantnote) ? $app->applicantnote : ''));
        if ($anote !== '') {
            $html .= \html_writer::div(
                s(get_string('app_applicant_note_short', 'local_tm_certification') . '：' . $anote),
                'tm-cert-row-sub'
            );
        }
        $mnote = trim((string)(isset($app->managernote) ? $app->managernote : ''));
        if ($mnote !== '') {
            $html .= \html_writer::div(
                s(get_string('app_manager_note_short', 'local_tm_certification') . '：' . $mnote),
                'tm-cert-row-sub'
            );
        }
        $html .= \html_writer::end_div();
        $html .= \html_writer::end_div();
        return $html;
    }

    /**
     * Same venue text as the dashboard session row. Not the roster institution column.
     *
     * @param \stdClass $row
     * @return string
     */
    private static function format_venue(\stdClass $row) {
        if (!empty($row->venuename) || !empty($row->venuecode)) {
            $code = isset($row->venuecode) ? (string)$row->venuecode : '';
            $name = isset($row->venuename) ? (string)$row->venuename : '';
            return trim($code . ' ' . $name);
        }
        if (!empty($row->venue)) {
            return (string)$row->venue;
        }
        return '';
    }
}
