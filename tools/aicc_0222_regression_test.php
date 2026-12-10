<?php
/**
 * Standalone Automated Regression Test Suite for 0.22.2-AICC:
 *   - Independent attendance_sessions migration (zero-learner, zero-log, historical #809, future #808)
 *   - Same-date / same-name non-merging protection (5-tuple key: attendanceid, groupid, sessdate, duration, description)
 *   - Batch #1 -> Batch #2 patch import using original package (mig_20261210_012407_d98642df) without restoring Batch #1
 *   - local_tm_cert_sessions.attendancesessid linking, backfill for Batch #1 NULL links, valid-link preservation,
 *     mismatch conflict blocking (frontend preview + backend safety gate), and newer-target field preservation
 *   - Shared canonical_hash alignment (enrols practicalscore/practicalpass, sessions, venues, instlvl, instrcert, etc.)
 *   - Exact 1x attendance_sessions counting & TOP_VS_SUMMARY_DIFF == 0 (even with multiple learners per session)
 *   - Post-patch Dry-run idempotency (0 unexpected add / 0 unexpected update / 0 conflict with #1163 auth skip)
 *   - Attendance + practical component link consistency (no duplicate attendance_sessions created)
 *   - Safe Restore of Batch #2 leaving Batch #1 data 100% intact
 *   - Group 2b transaction rollback protection
 *
 * Runs with an in-memory Moodle mock harness (simulated environment; no live Moodle DB or VM).
 * Usage:
 *   $ext = (Split-Path (Get-Command php).Source) + '\ext'
 *   php -d extension_dir="$ext" -d extension=openssl -d extension=zip tools/aicc_0222_regression_test.php
 *
 * @package    local_tm_certification
 */

declare(strict_types=1);

define('MOODLE_INTERNAL', true);
define('SQL_PARAMS_NAMED', 1);
define('IGNORE_MISSING', 0);
define('IGNORE_MULTIPLE', 1);
define('MUST_EXIST', 2);

$tmpRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tm_0222_reg_' . bin2hex(random_bytes(6));
mkdir($tmpRoot, 0700, true);

register_shutdown_function(function () use ($tmpRoot) {
    $rm = function (string $dir) use (&$rm): void {
        if (!is_dir($dir)) {
            if (file_exists($dir)) {
                @unlink($dir);
            }
            return;
        }
        $items = @scandir($dir);
        if (is_array($items)) {
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                $full = $dir . DIRECTORY_SEPARATOR . $item;
                if (is_dir($full)) {
                    $rm($full);
                } else {
                    @chmod($full, 0666);
                    @unlink($full);
                }
            }
        }
        @chmod($dir, 0777);
        @rmdir($dir);
    };
    $rm($tmpRoot);
});

global $CFG, $DB, $MOCK_CONFIG, $MOCK_FS;

$CFG = (object)[
    'dataroot' => $tmpRoot,
    'mnet_localhost_id' => 1,
    'wwwroot' => 'https://aicc.example.test/mymoodle',
    'dirroot' => dirname(__DIR__),
    'disablegradehistory' => 0,
    'gradehistorylifetime' => 0,
];

$MOCK_CONFIG = [
    'local_tm_certification' => [
        'mapping_course_basic' => 101,
        'mapping_course_intermediate' => 102,
        'mapping_course_advanced' => 103,
        'mapping_course_instructor' => 104,
    ],
];

class moodle_exception extends Exception {
    public $errorcode;
    public $module;
    public $a;
    public function __construct($errorcode, $module = '', $link = '', $a = null, $debuginfo = null) {
        $this->errorcode = $errorcode;
        $this->module = $module;
        $this->a = $a;
        parent::__construct($errorcode . ($a !== null ? ': ' . (is_scalar($a) ? $a : json_encode($a)) : ''));
    }
}

class core_text {
    public static function strtolower($str) {
        return strtolower((string)$str);
    }
}

class core_php_time_limit {
    public static function raise($limit = 0) {}
}

class context_system {
    public $id = 1;
    public static function instance() {
        return new self();
    }
}

class context_course {
    public $id;
    public function __construct(int $courseid) {
        $this->id = 1000 + $courseid;
    }
    public static function instance(int $courseid, $strictness = MUST_EXIST) {
        return new self($courseid);
    }
}

class context_module {
    public $id;
    public function __construct(int $cmid) {
        $this->id = 2000 + $cmid;
    }
    public static function instance(int $cmid, $strictness = MUST_EXIST) {
        return new self($cmid);
    }
}

function get_config($plugin, $name = null) {
    global $MOCK_CONFIG;
    if ($name === null) {
        return (object)($MOCK_CONFIG[$plugin] ?? []);
    }
    return $MOCK_CONFIG[$plugin][$name] ?? false;
}

function set_config($name, $value, $plugin = null) {
    global $MOCK_CONFIG;
    $MOCK_CONFIG[$plugin ?? 'core'][$name] = $value;
}

function get_coursemodule_from_instance($modulename, $instance, $courseid = 0, $sectionnum = false, $strictness = IGNORE_MISSING) {
    global $DB;
    $mod = $DB->get_record('modules', ['name' => $modulename]);
    if (!$mod) {
        return false;
    }
    $cond = ['module' => (int)$mod->id, 'instance' => (int)$instance];
    if ($courseid > 0) {
        $cond['course'] = (int)$courseid;
    }
    return $DB->get_record('course_modules', $cond);
}

class stored_file {
    public $record;
    public $bytes;
    public function __construct(array $record, string $bytes) {
        $this->record = $record;
        $this->bytes = $bytes;
    }
    public function get_id(): int { return (int)$this->record['id']; }
    public function get_contenthash(): string { return (string)$this->record['contenthash']; }
    public function delete(): bool {
        global $MOCK_FS, $DB;
        $MOCK_FS->remove_by_id($this->get_id());
        $DB->delete_records('files', ['id' => $this->get_id()]);
        return true;
    }
}

class MockFileStorage {
    private $files = [];
    public function reset(): void { $this->files = []; }
    public function file_exists($contextid, $component, $filearea, $itemid, $filepath, $filename): bool {
        foreach ($this->files as $sf) {
            $r = $sf->record;
            if ((int)$r['contextid'] === (int)$contextid && (string)$r['component'] === (string)$component
                    && (string)$r['filearea'] === (string)$filearea && (int)$r['itemid'] === (int)$itemid
                    && (string)$r['filepath'] === (string)$filepath && (string)$r['filename'] === (string)$filename) {
                return true;
            }
        }
        return false;
    }
    public function create_file_from_string(array $filerecord, string $bytes): stored_file {
        global $DB;
        $filerecord['contenthash'] = sha1($bytes);
        $filerecord['filesize'] = strlen($bytes);
        $id = $DB->insert_record('files', (object)$filerecord);
        $filerecord['id'] = $id;
        $sf = new stored_file($filerecord, $bytes);
        $this->files[$id] = $sf;
        return $sf;
    }
    public function get_file_by_id(int $id) {
        return $this->files[$id] ?? false;
    }
    public function remove_by_id(int $id): void {
        unset($this->files[$id]);
    }
    public function count(): int {
        return count($this->files);
    }
}

$MOCK_FS = new MockFileStorage();
function get_file_storage(): MockFileStorage {
    global $MOCK_FS;
    return $MOCK_FS;
}

class MockLock {
    public function release(): void {}
}
class MockLockFactory {
    public function get_lock($resource, $timeout) { return new MockLock(); }
}

