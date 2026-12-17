<?php
/**
 * Instructor "My courses" page: own sessions only (R08).
 *
 * Sessions are always limited to the current user's instructorid, including
 * when that user can also manage. This matches the instructor dashboard and
 * does not list every session. Historical applications stay in DB but are
 * not listed on this page.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/session_manager.php');
require_once(__DIR__ . '/dashboard_helper.php');

class my_courses_view {

    const PATH_ENROL = '/local/tm_certification/admin/enrol.php';
    const PATH_ROSTER = '/local/tm_certification/admin/roster.php';
    const PATH_PRACTICAL = '/local/tm_certification/admin/practical_scores.php';
    const PATH_DELETE = '/local/tm_certification/admin/delete_session.php';

    /**
     * Read session filters from the request.
     *
     * Status text maps only onto session_manager::STATUS_OPEN and STATUS_ENDED.
     *
     * @return array{q:string,status:string,level:string,year:int}
     */
    public static function state_from_request() {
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
            'q' => $q,
            'status' => $status,
            'level' => $level,
            'year' => $year,
        );
    }

    /**
     * @param array $state
     * @return array
     */
    public static function query_params(array $state) {
        return array(
            'q' => isset($state['q']) ? (string)$state['q'] : '',
            'status' => isset($state['status']) ? (string)$state['status'] : 'all',
            'level' => isset($state['level']) ? (string)$state['level'] : '',
            'year' => isset($state['year']) ? (int)$state['year'] : 0,
        );
    }

    /**
     * @param array $state
     * @return \moodle_url
     */
    public static function page_url(array $state) {
        return new \moodle_url('/local/tm_certification/my_courses.php', self::query_params($state));
    }

    /**
     * Back link keeping the current filters.
     *
     * @param array $state
     * @return \moodle_url
     */
    public static function back_url(array $state) {
        return self::page_url($state);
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
     * @return string
     */
    public static function render($userid, array $state) {
        $html = \html_writer::start_div('aicc-my-courses');
        $html .= self::render_create_action();
        $html .= self::render_personal_stats((int)$userid, $state);
        $html .= self::render_sessions((int)$userid, $state);
        $html .= \html_writer::end_div();
        return $html;
    }

    /**
     * Personal R02 stats above the existing session list. Does not add a second list.
     *
     * @param int $userid
     * @param array $state
     * @return string
     */
    private static function render_personal_stats($userid, array $state) {
        require_once(__DIR__ . '/r02_stats.php');
        require_once(__DIR__ . '/dashboard_date_filter.php');
        $userid = (int)$userid;
        if ($userid <= 0) {
            return '';
        }
        $filter = dashboard_date_filter::from_request();
        $baseurl = self::page_url($state);
        $hidden = self::query_params($state);
        $stats = r02_stats::summary($userid, $filter['fromts'], $filter['tots'], true);

        $html = \html_writer::start_div('aicc-dash-stack aicc-my-courses__stats');
        $html .= dashboard_date_filter::render_form($baseurl, $filter, $hidden);
        $html .= dashboard_helper::render_r02_stat_cards($stats, $filter, $baseurl, true, $hidden, true);
        $exportparams = array_merge($hidden, dashboard_date_filter::url_params($filter, false));
        $exporturl = new \moodle_url('/local/tm_certification/my_courses_export.php', $exportparams);
        $html .= \html_writer::div(
            \html_writer::link(
                $exporturl,
                get_string('dash_stat_export_xlsx', 'local_tm_certification'),
                array('class' => 'aicc-btn aicc-btn--ghost')
            ),
            'aicc-actions'
        );
        if (($filter['stat'] ?? '') !== '') {
            $detail = r02_stats::details(
                $userid,
                $filter['stat'],
                $filter['fromts'],
                $filter['tots'],
                false
            );
            $html .= dashboard_helper::render_r02_detail(
                $filter['stat'],
                $detail['rows'],
                $filter,
                $baseurl,
                $hidden
            );
        }
        if ((int)$stats['attempts'] > 0 || (int)$stats['sessions'] > 0) {
            $html .= \html_writer::start_div('aicc-stat-charts');
            $html .= dashboard_helper::render_r02_monthly($stats['monthly']);
            $html .= dashboard_helper::render_r02_levels($stats['levels']);
            $html .= \html_writer::end_div();
        }
        $html .= \html_writer::end_div();
        return $html;
    }

    /**
     * Primary "New session" control above the list (R08).
     *
     * @return string
     */
    private static function render_create_action() {
        $createurl = new \moodle_url('/local/tm_certification/admin/edit_session.php');
        return \html_writer::div(
            \html_writer::link(
                $createurl,
                get_string('dash_action_create_session', 'local_tm_certification'),
                array('class' => 'aicc-btn aicc-btn--primary')
            ),
            'aicc-actions aicc-my-courses__create'
        );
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

        require_once(__DIR__ . '/session_delete_service.php');
        $deletevisible = session_delete_service::instructor_list_delete_visibility($sessions, (int)$userid);

        $html .= \html_writer::start_tag('ul', array('class' => 'aicc-my-courses__list'));
        foreach ($sessions as $session) {
            $showdelete = !empty($deletevisible[(int)$session->id]);
            $html .= \html_writer::tag(
                'li',
                self::render_session_row($session, $state, $showdelete),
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

        require_once(__DIR__ . '/dashboard_date_filter.php');
        $datefilter = dashboard_date_filter::from_request();
        foreach (dashboard_date_filter::url_params($datefilter, true) as $name => $value) {
            $html .= \html_writer::empty_tag('input', array(
                'type' => 'hidden',
                'name' => $name,
                'value' => (string)$value,
            ));
        }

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
     * @param bool $showdelete Precomputed by instructor_list_delete_visibility().
     * @return string
     */
    private static function render_session_row(\stdClass $session, array $state, $showdelete) {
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
        // Hide when the shared delete gate says this session cannot be deleted.
        // The delete page still re-checks eligibility, captcha, and audit rules.
        if ($showdelete) {
            $ops .= \html_writer::link(
                new \moodle_url(self::PATH_DELETE, array('id' => (int)$session->id)),
                get_string('session_delete', 'local_tm_certification'),
                array('class' => 'aicc-btn aicc-btn--danger aicc-btn--sm')
            );
        }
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
