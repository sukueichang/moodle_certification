<?php
/**
 * Local QA CLI for student-search score display and copy.
 * Bootstraps the local QA Moodle. Not a production tool.
 */

define('CLI_SCRIPT', true);
require('D:/aicc-moodle-qa/moodle/config.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/student_search_service.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/assessment_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/session_manager.php');
require_once($CFG->dirroot . '/local/tm_certification/classes/enrolment_manager.php');

use local_tm_certification\enrolment_manager;
use local_tm_certification\session_manager;
use local_tm_certification\student_search_service;

$fail = 0;
$pass = 0;
function qa_assert($ok, $label) {
    global $fail, $pass;
    if ($ok) {
        $pass++;
        echo "PASS  $label\n";
    } else {
        $fail++;
        echo "FAIL  $label\n";
    }
}

$pluginversion = get_config('local_tm_certification', 'version');
qa_assert((string)$pluginversion === '2026122801', 'QA plugin version is 2026122801');

$instructor = $DB->get_record('user', ['username' => 'qa_inst_a', 'deleted' => 0], 'id', MUST_EXIST);
$cases = [
    '115001' => $DB->get_record('user', ['username' => '115001', 'deleted' => 0], 'id', MUST_EXIST),
    '115003' => $DB->get_record('user', ['username' => '115003', 'deleted' => 0], 'id', MUST_EXIST),
    '115021' => $DB->get_record('user', ['username' => '115021', 'deleted' => 0], 'id', MUST_EXIST),
    '115025' => $DB->get_record('user', ['username' => '115025', 'deleted' => 0], 'id', MUST_EXIST),
    'qa_stu_other' => $DB->get_record('user', ['username' => 'qa_stu_other', 'deleted' => 0], 'id', MUST_EXIST),
];

qa_assert(student_search_service::written_applies(session_manager::LEVEL_BASIC), 'basic has written exam');
echo "INFO  intermediate written_applies=" . (student_search_service::written_applies(session_manager::LEVEL_INTERMEDIATE) ? 'yes' : 'no') . "\n";
qa_assert(!student_search_service::written_applies(session_manager::LEVEL_ADVANCED), 'advanced has no written exam');
qa_assert(student_search_service::practical_applies(session_manager::LEVEL_ADVANCED), 'advanced has practical assessment');

foreach ($cases as $label => $user) {
    $detail = student_search_service::detail((int)$user->id, (int)$instructor->id);
    qa_assert(is_array($detail), "$label detail is readable");
    if (!$detail) {
        continue;
    }
    echo "INFO  $label levels=" . json_encode($detail['levels'], JSON_UNESCAPED_UNICODE) . "\n";
    foreach ($detail['history'] as $item) {
        echo "INFO  $label history level={$item['level']} source={$item['source']} written="
            . var_export($item['writtenscore'], true)
            . " practical=" . json_encode($item['practical'])
            . " final={$item['final']}\n";
    }
}

$passed = student_search_service::detail((int)$cases['115001']->id, (int)$instructor->id);
qa_assert(($passed['levels'][session_manager::LEVEL_BASIC]['status'] ?? '') === student_search_service::STATUS_PASSED,
    '115001 basic qualification remains passed');

$none = student_search_service::level_snapshot((int)$cases['qa_stu_other']->id, session_manager::LEVEL_BASIC);
qa_assert($none['status'] === student_search_service::STATUS_NONE, 'qa_stu_other basic remains no record');

$enrol = $DB->get_record_sql(
    "SELECT e.id
       FROM {local_tm_cert_enrols} e
       JOIN {local_tm_cert_sessions} s ON s.id = e.sessionid
      WHERE e.userid = :userid
        AND s.certlevel = :level
        AND e.status <> :cancelled
   ORDER BY s.starttime DESC, e.id DESC",
    [
        'userid' => (int)$cases['115003']->id,
        'level' => session_manager::LEVEL_BASIC,
        'cancelled' => enrolment_manager::ENROL_CANCELLED,
    ],
    IGNORE_MULTIPLE
);
qa_assert(!empty($enrol), '115003 still has a basic enrolment for roster regression');
if ($enrol) {
    $beforestatus = $DB->get_field('local_tm_cert_sessions', 'status', [
        'id' => $DB->get_field('local_tm_cert_enrols', 'sessionid', ['id' => $enrol->id]),
    ]);
    student_search_service::detail((int)$cases['115003']->id, (int)$instructor->id);
    $afterstatus = $DB->get_field('local_tm_cert_sessions', 'status', [
        'id' => $DB->get_field('local_tm_cert_enrols', 'sessionid', ['id' => $enrol->id]),
    ]);
    qa_assert((string)$beforestatus === (string)$afterstatus, 'search detail does not rewrite session status');
}

$search = student_search_service::search([
    'q' => '115001',
    'school' => '',
    'passed' => '',
    'scope' => student_search_service::SCOPE_ALL,
], (int)$instructor->id, 0, student_search_service::PERPAGE);
qa_assert((int)$search['total'] === 1, 'search by candidate id still returns one student');

$zh = get_string_manager()->get_list_of_translations();
$stringman = get_string_manager();
qa_assert($stringman->get_string('student_search_intro', 'local_tm_certification', null, 'zh_tw') === '查詢學員的檢定資格與成績。',
    'zh_tw intro string loads');
qa_assert($stringman->get_string('student_search_no_score', 'local_tm_certification', null, 'zh_tw') === '尚無成績',
    'zh_tw no-score string loads');
qa_assert($stringman->get_string('student_search_final', 'local_tm_certification', null, 'zh_tw') === '檢定結果',
    'zh_tw result column loads');
qa_assert($stringman->get_string('student_search_intro', 'local_tm_certification', null, 'en') === 'Look up student qualifications and scores.',
    'en intro string loads');
qa_assert($stringman->get_string('student_search_no_score', 'local_tm_certification', null, 'en') === 'No score yet',
    'en no-score string loads');
qa_assert($stringman->get_string('student_search_final', 'local_tm_certification', null, 'en') === 'Certification result',
    'en result column loads');

echo "\nPASS=$pass FAIL=$fail\n";
exit($fail > 0 ? 1 : 0);