eval('
namespace core\lock {
    class lock_config {
        public static function get_lock_factory($type) { return new \MockLockFactory(); }
    }
}
');

class MockDelegatedTx {
    private $db;
    private $snapshot;
    private $done = false;
    public function __construct(MockDB $db, array $snapshot) {
        $this->db = $db;
        $this->snapshot = $snapshot;
    }
    public function allow_commit(): void {
        if (!$this->done) {
            $this->done = true;
            $this->db->_commit_tx();
        }
    }
    public function rollback($e = null): void {
        if (!$this->done) {
            $this->done = true;
            $this->db->_rollback_tx($this->snapshot);
        }
        if ($e instanceof Throwable) {
            throw $e;
        }
    }
}

class MockDBManager {
    private $db;
    public function __construct(MockDB $db) { $this->db = $db; }
    public function table_exists($table): bool { return $this->db->_has_table((string)$table); }
}

class MockDB {
    public $tables = [];
    public $autoinc = [];
    private $txdepth = 0;

    public function reset(array $tablenames): void {
        $this->tables = [];
        $this->autoinc = [];
        $this->txdepth = 0;
        foreach ($tablenames as $t) {
            $this->tables[$t] = [];
            $this->autoinc[$t] = 1;
        }
    }
    public function _has_table(string $t): bool { return array_key_exists($t, $this->tables); }
    public function get_manager(): MockDBManager { return new MockDBManager($this); }
    public function get_columns(string $table): array {
        $cols = [
            'attendance_sessions' => [
                'id' => 1, 'attendanceid' => 1, 'groupid' => 1, 'sessdate' => 1, 'duration' => 1,
                'lasttaken' => 1, 'lasttakenby' => 1, 'timemodified' => 1, 'description' => 1,
                'descriptionformat' => 1, 'studentscanmark' => 1, 'allowupdatestatus' => 1,
                'studentpassword' => 1, 'autoassignstatus' => 1, 'subnet' => 1, 'automark' => 1,
                'automarkcompleted' => 1, 'statusset' => 1, 'absenteereport' => 1,
                'preventsharedip' => 1, 'preventsharediptime' => 1, 'caleventid' => 1,
                'calendarevent' => 1, 'includeqrcode' => 1, 'rotateqrcode' => 1, 'rotateqrcodesecret' => 1,
            ],
            'attendance_log' => [
                'id' => 1, 'sessionid' => 1, 'studentid' => 1, 'statusid' => 1,
                'statusset' => 1, 'timetaken' => 1, 'takenby' => 1, 'remarks' => 1, 'ipaddress' => 1,
            ],
            'customcert_issues' => [
                'id' => 1, 'userid' => 1, 'customcertid' => 1, 'code' => 1, 'emailed' => 1, 'timecreated' => 1,
            ],
        ];
        return $cols[$table] ?? ['id' => 1];
    }

    public function start_delegated_transaction(): MockDelegatedTx {
        $snap = ['tables' => unserialize(serialize($this->tables)), 'autoinc' => $this->autoinc];
        $this->txdepth++;
        return new MockDelegatedTx($this, $snap);
    }
    public function _commit_tx(): void { $this->txdepth = max(0, $this->txdepth - 1); }
    public function _rollback_tx(array $snap): void {
        $this->tables = $snap['tables'];
        $this->autoinc = $snap['autoinc'];
        $this->txdepth = max(0, $this->txdepth - 1);
    }

    public function insert_record(string $table, $dataobject, $returnid = true) {
        if (!isset($this->tables[$table])) {
            $this->tables[$table] = [];
            $this->autoinc[$table] = 1;
        }
        $arr = (array)$dataobject;
        if (isset($arr['id']) && (int)$arr['id'] > 0) {
            $id = (int)$arr['id'];
            if ($id >= $this->autoinc[$table]) {
                $this->autoinc[$table] = $id + 1;
            }
        } else {
            $id = $this->autoinc[$table]++;
            $arr['id'] = $id;
        }
        $this->tables[$table][$id] = (object)$arr;
        return $returnid ? $id : true;
    }

    public function update_record(string $table, $dataobject): bool {
        $arr = (array)$dataobject;
        $id = (int)$arr['id'];
        if (!isset($this->tables[$table][$id])) {
            throw new RuntimeException("update_record missing {$table}#{$id}");
        }
        $cur = (array)$this->tables[$table][$id];
        foreach ($arr as $k => $v) {
            $cur[$k] = $v;
        }
        $this->tables[$table][$id] = (object)$cur;
        return true;
    }

    public function set_field(string $table, string $newfield, $newvalue, array $conditions = []): bool {
        foreach ($this->get_records($table, $conditions) as $r) {
            $this->tables[$table][(int)$r->id]->$newfield = $newvalue;
        }
        return true;
    }

    public function delete_records(string $table, array $conditions = []): bool {
        if (!isset($this->tables[$table])) {
            return true;
        }
        foreach ($this->get_records($table, $conditions) as $r) {
            unset($this->tables[$table][(int)$r->id]);
        }
        return true;
    }

    public function get_record(string $table, array $conditions, $fields = '*', $strictness = IGNORE_MISSING) {
        $rows = $this->get_records($table, $conditions);
        if (empty($rows)) {
            if ($strictness === MUST_EXIST) {
                throw new RuntimeException("MUST_EXIST failed on {$table}");
            }
            return false;
        }
        return clone reset($rows);
    }

    public function get_records(string $table, ?array $conditions = null, string $sort = '', $fields = '*', $limitfrom = 0, $limitnum = 0): array {
        if (!isset($this->tables[$table])) {
            return [];
        }
        $out = [];
        foreach ($this->tables[$table] as $id => $row) {
            if ($this->matches($row, $conditions ?? [])) {
                $out[$id] = clone $row;
            }
        }
        if ($sort === 'id DESC') {
            krsort($out);
        } else if ($sort === 'id ASC') {
            ksort($out);
        }
        if ($limitnum > 0) {
            $out = array_slice($out, (int)$limitfrom, (int)$limitnum, true);
        }
        return $out;
    }

    public function record_exists(string $table, array $conditions): bool {
        return !empty($this->get_records($table, $conditions));
    }

    public function count_records(string $table, array $conditions = []): int {
        return count($this->get_records($table, $conditions));
    }

    public function get_in_or_equal($items, $type = SQL_PARAMS_NAMED, $prefix = 'param'): array {
        $items = array_values((array)$items);
        if (count($items) === 1) {
            $pname = $prefix . '0';
            return ["= :{$pname}", [$pname => $items[0]]];
        }
        $placeholders = [];
        $params = [];
        foreach ($items as $i => $val) {
            $pname = $prefix . $i;
            $placeholders[] = ':' . $pname;
            $params[$pname] = $val;
        }
        return ['IN (' . implode(',', $placeholders) . ')', $params];
    }

    public function get_record_select(string $table, string $select, array $params = [], $fields = '*', $strictness = IGNORE_MISSING) {
        $rows = $this->get_records_select($table, $select, $params);
        if (empty($rows)) {
            if ($strictness === MUST_EXIST) {
                throw new RuntimeException("MUST_EXIST failed on {$table}");
            }
            return false;
        }
        return clone reset($rows);
    }

    public function get_records_select(string $table, string $select, array $params = [], string $sort = ''): array {
        if (!isset($this->tables[$table])) {
            return [];
        }
        $out = [];
        foreach ($this->tables[$table] as $id => $row) {
            if ($this->eval_where($row, $select, $params)) {
                $out[$id] = clone $row;
            }
        }
        if ($sort === 'id DESC') {
            krsort($out);
        } else if ($sort === 'id ASC') {
            ksort($out);
        }
        return $out;
    }

    public function record_exists_sql(string $sql, array $params = []): bool {
        return !empty($this->get_records_sql($sql, $params));
    }

    public function count_records_sql(string $sql, array $params = []): int {
        if (preg_match('/FROM\s+\{([a-z0-9_]+)\}/i', $sql, $m)) {
            $table = $m[1];
            if (!isset($this->tables[$table])) {
                return 0;
            }
            if (preg_match('/WHERE\s+(.+)$/is', $sql, $wm)) {
                return count($this->get_records_select($table, trim($wm[1]), $params));
            }
            return count($this->tables[$table]);
        }
        return 0;
    }

    public function get_records_sql(string $sql, array $params = [], $limitfrom = 0, $limitnum = 0): array {
        // LOWER(email) = :em AND deleted = 0
        if (stripos($sql, 'LOWER(email)') !== false && isset($params['em'])) {
            $em = strtolower((string)$params['em']);
            $out = [];
            foreach ($this->tables['user'] ?? [] as $id => $u) {
                if ((int)($u->deleted ?? 0) === 0 && strtolower((string)($u->email ?? '')) === $em) {
                    $out[$id] = clone $u;
                }
            }
            return $limitnum > 0 ? array_slice($out, (int)$limitfrom, (int)$limitnum, true) : $out;
        }
        // course_modules JOIN modules (context_matcher)
        if (stripos($sql, 'FROM {course_modules}') !== false && stripos($sql, 'JOIN {modules}') !== false) {
            $mods = [];
            foreach ($this->tables['modules'] ?? [] as $m) {
                $mods[(int)$m->id] = (string)$m->name;
            }
            $out = [];
            foreach ($this->tables['course_modules'] ?? [] as $id => $cm) {
                $row = clone $cm;
                $row->cmid = (int)$cm->id;
                $row->modname = $mods[(int)$cm->module] ?? '';
                if (!isset($row->deletioninprogress)) {
                    $row->deletioninprogress = 0;
                }
                if (isset($params['c0']) || isset($params['c1'])) {
                    $cvals = array_map('intval', array_values($params));
                    if (!in_array((int)$cm->course, $cvals, true)) {
                        continue;
                    }
                }
                $out[$id] = $row;
            }
            return $out;
        }
        // user_enrolments JOIN enrol
        if (stripos($sql, 'FROM {user_enrolments}') !== false && isset($params['cid'], $params['uid'])) {
            $eids = [];
            foreach ($this->tables['enrol'] ?? [] as $e) {
                if ((int)$e->courseid === (int)$params['cid']) {
                    $eids[(int)$e->id] = true;
                }
            }
            $out = [];
            foreach ($this->tables['user_enrolments'] ?? [] as $id => $ue) {
                if ((int)$ue->userid === (int)$params['uid'] && isset($eids[(int)$ue->enrolid])) {
                    $out[$id] = clone $ue;
                }
            }
            return $out;
        }
        // Later batch overlap check in restorer
        if (stripos($sql, 'FROM {local_tm_cert_mig_trk}') !== false && isset($params['impid'])) {
            $later = [];
            foreach ($this->tables['local_tm_cert_mig_imp'] ?? [] as $imp) {
                if ((int)$imp->id > (int)$params['impid']
                        && (string)$imp->restorestatus === 'none'
                        && in_array((string)$imp->status, ['completed', 'partial'], true)) {
                    $later[(int)$imp->id] = true;
                }
            }
            $out = [];
            foreach ($this->tables['local_tm_cert_mig_trk'] ?? [] as $id => $t) {
                if (isset($later[(int)$t->importid])) {
                    $out[$id] = clone $t;
                }
            }
            return $out;
        }
        // Generic FROM {table} [WHERE ...]
        if (preg_match('/FROM\s+\{([a-z0-9_]+)\}(?:\s+[a-z0-9_]+)?(?:\s+WHERE\s+(.+?))?(?:\s+ORDER\s+BY|\s*$)/is', $sql, $m)) {
            $table = $m[1];
            $where = isset($m[2]) ? trim($m[2]) : '';
            if ($where === '') {
                return $this->get_records($table);
            }
            return $this->get_records_select($table, $where, $params);
        }
        return [];
    }

    public function get_field_sql(string $sql, array $params = []) {
        if (preg_match('/MAX\((?:id|timemodified)\)\s+FROM\s+\{([a-z0-9_]+)\}/i', $sql, $m)) {
            $t = $m[1];
            $max = 0;
            foreach ($this->tables[$t] ?? [] as $r) {
                $v = stripos($sql, 'timemodified') !== false ? (int)($r->timemodified ?? 0) : (int)($r->id ?? 0);
                if ($v > $max) {
                    $max = $v;
                }
            }
            return $max;
        }
        return 0;
    }

    private function matches(object $row, array $cond): bool {
        foreach ($cond as $k => $v) {
            $rv = $row->$k ?? null;
            if ((string)$rv !== (string)$v) {
                return false;
            }
        }
        return true;
    }

    private function eval_where(object $row, string $where, array $params): bool {
        $orparts = preg_split('/\s+OR\s+/i', $where);
        foreach ($orparts as $orpart) {
            $andparts = preg_split('/\s+AND\s+/i', trim($orpart));
            $ok = true;
            foreach ($andparts as $clause) {
                $clause = trim($clause, " \t\n\r()");
                if ($clause === '') {
                    continue;
                }
                if (preg_match('/^(?:[a-z0-9_]+\.)?([a-z0-9_]+)\s+IS\s+NULL$/i', $clause, $m)) {
                    $f = $m[1];
                    if (isset($row->$f) && $row->$f !== null) {
                        $ok = false;
                        break;
                    }
                } else if (preg_match('/^(?:[a-z0-9_]+\.)?([a-z0-9_]+)\s*=\s*:([a-z0-9_]+)$/i', $clause, $m)) {
                    $f = $m[1];
                    $p = $m[2];
                    if ((string)($row->$f ?? '') !== (string)($params[$p] ?? '')) {
                        $ok = false;
                        break;
                    }
                } else if (preg_match('/^(?:[a-z0-9_]+\.)?([a-z0-9_]+)\s+IN\s*\(([^)]+)\)$/i', $clause, $m)) {
                    $f = $m[1];
                    $vals = [];
                    foreach (explode(',', $m[2]) as $tok) {
                        $tok = ltrim(trim($tok), ':');
                        if (array_key_exists($tok, $params)) {
                            $vals[] = (string)$params[$tok];
                        }
                    }
                    if (!in_array((string)($row->$f ?? ''), $vals, true)) {
                        $ok = false;
                        break;
                    }
                }
            }
            if ($ok) {
                return true;
            }
        }
        return false;
    }
}

$DB = new MockDB();

require_once dirname(__DIR__) . '/local_tm_certification/classes/migration/archive_store.php';
require_once dirname(__DIR__) . '/local_tm_certification/classes/migration/package_validator.php';
require_once dirname(__DIR__) . '/local_tm_certification/classes/migration/context_matcher.php';
require_once dirname(__DIR__) . '/local_tm_certification/classes/migration/preview_engine.php';
require_once dirname(__DIR__) . '/local_tm_certification/classes/migration/importer.php';
require_once dirname(__DIR__) . '/local_tm_certification/classes/migration/importer_quiz_gac.php';
require_once dirname(__DIR__) . '/local_tm_certification/classes/migration/restorer.php';

use local_tm_certification\migration\importer;
use local_tm_certification\migration\package_validator;
use local_tm_certification\migration\preview_engine;
use local_tm_certification\migration\restorer;

$passed = 0;
$failed = 0;

function assert_true(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

function assert_eq($expected, $actual, string $label): void {
    global $passed, $failed;
    if ($expected === $actual) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label} (expected=" . json_encode($expected) . ", actual=" . json_encode($actual) . ")\n";
    }
}

