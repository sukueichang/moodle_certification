<?php
/**
 * Required-field checks for the shared session form.
 *
 * Same fields the session save already requires: level, start, end, venue,
 * instructor. No extra fields. Client script in session_form.php mirrors
 * missing_keys() and time_order_invalid().
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class session_required {

    /**
     * Stable field order used by the summary message.
     *
     * @return string[]
     */
    public static function field_order() {
        return array('certlevel', 'starttime', 'endtime', 'venueid', 'instructorid');
    }

    /**
     * @param array $data
     * @param array $allowedlevels level code => label
     * @return string[]
     */
    public static function missing_keys(array $data, array $allowedlevels) {
        $missing = array();
        $level = isset($data['certlevel']) ? (string)$data['certlevel'] : '';
        if ($level === '' || !array_key_exists($level, $allowedlevels)) {
            $missing[] = 'certlevel';
        }

        $start = isset($data['starttime']) ? (int)$data['starttime'] : 0;
        $end = isset($data['endtime']) ? (int)$data['endtime'] : 0;
        $orderbad = self::time_order_invalid($data);
        if ($start <= 0 || $orderbad) {
            $missing[] = 'starttime';
        }
        if ($end <= 0 || $orderbad) {
            $missing[] = 'endtime';
        }
        if ((int)(isset($data['venueid']) ? $data['venueid'] : 0) <= 0) {
            $missing[] = 'venueid';
        }
        if ((int)(isset($data['instructorid']) ? $data['instructorid'] : 0) <= 0) {
            $missing[] = 'instructorid';
        }
        return $missing;
    }

    /**
     * Both times are present and the end is not after the start.
     *
     * @param array $data
     * @return bool
     */
    public static function time_order_invalid(array $data) {
        $start = isset($data['starttime']) ? (int)$data['starttime'] : 0;
        $end = isset($data['endtime']) ? (int)$data['endtime'] : 0;
        return $start > 0 && $end > 0 && $end <= $start;
    }

    /**
     * @param string[] $keys
     * @return string[]
     */
    public static function labels_for_keys(array $keys) {
        $map = array(
            'certlevel' => get_string('session_level', 'local_tm_certification'),
            'starttime' => get_string('session_start', 'local_tm_certification'),
            'endtime' => get_string('session_end', 'local_tm_certification'),
            'venueid' => get_string('session_venue', 'local_tm_certification'),
            'instructorid' => get_string('session_instructor', 'local_tm_certification'),
        );
        $labels = array();
        foreach ($keys as $key) {
            if (isset($map[$key])) {
                $labels[] = $map[$key];
            }
        }
        return $labels;
    }

    /**
     * Build the summary without Moodle. $template must still contain {$a}.
     *
     * @param string[] $labels
     * @param string $listsep
     * @param string $template
     * @param string $timeinvalid
     * @param bool $appendtime
     * @return string
     */
    public static function compose(array $labels, $listsep, $template, $timeinvalid, $appendtime) {
        $text = '';
        if ($labels) {
            $joined = implode((string)$listsep, array_values($labels));
            $text = str_replace('{$a}', $joined, (string)$template);
        }
        if ($appendtime) {
            if ($text !== '') {
                $text .= ' ';
            }
            $text .= (string)$timeinvalid;
        }
        return $text;
    }

    /**
     * Empty when the required fields are present and the end is after the start.
     *
     * @param array $data
     * @param array $allowedlevels
     * @return string
     */
    public static function message(array $data, array $allowedlevels) {
        $keys = self::missing_keys($data, $allowedlevels);
        if (!$keys) {
            return '';
        }
        return self::compose(
            self::labels_for_keys($keys),
            get_string('listsep', 'langconfig'),
            get_string('error_session_fields_missing', 'local_tm_certification', '{$a}'),
            get_string('error_session_time_invalid', 'local_tm_certification'),
            self::time_order_invalid($data)
        );
    }
}
