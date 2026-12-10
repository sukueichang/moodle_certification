<?php
/**
 * Standalone Automated Verification Suite for Site B Certification Data Migration Importer.
 *
 * Runs with an in-memory Moodle mock harness (no live Moodle DB or VM required).
 * Usage: php tools/aicc_migration_import_test.php
 *
 * @package    local_tm_certification
 */

declare(strict_types=1);

// =========================================================================
// 1. Minimal Moodle Mock Harness (in-memory DB, File API, Lock, Contexts)
// =========================================================================

define('MOODLE_INTERNAL', true);
define('SQL_PARAMS_NAMED', 1);
define('IGNORE_MISSING', 0);
define('IGNORE_MULTIPLE', 1);
define('MUST_EXIST', 2);

$tmpRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tm_mig_test_' . bin2hex(random_bytes(6));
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
    'wwwroot' => 'https://site-b.example.test',
    'dirroot' => dirname(__DIR__),
];

$MOCK_CONFIG = [
    'local_tm_certification' => [
        'mapping_course_basic' => 101,
        'mapping_course_intermediate' => 102,
        'mapping_course_advanced' => 103,
        'mapping_course_instructor' => 104,
    ],
];

function get_config($plugin, $name = null) {
    global $MOCK_CONFIG;
    if ($name === null) {
        return (object)($MOCK_CONFIG[$plugin] ?? []);
    }
    return $MOCK_CONFIG[$plugin][$name] ?? false;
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

    public function count(): int {
        return count($this->files);
    }
}

$MOCK_FS = new MockFileStorage();

function get_file_storage(): MockFileStorage {
    global $MOCK_FS;
    return $MOCK_FS;
}

// Namespace stubs for \core\lock\lock_config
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

