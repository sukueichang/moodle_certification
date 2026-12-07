<?php
/**
 * Taiwan national ID format, checksum, and masking helpers.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class national_id_helper {

    /** Moodle user profile field shortname (custom profile field). */
    public const FIELD_SHORTNAME = 'tmnationalid';

    public const ACTION_CREATE = 'create';
    public const ACTION_UPDATE = 'update';
    public const ACTION_CLEAR = 'clear';

    /** @var array<string,int> Letter → numeric code (戶政司編碼). */
    private static $lettermap = [
        'A' => 10, 'B' => 11, 'C' => 12, 'D' => 13, 'E' => 14, 'F' => 15, 'G' => 16, 'H' => 17,
        'I' => 34, 'J' => 18, 'K' => 19, 'L' => 20, 'M' => 21, 'N' => 22, 'O' => 35, 'P' => 23,
        'Q' => 24, 'R' => 25, 'S' => 26, 'T' => 27, 'U' => 28, 'V' => 29, 'W' => 32, 'X' => 30,
        'Y' => 31, 'Z' => 33,
    ];

    /**
     * Normalise raw input: trim, strip spaces/dashes, uppercase letter.
     * Empty string stays empty (optional field).
     */
    public static function normalize(string $raw): string {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        $raw = preg_replace('/[\s\-]/u', '', $raw);
        return \core_text::strtoupper($raw);
    }

    /**
     * Validate normalised (or raw) national ID.
     *
     * @return string[] empty = ok; otherwise lang string identifiers or messages keys
     */
    public static function validate(string $raw): array {
        $value = self::normalize($raw);
        if ($value === '') {
            return [];
        }
        if (!preg_match('/^[A-Z][0-9]{9}$/', $value)) {
            return ['error_nationalid_format'];
        }
        if (!self::checksum_ok($value)) {
            return ['error_nationalid_checksum'];
        }
        return [];
    }

    public static function is_valid(string $raw): bool {
        return empty(self::validate($raw));
    }

    /**
     * Mask for display / logs: A******789
     */
    public static function mask(string $raw): string {
        $value = self::normalize($raw);
        if ($value === '') {
            return '';
        }
        if (\core_text::strlen($value) < 4) {
            return str_repeat('*', \core_text::strlen($value));
        }
        $first = \core_text::substr($value, 0, 1);
        $last3 = \core_text::substr($value, -3);
        $middlelen = \core_text::strlen($value) - 4;
        if ($middlelen < 0) {
            $middlelen = 0;
        }
        return $first . str_repeat('*', $middlelen) . $last3;
    }

    /**
     * Neutralise Excel/CSV formula injection for export cells.
     */
    public static function csv_neutralize(string $field): string {
        if ($field === '') {
            return $field;
        }
        $first = $field[0];
        if ($first === '=' || $first === '+' || $first === '-' || $first === '@'
                || $first === "\t" || $first === "\r") {
            return "'" . $field;
        }
        return $field;
    }

    /**
     * Partial mask for query logs (email or national id query string).
     */
    public static function mask_query_value(string $method, string $raw): string {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        if ($method === 'nationalid') {
            return self::mask($raw);
        }
        // Email / partial email: keep first 2 + domain hint if present.
        $lower = \core_text::strtolower($raw);
        $at = strpos($lower, '@');
        if ($at === false) {
            $len = \core_text::strlen($lower);
            if ($len <= 2) {
                return str_repeat('*', $len);
            }
            return \core_text::substr($lower, 0, 2) . str_repeat('*', max(1, $len - 2));
        }
        $local = \core_text::substr($lower, 0, $at);
        $domain = \core_text::substr($lower, $at + 1);
        $locallen = \core_text::strlen($local);
        if ($locallen <= 2) {
            $maskedlocal = str_repeat('*', $locallen);
        } else {
            $maskedlocal = \core_text::substr($local, 0, 2) . str_repeat('*', $locallen - 2);
        }
        $dot = strrpos($domain, '.');
        if ($dot === false) {
            $maskeddomain = str_repeat('*', \core_text::strlen($domain));
        } else {
            $tld = \core_text::substr($domain, $dot);
            $maskeddomain = '***' . $tld;
        }
        return $maskedlocal . '@' . $maskeddomain;
    }

    private static function checksum_ok(string $value): bool {
        $letter = $value[0];
        if (!isset(self::$lettermap[$letter])) {
            return false;
        }
        $code = self::$lettermap[$letter];
        $n1 = intdiv($code, 10);
        $n2 = $code % 10;
        $digits = [];
        for ($i = 1; $i <= 9; $i++) {
            $digits[] = (int)$value[$i];
        }
        $sum = $n1 * 1 + $n2 * 9;
        $weights = [8, 7, 6, 5, 4, 3, 2, 1, 1];
        for ($i = 0; $i < 9; $i++) {
            $sum += $digits[$i] * $weights[$i];
        }
        return ($sum % 10) === 0;
    }
}
