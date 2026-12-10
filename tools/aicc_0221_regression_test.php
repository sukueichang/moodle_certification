<?php
/**
 * Standalone Automated Regression Test Suite for 0.22.1-AICC:
 *   §7.1 Migration Importer (Authorized Grade Item Skip, Package Binding,
 *        5-way Candidate ID Conflict Classification, 6-column Totals,
 *        Warnings-only can_import, Freshness for quiz_grades/grade_grades,
 *        Safe Restore after Authorized-Skip Import)
 *   §7.2 Orphan Cleanup Manager (Category A/B/C, Native quiz_delete_attempt &
 *        failure rollback, Site grade history config guard, Missing User guard,
 *        Independent niduniq/pwbackup cleanup with zero PII/hash in audit logs,
 *        Pre-execution re-check)
 *   §7.3 Account Deletion Lifecycle (pre_user_delete + user_deleted clean release
 *        & idempotency, Conservative retention when grades existed before deletion,
 *        Conservative retention on in-progress quiz_attempts, Failed deletion /
 *        missing snapshot guard, remove_from_roster release_niduniq + user_deleted
 *        deduplication)
 *
 * Runs with an in-memory Moodle mock harness (no live Moodle DB or VM required).
 * Usage:
 *   $phpdir = Split-Path (Get-Command php).Source
 *   php -d extension_dir="$phpdir\ext" -d extension=openssl -d extension=zip tools/aicc_0221_regression_test.php
 *
 * @package    local_tm_certification
 */

declare(strict_types=1);

// =========================================================================
// 1. Minimal Moodle Mock Harness (in-memory DB, File API, Lock, core_text,
//    native quiz_delete_attempt mock)
// =========================================================================

define('MOODLE_INTERNAL', true);
define('SQL_PARAMS_NAMED', 1);
define('IGNORE_MISSING', 0);
define('IGNORE_MULTIPLE', 1);
define('MUST_EXIST', 2);

$tmpRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tm_0221_reg_' . bin2hex(random_bytes(6));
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

global $CFG, $DB, $MOCK_CONFIG, $MOCK_FS, $QUIZ_DELETE_CALLS, $QUIZ_DELETE_THROW;