// Mock DB with delegated transaction snapshot/rollback.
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
    /** @var array<string, \Throwable> One-shot exception hooks keyed by table name for insert_record */
    public $throwOnInsertOnce = [];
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
        if (isset($this->throwOnInsertOnce[$table])) {
            $ex = $this->throwOnInsertOnce[$table];
            unset($this->throwOnInsertOnce[$table]);
            throw $ex;
        }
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

    public function record_exists($table, array $conditions): bool {
        return $this->get_record($table, $conditions) !== false;
    }

    public function count_records($table, array $conditions = []): int {
        return count($this->get_records($table, $conditions));
    }

    public function get_records($table, ?array $conditions = null, $sort = '', $fields = '*'): array {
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
        return $out;
    }

    public function get_records_select($table, $select, ?array $params = null, $sort = '', $fields = '*'): array {
        if (!isset($this->tables[$table])) {
            return [];
        }
        $params = $params ?? [];
        $out = [];
        // Handle "col IN (:p0,:p1)"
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
        // Handle "applicantid = :uid1 OR instructorid = :uid2"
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
        $cols = [];
        if (!empty($this->tables[$table])) {
            $first = reset($this->tables[$table]);
            foreach (array_keys((array)$first) as $k) {
                $cols[$k] = (object)['name' => $k];
            }
        }
        if ($table === 'customcert_issues') {
            $cols['emailed'] = (object)['name' => 'emailed'];
        }
        if ($table === 'attendance_log') {
            $cols['ipaddress'] = (object)['name' => 'ipaddress'];
        }
        return $cols;
    }

    public function record_exists_sql($sql, ?array $params = null): bool {
        $params = $params ?? [];
        if (stripos($sql, 'FROM {user_enrolments}') !== false) {
            $cid = (int)$params['cid'];
            $uid = (int)$params['uid'];
            $enrols = $this->get_records('enrol', ['courseid' => $cid]);
            $eids = array_keys($enrols);
            foreach ($this->get_records('user_enrolments', ['userid' => $uid]) as $ue) {
                if (in_array((int)$ue->enrolid, $eids, true)) {
                    return true;
                }
            }
            return false;
        }
        return false;
    }

    public function get_record_sql($sql, ?array $params = null) {
        $params = $params ?? [];
        // Fingerprint query: SELECT COUNT(1) AS cnt, COALESCE(MAX(id), 0) AS maxid, COALESCE(MAX(col), 0) AS maxts FROM {tbl}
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

    public function get_records_sql($sql, ?array $params = null, $limitfrom = 0, $limitnum = 0): array {
        $params = $params ?? [];

        // 1. course_modules JOIN modules
        if (stripos($sql, 'FROM {course_modules}') !== false && stripos($sql, 'JOIN {modules}') !== false) {
            $cids = array_map('intval', array_values($params));
            $mods = $this->tables['modules'] ?? [];
            $out = [];
            foreach (($this->tables['course_modules'] ?? []) as $cm) {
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

        // 2. quiz_slots LEFT JOIN question
        if (stripos($sql, 'FROM {quiz_slots}') !== false && stripos($sql, 'JOIN {question}') !== false) {
            $qids = array_map('intval', array_values($params));
            $qs = $this->tables['question'] ?? [];
            $out = [];
            foreach (($this->tables['quiz_slots'] ?? []) as $sl) {
                if (in_array((int)$sl->quizid, $qids, true)) {
                    $q = $qs[(int)$sl->questionid] ?? null;
                    $out[(int)$sl->id] = (object)[
                        'id' => (int)$sl->id,
                        'quizid' => (int)$sl->quizid,
                        'slot' => (int)$sl->slot,
                        'questionid' => (int)$sl->questionid,
                        'maxmark' => (float)($sl->maxmark ?? 1.0),
                        'stamp' => $q ? (string)$q->stamp : '',
                        'version' => $q ? (string)$q->version : '',
                        'qtype' => $q ? (string)$q->qtype : '',
                        'questionname' => $q ? (string)$q->name : '',
                    ];
                }
            }
            ksort($out);
            return $out;
        }

        // 3. user by LOWER(email)
        if (stripos($sql, 'FROM {user}') !== false && stripos($sql, 'LOWER(email)') !== false) {
            $em = strtolower((string)($params['em'] ?? ''));
            $out = [];
            foreach (($this->tables['user'] ?? []) as $id => $u) {
                if (strtolower((string)($u->email ?? '')) === $em && (int)($u->deleted ?? 0) === 0) {
                    $out[$id] = clone $u;
                }
            }
            ksort($out);
            return $limitnum > 0 ? array_slice($out, $limitfrom, $limitnum, true) : $out;
        }

        // 4. restorer later-batch overlap query
        if (stripos($sql, 'FROM {local_tm_cert_mig_trk}') !== false && stripos($sql, 'JOIN {local_tm_cert_mig_imp}') !== false) {
            $impid = (int)$params['impid'];
            $imps = $this->tables['local_tm_cert_mig_imp'] ?? [];
            $out = [];
            foreach (($this->tables['local_tm_cert_mig_trk'] ?? []) as $tid => $t) {
                $imp = $imps[(int)$t->importid] ?? null;
                if ($imp && (int)$imp->id > $impid
                    && (string)$imp->restorestatus === 'none'
                    && in_array((string)$imp->status, ['completed', 'partial'], true)) {
                    $out[$tid] = (object)[
                        'id' => (int)$t->id,
                        'importid' => (int)$t->importid,
                        'tablename' => (string)$t->tablename,
                        'recordid' => (int)$t->recordid,
                    ];
                }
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

// Load plugin classes under test.
$pluginRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'local_tm_certification';
require_once($pluginRoot . '/classes/course_access_helper.php');
require_once($pluginRoot . '/classes/migration/archive_store.php');
require_once($pluginRoot . '/classes/migration/package_validator.php');
require_once($pluginRoot . '/classes/migration/context_matcher.php');
require_once($pluginRoot . '/classes/migration/preview_engine.php');
require_once($pluginRoot . '/classes/migration/importer.php');
require_once($pluginRoot . '/classes/migration/importer_quiz_gac.php');
require_once($pluginRoot . '/classes/migration/restorer.php');

use local_tm_certification\migration\archive_store;
use local_tm_certification\migration\package_validator;
use local_tm_certification\migration\context_matcher;
use local_tm_certification\migration\preview_engine;
use local_tm_certification\migration\importer;
use local_tm_certification\migration\restorer;

// =========================================================================
// 2. Test Runner Helpers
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
    $ok = ($expected === $actual);
    if (!$ok) {
        $label .= ' (expected=' . json_encode($expected) . ', actual=' . json_encode($actual) . ')';
    }
    assert_true($ok, $label);
}

/**
 * Build a valid v1.0.0 migration ZIP package in $tmpRoot.
 */
function build_test_zip(string $zippath, array $dataFiles, array $attachments = [], array $manifestOverrides = [], ?callable $tamper = null): string {
    if (file_exists($zippath)) {
        @unlink($zippath);
    }
    $zip = new \ZipArchive();
    if ($zip->open($zippath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
        throw new \RuntimeException('Failed to create test ZIP: ' . $zippath);
    }

    $checksums = [];
    foreach ($dataFiles as $rel => $arr) {
        $json = json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $zip->addFromString($rel, $json);
        $checksums[$rel] = hash('sha256', $json);
    }
    foreach ($attachments as $hash => $bytes) {
        $rel = 'attachments/' . $hash;
        $zip->addFromString($rel, $bytes);
        $checksums[$rel] = hash('sha256', $bytes);
    }

    ksort($checksums);
    $checksumsJson = json_encode($checksums, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $manifest = array_merge([
        'schema' => 'tm_cert_migration',
        'format_version' => '1.0.0',
        'package_id' => 'pkg_' . bin2hex(random_bytes(4)),
        'source_site' => ['wwwroot' => 'https://site-a.example.test'],
        'export_time' => 1765300000,
        'date_from' => '2026-01-01',
        'date_to' => '2026-12-31',
        'ts_from' => 1767225600,
        'ts_to' => 1798761599,
        'payload_sha256' => hash('sha256', $checksumsJson),
    ], $manifestOverrides);

    $zip->addFromString('checksums.json', $checksumsJson);
    $zip->addFromString('manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    if ($tamper !== null) {
        $tamper($zip);
    }

    $zip->close();
    return $zippath;
}

/**
 * Seed a fresh Site B in-memory DB with mapped cert courses, roles, quiz, attendance, customcert, grade_items,
 * plus AICC protected tables to verify they are never touched.
 */
function init_site_b_db(): MockDB {
    global $DB, $MOCK_FS;
    $DB = new MockDB();
    $MOCK_FS->reset();

    $tables = [
        'course', 'role', 'modules', 'course_modules', 'enrol', 'user', 'role_assignments', 'user_enrolments',
        'quiz', 'quiz_slots', 'question', 'question_answers', 'question_usages', 'quiz_attempts',
        'question_attempts', 'question_attempt_steps', 'question_attempt_step_data', 'quiz_grades',
        'grade_items', 'grade_grades', 'attendance', 'attendance_statuses', 'attendance_sessions', 'attendance_log',
        'customcert', 'customcert_issues',
        'local_tm_cert_candidates', 'local_tm_cert_pwbackup', 'local_tm_cert_venues', 'local_tm_cert_instlvl',
        'local_tm_cert_instrcert', 'local_tm_cert_assess_comp', 'local_tm_cert_apps', 'local_tm_cert_app_learners',
        'local_tm_cert_sessions', 'local_tm_cert_enrols', 'local_tm_cert_rollcall', 'local_tm_cert_assess_res',
        'local_tm_cert_mig_imp', 'local_tm_cert_mig_trk', 'local_tm_cert_mig_map',
        // AICC protected tables
        'local_tm_cert_niduniq', 'local_tm_cert_nidaudit', 'local_tm_cert_acctqlog',
    ];
    foreach ($tables as $t) {
        $DB->define_table($t);
    }

    // Admin actor user
    $DB->seed('user', [
        'id' => 2, 'username' => 'admin', 'email' => 'admin@site-b.test', 'mnethostid' => 1,
        'firstname' => 'Admin', 'lastname' => 'User', 'deleted' => 0, 'suspended' => 0, 'timemodified' => 1700000000,
    ]);

    // Mapped cert courses
    $DB->seed('course', ['id' => 101, 'shortname' => 'CERT-BASIC', 'idnumber' => 'CB1', 'fullname' => 'Basic Cert']);
    $DB->seed('course', ['id' => 102, 'shortname' => 'CERT-INTER', 'idnumber' => 'CI1', 'fullname' => 'Inter Cert']);
    $DB->seed('course', ['id' => 999, 'shortname' => 'OTHER-NONCERT', 'idnumber' => 'NC1', 'fullname' => 'Non Cert']);

    // Manual enrol instances for mapped courses
    $DB->seed('enrol', ['id' => 10, 'enrol' => 'manual', 'courseid' => 101, 'status' => 0]);
    $DB->seed('enrol', ['id' => 11, 'enrol' => 'manual', 'courseid' => 102, 'status' => 0]);

    // Roles
    $DB->seed('role', ['id' => 5, 'shortname' => 'student']);
    $DB->seed('role', ['id' => 3, 'shortname' => 'editingteacher']);

    // Modules
    $DB->seed('modules', ['id' => 1, 'name' => 'quiz']);
    $DB->seed('modules', ['id' => 2, 'name' => 'attendance']);
    $DB->seed('modules', ['id' => 3, 'name' => 'customcert']);

    // Course modules in course 101
    $DB->seed('course_modules', ['id' => 201, 'course' => 101, 'module' => 1, 'instance' => 301, 'idnumber' => 'Q_BASIC_1', 'deletioninprogress' => 0]);
    $DB->seed('course_modules', ['id' => 202, 'course' => 101, 'module' => 2, 'instance' => 401, 'idnumber' => 'ATT_BASIC_1', 'deletioninprogress' => 0]);
    $DB->seed('course_modules', ['id' => 203, 'course' => 101, 'module' => 3, 'instance' => 501, 'idnumber' => 'CC_BASIC_1', 'deletioninprogress' => 0]);

    // Quiz 301 + 1 slot + 1 question + 2 answers
    $DB->seed('quiz', ['id' => 301, 'course' => 101, 'name' => 'Basic Exam', 'grade' => 100.0, 'sumgrades' => 10.0]);
    $DB->seed('question', ['id' => 601, 'name' => 'Q1', 'stamp' => 'st_q1', 'version' => 'v1', 'qtype' => 'multichoice']);
    $DB->seed('quiz_slots', ['id' => 701, 'quizid' => 301, 'slot' => 1, 'questionid' => 601, 'maxmark' => 10.0]);
    $DB->seed('question_answers', ['id' => 801, 'question' => 601, 'answer' => 'Yes', 'fraction' => '1.0']);
    $DB->seed('question_answers', ['id' => 802, 'question' => 601, 'answer' => 'No', 'fraction' => '0.0']);

    // Attendance 401 + statuses
    $DB->seed('attendance', ['id' => 401, 'course' => 101, 'name' => 'Basic Rollcall']);
    $DB->seed('attendance_statuses', ['id' => 901, 'attendanceid' => 401, 'acronym' => 'P', 'deleted' => 0, 'visible' => 1]);
    $DB->seed('attendance_statuses', ['id' => 902, 'attendanceid' => 401, 'acronym' => 'A', 'deleted' => 0, 'visible' => 1]);

    // Customcert 501
    $DB->seed('customcert', ['id' => 501, 'course' => 101, 'name' => 'Basic Certificate']);

    // Grade items
    $DB->seed('grade_items', ['id' => 1001, 'courseid' => 101, 'itemtype' => 'mod', 'itemmodule' => 'quiz', 'iteminstance' => 301, 'itemnumber' => 0, 'itemname' => 'Basic Exam', 'idnumber' => '']);

    // AICC protected rows (must remain 100% untouched)
    $DB->seed('local_tm_cert_niduniq', ['id' => 1, 'userid' => 2, 'nidhash' => 'aicc_protected_hash']);
    $DB->seed('local_tm_cert_nidaudit', ['id' => 1, 'userid' => 2, 'action' => 'check']);
    $DB->seed('local_tm_cert_acctqlog', ['id' => 1, 'userid' => 2, 'querytype' => 'lookup']);

    return $DB;
}

/**
 * Build a full, valid Site A data payload matching Site B's seeded structure.
 */
function build_sample_payload(string $attBytes): array {
    $attHash = sha1($attBytes);
    return [
        'data/site_context.json' => [
            'courses' => [
                ['id' => 11, 'shortname' => 'CERT-BASIC', 'levels' => ['basic']],
            ],
            'roles' => [
                ['id' => 50, 'shortname' => 'student'],
                ['id' => 30, 'shortname' => 'editingteacher'],
            ],
            'course_modules' => [
                ['cmid' => 21, 'courseid' => 11, 'module' => 'quiz', 'instance' => 31, 'idnumber' => 'Q_BASIC_1', 'name' => 'Basic Exam'],
                ['cmid' => 22, 'courseid' => 11, 'module' => 'attendance', 'instance' => 41, 'idnumber' => 'ATT_BASIC_1', 'name' => 'Basic Rollcall'],
                ['cmid' => 23, 'courseid' => 11, 'module' => 'customcert', 'instance' => 51, 'idnumber' => 'CC_BASIC_1', 'name' => 'Basic Certificate'],
            ],
            'quizzes' => [
                [
                    'id' => 31, 'courseid' => 11, 'cmid' => 21, 'name' => 'Basic Exam',
                    'grade' => 100.0, 'sumgrades' => 10.0,
                    'slots' => [
                        [
                            'slot' => 1, 'questionid' => 61, 'stamp' => 'st_q1', 'version' => 'v1', 'qtype' => 'multichoice',
                            'answers' => [
                                ['id' => 81, 'fraction' => '1.0', 'answer_sha256' => hash('sha256', 'Yes')],
                                ['id' => 82, 'fraction' => '0.0', 'answer_sha256' => hash('sha256', 'No')],
                            ],
                        ],
                    ],
                ],
            ],
            'attendance' => [
                [
                    'id' => 41, 'courseid' => 11, 'cmid' => 22, 'name' => 'Basic Rollcall',
                    'statuses' => [
                        ['id' => 91, 'acronym' => 'P'],
                        ['id' => 92, 'acronym' => 'A'],
                    ],
                ],
            ],
            'customcert' => [
                ['id' => 51, 'courseid' => 11, 'cmid' => 23, 'name' => 'Basic Certificate'],
            ],
            'grade_items' => [
                ['id' => 101, 'courseid' => 11, 'itemtype' => 'mod', 'itemmodule' => 'quiz', 'iteminstance' => 31, 'itemnumber' => 0, 'itemname' => 'Basic Exam', 'idnumber' => ''],
            ],
        ],
        'data/users.json' => [
            'users' => [
                [
                    'id' => 500, 'username' => 'alice_a', 'email' => 'alice@site-a.test',
                    'auth' => 'manual', 'password' => '$2y$10$preservedhashalice0000000000000000000000000000000',
                    'firstname' => 'Alice', 'lastname' => 'Lin', 'institution' => 'TM', 'department' => 'Cert',
                    'phone1' => '0911000111', 'phone2' => '', 'suspended' => 0, 'timemodified' => 1765200000,
                ],
                [
                    'id' => 501, 'username' => 'inst_bob', 'email' => 'bob@site-a.test',
                    'auth' => 'manual', 'password' => '$2y$10$preservedhashbob000000000000000000000000000000000',
                    'firstname' => 'Bob', 'lastname' => 'Chen', 'institution' => 'TM', 'department' => 'Instr',
                    'phone1' => '0922000222', 'phone2' => '', 'suspended' => 0, 'timemodified' => 1765200000,
                ],
            ],
            'role_assignments' => [
                ['userid' => 500, 'role_shortname' => 'student'],
                ['userid' => 501, 'role_shortname' => 'editingteacher'],
            ],
            'user_enrolments' => [
                ['userid' => 500, 'courseid' => 11],
            ],
            'candidates' => [
                ['userid' => 500, 'candidateid' => 'CAND-2026-0001', 'timecreated' => 1765100000],
            ],
            'pwbackup' => [],
        ],
        'data/cert_catalog.json' => [
            'venues' => [
                ['id' => 70, 'certlevel' => 'basic', 'venuecode' => 'TPE01', 'name' => 'Taipei Hall', 'address' => 'Taipei', 'capacity' => 30, 'active' => 1, 'timemodified' => 1765100000],
            ],
            'instlvl' => [
                ['userid' => 501, 'certlevel' => 'basic'],
            ],
            'instrcert' => [
                ['userid' => 501, 'certcode' => 'IC-001', 'issuedate' => 1760000000, 'expirydate' => 1800000000, 'status' => 'active', 'timemodified' => 1765100000],
            ],
            'assess_comp' => [
                ['id' => 80, 'certlevel' => 'basic', 'code' => 'WRITTEN', 'name' => 'Written Exam', 'comptype' => 'quiz', 'passmark' => '60', 'maxmark' => '100', 'quizcmid' => 21, 'timemodified' => 1765100000],
            ],
        ],
        'data/cert_sessions.json' => [
            'apps' => [
                ['id' => 90, 'applicantid' => 501, 'instructorid' => 501, 'certlevel' => 'basic', 'venueid' => 70, 'starttime' => 1765000000, 'endtime' => 1765007200, 'status' => 'approved', 'capacity' => 20, 'timedeleted' => 0, 'timemodified' => 1765100000],
            ],
            'app_learners' => [
                ['appid' => 90, 'userid' => 500],
            ],
            'sessions' => [
                ['id' => 95, 'courseid' => 11, 'certlevel' => 'basic', 'venueid' => 70, 'instructorid' => 501, 'starttime' => 1765000000, 'endtime' => 1765007200, 'status' => 'completed', 'capacity' => 20, 'sessionname' => 'Basic #1', 'timemodified' => 1765100000],
            ],
            'enrols' => [
                ['id' => 96, 'sessionid' => 95, 'userid' => 500, 'status' => 'enrolled', 'result' => 'pass', 'timemodified' => 1765100000],
            ],
            'rollcall' => [
                ['id' => 97, 'sessionid' => 95, 'enrolid' => 96, 'userid' => 500, 'status' => 'present', 'timemodified' => 1765100000],
            ],
            'assess_res' => [
                ['id' => 98, 'enrolid' => 96, 'componentid' => 80, 'score' => '90', 'passed' => 1, 'timemodified' => 1765100000],
            ],
        ],
        'data/quiz_attempts.json' => [
            'question_usages' => [
                ['id' => 1001, 'preferredbehaviour' => 'deferredfeedback'],
            ],
            'quiz_attempts' => [
                ['id' => 2001, 'quiz' => 31, 'userid' => 500, 'uniqueid' => 1001, 'attempt' => 1, 'layout' => '1,0', 'state' => 'finished', 'timestart' => 1765001000, 'timefinish' => 1765002000, 'timemodified' => 1765002000, 'sumgrades' => 10.0],
            ],
            'question_attempts' => [
                ['id' => 3001, 'questionusageid' => 1001, 'slot' => 1, 'questionid' => 61, 'behaviour' => 'deferredfeedback', 'maxmark' => 10.0, 'timemodified' => 1765002000],
            ],
            'question_attempt_steps' => [
                ['id' => 4001, 'questionattemptid' => 3001, 'sequencenumber' => 0, 'state' => 'todo', 'fraction' => null, 'timecreated' => 1765001000, 'userid' => 500],
                ['id' => 4002, 'questionattemptid' => 3001, 'sequencenumber' => 1, 'state' => 'gradedright', 'fraction' => 1.0, 'timecreated' => 1765002000, 'userid' => 500],
            ],
            'question_attempt_step_data' => [
                ['attemptstepid' => 4001, 'name' => '_order', 'value' => '81,82'],
                ['attemptstepid' => 4002, 'name' => 'answer', 'value' => '0'],
            ],
            'quiz_grades' => [
                ['id' => 5001, 'quiz' => 31, 'userid' => 500, 'grade' => 100.0, 'timemodified' => 1765002000],
            ],
        ],
        'data/grades_attendance_certs.json' => [
            'grade_grades' => [
                ['id' => 6001, 'itemid' => 101, 'userid' => 500, 'rawgrade' => 100.0, 'finalgrade' => 100.0, 'overridden' => 0, 'timemodified' => 1765002000],
            ],
            'attendance_sessions' => [
                ['id' => 7001, 'attendanceid' => 41, 'groupid' => 0, 'sessdate' => 1765000000, 'duration' => 3600, 'description' => 'Day 1', 'timemodified' => 1765000000],
            ],
            'attendance_log' => [
                ['id' => 8001, 'sessionid' => 7001, 'studentid' => 500, 'statusid' => 91, 'status_acronym' => 'P', 'statusset' => '91,92', 'timetaken' => 1765000500, 'takenby' => 501, 'remarks' => 'On time'],
            ],
            'customcert_issues' => [
                ['id' => 9001, 'customcertid' => 51, 'userid' => 500, 'code' => 'CERT-CODE-ALICE-01', 'timecreated' => 1765003000, 'emailed' => 1],
            ],
        ],
        'data/attachments_index.json' => [
            'attachments' => [
                [
                    'itemid' => 4002, 'cmid' => 21, 'component' => 'question', 'filearea' => 'response_attachments',
                    'filepath' => '/', 'filename' => 'answer.txt', 'contenthash' => $attHash,
                    'userid' => 500, 'mimetype' => 'text/plain', 'timecreated' => 1765002000, 'timemodified' => 1765002000,
                ],
            ],
        ],
    ];
}

// =========================================================================
// 3. Test Suite Execution
// =========================================================================

echo "=== Site B Migration Importer Verification Suite ===\n\n";

// --- Suite A: Archive Store ---
echo "[A] Archive Store\n";
$rel = archive_store::store_encrypted_string('imports', 'hello-secret-payload', 'test_a.enc');
assert_eq('test_a.enc', $rel, 'store_encrypted_string returns sanitized relname');
assert_true(archive_store::archive_exists('imports', 'test_a.enc'), 'archive_exists returns true for stored file');
assert_eq('hello-secret-payload', archive_store::read_decrypted_string('imports', 'test_a.enc'), 'read_decrypted_string round-trips exact plaintext');

// Tamper ciphertext/MAC
$encFull = archive_store::base_dir() . DIRECTORY_SEPARATOR . 'imports' . DIRECTORY_SEPARATOR . 'test_a.enc';
$rawBlob = file_get_contents($encFull);
$rawBlob[strlen($rawBlob) - 1] = chr(ord($rawBlob[strlen($rawBlob) - 1]) ^ 0xFF);
file_put_contents($encFull, $rawBlob);
assert_eq(null, archive_store::read_decrypted_string('imports', 'test_a.enc'), 'tampered ciphertext/MAC rejected with null');

// Path traversal blocked
$traversalBlocked = false;
try {
    archive_store::sanitize_relname('../evil.zip');
} catch (\moodle_exception $e) {
    $traversalBlocked = true;
}
assert_true($traversalBlocked, 'sanitize_relname blocks path traversal (../evil.zip)');

$stats = archive_store::get_disk_stats();
assert_true($stats['imports_count'] >= 1 && array_key_exists('low_space_warning', $stats), 'get_disk_stats returns counts and low_space_warning');

// --- Suite B: Package Validator ---
echo "\n[B] Package Validator\n";
$attBytes = "Student answer attachment bytes\n";
$attHash = sha1($attBytes);
$payload = build_sample_payload($attBytes);

$validZip = build_test_zip($tmpRoot . DIRECTORY_SEPARATOR . 'valid.zip', $payload, [$attHash => $attBytes]);
$val = package_validator::validate_and_load($validZip, false);
assert_true($val['ok'] === true, 'valid v1.0.0 ZIP passes validate_and_load');
assert_eq($attBytes, package_validator::read_attachment_bytes($validZip, $attHash), 'read_attachment_bytes returns exact bytes');

// Reject path traversal
$badTravZip = build_test_zip($tmpRoot . DIRECTORY_SEPARATOR . 'bad_trav.zip', $payload, [], [], function (\ZipArchive $z) {
    $z->addFromString('../evil.json', '{}');
});
assert_true(package_validator::validate_and_load($badTravZip, false)['ok'] === false, 'rejects path traversal (../evil.json)');

// Reject backslash
$badSlashZip = build_test_zip($tmpRoot . DIRECTORY_SEPARATOR . 'bad_slash.zip', $payload, [], [], function (\ZipArchive $z) {
    $z->addFromString('data\\users.json', '{}');
});
assert_true(package_validator::validate_and_load($badSlashZip, false)['ok'] === false, 'rejects backslash path (data\\users.json)');

// Reject non-whitelist file
$badExtraZip = build_test_zip($tmpRoot . DIRECTORY_SEPARATOR . 'bad_extra.zip', $payload, [], [], function (\ZipArchive $z) {
    $z->addFromString('extra.txt', 'nope');
});
assert_true(package_validator::validate_and_load($badExtraZip, false)['ok'] === false, 'rejects non-whitelist file (extra.txt)');

// Reject wrong format_version
$badVerZip = build_test_zip($tmpRoot . DIRECTORY_SEPARATOR . 'bad_ver.zip', $payload, [], ['format_version' => '2.0.0']);
assert_true(package_validator::validate_and_load($badVerZip, false)['ok'] === false, 'rejects wrong format_version (2.0.0)');

// Reject tampered file SHA-256
$badShaZip = build_test_zip($tmpRoot . DIRECTORY_SEPARATOR . 'bad_sha.zip', $payload, [], [], function (\ZipArchive $z) {
    $z->addFromString('data/users.json', '{"tampered":true}');
});
assert_true(package_validator::validate_and_load($badShaZip, false)['ok'] === false, 'rejects tampered file SHA-256');

// --- Suite C: Context Matcher & State Fingerprint ---
echo "\n[C] Context Matcher & State Fingerprint\n";
$DB = init_site_b_db();
$cm = context_matcher::match($payload['data/site_context.json']);
assert_true($cm['ok'] === true, 'context_matcher matches valid Site A context');
assert_eq(101, $cm['course_map'][11] ?? 0, 'maps cert course 11 -> 101');
assert_eq(5, $cm['role_by_shortname']['student'] ?? 0, 'maps role student -> 5');
assert_eq(201, $cm['cm_map'][21] ?? 0, 'maps quiz cm 21 -> 201');
assert_eq(true, $cm['quiz_valid'][31] ?? false, 'validates quiz 31 structure');
assert_eq(801, $cm['answer_map'][81] ?? 0, 'maps answer 81 -> 801');
assert_eq(901, $cm['att_status_map'][41][91] ?? 0, 'maps attendance status P 91 -> 901');
assert_eq(501, $cm['customcert_map'][51] ?? 0, 'maps customcert 51 -> 501');
assert_eq(1001, $cm['grade_item_map'][101] ?? 0, 'maps grade_item 101 -> 1001');

// Reject non-cert course
$badCtx = $payload['data/site_context.json'];
$badCtx['courses'][] = ['id' => 99, 'shortname' => 'OTHER-NONCERT', 'levels' => []];
$badCm = context_matcher::match($badCtx);
assert_true($badCm['ok'] === false, 'rejects non-cert course not in mapping_course_*');

// State fingerprint changes on mutation
$fp1 = context_matcher::compute_state_fingerprint();
$DB->seed('local_tm_cert_venues', ['certlevel' => 'basic', 'venuecode' => 'FP1', 'name' => 'FP', 'timemodified' => 1765000001]);
$fp2 = context_matcher::compute_state_fingerprint();
assert_true($fp1 !== $fp2, 'compute_state_fingerprint changes when a row is added');

// --- Suite D: Preview Engine ---
echo "\n[D] Preview Engine\n";
$DB = init_site_b_db();
$loadedData = [];
foreach ($payload as $k => $v) {
    $loadedData[substr($k, 5, -5)] = $v;
}
$manifest = ['export_time' => 1765300000];
$prev = preview_engine::build_preview($manifest, $loadedData);
assert_true($prev['ok'] === true && $prev['can_import'] === true, 'preview succeeds for clean package');
assert_eq(2, $prev['summary']['users']['add'], 'classifies 2 new users as add');
assert_eq(1, $prev['summary']['venues']['add'], 'classifies new venue as add');
assert_eq(1, $prev['summary']['sessions']['add'], 'classifies new session as add');
assert_eq(1, $prev['summary']['quiz_attempts']['add'], 'classifies new quiz_attempt as add');
assert_eq(1, $prev['summary']['grade_grades']['add'], 'classifies new grade_grade as add');
assert_eq(1, $prev['summary']['customcert_issues']['add'], 'classifies new customcert_issue as add');

// T19 Stale package (export_time < map.lastexporttime)
$DB->seed('user', [
    'username' => 'alice_a', 'email' => 'alice@site-a.test', 'mnethostid' => 1,
    'firstname' => 'Alice', 'lastname' => 'Old', 'institution' => 'TM', 'department' => 'Cert',
    'phone1' => '', 'phone2' => '', 'deleted' => 0, 'suspended' => 0, 'timemodified' => 1765100000,
]);
$DB->seed('local_tm_cert_mig_map', [
    'entitytype' => 'user', 'naturalkey' => 'alice_a', 'sourceid' => 500, 'targetid' => 3,
    'lastexporttime' => 1765400000, 'lastrecordtime' => 1765100000, 'contenthash' => 'abc', 'lastimportid' => 1, 'timemodified' => 1765400000,
]);
$prevStale = preview_engine::build_preview(['export_time' => 1765300000], $loadedData);
assert_eq(1, $prevStale['summary']['users']['stale_skip'], 'T19 stale package classified as stale_skip');

// Username vs email pointing to 2 different users -> conflict
$DB = init_site_b_db();
$DB->seed('user', ['id' => 10, 'username' => 'alice_a', 'email' => 'other1@site-b.test', 'mnethostid' => 1, 'firstname' => 'A', 'lastname' => '1', 'institution' => '', 'department' => '', 'phone1' => '', 'phone2' => '', 'deleted' => 0, 'suspended' => 0, 'timemodified' => 1]);
$DB->seed('user', ['id' => 11, 'username' => 'other_u', 'email' => 'alice@site-a.test', 'mnethostid' => 1, 'firstname' => 'A', 'lastname' => '2', 'institution' => '', 'department' => '', 'phone1' => '', 'phone2' => '', 'deleted' => 0, 'suspended' => 0, 'timemodified' => 1]);
$prevUserConf = preview_engine::build_preview($manifest, $loadedData);
assert_eq(1, $prevUserConf['summary']['users']['conflict'], 'username vs email pointing to 2 different users classified as conflict');

// Candidate ID mismatch on existing Site B user -> conflict
$DB = init_site_b_db();
$DB->seed('user', ['id' => 10, 'username' => 'alice_a', 'email' => 'alice@site-a.test', 'mnethostid' => 1, 'firstname' => 'Alice', 'lastname' => 'Lin', 'institution' => 'TM', 'department' => 'Cert', 'phone1' => '0911000111', 'phone2' => '', 'deleted' => 0, 'suspended' => 0, 'timemodified' => 1]);
$DB->seed('local_tm_cert_candidates', ['userid' => 10, 'candidateid' => 'EXISTING-CAND-999']);
$prevCandConf = preview_engine::build_preview($manifest, $loadedData);
assert_eq(1, $prevCandConf['summary']['candidates']['conflict'], 'candidateid mismatch on existing Site B user classified as conflict');

// Quiz structure mismatch -> quiz invalid & attempt conflict
$DB = init_site_b_db();
$badQuizData = $loadedData;
$badQuizData['site_context']['quizzes'][0]['slots'][0]['version'] = 'v999_mismatch';
$prevQuizConf = preview_engine::build_preview($manifest, $badQuizData);
assert_eq(false, $prevQuizConf['context_match']['quiz_valid'][31], 'quiz structure mismatch marks quiz_valid = false');
assert_eq(1, $prevQuizConf['summary']['quiz_attempts']['conflict'], 'quiz structure mismatch classifies quiz_attempt as conflict');

// --- Suite E: Importer (Groups 1-5) & Rollback ---
echo "\n[E] Importer (Groups 1-5) & Rollback\n";
$DB = init_site_b_db();
$aiccBefore = serialize([
    $DB->tables['local_tm_cert_niduniq'],
    $DB->tables['local_tm_cert_nidaudit'],
    $DB->tables['local_tm_cert_acctqlog'],
]);
$res = importer::execute_import($validZip, 2);
if ($res['status'] !== 'completed') {
    echo "  [DEBUG] execute_import status={$res['status']} errors=" . json_encode($res['errors']) . "\n";
}
assert_true($res['ok'] === true && $res['status'] === 'completed', 'full valid import completes with status=completed');
$impId = (int)$res['importid'];
$impRec = $DB->get_record('local_tm_cert_mig_imp', ['id' => $impId]);
assert_true(!empty($impRec->archivepath) && !empty($impRec->backuppath), 'mig_imp records archivepath and backuppath');
assert_true($DB->count_records('local_tm_cert_mig_trk', ['importid' => $impId]) > 15, 'mig_trk populated with tracked rows');
assert_true($DB->count_records('local_tm_cert_mig_map', ['lastimportid' => $impId]) >= 5, 'mig_map populated with natural keys');

$alice = $DB->get_record('user', ['username' => 'alice_a']);
assert_true($alice !== false && $alice->password === '$2y$10$preservedhashalice0000000000000000000000000000000' && $alice->auth === 'manual', 'imported user preserves password hash and auth');
assert_eq(2, $DB->count_records('role_assignments'), 'role_assignments created');
assert_eq(1, $DB->count_records('user_enrolments'), 'user_enrolments created');
assert_eq(1, $DB->count_records('local_tm_cert_candidates'), 'candidate created');
assert_eq(1, $DB->count_records('local_tm_cert_venues'), 'venue created');
assert_eq(1, $DB->count_records('local_tm_cert_instlvl'), 'instlvl created');
assert_eq(1, $DB->count_records('local_tm_cert_instrcert'), 'instrcert created');
assert_eq(1, $DB->count_records('local_tm_cert_assess_comp'), 'assess_comp created');
assert_eq(1, $DB->count_records('local_tm_cert_sessions'), 'session created');
assert_eq(1, $DB->count_records('local_tm_cert_enrols'), 'enrol created');
assert_eq(1, $DB->count_records('local_tm_cert_rollcall'), 'rollcall created');
assert_eq(1, $DB->count_records('local_tm_cert_assess_res'), 'assess_res created');
assert_eq(1, $DB->count_records('local_tm_cert_apps'), 'app created');
assert_eq(1, $DB->count_records('local_tm_cert_app_learners'), 'app_learner created');
assert_eq(1, $DB->count_records('question_usages'), 'question_usage created');
assert_eq(1, $DB->count_records('quiz_attempts'), 'quiz_attempt created');
assert_eq(1, $DB->count_records('question_attempts'), 'question_attempt created');
assert_eq(2, $DB->count_records('question_attempt_steps'), 'question_attempt_steps created');

$orderData = $DB->get_record('question_attempt_step_data', ['name' => '_order']);
assert_eq('801,802', $orderData ? (string)$orderData->value : '', 'step_data _order answer IDs translated (81,82 -> 801,802)');
assert_eq(1, $MOCK_FS->count(), 'File API stored_file attachment created');
assert_eq(1, $DB->count_records('quiz_grades'), 'quiz_grade created');
assert_eq(1, $DB->count_records('grade_grades'), 'grade_grade created');
assert_eq(1, $DB->count_records('attendance_sessions'), 'attendance_session created');
$attLog = $DB->get_record('attendance_log', ['studentid' => (int)$alice->id]);
assert_eq(901, $attLog ? (int)$attLog->statusid : 0, 'attendance_log statusid translated (91 -> 901)');
$ccIssue = $DB->get_record('customcert_issues', ['userid' => (int)$alice->id]);
assert_true($ccIssue && $ccIssue->code === 'CERT-CODE-ALICE-01' && (int)$ccIssue->timecreated === 1765003000, 'customcert_issue preserves code and timecreated');

$aiccAfter = serialize([
    $DB->tables['local_tm_cert_niduniq'],
    $DB->tables['local_tm_cert_nidaudit'],
    $DB->tables['local_tm_cert_acctqlog'],
]);
assert_eq($aiccBefore, $aiccAfter, 'AICC protected tables remain 100% untouched');

// T14a Backend conflict gate blocks pre-existing customcert_issues.code conflict up-front with ZERO DB writes
$DB = init_site_b_db();
// Seed colliding certificate code belonging to another user (admin #2)
$DB->seed('customcert_issues', ['customcertid' => 501, 'userid' => 2, 'code' => 'CERT-CODE-ALICE-01', 'timecreated' => 1760000000]);
$t14aCode = '';
try {
    importer::execute_import($validZip, 2);
} catch (\moodle_exception $e) {
    $t14aCode = (string)$e->errorcode;
}
assert_eq('mig_imp_err_conflicts_blocked', $t14aCode, 'T14a pre-existing customcert_issues.code conflict blocked up-front by mig_imp_err_conflicts_blocked');
assert_eq(0, $DB->count_records('local_tm_cert_mig_imp'), 'T14a zero mig_imp rows created when blocked up-front');
assert_eq(0, $DB->count_records('local_tm_cert_sessions'), 'T14a zero sessions written when blocked up-front');
assert_eq(0, $DB->count_records('quiz_attempts'), 'T14a zero quiz_attempts written when blocked up-front');
assert_eq(1, $DB->count_records('user'), 'T14a zero new users written when blocked up-front');

// T14b Unexpected runtime exception during Group 5 rolls back Group 5 cleanly while other groups commit
$DB = init_site_b_db();
$DB->throwOnInsertOnce['customcert_issues'] = new \RuntimeException('Simulated Group 5 DB failure on customcert_issues');
$resPartial = importer::execute_import($validZip, 2);
assert_eq('partial', $resPartial['status'], 'T14b Group 5 runtime failure marks batch status=partial');
assert_eq(0, $DB->count_records('quiz_attempts'), 'T14b failed learner-course group rolled back quiz_attempts (0 partial rows)');
assert_eq(0, $DB->count_records('question_usages'), 'T14b failed learner-course group rolled back question_usages');
assert_eq(0, $MOCK_FS->count(), 'T14b failed learner-course group deleted created stored_file');
assert_true($DB->count_records('local_tm_cert_sessions') === 1, 'T14b other groups (sessions) still committed cleanly');

// T15 Pre-import backup failure -> status=failed, ZERO business DB writes
$DB = init_site_b_db();
$backupsDir = archive_store::base_dir() . DIRECTORY_SEPARATOR . 'backups';
// Remove backups dir and place a regular file at that path so mkdir/write fails reliably on Windows & Linux.
if (is_dir($backupsDir)) {
    foreach (scandir($backupsDir) as $f) {
        if ($f !== '.' && $f !== '..') {
            @unlink($backupsDir . DIRECTORY_SEPARATOR . $f);
        }
    }
    @rmdir($backupsDir);
}
file_put_contents($backupsDir, 'blocker-file');
$t15Threw = false;
try {
    importer::execute_import($validZip, 2);
} catch (\Throwable $e) {
    $t15Threw = true;
}
@unlink($backupsDir);
assert_true($t15Threw, 'T15 pre-import backup failure throws exception and aborts');
$failedImp = $DB->get_record('local_tm_cert_mig_imp', ['status' => 'failed']);
assert_true($failedImp !== false, 'T15 marks mig_imp batch status=failed');
assert_eq(0, $DB->count_records('local_tm_cert_venues'), 'T15 zero business DB writes (venues=0)');
assert_eq(1, $DB->count_records('user'), 'T15 zero business DB writes (only pre-existing admin user)');

// --- Suite F: Safe Batch Restorer ---
echo "\n[F] Safe Batch Restorer\n";
$DB = init_site_b_db();
// Pre-seed a venue that will be UPDATED by the import so we test both insert-delete and update-revert.
$origVenueId = $DB->seed('local_tm_cert_venues', [
    'certlevel' => 'basic', 'venuecode' => 'TPE01', 'name' => 'Original Taipei Hall',
    'address' => 'Old Addr', 'capacity' => 10, 'active' => 1, 'timemodified' => 1765000000,
]);
$resF = importer::execute_import($validZip, 2);
$impF = (int)$resF['importid'];
assert_eq('Taipei Hall', $DB->get_record('local_tm_cert_venues', ['id' => $origVenueId])->name, 'setup: venue updated by import');

// T16 Safe restore
$safety1 = restorer::check_restore_safety($impF);
assert_true($safety1['safe'] === true, 'T16 check_restore_safety returns safe=true');
$restRes = restorer::restore_batch($impF, 2);
assert_true($restRes['ok'] === true && $restRes['deleted'] > 0 && $restRes['reverted'] >= 1 && $restRes['files_deleted'] === 1, 'T16 restore_batch deletes inserts, reverts updates, deletes files');
assert_eq('Original Taipei Hall', $DB->get_record('local_tm_cert_venues', ['id' => $origVenueId])->name, 'T16 updated venue reverted to beforejson');
assert_eq(false, $DB->get_record('user', ['username' => 'alice_a']), 'T16 inserted user deleted');
assert_eq(0, $MOCK_FS->count(), 'T16 created stored_file deleted');
assert_eq(0, $DB->count_records('local_tm_cert_mig_map', ['lastimportid' => $impF]), 'T16 mig_map entries for batch removed');
assert_eq('restored', $DB->get_record('local_tm_cert_mig_imp', ['id' => $impF])->restorestatus, 'T16 mig_imp restorestatus=restored');

// T24 Post-import edit detection
$DB = init_site_b_db();
$resT24 = importer::execute_import($validZip, 2);
$impT24 = (int)$resT24['importid'];
$aliceT24 = $DB->get_record('user', ['username' => 'alice_a']);
$DB->set_field('user', 'firstname', 'AliceEditedAfterImport', ['id' => (int)$aliceT24->id]);
$safetyT24 = restorer::check_restore_safety($impT24);
assert_true($safetyT24['safe'] === false && !empty($safetyT24['blockers']), 'T24 post-import edit causes check_restore_safety safe=false');
$t24Code = '';
try {
    restorer::restore_batch($impT24, 2);
} catch (\moodle_exception $e) {
    $t24Code = (string)$e->errorcode;
}
assert_eq('mig_imp_err_restore_unsafe', $t24Code, 'T24 restore_batch throws mig_imp_err_restore_unsafe');
assert_eq('none', $DB->get_record('local_tm_cert_mig_imp', ['id' => $impT24])->restorestatus, 'T24 zero DB changes on blocked restore');

// Later-batch overlap detection
$DB = init_site_b_db();
$resB1 = importer::execute_import($validZip, 2);
$impB1 = (int)$resB1['importid'];
$aliceB1 = $DB->get_record('user', ['username' => 'alice_a']);
// Simulate a later non-restored batch touching the same user record
$impB2 = $DB->seed('local_tm_cert_mig_imp', [
    'packageid' => 'pkg_b2', 'status' => 'completed', 'restorestatus' => 'none', 'timecreated' => time(),
]);
$DB->seed('local_tm_cert_mig_trk', [
    'importid' => $impB2, 'groupkey' => 'g1', 'tablename' => 'user', 'recordid' => (int)$aliceB1->id,
    'action' => 'update', 'beforejson' => '{}', 'afterhash' => importer::row_hash((array)$aliceB1), 'timecreated' => time(),
]);
$safetyOverlap = restorer::check_restore_safety($impB1);
assert_true($safetyOverlap['safe'] === false, 'later-batch overlap blocks restore of earlier batch');

// Subsequent dependent record detection (local_tm_cert_niduniq for newly imported user)
$DB = init_site_b_db();
$resDep = importer::execute_import($validZip, 2);
$impDep = (int)$resDep['importid'];
$aliceDep = $DB->get_record('user', ['username' => 'alice_a']);
$DB->seed('local_tm_cert_niduniq', ['userid' => (int)$aliceDep->id, 'nidhash' => 'new_aicc_dep']);
$safetyDep = restorer::check_restore_safety($impDep);
assert_true($safetyDep['safe'] === false, 'subsequent dependent local_tm_cert_niduniq record blocks restore');

// =========================================================================
// 4. Final Summary
// =========================================================================
echo "\n========================================\n";
echo "TOTAL PASSED: {$passed}, FAILED: {$failed}\n";
echo "========================================\n";
exit($failed > 0 ? 1 : 0);
