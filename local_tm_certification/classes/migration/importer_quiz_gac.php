<?php
/**
 * Group 5 (per-learner-course) atomic importer helper for Site B Certification
 * Data Migration Importer (MIGRATION_CONTRACT_V1 v1.0.0).
 *
 * Imports quiz attempts, Moodle Question Engine records, File API response_*
 * attachments, quiz grades, grade_grades, attendance_sessions/attendance_log,
 * and customcert_issues inside one delegated transaction per (learner, course).
 *
 * Strictly read-only with respect to course, course_modules, quiz, question,
 * customcert_templates, and all AICC protected tables/fields/configs.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\migration;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/package_validator.php');
require_once(__DIR__ . '/preview_engine.php');

class importer_quiz_gac {

    /**
     * Import Group 5 records atomically per (source_userid, source_courseid).
     *
     * @param array $ctx Execution context from importer::execute_import()
     * @return array{counts:array,summary:array,errors:array}
     */
    public static function import_learner_course_groups(array $ctx): array {
        global $DB;

        $dbman = $DB->get_manager();
        $importid = isset($ctx['importid']) ? (int)$ctx['importid'] : 0;
        $zippath = isset($ctx['zippath']) ? (string)$ctx['zippath'] : '';
        $exporttime = isset($ctx['exporttime']) ? (int)$ctx['exporttime'] : 0;
        $data = isset($ctx['data']) && is_array($ctx['data']) ? $ctx['data'] : [];
        $ctxmatch = isset($ctx['ctxmatch']) && is_array($ctx['ctxmatch']) ? $ctx['ctxmatch'] : [];
        $useridmap = isset($ctx['useridmap']) && is_array($ctx['useridmap']) ? $ctx['useridmap'] : [];
        $userkeymap = isset($ctx['userkeymap']) && is_array($ctx['userkeymap']) ? $ctx['userkeymap'] : [];
        $attsessidmap = isset($ctx['attsessidmap']) && is_array($ctx['attsessidmap']) ? $ctx['attsessidmap'] : [];
        $authgiids = isset($ctx['authorized_skip_grade_item_ids']) && is_array($ctx['authorized_skip_grade_item_ids'])
            ? array_map('intval', $ctx['authorized_skip_grade_item_ids'])
            : [];
        $authreason = isset($ctx['authorized_skip_reason']) ? (string)$ctx['authorized_skip_reason'] : '';
        $packageid = isset($ctx['package_id']) ? (string)$ctx['package_id'] : '';
        $actorid = isset($ctx['actorid']) ? (int)$ctx['actorid'] : 0;

        $counts = self::empty_counter();
        $entities = [
            'quiz_attempts',
            'quiz_grades',
            'grade_grades',
            'attendance_sessions',
            'attendance_log',
            'customcert_issues',
            'attachments',
        ];
        $summary = [];
        foreach ($entities as $ent) {
            $summary[$ent] = self::empty_counter();
        }
        $errors = [];
        $authskippedall = [];

        $sitecontext = isset($data['site_context']) && is_array($data['site_context']) ? $data['site_context'] : [];
        $quizpkg = isset($data['quiz_attempts']) && is_array($data['quiz_attempts']) ? $data['quiz_attempts'] : [];
        $gacpkg = isset($data['grades_attendance_certs']) && is_array($data['grades_attendance_certs']) ? $data['grades_attendance_certs'] : [];
        $attachpkg = isset($data['attachments_index']) && is_array($data['attachments_index']) ? $data['attachments_index'] : [];

        // 1. Index source lookups from site_context & payload arrays.
        $quiztocourse = [];
        $quiztocmid = [];
        $srcquizzes = isset($sitecontext['quizzes']) && is_array($sitecontext['quizzes']) ? $sitecontext['quizzes'] : [];
        foreach ($srcquizzes as $sq) {
            $sqid = isset($sq['id']) ? (int)$sq['id'] : 0;
            if ($sqid > 0) {
                $quiztocourse[$sqid] = isset($sq['courseid']) ? (int)$sq['courseid'] : 0;
                $quiztocmid[$sqid] = isset($sq['cmid']) ? (int)$sq['cmid'] : 0;
            }
        }

        $gitocourse = [];
        $gimeta = [];
        $srcgis = isset($sitecontext['grade_items']) && is_array($sitecontext['grade_items']) ? $sitecontext['grade_items'] : [];
        foreach ($srcgis as $sgi) {
            $sgiid = isset($sgi['id']) ? (int)$sgi['id'] : 0;
            if ($sgiid > 0) {
                $gitocourse[$sgiid] = isset($sgi['courseid']) ? (int)$sgi['courseid'] : 0;
                $gimeta[$sgiid] = [
                    'itemname' => isset($sgi['itemname']) ? (string)$sgi['itemname'] : '',
                    'itemmodule' => isset($sgi['itemmodule']) ? (string)$sgi['itemmodule'] : '',
                ];
            }
        }

        $atttocourse = [];
        $srcatts = isset($sitecontext['attendance']) && is_array($sitecontext['attendance']) ? $sitecontext['attendance'] : [];
        foreach ($srcatts as $sa) {
            $said = isset($sa['id']) ? (int)$sa['id'] : 0;
            if ($said > 0) {
                $atttocourse[$said] = isset($sa['courseid']) ? (int)$sa['courseid'] : 0;
            }
        }

        $certtocourse = [];
        $srccerts = isset($sitecontext['customcert']) && is_array($sitecontext['customcert']) ? $sitecontext['customcert'] : [];
        foreach ($srccerts as $scc) {
            $sccid = isset($scc['id']) ? (int)$scc['id'] : 0;
            if ($sccid > 0) {
                $certtocourse[$sccid] = isset($scc['courseid']) ? (int)$scc['courseid'] : 0;
            }
        }

        $usagesbyid = [];
        $srcusages = isset($quizpkg['question_usages']) && is_array($quizpkg['question_usages']) ? $quizpkg['question_usages'] : [];
        foreach ($srcusages as $u) {
            $uid = isset($u['id']) ? (int)$u['id'] : 0;
            if ($uid > 0) {
                $usagesbyid[$uid] = $u;
            }
        }

        $qasbyusage = [];
        $srcqatts = isset($quizpkg['question_attempts']) && is_array($quizpkg['question_attempts']) ? $quizpkg['question_attempts'] : [];
        foreach ($srcqatts as $qatt) {
            $qubaid = isset($qatt['questionusageid']) ? (int)$qatt['questionusageid'] : 0;
            if ($qubaid > 0) {
                if (!isset($qasbyusage[$qubaid])) {
                    $qasbyusage[$qubaid] = [];
                }
                $qasbyusage[$qubaid][] = $qatt;
            }
        }

        $stepsbyqa = [];
        $srcsteps = isset($quizpkg['question_attempt_steps']) && is_array($quizpkg['question_attempt_steps'])
            ? $quizpkg['question_attempt_steps']
            : [];
        foreach ($srcsteps as $st) {
            $qaid = isset($st['questionattemptid']) ? (int)$st['questionattemptid'] : 0;
            if ($qaid > 0) {
                if (!isset($stepsbyqa[$qaid])) {
                    $stepsbyqa[$qaid] = [];
                }
                $stepsbyqa[$qaid][] = $st;
            }
        }
        foreach ($stepsbyqa as $qaid => $stlist) {
            usort($stlist, function ($a, $b) {
                $sa = isset($a['sequencenumber']) ? (int)$a['sequencenumber'] : 0;
                $sb = isset($b['sequencenumber']) ? (int)$b['sequencenumber'] : 0;
                if ($sa === $sb) {
                    return 0;
                }
                return ($sa < $sb) ? -1 : 1;
            });
            $stepsbyqa[$qaid] = $stlist;
        }

        $databystep = [];
        $srcstepdata = isset($quizpkg['question_attempt_step_data']) && is_array($quizpkg['question_attempt_step_data'])
            ? $quizpkg['question_attempt_step_data']
            : [];
        foreach ($srcstepdata as $sd) {
            $stid = isset($sd['attemptstepid']) ? (int)$sd['attemptstepid'] : 0;
            if ($stid > 0) {
                if (!isset($databystep[$stid])) {
                    $databystep[$stid] = [];
                }
                $databystep[$stid][] = $sd;
            }
        }

        $attsbystep = [];
        $srcattach = isset($attachpkg['attachments']) && is_array($attachpkg['attachments']) ? $attachpkg['attachments'] : [];
        foreach ($srcattach as $att) {
            $stid = isset($att['itemid']) ? (int)$att['itemid'] : 0;
            if ($stid > 0) {
                if (!isset($attsbystep[$stid])) {
                    $attsbystep[$stid] = [];
                }
                $attsbystep[$stid][] = $att;
            }
        }

        $attsessbyid = [];
        $srcattsess = isset($gacpkg['attendance_sessions']) && is_array($gacpkg['attendance_sessions'])
            ? $gacpkg['attendance_sessions']
            : [];
        foreach ($srcattsess as $as) {
            $asid = isset($as['id']) ? (int)$as['id'] : 0;
            if ($asid > 0) {
                $attsessbyid[$asid] = $as;
            }
        }

        // 2. Group all records by "{srcuserid}:{srccourseid}".
        $groups = [];
        $ensuregroup = function (int $suid, int $scid) use (&$groups) {
            $key = $suid . ':' . $scid;
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'srcuserid' => $suid,
                    'srccourseid' => $scid,
                    'quiz_attempts' => [],
                    'quiz_grades' => [],
                    'grade_grades' => [],
                    'attendance_log' => [],
                    'customcert_issues' => [],
                ];
            }
            return $key;
        };

        $srcqas = isset($quizpkg['quiz_attempts']) && is_array($quizpkg['quiz_attempts']) ? $quizpkg['quiz_attempts'] : [];
        foreach ($srcqas as $qa) {
            $suid = isset($qa['userid']) ? (int)$qa['userid'] : 0;
            $sqid = isset($qa['quiz']) ? (int)$qa['quiz'] : 0;
            $scid = isset($quiztocourse[$sqid]) ? (int)$quiztocourse[$sqid] : 0;
            $k = $ensuregroup($suid, $scid);
            $groups[$k]['quiz_attempts'][] = $qa;
        }

        $srcqgs = isset($quizpkg['quiz_grades']) && is_array($quizpkg['quiz_grades']) ? $quizpkg['quiz_grades'] : [];
        foreach ($srcqgs as $qg) {
            $suid = isset($qg['userid']) ? (int)$qg['userid'] : 0;
            $sqid = isset($qg['quiz']) ? (int)$qg['quiz'] : 0;
            $scid = isset($quiztocourse[$sqid]) ? (int)$quiztocourse[$sqid] : 0;
            $k = $ensuregroup($suid, $scid);
            $groups[$k]['quiz_grades'][] = $qg;
        }

        $srcggs = isset($gacpkg['grade_grades']) && is_array($gacpkg['grade_grades']) ? $gacpkg['grade_grades'] : [];
        foreach ($srcggs as $gg) {
            $suid = isset($gg['userid']) ? (int)$gg['userid'] : 0;
            $sgiid = isset($gg['itemid']) ? (int)$gg['itemid'] : 0;
            $scid = isset($gitocourse[$sgiid]) ? (int)$gitocourse[$sgiid] : 0;
            $k = $ensuregroup($suid, $scid);
            $groups[$k]['grade_grades'][] = $gg;
        }

        $srcattlogs = isset($gacpkg['attendance_log']) && is_array($gacpkg['attendance_log']) ? $gacpkg['attendance_log'] : [];
        foreach ($srcattlogs as $al) {
            $suid = isset($al['studentid']) ? (int)$al['studentid'] : 0;
            $sasid = isset($al['sessionid']) ? (int)$al['sessionid'] : 0;
            $said = (isset($attsessbyid[$sasid]) && isset($attsessbyid[$sasid]['attendanceid']))
                ? (int)$attsessbyid[$sasid]['attendanceid']
                : 0;
            $scid = isset($atttocourse[$said]) ? (int)$atttocourse[$said] : 0;
            $k = $ensuregroup($suid, $scid);
            $groups[$k]['attendance_log'][] = $al;
        }

        $srccis = isset($gacpkg['customcert_issues']) && is_array($gacpkg['customcert_issues']) ? $gacpkg['customcert_issues'] : [];
        foreach ($srccis as $ci) {
            $suid = isset($ci['userid']) ? (int)$ci['userid'] : 0;
            $sccid = isset($ci['customcertid']) ? (int)$ci['customcertid'] : 0;
            $scid = isset($certtocourse[$sccid]) ? (int)$certtocourse[$sccid] : 0;
            $k = $ensuregroup($suid, $scid);
            $groups[$k]['customcert_issues'][] = $ci;
        }

        // Pre-fetch context match maps and optional table existence.
        $coursemap = isset($ctxmatch['course_map']) && is_array($ctxmatch['course_map']) ? $ctxmatch['course_map'] : [];
        $allowedcourses = isset($ctxmatch['allowed_target_courseids']) && is_array($ctxmatch['allowed_target_courseids'])
            ? array_map('intval', $ctxmatch['allowed_target_courseids'])
            : [];
        $cmcontextmap = isset($ctxmatch['cm_context_map']) && is_array($ctxmatch['cm_context_map']) ? $ctxmatch['cm_context_map'] : [];
        $quizmap = isset($ctxmatch['quiz_map']) && is_array($ctxmatch['quiz_map']) ? $ctxmatch['quiz_map'] : [];
        $quizvalid = isset($ctxmatch['quiz_valid']) && is_array($ctxmatch['quiz_valid']) ? $ctxmatch['quiz_valid'] : [];
        $questionmap = isset($ctxmatch['question_map']) && is_array($ctxmatch['question_map']) ? $ctxmatch['question_map'] : [];
        $answermap = isset($ctxmatch['answer_map']) && is_array($ctxmatch['answer_map']) ? $ctxmatch['answer_map'] : [];
        $gimap = isset($ctxmatch['grade_item_map']) && is_array($ctxmatch['grade_item_map']) ? $ctxmatch['grade_item_map'] : [];
        $attmap = isset($ctxmatch['attendance_map']) && is_array($ctxmatch['attendance_map']) ? $ctxmatch['attendance_map'] : [];
        $attstatusmap = isset($ctxmatch['att_status_map']) && is_array($ctxmatch['att_status_map']) ? $ctxmatch['att_status_map'] : [];
        $attacronymmap = isset($ctxmatch['att_acronym_map']) && is_array($ctxmatch['att_acronym_map']) ? $ctxmatch['att_acronym_map'] : [];
        $customcertmap = isset($ctxmatch['customcert_map']) && is_array($ctxmatch['customcert_map']) ? $ctxmatch['customcert_map'] : [];

        $hasatttables = $dbman->table_exists('attendance_log') && $dbman->table_exists('attendance_sessions');
        $attsesscols = $hasatttables ? $DB->get_columns('attendance_sessions') : [];
        $attlogcols = $hasatttables ? $DB->get_columns('attendance_log') : [];
        $hascustomcert = $dbman->table_exists('customcert_issues');
        $customcertcols = $hascustomcert ? $DB->get_columns('customcert_issues') : [];

        // 3. Process each learner-course group atomically.
        foreach ($groups as $group) {
            $srcuserid = (int)$group['srcuserid'];
            $srccourseid = (int)$group['srccourseid'];
            $gkey = 'learner_course:' . $srcuserid . ':' . $srccourseid;

            $targetuserid = isset($useridmap[$srcuserid]) ? (int)$useridmap[$srcuserid] : 0;
            $targetcourseid = isset($coursemap[$srccourseid]) ? (int)$coursemap[$srccourseid] : 0;
            $userkey = isset($userkeymap[$srcuserid]) ? (string)$userkeymap[$srcuserid] : ('uid:' . $srcuserid);

            if ($targetuserid <= 0 || $targetcourseid <= 0 || !in_array($targetcourseid, $allowedcourses, true)) {
                $counts['failed']++;
                $errors[] = [
                    'group' => $gkey,
                    'error' => importer::sanitize_error(
                        'Target user or certification course could not be resolved (source user #'
                        . $srcuserid . ', source course #' . $srccourseid . ').'
                    ),
                ];
                continue;
            }

            $gcounts = self::empty_counter();
            $gsummary = [];
            foreach ($entities as $ent) {
                $gsummary[$ent] = self::empty_counter();
            }
            $gauthskipped = [];

            $transaction = $DB->start_delegated_transaction();
            $createdfiles = [];

            try {
                // (a) Quiz attempts + Question Engine + File API attachments.
                foreach ($group['quiz_attempts'] as $qa) {
                    self::import_quiz_attempt(
                        $importid,
                        $gkey,
                        $zippath,
                        $exporttime,
                        $qa,
                        $targetuserid,
                        $targetcourseid,
                        $userkey,
                        $quizvalid,
                        $quizmap,
                        $quiztocmid,
                        $cmcontextmap,
                        $questionmap,
                        $answermap,
                        $useridmap,
                        $usagesbyid,
                        $qasbyusage,
                        $stepsbyqa,
                        $databystep,
                        $attsbystep,
                        $createdfiles,
                        $gcounts,
                        $gsummary
                    );
                }

                // (b) Quiz grades.
                foreach ($group['quiz_grades'] as $qg) {
                    self::import_quiz_grade(
                        $importid,
                        $gkey,
                        $exporttime,
                        $qg,
                        $targetuserid,
                        $userkey,
                        $quizvalid,
                        $quizmap,
                        $gcounts,
                        $gsummary
                    );
                }

                // (c) Grade grades.
                foreach ($group['grade_grades'] as $gg) {
                    self::import_grade_grade(
                        $importid,
                        $gkey,
                        $exporttime,
                        $gg,
                        $srcuserid,
                        $targetuserid,
                        $userkey,
                        $gimap,
                        $useridmap,
                        $authgiids,
                        $authreason,
                        $packageid,
                        $actorid,
                        $gimeta,
                        $gauthskipped,
                        $gcounts,
                        $gsummary
                    );
                }

                // (d) Attendance sessions & logs.
                if ($hasatttables && !empty($group['attendance_log'])) {
                    $attsesscache = [];
                    foreach ($group['attendance_log'] as $al) {
                        self::import_attendance_log(
                            $importid,
                            $gkey,
                            $exporttime,
                            $al,
                            $targetuserid,
                            $userkey,
                            $attsessbyid,
                            $attmap,
                            $attstatusmap,
                            $attacronymmap,
                            $useridmap,
                            $attsesscols,
                            $attlogcols,
                            $attsessidmap,
                            $attsesscache,
                            $gcounts,
                            $gsummary
                        );
                    }
                }

                // (e) Customcert issues.
                if ($hascustomcert && !empty($group['customcert_issues'])) {
                    foreach ($group['customcert_issues'] as $ci) {
                        self::import_customcert_issue(
                            $importid,
                            $gkey,
                            $exporttime,
                            $ci,
                            $targetuserid,
                            $userkey,
                            $customcertmap,
                            $customcertcols,
                            $gcounts,
                            $gsummary
                        );
                    }
                }

                $transaction->allow_commit();

                // Merge committed group counters and authorized skip audit records into totals.
                self::merge_counter($counts, $gcounts);
                foreach ($entities as $ent) {
                    self::merge_counter($summary[$ent], $gsummary[$ent]);
                }
                if (!empty($gauthskipped)) {
                    foreach ($gauthskipped as $asitem) {
                        $authskippedall[] = $asitem;
                    }
                }
            } catch (\Throwable $e) {
                try {
                    $transaction->rollback($e);
                } catch (\Throwable $rollbackex) {
                    // Moodle delegated transaction rollback re-throws $e by design.
                }

                // Remove any stored_files written before the failure.
                foreach ($createdfiles as $sf) {
                    try {
                        if ($sf instanceof \stored_file) {
                            $sf->delete();
                        }
                    } catch (\Throwable $fileex) {
                        // Best-effort cleanup; ignore secondary delete errors.
                    }
                }

                $counts['failed']++;
                $errors[] = [
                    'group' => $gkey,
                    'error' => importer::sanitize_error($e->getMessage()),
                ];
            }
        }

        return [
            'counts' => $counts,
            'summary' => $summary,
            'errors' => $errors,
            'authorized_skipped_grade_items' => $authskippedall,
        ];
    }

    /**
     * Import one quiz_attempt along with its question_usages, question_attempts,
     * question_attempt_steps, question_attempt_step_data, and File API attachments.
     *
     * @param int    $importid
     * @param string $gkey
     * @param string $zippath
     * @param int    $exporttime
     * @param array  $qa
     * @param int    $targetuserid
     * @param int    $targetcourseid
     * @param string $userkey
     * @param array  $quizvalid
     * @param array  $quizmap
     * @param array  $quiztocmid
     * @param array  $cmcontextmap
     * @param array  $questionmap
     * @param array  $answermap
     * @param array  $useridmap
     * @param array  $usagesbyid
     * @param array  $qasbyusage
     * @param array  $stepsbyqa
     * @param array  $databystep
     * @param array  $attsbystep
     * @param array  $createdfiles
     * @param array  $gcounts
     * @param array  $gsummary
     * @return void
     */
    private static function import_quiz_attempt(
        int $importid,
        string $gkey,
        string $zippath,
        int $exporttime,
        array $qa,
        int $targetuserid,
        int $targetcourseid,
        string $userkey,
        array $quizvalid,
        array $quizmap,
        array $quiztocmid,
        array $cmcontextmap,
        array $questionmap,
        array $answermap,
        array $useridmap,
        array $usagesbyid,
        array $qasbyusage,
        array $stepsbyqa,
        array $databystep,
        array $attsbystep,
        array &$createdfiles,
        array &$gcounts,
        array &$gsummary
    ): void {
        global $DB;

        $srcquizid = isset($qa['quiz']) ? (int)$qa['quiz'] : 0;
        $srcqaid = isset($qa['id']) ? (int)$qa['id'] : 0;
        $attemptnum = isset($qa['attempt']) ? (int)$qa['attempt'] : 0;
        $srcusageid = isset($qa['uniqueid']) ? (int)$qa['uniqueid'] : 0;

        if (empty($quizvalid[$srcquizid]) || empty($quizmap[$srcquizid])) {
            throw new \RuntimeException('Quiz structure mismatch for source quiz #' . $srcquizid);
        }
        $targetquizid = (int)$quizmap[$srcquizid];
        $natkey = 'quiz_attempt:' . $targetquizid . ':' . $userkey . ':' . $attemptnum;

        $existing = $DB->get_record('quiz_attempts', [
            'quiz' => $targetquizid,
            'userid' => $targetuserid,
            'attempt' => $attemptnum,
        ]);

        $srchash = preview_engine::hash_quiz_attempt($qa);

        if ($existing) {
            $tgthash = preview_engine::hash_quiz_attempt((array)$existing);
            $fresh = preview_engine::check_freshness(
                'quiz_attempt',
                $natkey,
                $exporttime,
                (int)($qa['timemodified'] ?? 0),
                (int)$existing->timemodified,
                $srchash,
                $tgthash
            );
            if ($fresh['action'] === 'stale_skip' || $fresh['action'] === 'skip') {
                $bucket = ($fresh['action'] === 'stale_skip') ? 'stale_skipped' : 'skipped';
                $gcounts[$bucket]++;
                $gsummary['quiz_attempts'][$bucket]++;
                // Also account for attachments under this skipped attempt so preview & import match.
                if ($srcusageid > 0 && !empty($qasbyusage[$srcusageid])) {
                    foreach ($qasbyusage[$srcusageid] as $qatt) {
                        $sqattid = isset($qatt['id']) ? (int)$qatt['id'] : 0;
                        if ($sqattid > 0 && !empty($stepsbyqa[$sqattid])) {
                            foreach ($stepsbyqa[$sqattid] as $st) {
                                $sstepid = isset($st['id']) ? (int)$st['id'] : 0;
                                if ($sstepid > 0 && !empty($attsbystep[$sstepid])) {
                                    foreach ($attsbystep[$sstepid] as $att) {
                                        $fn = isset($att['filename']) ? (string)$att['filename'] : '';
                                        if ($fn !== '' && $fn !== '.') {
                                            $gcounts[$bucket]++;
                                            $gsummary['attachments'][$bucket]++;
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
                return;
            }
        }

        // Resolve target quiz module context ID.
        $srccmid = isset($quiztocmid[$srcquizid]) ? (int)$quiztocmid[$srcquizid] : 0;
        $targetmodctxid = ($srccmid > 0 && isset($cmcontextmap[$srccmid])) ? (int)$cmcontextmap[$srccmid] : 0;
        if ($targetmodctxid <= 0) {
            $cm = get_coursemodule_from_instance('quiz', $targetquizid, $targetcourseid);
            if ($cm && !empty($cm->id)) {
                $modctx = \context_module::instance((int)$cm->id, IGNORE_MISSING);
                if ($modctx && !empty($modctx->id)) {
                    $targetmodctxid = (int)$modctx->id;
                }
            }
        }
        if ($targetmodctxid <= 0) {
            throw new \RuntimeException('Target quiz module context not found for source quiz #' . $srcquizid);
        }

        // Insert or reuse question_usages.
        $srcusage = ($srcusageid > 0 && isset($usagesbyid[$srcusageid])) ? $usagesbyid[$srcusageid] : null;
        $preferredbehaviour = ($srcusage && !empty($srcusage['preferredbehaviour']))
            ? (string)$srcusage['preferredbehaviour']
            : 'deferredfeedback';

        $targetusageid = 0;
        if ($existing && !empty($existing->uniqueid)) {
            $existingusage = $DB->get_record('question_usages', ['id' => (int)$existing->uniqueid]);
            if ($existingusage) {
                $targetusageid = (int)$existingusage->id;
                if ((int)$existingusage->contextid !== $targetmodctxid
                        || (string)$existingusage->preferredbehaviour !== $preferredbehaviour) {
                    $beforeu = clone $existingusage;
                    $existingusage->contextid = $targetmodctxid;
                    $existingusage->component = 'mod_quiz';
                    $existingusage->preferredbehaviour = $preferredbehaviour;
                    $DB->update_record('question_usages', $existingusage);
                    $afteru = $DB->get_record('question_usages', ['id' => $targetusageid]);
                    importer::record_tracking($importid, $gkey, 'question_usages', $targetusageid, 'update', $beforeu, $afteru);
                }
            }
        }

        if ($targetusageid <= 0) {
            $uobj = new \stdClass();
            $uobj->contextid = $targetmodctxid;
            $uobj->component = 'mod_quiz';
            $uobj->preferredbehaviour = $preferredbehaviour;
            $targetusageid = (int)$DB->insert_record('question_usages', $uobj);
            $afteru = $DB->get_record('question_usages', ['id' => $targetusageid]);
            importer::record_tracking($importid, $gkey, 'question_usages', $targetusageid, 'insert', null, $afteru);
        }

        // Insert or update quiz_attempts.
        $qarec = new \stdClass();
        $qarec->quiz = $targetquizid;
        $qarec->userid = $targetuserid;
        $qarec->uniqueid = $targetusageid;
        $qarec->attempt = $attemptnum;
        $qarec->layout = isset($qa['layout']) ? (string)$qa['layout'] : '';
        $qarec->currentpage = isset($qa['currentpage']) ? (int)$qa['currentpage'] : 0;
        $qarec->preview = isset($qa['preview']) ? (int)$qa['preview'] : 0;
        $qarec->state = isset($qa['state']) ? (string)$qa['state'] : 'finished';
        $qarec->timestart = isset($qa['timestart']) ? (int)$qa['timestart'] : 0;
        $qarec->timefinish = isset($qa['timefinish']) ? (int)$qa['timefinish'] : 0;
        $qarec->timemodified = isset($qa['timemodified']) ? (int)$qa['timemodified'] : 0;
        $qarec->timemodifiedoffline = isset($qa['timemodifiedoffline']) ? (int)$qa['timemodifiedoffline'] : 0;
        $qarec->timecheckstate = (isset($qa['timecheckstate']) && $qa['timecheckstate'] !== null && $qa['timecheckstate'] !== '')
            ? (int)$qa['timecheckstate']
            : null;
        $qarec->sumgrades = (isset($qa['sumgrades']) && $qa['sumgrades'] !== null && $qa['sumgrades'] !== '')
            ? (float)$qa['sumgrades']
            : null;

        if ($existing) {
            $beforeqa = clone $existing;
            $qarec->id = (int)$existing->id;
            $DB->update_record('quiz_attempts', $qarec);
            $targetqattemptid = (int)$existing->id;
            $afterqa = $DB->get_record('quiz_attempts', ['id' => $targetqattemptid]);
            importer::record_tracking($importid, $gkey, 'quiz_attempts', $targetqattemptid, 'update', $beforeqa, $afterqa);
            $gcounts['updated']++;
            $gsummary['quiz_attempts']['updated']++;
        } else {
            $targetqattemptid = (int)$DB->insert_record('quiz_attempts', $qarec);
            $afterqa = $DB->get_record('quiz_attempts', ['id' => $targetqattemptid]);
            importer::record_tracking($importid, $gkey, 'quiz_attempts', $targetqattemptid, 'insert', null, $afterqa);
            $gcounts['added']++;
            $gsummary['quiz_attempts']['added']++;
        }

        importer::upsert_mig_map(
            'quiz_attempt',
            $natkey,
            $srcqaid,
            $targetqattemptid,
            $exporttime,
            (int)($qa['timemodified'] ?? 0),
            $srchash,
            $importid
        );

        // Question Engine: question_attempts -> question_attempt_steps -> step_data + attachments.
        $srcqalist = ($srcusageid > 0 && isset($qasbyusage[$srcusageid])) ? $qasbyusage[$srcusageid] : [];
        $fs = null;

        foreach ($srcqalist as $qatt) {
            $srcqattid = isset($qatt['id']) ? (int)$qatt['id'] : 0;
            $srcquesid = isset($qatt['questionid']) ? (int)$qatt['questionid'] : 0;
            $targetquestionid = isset($questionmap[$srcquesid]) ? (int)$questionmap[$srcquesid] : 0;
            if ($targetquestionid <= 0) {
                throw new \RuntimeException('Missing target question mapping for source question #' . $srcquesid);
            }

            $slot = isset($qatt['slot']) ? (int)$qatt['slot'] : 0;
            $existingqatt = $DB->get_record('question_attempts', [
                'questionusageid' => $targetusageid,
                'slot' => $slot,
            ]);

            $qattrec = new \stdClass();
            $qattrec->questionusageid = $targetusageid;
            $qattrec->slot = $slot;
            $qattrec->behaviour = isset($qatt['behaviour']) ? (string)$qatt['behaviour'] : $preferredbehaviour;
            $qattrec->questionid = $targetquestionid;
            $qattrec->variant = isset($qatt['variant']) ? (int)$qatt['variant'] : 1;
            $qattrec->maxmark = isset($qatt['maxmark']) ? (float)$qatt['maxmark'] : 0.0;
            $qattrec->minfraction = isset($qatt['minfraction']) ? (float)$qatt['minfraction'] : 0.0;
            $qattrec->maxfraction = isset($qatt['maxfraction']) ? (float)$qatt['maxfraction'] : 1.0;
            $qattrec->flagged = isset($qatt['flagged']) ? (int)$qatt['flagged'] : 0;
            $qattrec->questionsummary = array_key_exists('questionsummary', $qatt) ? $qatt['questionsummary'] : null;
            $qattrec->rightanswer = array_key_exists('rightanswer', $qatt) ? $qatt['rightanswer'] : null;
            $qattrec->responsesummary = array_key_exists('responsesummary', $qatt) ? $qatt['responsesummary'] : null;
            $qattrec->timemodified = isset($qatt['timemodified']) ? (int)$qatt['timemodified'] : 0;

            if ($existingqatt) {
                $beforeqatt = clone $existingqatt;
                $qattrec->id = (int)$existingqatt->id;
                $DB->update_record('question_attempts', $qattrec);
                $targetqaid = (int)$existingqatt->id;
                $afterqatt = $DB->get_record('question_attempts', ['id' => $targetqaid]);
                importer::record_tracking($importid, $gkey, 'question_attempts', $targetqaid, 'update', $beforeqatt, $afterqatt);
            } else {
                $targetqaid = (int)$DB->insert_record('question_attempts', $qattrec);
                $afterqatt = $DB->get_record('question_attempts', ['id' => $targetqaid]);
                importer::record_tracking($importid, $gkey, 'question_attempts', $targetqaid, 'insert', null, $afterqatt);
            }

            $steplist = ($srcqattid > 0 && isset($stepsbyqa[$srcqattid])) ? $stepsbyqa[$srcqattid] : [];
            foreach ($steplist as $st) {
                $srcstepid = isset($st['id']) ? (int)$st['id'] : 0;
                $seqnum = isset($st['sequencenumber']) ? (int)$st['sequencenumber'] : 0;

                $stepuid = null;
                if (isset($st['userid']) && $st['userid'] !== null && (int)$st['userid'] > 0) {
                    $srcstepuid = (int)$st['userid'];
                    $stepuid = isset($useridmap[$srcstepuid]) ? (int)$useridmap[$srcstepuid] : null;
                }

                $existingstep = $DB->get_record('question_attempt_steps', [
                    'questionattemptid' => $targetqaid,
                    'sequencenumber' => $seqnum,
                ]);

                $steprec = new \stdClass();
                $steprec->questionattemptid = $targetqaid;
                $steprec->sequencenumber = $seqnum;
                $steprec->state = isset($st['state']) ? (string)$st['state'] : '';
                $steprec->fraction = (isset($st['fraction']) && $st['fraction'] !== null && $st['fraction'] !== '')
                    ? (float)$st['fraction']
                    : null;
                $steprec->timecreated = isset($st['timecreated']) ? (int)$st['timecreated'] : 0;
                $steprec->userid = $stepuid;

                if ($existingstep) {
                    $beforest = clone $existingstep;
                    $steprec->id = (int)$existingstep->id;
                    $DB->update_record('question_attempt_steps', $steprec);
                    $targetstepid = (int)$existingstep->id;
                    $afterst = $DB->get_record('question_attempt_steps', ['id' => $targetstepid]);
                    importer::record_tracking($importid, $gkey, 'question_attempt_steps', $targetstepid, 'update', $beforest, $afterst);
                } else {
                    $targetstepid = (int)$DB->insert_record('question_attempt_steps', $steprec);
                    $afterst = $DB->get_record('question_attempt_steps', ['id' => $targetstepid]);
                    importer::record_tracking($importid, $gkey, 'question_attempt_steps', $targetstepid, 'insert', null, $afterst);
                }

                // question_attempt_step_data.
                $sdlist = ($srcstepid > 0 && isset($databystep[$srcstepid])) ? $databystep[$srcstepid] : [];
                foreach ($sdlist as $sd) {
                    $sdname = isset($sd['name']) ? (string)$sd['name'] : '';
                    $sdval = array_key_exists('value', $sd) && $sd['value'] !== null ? (string)$sd['value'] : null;

                    if ($sdname === '_order' && $sdval !== null && $sdval !== '') {
                        $sdval = self::translate_order_answers($sdval, $answermap);
                    }

                    $existingsd = $DB->get_record('question_attempt_step_data', [
                        'attemptstepid' => $targetstepid,
                        'name' => $sdname,
                    ]);

                    $sdrec = new \stdClass();
                    $sdrec->attemptstepid = $targetstepid;
                    $sdrec->name = $sdname;
                    $sdrec->value = $sdval;

                    if ($existingsd) {
                        if ((string)$existingsd->value !== (string)$sdval) {
                            $beforesd = clone $existingsd;
                            $sdrec->id = (int)$existingsd->id;
                            $DB->update_record('question_attempt_step_data', $sdrec);
                            $aftersd = $DB->get_record('question_attempt_step_data', ['id' => (int)$existingsd->id]);
                            importer::record_tracking(
                                $importid,
                                $gkey,
                                'question_attempt_step_data',
                                (int)$existingsd->id,
                                'update',
                                $beforesd,
                                $aftersd
                            );
                        }
                    } else {
                        $newsdid = (int)$DB->insert_record('question_attempt_step_data', $sdrec);
                        $aftersd = $DB->get_record('question_attempt_step_data', ['id' => $newsdid]);
                        importer::record_tracking($importid, $gkey, 'question_attempt_step_data', $newsdid, 'insert', null, $aftersd);
                    }
                }

                // File API response_* attachments for this step.
                $attlist = ($srcstepid > 0 && isset($attsbystep[$srcstepid])) ? $attsbystep[$srcstepid] : [];
                if (!empty($attlist)) {
                    if ($fs === null) {
                        $fs = get_file_storage();
                    }
                    foreach ($attlist as $att) {
                        $filename = isset($att['filename']) ? (string)$att['filename'] : '';
                        if ($filename === '' || $filename === '.') {
                            continue;
                        }
                        $contenthash = isset($att['contenthash']) ? strtolower(trim((string)$att['contenthash'])) : '';
                        $bytes = package_validator::read_attachment_bytes($zippath, $contenthash);
                        if ($bytes === null || sha1($bytes) !== $contenthash) {
                            throw new \RuntimeException(
                                'Attachment integrity check failed for step #' . $srcstepid . ' (' . $contenthash . ')'
                            );
                        }

                        $component = isset($att['component']) && $att['component'] !== '' ? (string)$att['component'] : 'question';
                        $filearea = isset($att['filearea']) && $att['filearea'] !== '' ? (string)$att['filearea'] : 'response_attachments';
                        $filepath = isset($att['filepath']) && $att['filepath'] !== '' ? (string)$att['filepath'] : '/';

                        if (!$fs->file_exists($targetmodctxid, $component, $filearea, $targetstepid, $filepath, $filename)) {
                            $srcfuid = isset($att['userid']) ? (int)$att['userid'] : 0;
                            $tgtfuid = ($srcfuid > 0 && isset($useridmap[$srcfuid])) ? (int)$useridmap[$srcfuid] : $targetuserid;

                            $filerecord = [
                                'contextid' => $targetmodctxid,
                                'component' => $component,
                                'filearea' => $filearea,
                                'itemid' => $targetstepid,
                                'filepath' => $filepath,
                                'filename' => $filename,
                                'userid' => $tgtfuid,
                                'timecreated' => isset($att['timecreated']) ? (int)$att['timecreated'] : time(),
                                'timemodified' => isset($att['timemodified']) ? (int)$att['timemodified'] : time(),
                            ];
                            if (isset($att['mimetype']) && $att['mimetype'] !== '') {
                                $filerecord['mimetype'] = (string)$att['mimetype'];
                            }
                            if (isset($att['author']) && $att['author'] !== null) {
                                $filerecord['author'] = (string)$att['author'];
                            }
                            if (isset($att['license']) && $att['license'] !== null) {
                                $filerecord['license'] = (string)$att['license'];
                            }

                            $sf = $fs->create_file_from_string($filerecord, $bytes);
                            $createdfiles[] = $sf;
                            importer::record_tracking(
                                $importid,
                                $gkey,
                                'files',
                                (int)$sf->get_id(),
                                'file_insert',
                                null,
                                null,
                                (string)$sf->get_contenthash()
                            );
                            $gcounts['added']++;
                            $gsummary['attachments']['added']++;
                        } else {
                            $gcounts['skipped']++;
                            $gsummary['attachments']['skipped']++;
                        }
                    }
                }
            }
        }
    }

    /**
     * Import one quiz_grades row.
     *
     * @param int    $importid
     * @param string $gkey
     * @param int    $exporttime
     * @param array  $qg
     * @param int    $targetuserid
     * @param string $userkey
     * @param array  $quizvalid
     * @param array  $quizmap
     * @param array  $gcounts
     * @param array  $gsummary
     * @return void
     */
    private static function import_quiz_grade(
        int $importid,
        string $gkey,
        int $exporttime,
        array $qg,
        int $targetuserid,
        string $userkey,
        array $quizvalid,
        array $quizmap,
        array &$gcounts,
        array &$gsummary
    ): void {
        global $DB;

        $srcquizid = isset($qg['quiz']) ? (int)$qg['quiz'] : 0;
        $srcqgid = isset($qg['id']) ? (int)$qg['id'] : 0;

        if (empty($quizvalid[$srcquizid]) || empty($quizmap[$srcquizid])) {
            throw new \RuntimeException('Quiz structure mismatch for source quiz #' . $srcquizid);
        }
        $targetquizid = (int)$quizmap[$srcquizid];
        $natkey = 'quiz_grade:' . $targetquizid . ':' . $userkey;

        $existing = $DB->get_record('quiz_grades', [
            'quiz' => $targetquizid,
            'userid' => $targetuserid,
        ]);

        $srchash = preview_engine::hash_quiz_grade($qg);

        if ($existing) {
            $tgthash = preview_engine::hash_quiz_grade((array)$existing);
            $fresh = preview_engine::check_freshness(
                'quiz_grade',
                $natkey,
                $exporttime,
                (int)($qg['timemodified'] ?? 0),
                (int)$existing->timemodified,
                $srchash,
                $tgthash
            );
            if ($fresh['action'] === 'stale_skip') {
                $gcounts['stale_skipped']++;
                $gsummary['quiz_grades']['stale_skipped']++;
                return;
            }
            if ($fresh['action'] === 'skip') {
                $gcounts['skipped']++;
                $gsummary['quiz_grades']['skipped']++;
                return;
            }
        }

        $rec = new \stdClass();
        $rec->quiz = $targetquizid;
        $rec->userid = $targetuserid;
        $rec->grade = isset($qg['grade']) ? (float)$qg['grade'] : 0.0;
        $rec->timemodified = isset($qg['timemodified']) ? (int)$qg['timemodified'] : 0;

        if ($existing) {
            $before = clone $existing;
            $rec->id = (int)$existing->id;
            $DB->update_record('quiz_grades', $rec);
            $targetid = (int)$existing->id;
            $after = $DB->get_record('quiz_grades', ['id' => $targetid]);
            importer::record_tracking($importid, $gkey, 'quiz_grades', $targetid, 'update', $before, $after);
            $gcounts['updated']++;
            $gsummary['quiz_grades']['updated']++;
        } else {
            $targetid = (int)$DB->insert_record('quiz_grades', $rec);
            $after = $DB->get_record('quiz_grades', ['id' => $targetid]);
            importer::record_tracking($importid, $gkey, 'quiz_grades', $targetid, 'insert', null, $after);
            $gcounts['added']++;
            $gsummary['quiz_grades']['added']++;
        }

        importer::upsert_mig_map(
            'quiz_grade',
            $natkey,
            $srcqgid,
            $targetid,
            $exporttime,
            (int)($qg['timemodified'] ?? 0),
            $srchash,
            $importid
        );
    }

    /**
     * Import one grade_grades row.
     *
     * @param int    $importid
     * @param string $gkey
     * @param int    $exporttime
     * @param array  $gg
     * @param int    $srcuserid
     * @param int    $targetuserid
     * @param string $userkey
     * @param array  $gimap
     * @param array  $useridmap
     * @param array  $authgiids
     * @param string $authreason
     * @param string $packageid
     * @param int    $actorid
     * @param array  $gimeta
     * @param array  $gauthskipped
     * @param array  $gcounts
     * @param array  $gsummary
     * @return void
     */
    private static function import_grade_grade(
        int $importid,
        string $gkey,
        int $exporttime,
        array $gg,
        int $srcuserid,
        int $targetuserid,
        string $userkey,
        array $gimap,
        array $useridmap,
        array $authgiids,
        string $authreason,
        string $packageid,
        int $actorid,
        array $gimeta,
        array &$gauthskipped,
        array &$gcounts,
        array &$gsummary
    ): void {
        global $DB;

        $srcgiid = isset($gg['itemid']) ? (int)$gg['itemid'] : 0;
        $srcggid = isset($gg['id']) ? (int)$gg['id'] : 0;
        $targetgiid = isset($gimap[$srcgiid]) ? (int)$gimap[$srcgiid] : 0;
        if ($targetgiid <= 0) {
            if (in_array($srcgiid, $authgiids, true)) {
                $itemmeta = isset($gimeta[$srcgiid])
                    ? $gimeta[$srcgiid]
                    : ['itemname' => '', 'itemmodule' => ''];
                $gcounts['authorized_skipped']++;
                $gsummary['grade_grades']['authorized_skipped']++;
                $gauthskipped[] = [
                    'package_id' => $packageid,
                    'source_grade_item_id' => $srcgiid,
                    'itemname' => $itemmeta['itemname'],
                    'itemmodule' => $itemmeta['itemmodule'],
                    'source_userid' => $srcuserid,
                    'target_userid' => $targetuserid,
                    'actorid' => $actorid,
                    'reason' => $authreason,
                    'timestamp' => time(),
                ];
                return;
            }
            throw new \RuntimeException('Missing target grade_item mapping for source grade_item #' . $srcgiid);
        }

        $natkey = 'grade_grade:' . $targetgiid . ':' . $userkey;
        $existing = $DB->get_record('grade_grades', [
            'itemid' => $targetgiid,
            'userid' => $targetuserid,
        ]);

        $srchash = preview_engine::hash_grade_grade($gg);

        if ($existing) {
            $tgthash = preview_engine::hash_grade_grade((array)$existing);
            $fresh = preview_engine::check_freshness(
                'grade_grade',
                $natkey,
                $exporttime,
                (int)($gg['timemodified'] ?? 0),
                (int)($existing->timemodified ?? 0),
                $srchash,
                $tgthash
            );
            if ($fresh['action'] === 'stale_skip') {
                $gcounts['stale_skipped']++;
                $gsummary['grade_grades']['stale_skipped']++;
                return;
            }
            if ($fresh['action'] === 'skip') {
                $gcounts['skipped']++;
                $gsummary['grade_grades']['skipped']++;
                return;
            }
        }

        $tgtumod = null;
        if (isset($gg['usermodified']) && $gg['usermodified'] !== null && (int)$gg['usermodified'] > 0) {
            $srcumod = (int)$gg['usermodified'];
            $tgtumod = isset($useridmap[$srcumod]) ? (int)$useridmap[$srcumod] : null;
        }

        $rec = new \stdClass();
        $rec->itemid = $targetgiid;
        $rec->userid = $targetuserid;
        $rec->rawgrade = (isset($gg['rawgrade']) && $gg['rawgrade'] !== null && $gg['rawgrade'] !== '')
            ? (float)$gg['rawgrade']
            : null;
        $rec->rawgrademax = isset($gg['rawgrademax']) ? (float)$gg['rawgrademax'] : 100.0;
        $rec->rawgrademin = isset($gg['rawgrademin']) ? (float)$gg['rawgrademin'] : 0.0;
        $rec->rawscaleid = (isset($gg['rawscaleid']) && $gg['rawscaleid'] !== null && $gg['rawscaleid'] !== '')
            ? (int)$gg['rawscaleid']
            : null;
        $rec->usermodified = $tgtumod;
        $rec->finalgrade = (isset($gg['finalgrade']) && $gg['finalgrade'] !== null && $gg['finalgrade'] !== '')
            ? (float)$gg['finalgrade']
            : null;
        $rec->hidden = isset($gg['hidden']) ? (int)$gg['hidden'] : 0;
        $rec->locked = isset($gg['locked']) ? (int)$gg['locked'] : 0;
        $rec->locktime = isset($gg['locktime']) ? (int)$gg['locktime'] : 0;
        $rec->exported = isset($gg['exported']) ? (int)$gg['exported'] : 0;
        $rec->overridden = isset($gg['overridden']) ? (int)$gg['overridden'] : 0;
        $rec->excluded = isset($gg['excluded']) ? (int)$gg['excluded'] : 0;
        $rec->feedback = array_key_exists('feedback', $gg) ? $gg['feedback'] : null;
        $rec->feedbackformat = isset($gg['feedbackformat']) ? (int)$gg['feedbackformat'] : 0;
        $rec->information = array_key_exists('information', $gg) ? $gg['information'] : null;
        $rec->informationformat = isset($gg['informationformat']) ? (int)$gg['informationformat'] : 0;
        $rec->timecreated = (isset($gg['timecreated']) && $gg['timecreated'] !== null && $gg['timecreated'] !== '')
            ? (int)$gg['timecreated']
            : null;
        $rec->timemodified = (isset($gg['timemodified']) && $gg['timemodified'] !== null && $gg['timemodified'] !== '')
            ? (int)$gg['timemodified']
            : null;
        $rec->aggregationstatus = isset($gg['aggregationstatus']) && $gg['aggregationstatus'] !== ''
            ? (string)$gg['aggregationstatus']
            : 'unknown';
        $rec->aggregationweight = (isset($gg['aggregationweight']) && $gg['aggregationweight'] !== null && $gg['aggregationweight'] !== '')
            ? (float)$gg['aggregationweight']
            : null;

        if ($existing) {
            $before = clone $existing;
            $rec->id = (int)$existing->id;
            $DB->update_record('grade_grades', $rec);
            $targetid = (int)$existing->id;
            $after = $DB->get_record('grade_grades', ['id' => $targetid]);
            importer::record_tracking($importid, $gkey, 'grade_grades', $targetid, 'update', $before, $after);
            $gcounts['updated']++;
            $gsummary['grade_grades']['updated']++;
        } else {
            $targetid = (int)$DB->insert_record('grade_grades', $rec);
            $after = $DB->get_record('grade_grades', ['id' => $targetid]);
            importer::record_tracking($importid, $gkey, 'grade_grades', $targetid, 'insert', null, $after);
            $gcounts['added']++;
            $gsummary['grade_grades']['added']++;
        }

        importer::upsert_mig_map(
            'grade_grade',
            $natkey,
            $srcggid,
            $targetid,
            $exporttime,
            (int)($gg['timemodified'] ?? 0),
            $srchash,
            $importid
        );
    }

    /**
     * Import one attendance_log row (finding or creating its parent attendance_sessions row).
     *
     * @param int    $importid
     * @param string $gkey
     * @param int    $exporttime
     * @param array  $al
     * @param int    $targetuserid
     * @param string $userkey
     * @param array  $attsessbyid
     * @param array  $attmap
     * @param array  $attstatusmap
     * @param array  $attacronymmap
     * @param array  $useridmap
     * @param array  $attsesscols
     * @param array  $attlogcols
     * @param array  $attsesscache
     * @param array  $gcounts
     * @param array  $gsummary
     * @return void
     */
    private static function import_attendance_log(
        int $importid,
        string $gkey,
        int $exporttime,
        array $al,
        int $targetuserid,
        string $userkey,
        array $attsessbyid,
        array $attmap,
        array $attstatusmap,
        array $attacronymmap,
        array $useridmap,
        array $attsesscols,
        array $attlogcols,
        array $attsessidmap,
        array &$attsesscache,
        array &$gcounts,
        array &$gsummary
    ): void {
        global $DB;

        $srcasid = isset($al['sessionid']) ? (int)$al['sessionid'] : 0;
        $srcalid = isset($al['id']) ? (int)$al['id'] : 0;
        if (!isset($attsessbyid[$srcasid])) {
            throw new \RuntimeException('Missing source attendance_session #' . $srcasid);
        }
        $srcas = $attsessbyid[$srcasid];
        $srcattid = isset($srcas['attendanceid']) ? (int)$srcas['attendanceid'] : 0;
        $targetattid = isset($attmap[$srcattid]) ? (int)$attmap[$srcattid] : 0;
        if ($targetattid <= 0) {
            throw new \RuntimeException('Missing target attendance mapping for source attendance #' . $srcattid);
        }

        // Prefer target attendance_sessions.id already imported/counted 1x by Group 2b.
        if (isset($attsessidmap[$srcasid]) && (int)$attsessidmap[$srcasid] > 0) {
            $targetasid = (int)$attsessidmap[$srcasid];
        } else if (isset($attsesscache[$srcasid])) {
            $targetasid = (int)$attsesscache[$srcasid];
        } else {
            // Defensive fallback only when import_learner_course_groups() is called directly without Group 2b.
            $groupid = isset($srcas['groupid']) ? (int)$srcas['groupid'] : 0;
            $sessdate = isset($srcas['sessdate']) ? (int)$srcas['sessdate'] : 0;
            $duration = isset($srcas['duration']) ? (int)$srcas['duration'] : 0;
            $desc = isset($srcas['description']) ? (string)$srcas['description'] : '';

            $existingas = preview_engine::find_existing_attendance_session(
                $targetattid,
                $groupid,
                $sessdate,
                $duration,
                $desc
            );
            $targetasid = $existingas ? (int)$existingas->id : 0;

            if ($targetasid <= 0) {
                $asrec = new \stdClass();
                $asrec->attendanceid = $targetattid;
                $asrec->groupid = $groupid;
                $asrec->sessdate = $sessdate;
                $asrec->duration = $duration;
                $asrec->timemodified = isset($srcas['timemodified']) ? (int)$srcas['timemodified'] : time();
                $asrec->description = $desc;
                $asrec->descriptionformat = isset($srcas['descriptionformat']) ? (int)$srcas['descriptionformat'] : 1;

                $optionalas = [
                    'lasttaken' => (isset($srcas['lasttaken']) && $srcas['lasttaken'] !== null && $srcas['lasttaken'] !== '')
                        ? (int)$srcas['lasttaken']
                        : null,
                    'lasttakenby' => (isset($srcas['lasttakenby']) && isset($useridmap[(int)$srcas['lasttakenby']]))
                        ? (int)$useridmap[(int)$srcas['lasttakenby']]
                        : 0,
                    'studentscanmark' => isset($srcas['studentscanmark']) ? (int)$srcas['studentscanmark'] : 0,
                    'allowupdatestatus' => isset($srcas['allowupdatestatus']) ? (int)$srcas['allowupdatestatus'] : 0,
                    'studentpassword' => isset($srcas['studentpassword']) ? (string)$srcas['studentpassword'] : '',
                    'autoassignstatus' => isset($srcas['autoassignstatus']) ? (int)$srcas['autoassignstatus'] : 0,
                    'subnet' => isset($srcas['subnet']) ? (string)$srcas['subnet'] : '',
                    'automark' => isset($srcas['automark']) ? (int)$srcas['automark'] : 0,
                    'automarkcompleted' => isset($srcas['automarkcompleted']) ? (int)$srcas['automarkcompleted'] : 0,
                    'statusset' => isset($srcas['statusset']) ? (int)$srcas['statusset'] : 0,
                    'absenteereport' => isset($srcas['absenteereport']) ? (int)$srcas['absenteereport'] : 1,
                    'preventsharedip' => isset($srcas['preventsharedip']) ? (int)$srcas['preventsharedip'] : 0,
                    'preventsharediptime' => isset($srcas['preventsharediptime']) ? (int)$srcas['preventsharediptime'] : 0,
                    'caleventid' => 0,
                    'calendarevent' => 0,
                    'includeqrcode' => isset($srcas['includeqrcode']) ? (int)$srcas['includeqrcode'] : 0,
                    'rotateqrcode' => isset($srcas['rotateqrcode']) ? (int)$srcas['rotateqrcode'] : 0,
                    'rotateqrcodesecret' => '',
                ];
                foreach ($optionalas as $col => $val) {
                    if (isset($attsesscols[$col])) {
                        $asrec->$col = $val;
                    }
                }

                $targetasid = (int)$DB->insert_record('attendance_sessions', $asrec);
                $afteras = $DB->get_record('attendance_sessions', ['id' => $targetasid]);
                importer::record_tracking($importid, $gkey, 'attendance_sessions', $targetasid, 'insert', null, $afteras);
                $gcounts['added']++;
                $gsummary['attendance_sessions']['added']++;
            } else {
                $gcounts['skipped']++;
                $gsummary['attendance_sessions']['skipped']++;
            }

            $attsesscache[$srcasid] = $targetasid;
        }

        // Translate statusid.
        $srcstatusid = isset($al['statusid']) ? (int)$al['statusid'] : 0;
        $acronym = isset($al['status_acronym']) ? trim((string)$al['status_acronym']) : '';
        $targetstatusid = 0;
        if (isset($attstatusmap[$srcattid][$srcstatusid])) {
            $targetstatusid = (int)$attstatusmap[$srcattid][$srcstatusid];
        } else if ($acronym !== '' && isset($attacronymmap[$targetattid][$acronym])) {
            $targetstatusid = (int)$attacronymmap[$targetattid][$acronym];
        }
        if ($targetstatusid <= 0) {
            throw new \RuntimeException(
                'Unmapped attendance status #' . $srcstatusid . ' (' . $acronym . ') for source attendance #' . $srcattid
            );
        }

        // Translate statusset comma-separated IDs.
        $srcstatusset = isset($al['statusset']) ? trim((string)$al['statusset']) : '';
        $tgtstatusset = '';
        if ($srcstatusset !== '') {
            $parts = explode(',', $srcstatusset);
            $mapped = [];
            foreach ($parts as $p) {
                $pt = trim($p);
                if ($pt !== '' && ctype_digit($pt) && isset($attstatusmap[$srcattid][(int)$pt])) {
                    $mapped[] = (string)$attstatusmap[$srcattid][(int)$pt];
                }
            }
            $tgtstatusset = !empty($mapped) ? implode(',', $mapped) : (string)$targetstatusid;
        }

        $natkey = 'attendance_log:' . $targetasid . ':' . $userkey;
        $existing = $DB->get_record('attendance_log', [
            'sessionid' => $targetasid,
            'studentid' => $targetuserid,
        ]);

        $srchash = preview_engine::hash_attendance_log($al, $targetstatusid);

        if ($existing) {
            $tgthash = preview_engine::hash_attendance_log((array)$existing, (int)$existing->statusid);
            $fresh = preview_engine::check_freshness(
                'attendance_log',
                $natkey,
                $exporttime,
                (int)($al['timetaken'] ?? 0),
                (int)($existing->timetaken ?? 0),
                $srchash,
                $tgthash
            );
            if ($fresh['action'] === 'stale_skip') {
                $gcounts['stale_skipped']++;
                $gsummary['attendance_log']['stale_skipped']++;
                return;
            }
            if ($fresh['action'] === 'skip') {
                $gcounts['skipped']++;
                $gsummary['attendance_log']['skipped']++;
                return;
            }
        }

        $srctakenby = isset($al['takenby']) ? (int)$al['takenby'] : 0;
        $tgttakenby = ($srctakenby > 0 && isset($useridmap[$srctakenby])) ? (int)$useridmap[$srctakenby] : 0;

        $rec = new \stdClass();
        $rec->sessionid = $targetasid;
        $rec->studentid = $targetuserid;
        $rec->statusid = $targetstatusid;
        $rec->statusset = $tgtstatusset;
        $rec->timetaken = isset($al['timetaken']) ? (int)$al['timetaken'] : 0;
        $rec->takenby = $tgttakenby;
        $rec->remarks = isset($al['remarks']) ? (string)$al['remarks'] : '';
        if (isset($attlogcols['ipaddress'])) {
            $rec->ipaddress = isset($al['ipaddress']) ? (string)$al['ipaddress'] : '';
        }

        if ($existing) {
            $before = clone $existing;
            $rec->id = (int)$existing->id;
            $DB->update_record('attendance_log', $rec);
            $targetid = (int)$existing->id;
            $after = $DB->get_record('attendance_log', ['id' => $targetid]);
            importer::record_tracking($importid, $gkey, 'attendance_log', $targetid, 'update', $before, $after);
            $gcounts['updated']++;
            $gsummary['attendance_log']['updated']++;
        } else {
            $targetid = (int)$DB->insert_record('attendance_log', $rec);
            $after = $DB->get_record('attendance_log', ['id' => $targetid]);
            importer::record_tracking($importid, $gkey, 'attendance_log', $targetid, 'insert', null, $after);
            $gcounts['added']++;
            $gsummary['attendance_log']['added']++;
        }

        importer::upsert_mig_map(
            'attendance_log',
            $natkey,
            $srcalid,
            $targetid,
            $exporttime,
            (int)($al['timetaken'] ?? 0),
            $srchash,
            $importid
        );
    }

    /**
     * Import one customcert_issues row while checking for code collisions.
     *
     * @param int    $importid
     * @param string $gkey
     * @param int    $exporttime
     * @param array  $ci
     * @param int    $targetuserid
     * @param string $userkey
     * @param array  $customcertmap
     * @param array  $customcertcols
     * @param array  $gcounts
     * @param array  $gsummary
     * @return void
     */
    private static function import_customcert_issue(
        int $importid,
        string $gkey,
        int $exporttime,
        array $ci,
        int $targetuserid,
        string $userkey,
        array $customcertmap,
        array $customcertcols,
        array &$gcounts,
        array &$gsummary
    ): void {
        global $DB;

        $srccertid = isset($ci['customcertid']) ? (int)$ci['customcertid'] : 0;
        $srcciid = isset($ci['id']) ? (int)$ci['id'] : 0;
        $targetcertid = isset($customcertmap[$srccertid]) ? (int)$customcertmap[$srccertid] : 0;
        if ($targetcertid <= 0) {
            throw new \RuntimeException('Missing target customcert mapping for source customcert #' . $srccertid);
        }

        $code = isset($ci['code']) ? trim((string)$ci['code']) : '';
        if ($code !== '') {
            $bycode = $DB->get_record('customcert_issues', ['code' => $code]);
            if ($bycode && (int)$bycode->userid !== $targetuserid) {
                throw new \RuntimeException('customcert_issues.code collision');
            }
        }

        $natkey = 'customcert_issue:' . $targetcertid . ':' . $userkey;
        $existing = $DB->get_record('customcert_issues', [
            'customcertid' => $targetcertid,
            'userid' => $targetuserid,
        ]);

        $srchash = preview_engine::hash_customcert_issue($ci);

        if ($existing) {
            $tgthash = preview_engine::hash_customcert_issue((array)$existing);
            $fresh = preview_engine::check_freshness(
                'customcert_issue',
                $natkey,
                $exporttime,
                (int)($ci['timecreated'] ?? 0),
                (int)$existing->timecreated,
                $srchash,
                $tgthash
            );
            if ($fresh['action'] === 'stale_skip') {
                $gcounts['stale_skipped']++;
                $gsummary['customcert_issues']['stale_skipped']++;
                return;
            }
            if ($fresh['action'] === 'skip') {
                $gcounts['skipped']++;
                $gsummary['customcert_issues']['skipped']++;
                return;
            }
        }

        $rec = new \stdClass();
        $rec->userid = $targetuserid;
        $rec->customcertid = $targetcertid;
        $rec->code = $code;
        $rec->timecreated = isset($ci['timecreated']) ? (int)$ci['timecreated'] : time();
        if (isset($customcertcols['emailed'])) {
            $rec->emailed = isset($ci['emailed']) ? (int)$ci['emailed'] : 0;
        }

        if ($existing) {
            $before = clone $existing;
            $rec->id = (int)$existing->id;
            $DB->update_record('customcert_issues', $rec);
            $targetid = (int)$existing->id;
            $after = $DB->get_record('customcert_issues', ['id' => $targetid]);
            importer::record_tracking($importid, $gkey, 'customcert_issues', $targetid, 'update', $before, $after);
            $gcounts['updated']++;
            $gsummary['customcert_issues']['updated']++;
        } else {
            $targetid = (int)$DB->insert_record('customcert_issues', $rec);
            $after = $DB->get_record('customcert_issues', ['id' => $targetid]);
            importer::record_tracking($importid, $gkey, 'customcert_issues', $targetid, 'insert', null, $after);
            $gcounts['added']++;
            $gsummary['customcert_issues']['added']++;
        }

        importer::upsert_mig_map(
            'customcert_issue',
            $natkey,
            $srcciid,
            $targetid,
            $exporttime,
            (int)($ci['timecreated'] ?? 0),
            $srchash,
            $importid
        );
    }

    /**
     * Translate comma-separated question_answers IDs in question_attempt_step_data._order
     * if every part maps cleanly in $answermap.
     *
     * @param string $rawvalue
     * @param array  $answermap
     * @return string
     */
    private static function translate_order_answers(string $rawvalue, array $answermap): string {
        $parts = explode(',', $rawvalue);
        $mapped = [];
        foreach ($parts as $p) {
            $pt = trim($p);
            if ($pt === '' || !ctype_digit($pt)) {
                return $rawvalue;
            }
            $aid = (int)$pt;
            if (!isset($answermap[$aid])) {
                return $rawvalue;
            }
            $mapped[] = (string)$answermap[$aid];
        }
        return !empty($mapped) ? implode(',', $mapped) : $rawvalue;
    }

    /**
     * Return an empty counter bucket.
     *
     * @return array
     */
    private static function empty_counter(): array {
        return [
            'added' => 0,
            'updated' => 0,
            'skipped' => 0,
            'stale_skipped' => 0,
            'authorized_skipped' => 0,
            'failed' => 0,
        ];
    }

    /**
     * Merge source counter values into destination counter.
     *
     * @param array $dest
     * @param array $src
     * @return void
     */
    private static function merge_counter(array &$dest, array $src): void {
        foreach ($dest as $k => $v) {
            if (isset($src[$k])) {
                $dest[$k] += (int)$src[$k];
            }
        }
    }
}
