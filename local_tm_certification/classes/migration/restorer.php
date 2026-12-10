<?php
/**
 * Safe Batch Restorer for Site B Certification Data Migration (Stage 3).
 *
 * Verifies post-import integrity (no later overlapping batches, unchanged
 * afterhash on tracked DB rows and files, no subsequent dependent records on
 * newly inserted users or sessions) before reversing a batch in a delegated
 * transaction.
 *
 * NEVER modifies AICC protected tables (local_tm_cert_niduniq is read-only
 * during dependent-record safety checks).
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\migration;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/importer.php');

class restorer {

    /**
     * Maximum number of blocker messages returned by check_restore_safety().
     */
    const MAX_BLOCKERS = 100;

    /**
     * Verify whether an import batch can be safely restored.
     *
     * @param int $importid
     * @return array ['safe' => bool, 'blockers' => string[], 'counts' => array]
     */
    public static function check_restore_safety(int $importid): array {
        global $DB;

        $emptycounts = [
            'inserts' => 0,
            'updates' => 0,
            'files' => 0,
            'total' => 0,
        ];

        $batch = $DB->get_record('local_tm_cert_mig_imp', ['id' => $importid]);
        if (!$batch) {
            return [
                'safe' => false,
                'blockers' => ['Import batch #' . $importid . ' not found.'],
                'counts' => $emptycounts,
            ];
        }

        $blockers = [];
        $overflow = 0;
        $addblocker = function (string $msg) use (&$blockers, &$overflow): void {
            if (count($blockers) < self::MAX_BLOCKERS) {
                $blockers[] = $msg;
            } else {
                $overflow++;
            }
        };

        if ((string)$batch->restorestatus !== 'none') {
            $addblocker('Import batch #' . $importid . ' has already been restored (status: ' . $batch->restorestatus . ').');
        }

        if (!in_array((string)$batch->status, ['completed', 'partial'], true)) {
            $addblocker('Import batch #' . $importid . ' status is not restorable (' . $batch->status . ').');
        }

        $tracks = $DB->get_records('local_tm_cert_mig_trk', ['importid' => $importid], 'id DESC');
        if (empty($tracks)) {
            $addblocker('No tracked changes exist for this import batch.');
            return [
                'safe' => false,
                'blockers' => $blockers,
                'counts' => $emptycounts,
            ];
        }

        $trackedbytable = [];
        $inserts = 0;
        $updates = 0;
        $files = 0;
        $insertedusers = [];
        $insertedsessions = [];

        foreach ($tracks as $trk) {
            $tname = (string)$trk->tablename;
            $rid = (int)$trk->recordid;
            if (!isset($trackedbytable[$tname])) {
                $trackedbytable[$tname] = [];
            }
            $trackedbytable[$tname][$rid] = true;

            if ($trk->action === 'file_insert') {
                $files++;
            } else if ($trk->action === 'insert') {
                $inserts++;
                if ($tname === 'user') {
                    $insertedusers[$rid] = true;
                } else if ($tname === 'local_tm_cert_sessions') {
                    $insertedsessions[$rid] = true;
                }
            } else if ($trk->action === 'update') {
                $updates++;
            }
        }

        // Check 1: Later non-restored batch overlap.
        $sql = "SELECT t.id, t.importid, t.tablename, t.recordid
                  FROM {local_tm_cert_mig_trk} t
                  JOIN {local_tm_cert_mig_imp} imp ON imp.id = t.importid
                 WHERE imp.id > :impid
                   AND imp.restorestatus = 'none'
                   AND imp.status IN ('completed', 'partial')";
        $latertracks = $DB->get_records_sql($sql, ['impid' => $importid]);
        $seenoverlap = [];
        foreach ($latertracks as $lt) {
            $tname = (string)$lt->tablename;
            $rid = (int)$lt->recordid;
            if (isset($trackedbytable[$tname][$rid])) {
                $okey = (int)$lt->importid . '|' . $tname . '|' . $rid;
                if (!isset($seenoverlap[$okey])) {
                    $seenoverlap[$okey] = true;
                    $addblocker(
                        'Later non-restored import batch #' . (int)$lt->importid .
                        ' also modified ' . $tname . '#' . $rid . '.'
                    );
                }
            }
        }

        // Check 2: Post-import modification / deletion via afterhash.
        // $tracks is ordered id DESC, so the first entry seen per (tablename, recordid) is the latest.
        $checkedlatest = [];
        $fs = null;
        foreach ($tracks as $trk) {
            $tname = (string)$trk->tablename;
            $rid = (int)$trk->recordid;

            if ($trk->action === 'update') {
                $before = json_decode((string)$trk->beforejson, true);
                if (!is_array($before)) {
                    $addblocker(
                        'Tracking row #' . (int)$trk->id . ' (' . $tname . '#' . $rid . ') has invalid beforejson.'
                    );
                }
            }

            $key = $tname . ':' . $rid;
            if (isset($checkedlatest[$key])) {
                continue;
            }
            $checkedlatest[$key] = true;

            if ($trk->action === 'file_insert' && $tname === 'files') {
                if ($fs === null) {
                    $fs = get_file_storage();
                }
                $sf = $fs->get_file_by_id($rid);
                if (!$sf) {
                    $addblocker('File #' . $rid . ' was deleted after import.');
                } else if ((string)$sf->get_contenthash() !== (string)$trk->afterhash) {
                    $addblocker('File #' . $rid . ' was modified after import.');
                }
            } else {
                $cur = $DB->get_record($tname, ['id' => $rid]);
                if (!$cur) {
                    $addblocker('Record ' . $tname . '#' . $rid . ' was deleted after import.');
                } else if (importer::row_hash((array)$cur) !== (string)$trk->afterhash) {
                    $addblocker('Record ' . $tname . '#' . $rid . ' was modified after import.');
                }
            }
        }

        // Check 3: Subsequent dependent records on newly inserted user or local_tm_cert_sessions.
        $dbman = $DB->get_manager();
        $tableexists = [];
        $hasTable = function (string $t) use ($dbman, &$tableexists): bool {
            if (!isset($tableexists[$t])) {
                $tableexists[$t] = $dbman->table_exists($t);
            }
            return $tableexists[$t];
        };

        $userdeptables = [
            'local_tm_cert_enrols' => 'userid',
            'quiz_attempts' => 'userid',
            'customcert_issues' => 'userid',
            'local_tm_cert_niduniq' => 'userid',
            'local_tm_cert_sessions' => 'instructorid',
        ];

        foreach (array_keys($insertedusers) as $uid) {
            foreach ($userdeptables as $t => $col) {
                if (!$hasTable($t)) {
                    continue;
                }
                $rows = $DB->get_records($t, [$col => $uid], '', 'id');
                foreach ($rows as $row) {
                    $rid = (int)$row->id;
                    if (!isset($trackedbytable[$t][$rid])) {
                        $addblocker('User #' . $uid . ' has subsequent dependent record ' . $t . '#' . $rid . '.');
                    }
                }
            }

            if ($hasTable('local_tm_cert_apps')) {
                $rows = $DB->get_records_select(
                    'local_tm_cert_apps',
                    'applicantid = :uid1 OR instructorid = :uid2',
                    ['uid1' => $uid, 'uid2' => $uid],
                    '',
                    'id'
                );
                foreach ($rows as $row) {
                    $rid = (int)$row->id;
                    if (!isset($trackedbytable['local_tm_cert_apps'][$rid])) {
                        $addblocker('User #' . $uid . ' has subsequent dependent record local_tm_cert_apps#' . $rid . '.');
                    }
                }
            }
        }

        $sessiondeptables = [
            'local_tm_cert_enrols' => 'sessionid',
            'local_tm_cert_rollcall' => 'sessionid',
            'local_tm_cert_apps' => 'sessionid',
        ];

        foreach (array_keys($insertedsessions) as $sid) {
            foreach ($sessiondeptables as $t => $col) {
                if (!$hasTable($t)) {
                    continue;
                }
                $rows = $DB->get_records($t, [$col => $sid], '', 'id');
                foreach ($rows as $row) {
                    $rid = (int)$row->id;
                    if (!isset($trackedbytable[$t][$rid])) {
                        $addblocker('Session #' . $sid . ' has subsequent dependent record ' . $t . '#' . $rid . '.');
                    }
                }
            }
        }

        if ($overflow > 0) {
            $blockers[] = '... and ' . $overflow . ' more blocker(s) omitted.';
        }

        return [
            'safe' => empty($blockers),
            'blockers' => $blockers,
            'counts' => [
                'inserts' => $inserts,
                'updates' => $updates,
                'files' => $files,
                'total' => count($tracks),
            ],
        ];
    }

    /**
     * Restore a previously imported batch if safety checks pass.
     *
     * @param int $importid
     * @param int $actorid
     * @return array
     * @throws \moodle_exception
     * @throws \RuntimeException
     */
    public static function restore_batch(int $importid, int $actorid): array {
        global $DB;

        $lockfactory = \core\lock\lock_config::get_lock_factory('local_tm_certification');
        $lock = $lockfactory->get_lock('migration_import', 10);
        if (!$lock) {
            throw new \moodle_exception('mig_imp_err_locked', 'local_tm_certification');
        }

        try {
            $safety = self::check_restore_safety($importid);
            if (empty($safety['safe'])) {
                $detail = implode('; ', array_slice($safety['blockers'], 0, 5));
                throw new \moodle_exception('mig_imp_err_restore_unsafe', 'local_tm_certification', '', $detail);
            }

            $tracks = $DB->get_records('local_tm_cert_mig_trk', ['importid' => $importid], 'id DESC');
            $transaction = $DB->start_delegated_transaction();

            $fileids_to_delete = [];
            $deleted = 0;
            $reverted = 0;
            $filesdeleted = 0;

            foreach ($tracks as $trk) {
                $tname = (string)$trk->tablename;
                $rid = (int)$trk->recordid;

                if ($trk->action === 'file_insert' && $tname === 'files') {
                    $fileids_to_delete[] = $rid;
                } else if ($trk->action === 'insert') {
                    $DB->delete_records($tname, ['id' => $rid]);
                    $deleted++;
                } else if ($trk->action === 'update') {
                    $before = json_decode((string)$trk->beforejson, true);
                    if (!is_array($before)) {
                        throw new \RuntimeException('Corrupted beforejson');
                    }
                    $obj = (object)$before;
                    $obj->id = $rid;
                    $DB->update_record($tname, $obj);
                    $reverted++;
                }
            }

            $DB->delete_records('local_tm_cert_mig_map', ['lastimportid' => $importid]);

            $impupd = new \stdClass();
            $impupd->id = $importid;
            $impupd->restorestatus = 'restored';
            $impupd->restoredby = $actorid;
            $impupd->timerestored = time();
            $DB->update_record('local_tm_cert_mig_imp', $impupd);

            $transaction->allow_commit();

            if (!empty($fileids_to_delete)) {
                $fs = get_file_storage();
                foreach ($fileids_to_delete as $fid) {
                    $sf = $fs->get_file_by_id($fid);
                    if ($sf) {
                        $sf->delete();
                        $filesdeleted++;
                    }
                }
            }

            return [
                'ok' => true,
                'import_id' => $importid,
                'deleted' => $deleted,
                'reverted' => $reverted,
                'files_deleted' => $filesdeleted,
            ];
        } finally {
            $lock->release();
        }
    }
}
