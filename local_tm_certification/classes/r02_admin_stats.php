<?php
/**
 * Admin-only R02 management statistics.
 *
 * Shared certification counts stay in r02_stats. This class covers students,
 * instructors, physical venues, and sessions. It does not write.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/r02_stats.php');
require_once(__DIR__ . '/r02_cohort.php');
require_once(__DIR__ . '/instructor_stats.php');
require_once(__DIR__ . '/catalog_manager.php');
require_once(__DIR__ . '/session_manager.php');
require_once(__DIR__ . '/permissions_manager.php');
require_once(__DIR__ . '/assessment_manager.php');
require_once(__DIR__ . '/candidate_manager.php');

class r02_admin_stats {

    /**
     * Existing qualification UI has valid / expired / pending only.
     * "Expiring" is a valid unified qualification whose expiry is within this window.
     */
    const EXPIRING_DAYS = 90;

    /**
     * @param int|null $fromts
     * @param int|null $tots
     * @return array
     */
    public static function summary($fromts = null, $tots = null) {
        $studentall = self::student_rows('', $fromts, $tots, false);
        $instructorall = self::instructor_rows('', $fromts, $tots, '', '', '');
        $venueall = self::venue_rows('', $fromts, $tots, '', '', '');
        $students = self::asof_rows($studentall, $tots);
        $instructorsasof = self::asof_rows($instructorall, $tots);
        $venues = self::asof_rows($venueall, $tots);
        $sessions = self::session_rows('', $fromts, $tots, '', '', true);

        $newstudents = 0;
        foreach ($studentall as $row) {
            if (!empty($row['new_in_period'])) {
                $newstudents++;
            }
        }
        $newinstructors = 0;
        $valid = 0;
        $expiring = 0;
        $expired = 0;
        $activeinst = 0;
        $inactiveinst = 0;
        foreach ($instructorall as $row) {
            if (!empty($row['new_in_period'])) {
                $newinstructors++;
            }
            // Qualification cards stay current-state and ignore the date window.
            // The three statuses are mutually exclusive.
            if ($row['qual'] === 'valid') {
                $valid++;
            } else if ($row['qual'] === 'expiring') {
                $expiring++;
            } else if ($row['qual'] === 'expired') {
                $expired++;
            }
            if (!empty($row['in_pool'])) {
                if (!empty($row['active'])) {
                    $activeinst++;
                } else {
                    $inactiveinst++;
                }
            }
        }

        $cities = [];
        $activevenues = 0;
        $inactivevenues = 0;
        $newvenues = 0;
        foreach ($venueall as $row) {
            if (!empty($row['new_in_period'])) {
                $newvenues++;
            }
        }
        foreach ($venues as $row) {
            $city = (string)$row['city'];
            if ($city === '') {
                $city = get_string('dash_admin_city_unknown', 'local_tm_certification');
            }
            if (!isset($cities[$city])) {
                $cities[$city] = 0;
            }
            $cities[$city]++;
            if (!empty($row['in_pool'])) {
                if (!empty($row['active'])) {
                    $activevenues++;
                } else {
                    $inactivevenues++;
                }
            }
        }
        ksort($cities, SORT_STRING);

        $bylevel = [];
        foreach (session_manager::level_options() as $code => $label) {
            $bylevel[$code] = 0;
        }
        $open = 0;
        $ended = 0;
        foreach ($sessions as $row) {
            $level = (string)$row['certlevel'];
            if (!isset($bylevel[$level])) {
                $bylevel[$level] = 0;
            }
            $bylevel[$level]++;
            if ((int)$row['status'] === session_manager::STATUS_ENDED) {
                $ended++;
            } else {
                $open++;
            }
        }

        return [
            'students' => count($students),
            'students_new' => $newstudents,
            'students_unknown' => self::unknown_date_count($studentall),
            'instructors' => count($instructorsasof),
            'instructors_new' => $newinstructors,
            'instructors_unknown' => self::unknown_date_count($instructorall),
            'instructors_valid' => $valid,
            'instructors_expiring' => $expiring,
            'instructors_expired' => $expired,
            'instructors_active' => $activeinst,
            'instructors_inactive' => $inactiveinst,
            'venues' => count($venues),
            'venues_new' => $newvenues,
            'venues_unknown' => self::unknown_date_count($venueall),
            'venues_active' => $activevenues,
            'venues_inactive' => $inactivevenues,
            'cities' => $cities,
            'sessions_total' => count($sessions),
            'sessions_by_level' => $bylevel,
            'sessions_open' => $open,
            'sessions_ended' => $ended,
        ];
    }

    /**
     * @param string $q
     * @param int|null $fromts
     * @param int|null $tots
     * @param bool $onlynew
     * @return array
     */
    public static function student_rows($q, $fromts, $tots, $onlynew, $asof = false) {
        $q = self::normalize_query($q);
        $seen = self::migrated_ids('user');
        $first = [];
        $sources = [];

        foreach (self::role_userids(permissions_manager::CFG_ROLES_EXAMINEE) as $userid) {
            self::touch_student($first, $sources, $userid, 0, 'role', $seen);
        }
        // Candidate bind/import timestamps are not an original student date.
        self::touch_table_users($first, $sources, 'local_tm_cert_candidates', 'userid', 'timecreated', 'candidate', $seen, true);
        self::touch_enrol_students($first, $sources, $seen);
        self::touch_rollcall_students($first, $sources, $seen);
        self::touch_certificate_students($first, $sources, $seen);
        self::touch_quiz_students($first, $sources, $seen);

        $users = self::load_users(array_keys($first));
        self::fill_student_account_dates($first, $users, $seen);
        $candidates = candidate_manager::get_candidate_ids_for_users(array_keys($first));
        $rows = [];
        foreach ($first as $userid => $ts) {
            if (!isset($users[$userid])) {
                continue;
            }
            $user = $users[$userid];
            $fullname = fullname($user);
            $username = (string)$user->username;
            $candidate = isset($candidates[$userid]) ? (string)$candidates[$userid] : '';
            if ($q !== '' && !self::matches_text($q, [$fullname, $username, $candidate])) {
                continue;
            }
            $new = ($ts > 0 && r02_cohort::in_window($ts, $fromts, $tots));
            if ($onlynew && !$new) {
                continue;
            }
            if ($asof && !self::in_pool($ts, $tots)) {
                continue;
            }
            $rows[] = [
                'userid' => (int)$userid,
                'fullname' => $fullname,
                'username' => $username,
                'candidateid' => $candidate,
                'first_ts' => (int)$ts,
                'sources' => self::student_source_labels(array_keys($sources[$userid])),
                'new_in_period' => $new,
                'migrated' => isset($seen[$userid]),
            ];
        }
        usort($rows, static function ($a, $b) {
            return strcasecmp($a['fullname'], $b['fullname']);
        });
        return $rows;
    }

    /**
     * Per-instructor results use the same personal scope as My courses.
     * A userid+level retake taught by another instructor is counted in that
     * instructor's own rows. Site-wide unique totals are not the sum of these rows.
     *
     * @param string $q
     * @param int|null $fromts
     * @param int|null $tots
     * @param string $level
     * @param string $qual valid|expiring|expired|pending|''
     * @param string $activity active|inactive|''
     * @return array
     */
    public static function instructor_rows($q, $fromts, $tots, $level, $qual, $activity, $onlynew = false, $asof = false) {
        $q = self::normalize_query($q);
        $users = catalog_manager::get_instructor_users_from_mapping(0);
        $migrated = self::migrated_ids('user');
        $activeids = self::active_instructor_ids($fromts, $tots);
        $rows = [];
        foreach ($users as $user) {
            $userid = (int)$user->id;
            $fullname = fullname($user);
            $email = isset($user->email) ? (string)$user->email : '';
            $username = isset($user->username) ? (string)$user->username : '';
            if ($q !== '' && !self::matches_text($q, [$fullname, $email, $username])) {
                continue;
            }
            $levels = catalog_manager::get_user_instructor_levels($userid);
            if ($level !== '' && !in_array($level, $levels, true)) {
                continue;
            }
            $qualinfo = self::instructor_qual($userid);
            if ($qual !== '' && $qualinfo['qual'] !== $qual) {
                continue;
            }
            $first = self::instructor_first_ts($userid, isset($migrated[$userid]));
            $inpool = self::in_pool($first, $tots);
            $isactive = isset($activeids[$userid]);
            if ($activity === 'active' && (!$inpool || !$isactive)) {
                continue;
            }
            if ($activity === 'inactive' && (!$inpool || $isactive)) {
                continue;
            }
            $new = ($first > 0 && r02_cohort::in_window($first, $fromts, $tots));
            if ($onlynew && !$new) {
                continue;
            }
            if ($asof && !self::in_pool($first, $tots)) {
                continue;
            }
            $personal = r02_stats::summary($userid, $fromts, $tots, true);
            $rows[] = [
                'userid' => $userid,
                'fullname' => $fullname,
                'email' => isset($user->email) ? (string)$user->email : '',
                'levels' => implode(', ', $levels),
                'qual' => $qualinfo['qual'],
                'expiresat' => $qualinfo['expiresat'],
                'first_ts' => $first,
                'new_in_period' => $new,
                'in_pool' => $inpool,
                'active' => $isactive,
                'sessions' => (int)$personal['sessions'],
                'attempts' => (int)$personal['attempts'],
                'passed' => (int)$personal['passed'],
                'rate' => $personal['rate'],
            ];
        }
        usort($rows, static function ($a, $b) {
            return strcasecmp($a['fullname'], $b['fullname']);
        });
        return $rows;
    }

    /**
     * One row per physical venue. Same non-empty venuecode is one venue.
     * Empty venuecode stays as its own row and is not merged by name.
     *
     * @param string $q
     * @param int|null $fromts
     * @param int|null $tots
     * @param string $city
     * @param string $activity active|inactive|''
     * @param string $enabled yes|no|''
     * @param bool $onlynew
     * @param bool $asof
     * @param bool $includeinstitution True only for the plain venue management list.
     * @return array
     */
    public static function venue_rows($q, $fromts, $tots, $city, $activity, $enabled, $onlynew = false, $asof = false,
            $includeinstitution = false) {
        $q = self::normalize_query($q);
        $city = trim((string)$city);
        $physical = self::physical_venues();
        // Statistics drill-downs must keep the same population as the cards.
        if ($includeinstitution && $activity === '' && !$onlynew && !$asof) {
            $physical = self::with_institution_venues($physical);
        }
        $activekeys = self::active_venue_keys($fromts, $tots);
        $sessions = self::session_counts_by_venue($fromts, $tots);
        $rows = [];
        foreach ($physical as $key => $venue) {
            if ($q !== '' && !self::matches_text($q, [$venue['code'], $venue['name'], $venue['city']])) {
                continue;
            }
            if ($city !== '' && strcasecmp((string)$venue['city'], $city) !== 0) {
                continue;
            }
            if ($enabled === 'yes' && empty($venue['enabled'])) {
                continue;
            }
            if ($enabled === 'no' && !empty($venue['enabled'])) {
                continue;
            }
            $inpool = self::in_pool((int)$venue['first_ts'], $tots);
            $isactive = isset($activekeys[$key]);
            if ($activity === 'active' && (!$inpool || !$isactive)) {
                continue;
            }
            if ($activity === 'inactive' && (!$inpool || $isactive)) {
                continue;
            }
            $counts = isset($sessions[$key]) ? $sessions[$key] : ['sessions' => 0, 'attempts' => 0];
            $first = (int)$venue['first_ts'];
            $new = ($first > 0 && r02_cohort::in_window($first, $fromts, $tots));
            if ($onlynew && !$new) {
                continue;
            }
            if ($asof && !self::in_pool($first, $tots)) {
                continue;
            }
            $rows[] = [
                'key' => $key,
                'code' => $venue['code'],
                'name' => $venue['name'],
                'city' => $venue['city'],
                'levels' => implode(', ', $venue['levels']),
                'enabled' => !empty($venue['enabled']),
                'first_ts' => $first,
                'new_in_period' => $new,
                'in_pool' => $inpool,
                'active' => $isactive,
                'sessions' => (int)$counts['sessions'],
                'attempts' => (int)$counts['attempts'],
                'rowids' => $venue['ids'],
                'rowlevels' => $venue['rowlevels'],
                'institutiononly' => !empty($venue['institutiononly']),
            ];
        }
        usort($rows, static function ($a, $b) {
            $cmp = strcasecmp($a['code'], $b['code']);
            return $cmp !== 0 ? $cmp : strcasecmp($a['name'], $b['name']);
        });
        return $rows;
    }

    /**
     * Period session stats use session starttime, the same date already used by
     * the dashboard session list. Status uses session_manager::is_ended().
     *
     * @param string $q
     * @param int|null $fromts
     * @param int|null $tots
     * @param string $level
     * @param string $status open|ended|''
     * @param bool $assignedonly True for dashboard cards. False keeps unassigned sessions on the management list.
     * @return array
     */
    public static function session_rows($q, $fromts, $tots, $level, $status, $assignedonly = true) {
        $q = self::normalize_query($q);
        $filters = [];
        if ($fromts !== null) {
            $filters['from'] = (int)$fromts;
        }
        if ($tots !== null) {
            $filters['to'] = (int)$tots;
        }
        $sessions = session_manager::get_sessions($filters);
        $levels = session_manager::level_options();
        $rows = [];
        foreach ($sessions as $session) {
            // Dashboard cards exclude unassigned sessions. The management list can still show them.
            if ($assignedonly && (int)$session->instructorid === 0) {
                continue;
            }
            $ended = session_manager::is_ended($session);
            if ($status === 'open' && $ended) {
                continue;
            }
            if ($status === 'ended' && !$ended) {
                continue;
            }
            if ($level !== '' && (string)$session->certlevel !== $level) {
                continue;
            }
            $name = trim((string)$session->name);
            if ($name === '') {
                $name = session_manager::build_session_name((string)$session->certlevel);
            }
            $venue = trim((string)($session->venuecode ?? ''));
            if ($venue !== '' && !empty($session->venuename)) {
                $venue .= ' - ' . (string)$session->venuename;
            } else if (!empty($session->venuename)) {
                $venue = (string)$session->venuename;
            } else {
                $venue = (string)$session->venue;
            }
            if ($q !== '' && !self::matches_text($q, [$name, (string)$session->id, $venue])) {
                continue;
            }
            $rows[] = [
                'id' => (int)$session->id,
                'name' => $name,
                'certlevel' => (string)$session->certlevel,
                'levellabel' => $levels[$session->certlevel] ?? (string)$session->certlevel,
                'starttime' => (int)$session->starttime,
                'venue' => $venue,
                'instructorid' => (int)$session->instructorid,
                'status' => $ended ? session_manager::STATUS_ENDED : session_manager::STATUS_OPEN,
                'statuslabel' => session_manager::status_label($session),
                'enrols' => session_manager::count_enrols((int)$session->id),
            ];
        }
        usort($rows, static function ($a, $b) {
            $cmp = ((int)$b['starttime'] <=> (int)$a['starttime']);
            return $cmp !== 0 ? $cmp : ((int)$b['id'] <=> (int)$a['id']);
        });
        return $rows;
    }

    /**
     * @param string $filename
     * @param string $sheetname
     * @param array $headers
     * @param array $rows list of value arrays
     * @return void
     */
    public static function send_xlsx($filename, $sheetname, array $headers, array $rows) {
        global $CFG;
        require_once($CFG->libdir . '/excellib.class.php');
        require_once(__DIR__ . '/national_id_helper.php');
        $workbook = new \MoodleExcelWorkbook('-');
        $workbook->send($filename);
        $sheet = $workbook->add_worksheet($sheetname);
        $col = 0;
        foreach ($headers as $header) {
            $sheet->write_string(0, $col, national_id_helper::csv_neutralize((string)$header));
            $col++;
        }
        $r = 1;
        foreach ($rows as $row) {
            $c = 0;
            foreach ($row as $value) {
                $sheet->write_string($r, $c, national_id_helper::csv_neutralize((string)$value));
                $c++;
            }
            $r++;
        }
        $workbook->close();
    }

    /**
     * @param int $userid
     * @return array{qual:string,expiresat:int}
     */
    public static function instructor_qual(int $userid) {
        $status = catalog_manager::get_instructor_certificate_status($userid);
        $expiresat = !empty($status['expiresat']) ? (int)$status['expiresat'] : 0;
        return [
            'qual' => self::classify_qual((string)$status['status'], $expiresat, time()),
            'expiresat' => $expiresat,
        ];
    }

    /**
     * Exclusive dashboard class for an aggregate qualification.
     * Does not change teaching eligibility or expiry dates.
     *
     * @param string $raw valid|expired|pending
     * @param int $expiresat
     * @param int $now
     * @return string valid|expiring|expired|pending
     */
    public static function classify_qual($raw, $expiresat, $now) {
        $expiresat = (int)$expiresat;
        $now = (int)$now;
        if ((string)$raw === 'valid') {
            $limit = $now + (self::EXPIRING_DAYS * 86400);
            if ($expiresat > 0 && $expiresat <= $limit) {
                return 'expiring';
            }
            return 'valid';
        }
        if ((string)$raw === 'expired') {
            return 'expired';
        }
        return 'pending';
    }

    /**
     * @param int $first
     * @param int|null $tots
     * @return bool
     */
    private static function in_pool($first, $tots) {
        $first = (int)$first;
        if ($tots === null) {
            return true;
        }
        if ($first <= 0) {
            return false;
        }
        return $first <= (int)$tots;
    }

    /**
     * Cumulative-as-of rows. Unknown first dates stay in the all-history total
     * and are excluded from a bounded period because no creation date is invented.
     *
     * @param array $rows
     * @param int|null $tots
     * @return array
     */
    public static function asof_rows(array $rows, $tots) {
        $out = [];
        foreach ($rows as $row) {
            $first = isset($row['first_ts']) ? (int)$row['first_ts'] : 0;
            if (self::in_pool($first, $tots)) {
                $out[] = $row;
            }
        }
        return $out;
    }

    /**
     * @param array $rows
     * @return int
     */
    public static function unknown_date_count(array $rows) {
        $n = 0;
        foreach ($rows as $row) {
            if (!isset($row['first_ts']) || (int)$row['first_ts'] <= 0) {
                $n++;
            }
        }
        return $n;
    }

    /**
     * @param int|null $fromts
     * @param int|null $tots
     * @return array<int,bool>
     */
    private static function active_instructor_ids($fromts, $tots) {
        self::sync_ended_sessions($fromts, $tots);
        $ids = [];
        foreach (instructor_stats::collect_valid_events(0) as $event) {
            if (!r02_cohort::in_window((int)$event['starttime'], $fromts, $tots)) {
                continue;
            }
            $instructorid = (int)$event['instructorid'];
            if ($instructorid > 0) {
                $ids[$instructorid] = true;
            }
        }
        return $ids;
    }

    /**
     * @param int|null $fromts
     * @param int|null $tots
     * @return array<string,bool>
     */
    private static function active_venue_keys($fromts, $tots) {
        global $DB;
        self::sync_ended_sessions($fromts, $tots);
        $keys = [];
        $events = instructor_stats::collect_valid_events(0);
        $sessionids = [];
        foreach ($events as $event) {
            if (!r02_cohort::in_window((int)$event['starttime'], $fromts, $tots)) {
                continue;
            }
            $sessionids[(int)$event['sessionid']] = true;
        }
        if (empty($sessionids)) {
            return $keys;
        }
        list($insql, $params) = $DB->get_in_or_equal(array_keys($sessionids), SQL_PARAMS_NAMED, 'sid');
        $rows = $DB->get_records_sql(
            "SELECT s.id, s.venueid, v.venuecode
               FROM {local_tm_cert_sessions} s
          LEFT JOIN {local_tm_cert_venues} v ON v.id = s.venueid
              WHERE s.id {$insql}",
            $params
        );
        foreach ($rows as $row) {
            $keys[self::venue_key_from_parts($row->venuecode ?? '', (int)$row->venueid)] = true;
        }
        return $keys;
    }

    /**
     * @param int|null $fromts
     * @param int|null $tots
     * @return array<string,array{sessions:int,attempts:int}>
     */
    private static function session_counts_by_venue($fromts, $tots) {
        global $DB;
        $out = [];
        $filters = [];
        if ($fromts !== null) {
            $filters['from'] = (int)$fromts;
        }
        if ($tots !== null) {
            $filters['to'] = (int)$tots;
        }
        $ended = [];
        foreach (session_manager::get_sessions($filters) as $session) {
            if (!session_manager::is_ended($session)) {
                continue;
            }
            $key = self::venue_key($session);
            if (!isset($out[$key])) {
                $out[$key] = ['sessions' => 0, 'attempts' => 0];
            }
            $out[$key]['sessions']++;
            $ended[(int)$session->id] = $key;
        }
        $attempted = [];
        foreach (instructor_stats::collect_valid_events(0) as $event) {
            $sessionid = (int)$event['sessionid'];
            if (!isset($ended[$sessionid])) {
                continue;
            }
            if (!r02_cohort::in_window((int)$event['starttime'], $fromts, $tots)) {
                continue;
            }
            $pair = $ended[$sessionid] . '|' . (int)$event['userid'] . '|' . (string)$event['certlevel'];
            if (isset($attempted[$pair])) {
                continue;
            }
            $attempted[$pair] = true;
            $out[$ended[$sessionid]]['attempts']++;
        }
        return $out;
    }

    /**
     * @return array<string,array>
     */
    private static function physical_venues() {
        $migrated = self::migrated_ids('venue');
        $out = [];
        foreach (catalog_manager::get_venues(null, false) as $venue) {
            $key = self::venue_key($venue);
            $code = strtoupper(trim((string)($venue->venuecode ?? '')));
            $first = self::venue_first_ts($venue, isset($migrated[(int)$venue->id]));
            if (!isset($out[$key])) {
                $out[$key] = [
                    'code' => $code,
                    'name' => (string)$venue->name,
                    'city' => trim((string)($venue->city ?? '')),
                    'levels' => [],
                    'enabled' => false,
                    'first_ts' => $first,
                    'ids' => [],
                    'rowlevels' => [],
                ];
            }
            $out[$key]['ids'][] = (int)$venue->id;
            $out[$key]['rowlevels'][(int)$venue->id] = (string)$venue->certlevel;
            $level = (string)$venue->certlevel;
            if ($level !== '' && !in_array($level, $out[$key]['levels'], true)) {
                $out[$key]['levels'][] = $level;
            }
            if ((int)$venue->active === 1) {
                $out[$key]['enabled'] = true;
            }
            if ($first > 0 && ($out[$key]['first_ts'] <= 0 || $first < $out[$key]['first_ts'])) {
                $out[$key]['first_ts'] = $first;
            }
            if ($out[$key]['city'] === '' && trim((string)($venue->city ?? '')) !== '') {
                $out[$key]['city'] = trim((string)$venue->city);
            }
        }
        return $out;
    }

    /**
     * Add institution rows to the management list without changing the statistics fields
     * of a venue that already has an exam level.
     *
     * @param array $physical
     * @return array
     */
    private static function with_institution_venues(array $physical) {
        foreach (catalog_manager::get_venues(catalog_manager::VENUE_LEVEL_INSTITUTION, false, true) as $venue) {
            $key = self::venue_key($venue);
            $level = (string)$venue->certlevel;
            if (!isset($physical[$key])) {
                $physical[$key] = [
                    'code' => strtoupper(trim((string)($venue->venuecode ?? ''))),
                    'name' => (string)$venue->name,
                    'city' => trim((string)($venue->city ?? '')),
                    'levels' => [],
                    'enabled' => (int)$venue->active === 1,
                    'first_ts' => self::venue_first_ts($venue, false),
                    'ids' => [],
                    'rowlevels' => [],
                    'institutiononly' => true,
                ];
            } else if (!empty($physical[$key]['institutiononly']) && (int)$venue->active === 1) {
                $physical[$key]['enabled'] = true;
            }
            $physical[$key]['ids'][] = (int)$venue->id;
            $physical[$key]['rowlevels'][(int)$venue->id] = $level;
            if (!in_array($level, $physical[$key]['levels'], true)) {
                $physical[$key]['levels'][] = $level;
            }
        }
        return $physical;
    }

    /**
     * @param \stdClass $row
     * @return string
     */
    private static function venue_key(\stdClass $row) {
        $code = strtoupper(trim((string)($row->venuecode ?? '')));
        $venueid = 0;
        if (!empty($row->venueid)) {
            $venueid = (int)$row->venueid;
        } else if (!empty($row->id) && empty($row->starttime)) {
            $venueid = (int)$row->id;
        }
        return self::venue_key_from_parts($code, $venueid);
    }

    /**
     * @param string $venuecode
     * @param int $venueid
     * @return string
     */
    private static function venue_key_from_parts($venuecode, $venueid) {
        $code = strtoupper(trim((string)$venuecode));
        if ($code !== '') {
            return 'code:' . $code;
        }
        return 'id:' . (int)$venueid;
    }

    /**
     * Use the existing auto-end rule before activity is judged.
     *
     * @param int|null $fromts
     * @param int|null $tots
     * @return void
     */
    private static function sync_ended_sessions($fromts, $tots) {
        $filters = [];
        if ($fromts !== null) {
            $filters['from'] = (int)$fromts;
        }
        if ($tots !== null) {
            $filters['to'] = (int)$tots;
        }
        session_manager::get_sessions($filters);
    }

    /**
     * @param \stdClass $venue
     * @param bool $migrated
     * @return int
     */
    private static function venue_first_ts(\stdClass $venue, $migrated) {
        $candidates = [];
        if (!empty($venue->passedat)) {
            $candidates[] = (int)$venue->passedat;
        }
        if (!empty($venue->timecreated)) {
            $created = (int)$venue->timecreated;
            if ($migrated) {
                $created = self::kept_source_date($created, 'local_tm_cert_venues', (int)$venue->id);
            }
            if ($created > 0) {
                $candidates[] = $created;
            }
        }
        if (empty($candidates)) {
            return 0;
        }
        return min($candidates);
    }

    /**
     * @param int $userid
     * @param bool $migrated
     * @return int
     */
    private static function instructor_first_ts($userid, $migrated) {
        global $DB;
        $candidates = [];
        $levels = $DB->get_records('local_tm_cert_instlvl', ['userid' => (int)$userid], '', 'id, timecreated');
        foreach ($levels as $row) {
            if (!empty($row->timecreated)) {
                $created = (int)$row->timecreated;
                if ($migrated) {
                    $created = self::kept_source_date($created, 'local_tm_cert_instlvl', (int)$row->id);
                }
                if ($created > 0) {
                    $candidates[] = $created;
                }
            }
        }
        $profiles = catalog_manager::get_instructor_cert_profiles([(int)$userid]);
        if (!empty($profiles[$userid])) {
            $profile = $profiles[$userid];
            if (!empty($profile->certifiedat)) {
                $candidates[] = (int)$profile->certifiedat;
            }
            if (!empty($profile->renewedat)) {
                $candidates[] = (int)$profile->renewedat;
            }
        }
        $taught = catalog_manager::get_instructor_last_taught_at((int)$userid);
        // Last taught is not a first date. Use the earliest taught session instead.
        $firsttaught = (int)$DB->get_field_sql(
            "SELECT MIN(starttime) FROM {local_tm_cert_sessions} WHERE instructorid = :uid AND starttime > 0",
            ['uid' => (int)$userid]
        );
        if ($firsttaught > 0) {
            $candidates[] = $firsttaught;
        }
        unset($taught);
        $user = $DB->get_record('user', ['id' => (int)$userid, 'deleted' => 0], 'id, timecreated', IGNORE_MISSING);
        if ($user && !empty($user->timecreated)) {
            $created = (int)$user->timecreated;
            if ($migrated) {
                $created = self::kept_source_date($created, 'user', (int)$userid);
            }
            if ($created > 0) {
                $candidates[] = $created;
            }
        }
        if (empty($candidates)) {
            return 0;
        }
        return min($candidates);
    }

    /**
     * @param array $first
     * @param array $sources
     * @param int $userid
     * @param int $ts
     * @param string $source
     * @param array $migrated
     * @return void
     */
    private static function touch_student(array &$first, array &$sources, $userid, $ts, $source, array $migrated) {
        $userid = (int)$userid;
        $ts = (int)$ts;
        if ($userid <= 0) {
            return;
        }
        if (!isset($first[$userid])) {
            $first[$userid] = 0;
            $sources[$userid] = [];
        }
        $sources[$userid][$source] = true;
        if ($ts > 0 && ($first[$userid] <= 0 || $ts < $first[$userid])) {
            $first[$userid] = $ts;
        }
        if ($first[$userid] <= 0 && empty($migrated[$userid])) {
            // Filled later from user.timecreated only for non-migrated accounts.
            return;
        }
    }

    /**
     * @param array $first
     * @param array $sources
     * @param string $table
     * @param string $userfield
     * @param string $timefield
     * @param string $source
     * @param array $migrated
     * @return void
     */
    private static function touch_table_users(array &$first, array &$sources, $table, $userfield, $timefield, $source, array $migrated, $blankmigrated = false) {
        global $DB;
        if (!$DB->get_manager()->table_exists($table)) {
            return;
        }
        $rows = $DB->get_records($table, null, '', 'id, ' . $userfield . ', ' . $timefield);
        foreach ($rows as $row) {
            $userid = (int)$row->{$userfield};
            $ts = (int)$row->{$timefield};
            if ($blankmigrated && !empty($migrated[$userid])) {
                $ts = self::kept_source_date($ts, $table, (int)$row->id);
            }
            self::touch_student(
                $first,
                $sources,
                $userid,
                $ts,
                $source,
                $migrated
            );
        }
    }

    /**
     * @param array $first
     * @param array $sources
     * @param array $migrated
     * @return void
     */
    private static function touch_enrol_students(array &$first, array &$sources, array $migrated) {
        global $DB;
        if (!$DB->get_manager()->table_exists('local_tm_cert_enrols')) {
            return;
        }
        $rows = $DB->get_records_sql(
            "SELECT e.id, e.userid, e.timecreated, s.starttime
               FROM {local_tm_cert_enrols} e
               JOIN {local_tm_cert_sessions} s ON s.id = e.sessionid"
        );
        foreach ($rows as $row) {
            $ts = (int)$row->starttime > 0 ? (int)$row->starttime : (int)$row->timecreated;
            self::touch_student($first, $sources, (int)$row->userid, $ts, 'enrol', $migrated);
        }
    }

    /**
     * @param array $first
     * @param array $sources
     * @param array $migrated
     * @return void
     */
    private static function touch_rollcall_students(array &$first, array &$sources, array $migrated) {
        global $DB;
        if (!$DB->get_manager()->table_exists('local_tm_cert_rollcall')) {
            return;
        }
        $rows = $DB->get_records_sql(
            "SELECT r.id, r.userid, r.timemarked, s.starttime
               FROM {local_tm_cert_rollcall} r
               JOIN {local_tm_cert_sessions} s ON s.id = r.sessionid"
        );
        foreach ($rows as $row) {
            $ts = (int)$row->starttime > 0 ? (int)$row->starttime : (int)$row->timemarked;
            self::touch_student($first, $sources, (int)$row->userid, $ts, 'attendance', $migrated);
        }
    }

    /**
     * @param array $first
     * @param array $sources
     * @param array $migrated
     * @return void
     */
    private static function touch_certificate_students(array &$first, array &$sources, array $migrated) {
        global $DB;
        if (!$DB->get_manager()->table_exists('customcert_issues')) {
            return;
        }
        foreach (catalog_manager::get_course_mapping_all_levels() as $courseid) {
            $courseid = (int)$courseid;
            if ($courseid <= 0) {
                continue;
            }
            $rows = $DB->get_records_sql(
                "SELECT ci.id, ci.userid, ci.timecreated
                   FROM {customcert_issues} ci
                   JOIN {customcert} cc ON cc.id = ci.customcertid
                   JOIN {course_modules} cm ON cm.instance = cc.id AND cm.course = cc.course
                   JOIN {modules} m ON m.id = cm.module
                  WHERE m.name = :modname
                    AND cm.deletioninprogress = 0
                    AND cc.course = :courseid
                    AND ci.timecreated > 0",
                ['modname' => 'customcert', 'courseid' => $courseid]
            );
            foreach ($rows as $row) {
                self::touch_student($first, $sources, (int)$row->userid, (int)$row->timecreated, 'certificate', $migrated);
            }
        }
    }

    /**
     * @param array $first
     * @param array $sources
     * @param array $migrated
     * @return void
     */
    private static function touch_quiz_students(array &$first, array &$sources, array $migrated) {
        global $DB;
        if (!$DB->get_manager()->table_exists('quiz_attempts')) {
            return;
        }
        foreach (session_manager::level_options() as $level => $label) {
            $components = assessment_manager::get_components($level, assessment_manager::TYPE_QUIZ);
            if (empty($components)) {
                continue;
            }
            $firstcomp = reset($components);
            $quizcmid = (int)$firstcomp->quizcmid;
            if ($quizcmid <= 0) {
                continue;
            }
            $cm = $DB->get_record('course_modules', ['id' => $quizcmid], 'id, instance', IGNORE_MISSING);
            if (!$cm) {
                continue;
            }
            $rows = $DB->get_records_sql(
                "SELECT qa.id, qa.userid, qa.timefinish
                   FROM {quiz_attempts} qa
                  WHERE qa.quiz = :quizid
                    AND qa.state = :finished
                    AND qa.preview = 0
                    AND qa.timefinish > 0",
                ['quizid' => (int)$cm->instance, 'finished' => 'finished']
            );
            foreach ($rows as $row) {
                self::touch_student($first, $sources, (int)$row->userid, (int)$row->timefinish, 'quiz', $migrated);
            }
        }
    }

    /**
     * @param string $configkey
     * @return int[]
     */
    private static function role_userids($configkey) {
        global $DB;
        $roleids = permissions_manager::get_configured_roleids($configkey);
        if (empty($roleids)) {
            return [];
        }
        list($insql, $inparams) = $DB->get_in_or_equal($roleids, SQL_PARAMS_NAMED, 'roleid');
        $params = array_merge(['contextlevel' => CONTEXT_SYSTEM], $inparams);
        $rows = $DB->get_records_sql(
            "SELECT DISTINCT u.id
               FROM {role_assignments} ra
               JOIN {context} c ON c.id = ra.contextid
               JOIN {user} u ON u.id = ra.userid
              WHERE c.contextlevel = :contextlevel
                AND ra.roleid {$insql}
                AND u.deleted = 0",
            $params
        );
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int)$row->id;
        }
        return $ids;
    }

    /**
     * @param string $entitytype
     * @return array<int,bool>
     */
    private static function migrated_ids($entitytype) {
        global $DB;
        $out = [];
        if (!$DB->get_manager()->table_exists('local_tm_cert_mig_map')) {
            return $out;
        }
        $rows = $DB->get_records('local_tm_cert_mig_map', ['entitytype' => $entitytype], '', 'id, targetid');
        foreach ($rows as $row) {
            $id = (int)$row->targetid;
            if ($id > 0) {
                $out[$id] = true;
            }
        }
        return $out;
    }

    /**
     * @param int[] $userids
     * @return array<int,\stdClass>
     */
    private static function load_users(array $userids) {
        global $DB;
        $userids = array_values(array_unique(array_filter(array_map('intval', $userids))));
        if (empty($userids)) {
            return [];
        }
        list($insql, $params) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'uid');
        $rows = $DB->get_records_select(
            'user',
            "id {$insql} AND deleted = 0",
            $params,
            '',
            'id, username, firstname, lastname, middlename, alternatename, firstnamephonetic, lastnamephonetic, timecreated'
        );
        $migrated = self::migrated_ids('user');
        // Non-migrated accounts may use the Moodle create time when no earlier evidence exists.
        // The caller already stored evidence dates. Fill missing dates here via a side channel? Keep load simple.
        unset($migrated);
        return $rows;
    }

    /**
     * Fill non-migrated student dates after evidence collection.
     * Called from student_rows through a second pass.
     *
     * @param array $first
     * @param array $users
     * @param array $migrated
     * @return void
     */
    private static function fill_student_account_dates(array &$first, array $users, array $migrated) {
        foreach ($first as $userid => $ts) {
            if ((int)$ts > 0 || empty($users[$userid]->timecreated)) {
                continue;
            }
            $created = (int)$users[$userid]->timecreated;
            if (!empty($migrated[$userid])) {
                $created = self::kept_source_date($created, 'user', (int)$userid);
            }
            if ($created > 0) {
                $first[$userid] = $created;
            }
        }
    }

    /**
     * @param string[] $keys
     * @return string
     */
    private static function student_source_labels(array $keys) {
        $labels = [];
        foreach ($keys as $key) {
            $stringkey = 'dash_admin_source_' . $key;
            if (get_string_manager()->string_exists($stringkey, 'local_tm_certification')) {
                $labels[] = get_string($stringkey, 'local_tm_certification');
            } else {
                $labels[] = (string)$key;
            }
        }
        return implode(', ', $labels);
    }

    /**
     * Keep a copied source timestamp. Drop the migration fallback written on the import day.
     *
     * @param int $ts
     * @param string $tablename
     * @param int $recordid
     * @return int
     */
    private static function kept_source_date($ts, $tablename, $recordid) {
        $ts = (int)$ts;
        if ($ts <= 0) {
            return 0;
        }
        $import = self::import_insert_time($tablename, (int)$recordid);
        if ($import <= 0) {
            return $ts;
        }
        if (userdate($ts, '%Y-%m-%d') < userdate($import, '%Y-%m-%d')) {
            return $ts;
        }
        return 0;
    }

    /**
     * @param string $tablename
     * @param int $recordid
     * @return int
     */
    private static function import_insert_time($tablename, $recordid) {
        global $DB;
        static $cache = null;
        if ($cache === null) {
            $cache = [];
            if ($DB->get_manager()->table_exists('local_tm_cert_mig_trk')) {
                $rows = $DB->get_records_sql(
                    "SELECT id, tablename, recordid, timecreated
                       FROM {local_tm_cert_mig_trk}
                      WHERE action = :action",
                    ['action' => 'insert']
                );
                foreach ($rows as $row) {
                    $key = (string)$row->tablename . ':' . (int)$row->recordid;
                    $created = (int)$row->timecreated;
                    if (!isset($cache[$key]) || ($created > 0 && $created < $cache[$key])) {
                        $cache[$key] = $created;
                    }
                }
            }
        }
        $key = (string)$tablename . ':' . (int)$recordid;
        return isset($cache[$key]) ? (int)$cache[$key] : 0;
    }

    /**
     * @param string $q
     * @return string
     */
    private static function normalize_query($q) {
        $q = trim((string)$q);
        if (\core_text::strlen($q) > 200) {
            $q = \core_text::substr($q, 0, 200);
        }
        return $q;
    }

    /**
     * @param string $q
     * @param array $values
     * @return bool
     */
    private static function matches_text($q, array $values) {
        $q = \core_text::strtolower($q);
        foreach ($values as $value) {
            if ($value !== '' && \core_text::strpos(\core_text::strtolower((string)$value), $q) !== false) {
                return true;
            }
        }
        return false;
    }
}
