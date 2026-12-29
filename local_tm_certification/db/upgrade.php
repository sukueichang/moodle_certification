<?php
/**
 * Upgrade steps for local_tm_certification.
 *
 * @package    local_tm_certification
 */

defined('MOODLE_INTERNAL') || die();

/**
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_tm_certification_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026072902) {
        $tablesxml = __DIR__ . '/install.xml';
        if (file_exists($tablesxml)) {
            $xmldbfile = new xmldb_file($tablesxml);
            if ($xmldbfile->loadXMLStructure()) {
                $structure = $xmldbfile->getStructure();
                foreach ($structure->getTables() as $table) {
                    if (!$dbman->table_exists($table)) {
                        $dbman->create_table($table);
                    }
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026072902, 'local', 'tm_certification');
    }

    if ($oldversion < 2026072904) {
        $sessiontable = new xmldb_table('local_tm_cert_sessions');
        $venueid = new xmldb_field('venueid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'certlevel');
        if (!$dbman->field_exists($sessiontable, $venueid)) {
            $dbman->add_field($sessiontable, $venueid);
        }

        $venuetable = new xmldb_table('local_tm_cert_venues');
        if (!$dbman->table_exists($venuetable)) {
            $venuetable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $venuetable->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $venuetable->add_field('certlevel', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'basic');
            $venuetable->add_field('active', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
            $venuetable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $venuetable->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $venuetable->add_field('createdby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $venuetable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $venuetable->add_index('idx_level', XMLDB_INDEX_NOTUNIQUE, ['certlevel']);
            $venuetable->add_index('idx_active', XMLDB_INDEX_NOTUNIQUE, ['active']);
            $dbman->create_table($venuetable);
        }

        $insttable = new xmldb_table('local_tm_cert_instlvl');
        if (!$dbman->table_exists($insttable)) {
            $insttable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $insttable->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $insttable->add_field('certlevel', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'basic');
            $insttable->add_field('active', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
            $insttable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $insttable->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $insttable->add_field('createdby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $insttable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $insttable->add_key('uq_user_level', XMLDB_KEY_UNIQUE, ['userid', 'certlevel']);
            $insttable->add_index('idx_user', XMLDB_INDEX_NOTUNIQUE, ['userid']);
            $insttable->add_index('idx_level', XMLDB_INDEX_NOTUNIQUE, ['certlevel']);
            $dbman->create_table($insttable);
        }

        upgrade_plugin_savepoint(true, 2026072904, 'local', 'tm_certification');
    }

    if ($oldversion < 2026072905) {
        $certtable = new xmldb_table('local_tm_cert_instrcert');
        if (!$dbman->table_exists($certtable)) {
            $certtable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $certtable->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $certtable->add_field('certifiedat', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $certtable->add_field('renewedat', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $certtable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $certtable->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $certtable->add_field('updatedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $certtable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $certtable->add_key('uq_userid', XMLDB_KEY_UNIQUE, ['userid']);
            $dbman->create_table($certtable);
        }
        upgrade_plugin_savepoint(true, 2026072905, 'local', 'tm_certification');
    }

    if ($oldversion < 2026072906) {
        $venuetable = new xmldb_table('local_tm_cert_venues');
        $venuecode = new xmldb_field('venuecode', XMLDB_TYPE_CHAR, '50', null, null, null, null, 'id');
        if (!$dbman->field_exists($venuetable, $venuecode)) {
            $dbman->add_field($venuetable, $venuecode);
        }
        $key = new xmldb_key('uq_venue_code', XMLDB_KEY_UNIQUE, ['venuecode']);
        // Moodle 3.9 database_manager does not implement key_exists().
        if (method_exists($dbman, 'key_exists')) {
            if (!$dbman->key_exists($venuetable, $key)) {
                $dbman->add_key($venuetable, $key);
            }
        } else {
            try {
                $dbman->add_key($venuetable, $key);
            } catch (\ddl_exception $e) {
                // Ignore duplicate-key case on rerun without savepoint.
                if (stripos($e->getMessage(), 'already exists') === false
                    && stripos($e->getMessage(), 'Duplicate') === false) {
                    throw $e;
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026072906, 'local', 'tm_certification');
    }

    if ($oldversion < 2026072907) {
        $venuetable = new xmldb_table('local_tm_cert_venues');

        $passedat = new xmldb_field('passedat', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'certlevel');
        if (!$dbman->field_exists($venuetable, $passedat)) {
            $dbman->add_field($venuetable, $passedat);
        }

        // Replace unique(venuecode) with unique(venuecode, certlevel) to allow same venue code across levels.
        $oldkey = new xmldb_key('uq_venue_code', XMLDB_KEY_UNIQUE, ['venuecode']);
        try {
            $dbman->drop_key($venuetable, $oldkey);
        } catch (\ddl_exception $e) {
            // old key may not exist on some upgrade paths.
        }
        $newkey = new xmldb_key('uq_venue_code_lvl', XMLDB_KEY_UNIQUE, ['venuecode', 'certlevel']);
        if (method_exists($dbman, 'key_exists')) {
            if (!$dbman->key_exists($venuetable, $newkey)) {
                $dbman->add_key($venuetable, $newkey);
            }
        } else {
            try {
                $dbman->add_key($venuetable, $newkey);
            } catch (\ddl_exception $e) {
                if (stripos($e->getMessage(), 'already exists') === false
                    && stripos($e->getMessage(), 'Duplicate') === false) {
                    throw $e;
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026072907, 'local', 'tm_certification');
    }

    if ($oldversion < 2026072908) {
        $apptable = new xmldb_table('local_tm_cert_apps');
        if (!$dbman->table_exists($apptable)) {
            $apptable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $apptable->add_field('applicantid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $apptable->add_field('instructorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $apptable->add_field('certlevel', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'basic');
            $apptable->add_field('venueid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $apptable->add_field('starttime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $apptable->add_field('endtime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $apptable->add_field('status', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $apptable->add_field('sessionid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $apptable->add_field('applicantnote', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $apptable->add_field('managernote', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $apptable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $apptable->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $apptable->add_field('timesubmitted', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $apptable->add_field('timereviewed', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $apptable->add_field('reviewedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $apptable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $apptable->add_index('idx_status', XMLDB_INDEX_NOTUNIQUE, ['status']);
            $apptable->add_index('idx_applicant', XMLDB_INDEX_NOTUNIQUE, ['applicantid']);
            $apptable->add_index('idx_instructor', XMLDB_INDEX_NOTUNIQUE, ['instructorid']);
            $apptable->add_index('idx_sessionid', XMLDB_INDEX_NOTUNIQUE, ['sessionid']);
            $dbman->create_table($apptable);
        }
        upgrade_plugin_savepoint(true, 2026072908, 'local', 'tm_certification');
    }

    if ($oldversion < 2026073000) {
        $candtable = new xmldb_table('local_tm_cert_candidates');
        if (!$dbman->table_exists($candtable)) {
            $candtable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $candtable->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $candtable->add_field('candidateid', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
            $candtable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $candtable->add_field('createdby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $candtable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $candtable->add_key('uq_userid', XMLDB_KEY_UNIQUE, ['userid']);
            $candtable->add_key('uq_candidateid', XMLDB_KEY_UNIQUE, ['candidateid']);
            $dbman->create_table($candtable);
        }

        $learntable = new xmldb_table('local_tm_cert_app_learners');
        if (!$dbman->table_exists($learntable)) {
            $learntable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $learntable->add_field('applicationid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $learntable->add_field('email', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
            $learntable->add_field('firstname', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
            $learntable->add_field('lastname', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
            $learntable->add_field('institution', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $learntable->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $learntable->add_field('candidateid', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $learntable->add_field('scenario', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $learntable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $learntable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $learntable->add_index('idx_app', XMLDB_INDEX_NOTUNIQUE, ['applicationid']);
            $learntable->add_index('idx_email', XMLDB_INDEX_NOTUNIQUE, ['email']);
            $dbman->create_table($learntable);
        }

        upgrade_plugin_savepoint(true, 2026073000, 'local', 'tm_certification');
    }

    if ($oldversion < 2026073034) {
        $pwtable = new xmldb_table('local_tm_cert_pwbackup');
        if (!$dbman->table_exists($pwtable)) {
            $pwtable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $pwtable->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $pwtable->add_field('passwordhash', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $pwtable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $pwtable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $pwtable->add_key('uq_userid', XMLDB_KEY_UNIQUE, ['userid']);
            $dbman->create_table($pwtable);
        }
        upgrade_plugin_savepoint(true, 2026073034, 'local', 'tm_certification');
    }

    if ($oldversion < 2026073037) {
        // Formerly enabled auto-harden of mapped courses; feature removed (see 2026073040).
        upgrade_plugin_savepoint(true, 2026073037, 'local', 'tm_certification');
    }

    if ($oldversion < 2026073038) {
        $apptable = new xmldb_table('local_tm_cert_apps');
        $timedeleted = new xmldb_field('timedeleted', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'reviewedby');
        if (!$dbman->field_exists($apptable, $timedeleted)) {
            $dbman->add_field($apptable, $timedeleted);
        }
        $idx = new xmldb_index('idx_timedeleted', XMLDB_INDEX_NOTUNIQUE, ['timedeleted']);
        if (!$dbman->index_exists($apptable, $idx)) {
            $dbman->add_index($apptable, $idx);
        }
        upgrade_plugin_savepoint(true, 2026073038, 'local', 'tm_certification');
    }

    if ($oldversion < 2026073039) {
        // Formerly re-applied auto-harden; feature removed (see 2026073040).
        upgrade_plugin_savepoint(true, 2026073039, 'local', 'tm_certification');
    }

    if ($oldversion < 2026073040) {
        // Drop auto-hide setting; do not change course visibility (site admin may restore manually).
        unset_config('auto_harden_mapped_courses', 'local_tm_certification');
        upgrade_plugin_savepoint(true, 2026073040, 'local', 'tm_certification');
    }

    if ($oldversion < 2026073041) {
        // Prerequisite practical: also accept legacy 〔參〕 on mapped attendance (no DB change).
        upgrade_plugin_savepoint(true, 2026073041, 'local', 'tm_certification');
    }

    if ($oldversion < 2026073051) {
        $sessiontable = new xmldb_table('local_tm_cert_sessions');
        $checkintoken = new xmldb_field('checkintoken', XMLDB_TYPE_CHAR, '64', null, null, null, null, 'attendancesessid');
        if (!$dbman->field_exists($sessiontable, $checkintoken)) {
            $dbman->add_field($sessiontable, $checkintoken);
        }

        $rctable = new xmldb_table('local_tm_cert_rollcall');
        if (!$dbman->table_exists($rctable)) {
            $rctable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $rctable->add_field('sessionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $rctable->add_field('enrolid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $rctable->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $rctable->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'present');
            $rctable->add_field('source', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'staff');
            $rctable->add_field('timemarked', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $rctable->add_field('markedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $rctable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $rctable->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $rctable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $rctable->add_key('uq_session_enrol', XMLDB_KEY_UNIQUE, ['sessionid', 'enrolid']);
            $rctable->add_index('idx_session', XMLDB_INDEX_NOTUNIQUE, ['sessionid']);
            $rctable->add_index('idx_userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
            $dbman->create_table($rctable);
        }

        upgrade_plugin_savepoint(true, 2026073051, 'local', 'tm_certification');
    }

    if ($oldversion < 2026082800) {
        // Ensure admin user-edit field for candidate ID (requires profilefield_tmcandidate).
        require_once(__DIR__ . '/../classes/profile_candidate_field.php');
        \local_tm_certification\profile_candidate_field::ensure_installed();
        upgrade_plugin_savepoint(true, 2026082800, 'local', 'tm_certification');
    }

    if ($oldversion < 2026082801) {
        // JS inject path on editadvanced + user_updated observer (no profilefield required).
        upgrade_plugin_savepoint(true, 2026082801, 'local', 'tm_certification');
    }

    if ($oldversion < 2026082802) {
        // Fix namespaced html_writer on editadvanced inject.
        upgrade_plugin_savepoint(true, 2026082802, 'local', 'tm_certification');
    }

    if ($oldversion < 2026082803) {
        // Pre-submit duplicate candidate ID check on user edit.
        upgrade_plugin_savepoint(true, 2026082803, 'local', 'tm_certification');
    }

    if ($oldversion < 2026083110) {
        // Assessment blueprint: per-level components + per-enrol results.
        // Legacy config keys (written_*/practical_pass_*) are NOT removed.
        $comptable = new xmldb_table('local_tm_cert_assess_comp');
        if (!$dbman->table_exists($comptable)) {
            $comptable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $comptable->add_field('certlevel', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'basic');
            $comptable->add_field('code', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
            $comptable->add_field('type', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'manual');
            $comptable->add_field('label', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $comptable->add_field('passscore', XMLDB_TYPE_NUMBER, '10', '2', XMLDB_NOTNULL, null, '0');
            $comptable->add_field('required', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
            $comptable->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $comptable->add_field('quizcmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $comptable->add_field('active', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
            $comptable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $comptable->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $comptable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $comptable->add_key('uq_level_code', XMLDB_KEY_UNIQUE, ['certlevel', 'code']);
            $comptable->add_index('idx_level_active', XMLDB_INDEX_NOTUNIQUE, ['certlevel', 'active']);
            $dbman->create_table($comptable);
        }

        $restable = new xmldb_table('local_tm_cert_assess_res');
        if (!$dbman->table_exists($restable)) {
            $restable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $restable->add_field('enrolid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $restable->add_field('componentid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $restable->add_field('score', XMLDB_TYPE_NUMBER, '10', '2', null, null, null);
            $restable->add_field('passed', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $restable->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $restable->add_field('modifiedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $restable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $restable->add_key('uq_enrol_comp', XMLDB_KEY_UNIQUE, ['enrolid', 'componentid']);
            $restable->add_index('idx_enrol', XMLDB_INDEX_NOTUNIQUE, ['enrolid']);
            $restable->add_index('idx_component', XMLDB_INDEX_NOTUNIQUE, ['componentid']);
            $dbman->create_table($restable);
        }

        require_once(__DIR__ . '/../classes/assessment_manager.php');
        \local_tm_certification\assessment_manager::seed_blueprints_from_legacy_config();
        \local_tm_certification\assessment_manager::migrate_legacy_enrol_scores_to_results();

        upgrade_plugin_savepoint(true, 2026083110, 'local', 'tm_certification');
    }

    if ($oldversion < 2026083113) {
        // Mistaken direction (read attendance); corrected in 2026083114.
        require_once(__DIR__ . '/../classes/assessment_manager.php');
        \local_tm_certification\assessment_manager::convert_manual_practicals_to_attendance();
        upgrade_plugin_savepoint(true, 2026083113, 'local', 'tm_certification');
    }

    if ($oldversion < 2026083114) {
        // Practical = enter 0–100; ≥ passscore → auto 〔參〕, else 〔缺〕 (original product behaviour).
        require_once(__DIR__ . '/../classes/assessment_manager.php');
        \local_tm_certification\assessment_manager::convert_attendance_practicals_to_manual();
        upgrade_plugin_savepoint(true, 2026083114, 'local', 'tm_certification');
    }

    if ($oldversion < 2026083115) {
        // Drop optional "required" UX: every component always counts toward overall pass.
        if ($dbman->table_exists(new xmldb_table('local_tm_cert_assess_comp'))) {
            $DB->set_field('local_tm_cert_assess_comp', 'required', 1);
        }
        upgrade_plugin_savepoint(true, 2026083115, 'local', 'tm_certification');
    }

    if ($oldversion < 2026083118) {
        // Per-component attendance: copy legacy level map into manuals with empty quizcmid.
        require_once(__DIR__ . '/../classes/assessment_manager.php');
        \local_tm_certification\assessment_manager::migrate_level_attendance_into_manuals();
        upgrade_plugin_savepoint(true, 2026083118, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120700) {
        // AICC P1: national ID uniqueness/audit + public account query log.
        $niduniq = new xmldb_table('local_tm_cert_niduniq');
        if (!$dbman->table_exists($niduniq)) {
            $niduniq->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $niduniq->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $niduniq->add_field('nationalid', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
            $niduniq->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $niduniq->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $niduniq->add_key('uq_userid', XMLDB_KEY_UNIQUE, ['userid']);
            $niduniq->add_key('uq_nationalid', XMLDB_KEY_UNIQUE, ['nationalid']);
            $dbman->create_table($niduniq);
        }

        $nidaudit = new xmldb_table('local_tm_cert_nidaudit');
        if (!$dbman->table_exists($nidaudit)) {
            $nidaudit->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $nidaudit->add_field('actorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $nidaudit->add_field('targetuserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $nidaudit->add_field('action', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
            $nidaudit->add_field('oldmasked', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $nidaudit->add_field('newmasked', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $nidaudit->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $nidaudit->add_field('ip', XMLDB_TYPE_CHAR, '45', null, null, null, null);
            $nidaudit->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $nidaudit->add_index('idx_target', XMLDB_INDEX_NOTUNIQUE, ['targetuserid']);
            $nidaudit->add_index('idx_actor', XMLDB_INDEX_NOTUNIQUE, ['actorid']);
            $nidaudit->add_index('idx_time', XMLDB_INDEX_NOTUNIQUE, ['timecreated']);
            $dbman->create_table($nidaudit);
        }

        $acctqlog = new xmldb_table('local_tm_cert_acctqlog');
        if (!$dbman->table_exists($acctqlog)) {
            $acctqlog->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $acctqlog->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $acctqlog->add_field('ip', XMLDB_TYPE_CHAR, '45', null, XMLDB_NOTNULL, null, null);
            $acctqlog->add_field('method', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
            $acctqlog->add_field('querymasked', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $acctqlog->add_field('resultcount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $acctqlog->add_field('captchaok', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $acctqlog->add_field('ratelimok', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $acctqlog->add_field('deniedreason', XMLDB_TYPE_CHAR, '40', null, null, null, null);
            $acctqlog->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $acctqlog->add_index('idx_time', XMLDB_INDEX_NOTUNIQUE, ['timecreated']);
            $acctqlog->add_index('idx_ip_time', XMLDB_INDEX_NOTUNIQUE, ['ip', 'timecreated']);
            $dbman->create_table($acctqlog);
        }

        require_once(__DIR__ . '/../classes/national_id_manager.php');
        \local_tm_certification\national_id_manager::ensure_profile_field();

        // Public PII query defaults OFF until privacy review passes.
        if (get_config('local_tm_certification', 'acctquery_enabled') === false) {
            set_config('acctquery_enabled', 0, 'local_tm_certification');
        }
        if (get_config('local_tm_certification', 'acctquery_email_enabled') === false) {
            set_config('acctquery_email_enabled', 0, 'local_tm_certification');
        }
        if (get_config('local_tm_certification', 'acctquery_nid_enabled') === false) {
            set_config('acctquery_nid_enabled', 0, 'local_tm_certification');
        }
        if (get_config('local_tm_certification', 'acctquery_captcha_enabled') === false) {
            set_config('acctquery_captcha_enabled', 1, 'local_tm_certification');
        }
        if (get_config('local_tm_certification', 'acctquery_rate_per_min') === false) {
            set_config('acctquery_rate_per_min', 5, 'local_tm_certification');
        }
        if (get_config('local_tm_certification', 'acctquery_rate_per_hour') === false) {
            set_config('acctquery_rate_per_hour', 30, 'local_tm_certification');
        }

        upgrade_plugin_savepoint(true, 2026120700, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120701) {
        // AICC P1 C2 is code/config only; keep gap roles dynamically defaulted
        // to the configured examinee roles until an administrator saves them.
        upgrade_plugin_savepoint(true, 2026120701, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120702) {
        // Roster national-ID edit UI + CSV formula neutralise (no schema change).
        upgrade_plugin_savepoint(true, 2026120702, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120703) {
        // Site acceptance CLI + C6 runbook tooling (no schema change).
        upgrade_plugin_savepoint(true, 2026120703, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120704) {
        // RC2 contract hardening: privacy ack gate + session-bound resetToken.
        if (get_config('local_tm_certification', 'acctquery_privacy_ack') === false) {
            set_config('acctquery_privacy_ack', 0, 'local_tm_certification');
        }
        // Keep public PII off until ack + master switch are both set.
        if (!(int)get_config('local_tm_certification', 'acctquery_privacy_ack')) {
            set_config('acctquery_enabled', 0, 'local_tm_certification');
        }
        upgrade_plugin_savepoint(true, 2026120704, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120800) {
        // AICC Dashboard industrial UI preview (index.php shell only; no schema).
        upgrade_plugin_savepoint(true, 2026120800, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120801) {
        // Apply same industrial shell to Moodle home / My home injection card.
        upgrade_plugin_savepoint(true, 2026120801, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120802) {
        // Force-load dashboard CSS + critical inline shell styles on site home.
        upgrade_plugin_savepoint(true, 2026120802, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120803) {
        // Dashboard UI preview V2 (typography / nav icons / cards; no schema).
        upgrade_plugin_savepoint(true, 2026120803, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120810) {
        // P1 Design System + P2 appearance admin (config JSON; no schema).
        if (get_config('local_tm_certification', 'appearance_settings') === false) {
            require_once(__DIR__ . '/../classes/appearance_manager.php');
            set_config(
                'appearance_settings',
                json_encode(\local_tm_certification\appearance_manager::defaults()),
                'local_tm_certification'
            );
        }
        upgrade_plugin_savepoint(true, 2026120810, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120811) {
        // Appearance admin UX: font dropdowns, tabs, sticky preview (no schema).
        upgrade_plugin_savepoint(true, 2026120811, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120812) {
        // Phase 3 student UI: my_certificates / my_result / checkin shell (no schema).
        upgrade_plugin_savepoint(true, 2026120812, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120813) {
        // Phase 4 ops UI: apply/sessions/review/enrol/roster/scores/QR/cert batch shell.
        upgrade_plugin_savepoint(true, 2026120813, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120814) {
        // Hotfix: stop DS font-family from overriding Moodle/FA icons.
        upgrade_plugin_savepoint(true, 2026120814, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120815) {
        // Phase 5 admin tools UI shell (venues/instructors/assess/migrate/query/backfill).
        upgrade_plugin_savepoint(true, 2026120815, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120816) {
        // Hotfix: account_query role_get_names Moodle 3.10-compatible args.
        upgrade_plugin_savepoint(true, 2026120816, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120817) {
        // Phase 6 Settings Center + Phase 7 RC (U24–U29 AICC shells; shared config).
        upgrade_plugin_savepoint(true, 2026120817, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120818) {
        // Hotfix: App Shell sidebar toggle first-paint (document delegation).
        upgrade_plugin_savepoint(true, 2026120818, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120819) {
        // Hotfix: inline toggle bootstrap + JS cache-bust (0.18.1 insufficient on site).
        upgrade_plugin_savepoint(true, 2026120819, 'local', 'tm_certification');
    }

    if ($oldversion < 2026120920) {
        // AICC Site B migration import, mapping, and change-tracking tables.
        $table = new xmldb_table('local_tm_cert_mig_imp');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('packageid', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sourceurl', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('exporttime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('datefrom', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('dateto', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('actorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecompleted', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'running');
        $table->add_field('archivepath', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('backuppath', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('zipsize', XMLDB_TYPE_INTEGER, '18', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('zipsha256', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('addedcount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('updatedcount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('skippedcount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('failedcount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('summaryjson', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('errorjson', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('restorestatus', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'none');
        $table->add_field('restoredby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timerestored', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('idx_packageid', XMLDB_INDEX_NOTUNIQUE, ['packageid']);
        $table->add_index('idx_timecreated', XMLDB_INDEX_NOTUNIQUE, ['timecreated']);
        $table->add_index('idx_status', XMLDB_INDEX_NOTUNIQUE, ['status']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_tm_cert_mig_map');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('entitytype', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
        $table->add_field('naturalkey', XMLDB_TYPE_CHAR, '191', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sourceid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('targetid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('lastexporttime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('lastrecordtime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('contenthash', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('lastimportid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('uq_type_key', XMLDB_KEY_UNIQUE, ['entitytype', 'naturalkey']);
        $table->add_index('idx_target', XMLDB_INDEX_NOTUNIQUE, ['entitytype', 'targetid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_tm_cert_mig_trk');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('importid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('groupkey', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('tablename', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('recordid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('action', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
        $table->add_field('beforejson', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('afterhash', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('idx_importid', XMLDB_INDEX_NOTUNIQUE, ['importid']);
        $table->add_index('idx_table_rec', XMLDB_INDEX_NOTUNIQUE, ['tablename', 'recordid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026120920, 'local', 'tm_certification');
    }

    if ($oldversion < 2026121001) {
        // Audit log table for deleted/missing user orphan cleanup (never auto-cleans on upgrade).
        $table = new xmldb_table('local_tm_cert_orphan_log');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('targetuserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('accountstate', XMLDB_TYPE_CHAR, '24', null, XMLDB_NOTNULL, null, null);
        $table->add_field('category', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
        $table->add_field('action', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
        $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'completed');
        $table->add_field('actorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('reason', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('detailsjson', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('ip', XMLDB_TYPE_CHAR, '45', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('idx_targetuserid', XMLDB_INDEX_NOTUNIQUE, ['targetuserid']);
        $table->add_index('idx_timecreated', XMLDB_INDEX_NOTUNIQUE, ['timecreated']);
        $table->add_index('idx_action', XMLDB_INDEX_NOTUNIQUE, ['action']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026121001, 'local', 'tm_certification');
    }

    if ($oldversion < 2026121008) {
        // Public directory columns. listed DEFAULT 1 fills existing rows; do not update them.
        $table = new xmldb_table('local_tm_cert_venues');

        $country = new xmldb_field('country', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'createdby');
        if (!$dbman->field_exists($table, $country)) {
            $dbman->add_field($table, $country);
        }

        $city = new xmldb_field('city', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'country');
        if (!$dbman->field_exists($table, $city)) {
            $dbman->add_field($table, $city);
        }

        $address = new xmldb_field('address', XMLDB_TYPE_CHAR, '500', null, null, null, null, 'city');
        if (!$dbman->field_exists($table, $address)) {
            $dbman->add_field($table, $address);
        }

        $latitude = new xmldb_field('latitude', XMLDB_TYPE_NUMBER, '10', null, null, null, null, 'address');
        $latitude->setDecimals(6);
        if (!$dbman->field_exists($table, $latitude)) {
            $dbman->add_field($table, $latitude);
        }

        $longitude = new xmldb_field('longitude', XMLDB_TYPE_NUMBER, '10', null, null, null, null, 'latitude');
        $longitude->setDecimals(6);
        if (!$dbman->field_exists($table, $longitude)) {
            $dbman->add_field($table, $longitude);
        }

        $listed = new xmldb_field('listed', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'longitude');
        if (!$dbman->field_exists($table, $listed)) {
            $dbman->add_field($table, $listed);
        }

        $website = new xmldb_field('website', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'listed');
        if (!$dbman->field_exists($table, $website)) {
            $dbman->add_field($table, $website);
        }

        $contact = new xmldb_field('contact', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'website');
        if (!$dbman->field_exists($table, $contact)) {
            $dbman->add_field($table, $contact);
        }

        upgrade_plugin_savepoint(true, 2026121008, 'local', 'tm_certification');
    }

    if ($oldversion < 2026121021) {
        // Attendance stats, admin map preview, and Nominatim cache. No schema change.
        upgrade_plugin_savepoint(true, 2026121021, 'local', 'tm_certification');
    }

    if ($oldversion < 2026121109) {
        // Attempt count includes a completed result when rollcall is missing.
        // Explicit absent still excludes the enrol. No schema change.
        upgrade_plugin_savepoint(true, 2026121109, 'local', 'tm_certification');
    }

    if ($oldversion < 2026121111) {
        // Venue map-link helper and instructor stat card layout. No schema change.
        upgrade_plugin_savepoint(true, 2026121111, 'local', 'tm_certification');
    }

    if ($oldversion < 2026121112) {
        // Apply-form layout only. No schema change.
        upgrade_plugin_savepoint(true, 2026121112, 'local', 'tm_certification');
    }

    if ($oldversion < 2026121410) {
        // R18: session delete audit log (survives session row removal).
        $table = new xmldb_table('local_tm_cert_sessdellog');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('actorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('actorusername', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
        $table->add_field('actorrole', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sessionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('sessionname', XMLDB_TYPE_CHAR, '200', null, null, null, null);
        $table->add_field('certlevel', XMLDB_TYPE_CHAR, '20', null, null, null, null);
        $table->add_field('starttime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('instructorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('venuename', XMLDB_TYPE_CHAR, '200', null, null, null, null);
        $table->add_field('enrolcount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('captchaok', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('outcome', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('reason', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('detailjson', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('ip', XMLDB_TYPE_CHAR, '45', null, null, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('idx_timecreated', XMLDB_INDEX_NOTUNIQUE, ['timecreated']);
        $table->add_index('idx_actorid', XMLDB_INDEX_NOTUNIQUE, ['actorid']);
        $table->add_index('idx_sessionid', XMLDB_INDEX_NOTUNIQUE, ['sessionid']);
        $table->add_index('idx_outcome', XMLDB_INDEX_NOTUNIQUE, ['outcome']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026121410, 'local', 'tm_certification');
    }

    if ($oldversion < 2026121502) {
        // Session delete audit UI: collapse by opid + natural-language summary. No schema change.
        upgrade_plugin_savepoint(true, 2026121502, 'local', 'tm_certification');
    }

    if ($oldversion < 2026121600) {
        // 0.27.0-AICC: TM Online Training instructor account bridge (local side).
        // Tables: idlink, bridge_pend (no passwords), bridge_opid (idempotency / nonce).
        $table = new xmldb_table('local_tm_cert_idlink');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('parent_userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('aicc_userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'pending_admin');
        $table->add_field('link_source', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'sso');
        $table->add_field('flags', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('username_at_link', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, '');
        $table->add_field('sync_firstname', XMLDB_TYPE_CHAR, '100', null, null, null, null);
        $table->add_field('sync_lastname', XMLDB_TYPE_CHAR, '100', null, null, null, null);
        $table->add_field('sync_email', XMLDB_TYPE_CHAR, '100', null, null, null, null);
        $table->add_field('ver_firstname', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('ver_lastname', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('ver_email', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('lastsync', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('drift_checked', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('ent_status', XMLDB_TYPE_CHAR, '20', null, null, null, null);
        $table->add_field('ent_checked', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('parent_auth', XMLDB_TYPE_CHAR, '20', null, null, null, null);
        $table->add_field('note', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('uq_parent', XMLDB_KEY_UNIQUE, ['parent_userid']);
        $table->add_index('idx_aicc', XMLDB_INDEX_NOTUNIQUE, ['aicc_userid']);
        $table->add_index('idx_status', XMLDB_INDEX_NOTUNIQUE, ['status']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_tm_cert_bridge_pend');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('opid', XMLDB_TYPE_CHAR, '36', null, XMLDB_NOTNULL, null, '');
        $table->add_field('parent_userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('aicc_userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('fieldname', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, '');
        $table->add_field('value', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('expected_version', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'pending_peer');
        $table->add_field('source_site', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'tm');
        $table->add_field('attempts', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('nextretry', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('lasterror', XMLDB_TYPE_CHAR, '40', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('idx_status_retry', XMLDB_INDEX_NOTUNIQUE, ['status', 'nextretry']);
        $table->add_index('idx_parent_field', XMLDB_INDEX_NOTUNIQUE, ['parent_userid', 'fieldname']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_tm_cert_bridge_opid');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('kind', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, 'op');
        $table->add_field('opid', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, '');
        $table->add_field('endpoint', XMLDB_TYPE_CHAR, '40', null, null, null, null);
        $table->add_field('status', XMLDB_TYPE_CHAR, '12', null, XMLDB_NOTNULL, null, 'running');
        $table->add_field('resultjson', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('expires', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('uq_kind_opid', XMLDB_KEY_UNIQUE, ['kind', 'opid']);
        $table->add_index('idx_expires', XMLDB_INDEX_NOTUNIQUE, ['expires']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Bridge defaults: OFF. Integration never auto-enables on upgrade.
        if (get_config('local_tm_certification', 'bridge_enabled') === false) {
            set_config('bridge_enabled', 0, 'local_tm_certification');
        }
        if (get_config('local_tm_certification', 'bridge_peer_ack') === false) {
            set_config('bridge_peer_ack', 0, 'local_tm_certification');
        }
        upgrade_plugin_savepoint(true, 2026121600, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122301) {
        $table = new xmldb_table('local_tm_cert_instrcert');
        $fields = [
            'validfrom' => new xmldb_field('validfrom', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'renewedat'),
            'expiresat' => new xmldb_field('expiresat', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'validfrom'),
            'periodstart' => new xmldb_field('periodstart', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'expiresat'),
            'extendcheckedat' => new xmldb_field('extendcheckedat', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'periodstart'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        require_once(__DIR__ . '/../classes/session_manager.php');
        require_once(__DIR__ . '/../classes/catalog_manager.php');
        \local_tm_certification\catalog_manager::backfill_instructor_expiry_fields();
        upgrade_plugin_savepoint(true, 2026122301, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122302) {
        $sessiontable = new xmldb_table('local_tm_cert_sessions');
        $kind = new xmldb_field('sessionkind', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'exam', 'createdby');
        if (!$dbman->field_exists($sessiontable, $kind)) {
            $dbman->add_field($sessiontable, $kind);
        }
        $enroltable = new xmldb_table('local_tm_cert_enrols');
        $teach = new xmldb_field('teachstatus', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'practicalpass');
        if (!$dbman->field_exists($enroltable, $teach)) {
            $dbman->add_field($enroltable, $teach);
        }
        upgrade_plugin_savepoint(true, 2026122302, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122303) {
        $table = new xmldb_table('local_tm_cert_instvid');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('certlevel', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'basic');
        $table->add_field('purpose', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'renew');
        $table->add_field('sourcetype', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'url');
        $table->add_field('videourl', XMLDB_TYPE_CHAR, '500', null, null, null, null);
        $table->add_field('status', XMLDB_TYPE_CHAR, '12', null, XMLDB_NOTNULL, null, 'pending');
        $table->add_field('reviewnote', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('reviewedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('reviewedat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('idx_user', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        $table->add_index('idx_status', XMLDB_INDEX_NOTUNIQUE, ['status']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026122303, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122304) {
        $tpl = new xmldb_table('local_tm_cert_ictpl');
        $tpl->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tpl->add_field('kind', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'instructor');
        $tpl->add_field('certlevel', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'basic');
        $tpl->add_field('bgfilename', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $tpl->add_field('fieldsjson', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tpl->add_field('configured', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $tpl->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tpl->add_field('updatedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tpl->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $tpl->add_key('uq_kind_level', XMLDB_KEY_UNIQUE, ['kind', 'certlevel']);
        if (!$dbman->table_exists($tpl)) {
            $dbman->create_table($tpl);
        }

        $issued = new xmldb_table('local_tm_cert_icert');
        $issued->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $issued->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $issued->add_field('certlevel', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'basic');
        $issued->add_field('code', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $issued->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $issued->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $issued->add_key('uq_user_level', XMLDB_KEY_UNIQUE, ['userid', 'certlevel']);
        $issued->add_key('uq_code', XMLDB_KEY_UNIQUE, ['code']);
        $issued->add_index('idx_userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        if (!$dbman->table_exists($issued)) {
            $dbman->create_table($issued);
        }
        upgrade_plugin_savepoint(true, 2026122304, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122305) {
        // Observer registration for quiz-submit instructor-cert grants. No schema change.
        upgrade_plugin_savepoint(true, 2026122305, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122306) {
        // Favicon head tags must call the global Moodle html_writer. No schema change.
        upgrade_plugin_savepoint(true, 2026122306, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122307) {
        // Session-name preview selector and instructor-cert roster copy. No schema change.
        upgrade_plugin_savepoint(true, 2026122307, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122308) {
        // UI labels, filter-row layout, and instructor review placement. No schema change.
        upgrade_plugin_savepoint(true, 2026122308, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122309) {
        // Missing-expiry warning, instructor-cert stats inclusion, and intermediate instructor prerequisite.
        upgrade_plugin_savepoint(true, 2026122309, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122310) {
        // Certificate tables keep columns readable and scroll sideways on small screens. No schema change.
        upgrade_plugin_savepoint(true, 2026122310, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122311) {
        // Intermediate instructor grant and advanced video review re-check qualification gates. No schema change.
        upgrade_plugin_savepoint(true, 2026122311, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122401) {
        // Instructor level search reads username only when the roster query selected it. No schema change.
        upgrade_plugin_savepoint(true, 2026122401, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122402) {
        // Instructor certificate templates gain on-canvas preview, drag placement, and field visibility. No schema change.
        upgrade_plugin_savepoint(true, 2026122402, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122403) {
        // Instructor-certification pass cards count certification passes, not existing level grants. No schema change.
        upgrade_plugin_savepoint(true, 2026122403, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122404) {
        // Instructor-certification pass cards also count Admin grants, historical qualifications, and renewals. No schema change.
        upgrade_plugin_savepoint(true, 2026122404, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122405) {
        // Instructor certificate issue date prints year-month-day only. Editor arrow keys and Admin layout. No schema change.
        upgrade_plugin_savepoint(true, 2026122405, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122406) {
        // Instructor certificate editor scales preview font size to the PDF page. No schema change.
        upgrade_plugin_savepoint(true, 2026122406, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122407) {
        // Instructor certificate editor opens at PDF size and matches PDF text placement. No schema change.
        upgrade_plugin_savepoint(true, 2026122407, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122408) {
        // Certificate parameter dock stays in the work area. Instructor qualification page layout. No schema change.
        upgrade_plugin_savepoint(true, 2026122408, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122409) {
        // Instructor qualification upload stays collapsed until clicked. Closed-slot wording. No schema change.
        upgrade_plugin_savepoint(true, 2026122409, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122410) {
        // Instructor student search is site-wide and read-only. No schema change.
        upgrade_plugin_savepoint(true, 2026122410, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122411) {
        // Student search written attribution, sitting status, and historical attendance. No schema change.
        upgrade_plugin_savepoint(true, 2026122411, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122412) {
        // Session start/end display and open-session search status. No schema change.
        upgrade_plugin_savepoint(true, 2026122412, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122801) {
        // Student search score empty states and copy. No schema change.
        upgrade_plugin_savepoint(true, 2026122801, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122802) {
        // Instructor qualification display and certificate gallery. No schema change.
        upgrade_plugin_savepoint(true, 2026122802, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122803) {
        require_once(__DIR__ . '/../classes/appearance_manager.php');
        \local_tm_certification\appearance_manager::ensure_favicon_versioned_path();
        upgrade_plugin_savepoint(true, 2026122803, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122804) {
        // Instructor certificate gallery two-column layout. No schema change.
        upgrade_plugin_savepoint(true, 2026122804, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122901) {
        // Instructor qualification and Admin copy/labels only. No schema change.
        upgrade_plugin_savepoint(true, 2026122901, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122902) {
        // Batch certificate ZIP download: fullname fields and download hygiene. No schema change.
        upgrade_plugin_savepoint(true, 2026122902, 'local', 'tm_certification');
    }

    if ($oldversion < 2026122903) {
        // Institution venue category and public venue API. No schema change.
        upgrade_plugin_savepoint(true, 2026122903, 'local', 'tm_certification');
    }

    return true;
}
