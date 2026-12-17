<?php
/**
 * Shared Dashboard date-range filter (instructor / examinee).
 *
 * Presets (aicc_period): all | year | month | week | yearpick | monthpick | custom
 * yearpick uses aicc_year = YYYY.
 * monthpick uses aicc_ym = YYYY-MM.
 * custom uses aicc_from / aicc_to as YYYY-MM-DD (site timezone).
 *
 * Admin Dashboard, My courses, and the management lists use the same control.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class dashboard_date_filter {

    const PARAM_PERIOD = 'aicc_period';
    const PARAM_YM = 'aicc_ym';
    const PARAM_YEAR = 'aicc_year';
    const PARAM_FROM = 'aicc_from';
    const PARAM_TO = 'aicc_to';
    const PARAM_STAT = 'aicc_stat';

    const PERIOD_ALL = 'all';
    const PERIOD_YEAR = 'year';
    const PERIOD_MONTH = 'month';
    const PERIOD_WEEK = 'week';
    const PERIOD_YEARPICK = 'yearpick';
    const PERIOD_MONTHPICK = 'monthpick';
    const PERIOD_CUSTOM = 'custom';

    /** @var string[] */
    const PERIOD_KEYS = [
        self::PERIOD_ALL,
        self::PERIOD_YEAR,
        self::PERIOD_MONTH,
        self::PERIOD_WEEK,
        self::PERIOD_YEARPICK,
        self::PERIOD_MONTHPICK,
        self::PERIOD_CUSTOM,
    ];

    /** @var string[] */
    const STAT_KEYS = ['sessions', 'attempts', 'passed', 'rate'];

    /**
     * Read and normalise the current request filter.
     *
     * @return array{period:string,ym:string,year:string,from:string,to:string,fromts:?int,tots:?int,stat:string}
     */
    public static function from_request(): array {
        $period = optional_param(self::PARAM_PERIOD, '', PARAM_ALPHANUMEXT);
        $ym = self::normalize_ym(optional_param(self::PARAM_YM, '', PARAM_RAW_TRIMMED));
        $year = self::normalize_year(optional_param(self::PARAM_YEAR, '', PARAM_RAW_TRIMMED));
        $from = self::normalize_date(optional_param(self::PARAM_FROM, '', PARAM_RAW_TRIMMED));
        $to = self::normalize_date(optional_param(self::PARAM_TO, '', PARAM_RAW_TRIMMED));
        $stat = optional_param(self::PARAM_STAT, '', PARAM_ALPHANUMEXT);
        if (!in_array($stat, self::STAT_KEYS, true)) {
            $stat = '';
        }

        // Legacy: only from/to without period → treat as custom.
        if ($period === '' && ($from !== '' || $to !== '')) {
            $period = self::PERIOD_CUSTOM;
        }
        if ($period === '' || !in_array($period, self::PERIOD_KEYS, true)) {
            $period = self::PERIOD_ALL;
        }

        $range = self::range_for_period($period, $ym, $from, $to, $year);
        return [
            'period' => $period,
            'ym' => $range['ym'],
            'year' => $range['year'],
            'from' => $range['from'],
            'to' => $range['to'],
            'fromts' => self::start_ts($range['from']),
            'tots' => self::end_ts($range['to']),
            'stat' => $stat,
        ];
    }

    /**
     * Compute inclusive YYYY-MM-DD bounds for a preset.
     *
     * @param string $period
     * @param string $ym
     * @param string $from
     * @param string $to
     * @param string $year
     * @return array{from:string,to:string,ym:string,year:string}
     */
    public static function range_for_period(string $period, string $ym = '', string $from = '', string $to = '', string $year = ''): array {
        $tz = \core_date::get_server_timezone_object();
        $now = new \DateTimeImmutable('now', $tz);

        switch ($period) {
            case self::PERIOD_YEAR:
                $y = (int)$now->format('Y');
                return [
                    'from' => sprintf('%04d-01-01', $y),
                    'to' => sprintf('%04d-12-31', $y),
                    'ym' => '',
                    'year' => '',
                ];
            case self::PERIOD_MONTH:
                $start = $now->modify('first day of this month')->setTime(0, 0, 0);
                $end = $now->modify('last day of this month')->setTime(0, 0, 0);
                return [
                    'from' => $start->format('Y-m-d'),
                    'to' => $end->format('Y-m-d'),
                    'ym' => '',
                    'year' => '',
                ];
            case self::PERIOD_WEEK:
                $dow = (int)$now->format('N'); // 1=Mon … 7=Sun
                $monday = $now->modify('-' . ($dow - 1) . ' days')->setTime(0, 0, 0);
                $sunday = $monday->modify('+6 days');
                return [
                    'from' => $monday->format('Y-m-d'),
                    'to' => $sunday->format('Y-m-d'),
                    'ym' => '',
                    'year' => '',
                ];
            case self::PERIOD_YEARPICK:
                $year = self::clamp_year($year);
                return [
                    'from' => sprintf('%04d-01-01', (int)$year),
                    'to' => sprintf('%04d-12-31', (int)$year),
                    'ym' => '',
                    'year' => $year,
                ];
            case self::PERIOD_MONTHPICK:
                if ($ym === '') {
                    $ym = $now->format('Y-m');
                }
                $parts = explode('-', $ym);
                $y = (int)$parts[0];
                $m = (int)$parts[1];
                $start = (new \DateTimeImmutable(sprintf('%04d-%02d-01', $y, $m), $tz))->setTime(0, 0, 0);
                $end = $start->modify('last day of this month');
                return [
                    'from' => $start->format('Y-m-d'),
                    'to' => $end->format('Y-m-d'),
                    'ym' => $ym,
                    'year' => '',
                ];
            case self::PERIOD_CUSTOM:
                $from = self::normalize_date($from);
                $to = self::normalize_date($to);
                if ($from !== '' && $to !== '' && $from > $to) {
                    $tmp = $from;
                    $from = $to;
                    $to = $tmp;
                }
                return [
                    'from' => $from,
                    'to' => $to,
                    'ym' => '',
                    'year' => '',
                ];
            case self::PERIOD_ALL:
            default:
                return [
                    'from' => '',
                    'to' => '',
                    'ym' => '',
                    'year' => '',
                ];
        }
    }

    /**
     * @param string $ymd
     * @return string YYYY-MM-DD or ''
     */
    public static function normalize_date($ymd): string {
        $ymd = trim((string)$ymd);
        if ($ymd === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) {
            return '';
        }
        $parts = explode('-', $ymd);
        $y = (int)$parts[0];
        $m = (int)$parts[1];
        $d = (int)$parts[2];
        if (!checkdate($m, $d, $y)) {
            return '';
        }
        return sprintf('%04d-%02d-%02d', $y, $m, $d);
    }

    /**
     * @param string $ym
     * @return string YYYY-MM or ''
     */
    public static function normalize_ym($ym): string {
        $ym = trim((string)$ym);
        if ($ym === '' || !preg_match('/^\d{4}-\d{2}$/', $ym)) {
            return '';
        }
        $parts = explode('-', $ym);
        $y = (int)$parts[0];
        $m = (int)$parts[1];
        if ($m < 1 || $m > 12 || $y < 1970 || $y > 2100) {
            return '';
        }
        return sprintf('%04d-%02d', $y, $m);
    }

    /**
     * @param string $year
     * @return string YYYY or ''
     */
    public static function normalize_year($year): string {
        $year = trim((string)$year);
        if ($year === '' || !preg_match('/^\d{4}$/', $year)) {
            return '';
        }
        $y = (int)$year;
        if ($y < 1970 || $y > 2100) {
            return '';
        }
        return sprintf('%04d', $y);
    }

    /**
     * Years from the earliest site-wide certification record through the current year.
     * Newest year first. Never hard-codes a start year.
     *
     * @return string[]
     */
    public static function available_years(): array {
        $tz = \core_date::get_server_timezone_object();
        $current = (int)(new \DateTimeImmutable('now', $tz))->format('Y');
        $earliest = $current;
        $mints = self::earliest_history_ts();
        if ($mints > 0) {
            $hist = (int)(new \DateTimeImmutable('@' . $mints))->setTimezone($tz)->format('Y');
            if ($hist > 0 && $hist < $earliest) {
                $earliest = $hist;
            }
        }
        if ($earliest < 1970) {
            $earliest = 1970;
        }
        return self::years_between($earliest, $current);
    }

    /**
     * @param int $earliest
     * @param int $current
     * @return string[]
     */
    public static function years_between($earliest, $current): array {
        $earliest = (int)$earliest;
        $current = (int)$current;
        if ($current < 1970) {
            $current = 1970;
        }
        if ($earliest < 1970) {
            $earliest = 1970;
        }
        if ($earliest > $current) {
            $earliest = $current;
        }
        $years = [];
        for ($y = $current; $y >= $earliest; $y--) {
            $years[] = sprintf('%04d', $y);
        }
        return $years;
    }

    /**
     * Keep a selected year inside the dynamic option list.
     *
     * @param string $year
     * @return string
     */
    public static function clamp_year($year): string {
        $years = self::available_years();
        $year = self::normalize_year($year);
        if ($year !== '' && in_array($year, $years, true)) {
            return $year;
        }
        return $years[0];
    }

    /**
     * Earliest unix timestamp among site-wide certification history sources.
     *
     * @return int
     */
    public static function earliest_history_ts(): int {
        global $DB;
        if (empty($DB) || !is_object($DB)) {
            return 0;
        }
        $candidates = [];
        $manager = $DB->get_manager();
        if ($manager->table_exists('local_tm_cert_sessions')) {
            $min = $DB->get_field_sql(
                "SELECT MIN(starttime) FROM {local_tm_cert_sessions} WHERE starttime > 0"
            );
            if ($min !== false && $min !== null && (int)$min > 0) {
                $candidates[] = (int)$min;
            }
        }
        if ($manager->table_exists('customcert_issues')) {
            $min = $DB->get_field_sql(
                "SELECT MIN(timecreated) FROM {customcert_issues} WHERE timecreated > 0"
            );
            if ($min !== false && $min !== null && (int)$min > 0) {
                $candidates[] = (int)$min;
            }
        }
        if ($manager->table_exists('quiz_attempts')) {
            $min = $DB->get_field_sql(
                "SELECT MIN(timefinish) FROM {quiz_attempts}
                  WHERE state = :finished AND preview = 0 AND timefinish > 0",
                ['finished' => 'finished']
            );
            if ($min !== false && $min !== null && (int)$min > 0) {
                $candidates[] = (int)$min;
            }
        }
        if (empty($candidates)) {
            return 0;
        }
        return min($candidates);
    }

    /**
     * Inclusive start of day in site timezone.
     *
     * @param string $ymd
     * @return int|null
     */
    public static function start_ts($ymd) {
        $ymd = self::normalize_date($ymd);
        if ($ymd === '') {
            return null;
        }
        $dt = new \DateTimeImmutable($ymd . ' 00:00:00', \core_date::get_server_timezone_object());
        return $dt->getTimestamp();
    }

    /**
     * Inclusive end of day in site timezone.
     *
     * @param string $ymd
     * @return int|null
     */
    public static function end_ts($ymd) {
        $ymd = self::normalize_date($ymd);
        if ($ymd === '') {
            return null;
        }
        $dt = new \DateTimeImmutable($ymd . ' 23:59:59', \core_date::get_server_timezone_object());
        return $dt->getTimestamp();
    }

    /**
     * True when starttime falls inside the optional range.
     *
     * @param int $starttime
     * @param int|null $fromts
     * @param int|null $tots
     * @return bool
     */
    public static function matches($starttime, $fromts, $tots): bool {
        $starttime = (int)$starttime;
        if ($fromts !== null && $starttime < (int)$fromts) {
            return false;
        }
        if ($tots !== null && $starttime > (int)$tots) {
            return false;
        }
        return true;
    }

    /**
     * Filter params safe to merge into moodle_url.
     *
     * @param array $filter from from_request()
     * @param bool $includestat
     * @return array
     */
    public static function url_params(array $filter, $includestat = true): array {
        $period = (string)($filter['period'] ?? self::PERIOD_ALL);
        $params = [];
        if ($period !== self::PERIOD_ALL) {
            $params[self::PARAM_PERIOD] = $period;
        }
        if ($period === self::PERIOD_YEARPICK && !empty($filter['year'])) {
            $params[self::PARAM_YEAR] = $filter['year'];
        }
        if ($period === self::PERIOD_MONTHPICK && !empty($filter['ym'])) {
            $params[self::PARAM_YM] = $filter['ym'];
        }
        if ($period === self::PERIOD_CUSTOM) {
            if (!empty($filter['from'])) {
                $params[self::PARAM_FROM] = $filter['from'];
            }
            if (!empty($filter['to'])) {
                $params[self::PARAM_TO] = $filter['to'];
            }
        }
        if ($includestat && !empty($filter['stat'])) {
            $params[self::PARAM_STAT] = $filter['stat'];
        }
        return $params;
    }

    /**
     * HTML form for the shared date filter. Submits via GET to $actionurl.
     *
     * @param \moodle_url $actionurl
     * @param array $filter
     * @param array $hidden Extra hidden fields (e.g. preserve other query keys)
     * @return string
     */
    public static function render_form(\moodle_url $actionurl, array $filter, array $hidden = []): string {
        $period = (string)($filter['period'] ?? self::PERIOD_ALL);
        $presets = [
            self::PERIOD_ALL => 'dash_filter_period_all',
            self::PERIOD_YEAR => 'dash_filter_period_year',
            self::PERIOD_MONTH => 'dash_filter_period_month',
            self::PERIOD_WEEK => 'dash_filter_period_week',
            self::PERIOD_YEARPICK => 'dash_filter_period_yearpick',
            self::PERIOD_MONTHPICK => 'dash_filter_period_monthpick',
            self::PERIOD_CUSTOM => 'dash_filter_period_custom',
        ];

        $out = \html_writer::start_div('aicc-date-filter', [
            'role' => 'search',
            'aria-label' => get_string('dash_filter_aria', 'local_tm_certification'),
        ]);
        $out .= \html_writer::div(get_string('dash_filter_heading', 'local_tm_certification'), 'aicc-date-filter__heading');

        $out .= \html_writer::start_div('aicc-date-filter__presets', ['role' => 'group']);
        foreach ($presets as $key => $strkey) {
            $purl = new \moodle_url($actionurl);
            $purl->remove_params([self::PARAM_PERIOD, self::PARAM_YM, self::PARAM_YEAR, self::PARAM_FROM, self::PARAM_TO, self::PARAM_STAT]);
            foreach ($hidden as $hk => $hv) {
                $purl->param($hk, $hv);
            }
            if ($key === self::PERIOD_ALL) {
                // No period params.
            } else if ($key === self::PERIOD_YEARPICK) {
                $year = !empty($filter['year']) ? $filter['year'] : self::clamp_year('');
                $purl->params([self::PARAM_PERIOD => $key, self::PARAM_YEAR => $year]);
            } else if ($key === self::PERIOD_MONTHPICK) {
                $ym = !empty($filter['ym']) ? $filter['ym'] : (new \DateTimeImmutable('now', \core_date::get_server_timezone_object()))->format('Y-m');
                $purl->params([self::PARAM_PERIOD => $key, self::PARAM_YM => $ym]);
            } else if ($key === self::PERIOD_CUSTOM) {
                $params = [self::PARAM_PERIOD => $key];
                if (!empty($filter['from'])) {
                    $params[self::PARAM_FROM] = $filter['from'];
                }
                if (!empty($filter['to'])) {
                    $params[self::PARAM_TO] = $filter['to'];
                }
                $purl->params($params);
            } else {
                $purl->param(self::PARAM_PERIOD, $key);
            }
            $active = ($period === $key) ? ' is-active' : '';
            $out .= \html_writer::link($purl, get_string($strkey, 'local_tm_certification'), [
                'class' => 'aicc-date-filter__chip' . $active,
                'aria-current' => ($period === $key) ? 'true' : null,
            ]);
        }
        $out .= \html_writer::end_div();

        if ($period === self::PERIOD_YEARPICK || $period === self::PERIOD_MONTHPICK || $period === self::PERIOD_CUSTOM) {
            $out .= \html_writer::start_tag('form', [
                'method' => 'get',
                'action' => $actionurl->out_omit_querystring(),
                'class' => 'aicc-date-filter__form',
            ]);
            foreach ($actionurl->params() as $key => $value) {
                if (in_array($key, [self::PARAM_PERIOD, self::PARAM_YM, self::PARAM_YEAR, self::PARAM_FROM, self::PARAM_TO, self::PARAM_STAT], true)) {
                    continue;
                }
                if (array_key_exists($key, $hidden)) {
                    continue;
                }
                $out .= \html_writer::empty_tag('input', [
                    'type' => 'hidden',
                    'name' => $key,
                    'value' => (string)$value,
                ]);
            }
            foreach ($hidden as $key => $value) {
                $out .= \html_writer::empty_tag('input', [
                    'type' => 'hidden',
                    'name' => $key,
                    'value' => (string)$value,
                ]);
            }
            $out .= \html_writer::empty_tag('input', [
                'type' => 'hidden',
                'name' => self::PARAM_PERIOD,
                'value' => $period,
            ]);

            $out .= \html_writer::start_div('aicc-date-filter__fields');
            if ($period === self::PERIOD_YEARPICK) {
                $year = !empty($filter['year']) ? $filter['year'] : self::clamp_year('');
                $out .= \html_writer::start_div('aicc-date-filter__field');
                $out .= \html_writer::tag('label', get_string('dash_filter_year', 'local_tm_certification'), [
                    'for' => 'aicc-filter-yearpick',
                    'class' => 'aicc-date-filter__label',
                ]);
                $yearopts = '';
                foreach (self::available_years() as $optionyear) {
                    $yearopts .= \html_writer::tag('option', $optionyear, [
                        'value' => $optionyear,
                        'selected' => ($optionyear === $year) ? 'selected' : null,
                    ]);
                }
                $out .= \html_writer::tag('select', $yearopts, [
                    'id' => 'aicc-filter-yearpick',
                    'name' => self::PARAM_YEAR,
                    'class' => 'aicc-date-filter__select',
                ]);
                $out .= \html_writer::end_div();
            } else if ($period === self::PERIOD_MONTHPICK) {
                $ym = !empty($filter['ym']) ? $filter['ym'] : (new \DateTimeImmutable('now', \core_date::get_server_timezone_object()))->format('Y-m');
                $yparts = explode('-', $ym);
                $cury = (int)$yparts[0];
                $curm = (int)$yparts[1];
                $nowy = (int)(new \DateTimeImmutable('now', \core_date::get_server_timezone_object()))->format('Y');

                $out .= \html_writer::start_div('aicc-date-filter__field');
                $out .= \html_writer::tag('label', get_string('dash_filter_year', 'local_tm_certification'), [
                    'for' => 'aicc-filter-year',
                    'class' => 'aicc-date-filter__label',
                ]);
                $yearopts = '';
                for ($y = $nowy + 1; $y >= $nowy - 8; $y--) {
                    $yearopts .= \html_writer::tag('option', (string)$y, [
                        'value' => $y,
                        'selected' => ($y === $cury) ? 'selected' : null,
                    ]);
                }
                $out .= \html_writer::tag('select', $yearopts, [
                    'id' => 'aicc-filter-year',
                    'class' => 'aicc-date-filter__select',
                    'data-aicc-ym-part' => 'year',
                ]);
                $out .= \html_writer::end_div();

                $out .= \html_writer::start_div('aicc-date-filter__field');
                $out .= \html_writer::tag('label', get_string('dash_filter_month', 'local_tm_certification'), [
                    'for' => 'aicc-filter-month',
                    'class' => 'aicc-date-filter__label',
                ]);
                $monthopts = '';
                for ($m = 1; $m <= 12; $m++) {
                    $monthopts .= \html_writer::tag('option', sprintf('%02d', $m), [
                        'value' => $m,
                        'selected' => ($m === $curm) ? 'selected' : null,
                    ]);
                }
                $out .= \html_writer::tag('select', $monthopts, [
                    'id' => 'aicc-filter-month',
                    'class' => 'aicc-date-filter__select',
                    'data-aicc-ym-part' => 'month',
                ]);
                $out .= \html_writer::end_div();

                $out .= \html_writer::empty_tag('input', [
                    'type' => 'hidden',
                    'name' => self::PARAM_YM,
                    'id' => 'aicc-filter-ym',
                    'value' => $ym,
                ]);
            } else {
                $out .= \html_writer::start_div('aicc-date-filter__field');
                $out .= \html_writer::tag('label', get_string('dash_filter_from', 'local_tm_certification'), [
                    'for' => 'aicc-date-from',
                    'class' => 'aicc-date-filter__label',
                ]);
                $out .= \html_writer::empty_tag('input', [
                    'type' => 'date',
                    'id' => 'aicc-date-from',
                    'name' => self::PARAM_FROM,
                    'value' => (string)($filter['from'] ?? ''),
                    'class' => 'aicc-date-filter__input',
                ]);
                $out .= \html_writer::end_div();

                $out .= \html_writer::start_div('aicc-date-filter__field');
                $out .= \html_writer::tag('label', get_string('dash_filter_to', 'local_tm_certification'), [
                    'for' => 'aicc-date-to',
                    'class' => 'aicc-date-filter__label',
                ]);
                $out .= \html_writer::empty_tag('input', [
                    'type' => 'date',
                    'id' => 'aicc-date-to',
                    'name' => self::PARAM_TO,
                    'value' => (string)($filter['to'] ?? ''),
                    'class' => 'aicc-date-filter__input',
                ]);
                $out .= \html_writer::end_div();
            }

            $out .= \html_writer::empty_tag('input', [
                'type' => 'submit',
                'value' => get_string('dash_filter_apply', 'local_tm_certification'),
                'class' => 'aicc-btn aicc-btn--primary aicc-btn--sm aicc-date-filter__apply',
            ]);
            $out .= \html_writer::end_div();
            $out .= \html_writer::end_tag('form');

            if ($period === self::PERIOD_MONTHPICK) {
                $out .= \html_writer::script(
                    "(function(){var y=document.getElementById('aicc-filter-year');var m=document.getElementById('aicc-filter-month');"
                    . "var h=document.getElementById('aicc-filter-ym');if(!y||!m||!h){return;}"
                    . "function sync(){var mm=('0'+m.value).slice(-2);h.value=y.value+'-'+mm;}"
                    . "y.addEventListener('change',sync);m.addEventListener('change',sync);sync();})();"
                );
            }
        }

        $out .= \html_writer::end_div();
        return $out;
    }
}
