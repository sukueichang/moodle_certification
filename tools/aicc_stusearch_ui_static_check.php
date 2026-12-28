<?php
/**
 * Static checks for student-search score display, copy, and UI copy guidelines.
 *
 * Run: php tools/aicc_stusearch_ui_static_check.php
 */

$root = dirname(__DIR__);
$plugin = $root . '/local_tm_certification';
$fail = 0;
$pass = 0;

function ui_assert($ok, $label) {
    global $fail, $pass;
    if ($ok) {
        $pass++;
        echo "PASS  $label\n";
    } else {
        $fail++;
        echo "FAIL  $label\n";
    }
}

$page = file_get_contents($plugin . '/student_search.php');
$service = file_get_contents($plugin . '/classes/student_search_service.php');
$css = file_get_contents($plugin . '/styles/ops_pages.css');
$version = file_get_contents($plugin . '/version.php');
$upgrade = file_get_contents($plugin . '/db/upgrade.php');
$agents = file_get_contents($root . '/AGENTS.md');
$rule = file_get_contents($root . '/.cursor/rules/aicc-ui-copy.mdc');
$guide = file_get_contents($root . '/docs/aicc/UI_COPY_GUIDELINES.md');
$workflow = file_get_contents($root . '/docs/DEV_WORKFLOW.md');
$rd = file_get_contents($root . '/docs/RD_DEVELOPMENT_WORKFLOW.md');

ui_assert(strpos($page, 'student_search_qual_note') === false, 'search page no longer shows qualification note');
ui_assert(strpos($page, 'student_search_history_note') === false, 'search page no longer shows history attribution note');
ui_assert(strpos($page, 'student_search_no_score') !== false, 'missing scores use the no-score string');
ui_assert(strpos($page, 'student_search_practical_html') !== false, 'practical column uses dedicated display helper');
ui_assert(strpos($page, 'local_tm_certification_student_search_practical_html($item[\'practical\']') !== false,
    'history practical column no longer uses the qualification status helper');
ui_assert(strpos($page, 'student_search_status_inprogress') !== false,
    'qualification and final result can still show in progress');
$practicalstart = strpos($page, 'function local_tm_certification_student_search_practical_html');
$practicalend = strpos($page, 'function local_tm_certification_student_search_level_cell');
$practicalfn = ($practicalstart !== false && $practicalend !== false && $practicalend > $practicalstart)
    ? substr($page, $practicalstart, $practicalend - $practicalstart)
    : '';
ui_assert($practicalfn !== '' && strpos($practicalfn, 'STATUS_INPROGRESS') === false
    && strpos($practicalfn, 'student_search_noscore_html') !== false,
    'practical helper shows no score yet instead of in progress');
ui_assert(strpos($service, 'function written_applies') !== false, 'written applicability helper exists');
ui_assert(strpos($service, 'function practical_applies') !== false, 'practical applicability helper exists');
ui_assert(strpos($service, 'evaluate_overall') === false, 'search still does not call evaluate_overall');
ui_assert(strpos($css, '.aicc-stu-noscore') !== false, 'gray no-score style exists');
ui_assert(strpos($version, '2026122801') !== false, 'plugin version is 2026122801');
ui_assert(strpos($upgrade, '2026122801') !== false, 'upgrade savepoint 2026122801 exists');

$zh = file_get_contents($plugin . '/lang/zh_tw/local_tm_certification.php');
$en = file_get_contents($plugin . '/lang/en/local_tm_certification.php');
$cn = file_get_contents($plugin . '/lang/zh_cn/local_tm_certification.php');

ui_assert(strpos($zh, "\$string['student_search_intro'] = '查詢學員的檢定資格與成績。'") !== false, 'zh_tw intro updated');
ui_assert(strpos($zh, "\$string['student_search_latest_written'] = '筆試成績'") !== false, 'zh_tw written column is 筆試成績');
ui_assert(strpos($zh, "\$string['student_search_final'] = '檢定結果'") !== false, 'zh_tw final column is 檢定結果');
ui_assert(strpos($zh, "\$string['student_search_result_one'] = '共 1 位學員'") !== false, 'zh_tw singular count uses 位學員');
ui_assert(strpos($zh, "\$string['student_search_result_count'] = '共 {\$a} 位學員'") !== false, 'zh_tw plural count uses 位學員');
ui_assert(strpos($zh, "\$string['student_search_no_score'] = '尚無成績'") !== false, 'zh_tw no-score text exists');
ui_assert(strpos($zh, 'student_search_qual_note') === false, 'zh_tw qualification note removed');
ui_assert(strpos($zh, 'student_search_history_note') === false, 'zh_tw history note removed');
ui_assert(strpos($zh, '目前筆試成績') === false, 'zh_tw no longer uses 目前筆試成績');
ui_assert(strpos($zh, '最終檢定結果') === false, 'zh_tw no longer uses 最終檢定結果');

ui_assert(strpos($en, "\$string['student_search_intro'] = 'Look up student qualifications and scores.'") !== false, 'en intro updated');
ui_assert(strpos($en, "\$string['student_search_latest_written'] = 'Written score'") !== false, 'en written column is Written score');
ui_assert(strpos($en, "\$string['student_search_final'] = 'Certification result'") !== false, 'en final column is Certification result');
ui_assert(strpos($en, "\$string['student_search_no_score'] = 'No score yet'") !== false, 'en no-score text exists');
ui_assert(strpos($en, 'student_search_qual_note') === false, 'en qualification note removed');
ui_assert(strpos($en, 'student_search_history_note') === false, 'en history note removed');
ui_assert(strpos($en, 'Current written score') === false, 'en no longer uses Current written score');
ui_assert(strpos($en, 'Final result') === false, 'en no longer uses Final result');

ui_assert(strpos($cn, "\$string['student_search_intro'] = '查询学员的检定资格与成绩。'") !== false, 'zh_cn intro updated');
ui_assert(strpos($cn, "\$string['student_search_no_score'] = '尚无成绩'") !== false, 'zh_cn no-score text exists');
ui_assert(strpos($cn, 'student_search_qual_note') === false, 'zh_cn qualification note removed');
ui_assert(strpos($cn, 'student_search_history_note') === false, 'zh_cn history note removed');

ui_assert(strpos($guide, '只告知使用者需要知道的資訊') !== false, 'authoritative copy guideline exists');
ui_assert(strpos($guide, '技術性說明') !== false, 'guideline covers technical leakage');
ui_assert(strpos($rule, 'alwaysApply: true') !== false, 'Cursor UI copy rule is always applied');
ui_assert(strpos($rule, 'docs/aicc/UI_COPY_GUIDELINES.md') !== false, 'Cursor rule cites the authoritative guideline');
ui_assert(strpos($agents, 'docs/aicc/UI_COPY_GUIDELINES.md') !== false, 'AGENTS.md cites the guideline');
ui_assert(strpos($workflow, 'UI_COPY_GUIDELINES.md') !== false, 'DEV_WORKFLOW cites the guideline');
ui_assert(strpos($rd, '文案自然度') !== false, 'RD workflow requires copy review checks');

echo "\nPASS=$pass FAIL=$fail\n";
exit($fail > 0 ? 1 : 0);
