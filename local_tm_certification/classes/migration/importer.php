<?php
/**
 * Transactional Site B Certification Data Migration Importer (Stage 2A).
 *
 * Executes validated migration packages (MIGRATION_CONTRACT_V1 v1.0.0) in
 * isolated delegated transactions (Groups 1-4 here, Group 5 via importer_quiz_gac),
 * with pre-import encrypted backup (#11), freshness/stale protection (#8),
 * per-record change tracking for safe restore, and strict AICC protection.
 *
 * NEVER modifies course, course_modules, quiz, question, customcert_templates,
 * or any AICC protected tables/fields/configs.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\migration;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/archive_store.php');
require_once(__DIR__ . '/package_validator.php');
require_once(__DIR__ . '/context_matcher.php');
require_once(__DIR__ . '/preview_engine.php');
require_once(__DIR__ . '/importer_quiz_gac.php');

class importer {

    /**
     * Master execution feature flag (can be disabled on project sunset while
     * preserving archive history, logs, and safe restore).
     */
    const MIGRATION_EXECUTION_ENABLED = true;

    /**
     * Compute deterministic SHA-256 hash of sorted scalar/null fields in a row.
     *
     * @param array $row
     * @return string 64-char lowercase hex SHA-256
     */
    public static function row_hash(array $row): string {
        $norm = [];
        foreach ($row as $k => $v) {
            if ($v === null) {
                $norm[(string)$k] = null;
            } else if (is_scalar($v)) {
                $norm[(string)$k] = (string)$v;
            }
        }
        ksort($norm, SORT_STRING);
        $json = json_encode($norm, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return hash('sha256', (string)$json);
    }

    /**
     * Sanitize error messages by redacting emails and password hashes and
     * truncating to 1000 characters.
     *
     * @param string $message
     * @return string
     */
    public static function sanitize_error(string $message): string {
        $clean = preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', '[REDACTED_EMAIL]', $message);
        if ($clean === null) {
            $clean = $message;
        }
        $clean = preg_replace('/(?:\$2y\$|\$2a\$|\$P\$|\$6\$)[^\s"\',;)\]}]+/', '[REDACTED_HASH]', $clean);
        if ($clean === null) {
            $clean = '';
        }
        if (strlen($clean) > 1000) {
            $clean = substr($clean, 0, 997) . '...';
        }
        return $clean;
    }

    /**
     * Insert a per-record change tracking row into local_tm_cert_mig_trk.
     *
     * @param int         $importid
     * @param string      $groupkey
     * @param string      $tablename
     * @param int         $recordid
     * @param string      $action            'insert' | 'update' | 'file_insert'
     * @param mixed       $beforeobj         Original DB record before update
     * @param mixed       $afterobj          DB record after insert/update
     * @param string|null $explicit_afterhash Optional explicit afterhash override
     * @return void
     */
    public static function record_tracking(
        int $importid,
        string $groupkey,
        string $tablename,
        int $recordid,
        string $action,
        $beforeobj = null,
        $afterobj = null,
        ?string $explicit_afterhash = null
    ): void {
        global $DB;

        $beforejson = null;
        if ($action === 'update' && $beforeobj !== null) {
            $beforejson = json_encode((array)$beforeobj, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        if ($explicit_afterhash !== null) {
            $afterhash = $explicit_afterhash;
        } else if ($afterobj !== null) {
            $afterhash = self::row_hash((array)$afterobj);
        } else {
            $afterhash = null;
        }

        $rec = new \stdClass();
        $rec->importid = $importid;
        $rec->groupkey = substr($groupkey, 0, 64);
        $rec->tablename = substr($tablename, 0, 64);
        $rec->recordid = $recordid;
        $rec->action = substr($action, 0, 16);
        $rec->beforejson = $beforejson;
        $rec->afterhash = $afterhash;
        $rec->timecreated = time();

        $DB->insert_record('local_tm_cert_mig_trk', $rec);
    }

    /**
     * Insert or update a natural-key freshness mapping in local_tm_cert_mig_map.
     *
     * @param string $entitytype
     * @param string $naturalkey
     * @param int    $sourceid
     * @param int    $targetid
     * @param int    $exporttime
     * @param int    $recordtime
     * @param string $contenthash
     * @param int    $importid
     * @return void
     */
    public static function upsert_mig_map(
        string $entitytype,
        string $naturalkey,
        int $sourceid,
        int $targetid,
        int $exporttime,
        int $recordtime,
        string $contenthash,
        int $importid
    ): void {
        global $DB;

        $etype = substr($entitytype, 0, 32);
        $nkey = substr($naturalkey, 0, 191);
        $now = time();

        $existing = $DB->get_record('local_tm_cert_mig_map', [
            'entitytype' => $etype,
            'naturalkey' => $nkey,
        ]);

        if ($existing) {
            $existing->sourceid = $sourceid;
            $existing->targetid = $targetid;
            $existing->lastexporttime = $exporttime;
            $existing->lastrecordtime = $recordtime;
            $existing->contenthash = substr($contenthash, 0, 64);
            $existing->lastimportid = $importid;
            $existing->timemodified = $now;
            $DB->update_record('local_tm_cert_mig_map', $existing);
        } else {
            $rec = new \stdClass();
            $rec->entitytype = $etype;
            $rec->naturalkey = $nkey;
            $rec->sourceid = $sourceid;
            $rec->targetid = $targetid;
            $rec->lastexporttime = $exporttime;
            $rec->lastrecordtime = $recordtime;
            $rec->contenthash = substr($contenthash, 0, 64);
            $rec->lastimportid = $importid;
            $rec->timemodified = $now;
            $DB->insert_record('local_tm_cert_mig_map', $rec);
        }
    }

    /**
     * Execute a full Site B migration import from a validated package ZIP.
     *
     * @param string $zippath
     * @param int    $actorid
     * @param string $expectedfingerprint Optional state_fingerprint from preview (#9)
     * @param array  $authorizedskip      Optional package-bound authorized skip config for unmapped grade_items
     * @return array
     * @throws \moodle_exception
     */
    public static function execute_import(
        string $zippath,
        int $actorid,
        string $expectedfingerprint = '',
        array $authorizedskip = []
    ): array {
        global $CFG, $DB;

        if (!self::MIGRATION_EXECUTION_ENABLED) {
            throw new \moodle_exception('mig_imp_err_disabled', 'local_tm_certification');
        }

        $lockfactory = \core\lock\lock_config::get_lock_factory('local_tm_certification');
        $lock = $lockfactory->get_lock('migration_import', 10);
        if (!$lock) {
            throw new \moodle_exception('mig_imp_err_lock', 'local_tm_certification');
        }

        try {
            if (class_exists('\core_php_time_limit')) {
                \core_php_time_limit::raise(600);
            }

            // 1. Re-validate ZIP security, checksums, and disk space.
            $validated = package_validator::validate_and_load($zippath, true);
            if (empty($validated['ok'])) {
                $errmsg = self::sanitize_error(implode('; ', $validated['errors']));
                throw new \moodle_exception('mig_imp_err_invalid_zip', 'local_tm_certification', '', $errmsg);
            }

            $manifest = $validated['manifest'];
            $data = $validated['data'];
            $zipsha256 = (string)$validated['zipsha256'];
            $zipsize = (int)$validated['zipsize'];

            // 1b. Strictly validate authorized skip package binding against manifest.
            $manifestpkgid = (string)($manifest['package_id'] ?? '');
            $manifestwwwroot = isset($manifest['source_site']['wwwroot']) ? (string)$manifest['source_site']['wwwroot'] : '';
            $authgiids = [];
            $authreason = '';
            if (!empty($authorizedskip) && !empty($authorizedskip['grade_item_ids']) && is_array($authorizedskip['grade_item_ids'])) {
                $authpkgid = isset($authorizedskip['package_id']) ? (string)$authorizedskip['package_id'] : '';
                $authwwwroot = isset($authorizedskip['source_wwwroot']) ? (string)$authorizedskip['source_wwwroot'] : '';
                if ($manifestpkgid === '' || $manifestwwwroot === ''
                        || $authpkgid !== $manifestpkgid || $authwwwroot !== $manifestwwwroot) {
                    throw new \moodle_exception('mig_imp_err_authskip_mismatch', 'local_tm_certification');
                }
                foreach ($authorizedskip['grade_item_ids'] as $rawgid) {
                    $gid = (int)$rawgid;
                    if ($gid > 0) {
                        $authgiids[] = $gid;
                    }
                }
                $authgiids = array_values(array_unique($authgiids));
                $authreason = isset($authorizedskip['reason']) ? trim((string)$authorizedskip['reason']) : '';
            }

            // 2. Context match & preview consistency check (#9) inside exclusive lock.
            $sitecontext = isset($data['site_context']) && is_array($data['site_context']) ? $data['site_context'] : [];
            $ctxmatch = context_matcher::match($sitecontext);
            $preview = preview_engine::build_preview($manifest, $data, $ctxmatch, $authorizedskip);

            if ($expectedfingerprint !== '' && $preview['state_fingerprint'] !== $expectedfingerprint) {
                throw new \moodle_exception('mig_imp_err_state_changed', 'local_tm_certification');
            }
            if (empty($ctxmatch['ok'])) {
                $errmsg = self::sanitize_error(implode('; ', $ctxmatch['errors']));
                throw new \moodle_exception('mig_imp_err_context', 'local_tm_certification', '', $errmsg);
            }
            if (empty($preview['can_import']) || (int)($preview['totals']['conflict'] ?? 0) > 0) {
                throw new \moodle_exception(
                    'mig_imp_err_conflicts_blocked',
                    'local_tm_certification',
                    '',
                    (string)(int)($preview['totals']['conflict'] ?? 0)
                );
            }

            $packageid = substr((string)($manifest['package_id'] ?? ''), 0, 64);
            $exporttime = isset($manifest['export_time']) ? (int)$manifest['export_time'] : 0;
            $sourceurl = isset($manifest['source_site']['wwwroot'])
                ? substr((string)$manifest['source_site']['wwwroot'], 0, 255)
                : '';

            $datefrom = self::parse_manifest_ts($manifest, 'ts_from', 'date_from');
            $dateto = self::parse_manifest_ts($manifest, 'ts_to', 'date_to');

            // 3. Create running import batch record.
            $imprec = new \stdClass();
            $imprec->packageid = $packageid;
            $imprec->sourceurl = $sourceurl;
            $imprec->exporttime = $exporttime;
            $imprec->datefrom = $datefrom;
            $imprec->dateto = $dateto;
            $imprec->actorid = $actorid;
            $imprec->timecreated = time();
            $imprec->timecompleted = 0;
            $imprec->status = 'running';
            $imprec->archivepath = null;
            $imprec->backuppath = null;
            $imprec->zipsize = $zipsize;
            $imprec->zipsha256 = $zipsha256;
            $imprec->addedcount = 0;
            $imprec->updatedcount = 0;
            $imprec->skippedcount = 0;
            $imprec->failedcount = 0;
            $imprec->summaryjson = null;
            $imprec->errorjson = null;
            $imprec->restorestatus = 'none';
            $imprec->restoredby = 0;
            $imprec->timerestored = 0;

            $importid = (int)$DB->insert_record('local_tm_cert_mig_imp', $imprec);

            // 4. Archive encrypted ZIP and take mandatory pre-import backup (#11, T15).
            //    If ANY error occurs here, mark batch failed and abort BEFORE any business DB write.
            $archivepath = '';
            $backuppath = '';
            try {
                $archivepath = archive_store::store_encrypted(
                    'imports',
                    $zippath,
                    'imp_' . $importid . '_' . $packageid . '.zip.enc'
                );
                $DB->set_field('local_tm_cert_mig_imp', 'archivepath', $archivepath, ['id' => $importid]);

                $backupjson = self::build_pre_import_backup_json($importid, $manifest, $data, $ctxmatch);
                $backuppath = archive_store::store_encrypted_string(
                    'backups',
                    $backupjson,
                    'imp_' . $importid . '.bak.enc'
                );
                $DB->set_field('local_tm_cert_mig_imp', 'backuppath', $backuppath, ['id' => $importid]);
            } catch (\Throwable $e) {
                $failerr = [
                    [
                        'group' => 'pre_import_backup',
                        'error' => self::sanitize_error($e->getMessage()),
                    ],
                ];
                $upd = new \stdClass();
                $upd->id = $importid;
                $upd->status = 'failed';
                $upd->timecompleted = time();
                $upd->errorjson = json_encode($failerr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $DB->update_record('local_tm_cert_mig_imp', $upd);
                throw $e;
            }

            // 5. Initialize counters, summary, errors, and cross-group ID maps.
            $counts = [
                'added' => 0,
                'updated' => 0,
                'skipped' => 0,
                'stale_skipped' => 0,
                'authorized_skipped' => 0,
                'failed' => 0,
            ];
            $summary = [];
            $errors = [];
            $authskippedgradeitems = [];

            $useridmap = [];
            $userkeymap = [];
            $venueidmap = [];
            $venuekeymap = [];
            $compidmap = [];
            $compkeymap = [];
            $attsessidmap = [];
            $sessionidmap = [];
            $sessionkeymap = [];
            $enrolidmap = [];
            $enrolkeymap = [];

            // 6. Execute Groups 1-4 (including independent attendance_sessions before Group 3).
            self::import_group1_users(
                $importid,
                $actorid,
                $exporttime,
                $data,
                $ctxmatch,
                $counts,
                $summary,
                $errors,
                $useridmap,
                $userkeymap
            );

            self::import_group2_catalog(
                $importid,
                $actorid,
                $exporttime,
                $data,
                $ctxmatch,
                $counts,
                $summary,
                $errors,
                $useridmap,
                $userkeymap,
                $venueidmap,
                $venuekeymap,
                $compidmap,
                $compkeymap
            );

            self::import_group2b_attendance_sessions(
                $importid,
                $exporttime,
                $data,
                $ctxmatch,
                $counts,
                $summary,
                $errors,
                $useridmap,
                $attsessidmap
            );

            self::import_group3_sessions(
                $importid,
                $actorid,
                $exporttime,
                $data,
                $ctxmatch,
                $counts,
                $summary,
                $errors,
                $useridmap,
                $userkeymap,
                $venueidmap,
                $venuekeymap,
                $compidmap,
                $compkeymap,
                $attsessidmap,
                $sessionidmap,
                $sessionkeymap,
                $enrolidmap,
                $enrolkeymap
            );

            self::import_group4_apps(
                $importid,
                $actorid,
                $exporttime,
                $data,
                $counts,
                $summary,
                $errors,
                $useridmap,
                $userkeymap,
                $venueidmap,
                $venuekeymap,
                $sessionidmap
            );

            // 7. Execute Group 5 (quiz attempts, question engine, attachments, grades, attendance, customcert).
            $g5res = importer_quiz_gac::import_learner_course_groups([
                'importid' => $importid,
                'zippath' => $zippath,
                'exporttime' => $exporttime,
                'data' => $data,
                'ctxmatch' => $ctxmatch,
                'useridmap' => $useridmap,
                'userkeymap' => $userkeymap,
                'sessionidmap' => $sessionidmap,
                'attsessidmap' => $attsessidmap,
                'authorized_skip_grade_item_ids' => $authgiids,
                'authorized_skip_reason' => $authreason,
                'package_id' => $packageid,
                'actorid' => $actorid,
            ]);

            if (is_array($g5res)) {
                if (isset($g5res['counts']) && is_array($g5res['counts'])) {
                    foreach (['added', 'updated', 'skipped', 'stale_skipped', 'authorized_skipped', 'failed'] as $ck) {
                        if (isset($g5res['counts'][$ck])) {
                            $counts[$ck] += (int)$g5res['counts'][$ck];
                        }
                    }
                }
                if (isset($g5res['summary']) && is_array($g5res['summary'])) {
                    foreach ($g5res['summary'] as $ent => $ecounts) {
                        if (!isset($summary[$ent])) {
                            $summary[$ent] = [
                                'added' => 0,
                                'updated' => 0,
                                'skipped' => 0,
                                'stale_skipped' => 0,
                                'authorized_skipped' => 0,
                                'failed' => 0,
                            ];
                        }
                        if (is_array($ecounts)) {
                            foreach (['added', 'updated', 'skipped', 'stale_skipped', 'authorized_skipped', 'failed'] as $ck) {
                                if (isset($ecounts[$ck])) {
                                    $summary[$ent][$ck] += (int)$ecounts[$ck];
                                }
                            }
                        }
                    }
                }
                if (isset($g5res['authorized_skipped_grade_items']) && is_array($g5res['authorized_skipped_grade_items'])) {
                    $authskippedgradeitems = $g5res['authorized_skipped_grade_items'];
                }
                if (isset($g5res['errors']) && is_array($g5res['errors'])) {
                    foreach ($g5res['errors'] as $g5err) {
                        if (is_array($g5err)) {
                            $errors[] = [
                                'group' => (string)($g5err['group'] ?? 'group5'),
                                'error' => self::sanitize_error((string)($g5err['error'] ?? '')),
                            ];
                        } else {
                            $errors[] = [
                                'group' => 'group5',
                                'error' => self::sanitize_error((string)$g5err),
                            ];
                        }
                    }
                }
            }

            // 8. Finalize local_tm_cert_mig_imp.
            if ($counts['failed'] === 0) {
                $status = 'completed';
            } else if (($counts['added'] + $counts['updated']) > 0) {
                $status = 'partial';
            } else {
                $status = 'failed';
            }

            $summarypayload = $summary;
            $summarypayload['authorized_skipped_count'] = (int)$counts['authorized_skipped'];
            $summarypayload['authorized_skipped_grade_items'] = $authskippedgradeitems;

            $final = new \stdClass();
            $final->id = $importid;
            $final->status = $status;
            $final->timecompleted = time();
            $final->addedcount = (int)$counts['added'];
            $final->updatedcount = (int)$counts['updated'];
            $final->skippedcount = (int)($counts['skipped'] + $counts['stale_skipped']);
            $final->failedcount = (int)$counts['failed'];
            $final->summaryjson = json_encode($summarypayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $final->errorjson = !empty($errors)
                ? json_encode($errors, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null;
            $DB->update_record('local_tm_cert_mig_imp', $final);

            return [
                'ok' => ($status !== 'failed'),
                'importid' => $importid,
                'status' => $status,
                'package_id' => $packageid,
                'archivepath' => $archivepath,
                'backuppath' => $backuppath,
                'counts' => $counts,
                'summary' => $summary,
                'authorized_skipped_grade_items' => $authskippedgradeitems,
                'errors' => $errors,
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Parse timestamp from manifest preferring numeric ts field over date string.
     *
     * @param array  $manifest
     * @param string $tskey
     * @param string $datekey
     * @return int
     */
    protected static function parse_manifest_ts(array $manifest, string $tskey, string $datekey): int {
        if (isset($manifest[$tskey]) && is_numeric($manifest[$tskey])) {
            return (int)$manifest[$tskey];
        }
        if (isset($manifest[$datekey])) {
            if (is_numeric($manifest[$datekey])) {
                return (int)$manifest[$datekey];
            }
            $ts = strtotime((string)$manifest[$datekey]);
            if ($ts !== false) {
                return (int)$ts;
            }
        }
        return 0;
    }

    /**
     * Helper to increment both overall counts and per-entity summary counts.
     *
     * @param array  $counts
     * @param array  $summary
     * @param string $entity
     * @param string $bucket 'added'|'updated'|'skipped'|'stale_skipped'|'failed'
     * @param int    $delta
     * @return void
     */
    protected static function add_stat(array &$counts, array &$summary, string $entity, string $bucket, int $delta = 1): void {
        if (!isset($counts[$bucket])) {
            $counts[$bucket] = 0;
        }
        $counts[$bucket] += $delta;

        if (!isset($summary[$entity])) {
            $summary[$entity] = [
                'added' => 0,
                'updated' => 0,
                'skipped' => 0,
                'stale_skipped' => 0,
                'authorized_skipped' => 0,
                'failed' => 0,
            ];
        }
        if (!isset($summary[$entity][$bucket])) {
            $summary[$entity][$bucket] = 0;
        }
        $summary[$entity][$bucket] += $delta;
    }

    /**
     * Flush staged per-transaction stats into global counts and summary after commit.
     *
     * @param array $counts
     * @param array $summary
     * @param array $staged List of [entity, bucket]
     * @return void
     */
    protected static function flush_staged_stats(array &$counts, array &$summary, array $staged): void {
        foreach ($staged as $item) {
            self::add_stat($counts, $summary, $item[0], $item[1], 1);
        }
    }

    /**
     * Snapshot existing Site B rows that may be touched by this import into JSON (#11, T15).
     *
     * @param int   $importid
     * @param array $manifest
     * @param array $data
     * @param array $ctxmatch
     * @return string JSON payload
     * @throws \RuntimeException
     */
    protected static function build_pre_import_backup_json(
        int $importid,
        array $manifest,
        array $data,
        array $ctxmatch
    ): string {
        global $CFG, $DB;

        $dbman = $DB->get_manager();
        $localhostid = (int)$CFG->mnet_localhost_id;

        // Identify matched existing Site B users.
        $matchedusers = [];
        $matcheduserids = [];
        $userspkg = isset($data['users']) && is_array($data['users']) ? $data['users'] : [];
        $srcusers = isset($userspkg['users']) && is_array($userspkg['users']) ? $userspkg['users'] : [];

        foreach ($srcusers as $u) {
            $ukey = preview_engine::user_natural_key($u);
            $byuser = ($ukey !== '')
                ? $DB->get_record('user', ['username' => $ukey, 'mnethostid' => $localhostid])
                : false;
            $email = strtolower(trim((string)($u['email'] ?? '')));
            $byemail = null;
            if ($email !== '') {
                $erows = $DB->get_records_sql(
                    "SELECT * FROM {user} WHERE LOWER(email) = :em AND deleted = 0 ORDER BY id ASC",
                    ['em' => $email],
                    0,
                    2
                );
                if (!empty($erows)) {
                    $byemail = reset($erows);
                }
            }
            $target = $byuser ? $byuser : $byemail;
            if ($target && !isset($matchedusers[(int)$target->id])) {
                $tid = (int)$target->id;
                $matchedusers[$tid] = (array)$target;
                $matcheduserids[] = $tid;
            }
        }

        $allowedcourseids = isset($ctxmatch['allowed_target_courseids']) && is_array($ctxmatch['allowed_target_courseids'])
            ? array_values(array_unique(array_map('intval', $ctxmatch['allowed_target_courseids'])))
            : [];
        $targetquizids = isset($ctxmatch['quiz_map']) && is_array($ctxmatch['quiz_map'])
            ? array_values(array_unique(array_map('intval', array_values($ctxmatch['quiz_map']))))
            : [];
        $targetgiids = isset($ctxmatch['grade_item_map']) && is_array($ctxmatch['grade_item_map'])
            ? array_values(array_unique(array_map('intval', array_values($ctxmatch['grade_item_map']))))
            : [];
        $targetattids = isset($ctxmatch['attendance_map']) && is_array($ctxmatch['attendance_map'])
            ? array_values(array_unique(array_map('intval', array_values($ctxmatch['attendance_map']))))
            : [];
        $targetccids = isset($ctxmatch['customcert_map']) && is_array($ctxmatch['customcert_map'])
            ? array_values(array_unique(array_map('intval', array_values($ctxmatch['customcert_map']))))
            : [];

        $snapshot = [
            'backup_version' => '1.0.0',
            'importid' => $importid,
            'package_id' => (string)($manifest['package_id'] ?? ''),
            'created_at' => time(),
            'tables' => [
                'user' => array_values($matchedusers),
                'local_tm_cert_candidates' => [],
                'local_tm_cert_pwbackup' => [],
                'local_tm_cert_venues' => [],
                'local_tm_cert_instlvl' => [],
                'local_tm_cert_instrcert' => [],
                'local_tm_cert_assess_comp' => [],
                'local_tm_cert_sessions' => [],
                'local_tm_cert_enrols' => [],
                'local_tm_cert_rollcall' => [],
                'local_tm_cert_assess_res' => [],
                'local_tm_cert_apps' => [],
                'local_tm_cert_app_learners' => [],
                'quiz_attempts' => [],
                'quiz_grades' => [],
                'grade_grades' => [],
                'attendance_sessions' => [],
                'attendance_log' => [],
                'customcert_issues' => [],
            ],
        ];

        $toarrays = function ($records): array {
            $out = [];
            if (is_array($records)) {
                foreach ($records as $r) {
                    $out[] = (array)$r;
                }
            }
            return $out;
        };

        // Catalog tables (small master tables).
        if ($dbman->table_exists('local_tm_cert_venues')) {
            $snapshot['tables']['local_tm_cert_venues'] = $toarrays($DB->get_records('local_tm_cert_venues', null, 'id ASC'));
        }
        if ($dbman->table_exists('local_tm_cert_assess_comp')) {
            $snapshot['tables']['local_tm_cert_assess_comp'] = $toarrays($DB->get_records('local_tm_cert_assess_comp', null, 'id ASC'));
        }

        // User-scoped plugin tables.
        if (!empty($matcheduserids)) {
            list($uinsql, $uinparams) = $DB->get_in_or_equal($matcheduserids, SQL_PARAMS_NAMED, 'bku');

            if ($dbman->table_exists('local_tm_cert_candidates')) {
                $snapshot['tables']['local_tm_cert_candidates'] = $toarrays(
                    $DB->get_records_select('local_tm_cert_candidates', "userid {$uinsql}", $uinparams, 'id ASC')
                );
            }
            if ($dbman->table_exists('local_tm_cert_pwbackup')) {
                $snapshot['tables']['local_tm_cert_pwbackup'] = $toarrays(
                    $DB->get_records_select('local_tm_cert_pwbackup', "userid {$uinsql}", $uinparams, 'id ASC')
                );
            }
            if ($dbman->table_exists('local_tm_cert_instlvl')) {
                $snapshot['tables']['local_tm_cert_instlvl'] = $toarrays(
                    $DB->get_records_select('local_tm_cert_instlvl', "userid {$uinsql}", $uinparams, 'id ASC')
                );
            }
            if ($dbman->table_exists('local_tm_cert_instrcert')) {
                $snapshot['tables']['local_tm_cert_instrcert'] = $toarrays(
                    $DB->get_records_select('local_tm_cert_instrcert', "userid {$uinsql}", $uinparams, 'id ASC')
                );
            }
            if ($dbman->table_exists('local_tm_cert_apps')) {
                list($uinsql2, $uinparams2) = $DB->get_in_or_equal($matcheduserids, SQL_PARAMS_NAMED, 'bka2');
                $apps = $DB->get_records_select(
                    'local_tm_cert_apps',
                    "applicantid {$uinsql} OR instructorid {$uinsql2}",
                    array_merge($uinparams, $uinparams2),
                    'id ASC'
                );
                $snapshot['tables']['local_tm_cert_apps'] = $toarrays($apps);
                if (!empty($apps) && $dbman->table_exists('local_tm_cert_app_learners')) {
                    list($ainsql, $ainparams) = $DB->get_in_or_equal(array_keys($apps), SQL_PARAMS_NAMED, 'bkal');
                    $snapshot['tables']['local_tm_cert_app_learners'] = $toarrays(
                        $DB->get_records_select('local_tm_cert_app_learners', "applicationid {$ainsql}", $ainparams, 'id ASC')
                    );
                }
            }
        }

        // Sessions and children in allowed cert courses.
        if (!empty($allowedcourseids) && $dbman->table_exists('local_tm_cert_sessions')) {
            list($cinsql, $cinparams) = $DB->get_in_or_equal($allowedcourseids, SQL_PARAMS_NAMED, 'bkc');
            $sessrows = $DB->get_records_select('local_tm_cert_sessions', "courseid {$cinsql}", $cinparams, 'id ASC');
            $snapshot['tables']['local_tm_cert_sessions'] = $toarrays($sessrows);
            $sessids = array_keys($sessrows);

            if (!empty($sessids)) {
                list($sinsql, $sinparams) = $DB->get_in_or_equal($sessids, SQL_PARAMS_NAMED, 'bks');
                $enrolids = [];
                if ($dbman->table_exists('local_tm_cert_enrols')) {
                    $enrolrows = $DB->get_records_select('local_tm_cert_enrols', "sessionid {$sinsql}", $sinparams, 'id ASC');
                    $snapshot['tables']['local_tm_cert_enrols'] = $toarrays($enrolrows);
                    $enrolids = array_keys($enrolrows);
                }
                if ($dbman->table_exists('local_tm_cert_rollcall')) {
                    $snapshot['tables']['local_tm_cert_rollcall'] = $toarrays(
                        $DB->get_records_select('local_tm_cert_rollcall', "sessionid {$sinsql}", $sinparams, 'id ASC')
                    );
                }
                if (!empty($enrolids) && $dbman->table_exists('local_tm_cert_assess_res')) {
                    list($einsql, $einparams) = $DB->get_in_or_equal($enrolids, SQL_PARAMS_NAMED, 'bke');
                    $snapshot['tables']['local_tm_cert_assess_res'] = $toarrays(
                        $DB->get_records_select('local_tm_cert_assess_res', "enrolid {$einsql}", $einparams, 'id ASC')
                    );
                }
            }
        }

        // Quiz attempts & quiz grades for matched users in target cert quizzes.
        if (!empty($matcheduserids) && !empty($targetquizids)) {
            list($uinsql, $uinparams) = $DB->get_in_or_equal($matcheduserids, SQL_PARAMS_NAMED, 'bkqu');
            list($qinsql, $qinparams) = $DB->get_in_or_equal($targetquizids, SQL_PARAMS_NAMED, 'bkqq');
            $qparams = array_merge($uinparams, $qinparams);

            if ($dbman->table_exists('quiz_attempts')) {
                $snapshot['tables']['quiz_attempts'] = $toarrays(
                    $DB->get_records_select('quiz_attempts', "userid {$uinsql} AND quiz {$qinsql}", $qparams, 'id ASC')
                );
            }
            if ($dbman->table_exists('quiz_grades')) {
                $snapshot['tables']['quiz_grades'] = $toarrays(
                    $DB->get_records_select('quiz_grades', "userid {$uinsql} AND quiz {$qinsql}", $qparams, 'id ASC')
                );
            }
        }

        // Grade grades for matched users in target cert grade items.
        if (!empty($matcheduserids) && !empty($targetgiids) && $dbman->table_exists('grade_grades')) {
            list($uinsql, $uinparams) = $DB->get_in_or_equal($matcheduserids, SQL_PARAMS_NAMED, 'bkgu');
            list($ginsql, $ginparams) = $DB->get_in_or_equal($targetgiids, SQL_PARAMS_NAMED, 'bkgi');
            $snapshot['tables']['grade_grades'] = $toarrays(
                $DB->get_records_select(
                    'grade_grades',
                    "userid {$uinsql} AND itemid {$ginsql}",
                    array_merge($uinparams, $ginparams),
                    'id ASC'
                )
            );
        }

        // Attendance sessions & logs in target cert attendances.
        if (!empty($targetattids) && $dbman->table_exists('attendance_sessions')) {
            list($atinsql, $atinparams) = $DB->get_in_or_equal($targetattids, SQL_PARAMS_NAMED, 'bkat');
            $attrows = $DB->get_records_select('attendance_sessions', "attendanceid {$atinsql}", $atinparams, 'id ASC');
            $snapshot['tables']['attendance_sessions'] = $toarrays($attrows);
            $attsessids = array_keys($attrows);

            if (!empty($attsessids) && !empty($matcheduserids) && $dbman->table_exists('attendance_log')) {
                list($asinsql, $asinparams) = $DB->get_in_or_equal($attsessids, SQL_PARAMS_NAMED, 'bkas');
                list($uinsql, $uinparams) = $DB->get_in_or_equal($matcheduserids, SQL_PARAMS_NAMED, 'bkau');
                $snapshot['tables']['attendance_log'] = $toarrays(
                    $DB->get_records_select(
                        'attendance_log',
                        "sessionid {$asinsql} AND studentid {$uinsql}",
                        array_merge($asinparams, $uinparams),
                        'id ASC'
                    )
                );
            }
        }

        // Customcert issues for matched users in target cert customcerts.
        if (!empty($matcheduserids) && !empty($targetccids) && $dbman->table_exists('customcert_issues')) {
            list($uinsql, $uinparams) = $DB->get_in_or_equal($matcheduserids, SQL_PARAMS_NAMED, 'bkcu');
            list($ccinsql, $ccinparams) = $DB->get_in_or_equal($targetccids, SQL_PARAMS_NAMED, 'bkcc');
            $snapshot['tables']['customcert_issues'] = $toarrays(
                $DB->get_records_select(
                    'customcert_issues',
                    "userid {$uinsql} AND customcertid {$ccinsql}",
                    array_merge($uinparams, $ccinparams),
                    'id ASC'
                )
            );
        }

        $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \RuntimeException('Failed to serialize pre-import backup snapshot to JSON.');
        }
        return $json;
    }

    /**
     * Group 1: Per-user transactional import (user, cert role_assignments,
     * cert course user_enrolments, candidates, pwbackup).
     *
     * @param int   $importid
     * @param int   $actorid
     * @param int   $exporttime
     * @param array $data
     * @param array $ctxmatch
     * @param array $counts
     * @param array $summary
     * @param array $errors
     * @param array $useridmap
     * @param array $userkeymap
     * @return void
     */
    protected static function import_group1_users(
        int $importid,
        int $actorid,
        int $exporttime,
        array $data,
        array $ctxmatch,
        array &$counts,
        array &$summary,
        array &$errors,
        array &$useridmap,
        array &$userkeymap
    ): void {
        global $CFG, $DB;

        $dbman = $DB->get_manager();
        $localhostid = (int)$CFG->mnet_localhost_id;
        $sysctxid = (int)\context_system::instance()->id;
        $rolebyshort = isset($ctxmatch['role_by_shortname']) ? $ctxmatch['role_by_shortname'] : [];
        $coursemap = isset($ctxmatch['course_map']) ? $ctxmatch['course_map'] : [];
        $allowedcourses = isset($ctxmatch['allowed_target_courseids'])
            ? array_flip(array_map('intval', $ctxmatch['allowed_target_courseids']))
            : [];

        $userspkg = isset($data['users']) && is_array($data['users']) ? $data['users'] : [];
        $srcusers = isset($userspkg['users']) && is_array($userspkg['users']) ? $userspkg['users'] : [];

        // Index child arrays by source userid.
        $rasbyuser = [];
        $srcras = isset($userspkg['role_assignments']) && is_array($userspkg['role_assignments'])
            ? $userspkg['role_assignments']
            : [];
        foreach ($srcras as $ra) {
            $suid = isset($ra['userid']) ? (int)$ra['userid'] : 0;
            if ($suid > 0) {
                $rasbyuser[$suid][] = $ra;
            }
        }

        $uesbyuser = [];
        $srcues = isset($userspkg['user_enrolments']) && is_array($userspkg['user_enrolments'])
            ? $userspkg['user_enrolments']
            : [];
        foreach ($srcues as $ue) {
            $suid = isset($ue['userid']) ? (int)$ue['userid'] : 0;
            if ($suid > 0) {
                $uesbyuser[$suid][] = $ue;
            }
        }

        $candsbyuser = [];
        $srccands = isset($userspkg['candidates']) && is_array($userspkg['candidates']) ? $userspkg['candidates'] : [];
        foreach ($srccands as $c) {
            $suid = isset($c['userid']) ? (int)$c['userid'] : 0;
            if ($suid > 0) {
                $candsbyuser[$suid][] = $c;
            }
        }

        $pwsbyuser = [];
        $srcpws = isset($userspkg['pwbackup']) && is_array($userspkg['pwbackup']) ? $userspkg['pwbackup'] : [];
        foreach ($srcpws as $pw) {
            $suid = isset($pw['userid']) ? (int)$pw['userid'] : 0;
            if ($suid > 0) {
                $pwsbyuser[$suid][] = $pw;
            }
        }

        foreach ($srcusers as $u) {
            $srcuid = isset($u['id']) ? (int)$u['id'] : 0;
            $gkey = 'user:' . $srcuid;
            $ukey = preview_engine::user_natural_key($u);
            $staged = [];
            $targetuid = 0;

            $transaction = $DB->start_delegated_transaction();
            try {
                if ($ukey === '') {
                    throw new \RuntimeException('Empty username for source user #' . $srcuid);
                }

                $byuser = $DB->get_record('user', ['username' => $ukey, 'mnethostid' => $localhostid]);
                $email = strtolower(trim((string)($u['email'] ?? '')));
                $byemail = null;
                if ($email !== '') {
                    $erows = $DB->get_records_sql(
                        "SELECT * FROM {user} WHERE LOWER(email) = :em AND deleted = 0 ORDER BY id ASC",
                        ['em' => $email],
                        0,
                        2
                    );
                    if (!empty($erows)) {
                        $byemail = reset($erows);
                    }
                }

                if ($byuser && $byemail && (int)$byuser->id !== (int)$byemail->id) {
                    throw new \RuntimeException(
                        'User conflict: username matches target #' . $byuser->id . ' while email matches target #' . $byemail->id
                    );
                }

                $targetuser = $byuser ? $byuser : $byemail;
                $srchash = preview_engine::hash_user($u);

                if (!$targetuser) {
                    $now = time();
                    $newu = new \stdClass();
                    $newu->auth = !empty($u['auth']) ? (string)$u['auth'] : 'manual';
                    $newu->confirmed = isset($u['confirmed']) ? (int)$u['confirmed'] : 1;
                    $newu->policyagreed = isset($u['policyagreed']) ? (int)$u['policyagreed'] : 0;
                    $newu->deleted = 0;
                    $newu->suspended = isset($u['suspended']) ? (int)$u['suspended'] : 0;
                    $newu->mnethostid = $localhostid;
                    $newu->username = $ukey;
                    $newu->password = (string)($u['password'] ?? '');
                    $newu->idnumber = (string)($u['idnumber'] ?? '');
                    $newu->firstname = (string)($u['firstname'] ?? '');
                    $newu->lastname = (string)($u['lastname'] ?? '');
                    $newu->email = (string)($u['email'] ?? '');
                    $newu->emailstop = isset($u['emailstop']) ? (int)$u['emailstop'] : 0;
                    $newu->phone1 = (string)($u['phone1'] ?? '');
                    $newu->phone2 = (string)($u['phone2'] ?? '');
                    $newu->institution = (string)($u['institution'] ?? '');
                    $newu->department = (string)($u['department'] ?? '');
                    $newu->address = (string)($u['address'] ?? '');
                    $newu->city = (string)($u['city'] ?? '');
                    $newu->country = (string)($u['country'] ?? '');
                    $newu->lang = !empty($u['lang']) ? (string)$u['lang'] : (!empty($CFG->lang) ? (string)$CFG->lang : 'en');
                    $newu->calendartype = !empty($u['calendartype']) ? (string)$u['calendartype'] : 'gregorian';
                    $newu->timezone = !empty($u['timezone']) ? (string)$u['timezone'] : '99';
                    $newu->firstnamephonetic = (string)($u['firstnamephonetic'] ?? '');
                    $newu->lastnamephonetic = (string)($u['lastnamephonetic'] ?? '');
                    $newu->middlename = (string)($u['middlename'] ?? '');
                    $newu->alternatename = (string)($u['alternatename'] ?? '');
                    $newu->timecreated = !empty($u['timecreated']) ? (int)$u['timecreated'] : $now;
                    $newu->timemodified = !empty($u['timemodified']) ? (int)$u['timemodified'] : $now;

                    $targetuid = (int)$DB->insert_record('user', $newu);
                    $after = $DB->get_record('user', ['id' => $targetuid], '*', MUST_EXIST);
                    self::record_tracking($importid, $gkey, 'user', $targetuid, 'insert', null, $after);
                    self::upsert_mig_map('user', $ukey, $srcuid, $targetuid, $exporttime, (int)$after->timemodified, $srchash, $importid);
                    $staged[] = ['users', 'added'];
                } else {
                    $targetuid = (int)$targetuser->id;
                    $tgthash = preview_engine::hash_user((array)$targetuser);
                    $fresh = preview_engine::check_freshness(
                        'user',
                        $ukey,
                        $exporttime,
                        (int)($u['timemodified'] ?? 0),
                        (int)$targetuser->timemodified,
                        $srchash,
                        $tgthash
                    );
                    if ($fresh['action'] === 'stale_skip') {
                        $staged[] = ['users', 'stale_skipped'];
                    } else if ($fresh['action'] === 'skip') {
                        self::upsert_mig_map(
                            'user',
                            $ukey,
                            $srcuid,
                            $targetuid,
                            $exporttime,
                            (int)$targetuser->timemodified,
                            $tgthash,
                            $importid
                        );
                        $staged[] = ['users', 'skipped'];
                    } else {
                        // Preserve Site B password & auth; update profile fields only.
                        $before = clone $targetuser;
                        $upd = new \stdClass();
                        $upd->id = $targetuid;
                        $upd->firstname = (string)($u['firstname'] ?? $targetuser->firstname);
                        $upd->lastname = (string)($u['lastname'] ?? $targetuser->lastname);
                        $upd->email = (string)($u['email'] ?? $targetuser->email);
                        $upd->institution = (string)($u['institution'] ?? $targetuser->institution);
                        $upd->department = (string)($u['department'] ?? $targetuser->department);
                        $upd->phone1 = (string)($u['phone1'] ?? $targetuser->phone1);
                        $upd->phone2 = (string)($u['phone2'] ?? $targetuser->phone2);
                        $upd->suspended = isset($u['suspended']) ? (int)$u['suspended'] : (int)$targetuser->suspended;
                        $srctm = (int)($u['timemodified'] ?? 0);
                        $upd->timemodified = ($srctm > (int)$targetuser->timemodified) ? $srctm : time();

                        $DB->update_record('user', $upd);
                        $after = $DB->get_record('user', ['id' => $targetuid], '*', MUST_EXIST);
                        self::record_tracking($importid, $gkey, 'user', $targetuid, 'update', $before, $after);
                        self::upsert_mig_map('user', $ukey, $srcuid, $targetuid, $exporttime, (int)$after->timemodified, $srchash, $importid);
                        $staged[] = ['users', 'updated'];
                    }
                }

                // System cert role_assignments (add only).
                if (!empty($rasbyuser[$srcuid])) {
                    foreach ($rasbyuser[$srcuid] as $ra) {
                        $rsn = isset($ra['role_shortname']) ? (string)$ra['role_shortname'] : '';
                        if ($rsn === '' || !isset($rolebyshort[$rsn])) {
                            throw new \RuntimeException('Target role "' . $rsn . '" not found on Site B.');
                        }
                        $trid = (int)$rolebyshort[$rsn];
                        if ($DB->record_exists('role_assignments', ['roleid' => $trid, 'contextid' => $sysctxid, 'userid' => $targetuid])) {
                            $staged[] = ['role_assignments', 'skipped'];
                        } else {
                            $newra = new \stdClass();
                            $newra->roleid = $trid;
                            $newra->contextid = $sysctxid;
                            $newra->userid = $targetuid;
                            $newra->timemodified = !empty($ra['timemodified']) ? (int)$ra['timemodified'] : time();
                            $newra->modifierid = $actorid;
                            $newra->component = '';
                            $newra->itemid = 0;
                            $newra->sortorder = 0;
                            $raid = (int)$DB->insert_record('role_assignments', $newra);
                            $afterra = $DB->get_record('role_assignments', ['id' => $raid], '*', MUST_EXIST);
                            self::record_tracking($importid, $gkey, 'role_assignments', $raid, 'insert', null, $afterra);
                            $staged[] = ['role_assignments', 'added'];
                        }
                    }
                }

                // Cert-course manual user_enrolments (add only).
                if (!empty($uesbyuser[$srcuid])) {
                    foreach ($uesbyuser[$srcuid] as $ue) {
                        $scid = isset($ue['courseid']) ? (int)$ue['courseid'] : 0;
                        if (!isset($coursemap[$scid])) {
                            throw new \RuntimeException('Source course #' . $scid . ' is not a mapped certification course.');
                        }
                        $tcid = (int)$coursemap[$scid];
                        if (!isset($allowedcourses[$tcid])) {
                            throw new \RuntimeException('Target course #' . $tcid . ' is not an allowed certification course.');
                        }

                        $exists = $DB->record_exists_sql(
                            "SELECT 1
                               FROM {user_enrolments} ue
                               JOIN {enrol} e ON e.id = ue.enrolid
                              WHERE e.courseid = :cid AND ue.userid = :uid",
                            ['cid' => $tcid, 'uid' => $targetuid]
                        );
                        if ($exists) {
                            $staged[] = ['user_enrolments', 'skipped'];
                            continue;
                        }

                        $enrol = $DB->get_record('enrol', ['courseid' => $tcid, 'enrol' => 'manual'], '*', IGNORE_MULTIPLE);
                        if (!$enrol) {
                            throw new \RuntimeException('Manual enrolment instance not found for target course #' . $tcid);
                        }

                        $now = time();
                        $newue = new \stdClass();
                        $newue->status = isset($ue['status']) ? (int)$ue['status'] : 0;
                        $newue->enrolid = (int)$enrol->id;
                        $newue->userid = $targetuid;
                        $newue->timestart = isset($ue['timestart']) ? (int)$ue['timestart'] : 0;
                        $newue->timeend = isset($ue['timeend']) ? (int)$ue['timeend'] : 0;
                        $newue->modifierid = $actorid;
                        $newue->timecreated = !empty($ue['timecreated']) ? (int)$ue['timecreated'] : $now;
                        $newue->timemodified = !empty($ue['timemodified']) ? (int)$ue['timemodified'] : $now;
                        $ueid = (int)$DB->insert_record('user_enrolments', $newue);
                        $afterue = $DB->get_record('user_enrolments', ['id' => $ueid], '*', MUST_EXIST);
                        self::record_tracking($importid, $gkey, 'user_enrolments', $ueid, 'insert', null, $afterue);

                        // Also assign default manual enrolment role in course context if missing.
                        if (!empty($enrol->roleid)) {
                            $cctx = \context_course::instance($tcid, IGNORE_MISSING);
                            if ($cctx && !empty($cctx->id) && !$DB->record_exists('role_assignments', [
                                'roleid' => (int)$enrol->roleid,
                                'contextid' => (int)$cctx->id,
                                'userid' => $targetuid,
                            ])) {
                                $cra = new \stdClass();
                                $cra->roleid = (int)$enrol->roleid;
                                $cra->contextid = (int)$cctx->id;
                                $cra->userid = $targetuid;
                                $cra->timemodified = $now;
                                $cra->modifierid = $actorid;
                                $cra->component = '';
                                $cra->itemid = 0;
                                $cra->sortorder = 0;
                                $craid = (int)$DB->insert_record('role_assignments', $cra);
                                $aftercra = $DB->get_record('role_assignments', ['id' => $craid], '*', MUST_EXIST);
                                self::record_tracking($importid, $gkey, 'role_assignments', $craid, 'insert', null, $aftercra);
                            }
                        }

                        $staged[] = ['user_enrolments', 'added'];
                    }
                }

                // Lifelong candidate IDs (block/throw if B-site has different candidateid or collision).
                if (!empty($candsbyuser[$srcuid]) && $dbman->table_exists('local_tm_cert_candidates')) {
                    foreach ($candsbyuser[$srcuid] as $cand) {
                        $cidstr = trim((string)($cand['candidateid'] ?? ''));
                        if ($cidstr === '') {
                            continue;
                        }
                        $bytargetuser = $DB->get_record('local_tm_cert_candidates', ['userid' => $targetuid]);
                        $bycid = $DB->get_record('local_tm_cert_candidates', ['candidateid' => $cidstr]);

                        if ($bytargetuser && (string)$bytargetuser->candidateid !== $cidstr) {
                            throw new \RuntimeException(
                                'Target user #' . $targetuid . ' already has different candidateid (' . $bytargetuser->candidateid . ' vs ' . $cidstr . ').'
                            );
                        }
                        if ($bycid && (int)$bycid->userid !== $targetuid) {
                            throw new \RuntimeException(
                                'Candidate ID ' . $cidstr . ' is already assigned to different target user #' . $bycid->userid . '.'
                            );
                        }
                        if ($bytargetuser) {
                            $staged[] = ['candidates', 'skipped'];
                        } else {
                            $newc = new \stdClass();
                            $newc->userid = $targetuid;
                            $newc->candidateid = $cidstr;
                            $newc->timecreated = !empty($cand['timecreated']) ? (int)$cand['timecreated'] : time();
                            $newc->createdby = $actorid;
                            $cid = (int)$DB->insert_record('local_tm_cert_candidates', $newc);
                            $afterc = $DB->get_record('local_tm_cert_candidates', ['id' => $cid], '*', MUST_EXIST);
                            self::record_tracking($importid, $gkey, 'local_tm_cert_candidates', $cid, 'insert', null, $afterc);
                            self::upsert_mig_map(
                                'candidate',
                                $ukey,
                                (int)($cand['id'] ?? 0),
                                $cid,
                                $exporttime,
                                (int)$afterc->timecreated,
                                preview_engine::canonical_hash(['candidateid' => $cidstr]),
                                $importid
                            );
                            $staged[] = ['candidates', 'added'];
                        }
                    }
                }

                // Password backup (insert if missing).
                if (!empty($pwsbyuser[$srcuid]) && $dbman->table_exists('local_tm_cert_pwbackup')) {
                    foreach ($pwsbyuser[$srcuid] as $pw) {
                        $pwhash = (string)($pw['passwordhash'] ?? '');
                        if ($pwhash === '') {
                            continue;
                        }
                        if ($DB->record_exists('local_tm_cert_pwbackup', ['userid' => $targetuid])) {
                            $staged[] = ['pwbackup', 'skipped'];
                        } else {
                            $newpw = new \stdClass();
                            $newpw->userid = $targetuid;
                            $newpw->passwordhash = $pwhash;
                            $newpw->timecreated = !empty($pw['timecreated']) ? (int)$pw['timecreated'] : time();
                            $pwid = (int)$DB->insert_record('local_tm_cert_pwbackup', $newpw);
                            $afterpw = $DB->get_record('local_tm_cert_pwbackup', ['id' => $pwid], '*', MUST_EXIST);
                            self::record_tracking($importid, $gkey, 'local_tm_cert_pwbackup', $pwid, 'insert', null, $afterpw);
                            $staged[] = ['pwbackup', 'added'];
                        }
                    }
                }

                $transaction->allow_commit();

                if ($srcuid > 0 && $targetuid > 0) {
                    $useridmap[$srcuid] = $targetuid;
                    $userkeymap[$srcuid] = $ukey;
                }
                self::flush_staged_stats($counts, $summary, $staged);
            } catch (\Throwable $e) {
                try {
                    $transaction->rollback($e);
                } catch (\Throwable $re) {
                    // Rollback already rethrows or completed.
                }
                self::add_stat($counts, $summary, 'users', 'failed', 1);
                $errors[] = [
                    'group' => $gkey,
                    'error' => self::sanitize_error($e->getMessage()),
                ];
            }
        }
    }

    /**
     * Group 2: Per-catalog item transactional import (venues, instlvl, instrcert, assess_comp).
     *
     * @param int   $importid
     * @param int   $actorid
     * @param int   $exporttime
     * @param array $data
     * @param array $ctxmatch
     * @param array $counts
     * @param array $summary
     * @param array $errors
     * @param array $useridmap
     * @param array $userkeymap
     * @param array $venueidmap
     * @param array $venuekeymap
     * @param array $compidmap
     * @param array $compkeymap
     * @return void
     */
    protected static function import_group2_catalog(
        int $importid,
        int $actorid,
        int $exporttime,
        array $data,
        array $ctxmatch,
        array &$counts,
        array &$summary,
        array &$errors,
        array $useridmap,
        array $userkeymap,
        array &$venueidmap,
        array &$venuekeymap,
        array &$compidmap,
        array &$compkeymap
    ): void {
        global $DB;

        $dbman = $DB->get_manager();
        $catalogpkg = isset($data['cert_catalog']) && is_array($data['cert_catalog']) ? $data['cert_catalog'] : [];
        $cmmap = isset($ctxmatch['cm_map']) ? $ctxmatch['cm_map'] : [];

        // 2a. local_tm_cert_venues.
        $srcvenues = isset($catalogpkg['venues']) && is_array($catalogpkg['venues']) ? $catalogpkg['venues'] : [];
        if ($dbman->table_exists('local_tm_cert_venues')) {
            foreach ($srcvenues as $v) {
                $svid = isset($v['id']) ? (int)$v['id'] : 0;
                $gkey = 'venue:' . $svid;
                $vkey = preview_engine::venue_natural_key($v);
                $staged = [];
                $tvid = 0;

                $transaction = $DB->start_delegated_transaction();
                try {
                    $code = trim((string)($v['venuecode'] ?? ''));
                    $lv = (string)($v['certlevel'] ?? 'basic');
                    $name = (string)($v['name'] ?? '');
                    if ($code !== '') {
                        $existing = $DB->get_record('local_tm_cert_venues', ['venuecode' => $code, 'certlevel' => $lv]);
                    } else {
                        $existing = $DB->get_record('local_tm_cert_venues', ['name' => $name, 'certlevel' => $lv]);
                    }

                    $sh = preview_engine::hash_venue($v);

                    if (!$existing) {
                        $now = time();
                        $srccreator = isset($v['createdby']) ? (int)$v['createdby'] : 0;
                        $newv = new \stdClass();
                        $newv->venuecode = ($code !== '') ? $code : null;
                        $newv->name = $name;
                        $newv->certlevel = $lv;
                        $newv->passedat = (isset($v['passedat']) && $v['passedat'] !== null && $v['passedat'] !== '')
                            ? (int)$v['passedat']
                            : null;
                        $newv->active = isset($v['active']) ? (int)$v['active'] : 1;
                        $newv->timecreated = !empty($v['timecreated']) ? (int)$v['timecreated'] : $now;
                        $newv->timemodified = !empty($v['timemodified']) ? (int)$v['timemodified'] : $now;
                        $newv->createdby = isset($useridmap[$srccreator]) ? $useridmap[$srccreator] : $actorid;

                        $tvid = (int)$DB->insert_record('local_tm_cert_venues', $newv);
                        $after = $DB->get_record('local_tm_cert_venues', ['id' => $tvid], '*', MUST_EXIST);
                        self::record_tracking($importid, $gkey, 'local_tm_cert_venues', $tvid, 'insert', null, $after);
                        self::upsert_mig_map('venue', $vkey, $svid, $tvid, $exporttime, (int)$after->timemodified, $sh, $importid);
                        $staged[] = ['venues', 'added'];
                    } else {
                        $tvid = (int)$existing->id;
                        $th = preview_engine::hash_venue((array)$existing);
                        $fresh = preview_engine::check_freshness(
                            'venue',
                            $vkey,
                            $exporttime,
                            (int)($v['timemodified'] ?? 0),
                            (int)$existing->timemodified,
                            $sh,
                            $th
                        );
                        if ($fresh['action'] === 'stale_skip') {
                            $staged[] = ['venues', 'stale_skipped'];
                        } else if ($fresh['action'] === 'skip') {
                            self::upsert_mig_map('venue', $vkey, $svid, $tvid, $exporttime, (int)$existing->timemodified, $th, $importid);
                            $staged[] = ['venues', 'skipped'];
                        } else {
                            $before = clone $existing;
                            $upd = new \stdClass();
                            $upd->id = $tvid;
                            $upd->name = $name;
                            $upd->passedat = (isset($v['passedat']) && $v['passedat'] !== null && $v['passedat'] !== '')
                                ? (int)$v['passedat']
                                : null;
                            $upd->active = isset($v['active']) ? (int)$v['active'] : (int)$existing->active;
                            $srctm = (int)($v['timemodified'] ?? 0);
                            $upd->timemodified = ($srctm > (int)$existing->timemodified) ? $srctm : time();

                            $DB->update_record('local_tm_cert_venues', $upd);
                            $after = $DB->get_record('local_tm_cert_venues', ['id' => $tvid], '*', MUST_EXIST);
                            self::record_tracking($importid, $gkey, 'local_tm_cert_venues', $tvid, 'update', $before, $after);
                            self::upsert_mig_map('venue', $vkey, $svid, $tvid, $exporttime, (int)$after->timemodified, $sh, $importid);
                            $staged[] = ['venues', 'updated'];
                        }
                    }

                    $transaction->allow_commit();
                    if ($svid > 0 && $tvid > 0) {
                        $venueidmap[$svid] = $tvid;
                        $venuekeymap[$svid] = $vkey;
                    }
                    self::flush_staged_stats($counts, $summary, $staged);
                } catch (\Throwable $e) {
                    try {
                        $transaction->rollback($e);
                    } catch (\Throwable $re) {
                        // Ignore.
                    }
                    self::add_stat($counts, $summary, 'venues', 'failed', 1);
                    $errors[] = [
                        'group' => $gkey,
                        'error' => self::sanitize_error($e->getMessage()),
                    ];
                }
            }
        }

        // 2b. local_tm_cert_instlvl.
        $srcinstlvl = isset($catalogpkg['instlvl']) && is_array($catalogpkg['instlvl']) ? $catalogpkg['instlvl'] : [];
        if ($dbman->table_exists('local_tm_cert_instlvl')) {
            foreach ($srcinstlvl as $il) {
                $silid = isset($il['id']) ? (int)$il['id'] : 0;
                $gkey = 'instlvl:' . $silid;
                $staged = [];

                $transaction = $DB->start_delegated_transaction();
                try {
                    $suid = isset($il['userid']) ? (int)$il['userid'] : 0;
                    if (!isset($useridmap[$suid])) {
                        throw new \RuntimeException('Source instructor user #' . $suid . ' was not imported.');
                    }
                    $tuid = $useridmap[$suid];
                    $ukey = isset($userkeymap[$suid]) ? $userkeymap[$suid] : ('uid:' . $suid);
                    $lv = (string)($il['certlevel'] ?? 'basic');
                    $ilkey = $ukey . '|' . $lv;

                    $existing = $DB->get_record('local_tm_cert_instlvl', ['userid' => $tuid, 'certlevel' => $lv]);
                    $sh = preview_engine::hash_instlvl($il);

                    if (!$existing) {
                        $now = time();
                        $srccreator = isset($il['createdby']) ? (int)$il['createdby'] : 0;
                        $rec = new \stdClass();
                        $rec->userid = $tuid;
                        $rec->certlevel = $lv;
                        $rec->active = isset($il['active']) ? (int)$il['active'] : 1;
                        $rec->timecreated = !empty($il['timecreated']) ? (int)$il['timecreated'] : $now;
                        $rec->timemodified = !empty($il['timemodified']) ? (int)$il['timemodified'] : $now;
                        $rec->createdby = isset($useridmap[$srccreator]) ? $useridmap[$srccreator] : $actorid;

                        $tid = (int)$DB->insert_record('local_tm_cert_instlvl', $rec);
                        $after = $DB->get_record('local_tm_cert_instlvl', ['id' => $tid], '*', MUST_EXIST);
                        self::record_tracking($importid, $gkey, 'local_tm_cert_instlvl', $tid, 'insert', null, $after);
                        self::upsert_mig_map('instlvl', $ilkey, $silid, $tid, $exporttime, (int)$after->timemodified, $sh, $importid);
                        $staged[] = ['instlvl', 'added'];
                    } else {
                        $th = preview_engine::hash_instlvl((array)$existing);
                        $fresh = preview_engine::check_freshness(
                            'instlvl',
                            $ilkey,
                            $exporttime,
                            (int)($il['timemodified'] ?? 0),
                            (int)$existing->timemodified,
                            $sh,
                            $th
                        );
                        if ($fresh['action'] === 'stale_skip') {
                            $staged[] = ['instlvl', 'stale_skipped'];
                        } else if ($fresh['action'] === 'skip') {
                            self::upsert_mig_map('instlvl', $ilkey, $silid, (int)$existing->id, $exporttime, (int)$existing->timemodified, $th, $importid);
                            $staged[] = ['instlvl', 'skipped'];
                        } else {
                            $before = clone $existing;
                            $upd = new \stdClass();
                            $upd->id = (int)$existing->id;
                            $upd->active = isset($il['active']) ? (int)$il['active'] : (int)$existing->active;
                            $srctm = (int)($il['timemodified'] ?? 0);
                            $upd->timemodified = ($srctm > (int)$existing->timemodified) ? $srctm : time();

                            $DB->update_record('local_tm_cert_instlvl', $upd);
                            $after = $DB->get_record('local_tm_cert_instlvl', ['id' => (int)$existing->id], '*', MUST_EXIST);
                            self::record_tracking($importid, $gkey, 'local_tm_cert_instlvl', (int)$existing->id, 'update', $before, $after);
                            self::upsert_mig_map('instlvl', $ilkey, $silid, (int)$existing->id, $exporttime, (int)$after->timemodified, $sh, $importid);
                            $staged[] = ['instlvl', 'updated'];
                        }
                    }

                    $transaction->allow_commit();
                    self::flush_staged_stats($counts, $summary, $staged);
                } catch (\Throwable $e) {
                    try {
                        $transaction->rollback($e);
                    } catch (\Throwable $re) {
                        // Ignore.
                    }
                    self::add_stat($counts, $summary, 'instlvl', 'failed', 1);
                    $errors[] = [
                        'group' => $gkey,
                        'error' => self::sanitize_error($e->getMessage()),
                    ];
                }
            }
        }

        // 2c. local_tm_cert_instrcert.
        $srcinstrcert = isset($catalogpkg['instrcert']) && is_array($catalogpkg['instrcert']) ? $catalogpkg['instrcert'] : [];
        if ($dbman->table_exists('local_tm_cert_instrcert')) {
            foreach ($srcinstrcert as $ic) {
                $sicid = isset($ic['id']) ? (int)$ic['id'] : 0;
                $gkey = 'instrcert:' . $sicid;
                $staged = [];

                $transaction = $DB->start_delegated_transaction();
                try {
                    $suid = isset($ic['userid']) ? (int)$ic['userid'] : 0;
                    if (!isset($useridmap[$suid])) {
                        throw new \RuntimeException('Source instructor user #' . $suid . ' was not imported.');
                    }
                    $tuid = $useridmap[$suid];
                    $ukey = isset($userkeymap[$suid]) ? $userkeymap[$suid] : ('uid:' . $suid);

                    $existing = $DB->get_record('local_tm_cert_instrcert', ['userid' => $tuid]);
                    $certifiedat = (isset($ic['certifiedat']) && $ic['certifiedat'] !== null && $ic['certifiedat'] !== '')
                        ? (int)$ic['certifiedat']
                        : null;
                    $renewedat = (isset($ic['renewedat']) && $ic['renewedat'] !== null && $ic['renewedat'] !== '')
                        ? (int)$ic['renewedat']
                        : null;

                    $sh = preview_engine::hash_instrcert($ic);

                    if (!$existing) {
                        $now = time();
                        $srcupdby = isset($ic['updatedby']) ? (int)$ic['updatedby'] : 0;
                        $rec = new \stdClass();
                        $rec->userid = $tuid;
                        $rec->certifiedat = $certifiedat;
                        $rec->renewedat = $renewedat;
                        $rec->timecreated = !empty($ic['timecreated']) ? (int)$ic['timecreated'] : $now;
                        $rec->timemodified = !empty($ic['timemodified']) ? (int)$ic['timemodified'] : $now;
                        $rec->updatedby = isset($useridmap[$srcupdby]) ? $useridmap[$srcupdby] : $actorid;

                        $tid = (int)$DB->insert_record('local_tm_cert_instrcert', $rec);
                        $after = $DB->get_record('local_tm_cert_instrcert', ['id' => $tid], '*', MUST_EXIST);
                        self::record_tracking($importid, $gkey, 'local_tm_cert_instrcert', $tid, 'insert', null, $after);
                        self::upsert_mig_map('instrcert', $ukey, $sicid, $tid, $exporttime, (int)$after->timemodified, $sh, $importid);
                        $staged[] = ['instrcert', 'added'];
                    } else {
                        $th = preview_engine::hash_instrcert((array)$existing);
                        $fresh = preview_engine::check_freshness(
                            'instrcert',
                            $ukey,
                            $exporttime,
                            (int)($ic['timemodified'] ?? 0),
                            (int)$existing->timemodified,
                            $sh,
                            $th
                        );
                        if ($fresh['action'] === 'stale_skip') {
                            $staged[] = ['instrcert', 'stale_skipped'];
                        } else if ($fresh['action'] === 'skip') {
                            self::upsert_mig_map('instrcert', $ukey, $sicid, (int)$existing->id, $exporttime, (int)$existing->timemodified, $th, $importid);
                            $staged[] = ['instrcert', 'skipped'];
                        } else {
                            $before = clone $existing;
                            $srcupdby = isset($ic['updatedby']) ? (int)$ic['updatedby'] : 0;
                            $upd = new \stdClass();
                            $upd->id = (int)$existing->id;
                            $upd->certifiedat = $certifiedat;
                            $upd->renewedat = $renewedat;
                            $srctm = (int)($ic['timemodified'] ?? 0);
                            $upd->timemodified = ($srctm > (int)$existing->timemodified) ? $srctm : time();
                            $upd->updatedby = isset($useridmap[$srcupdby]) ? $useridmap[$srcupdby] : $actorid;

                            $DB->update_record('local_tm_cert_instrcert', $upd);
                            $after = $DB->get_record('local_tm_cert_instrcert', ['id' => (int)$existing->id], '*', MUST_EXIST);
                            self::record_tracking($importid, $gkey, 'local_tm_cert_instrcert', (int)$existing->id, 'update', $before, $after);
                            self::upsert_mig_map('instrcert', $ukey, $sicid, (int)$existing->id, $exporttime, (int)$after->timemodified, $sh, $importid);
                            $staged[] = ['instrcert', 'updated'];
                        }
                    }

                    $transaction->allow_commit();
                    self::flush_staged_stats($counts, $summary, $staged);
                } catch (\Throwable $e) {
                    try {
                        $transaction->rollback($e);
                    } catch (\Throwable $re) {
                        // Ignore.
                    }
                    self::add_stat($counts, $summary, 'instrcert', 'failed', 1);
                    $errors[] = [
                        'group' => $gkey,
                        'error' => self::sanitize_error($e->getMessage()),
                    ];
                }
            }
        }

        // 2d. local_tm_cert_assess_comp (translate quizcmid via ctxmatch['cm_map']).
        $srccomps = isset($catalogpkg['assess_comp']) && is_array($catalogpkg['assess_comp']) ? $catalogpkg['assess_comp'] : [];
        if ($dbman->table_exists('local_tm_cert_assess_comp')) {
            foreach ($srccomps as $comp) {
                $scid = isset($comp['id']) ? (int)$comp['id'] : 0;
                $gkey = 'assess_comp:' . $scid;
                $lv = (string)($comp['certlevel'] ?? 'basic');
                $code = (string)($comp['code'] ?? '');
                $ckey = $lv . '|' . $code;
                $staged = [];
                $tcid = 0;

                $transaction = $DB->start_delegated_transaction();
                try {
                    if ($code === '') {
                        throw new \RuntimeException('Empty assessment component code for source #' . $scid);
                    }

                    $srcqcm = isset($comp['quizcmid']) ? (int)$comp['quizcmid'] : 0;
                    $mappedqcm = ($srcqcm > 0 && isset($cmmap[$srcqcm])) ? (int)$cmmap[$srcqcm] : 0;

                    $type = (string)($comp['type'] ?? ($comp['comptype'] ?? 'manual'));
                    $label = (string)($comp['label'] ?? ($comp['name'] ?? $code));
                    $passscore = isset($comp['passscore'])
                        ? (float)$comp['passscore']
                        : (isset($comp['passmark']) ? (float)$comp['passmark'] : 0.0);
                    $required = isset($comp['required']) ? (int)$comp['required'] : 1;
                    $sortorder = isset($comp['sortorder']) ? (int)$comp['sortorder'] : 0;
                    $active = isset($comp['active']) ? (int)$comp['active'] : 1;

                    $existing = $DB->get_record('local_tm_cert_assess_comp', ['certlevel' => $lv, 'code' => $code]);
                    $sh = preview_engine::hash_assess_comp($comp, $mappedqcm);

                    if (!$existing) {
                        $now = time();
                        $rec = new \stdClass();
                        $rec->certlevel = $lv;
                        $rec->code = $code;
                        $rec->type = $type;
                        $rec->label = $label;
                        $rec->passscore = $passscore;
                        $rec->required = $required;
                        $rec->sortorder = $sortorder;
                        $rec->quizcmid = $mappedqcm;
                        $rec->active = $active;
                        $rec->timecreated = !empty($comp['timecreated']) ? (int)$comp['timecreated'] : $now;
                        $rec->timemodified = !empty($comp['timemodified']) ? (int)$comp['timemodified'] : $now;

                        $tcid = (int)$DB->insert_record('local_tm_cert_assess_comp', $rec);
                        $after = $DB->get_record('local_tm_cert_assess_comp', ['id' => $tcid], '*', MUST_EXIST);
                        self::record_tracking($importid, $gkey, 'local_tm_cert_assess_comp', $tcid, 'insert', null, $after);
                        self::upsert_mig_map('assess_comp', $ckey, $scid, $tcid, $exporttime, (int)$after->timemodified, $sh, $importid);
                        $staged[] = ['assess_comp', 'added'];
                    } else {
                        $tcid = (int)$existing->id;
                        $th = preview_engine::hash_assess_comp((array)$existing, (int)$existing->quizcmid);
                        $fresh = preview_engine::check_freshness(
                            'assess_comp',
                            $ckey,
                            $exporttime,
                            (int)($comp['timemodified'] ?? 0),
                            (int)$existing->timemodified,
                            $sh,
                            $th
                        );
                        if ($fresh['action'] === 'stale_skip') {
                            $staged[] = ['assess_comp', 'stale_skipped'];
                        } else if ($fresh['action'] === 'skip') {
                            self::upsert_mig_map('assess_comp', $ckey, $scid, $tcid, $exporttime, (int)$existing->timemodified, $th, $importid);
                            $staged[] = ['assess_comp', 'skipped'];
                        } else {
                            $before = clone $existing;
                            $upd = new \stdClass();
                            $upd->id = $tcid;
                            $upd->type = $type;
                            $upd->label = $label;
                            $upd->passscore = $passscore;
                            $upd->required = $required;
                            $upd->sortorder = $sortorder;
                            $upd->quizcmid = $mappedqcm;
                            $upd->active = $active;
                            $srctm = (int)($comp['timemodified'] ?? 0);
                            $upd->timemodified = ($srctm > (int)$existing->timemodified) ? $srctm : time();

                            $DB->update_record('local_tm_cert_assess_comp', $upd);
                            $after = $DB->get_record('local_tm_cert_assess_comp', ['id' => $tcid], '*', MUST_EXIST);
                            self::record_tracking($importid, $gkey, 'local_tm_cert_assess_comp', $tcid, 'update', $before, $after);
                            self::upsert_mig_map('assess_comp', $ckey, $scid, $tcid, $exporttime, (int)$after->timemodified, $sh, $importid);
                            $staged[] = ['assess_comp', 'updated'];
                        }
                    }

                    $transaction->allow_commit();
                    if ($scid > 0 && $tcid > 0) {
                        $compidmap[$scid] = $tcid;
                        $compkeymap[$scid] = $ckey;
                    }
                    self::flush_staged_stats($counts, $summary, $staged);
                } catch (\Throwable $e) {
                    try {
                        $transaction->rollback($e);
                    } catch (\Throwable $re) {
                        // Ignore.
                    }
                    self::add_stat($counts, $summary, 'assess_comp', 'failed', 1);
                    $errors[] = [
                        'group' => $gkey,
                        'error' => self::sanitize_error($e->getMessage()),
                    ];
                }
            }
        }
    }

    /**
     * Group 2b: Independent per-session transactional import of Moodle
     * attendance_sessions (0.22.2-AICC).
     *
     * Runs BEFORE Group 3 so local_tm_cert_sessions.attendancesessid can be
     * translated via $attsessidmap. Does NOT depend on attendance_log; supports
     * zero-learner, zero-log, historical, and future Attendance sessions.
     * Each source attendance_sessions row is counted exactly once.
     *
     * @param int   $importid
     * @param int   $exporttime
     * @param array $data
     * @param array $ctxmatch
     * @param array $counts
     * @param array $summary
     * @param array $errors
     * @param array $useridmap
     * @param array $attsessidmap
     * @return void
     */
    protected static function import_group2b_attendance_sessions(
        int $importid,
        int $exporttime,
        array $data,
        array $ctxmatch,
        array &$counts,
        array &$summary,
        array &$errors,
        array $useridmap,
        array &$attsessidmap
    ): void {
        global $DB;

        $dbman = $DB->get_manager();
        if (!$dbman->table_exists('attendance_sessions')) {
            return;
        }

        $gacpkg = isset($data['grades_attendance_certs']) && is_array($data['grades_attendance_certs'])
            ? $data['grades_attendance_certs']
            : [];
        $srcattsess = isset($gacpkg['attendance_sessions']) && is_array($gacpkg['attendance_sessions'])
            ? $gacpkg['attendance_sessions']
            : [];
        if (empty($srcattsess)) {
            return;
        }

        $attmap = isset($ctxmatch['attendance_map']) && is_array($ctxmatch['attendance_map'])
            ? $ctxmatch['attendance_map']
            : [];
        $attsesscols = $DB->get_columns('attendance_sessions');

        foreach ($srcattsess as $srcas) {
            $srcasid = isset($srcas['id']) ? (int)$srcas['id'] : 0;
            $srcattid = isset($srcas['attendanceid']) ? (int)$srcas['attendanceid'] : 0;
            $gkey = 'att_session:' . $srcasid;
            $staged = [];
            $targetasid = 0;

            $transaction = $DB->start_delegated_transaction();
            try {
                $targetattid = isset($attmap[$srcattid]) ? (int)$attmap[$srcattid] : 0;
                if ($targetattid <= 0) {
                    throw new \RuntimeException('Missing target attendance mapping for source attendance #' . $srcattid);
                }

                $groupid = isset($srcas['groupid']) ? (int)$srcas['groupid'] : 0;
                $sessdate = isset($srcas['sessdate']) ? (int)$srcas['sessdate'] : 0;
                $duration = isset($srcas['duration']) ? (int)$srcas['duration'] : 0;
                $desc = isset($srcas['description']) ? (string)$srcas['description'] : '';
                $askey = 'att' . $targetattid . '|g' . $groupid . '|' . $sessdate . '|' . $duration . '|' . substr(sha1($desc), 0, 12);

                $existing = preview_engine::find_existing_attendance_session(
                    $targetattid,
                    $groupid,
                    $sessdate,
                    $duration,
                    $desc
                );

                $ashash = preview_engine::canonical_hash([
                    'attendanceid' => $targetattid,
                    'groupid' => $groupid,
                    'sessdate' => $sessdate,
                    'duration' => $duration,
                    'description' => $desc,
                ]);

                if (!$existing) {
                    $asrec = new \stdClass();
                    $asrec->attendanceid = $targetattid;
                    $asrec->groupid = $groupid;
                    $asrec->sessdate = $sessdate;
                    $asrec->duration = $duration;
                    $asrec->timemodified = !empty($srcas['timemodified']) ? (int)$srcas['timemodified'] : time();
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
                    $afteras = $DB->get_record('attendance_sessions', ['id' => $targetasid], '*', MUST_EXIST);
                    self::record_tracking($importid, $gkey, 'attendance_sessions', $targetasid, 'insert', null, $afteras);
                    self::upsert_mig_map('attendance_session', $askey, $srcasid, $targetasid, $exporttime, (int)$afteras->timemodified, $ashash, $importid);
                    $staged[] = ['attendance_sessions', 'added'];
                } else {
                    $targetasid = (int)$existing->id;
                    self::upsert_mig_map('attendance_session', $askey, $srcasid, $targetasid, $exporttime, (int)($existing->timemodified ?? 0), $ashash, $importid);
                    $staged[] = ['attendance_sessions', 'skipped'];
                }

                $transaction->allow_commit();
                if ($srcasid > 0 && $targetasid > 0) {
                    $attsessidmap[$srcasid] = $targetasid;
                }
                self::flush_staged_stats($counts, $summary, $staged);
            } catch (\Throwable $e) {
                try {
                    $transaction->rollback($e);
                } catch (\Throwable $re) {
                    // Ignore.
                }
                self::add_stat($counts, $summary, 'attendance_sessions', 'failed', 1);
                $errors[] = [
                    'group' => $gkey,
                    'error' => self::sanitize_error($e->getMessage()),
                ];
            }
        }
    }

    /**
     * Group 3: Per-session transactional import (sessions + child enrols, rollcall, assess_res).
     *
     * @param int   $importid
     * @param int   $actorid
     * @param int   $exporttime
     * @param array $data
     * @param array $ctxmatch
     * @param array $counts
     * @param array $summary
     * @param array $errors
     * @param array $useridmap
     * @param array $userkeymap
     * @param array $venueidmap
     * @param array $venuekeymap
     * @param array $compidmap
     * @param array $compkeymap
     * @param array $attsessidmap
     * @param array $sessionidmap
     * @param array $sessionkeymap
     * @param array $enrolidmap
     * @param array $enrolkeymap
     * @return void
     */
    protected static function import_group3_sessions(
        int $importid,
        int $actorid,
        int $exporttime,
        array $data,
        array $ctxmatch,
        array &$counts,
        array &$summary,
        array &$errors,
        array $useridmap,
        array $userkeymap,
        array $venueidmap,
        array $venuekeymap,
        array $compidmap,
        array $compkeymap,
        array $attsessidmap,
        array &$sessionidmap,
        array &$sessionkeymap,
        array &$enrolidmap,
        array &$enrolkeymap
    ): void {
        global $DB;

        $dbman = $DB->get_manager();
        if (!$dbman->table_exists('local_tm_cert_sessions')) {
            return;
        }

        $coursemap = isset($ctxmatch['course_map']) ? $ctxmatch['course_map'] : [];
        $allowedcourses = isset($ctxmatch['allowed_target_courseids'])
            ? array_flip(array_map('intval', $ctxmatch['allowed_target_courseids']))
            : [];
        $cmmap = isset($ctxmatch['cm_map']) ? $ctxmatch['cm_map'] : [];

        $sessionspkg = isset($data['cert_sessions']) && is_array($data['cert_sessions']) ? $data['cert_sessions'] : [];
        $srcsessions = isset($sessionspkg['sessions']) && is_array($sessionspkg['sessions']) ? $sessionspkg['sessions'] : [];

        // Index children.
        $enrolsbysess = [];
        $srcenrols = isset($sessionspkg['enrols']) && is_array($sessionspkg['enrols']) ? $sessionspkg['enrols'] : [];
        foreach ($srcenrols as $e) {
            $ssid = isset($e['sessionid']) ? (int)$e['sessionid'] : 0;
            if ($ssid > 0) {
                $enrolsbysess[$ssid][] = $e;
            }
        }

        $rollcallbysess = [];
        $srcrollcall = isset($sessionspkg['rollcall']) && is_array($sessionspkg['rollcall']) ? $sessionspkg['rollcall'] : [];
        foreach ($srcrollcall as $rc) {
            $ssid = isset($rc['sessionid']) ? (int)$rc['sessionid'] : 0;
            if ($ssid > 0) {
                $rollcallbysess[$ssid][] = $rc;
            }
        }

        $resbyenrol = [];
        $srcres = isset($sessionspkg['assess_res']) && is_array($sessionspkg['assess_res']) ? $sessionspkg['assess_res'] : [];
        foreach ($srcres as $ar) {
            $seid = isset($ar['enrolid']) ? (int)$ar['enrolid'] : 0;
            if ($seid > 0) {
                $resbyenrol[$seid][] = $ar;
            }
        }

        foreach ($srcsessions as $s) {
            $ssid = isset($s['id']) ? (int)$s['id'] : 0;
            $gkey = 'session:' . $ssid;
            $skey = preview_engine::session_natural_key($s, $userkeymap, $venuekeymap);
            $staged = [];
            $tsid = 0;
            $localenrolmap = [];
            $localenrolkeymap = [];

            $transaction = $DB->start_delegated_transaction();
            try {
                $scourseid = isset($s['courseid']) ? (int)$s['courseid'] : 0;
                if (!isset($coursemap[$scourseid])) {
                    throw new \RuntimeException('Source session course #' . $scourseid . ' is not a mapped certification course.');
                }
                $tcourseid = (int)$coursemap[$scourseid];
                if (!isset($allowedcourses[$tcourseid])) {
                    throw new \RuntimeException('Target session course #' . $tcourseid . ' is not an allowed certification course.');
                }

                $sinstid = isset($s['instructorid']) ? (int)$s['instructorid'] : 0;
                if ($sinstid > 0 && !isset($useridmap[$sinstid])) {
                    throw new \RuntimeException('Session instructor user #' . $sinstid . ' was not imported.');
                }
                $tinstid = ($sinstid > 0) ? $useridmap[$sinstid] : 0;

                $svenid = (isset($s['venueid']) && $s['venueid'] !== null && $s['venueid'] !== '')
                    ? (int)$s['venueid']
                    : 0;
                if ($svenid > 0 && !isset($venueidmap[$svenid])) {
                    throw new \RuntimeException('Session venue #' . $svenid . ' was not imported.');
                }
                $tvenid = ($svenid > 0) ? $venueidmap[$svenid] : null;

                $screator = isset($s['createdby']) ? (int)$s['createdby'] : 0;
                $tcreator = isset($useridmap[$screator]) ? $useridmap[$screator] : $actorid;

                $sattcmid = (isset($s['attendancecmid']) && $s['attendancecmid'] !== null && $s['attendancecmid'] !== '')
                    ? (int)$s['attendancecmid']
                    : 0;
                $tattcmid = ($sattcmid > 0 && isset($cmmap[$sattcmid])) ? (int)$cmmap[$sattcmid] : null;

                // Resolve target attendance_sessions.id strictly from $attsessidmap (never raw source ID).
                $sattsessid = (isset($s['attendancesessid']) && $s['attendancesessid'] !== null && $s['attendancesessid'] !== '')
                    ? (int)$s['attendancesessid']
                    : 0;
                $tattsessid = ($sattsessid > 0 && isset($attsessidmap[$sattsessid]))
                    ? (int)$attsessidmap[$sattsessid]
                    : null;

                $lv = (string)($s['certlevel'] ?? 'basic');
                $st = isset($s['starttime']) ? (int)$s['starttime'] : 0;
                $et = isset($s['endtime']) ? (int)$s['endtime'] : 0;
                $sname = (string)($s['name'] ?? ($s['sessionname'] ?? ''));
                $venuetext = isset($s['venue']) ? (string)$s['venue'] : null;
                $sstatus = isset($s['status']) ? (int)$s['status'] : 1;

                if ($tvenid !== null) {
                    $existing = $DB->get_record('local_tm_cert_sessions', [
                        'certlevel' => $lv,
                        'venueid' => $tvenid,
                        'instructorid' => $tinstid,
                        'starttime' => $st,
                        'endtime' => $et,
                    ]);
                } else {
                    $existing = $DB->get_record_select(
                        'local_tm_cert_sessions',
                        'certlevel = :lv AND venueid IS NULL AND instructorid = :iid AND starttime = :st AND endtime = :et',
                        ['lv' => $lv, 'iid' => $tinstid, 'st' => $st, 'et' => $et]
                    );
                }

                $sh = preview_engine::hash_session($s, $tcourseid, $tattcmid !== null ? $tattcmid : 0);

                if (!$existing) {
                    $now = time();
                    $news = new \stdClass();
                    $news->courseid = $tcourseid;
                    $news->name = $sname;
                    $news->certlevel = $lv;
                    $news->venueid = $tvenid;
                    $news->venue = $venuetext;
                    $news->starttime = $st;
                    $news->endtime = $et;
                    $news->instructorid = $tinstid;
                    $news->status = $sstatus;
                    $news->attendancecmid = $tattcmid;
                    $news->attendancesessid = $tattsessid;
                    $news->checkintoken = isset($s['checkintoken']) ? (string)$s['checkintoken'] : null;
                    $news->timecreated = !empty($s['timecreated']) ? (int)$s['timecreated'] : $now;
                    $news->timemodified = !empty($s['timemodified']) ? (int)$s['timemodified'] : $now;
                    $news->createdby = $tcreator;

                    $tsid = (int)$DB->insert_record('local_tm_cert_sessions', $news);
                    $after = $DB->get_record('local_tm_cert_sessions', ['id' => $tsid], '*', MUST_EXIST);
                    self::record_tracking($importid, $gkey, 'local_tm_cert_sessions', $tsid, 'insert', null, $after);
                    self::upsert_mig_map('session', $skey, $ssid, $tsid, $exporttime, (int)$after->timemodified, $sh, $importid);
                    $staged[] = ['sessions', 'added'];
                } else {
                    $tsid = (int)$existing->id;
                    $existingattsessid = !empty($existing->attendancesessid) ? (int)$existing->attendancesessid : 0;

                    // Conflict protection: never overwrite an existing non-empty attendancesessid that disagrees with mapped target.
                    if ($tattsessid !== null && $existingattsessid > 0 && $existingattsessid !== $tattsessid) {
                        throw new \RuntimeException(
                            'Existing session #' . $tsid . ' has attendancesessid #' . $existingattsessid
                            . ' which conflicts with mapped attendance_session #' . $tattsessid
                            . ' (source #' . $sattsessid . ').'
                        );
                    }

                    $needsattlink = ($tattsessid !== null && $existingattsessid <= 0);
                    $pkgolder = preview_engine::is_package_older_than_map('session', $skey, $exporttime);

                    $th = preview_engine::hash_session(
                        (array)$existing,
                        (int)$existing->courseid,
                        isset($existing->attendancecmid) ? (int)$existing->attendancecmid : 0
                    );
                    $fresh = preview_engine::check_freshness(
                        'session',
                        $skey,
                        $exporttime,
                        (int)($s['timemodified'] ?? 0),
                        (int)$existing->timemodified,
                        $sh,
                        $th
                    );
                    if ($fresh['action'] === 'stale_skip') {
                        if ($needsattlink && !$pkgolder) {
                            // Target has newer business fields; backfill ONLY missing attendancesessid without overwriting other fields.
                            $before = clone $existing;
                            $upd = new \stdClass();
                            $upd->id = $tsid;
                            $upd->attendancesessid = $tattsessid;
                            $DB->update_record('local_tm_cert_sessions', $upd);
                            $after = $DB->get_record('local_tm_cert_sessions', ['id' => $tsid], '*', MUST_EXIST);
                            self::record_tracking($importid, $gkey, 'local_tm_cert_sessions', $tsid, 'update', $before, $after);
                            self::upsert_mig_map('session', $skey, $ssid, $tsid, $exporttime, (int)$after->timemodified, $th, $importid);
                            $staged[] = ['sessions', 'updated'];
                        } else {
                            $staged[] = ['sessions', 'stale_skipped'];
                        }
                    } else if ($fresh['action'] === 'skip') {
                        if ($needsattlink && !$pkgolder) {
                            // Batch #1 patch case: session fields match, but attendancesessid is missing -> backfill safely.
                            $before = clone $existing;
                            $upd = new \stdClass();
                            $upd->id = $tsid;
                            $upd->attendancesessid = $tattsessid;
                            $DB->update_record('local_tm_cert_sessions', $upd);
                            $after = $DB->get_record('local_tm_cert_sessions', ['id' => $tsid], '*', MUST_EXIST);
                            self::record_tracking($importid, $gkey, 'local_tm_cert_sessions', $tsid, 'update', $before, $after);
                            self::upsert_mig_map('session', $skey, $ssid, $tsid, $exporttime, (int)$after->timemodified, $th, $importid);
                            $staged[] = ['sessions', 'updated'];
                        } else {
                            self::upsert_mig_map('session', $skey, $ssid, $tsid, $exporttime, (int)$existing->timemodified, $th, $importid);
                            $staged[] = ['sessions', 'skipped'];
                        }
                    } else {
                        $before = clone $existing;
                        $upd = new \stdClass();
                        $upd->id = $tsid;
                        $upd->courseid = $tcourseid;
                        $upd->name = $sname;
                        $upd->venue = $venuetext;
                        $upd->status = $sstatus;
                        $upd->attendancecmid = $tattcmid;
                        if ($needsattlink) {
                            $upd->attendancesessid = $tattsessid;
                        }
                        $srctm = (int)($s['timemodified'] ?? 0);
                        $upd->timemodified = ($srctm > (int)$existing->timemodified) ? $srctm : time();

                        $DB->update_record('local_tm_cert_sessions', $upd);
                        $after = $DB->get_record('local_tm_cert_sessions', ['id' => $tsid], '*', MUST_EXIST);
                        self::record_tracking($importid, $gkey, 'local_tm_cert_sessions', $tsid, 'update', $before, $after);
                        self::upsert_mig_map('session', $skey, $ssid, $tsid, $exporttime, (int)$after->timemodified, $sh, $importid);
                        $staged[] = ['sessions', 'updated'];
                    }
                }

                // Child: local_tm_cert_enrols.
                if (!empty($enrolsbysess[$ssid]) && $dbman->table_exists('local_tm_cert_enrols')) {
                    foreach ($enrolsbysess[$ssid] as $e) {
                        $seid = isset($e['id']) ? (int)$e['id'] : 0;
                        $suid = isset($e['userid']) ? (int)$e['userid'] : 0;
                        if (!isset($useridmap[$suid])) {
                            throw new \RuntimeException('Enrollee user #' . $suid . ' was not imported.');
                        }
                        $tuid = $useridmap[$suid];
                        $ukey = isset($userkeymap[$suid]) ? $userkeymap[$suid] : ('uid:' . $suid);
                        $ekey = $skey . '|' . $ukey;

                        $existinge = $DB->get_record('local_tm_cert_enrols', ['sessionid' => $tsid, 'userid' => $tuid]);
                        $pscore = (isset($e['practicalscore']) && $e['practicalscore'] !== null && $e['practicalscore'] !== '')
                            ? (float)$e['practicalscore']
                            : null;
                        $ppass = isset($e['practicalpass']) ? (int)$e['practicalpass'] : 0;
                        $estatus = isset($e['status']) ? (int)$e['status'] : 1;

                        $esh = preview_engine::hash_enrol($e);

                        if (!$existinge) {
                            $now = time();
                            $srcaddedby = isset($e['addedby']) ? (int)$e['addedby'] : 0;
                            $newe = new \stdClass();
                            $newe->sessionid = $tsid;
                            $newe->userid = $tuid;
                            $newe->status = $estatus;
                            $newe->practicalscore = $pscore;
                            $newe->practicalpass = $ppass;
                            $newe->timecreated = !empty($e['timecreated']) ? (int)$e['timecreated'] : $now;
                            $newe->timemodified = !empty($e['timemodified']) ? (int)$e['timemodified'] : $now;
                            $newe->addedby = isset($useridmap[$srcaddedby]) ? $useridmap[$srcaddedby] : $actorid;

                            $teid = (int)$DB->insert_record('local_tm_cert_enrols', $newe);
                            $aftere = $DB->get_record('local_tm_cert_enrols', ['id' => $teid], '*', MUST_EXIST);
                            self::record_tracking($importid, $gkey, 'local_tm_cert_enrols', $teid, 'insert', null, $aftere);
                            self::upsert_mig_map('enrol', $ekey, $seid, $teid, $exporttime, (int)$aftere->timemodified, $esh, $importid);
                            $staged[] = ['enrols', 'added'];
                        } else {
                            $teid = (int)$existinge->id;
                            $eth = preview_engine::hash_enrol((array)$existinge);
                            $fresh = preview_engine::check_freshness(
                                'enrol',
                                $ekey,
                                $exporttime,
                                (int)($e['timemodified'] ?? 0),
                                (int)$existinge->timemodified,
                                $esh,
                                $eth
                            );
                            if ($fresh['action'] === 'stale_skip') {
                                $staged[] = ['enrols', 'stale_skipped'];
                            } else if ($fresh['action'] === 'skip') {
                                self::upsert_mig_map('enrol', $ekey, $seid, $teid, $exporttime, (int)$existinge->timemodified, $eth, $importid);
                                $staged[] = ['enrols', 'skipped'];
                            } else {
                                $beforee = clone $existinge;
                                $upde = new \stdClass();
                                $upde->id = $teid;
                                $upde->status = $estatus;
                                $upde->practicalscore = $pscore;
                                $upde->practicalpass = $ppass;
                                $srctm = (int)($e['timemodified'] ?? 0);
                                $upde->timemodified = ($srctm > (int)$existinge->timemodified) ? $srctm : time();

                                $DB->update_record('local_tm_cert_enrols', $upde);
                                $aftere = $DB->get_record('local_tm_cert_enrols', ['id' => $teid], '*', MUST_EXIST);
                                self::record_tracking($importid, $gkey, 'local_tm_cert_enrols', $teid, 'update', $beforee, $aftere);
                                self::upsert_mig_map('enrol', $ekey, $seid, $teid, $exporttime, (int)$aftere->timemodified, $esh, $importid);
                                $staged[] = ['enrols', 'updated'];
                            }
                        }

                        if ($seid > 0 && $teid > 0) {
                            $localenrolmap[$seid] = $teid;
                            $localenrolkeymap[$seid] = $ekey;
                        }
                    }
                }

                // Child: local_tm_cert_rollcall.
                if (!empty($rollcallbysess[$ssid]) && $dbman->table_exists('local_tm_cert_rollcall')) {
                    foreach ($rollcallbysess[$ssid] as $rc) {
                        $srcid = isset($rc['id']) ? (int)$rc['id'] : 0;
                        $seid = isset($rc['enrolid']) ? (int)$rc['enrolid'] : 0;
                        $suid = isset($rc['userid']) ? (int)$rc['userid'] : 0;
                        if (!isset($localenrolmap[$seid])) {
                            throw new \RuntimeException('Rollcall enrol #' . $seid . ' not found in session #' . $ssid);
                        }
                        if (!isset($useridmap[$suid])) {
                            throw new \RuntimeException('Rollcall user #' . $suid . ' was not imported.');
                        }
                        $teid = $localenrolmap[$seid];
                        $tuid = $useridmap[$suid];
                        $rckey = $localenrolkeymap[$seid];

                        $existingrc = $DB->get_record('local_tm_cert_rollcall', ['sessionid' => $tsid, 'enrolid' => $teid]);
                        $rcstatus = (string)($rc['status'] ?? 'present');
                        $rcsource = (string)($rc['source'] ?? 'staff');
                        $rctimemarked = isset($rc['timemarked']) ? (int)$rc['timemarked'] : 0;

                        $rcsh = preview_engine::hash_rollcall($rc);

                        if (!$existingrc) {
                            $now = time();
                            $srcmarkedby = isset($rc['markedby']) ? (int)$rc['markedby'] : 0;
                            $newrc = new \stdClass();
                            $newrc->sessionid = $tsid;
                            $newrc->enrolid = $teid;
                            $newrc->userid = $tuid;
                            $newrc->status = $rcstatus;
                            $newrc->source = $rcsource;
                            $newrc->timemarked = $rctimemarked;
                            $newrc->markedby = isset($useridmap[$srcmarkedby]) ? $useridmap[$srcmarkedby] : $actorid;
                            $newrc->timecreated = !empty($rc['timecreated']) ? (int)$rc['timecreated'] : $now;
                            $newrc->timemodified = !empty($rc['timemodified']) ? (int)$rc['timemodified'] : $now;

                            $trcid = (int)$DB->insert_record('local_tm_cert_rollcall', $newrc);
                            $afterrc = $DB->get_record('local_tm_cert_rollcall', ['id' => $trcid], '*', MUST_EXIST);
                            self::record_tracking($importid, $gkey, 'local_tm_cert_rollcall', $trcid, 'insert', null, $afterrc);
                            self::upsert_mig_map('rollcall', $rckey, $srcid, $trcid, $exporttime, (int)$afterrc->timemodified, $rcsh, $importid);
                            $staged[] = ['rollcall', 'added'];
                        } else {
                            $trcid = (int)$existingrc->id;
                            $rcth = preview_engine::hash_rollcall((array)$existingrc);
                            $fresh = preview_engine::check_freshness(
                                'rollcall',
                                $rckey,
                                $exporttime,
                                (int)($rc['timemodified'] ?? 0),
                                (int)$existingrc->timemodified,
                                $rcsh,
                                $rcth
                            );
                            if ($fresh['action'] === 'stale_skip') {
                                $staged[] = ['rollcall', 'stale_skipped'];
                            } else if ($fresh['action'] === 'skip') {
                                self::upsert_mig_map('rollcall', $rckey, $srcid, $trcid, $exporttime, (int)$existingrc->timemodified, $rcth, $importid);
                                $staged[] = ['rollcall', 'skipped'];
                            } else {
                                $beforerc = clone $existingrc;
                                $srcmarkedby = isset($rc['markedby']) ? (int)$rc['markedby'] : 0;
                                $updrc = new \stdClass();
                                $updrc->id = $trcid;
                                $updrc->status = $rcstatus;
                                $updrc->source = $rcsource;
                                $updrc->timemarked = $rctimemarked;
                                $updrc->markedby = isset($useridmap[$srcmarkedby]) ? $useridmap[$srcmarkedby] : $actorid;
                                $srctm = (int)($rc['timemodified'] ?? 0);
                                $updrc->timemodified = ($srctm > (int)$existingrc->timemodified) ? $srctm : time();

                                $DB->update_record('local_tm_cert_rollcall', $updrc);
                                $afterrc = $DB->get_record('local_tm_cert_rollcall', ['id' => $trcid], '*', MUST_EXIST);
                                self::record_tracking($importid, $gkey, 'local_tm_cert_rollcall', $trcid, 'update', $beforerc, $afterrc);
                                self::upsert_mig_map('rollcall', $rckey, $srcid, $trcid, $exporttime, (int)$afterrc->timemodified, $rcsh, $importid);
                                $staged[] = ['rollcall', 'updated'];
                            }
                        }
                    }
                }

                // Child: local_tm_cert_assess_res for enrols in this session.
                if (!empty($localenrolmap) && $dbman->table_exists('local_tm_cert_assess_res')) {
                    foreach ($localenrolmap as $seid => $teid) {
                        if (empty($resbyenrol[$seid])) {
                            continue;
                        }
                        foreach ($resbyenrol[$seid] as $ar) {
                            $sarid = isset($ar['id']) ? (int)$ar['id'] : 0;
                            $scompid = isset($ar['componentid']) ? (int)$ar['componentid'] : 0;
                            if (!isset($compidmap[$scompid])) {
                                throw new \RuntimeException('Assessment component #' . $scompid . ' was not imported.');
                            }
                            $tcompid = $compidmap[$scompid];
                            $ckey = isset($compkeymap[$scompid]) ? $compkeymap[$scompid] : ('c:' . $scompid);
                            $arkey = $localenrolkeymap[$seid] . '|' . $ckey;

                            $existingar = $DB->get_record('local_tm_cert_assess_res', [
                                'enrolid' => $teid,
                                'componentid' => $tcompid,
                            ]);
                            $arscore = (isset($ar['score']) && $ar['score'] !== null && $ar['score'] !== '')
                                ? (float)$ar['score']
                                : null;
                            $arpassed = isset($ar['passed']) ? (int)$ar['passed'] : 0;

                            $arsh = preview_engine::hash_assess_res($ar);

                            if (!$existingar) {
                                $now = time();
                                $srcmodby = isset($ar['modifiedby']) ? (int)$ar['modifiedby'] : 0;
                                $newar = new \stdClass();
                                $newar->enrolid = $teid;
                                $newar->componentid = $tcompid;
                                $newar->score = $arscore;
                                $newar->passed = $arpassed;
                                $newar->timemodified = !empty($ar['timemodified']) ? (int)$ar['timemodified'] : $now;
                                $newar->modifiedby = isset($useridmap[$srcmodby]) ? $useridmap[$srcmodby] : $actorid;

                                $tarid = (int)$DB->insert_record('local_tm_cert_assess_res', $newar);
                                $afterar = $DB->get_record('local_tm_cert_assess_res', ['id' => $tarid], '*', MUST_EXIST);
                                self::record_tracking($importid, $gkey, 'local_tm_cert_assess_res', $tarid, 'insert', null, $afterar);
                                self::upsert_mig_map('assess_res', $arkey, $sarid, $tarid, $exporttime, (int)$afterar->timemodified, $arsh, $importid);
                                $staged[] = ['assess_res', 'added'];
                            } else {
                                $tarid = (int)$existingar->id;
                                $arth = preview_engine::hash_assess_res((array)$existingar);
                                $fresh = preview_engine::check_freshness(
                                    'assess_res',
                                    $arkey,
                                    $exporttime,
                                    (int)($ar['timemodified'] ?? 0),
                                    (int)$existingar->timemodified,
                                    $arsh,
                                    $arth
                                );
                                if ($fresh['action'] === 'stale_skip') {
                                    $staged[] = ['assess_res', 'stale_skipped'];
                                } else if ($fresh['action'] === 'skip') {
                                    self::upsert_mig_map('assess_res', $arkey, $sarid, $tarid, $exporttime, (int)$existingar->timemodified, $arth, $importid);
                                    $staged[] = ['assess_res', 'skipped'];
                                } else {
                                    $beforear = clone $existingar;
                                    $srcmodby = isset($ar['modifiedby']) ? (int)$ar['modifiedby'] : 0;
                                    $updar = new \stdClass();
                                    $updar->id = $tarid;
                                    $updar->score = $arscore;
                                    $updar->passed = $arpassed;
                                    $srctm = (int)($ar['timemodified'] ?? 0);
                                    $updar->timemodified = ($srctm > (int)$existingar->timemodified) ? $srctm : time();
                                    $updar->modifiedby = isset($useridmap[$srcmodby]) ? $useridmap[$srcmodby] : $actorid;

                                    $DB->update_record('local_tm_cert_assess_res', $updar);
                                    $afterar = $DB->get_record('local_tm_cert_assess_res', ['id' => $tarid], '*', MUST_EXIST);
                                    self::record_tracking($importid, $gkey, 'local_tm_cert_assess_res', $tarid, 'update', $beforear, $afterar);
                                    self::upsert_mig_map('assess_res', $arkey, $sarid, $tarid, $exporttime, (int)$afterar->timemodified, $arsh, $importid);
                                    $staged[] = ['assess_res', 'updated'];
                                }
                            }
                        }
                    }
                }

                $transaction->allow_commit();

                if ($ssid > 0 && $tsid > 0) {
                    $sessionidmap[$ssid] = $tsid;
                    $sessionkeymap[$ssid] = $skey;
                }
                foreach ($localenrolmap as $k => $v) {
                    $enrolidmap[$k] = $v;
                }
                foreach ($localenrolkeymap as $k => $v) {
                    $enrolkeymap[$k] = $v;
                }
                self::flush_staged_stats($counts, $summary, $staged);
            } catch (\Throwable $e) {
                try {
                    $transaction->rollback($e);
                } catch (\Throwable $re) {
                    // Ignore.
                }
                self::add_stat($counts, $summary, 'sessions', 'failed', 1);
                $errors[] = [
                    'group' => $gkey,
                    'error' => self::sanitize_error($e->getMessage()),
                ];
            }
        }
    }

    /**
     * Group 4: Per-application transactional import (apps + child app_learners).
     *
     * @param int   $importid
     * @param int   $actorid
     * @param int   $exporttime
     * @param array $data
     * @param array $counts
     * @param array $summary
     * @param array $errors
     * @param array $useridmap
     * @param array $userkeymap
     * @param array $venueidmap
     * @param array $venuekeymap
     * @param array $sessionidmap
     * @return void
     */
    protected static function import_group4_apps(
        int $importid,
        int $actorid,
        int $exporttime,
        array $data,
        array &$counts,
        array &$summary,
        array &$errors,
        array $useridmap,
        array $userkeymap,
        array $venueidmap,
        array $venuekeymap,
        array $sessionidmap
    ): void {
        global $DB;

        $dbman = $DB->get_manager();
        if (!$dbman->table_exists('local_tm_cert_apps')) {
            return;
        }

        $sessionspkg = isset($data['cert_sessions']) && is_array($data['cert_sessions']) ? $data['cert_sessions'] : [];
        $srcapps = isset($sessionspkg['apps']) && is_array($sessionspkg['apps']) ? $sessionspkg['apps'] : [];

        $learnersbyapp = [];
        $srclearners = isset($sessionspkg['app_learners']) && is_array($sessionspkg['app_learners'])
            ? $sessionspkg['app_learners']
            : [];
        foreach ($srclearners as $al) {
            $said = isset($al['applicationid']) ? (int)$al['applicationid'] : (isset($al['appid']) ? (int)$al['appid'] : 0);
            if ($said > 0) {
                $learnersbyapp[$said][] = $al;
            }
        }

        foreach ($srcapps as $app) {
            $said = isset($app['id']) ? (int)$app['id'] : 0;
            $gkey = 'app:' . $said;
            $akey = preview_engine::app_natural_key($app, $userkeymap, $venuekeymap);
            $staged = [];

            $transaction = $DB->start_delegated_transaction();
            try {
                $sapplid = isset($app['applicantid']) ? (int)$app['applicantid'] : 0;
                $sinstid = isset($app['instructorid']) ? (int)$app['instructorid'] : 0;
                if ($sapplid > 0 && !isset($useridmap[$sapplid])) {
                    throw new \RuntimeException('Application applicant user #' . $sapplid . ' was not imported.');
                }
                if ($sinstid > 0 && !isset($useridmap[$sinstid])) {
                    throw new \RuntimeException('Application instructor user #' . $sinstid . ' was not imported.');
                }
                $tapplid = ($sapplid > 0) ? $useridmap[$sapplid] : 0;
                $tinstid = ($sinstid > 0) ? $useridmap[$sinstid] : 0;

                $srevby = isset($app['reviewedby']) ? (int)$app['reviewedby'] : 0;
                $trevby = ($srevby > 0 && isset($useridmap[$srevby])) ? $useridmap[$srevby] : 0;

                $svenid = (isset($app['venueid']) && $app['venueid'] !== null && $app['venueid'] !== '')
                    ? (int)$app['venueid']
                    : 0;
                if ($svenid > 0 && !isset($venueidmap[$svenid])) {
                    throw new \RuntimeException('Application venue #' . $svenid . ' was not imported.');
                }
                $tvenid = ($svenid > 0) ? $venueidmap[$svenid] : null;

                $ssessid = (isset($app['sessionid']) && $app['sessionid'] !== null && $app['sessionid'] !== '')
                    ? (int)$app['sessionid']
                    : 0;
                $tsessid = ($ssessid > 0 && isset($sessionidmap[$ssessid])) ? $sessionidmap[$ssessid] : null;

                $lv = (string)($app['certlevel'] ?? 'basic');
                $st = isset($app['starttime']) ? (int)$app['starttime'] : 0;
                $et = isset($app['endtime']) ? (int)$app['endtime'] : 0;
                $astatus = isset($app['status']) ? (int)$app['status'] : 0;
                $timedeleted = isset($app['timedeleted']) ? (int)$app['timedeleted'] : 0;
                $timereviewed = (isset($app['timereviewed']) && $app['timereviewed'] !== null && $app['timereviewed'] !== '')
                    ? (int)$app['timereviewed']
                    : null;

                if ($tvenid !== null) {
                    $existing = $DB->get_record('local_tm_cert_apps', [
                        'applicantid' => $tapplid,
                        'instructorid' => $tinstid,
                        'certlevel' => $lv,
                        'venueid' => $tvenid,
                        'starttime' => $st,
                        'endtime' => $et,
                    ]);
                } else {
                    $existing = $DB->get_record_select(
                        'local_tm_cert_apps',
                        'applicantid = :aid AND instructorid = :iid AND certlevel = :lv AND venueid IS NULL AND starttime = :st AND endtime = :et',
                        ['aid' => $tapplid, 'iid' => $tinstid, 'lv' => $lv, 'st' => $st, 'et' => $et]
                    );
                }

                $sh = preview_engine::hash_app($app, $tsessid !== null ? $tsessid : 0);

                if (!$existing) {
                    $now = time();
                    $newa = new \stdClass();
                    $newa->applicantid = $tapplid;
                    $newa->instructorid = $tinstid;
                    $newa->certlevel = $lv;
                    $newa->venueid = $tvenid;
                    $newa->starttime = $st;
                    $newa->endtime = $et;
                    $newa->status = $astatus;
                    $newa->sessionid = $tsessid;
                    $newa->applicantnote = isset($app['applicantnote']) ? (string)$app['applicantnote'] : null;
                    $newa->managernote = isset($app['managernote']) ? (string)$app['managernote'] : null;
                    $newa->timecreated = !empty($app['timecreated']) ? (int)$app['timecreated'] : $now;
                    $newa->timemodified = !empty($app['timemodified']) ? (int)$app['timemodified'] : $now;
                    $newa->timesubmitted = isset($app['timesubmitted']) ? (int)$app['timesubmitted'] : 0;
                    $newa->timereviewed = $timereviewed;
                    $newa->reviewedby = $trevby;
                    $newa->timedeleted = $timedeleted;

                    $tappid = (int)$DB->insert_record('local_tm_cert_apps', $newa);
                    $after = $DB->get_record('local_tm_cert_apps', ['id' => $tappid], '*', MUST_EXIST);
                    self::record_tracking($importid, $gkey, 'local_tm_cert_apps', $tappid, 'insert', null, $after);
                    self::upsert_mig_map('app', $akey, $said, $tappid, $exporttime, (int)$after->timemodified, $sh, $importid);
                    $staged[] = ['apps', 'added'];
                } else {
                    $tappid = (int)$existing->id;
                    $th = preview_engine::hash_app((array)$existing, isset($existing->sessionid) ? (int)$existing->sessionid : 0);
                    $fresh = preview_engine::check_freshness(
                        'app',
                        $akey,
                        $exporttime,
                        (int)($app['timemodified'] ?? 0),
                        (int)$existing->timemodified,
                        $sh,
                        $th
                    );
                    if ($fresh['action'] === 'stale_skip') {
                        $staged[] = ['apps', 'stale_skipped'];
                    } else if ($fresh['action'] === 'skip') {
                        self::upsert_mig_map('app', $akey, $said, $tappid, $exporttime, (int)$existing->timemodified, $th, $importid);
                        $staged[] = ['apps', 'skipped'];
                    } else {
                        $before = clone $existing;
                        $upd = new \stdClass();
                        $upd->id = $tappid;
                        $upd->status = $astatus;
                        $upd->sessionid = $tsessid;
                        $upd->applicantnote = isset($app['applicantnote']) ? (string)$app['applicantnote'] : null;
                        $upd->managernote = isset($app['managernote']) ? (string)$app['managernote'] : null;
                        $upd->timereviewed = $timereviewed;
                        $upd->reviewedby = $trevby;
                        $upd->timedeleted = $timedeleted;
                        $srctm = (int)($app['timemodified'] ?? 0);
                        $upd->timemodified = ($srctm > (int)$existing->timemodified) ? $srctm : time();

                        $DB->update_record('local_tm_cert_apps', $upd);
                        $after = $DB->get_record('local_tm_cert_apps', ['id' => $tappid], '*', MUST_EXIST);
                        self::record_tracking($importid, $gkey, 'local_tm_cert_apps', $tappid, 'update', $before, $after);
                        self::upsert_mig_map('app', $akey, $said, $tappid, $exporttime, (int)$after->timemodified, $sh, $importid);
                        $staged[] = ['apps', 'updated'];
                    }
                }

                // Child: local_tm_cert_app_learners.
                if (!empty($learnersbyapp[$said]) && $dbman->table_exists('local_tm_cert_app_learners')) {
                    foreach ($learnersbyapp[$said] as $al) {
                        $suid = (isset($al['userid']) && $al['userid'] !== null && $al['userid'] !== '')
                            ? (int)$al['userid']
                            : 0;
                        $tuid = ($suid > 0 && isset($useridmap[$suid])) ? $useridmap[$suid] : null;
                        $email = (string)($al['email'] ?? '');

                        $existsal = false;
                        if ($tuid !== null) {
                            $existsal = $DB->record_exists('local_tm_cert_app_learners', [
                                'applicationid' => $tappid,
                                'userid' => $tuid,
                            ]);
                        } else if ($email !== '') {
                            $existsal = $DB->record_exists('local_tm_cert_app_learners', [
                                'applicationid' => $tappid,
                                'email' => $email,
                            ]);
                        }

                        if ($existsal) {
                            $staged[] = ['app_learners', 'skipped'];
                        } else {
                            $newal = new \stdClass();
                            $newal->applicationid = $tappid;
                            $newal->email = $email;
                            $newal->firstname = (string)($al['firstname'] ?? '');
                            $newal->lastname = (string)($al['lastname'] ?? '');
                            $newal->institution = isset($al['institution']) ? (string)$al['institution'] : null;
                            $newal->userid = $tuid;
                            $newal->candidateid = isset($al['candidateid']) ? (string)$al['candidateid'] : null;
                            $newal->scenario = isset($al['scenario']) ? (string)$al['scenario'] : null;
                            $newal->timecreated = !empty($al['timecreated']) ? (int)$al['timecreated'] : time();

                            $talid = (int)$DB->insert_record('local_tm_cert_app_learners', $newal);
                            $afteral = $DB->get_record('local_tm_cert_app_learners', ['id' => $talid], '*', MUST_EXIST);
                            self::record_tracking($importid, $gkey, 'local_tm_cert_app_learners', $talid, 'insert', null, $afteral);
                            $staged[] = ['app_learners', 'added'];
                        }
                    }
                }

                $transaction->allow_commit();
                self::flush_staged_stats($counts, $summary, $staged);
            } catch (\Throwable $e) {
                try {
                    $transaction->rollback($e);
                } catch (\Throwable $re) {
                    // Ignore.
                }
                self::add_stat($counts, $summary, 'apps', 'failed', 1);
                $errors[] = [
                    'group' => $gkey,
                    'error' => self::sanitize_error($e->getMessage()),
                ];
            }
        }
    }
}
