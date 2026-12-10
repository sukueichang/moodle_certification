<?php
/**
 * Cross-site context matcher for Site B Certification Data Migration Importer.
 *
 * Matches Site A's data/site_context.json against Site B's existing mapped
 * certification courses, roles, course_modules, quizzes (+ slots/questions/answers),
 * attendance (+ statuses), customcert, and grade_items strictly in read-only mode.
 *
 * Never modifies course, course_modules, quiz, question, customcert_templates,
 * or any AICC protected tables/configs.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\migration;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../course_access_helper.php');

use local_tm_certification\course_access_helper;

class context_matcher {

    /**
     * Resolve Site B's mapped certification courses from plugin configuration.
     *
     * @return array courseid => ['id', 'shortname', 'idnumber', 'fullname', 'levels']
     */
    public static function resolve_target_cert_courses(): array {
        global $DB;

        $levelcfg = [
            'basic' => 'mapping_course_basic',
            'intermediate' => 'mapping_course_intermediate',
            'advanced' => 'mapping_course_advanced',
            'instructor' => course_access_helper::CFG_MAPPING_INSTRUCTOR,
        ];

        $levelsbycourse = [];
        foreach ($levelcfg as $level => $cfgkey) {
            $cid = (int)get_config('local_tm_certification', $cfgkey);
            if ($cid > 0) {
                if (!isset($levelsbycourse[$cid])) {
                    $levelsbycourse[$cid] = [];
                }
                $levelsbycourse[$cid][] = $level;
            }
        }

        if (empty($levelsbycourse)) {
            return [];
        }

        list($insql, $inparams) = $DB->get_in_or_equal(array_keys($levelsbycourse), SQL_PARAMS_NAMED, 'tcid');
        $rows = $DB->get_records_select(
            'course',
            "id {$insql}",
            $inparams,
            'id ASC',
            'id, shortname, idnumber, fullname'
        );

        $out = [];
        foreach ($rows as $row) {
            $cid = (int)$row->id;
            $out[$cid] = [
                'id' => $cid,
                'shortname' => (string)$row->shortname,
                'idnumber' => (string)$row->idnumber,
                'fullname' => (string)$row->fullname,
                'levels' => $levelsbycourse[$cid],
            ];
        }

        return $out;
    }

    /**
     * Match Site A's site_context.json against Site B's existing structure (read-only).
     *
     * @param array $sitecontext Decoded data/site_context.json
     * @return array
     */
    public static function match(array $sitecontext): array {
        global $DB;

        $dbman = $DB->get_manager();
        $errors = [];
        $warnings = [];

        $targetcourses = self::resolve_target_cert_courses();
        $allowedtargetcourseids = array_keys($targetcourses);

        // Index target courses by shortname and by level.
        $targetbyshortname = [];
        $targetbylevel = [];
        foreach ($targetcourses as $tcid => $tc) {
            $sn = strtolower(trim($tc['shortname']));
            if ($sn !== '') {
                $targetbyshortname[$sn] = $tcid;
            }
            foreach ($tc['levels'] as $lv) {
                $targetbylevel[$lv] = $tcid;
            }
        }

        if (empty($targetcourses)) {
            $errors[] = 'No target certification courses are configured on Site B (mapping_course_*).';
        }

        // 1. Courses matching.
        $coursemap = [];
        $srccourses = isset($sitecontext['courses']) && is_array($sitecontext['courses']) ? $sitecontext['courses'] : [];
        foreach ($srccourses as $sc) {
            $scid = isset($sc['id']) ? (int)$sc['id'] : 0;
            if ($scid <= 0) {
                continue;
            }
            $sn = isset($sc['shortname']) ? strtolower(trim((string)$sc['shortname'])) : '';
            $matchedtcid = 0;

            if ($sn !== '' && isset($targetbyshortname[$sn])) {
                $matchedtcid = $targetbyshortname[$sn];
            } else if (!empty($sc['levels']) && is_array($sc['levels'])) {
                foreach ($sc['levels'] as $lv) {
                    $lvstr = (string)$lv;
                    if (isset($targetbylevel[$lvstr])) {
                        $matchedtcid = $targetbylevel[$lvstr];
                        $warnings[] = 'Source course #' . $scid . ' (' . ($sc['shortname'] ?? '') . ') matched by level "' . $lvstr . '" to target course #' . $matchedtcid . '.';
                        break;
                    }
                }
            }

            if ($matchedtcid <= 0 || !isset($targetcourses[$matchedtcid])) {
                $errors[] = 'Source certification course #' . $scid . ' (' . ($sc['shortname'] ?? '') . ') cannot be mapped to any configured Site B certification course.';
                continue;
            }

            $coursemap[$scid] = $matchedtcid;
        }

        // 2. Roles matching (by shortname, no hardcoded role shortnames).
        $rolemap = [];
        $rolebyshortname = [];
        $srcroles = isset($sitecontext['roles']) && is_array($sitecontext['roles']) ? $sitecontext['roles'] : [];
        $targetroles = $DB->get_records('role', null, 'id ASC', 'id, shortname');
        $targetrolebyshort = [];
        foreach ($targetroles as $tr) {
            $targetrolebyshort[(string)$tr->shortname] = (int)$tr->id;
        }

        foreach ($srcroles as $sr) {
            $srid = isset($sr['id']) ? (int)$sr['id'] : 0;
            $sn = isset($sr['shortname']) ? (string)$sr['shortname'] : '';
            if ($sn === '') {
                continue;
            }
            if (isset($targetrolebyshort[$sn])) {
                $trid = $targetrolebyshort[$sn];
                if ($srid > 0) {
                    $rolemap[$srid] = $trid;
                }
                $rolebyshortname[$sn] = $trid;
            } else {
                $warnings[] = 'Source role "' . $sn . '" (#' . $srid . ') does not exist on Site B.';
            }
        }

        // 3. Course modules matching inside mapped target courses.
        $cmmap = [];
        $cmcontextmap = [];
        $targetcmbyid = [];
        $targetcmbyidnum = [];
        $targetcmbyname = [];

        if (!empty($allowedtargetcourseids)) {
            list($cinsql, $cinparams) = $DB->get_in_or_equal($allowedtargetcourseids, SQL_PARAMS_NAMED, 'tcmcid');
            $sql = "SELECT cm.id AS cmid, cm.course, m.name AS modname, cm.instance, cm.idnumber
                      FROM {course_modules} cm
                      JOIN {modules} m ON m.id = cm.module
                     WHERE cm.course {$cinsql}
                       AND cm.deletioninprogress = 0
                  ORDER BY cm.id ASC";
            $tcmrows = $DB->get_records_sql($sql, $cinparams);

            $modinst = [];
            foreach ($tcmrows as $tcm) {
                $mn = (string)$tcm->modname;
                if (!isset($modinst[$mn])) {
                    $modinst[$mn] = [];
                }
                $modinst[$mn][(int)$tcm->instance] = true;
            }

            $instnames = [];
            foreach ($modinst as $mn => $idset) {
                if (!$dbman->table_exists($mn)) {
                    continue;
                }
                $ids = array_keys($idset);
                list($iinsql, $iinparams) = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'tminst');
                try {
                    $mrows = $DB->get_records_select($mn, "id {$iinsql}", $iinparams, '', 'id, name');
                    foreach ($mrows as $mr) {
                        $instnames[$mn . ':' . (int)$mr->id] = (string)$mr->name;
                    }
                } catch (\Throwable $e) {
                    // Ignore module tables without a name column.
                }
            }

            foreach ($tcmrows as $tcm) {
                $tcmid = (int)$tcm->cmid;
                $tcid = (int)$tcm->course;
                $mn = (string)$tcm->modname;
                $inst = (int)$tcm->instance;
                $idnum = trim((string)$tcm->idnumber);
                $iname = isset($instnames[$mn . ':' . $inst]) ? trim($instnames[$mn . ':' . $inst]) : '';

                $targetcmbyid[$tcmid] = [
                    'cmid' => $tcmid,
                    'courseid' => $tcid,
                    'module' => $mn,
                    'instance' => $inst,
                    'idnumber' => $idnum,
                    'name' => $iname,
                ];

                if ($idnum !== '') {
                    $k1 = $tcid . '|' . $mn . '|' . $idnum;
                    if (!isset($targetcmbyidnum[$k1])) {
                        $targetcmbyidnum[$k1] = $tcmid;
                    }
                }
                if ($iname !== '') {
                    $k2 = $tcid . '|' . $mn . '|' . strtolower($iname);
                    if (!isset($targetcmbyname[$k2])) {
                        $targetcmbyname[$k2] = $tcmid;
                    }
                }
            }
        }

        $srccms = isset($sitecontext['course_modules']) && is_array($sitecontext['course_modules'])
            ? $sitecontext['course_modules']
            : [];
        foreach ($srccms as $scm) {
            $scmid = isset($scm['cmid']) ? (int)$scm['cmid'] : 0;
            $scid = isset($scm['courseid']) ? (int)$scm['courseid'] : 0;
            if ($scmid <= 0 || !isset($coursemap[$scid])) {
                continue;
            }
            $tcid = $coursemap[$scid];
            $mn = isset($scm['module']) ? (string)$scm['module'] : '';
            $idnum = isset($scm['idnumber']) ? trim((string)$scm['idnumber']) : '';
            $iname = isset($scm['name']) ? trim((string)$scm['name']) : '';

            $matchedcmid = 0;
            if ($idnum !== '') {
                $k1 = $tcid . '|' . $mn . '|' . $idnum;
                if (isset($targetcmbyidnum[$k1])) {
                    $matchedcmid = $targetcmbyidnum[$k1];
                }
            }
            if ($matchedcmid <= 0 && $iname !== '') {
                $k2 = $tcid . '|' . $mn . '|' . strtolower($iname);
                if (isset($targetcmbyname[$k2])) {
                    $matchedcmid = $targetcmbyname[$k2];
                }
            }

            if ($matchedcmid > 0) {
                $cmmap[$scmid] = $matchedcmid;
                $ctx = \context_module::instance($matchedcmid, IGNORE_MISSING);
                if ($ctx && !empty($ctx->id)) {
                    $cmcontextmap[$scmid] = (int)$ctx->id;
                }
            } else {
                $warnings[] = 'Source course_module #' . $scmid . ' (' . $mn . ': ' . $iname . ') not found in target course #' . $tcid . '.';
            }
        }

        // 4. Quizzes matching & structural validation.
        $quizmap = [];
        $quizvalid = [];
        $quizerrors = [];
        $questionmap = [];
        $answermap = [];

        $targetquizzes = [];
        $targetquizbyname = [];
        $targetslotsbyquiz = [];
        $targetanswersbyq = [];

        if (!empty($allowedtargetcourseids) && $dbman->table_exists('quiz')) {
            list($cinsql, $cinparams) = $DB->get_in_or_equal($allowedtargetcourseids, SQL_PARAMS_NAMED, 'tqcid');
            $tqrows = $DB->get_records_select(
                'quiz',
                "course {$cinsql}",
                $cinparams,
                'id ASC',
                'id, course, name, grade, sumgrades'
            );
            $tqids = [];
            foreach ($tqrows as $tq) {
                $tqid = (int)$tq->id;
                $tqids[] = $tqid;
                $targetquizzes[$tqid] = $tq;
                $nk = (int)$tq->course . '|' . strtolower(trim((string)$tq->name));
                if (!isset($targetquizbyname[$nk])) {
                    $targetquizbyname[$nk] = $tqid;
                }
            }

            if (!empty($tqids)) {
                list($qinsql, $qinparams) = $DB->get_in_or_equal($tqids, SQL_PARAMS_NAMED, 'tslqid');
                $slsql = "SELECT qs.id, qs.quizid, qs.slot, qs.questionid, qs.maxmark,
                                 q.stamp, q.version, q.qtype, q.name AS questionname
                            FROM {quiz_slots} qs
                       LEFT JOIN {question} q ON q.id = qs.questionid
                           WHERE qs.quizid {$qinsql}
                        ORDER BY qs.quizid ASC, qs.slot ASC";
                $tqquestionids = [];
                foreach ($DB->get_records_sql($slsql, $qinparams) as $sl) {
                    $tqid = (int)$sl->quizid;
                    if (!isset($targetslotsbyquiz[$tqid])) {
                        $targetslotsbyquiz[$tqid] = [];
                    }
                    $targetslotsbyquiz[$tqid][(int)$sl->slot] = $sl;
                    if (!empty($sl->questionid)) {
                        $tqquestionids[(int)$sl->questionid] = true;
                    }
                }

                if (!empty($tqquestionids)) {
                    list($ainsql, $ainparams) = $DB->get_in_or_equal(array_keys($tqquestionids), SQL_PARAMS_NAMED, 'tansq');
                    $arows = $DB->get_records_select(
                        'question_answers',
                        "question {$ainsql}",
                        $ainparams,
                        'question ASC, id ASC',
                        'id, question, answer, fraction'
                    );
                    foreach ($arows as $ar) {
                        $qid = (int)$ar->question;
                        if (!isset($targetanswersbyq[$qid])) {
                            $targetanswersbyq[$qid] = [];
                        }
                        $targetanswersbyq[$qid][] = [
                            'id' => (int)$ar->id,
                            'fraction' => (string)$ar->fraction,
                            'answer_sha256' => hash('sha256', trim((string)$ar->answer)),
                        ];
                    }
                }
            }
        }

        $srcquizzes = isset($sitecontext['quizzes']) && is_array($sitecontext['quizzes']) ? $sitecontext['quizzes'] : [];
        foreach ($srcquizzes as $sq) {
            $sqid = isset($sq['id']) ? (int)$sq['id'] : 0;
            $scid = isset($sq['courseid']) ? (int)$sq['courseid'] : 0;
            $scmid = isset($sq['cmid']) ? (int)$sq['cmid'] : 0;
            if ($sqid <= 0) {
                continue;
            }
            $qerrs = [];
            if (!isset($coursemap[$scid])) {
                $qerrs[] = 'Source quiz #' . $sqid . ' belongs to unmapped course #' . $scid . '.';
                $quizvalid[$sqid] = false;
                $quizerrors[$sqid] = $qerrs;
                continue;
            }
            $tcid = $coursemap[$scid];

            $tqid = 0;
            if ($scmid > 0 && isset($cmmap[$scmid]) && isset($targetcmbyid[$cmmap[$scmid]])) {
                $tcm = $targetcmbyid[$cmmap[$scmid]];
                if ($tcm['module'] === 'quiz' && isset($targetquizzes[$tcm['instance']])) {
                    $tqid = (int)$tcm['instance'];
                }
            }
            if ($tqid <= 0) {
                $nk = $tcid . '|' . strtolower(trim((string)($sq['name'] ?? '')));
                if (isset($targetquizbyname[$nk])) {
                    $tqid = $targetquizbyname[$nk];
                }
            }

            if ($tqid <= 0 || !isset($targetquizzes[$tqid])) {
                $qerrs[] = 'Target quiz not found in course #' . $tcid . ' for source quiz #' . $sqid . ' (' . ($sq['name'] ?? '') . ').';
                $quizvalid[$sqid] = false;
                $quizerrors[$sqid] = $qerrs;
                continue;
            }

            $quizmap[$sqid] = $tqid;
            $tq = $targetquizzes[$tqid];

            // Validate grade & sumgrades.
            if (abs((float)($sq['grade'] ?? 0) - (float)$tq->grade) > 0.0001) {
                $qerrs[] = 'Quiz #' . $sqid . ' grade mismatch (source=' . ($sq['grade'] ?? '') . ', target=' . $tq->grade . ').';
            }
            if (abs((float)($sq['sumgrades'] ?? 0) - (float)$tq->sumgrades) > 0.0001) {
                $qerrs[] = 'Quiz #' . $sqid . ' sumgrades mismatch (source=' . ($sq['sumgrades'] ?? '') . ', target=' . $tq->sumgrades . ').';
            }

            // Validate slots, questions, and answers.
            $srcslots = isset($sq['slots']) && is_array($sq['slots']) ? $sq['slots'] : [];
            $tgtslots = isset($targetslotsbyquiz[$tqid]) ? $targetslotsbyquiz[$tqid] : [];

            if (count($srcslots) !== count($tgtslots)) {
                $qerrs[] = 'Quiz #' . $sqid . ' slot count mismatch (source=' . count($srcslots) . ', target=' . count($tgtslots) . ').';
            } else {
                $localqmap = [];
                $localamap = [];
                foreach ($srcslots as $ssl) {
                    $slotnum = isset($ssl['slot']) ? (int)$ssl['slot'] : 0;
                    if (!isset($tgtslots[$slotnum])) {
                        $qerrs[] = 'Quiz #' . $sqid . ' missing target slot ' . $slotnum . '.';
                        continue;
                    }
                    $tsl = $tgtslots[$slotnum];
                    $srcstamp = (string)($ssl['stamp'] ?? '');
                    $srcver = (string)($ssl['version'] ?? '');
                    $srcqtype = (string)($ssl['qtype'] ?? '');
                    $tgtstamp = (string)$tsl->stamp;
                    $tgtver = (string)$tsl->version;
                    $tgtqtype = (string)$tsl->qtype;

                    if ($srcstamp !== $tgtstamp || $srcver !== $tgtver || $srcqtype !== $tgtqtype) {
                        $qerrs[] = 'Quiz #' . $sqid . ' slot ' . $slotnum . ' question mismatch (source=' . $srcqtype . '/' . $srcstamp . '/' . $srcver . ', target=' . $tgtqtype . '/' . $tgtstamp . '/' . $tgtver . ').';
                        continue;
                    }

                    $srcqid = isset($ssl['questionid']) ? (int)$ssl['questionid'] : 0;
                    $tgtqid = (int)$tsl->questionid;
                    if ($srcqid > 0 && $tgtqid > 0) {
                        $localqmap[$srcqid] = $tgtqid;
                    }

                    // Validate question_answers.
                    $srcans = isset($ssl['answers']) && is_array($ssl['answers']) ? $ssl['answers'] : [];
                    $tgtans = isset($targetanswersbyq[$tgtqid]) ? $targetanswersbyq[$tgtqid] : [];
                    if (count($srcans) !== count($tgtans)) {
                        $qerrs[] = 'Quiz #' . $sqid . ' slot ' . $slotnum . ' answer count mismatch (source=' . count($srcans) . ', target=' . count($tgtans) . ').';
                        continue;
                    }

                    // Match answers by (answer_sha256, fraction) preserving 1-to-1 pairing.
                    $usedtgt = [];
                    foreach ($srcans as $sa) {
                        $sasha = (string)($sa['answer_sha256'] ?? '');
                        $safrac = (float)($sa['fraction'] ?? 0);
                        $matchedtaid = 0;
                        foreach ($tgtans as $idx => $ta) {
                            if (isset($usedtgt[$idx])) {
                                continue;
                            }
                            if ($ta['answer_sha256'] === $sasha && abs((float)$ta['fraction'] - $safrac) <= 0.0001) {
                                $usedtgt[$idx] = true;
                                $matchedtaid = (int)$ta['id'];
                                break;
                            }
                        }
                        if ($matchedtaid <= 0) {
                            $qerrs[] = 'Quiz #' . $sqid . ' slot ' . $slotnum . ' answer hash/fraction mismatch for source answer #' . ($sa['id'] ?? 0) . '.';
                        } else if (!empty($sa['id'])) {
                            $localamap[(int)$sa['id']] = $matchedtaid;
                        }
                    }
                }

                if (empty($qerrs)) {
                    foreach ($localqmap as $k => $v) {
                        $questionmap[$k] = $v;
                    }
                    foreach ($localamap as $k => $v) {
                        $answermap[$k] = $v;
                    }
                }
            }

            $quizvalid[$sqid] = empty($qerrs);
            $quizerrors[$sqid] = $qerrs;
            if (!empty($qerrs)) {
                $warnings[] = 'Quiz #' . $sqid . ' (' . ($sq['name'] ?? '') . ') failed structural validation: ' . implode(' ', $qerrs);
            }
        }

        // 5. Attendance matching & statuses mapping.
        $attendancemap = [];
        $attstatusmap = [];
        $attacronymmap = [];

        $targetatts = [];
        $targetattbyname = [];
        $targetattstatuses = [];

        if (!empty($allowedtargetcourseids) && $dbman->table_exists('attendance') && $dbman->table_exists('attendance_statuses')) {
            list($cinsql, $cinparams) = $DB->get_in_or_equal($allowedtargetcourseids, SQL_PARAMS_NAMED, 'tatcid');
            $tarows = $DB->get_records_select('attendance', "course {$cinsql}", $cinparams, 'id ASC', 'id, course, name');
            $taids = [];
            foreach ($tarows as $ta) {
                $taid = (int)$ta->id;
                $taids[] = $taid;
                $targetatts[$taid] = $ta;
                $nk = (int)$ta->course . '|' . strtolower(trim((string)$ta->name));
                if (!isset($targetattbyname[$nk])) {
                    $targetattbyname[$nk] = $taid;
                }
            }

            if (!empty($taids)) {
                list($ainsql, $ainparams) = $DB->get_in_or_equal($taids, SQL_PARAMS_NAMED, 'tastaid');
                $strows = $DB->get_records_select(
                    'attendance_statuses',
                    "attendanceid {$ainsql}",
                    $ainparams,
                    'attendanceid ASC, deleted ASC, id ASC',
                    'id, attendanceid, acronym, deleted, visible'
                );
                foreach ($strows as $sr) {
                    $taid = (int)$sr->attendanceid;
                    $acr = trim((string)$sr->acronym);
                    if (!isset($targetattstatuses[$taid])) {
                        $targetattstatuses[$taid] = [];
                    }
                    // Prefer non-deleted (ordered by deleted ASC, id ASC).
                    if ($acr !== '' && !isset($targetattstatuses[$taid][$acr])) {
                        $targetattstatuses[$taid][$acr] = (int)$sr->id;
                    }
                }
            }
        }

        $srcatts = isset($sitecontext['attendance']) && is_array($sitecontext['attendance']) ? $sitecontext['attendance'] : [];
        foreach ($srcatts as $sa) {
            $said = isset($sa['id']) ? (int)$sa['id'] : 0;
            $scid = isset($sa['courseid']) ? (int)$sa['courseid'] : 0;
            $scmid = isset($sa['cmid']) ? (int)$sa['cmid'] : 0;
            if ($said <= 0 || !isset($coursemap[$scid])) {
                continue;
            }
            $tcid = $coursemap[$scid];

            $taid = 0;
            if ($scmid > 0 && isset($cmmap[$scmid]) && isset($targetcmbyid[$cmmap[$scmid]])) {
                $tcm = $targetcmbyid[$cmmap[$scmid]];
                if ($tcm['module'] === 'attendance' && isset($targetatts[$tcm['instance']])) {
                    $taid = (int)$tcm['instance'];
                }
            }
            if ($taid <= 0) {
                $nk = $tcid . '|' . strtolower(trim((string)($sa['name'] ?? '')));
                if (isset($targetattbyname[$nk])) {
                    $taid = $targetattbyname[$nk];
                }
            }

            if ($taid <= 0) {
                $warnings[] = 'Target attendance activity not found in course #' . $tcid . ' for source attendance #' . $said . ' (' . ($sa['name'] ?? '') . ').';
                continue;
            }

            $attendancemap[$said] = $taid;
            $attacronymmap[$taid] = isset($targetattstatuses[$taid]) ? $targetattstatuses[$taid] : [];
            $attstatusmap[$said] = [];

            $srcstatuses = isset($sa['statuses']) && is_array($sa['statuses']) ? $sa['statuses'] : [];
            foreach ($srcstatuses as $sst) {
                $sstid = isset($sst['id']) ? (int)$sst['id'] : 0;
                $acr = isset($sst['acronym']) ? trim((string)$sst['acronym']) : '';
                if ($sstid > 0 && $acr !== '' && isset($attacronymmap[$taid][$acr])) {
                    $attstatusmap[$said][$sstid] = $attacronymmap[$taid][$acr];
                }
            }
        }

        // 6. Customcert matching.
        $customcertmap = [];
        $targetcerts = [];
        $targetcertbyname = [];

        if (!empty($allowedtargetcourseids) && $dbman->table_exists('customcert')) {
            list($cinsql, $cinparams) = $DB->get_in_or_equal($allowedtargetcourseids, SQL_PARAMS_NAMED, 'tccid');
            $tcrows = $DB->get_records_select('customcert', "course {$cinsql}", $cinparams, 'id ASC', 'id, course, name');
            foreach ($tcrows as $tc) {
                $tccid = (int)$tc->id;
                $targetcerts[$tccid] = $tc;
                $nk = (int)$tc->course . '|' . strtolower(trim((string)$tc->name));
                if (!isset($targetcertbyname[$nk])) {
                    $targetcertbyname[$nk] = $tccid;
                }
            }
        }

        $srccerts = isset($sitecontext['customcert']) && is_array($sitecontext['customcert']) ? $sitecontext['customcert'] : [];
        foreach ($srccerts as $scc) {
            $sccid = isset($scc['id']) ? (int)$scc['id'] : 0;
            $scid = isset($scc['courseid']) ? (int)$scc['courseid'] : 0;
            $scmid = isset($scc['cmid']) ? (int)$scc['cmid'] : 0;
            if ($sccid <= 0 || !isset($coursemap[$scid])) {
                continue;
            }
            $tcid = $coursemap[$scid];

            $tccid = 0;
            if ($scmid > 0 && isset($cmmap[$scmid]) && isset($targetcmbyid[$cmmap[$scmid]])) {
                $tcm = $targetcmbyid[$cmmap[$scmid]];
                if ($tcm['module'] === 'customcert' && isset($targetcerts[$tcm['instance']])) {
                    $tccid = (int)$tcm['instance'];
                }
            }
            if ($tccid <= 0) {
                $nk = $tcid . '|' . strtolower(trim((string)($scc['name'] ?? '')));
                if (isset($targetcertbyname[$nk])) {
                    $tccid = $targetcertbyname[$nk];
                }
            }

            if ($tccid > 0) {
                $customcertmap[$sccid] = $tccid;
            } else {
                $warnings[] = 'Target customcert activity not found in course #' . $tcid . ' for source customcert #' . $sccid . ' (' . ($scc['name'] ?? '') . ').';
            }
        }

        // 7. Grade items matching.
        $gradeitemmap = [];
        $targetgibymod = [];
        $targetgibyother = [];
        $targetgicourse = [];

        if (!empty($allowedtargetcourseids)) {
            list($cinsql, $cinparams) = $DB->get_in_or_equal($allowedtargetcourseids, SQL_PARAMS_NAMED, 'tgicid');
            $tgirows = $DB->get_records_select(
                'grade_items',
                "courseid {$cinsql}",
                $cinparams,
                'id ASC',
                'id, courseid, itemtype, itemmodule, iteminstance, itemnumber, itemname, idnumber'
            );
            foreach ($tgirows as $tgi) {
                $tgiid = (int)$tgi->id;
                $tcid = (int)$tgi->courseid;
                $itype = (string)$tgi->itemtype;
                $imod = (string)$tgi->itemmodule;
                $iinst = (int)$tgi->iteminstance;
                $inum = (int)$tgi->itemnumber;
                $idnum = trim((string)$tgi->idnumber);
                $iname = strtolower(trim((string)$tgi->itemname));

                if ($itype === 'mod') {
                    $mk = $tcid . '|' . $imod . '|' . $iinst . '|' . $inum;
                    if (!isset($targetgibymod[$mk])) {
                        $targetgibymod[$mk] = $tgiid;
                    }
                } else if ($itype === 'course') {
                    if (!isset($targetgicourse[$tcid])) {
                        $targetgicourse[$tcid] = $tgiid;
                    }
                } else {
                    $ok = $tcid . '|' . $itype . '|' . $idnum . '|' . $iname;
                    if (!isset($targetgibyother[$ok])) {
                        $targetgibyother[$ok] = $tgiid;
                    }
                }
            }
        }

        $srcgis = isset($sitecontext['grade_items']) && is_array($sitecontext['grade_items']) ? $sitecontext['grade_items'] : [];
        foreach ($srcgis as $sgi) {
            $sgiid = isset($sgi['id']) ? (int)$sgi['id'] : 0;
            $scid = isset($sgi['courseid']) ? (int)$sgi['courseid'] : 0;
            if ($sgiid <= 0 || !isset($coursemap[$scid])) {
                continue;
            }
            $tcid = $coursemap[$scid];
            $itype = isset($sgi['itemtype']) ? (string)$sgi['itemtype'] : '';
            $imod = isset($sgi['itemmodule']) ? (string)$sgi['itemmodule'] : '';
            $sinst = isset($sgi['iteminstance']) ? (int)$sgi['iteminstance'] : 0;
            $inum = isset($sgi['itemnumber']) ? (int)$sgi['itemnumber'] : 0;
            $idnum = isset($sgi['idnumber']) ? trim((string)$sgi['idnumber']) : '';
            $iname = isset($sgi['itemname']) ? strtolower(trim((string)$sgi['itemname'])) : '';

            $matchedgiid = 0;
            if ($itype === 'mod') {
                $tinst = 0;
                if ($imod === 'quiz' && isset($quizmap[$sinst])) {
                    $tinst = $quizmap[$sinst];
                } else if ($imod === 'attendance' && isset($attendancemap[$sinst])) {
                    $tinst = $attendancemap[$sinst];
                } else if ($imod === 'customcert' && isset($customcertmap[$sinst])) {
                    $tinst = $customcertmap[$sinst];
                }
                if ($tinst > 0) {
                    $mk = $tcid . '|' . $imod . '|' . $tinst . '|' . $inum;
                    if (isset($targetgibymod[$mk])) {
                        $matchedgiid = $targetgibymod[$mk];
                    }
                }
            } else if ($itype === 'course') {
                if (isset($targetgicourse[$tcid])) {
                    $matchedgiid = $targetgicourse[$tcid];
                }
            } else {
                $ok = $tcid . '|' . $itype . '|' . $idnum . '|' . $iname;
                if (isset($targetgibyother[$ok])) {
                    $matchedgiid = $targetgibyother[$ok];
                }
            }

            if ($matchedgiid > 0) {
                $gradeitemmap[$sgiid] = $matchedgiid;
            } else {
                $warnings[] = 'Target grade_item not found in course #' . $tcid . ' for source grade_item #' . $sgiid . ' (' . $itype . '/' . $imod . ').';
            }
        }

        return [
            'ok' => empty($errors),
            'errors' => $errors,
            'warnings' => $warnings,
            'course_map' => $coursemap,
            'allowed_target_courseids' => $allowedtargetcourseids,
            'role_map' => $rolemap,
            'role_by_shortname' => $rolebyshortname,
            'cm_map' => $cmmap,
            'cm_context_map' => $cmcontextmap,
            'quiz_map' => $quizmap,
            'quiz_valid' => $quizvalid,
            'quiz_errors' => $quizerrors,
            'question_map' => $questionmap,
            'answer_map' => $answermap,
            'attendance_map' => $attendancemap,
            'att_status_map' => $attstatusmap,
            'att_acronym_map' => $attacronymmap,
            'customcert_map' => $customcertmap,
            'grade_item_map' => $gradeitemmap,
        ];
    }

    /**
     * Compute a deterministic SHA-256 fingerprint of key Site B tables to detect
     * state drift between preview and execution (#9).
     *
     * @return string 64-char hex SHA-256
     */
    public static function compute_state_fingerprint(): string {
        global $DB;

        $dbman = $DB->get_manager();
        $tables = [
            'user' => 'timemodified',
            'local_tm_cert_venues' => 'timemodified',
            'local_tm_cert_sessions' => 'timemodified',
            'local_tm_cert_enrols' => 'timemodified',
            'local_tm_cert_apps' => 'timemodified',
            'local_tm_cert_candidates' => 'timecreated',
            'local_tm_cert_mig_imp' => 'timecreated',
            'local_tm_cert_mig_map' => 'timemodified',
        ];

        $parts = [];
        foreach ($tables as $tbl => $timecol) {
            if (!$dbman->table_exists($tbl)) {
                $parts[$tbl] = ['exists' => 0];
                continue;
            }
            $sql = "SELECT COUNT(1) AS cnt, COALESCE(MAX(id), 0) AS maxid, COALESCE(MAX({$timecol}), 0) AS maxts
                      FROM {{$tbl}}";
            try {
                $rec = $DB->get_record_sql($sql);
                $parts[$tbl] = [
                    'cnt' => $rec ? (int)$rec->cnt : 0,
                    'maxid' => $rec ? (int)$rec->maxid : 0,
                    'maxts' => $rec ? (int)$rec->maxts : 0,
                ];
            } catch (\Throwable $e) {
                $parts[$tbl] = ['err' => 1];
            }
        }

        return hash('sha256', json_encode($parts));
    }
}
