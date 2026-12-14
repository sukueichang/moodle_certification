<?php
/**
 * Shared Dashboard date-range filter (instructor / examinee).
 *
 * Query params: aicc_from, aicc_to as YYYY-MM-DD (site timezone).
 * Empty either side means open-ended. Both empty = no date restriction.
 *
 * Admin Dashboard does not use this in the current release; the helper is
 * reusable when Admin gains the same control later.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class dashboard_date_filter {

    const PARAM_FROM = 'aicc_from';
    const PARAM_TO = 'aicc_to';
    const PARAM_STAT = 'aicc_stat';

    /** @var string[] */
    const STAT_KEYS = ['sessions', 'attempts', 'passed', 'rate'];

    /**
     * Read and normalise the current request filter.
     *
     * @return array{from:string,to:string,fromts:?int,tots:?int,stat:string}
     */
    public static function from_request(): array {
        $from = self::normalize_date(optional_param(self::PARAM_FROM, '', PARAM_RAW_TRIMMED));
        $to = self::normalize_date(optional_param(self::PARAM_TO, '', PARAM_RAW_TRIMMED));
        $stat = optional_param(self::PARAM_STAT, '', PARAM_ALPHANUMEXT);
        if (!in_array($stat, self::STAT_KEYS, true)) {
            $stat = '';
        }
        if ($from !== '' && $to !== '' && $from > $to) {
            $tmp = $from;
            $from = $to;
            $to = $tmp;
        }
        return [
            'from' => $from,
            'to' => $to,
            'fromts' => self::start_ts($from),
            'tots' => self::end_ts($to),
            'stat' => $stat,
        ];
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
        $params = [];
        if (!empty($filter['from'])) {
            $params[self::PARAM_FROM] = $filter['from'];
        }
        if (!empty($filter['to'])) {
            $params[self::PARAM_TO] = $filter['to'];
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
        $out = \html_writer::start_tag('form', [
            'method' => 'get',
            'action' => $actionurl->out_omit_querystring(),
            'class' => 'aicc-date-filter',
            'role' => 'search',
        ]);
        foreach ($actionurl->params() as $key => $value) {
            if ($key === self::PARAM_FROM || $key === self::PARAM_TO || $key === self::PARAM_STAT) {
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

        $out .= \html_writer::start_div('aicc-date-filter__row');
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
        $out .= \html_writer::empty_tag('input', [
            'type' => 'submit',
            'value' => get_string('dash_filter_apply', 'local_tm_certification'),
            'class' => 'aicc-btn aicc-btn--primary aicc-btn--sm',
        ]);
        $clear = new \moodle_url($actionurl);
        $clear->remove_params([self::PARAM_FROM, self::PARAM_TO, self::PARAM_STAT]);
        $out .= \html_writer::link(
            $clear,
            get_string('dash_filter_clear', 'local_tm_certification'),
            ['class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm']
        );
        $out .= \html_writer::end_div();
        $out .= \html_writer::end_tag('form');
        return $out;
    }
}