$CFG = (object)[
    'dataroot' => $tmpRoot,
    'mnet_localhost_id' => 1,
    'wwwroot' => 'https://site-b.example.test',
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

$QUIZ_DELETE_CALLS = [];
$QUIZ_DELETE_THROW = null;

function get_config($plugin, $name = null) {
    global $MOCK_CONFIG;
    if ($name === null) {
        return (object)($MOCK_CONFIG[$plugin] ?? []);
    }
    return $MOCK_CONFIG[$plugin][$name] ?? false;
}

function getremoteaddr($default = '0.0.0.0') {
    return '127.0.0.1';
}

function get_coursemodule_from_instance($modulename, $instance, $courseid = 0) {
    global $DB;
    $mods = $DB->get_records('modules', ['name' => $modulename]);
    $mod = reset($mods);
    if (!$mod) {
        return false;
    }
    $cond = ['module' => (int)$mod->id, 'instance' => (int)$instance];
    if ($courseid > 0) {
        $cond['course'] = (int)$courseid;
    }
    return $DB->get_record('course_modules', $cond);
}

/**
 * Mock Moodle 3.10.4 native quiz_delete_attempt($attempt, $quiz).
 * Records invocations, deletes quiz_attempts + Question Engine + files,
 * and supports simulating failures via $QUIZ_DELETE_THROW.
 */
function quiz_delete_attempt($attempt, $quiz): void {
    global $DB, $MOCK_FS, $QUIZ_DELETE_CALLS, $QUIZ_DELETE_THROW;

    $QUIZ_DELETE_CALLS[] = [
        'attempt_id' => (int)$attempt->id,
        'quiz_id' => (int)$quiz->id,
        'uniqueid' => (int)$attempt->uniqueid,
        'userid' => (int)$attempt->userid,
    ];

    if ($QUIZ_DELETE_THROW instanceof \Throwable) {
        $ex = $QUIZ_DELETE_THROW;
        $QUIZ_DELETE_THROW = null;
        throw $ex;
    }

    $uid = (int)$attempt->uniqueid;
    $qas = $DB->get_records('question_attempts', ['questionusageid' => $uid]);
    $stepIds = [];
    foreach ($qas as $qa) {
        $steps = $DB->get_records('question_attempt_steps', ['questionattemptid' => (int)$qa->id]);
        foreach ($steps as $st) {
            $stepIds[] = (int)$st->id;
            $DB->delete_records('question_attempt_step_data', ['attemptstepid' => (int)$st->id]);
        }
        $DB->delete_records('question_attempt_steps', ['questionattemptid' => (int)$qa->id]);
    }
    $DB->delete_records('question_attempts', ['questionusageid' => $uid]);
    $DB->delete_records('question_usages', ['id' => $uid]);
    foreach ($stepIds as $sid) {
        $DB->delete_records('files', ['itemid' => $sid]);
        $MOCK_FS->delete_by_itemid($sid);
    }
    $DB->delete_records('quiz_attempts', ['id' => (int)$attempt->id]);
}

class core_text {
    public static function strtoupper(string $str): string {
        return function_exists('mb_strtoupper') ? mb_strtoupper($str, 'UTF-8') : strtoupper($str);
    }
    public static function strlen(string $str): int {
        return function_exists('mb_strlen') ? mb_strlen($str, 'UTF-8') : strlen($str);
    }
    public static function substr(string $str, int $start, ?int $length = null): string {
        if (function_exists('mb_substr')) {
            return $length === null ? mb_substr($str, $start, null, 'UTF-8') : mb_substr($str, $start, $length, 'UTF-8');
        }
        return $length === null ? substr($str, $start) : substr($str, $start, $length);
    }
}

class moodle_exception extends \Exception {
    public $errorcode;
    public $module;
    public $a;
    public function __construct($errorcode, $module = '', $link = '', $a = null, $debuginfo = null) {
        $this->errorcode = $errorcode;
        $this->module = $module;
        $this->a = $a;
        $msg = (string)$errorcode;
        if ($a !== null && $a !== '') {
            $msg .= ': ' . (is_scalar($a) ? (string)$a : json_encode($a));
        }
        parent::__construct($msg);
    }
}

class context_system {
    public $id = 1;
    public static function instance() {
        return new self();
    }
}

class context_module {
    public $id;
    public function __construct(int $cmid) {
        $this->id = 10000 + $cmid;
    }
    public static function instance($cmid, $strictness = MUST_EXIST) {
        return new self((int)$cmid);
    }
}

class context_course {
    public $id;
    public function __construct(int $courseid) {
        $this->id = 5000 + $courseid;
    }
    public static function instance($courseid, $strictness = MUST_EXIST) {
        return new self((int)$courseid);
    }
}

class stored_file {
    private $id;
    private $record;
    private $content;
    private $storage;

    public function __construct(int $id, array $record, string $content, MockFileStorage $storage) {
        $this->id = $id;
        $this->record = $record;
        $this->content = $content;
        $this->storage = $storage;
    }

    public function get_id(): int {
        return $this->id;
    }

    public function get_contenthash(): string {
        return sha1($this->content);
    }

    public function get_content(): string {
        return $this->content;
    }

    public function get_filename(): string {
        return (string)($this->record['filename'] ?? '');
    }

    public function get_record(): array {
        return $this->record;
    }

    public function delete(): bool {
        return $this->storage->delete_by_id($this->id);
    }
}

class MockFileStorage {
    private $files = [];
    private $nextid = 1;

    public function reset(): void {
        $this->files = [];
        $this->nextid = 1;
    }

    public function file_exists($contextid, $component, $filearea, $itemid, $filepath, $filename): bool {
        foreach ($this->files as $sf) {
            $r = $sf->get_record();
            if ((int)$r['contextid'] === (int)$contextid
                && (string)$r['component'] === (string)$component
                && (string)$r['filearea'] === (string)$filearea
                && (int)$r['itemid'] === (int)$itemid
                && (string)$r['filepath'] === (string)$filepath
                && (string)$r['filename'] === (string)$filename) {
                return true;
            }
        }
        return false;
    }

    public function create_file_from_string($filerecord, $content): stored_file {
        $id = $this->nextid++;
        $sf = new stored_file($id, (array)$filerecord, (string)$content, $this);
        $this->files[$id] = $sf;
        return $sf;
    }

    public function get_file_by_id($id) {
        return $this->files[(int)$id] ?? false;
    }

    public function delete_by_id(int $id): bool {
        if (isset($this->files[$id])) {
            unset($this->files[$id]);
            return true;
        }
        return false;
    }

    public function delete_by_itemid(int $itemid): void {
        foreach ($this->files as $id => $sf) {
            $r = $sf->get_record();
            if (isset($r['itemid']) && (int)$r['itemid'] === $itemid) {
                unset($this->files[$id]);
            }
        }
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

eval('
namespace core\lock;
class mock_lock {
    public function release() { return true; }
}
class mock_factory {
    public function get_lock($resource, $timeout = 0) { return new mock_lock(); }
}
class lock_config {
    public static function get_lock_factory($type) { return new mock_factory(); }
}
');

class MockDbManager {
    private $db;
    public function __construct(MockDB $db) {
        $this->db = $db;
    }
    public function table_exists($table): bool {
        return $this->db->has_table((string)$table);
    }
}

class MockTransaction {
    private $db;
    private $snapshot;
    private $committed = false;

    public function __construct(MockDB $db, array $snapshot) {
        $this->db = $db;
        $this->snapshot = $snapshot;
    }

    public function allow_commit(): void {
        $this->committed = true;
    }

    public function rollback(\Throwable $e): void {
        if (!$this->committed) {
            $this->db->restore_snapshot($this->snapshot);
        }
        throw $e;
    }
}

class MockDB {
    public $tables = [];
    public $nextid = [];
    private $manager;

    public function __construct() {
        $this->manager = new MockDbManager($this);
    }

    public function get_manager(): MockDbManager {
        return $this->manager;
    }

    public function define_table(string $name): void {
        if (!isset($this->tables[$name])) {
            $this->tables[$name] = [];
            $this->nextid[$name] = 1;
        }
    }

    public function has_table(string $name): bool {
        return array_key_exists($name, $this->tables);
    }

    public function seed(string $table, array $row): int {
        $this->define_table($table);
        if (!isset($row['id']) || (int)$row['id'] <= 0) {
            $id = $this->nextid[$table]++;
            $row['id'] = $id;
        } else {
            $id = (int)$row['id'];
            if ($id >= $this->nextid[$table]) {
                $this->nextid[$table] = $id + 1;
            }
        }
        $this->tables[$table][$id] = (object)$row;
        return $id;
    }

    public function start_delegated_transaction(): MockTransaction {
        $snap = [
            'tables' => unserialize(serialize($this->tables)),
            'nextid' => $this->nextid,
        ];
        return new MockTransaction($this, $snap);
    }

    public function restore_snapshot(array $snap): void {
        $this->tables = $snap['tables'];
        $this->nextid = $snap['nextid'];
    }

    public function get_in_or_equal($items, $type = SQL_PARAMS_NAMED, $prefix = 'param'): array {
        $items = array_values((array)$items);
        $params = [];
        $placeholders = [];
        foreach ($items as $idx => $val) {
            $k = $prefix . $idx;
            $placeholders[] = ':' . $k;
            $params[$k] = $val;
        }
        return ['IN (' . implode(',', $placeholders) . ')', $params];
    }

    public function insert_record($table, $dataobject, $returnid = true) {
        $this->define_table($table);
        $obj = clone (object)$dataobject;
        $id = $this->nextid[$table]++;
        $obj->id = $id;
        $this->tables[$table][$id] = $obj;
        return $returnid ? $id : true;
    }

    public function update_record($table, $dataobject): bool {
        $obj = (object)$dataobject;
        $id = (int)$obj->id;
        if (!isset($this->tables[$table][$id])) {
            throw new \RuntimeException("update_record failed: {$table}#{$id} not found");
        }
        $existing = clone $this->tables[$table][$id];
        foreach ((array)$obj as $k => $v) {
            $existing->$k = $v;
        }
        $this->tables[$table][$id] = $existing;
        return true;
    }

    public function set_field($table, $newfield, $newvalue, array $conditions = []): bool {
        foreach ($this->get_records($table, $conditions) as $row) {
            $this->tables[$table][(int)$row->id]->$newfield = $newvalue;
        }
        return true;
    }

    public function delete_records($table, array $conditions = []): bool {
        if (!isset($this->tables[$table])) {
            return true;
        }
        foreach ($this->tables[$table] as $id => $row) {
            if ($this->matches($row, $conditions)) {
                unset($this->tables[$table][$id]);
            }
        }
        return true;
    }

    public function get_record($table, array $conditions, $fields = '*', $strictness = IGNORE_MISSING) {
        $recs = $this->get_records($table, $conditions);
        if (empty($recs)) {
            return false;
        }
        return clone reset($recs);
    }

    public function get_field($table, $return, array $conditions, $strictness = IGNORE_MISSING) {
        $rec = $this->get_record($table, $conditions);
        if (!$rec || !property_exists($rec, $return)) {
            return false;
        }
        return $rec->$return;
    }

    public function record_exists($table, array $conditions): bool {
        return $this->get_record($table, $conditions) !== false;
    }

    public function count_records($table, array $conditions = []): int {
        return count($this->get_records($table, $conditions));
    }

    public function count_records_select($table, $select, ?array $params = null): int {
        if (!isset($this->tables[$table])) {
            return 0;
        }
        $params = $params ?? [];
        $count = 0;

        // grade_grades valued check
        if ($table === 'grade_grades' && stripos($select, 'finalgrade IS NOT NULL') !== false) {
            $uid = (int)$params['uid'];
            foreach ($this->tables[$table] as $row) {
                if ((int)($row->userid ?? 0) === $uid) {
                    $fg = property_exists($row, 'finalgrade') ? $row->finalgrade : null;
                    $rg = property_exists($row, 'rawgrade') ? $row->rawgrade : null;
                    $ov = (int)($row->overridden ?? 0);
                    if ($fg !== null || $rg !== null || $ov > 0) {
                        $count++;
                    }
                }
            }
            return $count;
        }

        // grade_grades_history valued check
        if ($table === 'grade_grades_history' && stripos($select, 'finalgrade IS NOT NULL') !== false) {
            $uid = (int)$params['uid'];
            foreach ($this->tables[$table] as $row) {
                if ((int)($row->userid ?? 0) === $uid) {
                    $fg = property_exists($row, 'finalgrade') ? $row->finalgrade : null;
                    $rg = property_exists($row, 'rawgrade') ? $row->rawgrade : null;
                    $ov = (int)($row->overridden ?? 0);
                    $fb = property_exists($row, 'feedback') ? $row->feedback : null;
                    if ($fg !== null || $rg !== null || $ov > 0 || $fb !== null) {
                        $count++;
                    }
                }
            }
            return $count;
        }

        // assign_submission submitted check
        if ($table === 'assign_submission' && stripos($select, 'status = :st') !== false) {
            $uid = (int)$params['uid'];
            $st = (string)$params['st'];
            foreach ($this->tables[$table] as $row) {
                if ((int)($row->userid ?? 0) === $uid && (string)($row->status ?? '') === $st) {
                    $count++;
                }
            }
            return $count;
        }

        // assign_grades grade >= 0 check
        if ($table === 'assign_grades' && stripos($select, 'grade >= 0') !== false) {
            $uid = (int)$params['uid'];
            foreach ($this->tables[$table] as $row) {
                if ((int)($row->userid ?? 0) === $uid && isset($row->grade) && (float)$row->grade >= 0) {
                    $count++;
                }
            }
            return $count;
        }

        // local_tm_cert_enrols practical check
        if ($table === 'local_tm_cert_enrols' && stripos($select, 'practicalpass') !== false) {
            $uid = (int)$params['uid'];
            foreach ($this->tables[$table] as $row) {
                if ((int)($row->userid ?? 0) === $uid) {
                    $pp = (int)($row->practicalpass ?? 0);
                    $ps = property_exists($row, 'practicalscore') ? $row->practicalscore : null;
                    if ($pp === 1 || $ps !== null) {
                        $count++;
                    }
                }
            }
            return $count;
        }

        // local_tm_cert_apps applicantid/instructorid check
        if ($table === 'local_tm_cert_apps' && stripos($select, 'applicantid') !== false) {
            $u1 = (int)$params['uid1'];
            $u2 = (int)$params['uid2'];
            foreach ($this->tables[$table] as $row) {
                if ((int)($row->applicantid ?? 0) === $u1 || (int)($row->instructorid ?? 0) === $u2) {
                    $count++;
                }
            }
            return $count;
        }

        return count($this->get_records_select($table, $select, $params));
    }

    public function count_records_sql($sql, ?array $params = null): int {
        $params = $params ?? [];
        // local_tm_cert_assess_res JOIN local_tm_cert_enrols
        if (stripos($sql, 'FROM {local_tm_cert_assess_res}') !== false) {
            $uid = (int)$params['uid'];
            $enrolIds = [];
            foreach ($this->tables['local_tm_cert_enrols'] ?? [] as $e) {
                if ((int)($e->userid ?? 0) === $uid) {
                    $enrolIds[(int)$e->id] = true;
                }
            }
            $count = 0;
            foreach ($this->tables['local_tm_cert_assess_res'] ?? [] as $r) {
                if (isset($enrolIds[(int)($r->enrolid ?? 0)]) && property_exists($r, 'score') && $r->score !== null) {
                    $count++;
                }
            }
            return $count;
        }
        return 0;
    }

    public function get_records($table, ?array $conditions = null, $sort = '', $fields = '*', $limitfrom = 0, $limitnum = 0): array {
        if (!isset($this->tables[$table])) {
            return [];
        }
        $out = [];
        foreach ($this->tables[$table] as $id => $row) {
            if ($conditions === null || $this->matches($row, $conditions)) {
                $out[$id] = clone $row;
            }
        }
        if (stripos((string)$sort, 'id DESC') !== false) {
            krsort($out);
        } else {
            ksort($out);
        }
        if ($limitnum > 0) {
            $out = array_slice($out, (int)$limitfrom, (int)$limitnum, true);
        }
        return $out;
    }

    public function get_records_select($table, $select, ?array $params = null, $sort = '', $fields = '*'): array {
        if (!isset($this->tables[$table])) {
            return [];
        }
        $params = $params ?? [];
        $out = [];
        if (preg_match('/^\s*([a-z0-9_]+)\s+IN\s*\(([^)]+)\)\s*$/i', $select, $m)) {
            $col = $m[1];
            $vals = array_values($params);
            foreach ($this->tables[$table] as $id => $row) {
                if (isset($row->$col) && in_array($row->$col, $vals, false)) {
                    $out[$id] = clone $row;
                }
            }
            ksort($out);
            return $out;
        }
        if (preg_match('/applicantid\s*=\s*:uid1\s+OR\s+instructorid\s*=\s*:uid2/i', $select)) {
            $u1 = (int)$params['uid1'];
            $u2 = (int)$params['uid2'];
            foreach ($this->tables[$table] as $id => $row) {
                if ((isset($row->applicantid) && (int)$row->applicantid === $u1)
                    || (isset($row->instructorid) && (int)$row->instructorid === $u2)) {
                    $out[$id] = clone $row;
                }
            }
            return $out;
        }
        return $this->get_records($table, null, $sort, $fields);
    }

    public function get_columns($table): array {
        return [
            'id' => (object)['name' => 'id'],
            'certlevel' => (object)['name' => 'certlevel'],
            'venuecode' => (object)['name' => 'venuecode'],
            'name' => (object)['name' => 'name'],
            'address' => (object)['name' => 'address'],
            'capacity' => (object)['name' => 'capacity'],
            'active' => (object)['name' => 'active'],
            'timemodified' => (object)['name' => 'timemodified'],
            'timecreated' => (object)['name' => 'timecreated'],
            'sessionid' => (object)['name' => 'sessionid'],
            'userid' => (object)['name' => 'userid'],
            'status' => (object)['name' => 'status'],
        ];
    }

    public function get_record_sql($sql, ?array $params = null) {
        $params = $params ?? [];
        if (preg_match('/COALESCE\(MAX\(([a-z0-9_]+)\),\s*0\)\s+AS\s+maxts\s+FROM\s+\{([a-z0-9_]+)\}/i', $sql, $m)) {
            $tcol = $m[1];
            $tbl = $m[2];
            $rows = $this->tables[$tbl] ?? [];
            $cnt = count($rows);
            $maxid = 0;
            $maxts = 0;
            foreach ($rows as $id => $r) {
                if ((int)$id > $maxid) {
                    $maxid = (int)$id;
                }
                if (isset($r->$tcol) && (int)$r->$tcol > $maxts) {
                    $maxts = (int)$r->$tcol;
                }
            }
            return (object)['cnt' => $cnt, 'maxid' => $maxid, 'maxts' => $maxts];
        }
        $rows = $this->get_records_sql($sql, $params);
        return empty($rows) ? false : reset($rows);
    }

    public function record_exists_sql($sql, ?array $params = null): bool {
        return !empty($this->get_records_sql($sql, $params));
    }

    public function get_records_sql($sql, ?array $params = null, $limitfrom = 0, $limitnum = 0): array {
        $params = $params ?? [];

        // 1. orphan_cleanup_manager: inprogress quiz_attempts
        if (stripos($sql, 'FROM {quiz_attempts} qa') !== false && stripos($sql, 'qa.sumgrades IS NULL') !== false) {
            $uid = (int)$params['uid'];
            $st = (string)$params['st'];
            $out = [];
            foreach ($this->tables['quiz_attempts'] ?? [] as $qa) {
                if ((int)($qa->userid ?? 0) === $uid
                    && (string)($qa->state ?? '') === $st
                    && (int)($qa->timefinish ?? 0) === 0
                    && (!property_exists($qa, 'sumgrades') || $qa->sumgrades === null)) {
                    $q = $this->tables['quiz'][(int)$qa->quiz] ?? null;
                    $out[(int)$qa->id] = (object)[
                        'id' => (int)$qa->id,
                        'quiz' => (int)$qa->quiz,
                        'attempt' => (int)($qa->attempt ?? 1),
                        'uniqueid' => (int)($qa->uniqueid ?? 0),
                        'preview' => (int)($qa->preview ?? 0),
                        'state' => (string)$qa->state,
                        'timestart' => (int)($qa->timestart ?? 0),
                        'timefinish' => (int)($qa->timefinish ?? 0),
                        'sumgrades' => null,
                        'quizname' => $q ? (string)$q->name : '',
                        'courseid' => $q ? (int)$q->course : 0,
                    ];
                }
            }
            ksort($out);
            return $out;
        }

        // 2. orphan_cleanup_manager::scan_all_orphans: SELECT DISTINCT t.userid FROM {tbl} t LEFT JOIN {user} u ...
        if (preg_match('/SELECT\s+DISTINCT\s+t\.userid\s+FROM\s+\{([a-z0-9_]+)\}\s+t/i', $sql, $m)) {
            $tbl = $m[1];
            $out = [];
            foreach ($this->tables[$tbl] ?? [] as $row) {
                $uid = (int)($row->userid ?? 0);
                if ($uid <= 0) {
                    continue;
                }
                $u = $this->tables['user'][$uid] ?? null;
                if (!$u || (int)($u->deleted ?? 0) === 1) {
                    $out[$uid] = (object)['userid' => $uid];
                }
            }
            ksort($out);
            return $out;
        }

        // 3. LOWER(email) lookup on {user}
        if (stripos($sql, 'FROM {user}') !== false && stripos($sql, 'LOWER(email)') !== false) {
            $em = strtolower((string)($params['em'] ?? ''));
            $out = [];
            foreach ($this->tables['user'] ?? [] as $id => $u) {
                if ((int)($u->deleted ?? 0) === 0 && strtolower((string)($u->email ?? '')) === $em) {
                    $out[$id] = clone $u;
                }
            }
            ksort($out);
            return $out;
        }

        // 4. user_enrolments JOIN enrol
        if (stripos($sql, 'FROM {user_enrolments} ue') !== false) {
            $cid = (int)($params['cid'] ?? 0);
            $uid = (int)($params['uid'] ?? 0);
            $enrolIds = [];
            foreach ($this->tables['enrol'] ?? [] as $e) {
                if ((int)$e->courseid === $cid) {
                    $enrolIds[(int)$e->id] = true;
                }
            }
            $out = [];
            foreach ($this->tables['user_enrolments'] ?? [] as $id => $ue) {
                if ((int)$ue->userid === $uid && isset($enrolIds[(int)$ue->enrolid])) {
                    $out[$id] = clone $ue;
                }
            }
            return $out;
        }

        // 5. course_modules JOIN modules
        if (stripos($sql, 'FROM {course_modules}') !== false && stripos($sql, 'JOIN {modules}') !== false) {
            $cids = array_map('intval', array_values($params));
            $mods = $this->tables['modules'] ?? [];
            $out = [];
            foreach ($this->tables['course_modules'] ?? [] as $cm) {
                if (in_array((int)$cm->course, $cids, true) && (int)($cm->deletioninprogress ?? 0) === 0) {
                    $mname = isset($mods[(int)$cm->module]) ? (string)$mods[(int)$cm->module]->name : '';
                    $out[(int)$cm->id] = (object)[
                        'cmid' => (int)$cm->id,
                        'course' => (int)$cm->course,
                        'modname' => $mname,
                        'instance' => (int)$cm->instance,
                        'idnumber' => (string)($cm->idnumber ?? ''),
                    ];
                }
            }
            ksort($out);
            return $out;
        }

        // 6. quiz_slots JOIN question
        if (stripos($sql, 'FROM {quiz_slots}') !== false && stripos($sql, 'JOIN {question}') !== false) {
            $qids = array_map('intval', array_values($params));
            $qs = $this->tables['question'] ?? [];
            $out = [];
            foreach ($this->tables['quiz_slots'] ?? [] as $sl) {
                if (in_array((int)$sl->quizid, $qids, true)) {
                    $q = $qs[(int)$sl->questionid] ?? null;
                    $out[(int)$sl->id] = (object)[
                        'id' => (int)$sl->id,
                        'quizid' => (int)$sl->quizid,
                        'slot' => (int)$sl->slot,
                        'questionid' => (int)$sl->questionid,
                        'maxmark' => (float)($sl->maxmark ?? 1.0),
                        'stamp' => $q ? (string)$q->stamp : '',
                        'version' => $q ? (string)($q->version ?? '') : '',
                        'qtype' => $q ? (string)$q->qtype : '',
                        'questionname' => $q ? (string)$q->name : '',
                    ];
                }
            }
            ksort($out);
            return $out;
        }

        // 7. Fingerprint query: SELECT COUNT(1) AS cnt, COALESCE(MAX(id), 0) AS maxid, COALESCE(MAX(col), 0) AS maxtm FROM {tbl}
        if (preg_match('/FROM\s+\{([a-z0-9_]+)\}/i', $sql, $m) && stripos($sql, 'AS cnt') !== false) {
            $tbl = $m[1];
            $rows = $this->tables[$tbl] ?? [];
            $maxid = 0;
            $maxtm = 0;
            $tmcol = null;
            if (preg_match('/MAX\(([a-z0-9_]+)\)\s*,\s*0\)\s+AS\s+maxtm/i', $sql, $tm)) {
                $tmcol = $tm[1];
            }
            foreach ($rows as $r) {
                if ((int)$r->id > $maxid) {
                    $maxid = (int)$r->id;
                }
                if ($tmcol !== null && isset($r->$tmcol) && (int)$r->$tmcol > $maxtm) {
                    $maxtm = (int)$r->$tmcol;
                }
            }
            return [1 => (object)['cnt' => count($rows), 'maxid' => $maxid, 'maxtm' => $maxtm]];
        }

        // 8. Later-batch overlap in restorer
        if (stripos($sql, 'FROM {local_tm_cert_mig_trk} t') !== false && stripos($sql, 'JOIN {local_tm_cert_mig_imp} i') !== false) {
            $impid = (int)($params['impid'] ?? 0);
            $out = [];
            foreach ($this->tables['local_tm_cert_mig_trk'] ?? [] as $t) {
                if ((int)$t->importid <= $impid) {
                    continue;
                }
                $imp = $this->tables['local_tm_cert_mig_imp'][(int)$t->importid] ?? null;
                if (!$imp || ($imp->restorestatus ?? 'none') === 'restored') {
                    continue;
                }
                $out[] = (object)[
                    'importid' => (int)$t->importid,
                    'tablename' => $t->tablename,
                    'recordid' => (int)$t->recordid,
                    'action' => $t->action,
                ];
            }
            return $out;
        }

        return [];
    }

    private function matches(object $row, array $conditions): bool {
        foreach ($conditions as $k => $v) {
            if (!property_exists($row, $k)) {
                return false;
            }
            if ((string)$row->$k !== (string)$v) {
                return false;
            }
        }
        return true;
    }
}

// =========================================================================
// 2. Load 0.22.1 Plugin Classes & lib.php
// =========================================================================

$pluginRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'local_tm_certification';
require_once($pluginRoot . '/classes/national_id_helper.php');
require_once($pluginRoot . '/classes/orphan_cleanup_manager.php');
require_once($pluginRoot . '/classes/user_delete_lifecycle.php');
require_once($pluginRoot . '/classes/migration/archive_store.php');
require_once($pluginRoot . '/classes/migration/package_validator.php');
require_once($pluginRoot . '/classes/migration/context_matcher.php');
require_once($pluginRoot . '/classes/migration/preview_engine.php');
require_once($pluginRoot . '/classes/migration/importer_quiz_gac.php');
require_once($pluginRoot . '/classes/migration/importer.php');
require_once($pluginRoot . '/classes/migration/restorer.php');
require_once($pluginRoot . '/lib.php');

use local_tm_certification\orphan_cleanup_manager;
use local_tm_certification\user_delete_lifecycle;
use local_tm_certification\migration\preview_engine;
use local_tm_certification\migration\importer;
use local_tm_certification\migration\restorer;

// =========================================================================
// 3. Test Helpers & Site B Fixture Builder
// =========================================================================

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

function init_site_b_db(): MockDB {
    global $MOCK_FS, $CFG, $QUIZ_DELETE_CALLS, $QUIZ_DELETE_THROW;
    $MOCK_FS->reset();
    $CFG->disablegradehistory = 0;
    $CFG->gradehistorylifetime = 0;
    $QUIZ_DELETE_CALLS = [];
    $QUIZ_DELETE_THROW = null;
    user_delete_lifecycle::reset_runtime_state();

    $db = new MockDB();
    foreach ([
        'user', 'role', 'role_assignments', 'enrol', 'user_enrolments',
        'course', 'modules', 'course_modules', 'quiz', 'quiz_slots', 'question',
        'question_answers', 'question_usages', 'quiz_attempts', 'question_attempts',
        'question_attempt_steps', 'question_attempt_step_data', 'quiz_grades',
        'grade_items', 'grade_grades', 'grade_grades_history',
        'assign_submission', 'assign_grades', 'files',
        'user_info_field', 'user_info_data',
        'attendance', 'attendance_statuses', 'attendance_sessions', 'attendance_log',
        'customcert', 'customcert_issues',
        'local_tm_cert_candidates', 'local_tm_cert_pwbackup',
        'local_tm_cert_venues', 'local_tm_cert_instlvl', 'local_tm_cert_instrcert',
        'local_tm_cert_assess_comp', 'local_tm_cert_apps', 'local_tm_cert_app_learners',
        'local_tm_cert_sessions', 'local_tm_cert_enrols', 'local_tm_cert_rollcall',
        'local_tm_cert_assess_res',
        'local_tm_cert_mig_imp', 'local_tm_cert_mig_trk', 'local_tm_cert_mig_map',
        'local_tm_cert_niduniq', 'local_tm_cert_nidaudit', 'local_tm_cert_acctqlog',
        'local_tm_cert_orphan_log',
    ] as $tbl) {
        $db->define_table($tbl);
    }

    // Core admin user
    $db->seed('user', [
        'id' => 2, 'auth' => 'manual', 'confirmed' => 1, 'deleted' => 0, 'suspended' => 0,
        'mnethostid' => 1, 'username' => 'admin', 'password' => '$2y$10$adminhash',
        'firstname' => 'Admin', 'lastname' => 'User', 'email' => 'admin@site-b.test',
        'institution' => '', 'department' => '', 'phone1' => '', 'phone2' => '',
        'timecreated' => 1700000000, 'timemodified' => 1700000000,
    ]);

    // Profile field for national ID
    $db->seed('user_info_field', ['id' => 10, 'shortname' => 'tmnationalid', 'name' => 'National ID']);

    // Roles
    $db->seed('role', ['id' => 5, 'shortname' => 'student', 'name' => 'Student']);
    $db->seed('role', ['id' => 3, 'shortname' => 'editingteacher', 'name' => 'Teacher']);

    // Certification course on Site B (mapped id 101)
    $db->seed('course', ['id' => 101, 'shortname' => 'CERT_BASIC', 'idnumber' => 'CB1', 'fullname' => 'Basic Certification']);
    $db->seed('enrol', ['id' => 10, 'enrol' => 'manual', 'courseid' => 101, 'status' => 0]);

    // Modules
    $db->seed('modules', ['id' => 1, 'name' => 'quiz']);
    $db->seed('modules', ['id' => 2, 'name' => 'attendance']);
    $db->seed('modules', ['id' => 3, 'name' => 'customcert']);

    // Quiz on Site B
    $db->seed('quiz', ['id' => 301, 'course' => 101, 'name' => 'Basic Written Exam', 'grade' => 100.0, 'sumgrades' => 100.0]);
    $db->seed('course_modules', ['id' => 201, 'course' => 101, 'module' => 1, 'instance' => 301, 'idnumber' => 'Q_BASIC_1', 'deletioninprogress' => 0]);
    $db->seed('question', ['id' => 701, 'qtype' => 'multichoice', 'name' => 'Q1', 'stamp' => 'sitea+2026+q1stamp', 'version' => 'v1']);
    $db->seed('quiz_slots', ['id' => 1, 'quizid' => 301, 'slot' => 1, 'questionid' => 701, 'maxmark' => 100.0]);
    $db->seed('question_answers', ['id' => 801, 'question' => 701, 'answer' => 'Option A', 'fraction' => '1.0']);
    $db->seed('question_answers', ['id' => 802, 'question' => 701, 'answer' => 'Option B', 'fraction' => '0.0']);

    // Attendance on Site B
    $db->seed('attendance', ['id' => 401, 'course' => 101, 'name' => 'Basic Attendance']);
    $db->seed('course_modules', ['id' => 202, 'course' => 101, 'module' => 2, 'instance' => 401, 'idnumber' => 'ATT_BASIC_1', 'deletioninprogress' => 0]);
    $db->seed('attendance_statuses', ['id' => 901, 'attendanceid' => 401, 'acronym' => 'P', 'description' => 'Present', 'deleted' => 0, 'visible' => 1]);

    // Customcert on Site B
    $db->seed('customcert', ['id' => 501, 'course' => 101, 'name' => 'Basic Certificate']);
    $db->seed('course_modules', ['id' => 203, 'course' => 101, 'module' => 3, 'instance' => 501, 'idnumber' => 'CC_BASIC_1', 'deletioninprogress' => 0]);

    // Grade item on Site B (mapped source #101 -> target #1001; source #1163 & #1164 intentionally ABSENT on Site B!)
    $db->seed('grade_items', [
        'id' => 1001, 'courseid' => 101, 'itemtype' => 'mod', 'itemmodule' => 'quiz',
        'iteminstance' => 301, 'itemname' => 'Basic Written Exam', 'idnumber' => '', 'itemnumber' => 0,
    ]);

    return $db;
}

/**
 * Build a valid v1.0.0 migration package ZIP with 4 learners and customizable overrides.
 */
function build_package_zip(string $zipPath, array $overrides = []): string {
    $packageId = $overrides['package_id'] ?? 'pkg-0221-test-001';
    $sourceWwwroot = $overrides['source_wwwroot'] ?? 'https://site-a.example.test';
    $exportTime = $overrides['export_time'] ?? 1765100000;

    $learners = $overrides['learners'] ?? [
        ['id' => 11, 'username' => 'learner1', 'email' => 'l1@site-a.test', 'cand' => '115401', 'cert' => 'CERT-L1'],
        ['id' => 12, 'username' => 'learner2', 'email' => 'l2@site-a.test', 'cand' => '115402', 'cert' => 'CERT-L2'],
        ['id' => 13, 'username' => 'learner3', 'email' => 'l3@site-a.test', 'cand' => '115403', 'cert' => 'CERT-L3'],
        ['id' => 14, 'username' => 'learner4', 'email' => 'l4@site-a.test', 'cand' => '115404', 'cert' => 'CERT-L4'],
    ];

    $usersArr = [];
    $rasArr = [];
    $uesArr = [];
    $candsArr = [];
    $qUsages = [];
    $qAttempts = [];
    $qAtts = [];
    $qSteps = [];
    $qStepData = [];
    $qGrades = [];
    $gGrades = [];
    $ccIssues = [];

    $includeUnmapped1163 = $overrides['include_unmapped_1163'] ?? false;
    $includeUnmapped1164 = $overrides['include_unmapped_1164'] ?? false;

    foreach ($learners as $idx => $l) {
        $suid = (int)$l['id'];
        $usersArr[] = [
            'id' => $suid,
            'username' => $l['username'],
            'password' => '$2y$10$hash' . $suid . '00000000000000000000000000000000000000000000',
            'auth' => 'manual',
            'firstname' => 'First' . $suid,
            'lastname' => 'Last' . $suid,
            'email' => $l['email'],
            'institution' => 'TM',
            'department' => 'Cert',
            'phone1' => '',
            'phone2' => '',
            'confirmed' => 1,
            'suspended' => 0,
            'timecreated' => 1765000000,
            'timemodified' => $overrides['user_timemodified'] ?? 1765050000,
        ];
        $rasArr[] = ['userid' => $suid, 'role_shortname' => 'student', 'timemodified' => 1765050000];
        $uesArr[] = ['userid' => $suid, 'courseid' => 11, 'status' => 0, 'timestart' => 0, 'timeend' => 0, 'timecreated' => 1765000000, 'timemodified' => 1765050000];
        if (!empty($l['cand'])) {
            $candsArr[] = ['userid' => $suid, 'candidateid' => $l['cand'], 'timecreated' => 1765000000];
        }

        $usageId = 900 + $idx;
        $qaId = 800 + $idx;
        $qattId = 700 + $idx;
        $stepId = 600 + $idx;

        $qUsages[] = ['id' => $usageId, 'cmid' => 21, 'component' => 'mod_quiz', 'preferredbehaviour' => 'deferredfeedback'];
        $qAttempts[] = [
            'id' => $qaId, 'quiz' => 31, 'userid' => $suid, 'attempt' => 1, 'uniqueid' => $usageId,
            'layout' => '1,0', 'currentpage' => 0, 'preview' => 0, 'state' => 'finished',
            'timestart' => 1765001000, 'timefinish' => 1765002000, 'timemodified' => 1765002000,
            'timemodifiedoffline' => 0, 'timecheckstate' => null, 'sumgrades' => '100.00000',
        ];
        $qAtts[] = [
            'id' => $qattId, 'questionusageid' => $usageId, 'slot' => 1, 'behaviour' => 'deferredfeedback',
            'questionid' => 71, 'variant' => 1, 'maxmark' => '100.0000000', 'minfraction' => '0.0000000',
            'maxfraction' => '1.0000000', 'flagged' => 0, 'questionsummary' => 'Q1',
            'rightanswer' => 'Option A', 'responsesummary' => 'Option A', 'timemodified' => 1765002000,
        ];
        $qSteps[] = [
            'id' => $stepId, 'questionattemptid' => $qattId, 'sequencenumber' => 0, 'state' => 'todo',
            'fraction' => null, 'timecreated' => 1765001000, 'userid' => $suid,
        ];
        $qStepData[] = ['id' => 500 + $idx, 'attemptstepid' => $stepId, 'name' => '_order', 'value' => '81,82'];

        $qGrades[] = [
            'id' => 400 + $idx, 'quiz' => 31, 'userid' => $suid,
            'grade' => $overrides['quiz_grade_val'] ?? '100.00000',
            'timemodified' => $overrides['quiz_grade_tm'] ?? 1765002000,
        ];

        // Mapped grade_item #101 -> target #1001
        $gGrades[] = [
            'id' => 300 + $idx, 'itemid' => 101, 'userid' => $suid,
            'rawgrade' => $overrides['grade_raw'] ?? '100.00000',
            'rawgrademax' => '100.00000', 'rawgrademin' => '0.00000',
            'finalgrade' => $overrides['grade_final'] ?? '100.00000',
            'overridden' => 0,
            'timemodified' => $overrides['grade_tm'] ?? 1765002000,
        ];

        // Unmapped grade_item #1163 (legacy manual/assign item)
        if ($includeUnmapped1163) {
            $gGrades[] = [
                'id' => 1300 + $idx, 'itemid' => 1163, 'userid' => $suid,
                'rawgrade' => '85.00000', 'rawgrademax' => '100.00000', 'rawgrademin' => '0.00000',
                'finalgrade' => '85.00000', 'overridden' => 0, 'timemodified' => 1765002000,
            ];
        }
        // Unmapped grade_item #1164 (unauthorized unmapped item)
        if ($includeUnmapped1164) {
            $gGrades[] = [
                'id' => 1400 + $idx, 'itemid' => 1164, 'userid' => $suid,
                'rawgrade' => '90.00000', 'rawgrademax' => '100.00000', 'rawgrademin' => '0.00000',
                'finalgrade' => '90.00000', 'overridden' => 0, 'timemodified' => 1765002000,
            ];
        }

        $ccIssues[] = [
            'id' => 200 + $idx, 'customcertid' => 51, 'userid' => $suid,
            'code' => $l['cert'], 'emailed' => 0, 'timecreated' => 1765003000,
        ];
    }

    $gradeItems = [
        ['id' => 101, 'courseid' => 11, 'itemtype' => 'mod', 'itemmodule' => 'quiz', 'iteminstance' => 31, 'itemname' => 'Basic Written Exam', 'idnumber' => '', 'itemnumber' => 0],
    ];
    if ($includeUnmapped1163) {
        $gradeItems[] = ['id' => 1163, 'courseid' => 11, 'course_shortname' => 'CERT_BASIC', 'itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => 999, 'itemname' => 'Legacy Practical Assign 1163', 'idnumber' => '', 'itemnumber' => 0];
    }
    if ($includeUnmapped1164) {
        $gradeItems[] = ['id' => 1164, 'courseid' => 11, 'course_shortname' => 'CERT_BASIC', 'itemtype' => 'manual', 'itemmodule' => '', 'iteminstance' => 0, 'itemname' => 'Unauthorized Manual Item 1164', 'idnumber' => '', 'itemnumber' => 0];
    }

    $siteContext = [
        'courses' => [
            ['id' => 11, 'shortname' => 'CERT_BASIC', 'levels' => ['basic'], 'fullname' => 'Basic Certification'],
        ],
        'roles' => [
            ['id' => 5, 'shortname' => 'student'],
        ],
        'course_modules' => [
            ['cmid' => 21, 'courseid' => 11, 'module' => 'quiz', 'instance' => 31, 'idnumber' => 'Q_BASIC_1', 'name' => 'Basic Written Exam'],
            ['cmid' => 22, 'courseid' => 11, 'module' => 'attendance', 'instance' => 41, 'idnumber' => 'ATT_BASIC_1', 'name' => 'Basic Attendance'],
            ['cmid' => 23, 'courseid' => 11, 'module' => 'customcert', 'instance' => 51, 'idnumber' => 'CC_BASIC_1', 'name' => 'Basic Certificate'],
        ],
        'quizzes' => [
            [
                'id' => 31, 'courseid' => 11, 'cmid' => 21, 'cm_idnumber' => 'Q_BASIC_1', 'name' => 'Basic Written Exam',
                'grade' => 100.0, 'sumgrades' => 100.0,
                'slots' => [
                    [
                        'slot' => 1, 'questionid' => 71, 'qtype' => 'multichoice', 'qname' => 'Q1',
                        'stamp' => 'sitea+2026+q1stamp', 'version' => 'v1', 'maxmark' => 100.0,
                        'answers' => [
                            ['id' => 81, 'fraction' => '1.0', 'answer_sha256' => hash('sha256', 'Option A')],
                            ['id' => 82, 'fraction' => '0.0', 'answer_sha256' => hash('sha256', 'Option B')],
                        ],
                    ],
                ],
            ],
        ],
        'attendance' => [
            [
                'id' => 41, 'courseid' => 11, 'cmid' => 22, 'cm_idnumber' => 'ATT_BASIC_1', 'name' => 'Basic Attendance',
                'statuses' => [['id' => 91, 'acronym' => 'P', 'description' => 'Present']],
            ],
        ],
        'customcert' => [
            ['id' => 51, 'courseid' => 11, 'cmid' => 23, 'cm_idnumber' => 'CC_BASIC_1', 'name' => 'Basic Certificate'],
        ],
        'grade_items' => $gradeItems,
    ];

    if (!empty($overrides['extra_warning_grade_item'])) {
        // Unmapped grade_item in site_context with NO grade_grades rows produces a warning only (0 conflicts).
        $siteContext['grade_items'][] = [
            'id' => 1199, 'courseid' => 11, 'course_shortname' => 'CERT_BASIC',
            'itemtype' => 'manual', 'itemmodule' => '', 'iteminstance' => 0,
            'itemname' => 'Unused Legacy Item 1199', 'idnumber' => '', 'itemnumber' => 0,
        ];
    }

    $dataFiles = [
        'data/site_context.json' => $siteContext,
        'data/users.json' => [
            'users' => $usersArr,
            'role_assignments' => $rasArr,
            'user_enrolments' => $uesArr,
            'candidates' => $candsArr,
            'pwbackup' => [],
        ],
        'data/cert_catalog.json' => ['venues' => [], 'instlvl' => [], 'instrcert' => [], 'assess_comp' => [], 'apps' => [], 'app_learners' => []],
        'data/cert_sessions.json' => ['sessions' => [], 'enrols' => [], 'rollcall' => [], 'assess_res' => []],
        'data/quiz_attempts.json' => [
            'question_usages' => $qUsages,
            'quiz_attempts' => $qAttempts,
            'question_attempts' => $qAtts,
            'question_attempt_steps' => $qSteps,
            'question_attempt_step_data' => $qStepData,
            'quiz_grades' => $qGrades,
        ],
        'data/grades_attendance_certs.json' => [
            'grade_grades' => $gGrades,
            'attendance_sessions' => [],
            'attendance_log' => [],
            'customcert_issues' => $ccIssues,
        ],
        'data/attachments_index.json' => ['attachments' => []],
    ];

    $checksums = [];
    $jsonBlobs = [];
    foreach ($dataFiles as $rel => $arr) {
        $bytes = json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $jsonBlobs[$rel] = $bytes;
        $checksums[$rel] = hash('sha256', $bytes);
    }
    ksort($checksums);
    $checksumsJson = json_encode($checksums, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $manifest = [
        'schema' => 'tm_cert_migration',
        'format_version' => '1.0.0',
        'package_id' => $packageId,
        'export_time' => $exportTime,
        'date_from' => '2026-01-01',
        'date_to' => '2026-12-31',
        'ts_from' => 1767225600,
        'ts_to' => 1798761599,
        'payload_sha256' => hash('sha256', $checksumsJson),
        'source_site' => [
            'wwwroot' => $sourceWwwroot,
            'moodle_release' => '3.10.4',
            'plugin_version' => '0.22.1',
        ],
    ];

    if (file_exists($zipPath)) {
        @unlink($zipPath);
    }
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new \RuntimeException('Failed to create test ZIP: ' . $zipPath);
    }
    $zip->addFromString('checksums.json', $checksumsJson);
    $zip->addFromString('manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    foreach ($jsonBlobs as $rel => $bytes) {
        $zip->addFromString($rel, $bytes);
    }
    $zip->close();
    return $zipPath;
}

// =========================================================================
// 4. §7.1 Migration Tests
// =========================================================================

echo "=== 0.22.1-AICC Comprehensive Regression Test Suite ===\n\n";
echo "[§7.1] Migration Importer (Authorized Skip, 5-Way Candidate Conflict, Totals, Freshness, Restore)\n";

// 7.1.1 Grade Item #1163 authorized skip (4 affected learners) + other records import cleanly
$DB = init_site_b_db();
$zip1163 = build_package_zip($tmpRoot . '/pkg_1163.zip', [
    'package_id' => 'pkg-1163-auth',
    'source_wwwroot' => 'https://site-a.example.test',
    'include_unmapped_1163' => true,
]);

// Without authorization -> blocked in preview & backend
$val1163 = \local_tm_certification\migration\package_validator::validate_and_load($zip1163, false);
$prevBlocked = preview_engine::build_preview($val1163['manifest'], $val1163['data']);
assert_eq(false, $prevBlocked['can_import'], '7.1.1a unmapped #1163 without authorization has can_import=false');
assert_eq(4, (int)$prevBlocked['totals']['conflict'], '7.1.1a unmapped #1163 reports 4 conflicts for 4 learners');
$errNoAuth = '';
try {
    importer::execute_import($zip1163, 2);
} catch (\moodle_exception $e) {
    $errNoAuth = (string)$e->errorcode;
}
assert_eq('mig_imp_err_conflicts_blocked', $errNoAuth, '7.1.1a backend blocks unmapped #1163 without authorization');

// With valid package-bound authorization -> can_import=true & executes cleanly
$authCfg = [
    'package_id' => 'pkg-1163-auth',
    'source_wwwroot' => 'https://site-a.example.test',
    'grade_item_ids' => [1163],
    'reason' => 'Owner authorized skip of legacy item #1163',
];
$prevAuth = preview_engine::build_preview($val1163['manifest'], $val1163['data'], null, $authCfg);
assert_eq(true, $prevAuth['can_import'], '7.1.1b authorized #1163 preview has can_import=true');
assert_eq(0, (int)$prevAuth['totals']['conflict'], '7.1.1b authorized #1163 has 0 conflicts');
assert_eq(4, (int)$prevAuth['totals']['authorized_skip'], '7.1.1b 6-column totals authorized_skip=4');
assert_eq(4, (int)$prevAuth['summary']['grade_grades']['authorized_skip'], '7.1.1b grade_grades authorized_skip=4');
assert_eq(4, (int)$prevAuth['summary']['grade_grades']['add'], '7.1.1b mapped grade_item #101 still classified as add=4');

// Verify 6-column totals consistency (sum of entity columns == totals)
$sixCols = ['add', 'update', 'skip', 'stale_skip', 'authorized_skip', 'conflict'];
$recomputed = array_fill_keys($sixCols, 0);
foreach ($prevAuth['summary'] as $entCounts) {
    foreach ($sixCols as $col) {
        $recomputed[$col] += (int)$entCounts[$col];
    }
}
assert_eq($recomputed, $prevAuth['totals'], '7.1.1c 6-column totals match exact sum across all entities');

$resAuth = importer::execute_import($zip1163, 2, '', $authCfg);
assert_eq('completed', $resAuth['status'], '7.1.1d authorized-skip import completes with status=completed (0 rollbacks)');
assert_eq(4, $DB->count_records('quiz_attempts'), '7.1.1d all 4 learners quiz_attempts imported cleanly');
assert_eq(4, $DB->count_records('grade_grades'), '7.1.1d all 4 learners valid mapped grade_grades imported cleanly');
assert_eq(4, $DB->count_records('customcert_issues'), '7.1.1d all 4 learners customcert_issues imported cleanly');

$impRow = $DB->get_record('local_tm_cert_mig_imp', ['id' => (int)$resAuth['importid']]);
$sumJson = json_decode((string)$impRow->summaryjson, true);
$authSkippedList = $sumJson['authorized_skipped_grade_items'] ?? [];
assert_eq(4, count($authSkippedList), '7.1.1e summaryjson records all 4 authorized_skipped_grade_items');
$firstSkip = $authSkippedList[0] ?? [];
$hasAllFields = isset(
    $firstSkip['package_id'],
    $firstSkip['source_grade_item_id'],
    $firstSkip['itemname'],
    $firstSkip['itemmodule'],
    $firstSkip['source_userid'],
    $firstSkip['target_userid'],
    $firstSkip['actorid'],
    $firstSkip['reason'],
    $firstSkip['timestamp']
);
assert_true($hasAllFields, '7.1.1e authorized_skipped_grade_items entry contains all 9 required audit fields');
assert_eq('pkg-1163-auth', (string)$firstSkip['package_id'], '7.1.1e audit package_id matches');
assert_eq(1163, (int)$firstSkip['source_grade_item_id'], '7.1.1e audit source_grade_item_id=1163');
assert_eq(2, (int)$firstSkip['actorid'], '7.1.1e audit actorid=2');
assert_eq(0, (int)$impRow->skippedcount, '7.1.1f authorized_skip NOT counted in skippedcount (dedup/stale)');
assert_eq(4, (int)$sumJson['authorized_skipped_count'], '7.1.1f authorized_skipped_count=4 tracked separately');
assert_eq(4, (int)$sumJson['grade_grades']['added'], '7.1.1f grade_grades added=4 (excludes authorized_skip)');
assert_eq(0, (int)$sumJson['grade_grades']['updated'], '7.1.1f grade_grades updated=0');
assert_eq(0, (int)$sumJson['grade_grades']['skipped'], '7.1.1f grade_grades skipped=0');
assert_eq(4, (int)$sumJson['grade_grades']['authorized_skipped'], '7.1.1f grade_grades authorized_skipped=4');

// 7.1.9 Safe Restore regression after an authorized-skip import
$safetyAuth = restorer::check_restore_safety((int)$resAuth['importid']);
assert_true($safetyAuth['safe'] === true, '7.1.9a check_restore_safety safe=true after authorized-skip import');
$restAuth = restorer::restore_batch((int)$resAuth['importid'], 2);
assert_true($restAuth['ok'] === true && $restAuth['deleted'] > 0, '7.1.9b restore_batch succeeds cleanly after authorized-skip import');
assert_eq(0, $DB->count_records('quiz_attempts'), '7.1.9c restore removed imported quiz_attempts');
assert_eq(0, $DB->count_records('grade_grades'), '7.1.9c restore removed imported grade_grades');
assert_eq(0, $DB->count_records('customcert_issues'), '7.1.9c restore removed imported customcert_issues');
assert_eq('restored', $DB->get_record('local_tm_cert_mig_imp', ['id' => (int)$resAuth['importid']])->restorestatus, '7.1.9c mig_imp marked restored');

// 7.1.2 Unauthorized Grade Item (#1164) still blocked even when #1163 is authorized
$DB = init_site_b_db();
$zip1164 = build_package_zip($tmpRoot . '/pkg_1164.zip', [
    'package_id' => 'pkg-1164-test',
    'source_wwwroot' => 'https://site-a.example.test',
    'include_unmapped_1163' => true,
    'include_unmapped_1164' => true,
]);
$authOnly1163 = [
    'package_id' => 'pkg-1164-test',
    'source_wwwroot' => 'https://site-a.example.test',
    'grade_item_ids' => [1163],
    'reason' => 'Only #1163 authorized',
];
$val1164 = \local_tm_certification\migration\package_validator::validate_and_load($zip1164, false);
$prev1164 = preview_engine::build_preview($val1164['manifest'], $val1164['data'], null, $authOnly1163);
assert_eq(false, $prev1164['can_import'], '7.1.2a unauthorized #1164 keeps can_import=false');
assert_eq(4, (int)$prev1164['totals']['conflict'], '7.1.2a unauthorized #1164 produces 4 conflicts');
assert_eq(4, (int)$prev1164['totals']['authorized_skip'], '7.1.2a authorized #1163 still counted as 4 authorized_skip');
$err1164 = '';
try {
    importer::execute_import($zip1164, 2, '', $authOnly1163);
} catch (\moodle_exception $e) {
    $err1164 = (string)$e->errorcode;
}
assert_eq('mig_imp_err_conflicts_blocked', $err1164, '7.1.2b backend blocks unauthorized #1164 with mig_imp_err_conflicts_blocked');

// 7.1.3 Package binding check: wrong package_id OR wrong source_wwwroot rejected
$errWrongPkg = '';
try {
    importer::execute_import($zip1163, 2, '', [
        'package_id' => 'WRONG-PKG-ID',
        'source_wwwroot' => 'https://site-a.example.test',
        'grade_item_ids' => [1163],
        'reason' => 'Mismatch test',
    ]);
} catch (\moodle_exception $e) {
    $errWrongPkg = (string)$e->errorcode;
}
assert_eq('mig_imp_err_authskip_mismatch', $errWrongPkg, '7.1.3a wrong package_id rejected with mig_imp_err_authskip_mismatch');

$errWrongUrl = '';
try {
    importer::execute_import($zip1163, 2, '', [
        'package_id' => 'pkg-1163-auth',
        'source_wwwroot' => 'https://other-site.example.test',
        'grade_item_ids' => [1163],
        'reason' => 'Mismatch test',
    ]);
} catch (\moodle_exception $e) {
    $errWrongUrl = (string)$e->errorcode;
}
assert_eq('mig_imp_err_authskip_mismatch', $errWrongUrl, '7.1.3b wrong source_wwwroot rejected with mig_imp_err_authskip_mismatch');

// 7.1.4 & 7.1.5 Unresolved Candidate ID conflict blocks preview & backend + 5-way classification
$DB = init_site_b_db();
// Active occupier (userid=6001)
$DB->seed('user', ['id' => 6001, 'username' => 'occ_active', 'email' => 'occ1@b.test', 'deleted' => 0, 'suspended' => 0, 'mnethostid' => 1, 'firstname' => 'Occ', 'lastname' => 'Active', 'timecreated' => 1700000000, 'timemodified' => 1700000000]);
$DB->seed('local_tm_cert_candidates', ['userid' => 6001, 'candidateid' => 'CAND-ACTIVE']);
// Deleted clean occupier (userid=6002)
$DB->seed('user', ['id' => 6002, 'username' => 'occ_del_clean', 'email' => 'occ2@b.test', 'deleted' => 1, 'suspended' => 0, 'mnethostid' => 1, 'firstname' => 'Occ', 'lastname' => 'Clean', 'timecreated' => 1700000000, 'timemodified' => 1700000000]);
$DB->seed('local_tm_cert_candidates', ['userid' => 6002, 'candidateid' => 'CAND-DEL-CLEAN']);
// Deleted in-progress only occupier (userid=6003)
$DB->seed('user', ['id' => 6003, 'username' => 'occ_del_inprog', 'email' => 'occ3@b.test', 'deleted' => 1, 'suspended' => 0, 'mnethostid' => 1, 'firstname' => 'Occ', 'lastname' => 'Inprog', 'timecreated' => 1700000000, 'timemodified' => 1700000000]);
$DB->seed('local_tm_cert_candidates', ['userid' => 6003, 'candidateid' => 'CAND-DEL-INPROG']);
$DB->seed('quiz_attempts', ['id' => 11293, 'quiz' => 301, 'userid' => 6003, 'attempt' => 1, 'uniqueid' => 55001, 'preview' => 0, 'state' => 'inprogress', 'timestart' => 1760000000, 'timefinish' => 0, 'sumgrades' => null]);
// Deleted with history occupier (userid=6004)
$DB->seed('user', ['id' => 6004, 'username' => 'occ_del_hist', 'email' => 'occ4@b.test', 'deleted' => 1, 'suspended' => 0, 'mnethostid' => 1, 'firstname' => 'Occ', 'lastname' => 'Hist', 'timecreated' => 1700000000, 'timemodified' => 1700000000]);
$DB->seed('local_tm_cert_candidates', ['userid' => 6004, 'candidateid' => 'CAND-DEL-HIST']);
$DB->seed('grade_grades_history', ['itemid' => 1001, 'userid' => 6004, 'finalgrade' => '88.00000', 'rawgrade' => '88.00000', 'overridden' => 0, 'feedback' => null]);
// Missing user occupier (userid=6005, no row in {user})
$DB->seed('local_tm_cert_candidates', ['userid' => 6005, 'candidateid' => 'CAND-MISSING']);

$zipCand5 = build_package_zip($tmpRoot . '/pkg_cand5.zip', [
    'package_id' => 'pkg-cand-5way',
    'learners' => [
        ['id' => 21, 'username' => 'new_u1', 'email' => 'nu1@a.test', 'cand' => 'CAND-ACTIVE', 'cert' => 'C-U1'],
        ['id' => 22, 'username' => 'new_u2', 'email' => 'nu2@a.test', 'cand' => 'CAND-DEL-CLEAN', 'cert' => 'C-U2'],
        ['id' => 23, 'username' => 'new_u3', 'email' => 'nu3@a.test', 'cand' => 'CAND-DEL-INPROG', 'cert' => 'C-U3'],
        ['id' => 24, 'username' => 'new_u4', 'email' => 'nu4@a.test', 'cand' => 'CAND-DEL-HIST', 'cert' => 'C-U4'],
        ['id' => 25, 'username' => 'new_u5', 'email' => 'nu5@a.test', 'cand' => 'CAND-MISSING', 'cert' => 'C-U5'],
    ],
]);
$valCand5 = \local_tm_certification\migration\package_validator::validate_and_load($zipCand5, false);
$prevCand5 = preview_engine::build_preview($valCand5['manifest'], $valCand5['data']);
assert_eq(false, $prevCand5['can_import'], '7.1.4a unresolved candidate conflicts set can_import=false');
$errCand5 = '';
try {
    importer::execute_import($zipCand5, 2);
} catch (\moodle_exception $e) {
    $errCand5 = (string)$e->errorcode;
}
assert_eq('mig_imp_err_conflicts_blocked', $errCand5, '7.1.4b backend blocks unresolved candidate conflicts');

$candByCode = [];
foreach ($prevCand5['candidate_conflicts'] as $cc) {
    $candByCode[$cc['candidateid']] = $cc;
}
assert_eq('CANDIDATE_CONFLICT_ACTIVE_USER', $candByCode['CAND-ACTIVE']['code'] ?? '', '7.1.5a classifies CANDIDATE_CONFLICT_ACTIVE_USER');
assert_eq(false, $candByCode['CAND-ACTIVE']['show_orphan_cleanup_link'] ?? true, '7.1.5a active user hides orphan cleanup link');
assert_eq('CANDIDATE_CONFLICT_DELETED_USER_CLEAN', $candByCode['CAND-DEL-CLEAN']['code'] ?? '', '7.1.5b classifies CANDIDATE_CONFLICT_DELETED_USER_CLEAN');
assert_eq('CANDIDATE_CONFLICT_DELETED_USER_INPROGRESS_ONLY', $candByCode['CAND-DEL-INPROG']['code'] ?? '', '7.1.5c classifies CANDIDATE_CONFLICT_DELETED_USER_INPROGRESS_ONLY');
assert_true(strpos((string)($candByCode['CAND-DEL-INPROG']['details'] ?? ''), 'attempt#11293(quiz#301,uniqueid=55001)') !== false, '7.1.5c in-progress conflict detail includes real attempt#11293 & quiz#301');
assert_eq('CANDIDATE_CONFLICT_DELETED_USER_HAS_HISTORY', $candByCode['CAND-DEL-HIST']['code'] ?? '', '7.1.5d classifies CANDIDATE_CONFLICT_DELETED_USER_HAS_HISTORY');
assert_eq('CANDIDATE_CONFLICT_MISSING_USER', $candByCode['CAND-MISSING']['code'] ?? '', '7.1.5e classifies CANDIDATE_CONFLICT_MISSING_USER');

// 7.1.7 Warnings-only preview has can_import = true
$DB = init_site_b_db();
$zipWarn = build_package_zip($tmpRoot . '/pkg_warn.zip', [
    'package_id' => 'pkg-warn-only',
    'extra_warning_grade_item' => true,
]);
$valWarn = \local_tm_certification\migration\package_validator::validate_and_load($zipWarn, false);
$prevWarn = preview_engine::build_preview($valWarn['manifest'], $valWarn['data']);
assert_true(!empty($prevWarn['warnings']), '7.1.7a warnings-only preview has non-empty warnings');
assert_eq(0, (int)$prevWarn['totals']['conflict'], '7.1.7a warnings-only preview has 0 conflicts');
assert_eq(true, $prevWarn['can_import'], '7.1.7b warnings-only preview has can_import=true');

// 7.1.8 quiz_grades & grade_grades freshness rules
$DB = init_site_b_db();
$u1Id = $DB->seed('user', [
    'username' => 'learner1', 'email' => 'l1@site-a.test', 'deleted' => 0, 'suspended' => 0,
    'mnethostid' => 1, 'firstname' => 'First11', 'lastname' => 'Last11',
    'institution' => 'TM', 'department' => 'Cert', 'phone1' => '', 'phone2' => '',
    'timecreated' => 1765000000, 'timemodified' => 1765050000,
]);
// (a) Same timestamp + changed value -> update
$DB->seed('quiz_grades', ['quiz' => 301, 'userid' => $u1Id, 'grade' => '70.00000', 'timemodified' => 1765002000]);
$DB->seed('grade_grades', ['itemid' => 1001, 'userid' => $u1Id, 'rawgrade' => '70.00000', 'finalgrade' => '70.00000', 'overridden' => 0, 'timemodified' => 1765002000]);
$zipFresh1 = build_package_zip($tmpRoot . '/pkg_fresh1.zip', [
    'learners' => [['id' => 11, 'username' => 'learner1', 'email' => 'l1@site-a.test', 'cand' => '115401', 'cert' => 'CERT-L1']],
    'quiz_grade_val' => '95.00000', 'quiz_grade_tm' => 1765002000,
    'grade_raw' => '95.00000', 'grade_final' => '95.00000', 'grade_tm' => 1765002000,
]);
$valF1 = \local_tm_certification\migration\package_validator::validate_and_load($zipFresh1, false);
$prevF1 = preview_engine::build_preview($valF1['manifest'], $valF1['data']);
assert_eq(1, (int)$prevF1['summary']['quiz_grades']['update'], '7.1.8a quiz_grades same timestamp + changed value => update');
assert_eq(1, (int)$prevF1['summary']['grade_grades']['update'], '7.1.8a grade_grades same timestamp + changed value => update');

// (b) Target timemodified = 0 / NULL -> update
$DB->set_field('quiz_grades', 'timemodified', 0, ['userid' => $u1Id]);
$DB->set_field('grade_grades', 'timemodified', null, ['userid' => $u1Id]);
$prevF2 = preview_engine::build_preview($valF1['manifest'], $valF1['data']);
assert_eq(1, (int)$prevF2['summary']['quiz_grades']['update'], '7.1.8b quiz_grades target timemodified=0 => update');
assert_eq(1, (int)$prevF2['summary']['grade_grades']['update'], '7.1.8b grade_grades target timemodified=NULL => update');

// (c) Target newer than source -> stale_skip
$DB->set_field('quiz_grades', 'timemodified', 1765099999, ['userid' => $u1Id]);
$DB->set_field('grade_grades', 'timemodified', 1765099999, ['userid' => $u1Id]);
$prevF3 = preview_engine::build_preview($valF1['manifest'], $valF1['data']);
assert_eq(1, (int)$prevF3['summary']['quiz_grades']['stale_skip'], '7.1.8c quiz_grades target newer than source => stale_skip');
assert_eq(1, (int)$prevF3['summary']['grade_grades']['stale_skip'], '7.1.8c grade_grades target newer than source => stale_skip');

// =========================================================================
// 5. §7.2 Orphan Cleanup Tests
// =========================================================================

echo "\n[§7.2] Orphan Cleanup Manager (Categories A/B/C, Native quiz_delete_attempt, Guards, PII/Hash Masking)\n";

// 7.2.1 Category A safe cleanup + local_tm_cert_orphan_log audit
$DB = init_site_b_db();
$DB->seed('user', ['id' => 6101, 'username' => 'del_cat_a', 'firstname' => 'Del', 'lastname' => 'CatA', 'deleted' => 1, 'suspended' => 0, 'timecreated' => 1700000000, 'timemodified' => 1700000100]);
$DB->seed('local_tm_cert_candidates', ['userid' => 6101, 'candidateid' => '115401']);
$inspA = orphan_cleanup_manager::inspect_user(6101);
assert_eq(orphan_cleanup_manager::CAT_A_CLEAN, $inspA['category'], '7.2.1a inspect_user classifies clean deleted user as A_CLEAN_NO_HISTORY');
assert_eq(true, $inspA['capabilities']['can_clean_candidate'], '7.2.1a can_clean_candidate=true');
$resA = orphan_cleanup_manager::cleanup_candidate(6101, 2, 'Cat A cleanup test');
assert_eq('completed', $resA['status'], '7.2.1b cleanup_candidate completes for Cat A');
assert_eq(0, $DB->count_records('local_tm_cert_candidates', ['userid' => 6101]), '7.2.1b candidate record deleted');
$logA = $DB->get_record('local_tm_cert_orphan_log', ['id' => (int)$resA['log_id']]);
assert_true($logA && $logA->action === 'cleanup_candidate' && $logA->status === 'completed' && (int)$logA->targetuserid === 6101, '7.2.1c audit row written to local_tm_cert_orphan_log');

// 7.2.2 Category B (userid=6614, attempt=11293, candidateid=115475) native quiz_delete_attempt() + failure case
$DB = init_site_b_db();
$DB->seed('user', ['id' => 6614, 'username' => 'del_6614', 'firstname' => 'Del', 'lastname' => '6614', 'deleted' => 1, 'suspended' => 0, 'timecreated' => 1700000000, 'timemodified' => 1700000100]);
$DB->seed('local_tm_cert_candidates', ['userid' => 6614, 'candidateid' => '115475']);
$DB->seed('question_usages', ['id' => 88001, 'contextid' => 10201, 'component' => 'mod_quiz', 'preferredbehaviour' => 'deferredfeedback']);
$DB->seed('quiz_attempts', ['id' => 11293, 'quiz' => 301, 'userid' => 6614, 'attempt' => 1, 'uniqueid' => 88001, 'preview' => 0, 'state' => 'inprogress', 'timestart' => 1760000000, 'timefinish' => 0, 'sumgrades' => null]);
$DB->seed('question_attempts', ['id' => 88101, 'questionusageid' => 88001, 'slot' => 1, 'questionid' => 701]);
$DB->seed('question_attempt_steps', ['id' => 88201, 'questionattemptid' => 88101, 'sequencenumber' => 0, 'state' => 'todo']);
$DB->seed('question_attempt_step_data', ['id' => 88301, 'attemptstepid' => 88201, 'name' => '_order', 'value' => '801,802']);
$DB->seed('files', ['id' => 88401, 'itemid' => 88201, 'filename' => 'draft.txt']);
$MOCK_FS->create_file_from_string(['contextid' => 10201, 'component' => 'question', 'filearea' => 'response_attachments', 'itemid' => 88201, 'filepath' => '/', 'filename' => 'draft.txt'], 'draft-bytes');

$inspB = orphan_cleanup_manager::inspect_user(6614);
assert_eq(orphan_cleanup_manager::CAT_B_INPROGRESS_ONLY, $inspB['category'], '7.2.2a userid=6614 classified as B_INPROGRESS_QUIZ_ONLY');

// Without allowinprogressquiz -> blocked
$errBNoFlag = '';
try {
    orphan_cleanup_manager::cleanup_candidate(6614, 2, 'missing flag', false);
} catch (\moodle_exception $e) {
    $errBNoFlag = (string)$e->errorcode;
}
assert_eq('orphan_err_inprogress_not_allowed', $errBNoFlag, '7.2.2b Cat B blocked when allowinprogressquiz=false');

// Failure inside quiz_delete_attempt -> candidateid NOT released + failed audit logged
$QUIZ_DELETE_THROW = new \RuntimeException('Simulated quiz_delete_attempt failure');
$bFailThrew = false;
try {
    orphan_cleanup_manager::cleanup_candidate(6614, 2, 'Cat B simulated failure', true);
} catch (\RuntimeException $e) {
    $bFailThrew = true;
}
assert_true($bFailThrew, '7.2.2c quiz_delete_attempt failure propagates exception');
assert_eq(1, $DB->count_records('local_tm_cert_candidates', ['userid' => 6614, 'candidateid' => '115475']), '7.2.2c candidateid=115475 NOT released when quiz_delete_attempt fails');
$failedLogB = $DB->get_record('local_tm_cert_orphan_log', ['targetuserid' => 6614, 'status' => 'failed']);
assert_true($failedLogB !== false && $failedLogB->action === 'cleanup_quiz_and_candidate', '7.2.2c failed audit row logged on quiz_delete_attempt error');

// Now succeed with native quiz_delete_attempt()
$QUIZ_DELETE_CALLS = [];
$resB = orphan_cleanup_manager::cleanup_candidate(6614, 2, 'Cat B authorized cleanup', true);
assert_eq('completed', $resB['status'], '7.2.2d Cat B cleanup completes with native quiz_delete_attempt');
assert_eq(1, count($QUIZ_DELETE_CALLS), '7.2.2d native quiz_delete_attempt called once');
assert_eq(11293, (int)$QUIZ_DELETE_CALLS[0]['attempt_id'], '7.2.2d native quiz_delete_attempt received attempt=11293');
assert_eq(0, $DB->count_records('quiz_attempts', ['userid' => 6614]), '7.2.2d quiz_attempts cleaned');
assert_eq(0, $DB->count_records('question_usages', ['id' => 88001]), '7.2.2d question_usages cleaned');
assert_eq(0, $DB->count_records('question_attempts', ['questionusageid' => 88001]), '7.2.2d question_attempts cleaned');
assert_eq(0, $DB->count_records('question_attempt_steps', ['questionattemptid' => 88101]), '7.2.2d question_attempt_steps cleaned');
assert_eq(0, $DB->count_records('question_attempt_step_data', ['attemptstepid' => 88201]), '7.2.2d question_attempt_step_data cleaned');
assert_eq(0, $DB->count_records('files', ['itemid' => 88201]), '7.2.2d files table cleaned');
assert_eq(0, $MOCK_FS->count(), '7.2.2d File API attachment cleaned');
assert_eq(0, $DB->count_records('local_tm_cert_candidates', ['userid' => 6614]), '7.2.2d candidateid=115475 released after CAT_A re-verification');
$okLogB = $DB->get_record('local_tm_cert_orphan_log', ['id' => (int)$resB['log_id']]);
assert_true($okLogB && $okLogB->action === 'cleanup_quiz_and_candidate' && $okLogB->status === 'completed', '7.2.2d completed audit row logged');

// 7.2.3 Category C blocked across 4 protected history types
$catCCases = [
    'grade_grades_history valued (grade_grades empty)' => function (MockDB $db, int $uid) {
        $db->seed('grade_grades_history', ['itemid' => 1001, 'userid' => $uid, 'finalgrade' => '90.00000', 'rawgrade' => '90.00000', 'overridden' => 0, 'feedback' => null]);
    },
    'customcert_issues present' => function (MockDB $db, int $uid) {
        $db->seed('customcert_issues', ['customcertid' => 501, 'userid' => $uid, 'code' => 'CERT-CAT-C', 'timecreated' => 1760000000]);
    },
    'finished quiz_attempts present' => function (MockDB $db, int $uid) {
        $db->seed('quiz_attempts', ['quiz' => 301, 'userid' => $uid, 'attempt' => 1, 'uniqueid' => 99001, 'preview' => 0, 'state' => 'finished', 'timestart' => 1760000000, 'timefinish' => 1760001000, 'sumgrades' => '80.00000']);
    },
    'practical score present in local_tm_cert_enrols' => function (MockDB $db, int $uid) {
        $db->seed('local_tm_cert_enrols', ['sessionid' => 1, 'userid' => $uid, 'practicalpass' => 1, 'practicalscore' => 92]);
    },
];
foreach ($catCCases as $label => $seeder) {
    $DB = init_site_b_db();
    $DB->seed('user', ['id' => 6200, 'username' => 'del_cat_c', 'firstname' => 'Del', 'lastname' => 'CatC', 'deleted' => 1, 'suspended' => 0, 'timecreated' => 1700000000, 'timemodified' => 1700000100]);
    $DB->seed('local_tm_cert_candidates', ['userid' => 6200, 'candidateid' => 'CAND-CAT-C']);
    $seeder($DB, 6200);
    $inspC = orphan_cleanup_manager::inspect_user(6200);
    assert_eq(orphan_cleanup_manager::CAT_C_PROTECTED, $inspC['category'], '7.2.3 Cat C classified for: ' . $label);
    $errC = '';
    try {
        orphan_cleanup_manager::cleanup_candidate(6200, 2, 'should block', true);
    } catch (\moodle_exception $e) {
        $errC = (string)$e->errorcode;
    }
    assert_eq('orphan_err_protected', $errC, '7.2.3 Cat C blocked (orphan_err_protected) for: ' . $label);
    assert_eq(1, $DB->count_records('local_tm_cert_candidates', ['userid' => 6200]), '7.2.3 candidate retained for: ' . $label);
}

// 7.2.4 Site grade history config guards
$DB = init_site_b_db();
$DB->seed('user', ['id' => 6301, 'username' => 'del_hist_cfg', 'firstname' => 'Del', 'lastname' => 'Hist', 'deleted' => 1, 'suspended' => 0, 'timecreated' => 1700000000, 'timemodified' => 1700000100]);
$DB->seed('local_tm_cert_candidates', ['userid' => 6301, 'candidateid' => 'CAND-HISTCFG']);

$CFG->disablegradehistory = 1;
$CFG->gradehistorylifetime = 0;
$errHist1 = '';
try {
    orphan_cleanup_manager::cleanup_candidate(6301, 2, 'disablegradehistory test');
} catch (\moodle_exception $e) {
    $errHist1 = (string)$e->errorcode;
}
assert_eq('orphan_err_history_untrusted', $errHist1, '7.2.4a disablegradehistory=1 blocks candidate cleanup with orphan_err_history_untrusted');

$CFG->disablegradehistory = 0;
$CFG->gradehistorylifetime = 30;
$errHist2 = '';
try {
    orphan_cleanup_manager::cleanup_candidate(6301, 2, 'gradehistorylifetime=30 test');
} catch (\moodle_exception $e) {
    $errHist2 = (string)$e->errorcode;
}
assert_eq('orphan_err_history_untrusted', $errHist2, '7.2.4b gradehistorylifetime=30 blocks candidate cleanup with orphan_err_history_untrusted');
$CFG->gradehistorylifetime = 0;

// 7.2.5 Missing User guard (allowmissing=false blocked; allowmissing=true + CAT_A_CLEAN allowed)
$DB = init_site_b_db();
$DB->seed('local_tm_cert_candidates', ['userid' => 6401, 'candidateid' => 'CAND-MISS-A']);
$errMissDefault = '';
try {
    orphan_cleanup_manager::cleanup_candidate(6401, 2, 'missing default');
} catch (\moodle_exception $e) {
    $errMissDefault = (string)$e->errorcode;
}
assert_eq('orphan_err_missing_user', $errMissDefault, '7.2.5a missing_user blocked by default (allowmissing=false)');
$resMissAllow = orphan_cleanup_manager::cleanup_candidate(6401, 2, 'missing manual', false, true);
assert_eq('completed', $resMissAllow['status'], '7.2.5b missing_user allowed when allowmissing=true AND CAT_A_CLEAN');
assert_eq(0, $DB->count_records('local_tm_cert_candidates', ['userid' => 6401]), '7.2.5b missing_user candidate deleted');

// 7.2.6 Independent niduniq cleanup (even on Cat C!) — masked-only audit, ZERO plaintext NID
$DB = init_site_b_db();
$plainNid = 'A123456789';
$DB->seed('user', ['id' => 6501, 'username' => 'del_catc_nid', 'firstname' => 'Del', 'lastname' => 'Nid', 'deleted' => 1, 'suspended' => 0, 'timecreated' => 1700000000, 'timemodified' => 1700000100]);
$DB->seed('customcert_issues', ['customcertid' => 501, 'userid' => 6501, 'code' => 'CERT-6501', 'timecreated' => 1760000000]);
$DB->seed('local_tm_cert_niduniq', ['userid' => 6501, 'nationalid' => $plainNid]);
$resNid = orphan_cleanup_manager::cleanup_niduniq(6501, 2, 'Clean orphan niduniq on Cat C');
assert_eq('completed', $resNid['status'], '7.2.6a independent niduniq cleanup succeeds on Cat C deleted user when user_info_data empty');
assert_eq(0, $DB->count_records('local_tm_cert_niduniq', ['userid' => 6501]), '7.2.6a niduniq row deleted');
$nidAudit = $DB->get_record('local_tm_cert_nidaudit', ['targetuserid' => 6501]);
$orphanNidLog = $DB->get_record('local_tm_cert_orphan_log', ['id' => (int)$resNid['log_id']]);
assert_true($nidAudit !== false && $nidAudit->oldmasked === 'A******789', '7.2.6b local_tm_cert_nidaudit has masked value A******789');
assert_true($orphanNidLog !== false && strpos((string)$orphanNidLog->detailsjson, 'A******789') !== false, '7.2.6b local_tm_cert_orphan_log has masked value A******789');
assert_true(strpos(json_encode($nidAudit), $plainNid) === false && strpos(json_encode($orphanNidLog), $plainNid) === false, '7.2.6c ZERO plaintext national ID in audit rows');

// 7.2.7 Independent pwbackup cleanup — ZERO password hash in audit rows
$DB = init_site_b_db();
$secretHash = '$2y$10$SUPERSECRETPASSWORDHASH00000000000000000000000000';
$DB->seed('user', ['id' => 6502, 'username' => 'del_pw', 'firstname' => 'Del', 'lastname' => 'Pw', 'deleted' => 1, 'suspended' => 0, 'timecreated' => 1700000000, 'timemodified' => 1700000100]);
$DB->seed('local_tm_cert_pwbackup', ['userid' => 6502, 'passwordhash' => $secretHash]);
$resPw = orphan_cleanup_manager::cleanup_pwbackup(6502, 2, 'Clean orphan pwbackup');
assert_eq('completed', $resPw['status'], '7.2.7a independent pwbackup cleanup succeeds on deleted user');
assert_eq(0, $DB->count_records('local_tm_cert_pwbackup', ['userid' => 6502]), '7.2.7a pwbackup row deleted');
$orphanPwLog = $DB->get_record('local_tm_cert_orphan_log', ['id' => (int)$resPw['log_id']]);
assert_true($orphanPwLog !== false && strpos(json_encode($orphanPwLog), $secretHash) === false && strpos(json_encode($orphanPwLog), '$2y$') === false, '7.2.7b ZERO password hash in audit rows');

// 7.2.8 Pre-execution re-check: protected record inserted right before cleanup_candidate() blocks cleanup
$DB = init_site_b_db();
$DB->seed('user', ['id' => 6503, 'username' => 'del_race', 'firstname' => 'Del', 'lastname' => 'Race', 'deleted' => 1, 'suspended' => 0, 'timecreated' => 1700000000, 'timemodified' => 1700000100]);
$DB->seed('local_tm_cert_candidates', ['userid' => 6503, 'candidateid' => 'CAND-RACE']);
$inspBefore = orphan_cleanup_manager::inspect_user(6503);
assert_eq(true, $inspBefore['capabilities']['can_clean_candidate'], '7.2.8a initial inspection shows clean Cat A');
// Insert protected record right before cleanup_candidate()
$DB->seed('customcert_issues', ['customcertid' => 501, 'userid' => 6503, 'code' => 'CERT-RACE-NEW', 'timecreated' => 1765000000]);
$errRace = '';
try {
    orphan_cleanup_manager::cleanup_candidate(6503, 2, 'race test');
} catch (\moodle_exception $e) {
    $errRace = (string)$e->errorcode;
}
assert_eq('orphan_err_protected', $errRace, '7.2.8b pre-execution re-check blocks cleanup when protected record appears');
assert_eq(1, $DB->count_records('local_tm_cert_candidates', ['userid' => 6503]), '7.2.8b candidate retained on race block');

// =========================================================================
// 6. §7.3 Account Deletion Lifecycle Tests
// =========================================================================

echo "\n[§7.3] Account Deletion Lifecycle (pre_user_delete + user_deleted, Conservative Retention, Idempotency)\n";

// 7.3.1 Clean user: pre_user_delete -> deleted=1 -> handle_user_deleted -> releases candidateid, niduniq, pwbackup; 2nd call idempotent
$DB = init_site_b_db();
$plainNid3 = 'B223456789';
$uClean = (object)[
    'id' => 7001, 'username' => 'clean_u', 'firstname' => 'Clean', 'lastname' => 'User',
    'deleted' => 0, 'suspended' => 0, 'timecreated' => 1700000000, 'timemodified' => 1700000100,
];
$DB->seed('user', (array)$uClean);
$DB->seed('local_tm_cert_candidates', ['userid' => 7001, 'candidateid' => 'CAND-7001']);
$DB->seed('local_tm_cert_niduniq', ['userid' => 7001, 'nationalid' => $plainNid3]);
$DB->seed('local_tm_cert_pwbackup', ['userid' => 7001, 'passwordhash' => '$2y$10$cleanhash7001']);

local_tm_certification_pre_user_delete($uClean);
$DB->set_field('user', 'deleted', 1, ['id' => 7001]);
$lc1 = user_delete_lifecycle::handle_user_deleted(7001, 2);
assert_eq(false, $lc1['skipped'], '7.3.1a handle_user_deleted runs on clean deleted user');
assert_eq(true, $lc1['candidate_released'], '7.3.1a candidateid released');
assert_eq(true, $lc1['niduniq_cleaned'], '7.3.1a niduniq cleaned');
assert_eq(true, $lc1['pwbackup_cleaned'], '7.3.1a pwbackup cleaned');
assert_eq(0, $DB->count_records('local_tm_cert_candidates', ['userid' => 7001]), '7.3.1a candidate row deleted');
assert_eq(0, $DB->count_records('local_tm_cert_niduniq', ['userid' => 7001]), '7.3.1a niduniq row deleted');
assert_eq(0, $DB->count_records('local_tm_cert_pwbackup', ['userid' => 7001]), '7.3.1a pwbackup row deleted');
$logCountAfter1 = $DB->count_records('local_tm_cert_orphan_log', ['targetuserid' => 7001]);
assert_eq(3, $logCountAfter1, '7.3.1a 3 audit rows written (candidate, niduniq, pwbackup)');

// Second call is idempotent (0 duplicate audit rows)
$lc2 = user_delete_lifecycle::handle_user_deleted(7001, 2);
assert_eq(true, $lc2['skipped'], '7.3.1b second handle_user_deleted call skipped');
assert_eq('already_processed', $lc2['reason'], '7.3.1b skip reason=already_processed');
assert_eq($logCountAfter1, $DB->count_records('local_tm_cert_orphan_log', ['targetuserid' => 7001]), '7.3.1b zero duplicate audit rows on second call');

// 7.3.2 User with grade_grades BEFORE deletion (core delete_user clears grade_grades before user_deleted fires)
$DB = init_site_b_db();
$uGraded = (object)[
    'id' => 7002, 'username' => 'graded_u', 'firstname' => 'Graded', 'lastname' => 'User',
    'deleted' => 0, 'suspended' => 0, 'timecreated' => 1700000000, 'timemodified' => 1700000100,
];
$DB->seed('user', (array)$uGraded);
$DB->seed('local_tm_cert_candidates', ['userid' => 7002, 'candidateid' => 'CAND-7002']);
$DB->seed('grade_grades', ['itemid' => 1001, 'userid' => 7002, 'rawgrade' => '85.00000', 'finalgrade' => '85.00000', 'overridden' => 0]);

local_tm_certification_pre_user_delete($uGraded);
// Simulate Moodle core delete_user() wiping grade_grades and setting deleted=1
$DB->delete_records('grade_grades', ['userid' => 7002]);
$DB->set_field('user', 'deleted', 1, ['id' => 7002]);

$lcGraded = user_delete_lifecycle::handle_user_deleted(7002, 2);
assert_eq(false, $lcGraded['candidate_released'], '7.3.2a candidateid CONSERVATIVELY RETAINED when grade_grades existed pre-delete');
assert_eq(1, $DB->count_records('local_tm_cert_candidates', ['userid' => 7002]), '7.3.2b candidate row preserved in DB');

// 7.3.3 User with in-progress quiz_attempts: NEVER deletes quiz_attempts and RETAINS candidateid
$DB = init_site_b_db();
$uInprog = (object)[
    'id' => 7003, 'username' => 'inprog_u', 'firstname' => 'Inprog', 'lastname' => 'User',
    'deleted' => 0, 'suspended' => 0, 'timecreated' => 1700000000, 'timemodified' => 1700000100,
];
$DB->seed('user', (array)$uInprog);
$DB->seed('local_tm_cert_candidates', ['userid' => 7003, 'candidateid' => 'CAND-7003']);
$DB->seed('quiz_attempts', ['id' => 12001, 'quiz' => 301, 'userid' => 7003, 'attempt' => 1, 'uniqueid' => 77001, 'preview' => 0, 'state' => 'inprogress', 'timestart' => 1760000000, 'timefinish' => 0, 'sumgrades' => null]);

local_tm_certification_pre_user_delete($uInprog);
$DB->set_field('user', 'deleted', 1, ['id' => 7003]);
$lcInprog = user_delete_lifecycle::handle_user_deleted(7003, 2);
assert_eq(false, $lcInprog['candidate_released'], '7.3.3a candidateid RETAINED on in-progress quiz_attempts');
assert_eq(1, $DB->count_records('quiz_attempts', ['id' => 12001]), '7.3.3b quiz_attempts NEVER deleted by handle_user_deleted');
assert_eq(0, count($QUIZ_DELETE_CALLS), '7.3.3b native quiz_delete_attempt NOT called during user_deleted event');
assert_eq(1, $DB->count_records('local_tm_cert_candidates', ['userid' => 7003]), '7.3.3c candidate row preserved');

// 7.3.4 Failed deletion (user.deleted=0) OR missing pre_user_delete snapshot -> does NOT release candidateid
$DB = init_site_b_db();
$uNotDel = (object)[
    'id' => 7004, 'username' => 'notdel_u', 'firstname' => 'Not', 'lastname' => 'Del',
    'deleted' => 0, 'suspended' => 0, 'timecreated' => 1700000000, 'timemodified' => 1700000100,
];
$DB->seed('user', (array)$uNotDel);
$DB->seed('local_tm_cert_candidates', ['userid' => 7004, 'candidateid' => 'CAND-7004']);
local_tm_certification_pre_user_delete($uNotDel);
// Do NOT set deleted=1 (simulate failed delete_user)
$lcNotDel = user_delete_lifecycle::handle_user_deleted(7004, 2);
assert_eq(true, $lcNotDel['skipped'], '7.3.4a handle_user_deleted skips when user.deleted=0');
assert_eq('user_not_deleted', $lcNotDel['reason'], '7.3.4a skip reason=user_not_deleted');
assert_eq(1, $DB->count_records('local_tm_cert_candidates', ['userid' => 7004]), '7.3.4a candidate retained when deleted=0');

// Missing pre_user_delete snapshot
$DB->seed('user', ['id' => 7005, 'username' => 'nosnap_u', 'firstname' => 'No', 'lastname' => 'Snap', 'deleted' => 1, 'suspended' => 0, 'timecreated' => 1700000000, 'timemodified' => 1700000100]);
$DB->seed('local_tm_cert_candidates', ['userid' => 7005, 'candidateid' => 'CAND-7005']);
$lcNoSnap = user_delete_lifecycle::handle_user_deleted(7005, 2);
assert_eq(false, $lcNoSnap['candidate_released'], '7.3.4b candidate NOT released when pre_user_delete snapshot is missing');
assert_eq('missing_pre_delete_snapshot', $lcNoSnap['candidate_skip_reason'], '7.3.4b skip reason=missing_pre_delete_snapshot');
assert_eq(1, $DB->count_records('local_tm_cert_candidates', ['userid' => 7005]), '7.3.4b candidate retained without snapshot');

// 7.3.5 release_niduniq_for_deleted_user() + subsequent handle_user_deleted() -> cleans once with 1 masked audit row (0 duplicates)
$DB = init_site_b_db();
$plainNid5 = 'C123456789';
$uRoster = (object)[
    'id' => 7006, 'username' => 'roster_u', 'firstname' => 'Roster', 'lastname' => 'User',
    'deleted' => 0, 'suspended' => 0, 'timecreated' => 1700000000, 'timemodified' => 1700000100,
];
$DB->seed('user', (array)$uRoster);
$DB->seed('local_tm_cert_niduniq', ['userid' => 7006, 'nationalid' => $plainNid5]);

local_tm_certification_pre_user_delete($uRoster);
$DB->set_field('user', 'deleted', 1, ['id' => 7006]);
$relRes = user_delete_lifecycle::release_niduniq_for_deleted_user(7006, 2, 'roster_remove_delete_user');
assert_eq(true, $relRes, '7.3.5a release_niduniq_for_deleted_user returns true on first call');
$lcRoster = user_delete_lifecycle::handle_user_deleted(7006, 2);
assert_eq(false, $lcRoster['niduniq_cleaned'], '7.3.5b subsequent handle_user_deleted sees 0 niduniq rows and does not duplicate');
assert_eq(0, $DB->count_records('local_tm_cert_niduniq', ['userid' => 7006]), '7.3.5b niduniq table clean');
assert_eq(1, $DB->count_records('local_tm_cert_nidaudit', ['targetuserid' => 7006]), '7.3.5c exactly 1 masked audit row in local_tm_cert_nidaudit');
assert_eq(1, $DB->count_records('local_tm_cert_orphan_log', ['targetuserid' => 7006, 'action' => 'lifecycle_cleanup_niduniq']), '7.3.5c exactly 1 lifecycle_cleanup_niduniq row in local_tm_cert_orphan_log');
$nAudit5 = $DB->get_record('local_tm_cert_nidaudit', ['targetuserid' => 7006]);
assert_true($nAudit5 && $nAudit5->oldmasked === 'C******789' && strpos(json_encode($nAudit5), $plainNid5) === false, '7.3.5d audit row contains masked C******789 and ZERO plaintext');

// =========================================================================
// Summary
// =========================================================================
echo "\n========================================\n";
echo "TOTAL PASSED: {$passed}, FAILED: {$failed}\n";
echo "========================================\n";
exit($failed > 0 ? 1 : 0);
