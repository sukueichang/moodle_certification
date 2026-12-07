<?php
/**
 * National ID backfill import, matching, confirmation, and gap statistics.
 *
 * CSV is always supported. XLSX is supported when PhpSpreadsheet is present
 * in the hosting Moodle installation.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/national_id_helper.php');
require_once(__DIR__ . '/national_id_manager.php');
require_once(__DIR__ . '/permissions_manager.php');

class national_id_backfill {

    public const CFG_GAP_ROLES = 'nationalid_gap_roles';

    public const STATUS_READY = 'ready';
    public const STATUS_SAME = 'same';
    public const STATUS_INVALID = 'invalid';
    public const STATUS_UNMATCHED = 'unmatched';
    public const STATUS_NEEDS_MANUAL = 'needs_manual';
    public const STATUS_CONFLICT = 'conflict';
    public const STATUS_ERROR = 'error';

    /**
     * Parse an uploaded CSV/XLSX file.
     *
     * @return array{rows:array,errors:array,format:string}
     */
    public static function parse_upload(string $content, string $filename): array {
        $extension = \core_text::strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if ($extension === 'xlsx') {
            return self::parse_xlsx($content);
        }
        return self::parse_csv($content);
    }

    /**
     * Parse CSV content. Required: nationalid and either name or both name parts.
     *
     * @return array{rows:array,errors:array,format:string}
     */
    public static function parse_csv(string $content): array {
        $content = self::strip_bom($content);
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return [
                'rows' => [],
                'errors' => [get_string('nationalid_backfill_error_read', 'local_tm_certification')],
                'format' => 'csv',
            ];
        }
        fwrite($handle, $content);
        rewind($handle);

        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);
            return [
                'rows' => [],
                'errors' => [get_string('nationalid_backfill_error_empty', 'local_tm_certification')],
                'format' => 'csv',
            ];
        }
        $map = self::map_headers($header);
        if ($map['nationalid'] === null
                || ($map['name'] === null && ($map['lastname'] === null || $map['firstname'] === null))) {
            fclose($handle);
            return [
                'rows' => [],
                'errors' => [get_string('nationalid_backfill_error_header', 'local_tm_certification')],
                'format' => 'csv',
            ];
        }

        $rows = [];
        $errors = [];
        $line = 1;
        while (($columns = fgetcsv($handle)) !== false) {
            $line++;
            $row = self::columns_to_row($columns, $map, $line);
            if ($row === null) {
                continue;
            }
            if ($row['nationalid'] === '') {
                $errors[] = get_string('nationalid_backfill_error_row_nid', 'local_tm_certification', $line);
                continue;
            }
            if ($row['name'] === '' && ($row['lastname'] === '' || $row['firstname'] === '')) {
                $errors[] = get_string('nationalid_backfill_error_row_name', 'local_tm_certification', $line);
                continue;
            }
            $rows[] = $row;
        }
        fclose($handle);

        return ['rows' => $rows, 'errors' => $errors, 'format' => 'csv'];
    }

    /**
     * Parse XLSX through PhpSpreadsheet when available.
     *
     * @return array{rows:array,errors:array,format:string}
     */
    private static function parse_xlsx(string $content): array {
        if (!class_exists('\PhpOffice\PhpSpreadsheet\IOFactory')) {
            return [
                'rows' => [],
                'errors' => [get_string('nationalid_backfill_error_xlsx_unavailable', 'local_tm_certification')],
                'format' => 'xlsx',
            ];
        }

        $tmpdir = make_temp_directory('local_tm_certification');
        $tmpfile = $tmpdir . DIRECTORY_SEPARATOR . 'nationalid_' . bin2hex(random_bytes(8)) . '.xlsx';
        if (file_put_contents($tmpfile, $content) === false) {
            return [
                'rows' => [],
                'errors' => [get_string('nationalid_backfill_error_read', 'local_tm_certification')],
                'format' => 'xlsx',
            ];
        }

        try {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmpfile);
            $sheetrows = $spreadsheet->getActiveSheet()->toArray('', true, true, false);
        } catch (\Throwable $e) {
            @unlink($tmpfile);
            return [
                'rows' => [],
                'errors' => [get_string('nationalid_backfill_error_read', 'local_tm_certification')],
                'format' => 'xlsx',
            ];
        }
        @unlink($tmpfile);

        if (empty($sheetrows)) {
            return [
                'rows' => [],
                'errors' => [get_string('nationalid_backfill_error_empty', 'local_tm_certification')],
                'format' => 'xlsx',
            ];
        }
        $header = array_shift($sheetrows);
        $map = self::map_headers($header);
        if ($map['nationalid'] === null
                || ($map['name'] === null && ($map['lastname'] === null || $map['firstname'] === null))) {
            return [
                'rows' => [],
                'errors' => [get_string('nationalid_backfill_error_header', 'local_tm_certification')],
                'format' => 'xlsx',
            ];
        }

        $rows = [];
        $errors = [];
        $line = 1;
        foreach ($sheetrows as $columns) {
            $line++;
            $row = self::columns_to_row($columns, $map, $line);
            if ($row === null) {
                continue;
            }
            if ($row['nationalid'] === '') {
                $errors[] = get_string('nationalid_backfill_error_row_nid', 'local_tm_certification', $line);
                continue;
            }
            if ($row['name'] === '' && ($row['lastname'] === '' || $row['firstname'] === '')) {
                $errors[] = get_string('nationalid_backfill_error_row_name', 'local_tm_certification', $line);
                continue;
            }
            $rows[] = $row;
        }
        return ['rows' => $rows, 'errors' => $errors, 'format' => 'xlsx'];
    }

    /**
     * Match and validate rows for preview.
     *
     * @return array{items:array,counts:array}
     */
    public static function preview(array $rows): array {
        $items = [];
        $counts = [
            self::STATUS_READY => 0,
            self::STATUS_SAME => 0,
            self::STATUS_INVALID => 0,
            self::STATUS_UNMATCHED => 0,
            self::STATUS_NEEDS_MANUAL => 0,
            self::STATUS_CONFLICT => 0,
            self::STATUS_ERROR => 0,
            'total' => 0,
        ];
        $seen = [];

        foreach ($rows as $row) {
            $item = self::evaluate_row($row);
            $nationalid = (string)$item['nationalid'];
            if ($nationalid !== '' && isset($seen[$nationalid])) {
                $item['status'] = self::STATUS_INVALID;
                $item['message'] = get_string('nationalid_backfill_duplicate_input', 'local_tm_certification');
                $item['userid'] = 0;
            } else if ($nationalid !== '') {
                $seen[$nationalid] = true;
            }
            $items[] = $item;
            $counts[$item['status']]++;
            $counts['total']++;
        }
        return ['items' => $items, 'counts' => $counts];
    }

    /**
     * Re-evaluate and write each row independently.
     *
     * @return array{written:int,same:int,skipped:int,items:array}
     */
    public static function confirm(array $rows, \stdClass $actor): array {
        $written = 0;
        $same = 0;
        $skipped = 0;
        $items = [];
        $seen = [];

        foreach ($rows as $row) {
            $item = self::evaluate_row($row);
            $nationalid = (string)$item['nationalid'];
            if ($nationalid !== '' && isset($seen[$nationalid])) {
                $item['status'] = self::STATUS_INVALID;
                $item['message'] = get_string('nationalid_backfill_duplicate_input', 'local_tm_certification');
            } else if ($nationalid !== '') {
                $seen[$nationalid] = true;
            }

            if ($item['status'] === self::STATUS_SAME) {
                $same++;
            } else if ($item['status'] === self::STATUS_READY) {
                try {
                    national_id_manager::set_for_user(
                        (int)$item['userid'],
                        (string)$item['nationalid'],
                        $actor,
                        false
                    );
                    $item['status'] = self::STATUS_READY;
                    $item['message'] = get_string('nationalid_backfill_written', 'local_tm_certification');
                    $written++;
                } catch (\Throwable $e) {
                    $item['status'] = self::STATUS_ERROR;
                    $item['message'] = $e->getMessage();
                    $skipped++;
                }
            } else {
                $skipped++;
            }
            $items[] = $item;
        }
        return ['written' => $written, 'same' => $same, 'skipped' => $skipped, 'items' => $items];
    }

    /**
     * Evaluate one source row against current user and national-ID data.
     */
    public static function evaluate_row(array $row): array {
        global $DB;
        $row = self::normalise_row($row);
        $item = $row + [
            'userid' => 0,
            'matchedby' => '',
            'matchedname' => '',
            'matchedemail' => '',
            'name_mismatch' => false,
            'status' => self::STATUS_INVALID,
            'message' => '',
        ];

        $validation = national_id_helper::validate($row['nationalid']);
        if ($row['nationalid'] === '' || !empty($validation)) {
            $item['message'] = $row['nationalid'] === ''
                ? get_string('nationalid_backfill_error_row_nid_plain', 'local_tm_certification')
                : get_string($validation[0], 'local_tm_certification');
            return $item;
        }

        $matches = [];
        if ($row['email'] !== '') {
            $matches = self::find_by_email($row['email']);
            if (!empty($matches)) {
                $item['matchedby'] = 'email';
            }
        }
        if (empty($matches)) {
            $matches = self::find_by_name($row);
            if (!empty($matches)) {
                $item['matchedby'] = 'name';
            }
        }

        if (empty($matches)) {
            $item['status'] = self::STATUS_UNMATCHED;
            $item['message'] = get_string('nationalid_backfill_unmatched', 'local_tm_certification');
            return $item;
        }
        if (count($matches) !== 1) {
            $item['status'] = self::STATUS_NEEDS_MANUAL;
            $item['message'] = get_string('nationalid_backfill_needs_manual', 'local_tm_certification', count($matches));
            return $item;
        }

        $user = reset($matches);
        $item['userid'] = (int)$user->id;
        $item['matchedname'] = self::display_name($user);
        $item['matchedemail'] = (string)$user->email;
        if ($item['matchedby'] === 'email') {
            $item['name_mismatch'] = !self::name_matches_user($row, $user);
        }

        $holder = $DB->get_record('local_tm_cert_niduniq', ['nationalid' => $row['nationalid']]);
        if ($holder && (int)$holder->userid !== (int)$user->id) {
            $item['status'] = self::STATUS_CONFLICT;
            $item['message'] = get_string('error_nationalid_duplicate', 'local_tm_certification');
            return $item;
        }

        $existing = national_id_manager::get_raw((int)$user->id);
        if ($existing === $row['nationalid']) {
            $item['status'] = self::STATUS_SAME;
            $item['message'] = get_string('nationalid_backfill_same', 'local_tm_certification');
        } else if ($existing !== '') {
            $item['status'] = self::STATUS_CONFLICT;
            $item['message'] = get_string('nationalid_backfill_conflict', 'local_tm_certification');
        } else {
            $item['status'] = self::STATUS_READY;
            $item['message'] = get_string('nationalid_backfill_ready', 'local_tm_certification');
        }
        return $item;
    }

    /**
     * Gap-role IDs, falling back to examinee identity roles when unset.
     *
     * @return int[]
     */
    public static function gap_roleids(): array {
        $raw = get_config('local_tm_certification', self::CFG_GAP_ROLES);
        if ($raw === false || $raw === null) {
            return permissions_manager::get_configured_roleids(permissions_manager::CFG_ROLES_EXAMINEE);
        }
        return permissions_manager::parse_roleids((string)$raw);
    }

    /**
     * Count unique, non-deleted users assigned any selected role.
     *
     * @return array{total:int,filled:int,missing:int,rate:float,roleids:array}
     */
    public static function gap_stats(): array {
        global $DB;
        $roleids = self::gap_roleids();
        if (empty($roleids)) {
            return ['total' => 0, 'filled' => 0, 'missing' => 0, 'rate' => 0.0, 'roleids' => []];
        }
        [$insql, $params] = $DB->get_in_or_equal($roleids, SQL_PARAMS_NAMED, 'nidrole');
        $sql = "SELECT DISTINCT u.id
                  FROM {user} u
                  JOIN {role_assignments} ra ON ra.userid = u.id
                 WHERE ra.roleid $insql
                   AND u.deleted = 0
                   AND u.id > 1";
        $userids = array_keys($DB->get_records_sql($sql, $params));
        $total = count($userids);
        $filled = 0;
        if ($total > 0) {
            [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'niduser');
            $filled = (int)$DB->count_records_select('local_tm_cert_niduniq', "userid $usersql", $userparams);
        }
        $missing = $total - $filled;
        $rate = $total > 0 ? round(($filled * 100) / $total, 1) : 0.0;
        return compact('total', 'filled', 'missing', 'rate', 'roleids');
    }

    /**
     * Missing users for CSV export.
     *
     * @return \stdClass[]
     */
    public static function missing_users(): array {
        global $DB;
        $roleids = self::gap_roleids();
        if (empty($roleids)) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($roleids, SQL_PARAMS_NAMED, 'nidrole');
        $sql = "SELECT u.id, u.firstname, u.lastname, u.email, u.username
                  FROM {user} u
                  JOIN {role_assignments} ra ON ra.userid = u.id
             LEFT JOIN {local_tm_cert_niduniq} ni ON ni.userid = u.id
                 WHERE ra.roleid $insql
                   AND u.deleted = 0
                   AND u.id > 1
                   AND ni.id IS NULL
              GROUP BY u.id, u.firstname, u.lastname, u.email, u.username
              ORDER BY u.lastname, u.firstname, u.id";
        return array_values($DB->get_records_sql($sql, $params));
    }

    /**
     * Exception rows CSV. National IDs are masked unless explicitly requested.
     */
    public static function exception_csv(array $items, bool $fullnationalid = false): string {
        $lines = [self::csv_line([
            get_string('nationalid_backfill_col_line', 'local_tm_certification'),
            get_string('fullname'),
            get_string('email'),
            get_string('nationalid_field_name', 'local_tm_certification'),
            get_string('nationalid_backfill_col_status', 'local_tm_certification'),
            get_string('nationalid_backfill_col_message', 'local_tm_certification'),
        ])];
        foreach ($items as $item) {
            if (in_array($item['status'], [self::STATUS_READY, self::STATUS_SAME], true)) {
                continue;
            }
            $name = $item['name'] !== ''
                ? $item['name']
                : ($item['lastname'] . $item['firstname']);
            $nid = $fullnationalid
                ? (string)$item['nationalid']
                : national_id_helper::mask((string)$item['nationalid']);
            $lines[] = self::csv_line([
                (string)$item['line'],
                $name,
                (string)$item['email'],
                $nid,
                (string)$item['status'],
                (string)$item['message'],
            ]);
        }
        return "\xEF\xBB\xBF" . implode("\n", $lines) . "\n";
    }

    public static function missing_csv(array $users): string {
        $lines = [self::csv_line([
            get_string('username'),
            get_string('fullname'),
            get_string('email'),
        ])];
        foreach ($users as $user) {
            $lines[] = self::csv_line([
                (string)$user->username,
                self::display_name($user),
                (string)$user->email,
            ]);
        }
        return "\xEF\xBB\xBF" . implode("\n", $lines) . "\n";
    }

    private static function find_by_email(string $email): array {
        global $DB;
        $emailsql = $DB->sql_like('u.email', ':email', false, true, false);
        $sql = "SELECT u.*
                  FROM {user} u
                 WHERE $emailsql
                   AND u.deleted = 0
                   AND u.id > 1
              ORDER BY u.id";
        return array_values($DB->get_records_sql($sql, [
            'email' => $DB->sql_like_escape(\core_text::strtolower($email)),
        ]));
    }

    private static function find_by_name(array $row): array {
        global $DB;
        $params = [];
        $conditions = [];
        if ($row['lastname'] !== '' && $row['firstname'] !== '') {
            $conditions[] = '(u.lastname = :lastname AND u.firstname = :firstname)';
            $params['lastname'] = $row['lastname'];
            $params['firstname'] = $row['firstname'];
        }
        $fullname = self::source_fullname($row);
        if ($fullname !== '') {
            $lastfirst = $DB->sql_concat('u.lastname', 'u.firstname');
            $firstlast = $DB->sql_concat('u.firstname', 'u.lastname');
            $conditions[] = "($lastfirst = :name_lf OR $firstlast = :name_fl)";
            $params['name_lf'] = $fullname;
            $params['name_fl'] = $fullname;
        }
        if (empty($conditions)) {
            return [];
        }
        $sql = "SELECT u.*
                  FROM {user} u
                 WHERE (" . implode(' OR ', $conditions) . ")
                   AND u.deleted = 0
                   AND u.id > 1
              ORDER BY u.id";
        return array_values($DB->get_records_sql($sql, $params));
    }

    private static function name_matches_user(array $row, \stdClass $user): bool {
        $source = self::source_fullname($row);
        $lastfirst = self::compact_name((string)$user->lastname . (string)$user->firstname);
        $firstlast = self::compact_name((string)$user->firstname . (string)$user->lastname);
        if ($source !== '' && ($source === $lastfirst || $source === $firstlast)) {
            return true;
        }
        return $row['lastname'] !== '' && $row['firstname'] !== ''
            && self::compact_name($row['lastname']) === self::compact_name((string)$user->lastname)
            && self::compact_name($row['firstname']) === self::compact_name((string)$user->firstname);
    }

    private static function source_fullname(array $row): string {
        if ($row['name'] !== '') {
            return self::compact_name($row['name']);
        }
        return self::compact_name($row['lastname'] . $row['firstname']);
    }

    private static function display_name(\stdClass $user): string {
        return trim((string)$user->lastname . (string)$user->firstname);
    }

    private static function compact_name(string $name): string {
        return preg_replace('/[\s　]+/u', '', trim($name));
    }

    private static function normalise_row(array $row): array {
        $name = trim((string)($row['name'] ?? ''));
        $lastname = trim((string)($row['lastname'] ?? ''));
        $firstname = trim((string)($row['firstname'] ?? ''));
        if ($name !== '' && $lastname === '' && $firstname === '') {
            $compact = self::compact_name($name);
            if (\core_text::strlen($compact) >= 2) {
                $lastname = \core_text::substr($compact, 0, 1);
                $firstname = \core_text::substr($compact, 1);
            }
        }
        return [
            'line' => (int)($row['line'] ?? 0),
            'name' => $name,
            'lastname' => $lastname,
            'firstname' => $firstname,
            'email' => \core_text::strtolower(trim((string)($row['email'] ?? ''))),
            'nationalid' => national_id_helper::normalize((string)($row['nationalid'] ?? '')),
        ];
    }

    private static function columns_to_row(array $columns, array $map, int $line): ?array {
        $row = [
            'line' => $line,
            'name' => self::column($columns, $map['name']),
            'lastname' => self::column($columns, $map['lastname']),
            'firstname' => self::column($columns, $map['firstname']),
            'email' => self::column($columns, $map['email']),
            'nationalid' => self::column($columns, $map['nationalid']),
        ];
        $notempty = array_filter($row, static function($value, $key) {
            return $key !== 'line' && trim((string)$value) !== '';
        }, ARRAY_FILTER_USE_BOTH);
        return empty($notempty) ? null : self::normalise_row($row);
    }

    private static function column(array $columns, ?int $index): string {
        if ($index === null || !array_key_exists($index, $columns)) {
            return '';
        }
        return trim((string)$columns[$index]);
    }

    private static function map_headers(array $header): array {
        $map = [
            'name' => null,
            'lastname' => null,
            'firstname' => null,
            'email' => null,
            'nationalid' => null,
        ];
        $aliases = [
            'name' => ['name', 'fullname', 'full_name', '姓名', '名字'],
            'lastname' => ['lastname', 'last_name', 'last name', 'familyname', 'family name', '姓', '姓氏'],
            'firstname' => ['firstname', 'first_name', 'first name', 'givenname', 'given name', '名'],
            'email' => ['email', 'e-mail', 'mail', 'emailaddress', 'email address', '電子郵件', '电子邮箱', '信箱', '邮箱'],
            'nationalid' => ['nationalid', 'national_id', 'national id', '身分證', '身分證字號', '身份证', '身份证字号', 'idno'],
        ];
        foreach ($header as $index => $raw) {
            $key = \core_text::strtolower(trim((string)$raw));
            $key = preg_replace('/^\xef\xbb\xbf/', '', $key);
            foreach ($aliases as $field => $names) {
                if ($map[$field] === null && in_array($key, $names, true)) {
                    $map[$field] = (int)$index;
                }
            }
        }
        return $map;
    }

    private static function csv_line(array $fields): string {
        $escaped = [];
        foreach ($fields as $field) {
            $field = national_id_helper::csv_neutralize((string)$field);
            if (strpbrk($field, ",\"\r\n") !== false) {
                $field = '"' . str_replace('"', '""', $field) . '"';
            }
            $escaped[] = $field;
        }
        return implode(',', $escaped);
    }

    private static function strip_bom(string $content): string {
        return substr($content, 0, 3) === "\xEF\xBB\xBF" ? substr($content, 3) : $content;
    }
}