function init_site_b_db(): void {
    global $DB, $MOCK_FS;
    $MOCK_FS->reset();
    $DB->reset([
        'user', 'role', 'role_assignments', 'course', 'modules', 'course_modules', 'enrol', 'user_enrolments',
        'quiz', 'quiz_slots', 'question', 'question_answers', 'quiz_attempts', 'quiz_grades',
        'question_usages', 'question_attempts', 'question_attempt_steps', 'question_attempt_step_data', 'files',
        'grade_items', 'grade_grades', 'grade_grades_history',
        'attendance', 'attendance_statuses', 'attendance_sessions', 'attendance_log',
        'customcert', 'customcert_issues',
        'local_tm_cert_candidates', 'local_tm_cert_pwbackup', 'local_tm_cert_niduniq', 'local_tm_cert_nidaudit',
        'local_tm_cert_venues', 'local_tm_cert_instlvl', 'local_tm_cert_instrcert', 'local_tm_cert_assess_comp',
        'local_tm_cert_apps', 'local_tm_cert_app_learners', 'local_tm_cert_sessions', 'local_tm_cert_enrols',
        'local_tm_cert_rollcall', 'local_tm_cert_assess_res',
        'local_tm_cert_mig_imp', 'local_tm_cert_mig_map', 'local_tm_cert_mig_trk', 'local_tm_cert_orphan_log',
        'user_info_field', 'user_info_data', 'assign_submission', 'assign_grades',
    ]);

    // Admin + roles
    $DB->insert_record('user', (object)['id' => 2, 'username' => 'admin', 'email' => 'admin@b.test', 'mnethostid' => 1, 'deleted' => 0, 'suspended' => 0, 'firstname' => 'Admin', 'lastname' => 'B', 'institution' => '', 'department' => '', 'phone1' => '', 'phone2' => '', 'timemodified' => 1700000000]);
    $DB->insert_record('role', (object)['id' => 5, 'shortname' => 'student']);
    $DB->insert_record('role', (object)['id' => 3, 'shortname' => 'editingteacher']);

    // Modules
    $DB->insert_record('modules', (object)['id' => 1, 'name' => 'quiz']);
    $DB->insert_record('modules', (object)['id' => 2, 'name' => 'attendance']);
    $DB->insert_record('modules', (object)['id' => 3, 'name' => 'customcert']);

    // Courses (Basic=101, Intermediate=102)
    $DB->insert_record('course', (object)['id' => 101, 'shortname' => 'TM_BASIC', 'fullname' => 'TM Basic', 'idnumber' => 'TM_BASIC']);
    $DB->insert_record('course', (object)['id' => 102, 'shortname' => 'TM_INTER', 'fullname' => 'TM Intermediate', 'idnumber' => 'TM_INTER']);
    $DB->insert_record('enrol', (object)['id' => 11, 'courseid' => 101, 'enrol' => 'manual', 'roleid' => 5]);
    $DB->insert_record('enrol', (object)['id' => 12, 'courseid' => 102, 'enrol' => 'manual', 'roleid' => 5]);

    // Attendance activities on Site B (target IDs differ from Site A!)
    $DB->insert_record('attendance', (object)['id' => 501, 'course' => 101, 'name' => 'Basic Attendance']);
    $DB->insert_record('course_modules', (object)['id' => 601, 'course' => 101, 'module' => 2, 'instance' => 501, 'idnumber' => 'ATT_BASIC']);
    $DB->insert_record('attendance_statuses', (object)['id' => 901, 'attendanceid' => 501, 'acronym' => '參', 'description' => 'Present']);

    $DB->insert_record('attendance', (object)['id' => 502, 'course' => 102, 'name' => 'Intermediate Attendance']);
    $DB->insert_record('course_modules', (object)['id' => 602, 'course' => 102, 'module' => 2, 'instance' => 502, 'idnumber' => 'ATT_INTER']);
    $DB->insert_record('attendance_statuses', (object)['id' => 902, 'attendanceid' => 502, 'acronym' => '參', 'description' => 'Present']);

    // Mapped grade item (target 1001) — while source #1163 is intentionally unmapped
    $DB->insert_record('grade_items', (object)['id' => 1001, 'courseid' => 101, 'itemtype' => 'mod', 'itemmodule' => 'attendance', 'iteminstance' => 501, 'itemnumber' => 0, 'itemname' => 'Basic Attendance', 'idnumber' => 'GI_ATT_BASIC']);
}

