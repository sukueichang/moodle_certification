<?php
/**
 * Pure R02 cohort math. No database access.
 *
 * Unit of certification attempt / pass: userid + certlevel.
 * Dedupe is always computed on the full event list first; the date window
 * is applied afterwards.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class r02_cohort {

    /**
     * @param int $userid
     * @param string $level
     * @return string
     */
    public static function key($userid, $level) {
        return (int)$userid . '|' . (string)$level;
    }

    /**
     * Reduce valid attempt events into one cohort per userid+level.
     *
     * Each event: userid, certlevel, starttime, passed (true|false|null),
     * sessionid, instructorid, enrolid, source, fullname, sessionname.
     *
     * @param array $events
     * @return array<string,array>
     */
    public static function reduce(array $events) {
        $cohorts = [];
        foreach ($events as $event) {
            $userid = (int)($event['userid'] ?? 0);
            $level = (string)($event['certlevel'] ?? '');
            $ts = (int)($event['starttime'] ?? 0);
            if ($userid <= 0 || $level === '' || $ts <= 0) {
                continue;
            }
            $key = self::key($userid, $level);
            if (!isset($cohorts[$key])) {
                $cohorts[$key] = [
                    'userid' => $userid,
                    'certlevel' => $level,
                    'first_attempt_ts' => $ts,
                    'first_attempt_sessionid' => (int)($event['sessionid'] ?? 0),
                    'first_attempt_instructorid' => (int)($event['instructorid'] ?? 0),
                    'first_attempt_enrolid' => (int)($event['enrolid'] ?? 0),
                    'first_attempt_source' => (string)($event['source'] ?? 'enrol'),
                    'first_attempt_sessionname' => (string)($event['sessionname'] ?? ''),
                    'first_pass_ts' => null,
                    'first_pass_sessionid' => 0,
                    'first_pass_instructorid' => 0,
                    'ever_passed' => false,
                    'has_fail' => false,
                    'fullname' => (string)($event['fullname'] ?? ''),
                    'events' => 0,
                ];
            }
            $cohorts[$key]['events']++;
            if ($ts < (int)$cohorts[$key]['first_attempt_ts']
                    || ($ts === (int)$cohorts[$key]['first_attempt_ts']
                        && (int)($event['sessionid'] ?? 0) < (int)$cohorts[$key]['first_attempt_sessionid'])) {
                $cohorts[$key]['first_attempt_ts'] = $ts;
                $cohorts[$key]['first_attempt_sessionid'] = (int)($event['sessionid'] ?? 0);
                $cohorts[$key]['first_attempt_instructorid'] = (int)($event['instructorid'] ?? 0);
                $cohorts[$key]['first_attempt_enrolid'] = (int)($event['enrolid'] ?? 0);
                $cohorts[$key]['first_attempt_source'] = (string)($event['source'] ?? 'enrol');
                $cohorts[$key]['first_attempt_sessionname'] = (string)($event['sessionname'] ?? '');
            }
            if (!empty($event['fullname']) && $cohorts[$key]['fullname'] === '') {
                $cohorts[$key]['fullname'] = (string)$event['fullname'];
            }
            if (isset($event['passed']) && $event['passed'] === true) {
                $prevs = $cohorts[$key]['first_pass_ts'];
                if ($prevs === null || $ts < (int)$prevs
                        || ($ts === (int)$prevs
                            && (int)($event['sessionid'] ?? 0) < (int)$cohorts[$key]['first_pass_sessionid'])) {
                    $cohorts[$key]['first_pass_ts'] = $ts;
                    $cohorts[$key]['first_pass_sessionid'] = (int)($event['sessionid'] ?? 0);
                    $cohorts[$key]['first_pass_instructorid'] = (int)($event['instructorid'] ?? 0);
                }
                $cohorts[$key]['ever_passed'] = true;
            } else if (isset($event['passed']) && $event['passed'] === false) {
                $cohorts[$key]['has_fail'] = true;
            }
        }
        return $cohorts;
    }

    /**
     * @param int $ts
     * @param int|null $fromts
     * @param int|null $tots
     * @return bool
     */
    public static function in_window($ts, $fromts, $tots) {
        $ts = (int)$ts;
        if ($fromts !== null && $ts < (int)$fromts) {
            return false;
        }
        if ($tots !== null && $ts > (int)$tots) {
            return false;
        }
        return true;
    }

    /**
     * Period-filtered metrics after full-history reduce.
     *
     * attempts: first valid attempt falls in the window
     * passed: first valid pass falls in the window
     * rate: among first-attempt-in-window cohort, share who have ever passed
     *
     * @param array $cohorts
     * @param int|null $fromts
     * @param int|null $tots
     * @return array
     */
    public static function summarize(array $cohorts, $fromts = null, $tots = null) {
        $attempts = 0;
        $passed = 0;
        $ratecohort = 0;
        $ratepassed = 0;
        $months = [];
        $levels = [];

        foreach ($cohorts as $cohort) {
            $level = (string)$cohort['certlevel'];
            if (!isset($levels[$level])) {
                $levels[$level] = [
                    'attempts' => 0,
                    'passed' => 0,
                    'ratecohort' => 0,
                    'ratepassed' => 0,
                ];
            }
            $attemptin = self::in_window((int)$cohort['first_attempt_ts'], $fromts, $tots);
            if ($attemptin) {
                $attempts++;
                $ratecohort++;
                $levels[$level]['attempts']++;
                $levels[$level]['ratecohort']++;
                if (!empty($cohort['ever_passed'])) {
                    $ratepassed++;
                    $levels[$level]['ratepassed']++;
                }
                $year = (int)date('Y', (int)$cohort['first_attempt_ts']);
                $month = (int)date('n', (int)$cohort['first_attempt_ts']);
                $mkey = sprintf('%04d%02d', $year, $month);
                if (!isset($months[$mkey])) {
                    $months[$mkey] = [
                        'year' => $year,
                        'month' => $month,
                        'attempts' => 0,
                    ];
                }
                $months[$mkey]['attempts']++;
            }
            if (!empty($cohort['ever_passed']) && $cohort['first_pass_ts'] !== null
                    && self::in_window((int)$cohort['first_pass_ts'], $fromts, $tots)) {
                $passed++;
                $levels[$level]['passed']++;
            }
        }

        ksort($months, SORT_STRING);
        $monthly = [];
        foreach ($months as $bucket) {
            $monthly[] = $bucket;
        }

        $published = [];
        foreach ($levels as $level => $row) {
            $published[$level] = [
                'attempts' => (int)$row['attempts'],
                'passed' => (int)$row['passed'],
                'ratepassed' => (int)$row['ratepassed'],
                'rate' => self::rate_value((int)$row['ratepassed'], (int)$row['ratecohort']),
                'denominator' => (int)$row['ratecohort'],
            ];
        }

        return [
            'attempts' => $attempts,
            'passed' => $passed,
            'denominator' => $ratecohort,
            'ratepassed' => $ratepassed,
            'rate' => self::rate_value($ratepassed, $ratecohort),
            'monthly' => $monthly,
            'levels' => $published,
        ];
    }

    /**
     * @param int $passed
     * @param int $denominator
     * @return float|null
     */
    public static function rate_value($passed, $denominator) {
        $denominator = (int)$denominator;
        if ($denominator <= 0) {
            return null;
        }
        $rate = ((int)$passed) / $denominator;
        if ($rate > 1) {
            $rate = 1;
        }
        return $rate;
    }

    /**
     * @param array $cohorts
     * @param string $metric attempts|passed|rate
     * @param int|null $fromts
     * @param int|null $tots
     * @return array
     */
    public static function detail_rows(array $cohorts, $metric, $fromts = null, $tots = null) {
        $rows = [];
        foreach ($cohorts as $cohort) {
            $include = false;
            if ($metric === 'attempts') {
                $include = self::in_window((int)$cohort['first_attempt_ts'], $fromts, $tots);
            } else if ($metric === 'passed') {
                $include = !empty($cohort['ever_passed']) && $cohort['first_pass_ts'] !== null
                    && self::in_window((int)$cohort['first_pass_ts'], $fromts, $tots);
            } else if ($metric === 'rate') {
                $include = self::in_window((int)$cohort['first_attempt_ts'], $fromts, $tots);
            }
            if (!$include) {
                continue;
            }
            $rows[] = $cohort;
        }
        usort($rows, function ($a, $b) {
            $cmp = ((int)$a['first_attempt_ts'] <=> (int)$b['first_attempt_ts']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return ((int)$a['userid'] <=> (int)$b['userid']);
        });
        return $rows;
    }
}
