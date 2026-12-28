<?php
/**
 * Privacy subsystem for AICC national ID and account query logs.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\privacy;

defined('MOODLE_INTERNAL') || die();

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\core_userlist_provider {

    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_tm_cert_niduniq', [
            'userid' => 'privacy:metadata:niduniq:userid',
            'nationalid' => 'privacy:metadata:niduniq:nationalid',
            'timemodified' => 'privacy:metadata:niduniq:timemodified',
        ], 'privacy:metadata:niduniq');

        $collection->add_database_table('local_tm_cert_nidaudit', [
            'actorid' => 'privacy:metadata:nidaudit:actorid',
            'targetuserid' => 'privacy:metadata:nidaudit:targetuserid',
            'action' => 'privacy:metadata:nidaudit:action',
            'oldmasked' => 'privacy:metadata:nidaudit:oldmasked',
            'newmasked' => 'privacy:metadata:nidaudit:newmasked',
            'timecreated' => 'privacy:metadata:nidaudit:timecreated',
            'ip' => 'privacy:metadata:nidaudit:ip',
        ], 'privacy:metadata:nidaudit');

        $collection->add_database_table('local_tm_cert_acctqlog', [
            'timecreated' => 'privacy:metadata:acctqlog:timecreated',
            'ip' => 'privacy:metadata:acctqlog:ip',
            'method' => 'privacy:metadata:acctqlog:method',
            'querymasked' => 'privacy:metadata:acctqlog:querymasked',
            'resultcount' => 'privacy:metadata:acctqlog:resultcount',
        ], 'privacy:metadata:acctqlog');

        // Instructor account bridge (TM Online Training x AICC).
        $collection->add_database_table('local_tm_cert_idlink', [
            'parent_userid' => 'privacy:metadata:bridge_idlink:parent_userid',
            'aicc_userid' => 'privacy:metadata:bridge_idlink:aicc_userid',
            'username_at_link' => 'privacy:metadata:bridge_idlink:username_at_link',
            'sync_firstname' => 'privacy:metadata:bridge_idlink:sync_profile',
            'sync_lastname' => 'privacy:metadata:bridge_idlink:sync_profile',
            'sync_email' => 'privacy:metadata:bridge_idlink:sync_profile',
            'status' => 'privacy:metadata:bridge_idlink:status',
        ], 'privacy:metadata:bridge_idlink');
        $collection->add_database_table('local_tm_cert_bridge_pend', [
            'parent_userid' => 'privacy:metadata:bridge_pend:parent_userid',
            'fieldname' => 'privacy:metadata:bridge_pend:field',
            'value' => 'privacy:metadata:bridge_pend:value',
        ], 'privacy:metadata:bridge_pend');
        $collection->add_database_table('local_tm_cert_instvid', [
            'userid' => 'privacy:metadata:instvid:userid',
            'certlevel' => 'privacy:metadata:instvid:certlevel',
            'videourl' => 'privacy:metadata:instvid:videourl',
            'status' => 'privacy:metadata:instvid:status',
            'reviewnote' => 'privacy:metadata:instvid:reviewnote',
            'reviewedby' => 'privacy:metadata:instvid:reviewedby',
        ], 'privacy:metadata:instvid');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:instvidfiles');

        $collection->add_external_location_link('tm_online_training', [
            'userid' => 'privacy:metadata:bridge_peer:userid',
            'firstname' => 'privacy:metadata:bridge_peer:profile',
            'lastname' => 'privacy:metadata:bridge_peer:profile',
            'email' => 'privacy:metadata:bridge_peer:profile',
            'password' => 'privacy:metadata:bridge_peer:password',
        ], 'privacy:metadata:bridge_peer');

        return $collection;
    }

    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $contextlist = new contextlist();
        if ($DB->record_exists('local_tm_cert_niduniq', ['userid' => $userid])
            || $DB->record_exists('local_tm_cert_nidaudit', ['targetuserid' => $userid])
            || $DB->record_exists('local_tm_cert_nidaudit', ['actorid' => $userid])) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        if (!$contextlist->count()) {
            return;
        }
        $userid = (int)$contextlist->get_user()->id;
        $sysctx = \context_system::instance();
        if (!in_array($sysctx->id, $contextlist->get_contextids(), true)) {
            return;
        }
        $uniq = $DB->get_record('local_tm_cert_niduniq', ['userid' => $userid]);
        if ($uniq) {
            // Export masked only — never dump full national ID into privacy export by default.
            require_once(__DIR__ . '/../national_id_helper.php');
            writer::with_context($sysctx)->export_data(
                [get_string('privacy:path:nationalid', 'local_tm_certification')],
                (object)[
                    'nationalid_masked' => \local_tm_certification\national_id_helper::mask((string)$uniq->nationalid),
                    'timemodified' => (int)$uniq->timemodified,
                ]
            );
        }
        $audits = $DB->get_records_select(
            'local_tm_cert_nidaudit',
            'targetuserid = :t OR actorid = :a',
            ['t' => $userid, 'a' => $userid],
            'timecreated ASC'
        );
        foreach ($audits as $audit) {
            writer::with_context($sysctx)->export_data(
                [
                    get_string('privacy:path:nationalid_audit', 'local_tm_certification'),
                    (string)$audit->id,
                ],
                (object)[
                    'action' => $audit->action,
                    'oldmasked' => $audit->oldmasked,
                    'newmasked' => $audit->newmasked,
                    'timecreated' => (int)$audit->timecreated,
                ]
            );
        }
    }

    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel !== CONTEXT_SYSTEM) {
            return;
        }
        $DB->delete_records('local_tm_cert_niduniq');
        $DB->delete_records('local_tm_cert_nidaudit');
        // Query logs are IP-based operational logs; retain unless full system wipe requested.
    }

    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        $DB->delete_records('local_tm_cert_niduniq', ['userid' => $userid]);
        $DB->delete_records('local_tm_cert_nidaudit', ['targetuserid' => $userid]);
    }

    public static function get_users_in_context(userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        if ($context->contextlevel !== CONTEXT_SYSTEM) {
            return;
        }
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_tm_cert_niduniq}', []);
        $userlist->add_from_sql('targetuserid', 'SELECT targetuserid AS targetuserid FROM {local_tm_cert_nidaudit}', []);
    }

    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        if ($context->contextlevel !== CONTEXT_SYSTEM) {
            return;
        }
        $users = $userlist->get_userids();
        if (empty($users)) {
            return;
        }
        list($insql, $params) = $DB->get_in_or_equal($users);
        $DB->delete_records_select('local_tm_cert_niduniq', "userid $insql", $params);
        $DB->delete_records_select('local_tm_cert_nidaudit', "targetuserid $insql", $params);
    }
}