function build_zip_pkg(string $zippath, array $datafiles, array $manifestoverrides = []): string {
    $checksums = [];
    $jsonblobs = [];
    foreach ($datafiles as $rel => $payload) {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $jsonblobs[$rel] = $json;
        $checksums[$rel] = hash('sha256', $json);
    }
    ksort($checksums);
    $checksumsjson = json_encode($checksums, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $manifest = array_merge([
        'schema' => 'tm_cert_migration',
        'format_version' => '1.0.0',
        'package_id' => 'mig_20261210_012407_d98642df',
        'export_time' => 1765329847,
        'date_from' => '2026-11-30',
        'date_to' => '2026-12-10',
        'ts_from' => 1764460800,
        'ts_to' => 1765411199,
        'payload_sha256' => hash('sha256', $checksumsjson),
        'source_site' => [
            'wwwroot' => 'https://moodle.tm-robot.com/mymoodle',
            'moodle_release' => '3.10.4',
            'plugin_version' => '0.22.2-AICC',
        ],
    ], $manifestoverrides);

    if (file_exists($zippath)) {
        @unlink($zippath);
    }
    $zip = new ZipArchive();
    if ($zip->open($zippath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Cannot create test ZIP');
    }
    $zip->addFromString('checksums.json', $checksumsjson);
    $zip->addFromString('manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    foreach ($jsonblobs as $rel => $bytes) {
        $zip->addFromString($rel, $bytes);
    }
    $zip->close();
    return $zippath;
}

function base_site_context(): array {
    return [
        'courses' => [
            ['id' => 11, 'shortname' => 'TM_BASIC', 'fullname' => 'TM Basic', 'cert_level' => 'basic'],
            ['id' => 12, 'shortname' => 'TM_INTER', 'fullname' => 'TM Intermediate', 'cert_level' => 'intermediate'],
        ],
        'roles' => [
            ['id' => 5, 'shortname' => 'student'],
            ['id' => 3, 'shortname' => 'editingteacher'],
        ],
        'course_modules' => [
            ['cmid' => 61, 'courseid' => 11, 'module' => 'attendance', 'instance' => 51, 'idnumber' => 'ATT_BASIC', 'name' => 'Basic Attendance'],
            ['cmid' => 62, 'courseid' => 12, 'module' => 'attendance', 'instance' => 52, 'idnumber' => 'ATT_INTER', 'name' => 'Intermediate Attendance'],
        ],
        'quizzes' => [],
        'quiz_slots' => [],
        'questions' => [],
        'question_answers' => [],
        'attendance' => [
            ['id' => 51, 'courseid' => 11, 'cmid' => 61, 'name' => 'Basic Attendance'],
            ['id' => 52, 'courseid' => 12, 'cmid' => 62, 'name' => 'Intermediate Attendance'],
        ],
        'attendance_statuses' => [
            ['id' => 91, 'attendanceid' => 51, 'acronym' => '參', 'description' => 'Present'],
            ['id' => 92, 'attendanceid' => 52, 'acronym' => '參', 'description' => 'Present'],
        ],
        'customcert' => [],
        'grade_items' => [
            ['id' => 101, 'courseid' => 11, 'course_shortname' => 'TM_BASIC', 'itemtype' => 'mod', 'itemmodule' => 'attendance', 'iteminstance' => 51, 'itemname' => 'Basic Attendance', 'idnumber' => 'GI_ATT_BASIC'],
            ['id' => 1163, 'courseid' => 11, 'course_shortname' => 'TM_BASIC', 'itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => 42, 'itemname' => '高級檢定講師術科影片上傳區', 'idnumber' => ''],
        ],
    ];
}

function make_package_files(array $overrides = []): array {
    // 2026-12-03 15:44-19:44 UTC+8 (dur 14400) & 2026-12-19 14:03-18:03 UTC+8 (dur 14400)
    $ts809 = 1796283840; // historical (#809)
    $ts808 = 1797660180; // future (#808)
    $ts800 = 1796025600; // existing session with 3 learners' attendance_log

    $defaults = [
        'data/site_context.json' => base_site_context(),
        'data/users.json' => [
            'users' => [
                ['id' => 10, 'username' => 'inst1', 'email' => 'inst1@a.test', 'firstname' => 'Inst', 'lastname' => 'One', 'password' => '$2y$10$h1', 'auth' => 'manual', 'timemodified' => 1765300000],
                ['id' => 21, 'username' => 'stu1', 'email' => 'stu1@a.test', 'firstname' => 'Stu', 'lastname' => 'One', 'password' => '$2y$10$h2', 'auth' => 'manual', 'timemodified' => 1765300000],
                ['id' => 22, 'username' => 'stu2', 'email' => 'stu2@a.test', 'firstname' => 'Stu', 'lastname' => 'Two', 'password' => '$2y$10$h3', 'auth' => 'manual', 'timemodified' => 1765300000],
                ['id' => 23, 'username' => 'stu3', 'email' => 'stu3@a.test', 'firstname' => 'Stu', 'lastname' => 'Three', 'password' => '$2y$10$h4', 'auth' => 'manual', 'timemodified' => 1765300000],
            ],
            'role_assignments' => [],
            'user_enrolments' => [],
            'candidates' => [],
            'pwbackup' => [],
        ],
        'data/cert_catalog.json' => [
            'venues' => [
                ['id' => 1, 'venuecode' => 'V01', 'name' => 'Taipei Lab', 'certlevel' => 'basic', 'passedat' => 1760000000, 'active' => 1, 'timemodified' => 1765300000],
                ['id' => 2, 'venuecode' => 'V02', 'name' => 'Taichung Lab', 'certlevel' => 'intermediate', 'passedat' => 1760000000, 'active' => 1, 'timemodified' => 1765300000],
            ],
            'instlvl' => [],
            'instrcert' => [],
            'assess_comp' => [],
        ],
        'data/cert_sessions.json' => [
            'sessions' => [
                // Session linked to #800 (already has attendance_log)
                ['id' => 300, 'courseid' => 11, 'name' => 'Basic Past', 'certlevel' => 'basic', 'venueid' => 1, 'venue' => 'Taipei Lab', 'starttime' => $ts800, 'endtime' => $ts800 + 14400, 'instructorid' => 10, 'status' => 1, 'attendancecmid' => 61, 'attendancesessid' => 800, 'timemodified' => 1765300000],
                // Session linked to #808 (future, 0 learners, 0 attendance_log)
                ['id' => 301, 'courseid' => 11, 'name' => 'Basic Future #808', 'certlevel' => 'basic', 'venueid' => 1, 'venue' => 'Taipei Lab', 'starttime' => $ts808, 'endtime' => $ts808 + 14400, 'instructorid' => 10, 'status' => 1, 'attendancecmid' => 61, 'attendancesessid' => 808, 'timemodified' => 1765300000],
                // Session linked to #809 (historical, 0 learners, 0 attendance_log)
                ['id' => 302, 'courseid' => 12, 'name' => 'Inter Past #809', 'certlevel' => 'intermediate', 'venueid' => 2, 'venue' => 'Taichung Lab', 'starttime' => $ts809, 'endtime' => $ts809 + 14400, 'instructorid' => 10, 'status' => 1, 'attendancecmid' => 62, 'attendancesessid' => 809, 'timemodified' => 1765300000],
            ],
            'enrols' => [
                ['id' => 401, 'sessionid' => 300, 'userid' => 21, 'status' => 1, 'practicalscore' => 92.5, 'practicalpass' => 1, 'timemodified' => 1765300000],
                ['id' => 402, 'sessionid' => 300, 'userid' => 22, 'status' => 1, 'practicalscore' => 85.0, 'practicalpass' => 1, 'timemodified' => 1765300000],
            ],
            'rollcall' => [],
            'assess_res' => [],
            'apps' => [],
            'app_learners' => [],
        ],
        'data/quiz_attempts.json' => [
            'quiz_attempts' => [],
            'question_usages' => [],
            'question_attempts' => [],
            'question_attempt_steps' => [],
            'question_attempt_step_data' => [],
            'quiz_grades' => [],
        ],
        'data/grades_attendance_certs.json' => [
            'grade_grades' => [
                // Unmapped #1163 (authorized skip)
                ['id' => 701, 'itemid' => 1163, 'userid' => 21, 'rawgrade' => 90, 'finalgrade' => 90, 'timemodified' => 1765300000],
            ],
            'attendance_sessions' => [
                ['id' => 800, 'attendanceid' => 51, 'groupid' => 0, 'sessdate' => $ts800, 'duration' => 14400, 'description' => 'Basic Past Session', 'descriptionformat' => 1, 'timemodified' => 1765300000],
                // Zero-log future session #808 (Basic, 2026/12/19 14:03-18:03)
                ['id' => 808, 'attendanceid' => 51, 'groupid' => 0, 'sessdate' => $ts808, 'duration' => 14400, 'description' => 'Basic Future #808', 'descriptionformat' => 1, 'timemodified' => 1765300000],
                // Zero-log historical session #809 (Intermediate, 2026/12/03 15:44-19:44)
                ['id' => 809, 'attendanceid' => 52, 'groupid' => 0, 'sessdate' => $ts809, 'duration' => 14400, 'description' => 'Inter Past #809', 'descriptionformat' => 1, 'timemodified' => 1765300000],
            ],
            'attendance_log' => [
                // 3 learners on session #800 (tests 1x attendance_sessions counting!)
                ['id' => 901, 'sessionid' => 800, 'studentid' => 21, 'statusid' => 91, 'status_acronym' => '參', 'statusset' => '91', 'timetaken' => 1765300000, 'takenby' => 10, 'remarks' => ''],
                ['id' => 902, 'sessionid' => 800, 'studentid' => 22, 'statusid' => 91, 'status_acronym' => '參', 'statusset' => '91', 'timetaken' => 1765300000, 'takenby' => 10, 'remarks' => ''],
                ['id' => 903, 'sessionid' => 800, 'studentid' => 23, 'statusid' => 91, 'status_acronym' => '參', 'statusset' => '91', 'timetaken' => 1765300000, 'takenby' => 10, 'remarks' => ''],
            ],
            'customcert_issues' => [],
        ],
        'data/attachments_index.json' => [
            'attachments' => [],
        ],
    ];
    return array_replace_recursive($defaults, $overrides);
}

$authskip1163 = [
    'package_id' => 'mig_20261210_012407_d98642df',
    'source_wwwroot' => 'https://moodle.tm-robot.com/mymoodle',
    'grade_item_ids' => [1163],
    'reason' => 'Owner approved skip for Grade Item #1163',
];

echo "=== 0.22.2-AICC Comprehensive Regression Test Suite ===\n\n";

// =========================================================================
// [T1] Zero-log, zero-learner, historical (#809) & future (#808) independent migration
// =========================================================================
echo "[T1] Independent attendance_sessions migration (#808 future, #809 historical, 0 logs)\n";
init_site_b_db();
$zip1 = build_zip_pkg($tmpRoot . DIRECTORY_SEPARATOR . 't1.zip', make_package_files());
$val1 = package_validator::validate_and_load($zip1, true);
$pv1 = preview_engine::build_preview($val1['manifest'], $val1['data'], null, $authskip1163);

assert_true($pv1['can_import'], 'T1 preview can_import=true with #1163 authorized skip');
assert_eq(3, $pv1['summary']['attendance_sessions']['add'], 'T1 preview sees all 3 attendance_sessions (#800, #808, #809) as add');
assert_eq(3, $pv1['summary']['sessions']['add'], 'T1 preview sees 3 cert sessions as add');

$res1 = importer::execute_import($zip1, 2, $pv1['state_fingerprint'], $authskip1163);
assert_eq('completed', $res1['status'], 'T1 import completes with status=completed');
assert_eq(0, $res1['counts']['failed'], 'T1 zero failed');
assert_eq(3, $DB->count_records('attendance_sessions'), 'T1 all 3 attendance_sessions (#800, #808, #809) created in DB');
assert_eq(3, $res1['summary']['attendance_sessions']['added'], 'T1 attendance_sessions summary added=3');
assert_eq(0, $res1['summary']['attendance_sessions']['skipped'], 'T1 attendance_sessions summary skipped=0 (no multi-learner double count)');

// Verify exact preview == actual counts across ALL buckets!
assert_eq($pv1['totals']['add'], $res1['counts']['added'], 'T1 Preview total add == Actual total added');
assert_eq($pv1['totals']['update'], $res1['counts']['updated'], 'T1 Preview total update == Actual total updated');
assert_eq($pv1['totals']['skip'], $res1['counts']['skipped'], 'T1 Preview total skip == Actual total skipped');
assert_eq($pv1['totals']['authorized_skip'], $res1['counts']['authorized_skipped'], 'T1 Preview total auth_skip == Actual total auth_skip');

// Verify local_tm_cert_sessions.attendancesessid mapped to target IDs (NOT raw 800/808/809!)
$s808 = $DB->get_record('local_tm_cert_sessions', ['name' => 'Basic Future #808'], '*', MUST_EXIST);
$s809 = $DB->get_record('local_tm_cert_sessions', ['name' => 'Inter Past #809'], '*', MUST_EXIST);
$as808 = $DB->get_record('attendance_sessions', ['description' => 'Basic Future #808'], '*', MUST_EXIST);
$as809 = $DB->get_record('attendance_sessions', ['description' => 'Inter Past #809'], '*', MUST_EXIST);
assert_eq((int)$as808->id, (int)$s808->attendancesessid, 'T1 #808 cert session linked to target attendance_session.id');
assert_true((int)$s808->attendancesessid !== 808, 'T1 #808 attendancesessid is translated target ID (not raw source 808)');
assert_eq(501, (int)$as808->attendanceid, 'T1 #808 mapped to Basic target attendance #501');
assert_eq(14400, (int)$as808->duration, 'T1 #808 duration preserved (14400s = 4h)');
assert_eq((int)$as809->id, (int)$s809->attendancesessid, 'T1 #809 cert session linked to target attendance_session.id');
assert_true((int)$s809->attendancesessid !== 809, 'T1 #809 attendancesessid is translated target ID (not raw source 809)');
assert_eq(502, (int)$as809->attendanceid, 'T1 #809 mapped to Intermediate target attendance #502');
assert_eq(601, (int)$s808->attendancecmid, 'T1 #808 attendancecmid mapped to target cm #601');
assert_eq(602, (int)$s809->attendancecmid, 'T1 #809 attendancecmid mapped to target cm #602');

// =========================================================================
// [T2] Same-date / same-name non-merging protection
// =========================================================================
echo "\n[T2] Same-date / same-name non-merging protection\n";
init_site_b_db();
$tsSame = 1797660180;
$filesT2 = make_package_files();
$filesT2['data/grades_attendance_certs.json']['attendance_sessions'] = [
    ['id' => 810, 'attendanceid' => 51, 'groupid' => 0, 'sessdate' => $tsSame, 'duration' => 7200, 'description' => 'Morning Slot', 'descriptionformat' => 1, 'timemodified' => 1765300000],
    // Same sessdate, DIFFERENT duration
    ['id' => 811, 'attendanceid' => 51, 'groupid' => 0, 'sessdate' => $tsSame, 'duration' => 14400, 'description' => 'Morning Slot', 'descriptionformat' => 1, 'timemodified' => 1765300000],
    // Same sessdate + duration, DIFFERENT description
    ['id' => 812, 'attendanceid' => 51, 'groupid' => 0, 'sessdate' => $tsSame, 'duration' => 14400, 'description' => 'Afternoon Slot', 'descriptionformat' => 1, 'timemodified' => 1765300000],
    // Same description + duration, DIFFERENT sessdate
    ['id' => 813, 'attendanceid' => 51, 'groupid' => 0, 'sessdate' => $tsSame + 86400, 'duration' => 14400, 'description' => 'Afternoon Slot', 'descriptionformat' => 1, 'timemodified' => 1765300000],
];
$filesT2['data/grades_attendance_certs.json']['attendance_log'] = [];
$filesT2['data/cert_sessions.json']['sessions'] = [];
$filesT2['data/cert_sessions.json']['enrols'] = [];
$zipT2 = build_zip_pkg($tmpRoot . DIRECTORY_SEPARATOR . 't2.zip', $filesT2);
$valT2 = package_validator::validate_and_load($zipT2, true);
$pvT2 = preview_engine::build_preview($valT2['manifest'], $valT2['data'], null, $authskip1163);
$resT2 = importer::execute_import($zipT2, 2, $pvT2['state_fingerprint'], $authskip1163);
assert_eq(4, $DB->count_records('attendance_sessions'), 'T2 all 4 distinct sessions created without wrongful merging');
assert_eq(4, $resT2['summary']['attendance_sessions']['added'], 'T2 attendance_sessions added=4');
assert_eq(0, $resT2['summary']['attendance_sessions']['skipped'], 'T2 attendance_sessions skipped=0');

// =========================================================================
// [T3] Batch #1 -> Batch #2 Patch Import (same ZIP, no restore of Batch #1)
//      + 1x attendance_sessions skipped count + Safe Restore of Batch #2
// =========================================================================
echo "\n[T3] Batch #1 -> Batch #2 patch import (same ZIP) & Safe Restore of Batch #2\n";
init_site_b_db();
$pkgFiles = make_package_files();
$zipPatch = build_zip_pkg($tmpRoot . DIRECTORY_SEPARATOR . 'patch.zip', $pkgFiles);
$valP = package_validator::validate_and_load($zipPatch, true);

// Simulate exact post-Batch #1 state (as produced by 0.22.1):
// Run import once, then simulate 0.22.1's missing #808/#809 and NULL attendancesessid on all 3 sessions.
$pvInit = preview_engine::build_preview($valP['manifest'], $valP['data'], null, $authskip1163);
$batch1 = importer::execute_import($zipPatch, 2, $pvInit['state_fingerprint'], $authskip1163);
$batch1Id = (int)$batch1['importid'];
// Simulate 0.22.1 Batch #1 defects: remove #808 & #809 attendance_sessions and null out attendancesessid on all 3 cert sessions.
$as808row = $DB->get_record('attendance_sessions', ['description' => 'Basic Future #808'], '*', MUST_EXIST);
$as809row = $DB->get_record('attendance_sessions', ['description' => 'Inter Past #809'], '*', MUST_EXIST);
$as800row = $DB->get_record('attendance_sessions', ['description' => 'Basic Past Session'], '*', MUST_EXIST);
$DB->delete_records('attendance_sessions', ['id' => (int)$as808row->id]);
$DB->delete_records('attendance_sessions', ['id' => (int)$as809row->id]);
foreach ($DB->get_records('local_tm_cert_sessions') as $cs) {
    $DB->set_field('local_tm_cert_sessions', 'attendancesessid', null, ['id' => (int)$cs->id]);
}
assert_eq(1, $DB->count_records('attendance_sessions'), 'T3 setup: only #800 exists after simulated Batch #1');

// Dry-run with SAME ZIP on 0.22.2:
$pvPatch = preview_engine::build_preview($valP['manifest'], $valP['data'], null, $authskip1163);
assert_true($pvPatch['can_import'], 'T3 patch Dry-run can_import=true');
assert_eq(0, $pvPatch['totals']['conflict'], 'T3 patch Dry-run conflict=0');
assert_eq(2, $pvPatch['summary']['attendance_sessions']['add'], 'T3 patch Dry-run attendance_sessions add=2 (#808, #809)');
assert_eq(1, $pvPatch['summary']['attendance_sessions']['skip'], 'T3 patch Dry-run attendance_sessions skip=1 (#800)');
assert_eq(3, $pvPatch['summary']['sessions']['update'], 'T3 patch Dry-run sessions update=3 (all 3 missing attendancesessid backfill)');
assert_eq(0, $pvPatch['summary']['users']['add'], 'T3 patch Dry-run users add=0');
assert_eq(0, $pvPatch['summary']['enrols']['add'], 'T3 patch Dry-run enrols add=0');
assert_eq(0, $pvPatch['summary']['enrols']['update'], 'T3 patch Dry-run enrols update=0');
assert_eq(0, $pvPatch['summary']['attendance_log']['add'], 'T3 patch Dry-run attendance_log add=0');
assert_eq(3, $pvPatch['summary']['attendance_log']['skip'], 'T3 patch Dry-run attendance_log skip=3');

// Execute Batch #2 patch import:
$batch2 = importer::execute_import($zipPatch, 2, $pvPatch['state_fingerprint'], $authskip1163);
$batch2Id = (int)$batch2['importid'];
assert_eq('completed', $batch2['status'], 'T3 Batch #2 completes cleanly');
assert_eq(0, $batch2['counts']['failed'], 'T3 Batch #2 failed=0');
assert_eq(3, $DB->count_records('attendance_sessions'), 'T3 Batch #2 restored missing #808 & #809 (total=3)');
assert_eq(2, $batch2['summary']['attendance_sessions']['added'], 'T3 Batch #2 attendance_sessions added=2');
assert_eq(1, $batch2['summary']['attendance_sessions']['skipped'], 'T3 Batch #2 attendance_sessions skipped=1 (NOT 3x for 3 learners!)');
assert_eq(3, $batch2['summary']['sessions']['updated'], 'T3 Batch #2 sessions updated=3 (backfilled attendancesessid)');

// Verify TOP_VS_SUMMARY_DIFF == 0 and Preview == Actual 100%!
$imp2Row = $DB->get_record('local_tm_cert_mig_imp', ['id' => $batch2Id], '*', MUST_EXIST);
$sum2 = json_decode((string)$imp2Row->summaryjson, true);
$sadd = $supd = $sskip = 0;
foreach ($sum2 as $ent => $r) {
    if (is_array($r) && array_key_exists('added', $r)) {
        $sadd += (int)$r['added'];
        $supd += (int)$r['updated'];
        $sskip += (int)$r['skipped'] + (int)($r['stale_skipped'] ?? 0);
    }
}
assert_eq($sadd, (int)$imp2Row->addedcount, 'T3 TOP_VS_SUMMARY_DIFF add == 0');
assert_eq($supd, (int)$imp2Row->updatedcount, 'T3 TOP_VS_SUMMARY_DIFF upd == 0');
assert_eq($sskip, (int)$imp2Row->skippedcount, 'T3 TOP_VS_SUMMARY_DIFF skip == 0');
assert_eq($pvPatch['totals']['add'], (int)$imp2Row->addedcount, 'T3 Preview total add == Batch #2 addedcount');
assert_eq($pvPatch['totals']['update'], (int)$imp2Row->updatedcount, 'T3 Preview total update == Batch #2 updatedcount');
assert_eq($pvPatch['totals']['skip'], (int)$imp2Row->skippedcount, 'T3 Preview total skip == Batch #2 skippedcount');

// Verify all 3 cert sessions now point to their exact target attendance_sessions IDs!
$cs300 = $DB->get_record('local_tm_cert_sessions', ['name' => 'Basic Past'], '*', MUST_EXIST);
$cs301 = $DB->get_record('local_tm_cert_sessions', ['name' => 'Basic Future #808'], '*', MUST_EXIST);
$cs302 = $DB->get_record('local_tm_cert_sessions', ['name' => 'Inter Past #809'], '*', MUST_EXIST);
$new808 = $DB->get_record('attendance_sessions', ['description' => 'Basic Future #808'], '*', MUST_EXIST);
$new809 = $DB->get_record('attendance_sessions', ['description' => 'Inter Past #809'], '*', MUST_EXIST);
assert_eq((int)$as800row->id, (int)$cs300->attendancesessid, 'T3 session #300 linked to existing target #800');
assert_eq((int)$new808->id, (int)$cs301->attendancesessid, 'T3 session #301 linked to newly inserted target #808');
assert_eq((int)$new809->id, (int)$cs302->attendancesessid, 'T3 session #302 linked to newly inserted target #809');

// Verify Post-Patch Dry-run with SAME ZIP -> 0 add, 0 update, 0 stale_skip, 0 conflict!
$pvAfter = preview_engine::build_preview($valP['manifest'], $valP['data'], null, $authskip1163);
assert_true($pvAfter['can_import'], 'T3 post-patch Dry-run can_import=true');
assert_eq(0, $pvAfter['totals']['add'], 'T3 post-patch Dry-run total add == 0');
assert_eq(0, $pvAfter['totals']['update'], 'T3 post-patch Dry-run total update == 0');
assert_eq(0, $pvAfter['totals']['stale_skip'], 'T3 post-patch Dry-run total stale_skip == 0');
assert_eq(0, $pvAfter['totals']['conflict'], 'T3 post-patch Dry-run total conflict == 0');
assert_eq(1, $pvAfter['totals']['authorized_skip'], 'T3 post-patch Dry-run authorized_skip == 1 (#1163)');

// Safe Restore of Batch #2 must ONLY undo Batch #2 and leave Batch #1 100% intact!
$safe2 = restorer::check_restore_safety($batch2Id);
assert_true($safe2['safe'], 'T3 Batch #2 check_restore_safety safe=true');
$rest2 = restorer::restore_batch($batch2Id, 2);
assert_true($rest2['ok'], 'T3 Batch #2 restore_batch ok=true');
assert_eq(1, $DB->count_records('attendance_sessions'), 'T3 after restoring Batch #2, only Batch #1 #800 remains');
assert_eq(3, $DB->count_records('local_tm_cert_sessions'), 'T3 Batch #1 cert sessions preserved after restoring Batch #2');
assert_eq(3, $DB->count_records('attendance_log'), 'T3 Batch #1 attendance_log preserved after restoring Batch #2');
assert_eq(2, $DB->count_records('local_tm_cert_enrols'), 'T3 Batch #1 enrols preserved after restoring Batch #2');
$cs301AfterRestore = $DB->get_record('local_tm_cert_sessions', ['id' => (int)$cs301->id], '*', MUST_EXIST);
assert_eq(null, $cs301AfterRestore->attendancesessid, 'T3 Batch #2 restore reverted attendancesessid back to NULL');

// =========================================================================
// [T4] Existing valid attendancesessid preserved when source has NULL
// =========================================================================
echo "\n[T4] Existing valid attendancesessid preserved when source has NULL\n";
// Re-apply patch so #301 has valid attendancesessid, then import package where source attendancesessid=null.
$pvRe = preview_engine::build_preview($valP['manifest'], $valP['data'], null, $authskip1163);
importer::execute_import($zipPatch, 2, $pvRe['state_fingerprint'], $authskip1163);
$cs301Linked = $DB->get_record('local_tm_cert_sessions', ['name' => 'Basic Future #808'], '*', MUST_EXIST);
$savedAttSessId = (int)$cs301Linked->attendancesessid;
assert_true($savedAttSessId > 0, 'T4 setup: #301 has valid attendancesessid');

$filesNullSrc = make_package_files();
$filesNullSrc['data/cert_sessions.json']['sessions'][1]['attendancesessid'] = null;
$filesNullSrc['data/cert_sessions.json']['sessions'][1]['name'] = 'Basic Future #808 Renamed';
$filesNullSrc['data/cert_sessions.json']['sessions'][1]['timemodified'] = 1765399999;
$zipNullSrc = build_zip_pkg($tmpRoot . DIRECTORY_SEPARATOR . 'nullsrc.zip', $filesNullSrc, ['export_time' => 1765399999]);
$valNS = package_validator::validate_and_load($zipNullSrc, true);
$pvNS = preview_engine::build_preview($valNS['manifest'], $valNS['data'], null, $authskip1163);
assert_true($pvNS['can_import'], 'T4 null source attendancesessid can_import=true');
importer::execute_import($zipNullSrc, 2, $pvNS['state_fingerprint'], $authskip1163);
$cs301After = $DB->get_record('local_tm_cert_sessions', ['id' => (int)$cs301Linked->id], '*', MUST_EXIST);
assert_eq($savedAttSessId, (int)$cs301After->attendancesessid, 'T4 existing valid attendancesessid preserved (not cleared by NULL source)');

// =========================================================================
// [T5] Mismatched attendancesessid conflict blocking (Preview + Backend Gate)
// =========================================================================
echo "\n[T5] Mismatched attendancesessid conflict blocking\n";
$wrongAttId = (int)$DB->insert_record('attendance_sessions', (object)[
    'attendanceid' => 501, 'groupid' => 0, 'sessdate' => 1799999999, 'duration' => 3600,
    'description' => 'Different Session', 'descriptionformat' => 1, 'timemodified' => 1765300000,
]);
$DB->set_field('local_tm_cert_sessions', 'attendancesessid', $wrongAttId, ['id' => (int)$cs301Linked->id]);
$pvConf = preview_engine::build_preview($valP['manifest'], $valP['data'], null, $authskip1163);
assert_true(!$pvConf['can_import'], 'T5 mismatched attendancesessid sets can_import=false');
assert_true($pvConf['summary']['sessions']['conflict'] >= 1, 'T5 mismatched attendancesessid recorded as session conflict');
$blocked = false;
try {
    importer::execute_import($zipPatch, 2, $pvConf['state_fingerprint'], $authskip1163);
} catch (moodle_exception $e) {
    $blocked = ($e->errorcode === 'mig_imp_err_conflicts_blocked');
}
assert_true($blocked, 'T5 backend gate blocks mismatched attendancesessid with mig_imp_err_conflicts_blocked');
$cs301Still = $DB->get_record('local_tm_cert_sessions', ['id' => (int)$cs301Linked->id], '*', MUST_EXIST);
assert_eq($wrongAttId, (int)$cs301Still->attendancesessid, 'T5 existing attendancesessid NOT overwritten when conflicted');

// =========================================================================
// [T6] Newer target session with NULL attendancesessid: backfill ONLY link, preserve newer fields
// =========================================================================
echo "\n[T6] Newer target session with NULL attendancesessid preserves newer target fields\n";
$DB->set_field('local_tm_cert_sessions', 'attendancesessid', null, ['id' => (int)$cs301Linked->id]);
$DB->set_field('local_tm_cert_sessions', 'name', 'Admin Edited Newer Name', ['id' => (int)$cs301Linked->id]);
$DB->set_field('local_tm_cert_sessions', 'timemodified', 1765999999, ['id' => (int)$cs301Linked->id]);
$pvNewer = preview_engine::build_preview($valNS['manifest'], $valP['data'], null, $authskip1163);
assert_eq(1, $pvNewer['summary']['sessions']['update'], 'T6 preview classifies newer session missing link as update (backfill only)');
$zipNewer = build_zip_pkg($tmpRoot . DIRECTORY_SEPARATOR . 'newer.zip', $pkgFiles, ['export_time' => 1765399999]);
$resNewer = importer::execute_import($zipNewer, 2, $pvNewer['state_fingerprint'], $authskip1163);
assert_eq('completed', $resNewer['status'], 'T6 backfill completes cleanly');
$cs301Backfilled = $DB->get_record('local_tm_cert_sessions', ['id' => (int)$cs301Linked->id], '*', MUST_EXIST);
assert_eq($savedAttSessId, (int)$cs301Backfilled->attendancesessid, 'T6 missing attendancesessid backfilled');
assert_eq('Admin Edited Newer Name', (string)$cs301Backfilled->name, 'T6 newer target name preserved (not overwritten by older source)');

// =========================================================================
// [T7] enrols canonical_hash alignment (practicalscore / practicalpass)
// =========================================================================
echo "\n[T7] enrols canonical_hash alignment (Preview == Actual for practicalscore/practicalpass)\n";
$enrol1 = $DB->get_record('local_tm_cert_enrols', ['practicalscore' => 92.5], '*', MUST_EXIST);
$DB->set_field('local_tm_cert_enrols', 'practicalscore', 70.0, ['id' => (int)$enrol1->id]);
$DB->set_field('local_tm_cert_enrols', 'practicalpass', 0, ['id' => (int)$enrol1->id]);
$DB->set_field('local_tm_cert_enrols', 'timemodified', 1765200000, ['id' => (int)$enrol1->id]);
$pvEnr = preview_engine::build_preview($valNS['manifest'], $valP['data'], null, $authskip1163);
assert_eq(1, $pvEnr['summary']['enrols']['update'], 'T7 preview predicts enrols update=1 when practicalscore/practicalpass differs');
assert_eq(1, $pvEnr['summary']['enrols']['skip'], 'T7 preview predicts enrols skip=1 for unchanged enrol');
$resEnr = importer::execute_import($zipNewer, 2, $pvEnr['state_fingerprint'], $authskip1163);
assert_eq(1, $resEnr['summary']['enrols']['updated'], 'T7 actual import executes enrols updated=1 (matches preview!)');
assert_eq(1, $resEnr['summary']['enrols']['skipped'], 'T7 actual import executes enrols skipped=1 (matches preview!)');
$enrol1After = $DB->get_record('local_tm_cert_enrols', ['id' => (int)$enrol1->id], '*', MUST_EXIST);
assert_eq(92.5, (float)$enrol1After->practicalscore, 'T7 practicalscore updated to 92.5');
assert_eq(1, (int)$enrol1After->practicalpass, 'T7 practicalpass updated to 1');

// =========================================================================
// [T8] Attendance + practical component link consistency (no duplicate sessions)
// =========================================================================
echo "\n[T8] Attendance & practical link consistency\n";
$attRow = $DB->get_record('attendance_sessions', ['id' => (int)$cs301Backfilled->attendancesessid], '*', MUST_EXIST);
assert_eq(501, (int)$attRow->attendanceid, 'T8 linked attendance_session belongs to Basic attendance #501');
assert_eq(601, (int)$cs301Backfilled->attendancecmid, 'T8 cert session attendancecmid matches Basic cm #601');
$logStu1 = $DB->get_record('attendance_log', ['sessionid' => (int)$as800row->id], '*', IGNORE_MULTIPLE);
assert_true($logStu1 && (int)$logStu1->statusid === 901, 'T8 existing 〔參〕 attendance_log intact (statusid=901)');

// =========================================================================
// [T9] Group 2b unmapped attendance_sessions blocked by Preview & Safety Gate
// =========================================================================
echo "\n[T9] Unmapped attendance_sessions conflict & Safety Gate protection\n";
init_site_b_db();
$filesBadAtt = make_package_files();
$filesBadAtt['data/grades_attendance_certs.json']['attendance_sessions'][] = [
    'id' => 899, 'attendanceid' => 999, 'groupid' => 0, 'sessdate' => 1798000000, 'duration' => 3600,
    'description' => 'Unmapped Activity', 'descriptionformat' => 1, 'timemodified' => 1765300000,
];
$zipBadAtt = build_zip_pkg($tmpRoot . DIRECTORY_SEPARATOR . 'badatt.zip', $filesBadAtt);
$valBA = package_validator::validate_and_load($zipBadAtt, true);
$pvBA = preview_engine::build_preview($valBA['manifest'], $valBA['data'], null, $authskip1163);
assert_true(!$pvBA['can_import'], 'T9 unmapped attendance_session sets can_import=false');
assert_eq(1, $pvBA['summary']['attendance_sessions']['conflict'], 'T9 unmapped attendance_session counted as conflict=1');
$baBlocked = false;
try {
    importer::execute_import($zipBadAtt, 2, $pvBA['state_fingerprint'], $authskip1163);
} catch (moodle_exception $e) {
    $baBlocked = ($e->errorcode === 'mig_imp_err_conflicts_blocked');
}
assert_true($baBlocked, 'T9 backend blocks unmapped attendance_session before any DB writes');
assert_eq(0, $DB->count_records('attendance_sessions'), 'T9 zero attendance_sessions written when blocked');

echo "\n========================================\n";
echo "TOTAL PASSED: {$passed}, FAILED: {$failed}\n";
echo "========================================\n";
exit($failed > 0 ? 1 : 0);
