<?php
/**
 * Integration-style tests for instructor bridge services (entitlement, idlink, profile sync, password delegation).
 *
 * @package    local_tm_certification
 * @category   test
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification;

use local_tm_certification\bridge\bridge_exception;
use local_tm_certification\bridge\entitlement;
use local_tm_certification\bridge\field_lock;
use local_tm_certification\bridge\idlink;
use local_tm_certification\bridge\password_control;
use local_tm_certification\bridge\password_service;
use local_tm_certification\bridge\profile_sync;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../classes/permissions_manager.php');

/**
 * @covers \local_tm_certification\bridge\entitlement
 * @covers \local_tm_certification\bridge\field_lock
 * @covers \local_tm_certification\bridge\idlink
 * @covers \local_tm_certification\bridge\profile_sync
 * @covers \local_tm_certification\bridge\password_service
 * @covers \local_tm_certification\bridge\password_control
 * @covers \local_tm_certification\task\reconcile_bridge_usernames
 */
class bridge_service_test extends \advanced_testcase {

    private const OPID = '123e4567-e89b-42d3-a456-426614174000';

    /** Create a role, mark it as the instructor role in plugin settings, return its id. */
    private function setup_instructor_role(): int {
        $roleid = $this->getDataGenerator()->create_role();
        set_config(permissions_manager::CFG_ROLES_INSTRUCT, (string)$roleid, 'local_tm_certification');
        return $roleid;
    }

    private function make_instructor(array $record = []): \stdClass {
        $roleid = (int)get_config('local_tm_certification', permissions_manager::CFG_ROLES_INSTRUCT);
        $user = $this->getDataGenerator()->create_user($record);
        role_assign($roleid, $user->id, \context_system::instance()->id);
        return $user;
    }

    public function test_entitlement_requires_system_context_role(): void {
        $this->resetAfterTest();
        $roleid = $this->setup_instructor_role();
        $course = $this->getDataGenerator()->create_course();

        $sys = $this->getDataGenerator()->create_user();
        role_assign($roleid, $sys->id, \context_system::instance()->id);
        $coursewide = $this->getDataGenerator()->create_user();
        role_assign($roleid, $coursewide->id, \context_course::instance($course->id)->id);
        $none = $this->getDataGenerator()->create_user();

        $this->assertTrue(entitlement::is_entitled($sys));
        $this->assertFalse(entitlement::is_entitled($coursewide), 'course-level role must not entitle');
        $this->assertFalse(entitlement::is_entitled($none));

        $sys->suspended = 1;
        $this->assertFalse(entitlement::is_entitled($sys), 'suspended users are never entitled');

        $desc = entitlement::describe($coursewide);
        $this->assertSame('system', $desc['role_scope']);
        $this->assertFalse($desc['entitled']);
    }

    public function test_entitlement_fails_closed_without_configured_role(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->assertFalse(entitlement::is_entitled($user));
    }

    public function test_idlink_register_is_idempotent_and_refuses_repointing(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ann', 'lastname' => 'Lee']);

        $link = idlink::register($user, 501, 'sso');
        $this->assertSame($user->username, $link->username_at_link);
        $again = idlink::register($user, 501, 'sso');
        $this->assertEquals($link->id, $again->id);

        try {
            idlink::register($user, 502, 'sso');
            $this->fail('re-pointing a link must conflict');
        } catch (bridge_exception $e) {
            $this->assertSame(bridge_exception::CONFLICT, $e->errcode);
        }
        $other = $this->getDataGenerator()->create_user();
        try {
            idlink::register($other, 501, 'sso');
            $this->fail('one AICC user must not link to two TM users');
        } catch (bridge_exception $e) {
            $this->assertSame(bridge_exception::CONFLICT, $e->errcode);
        }
    }

    public function test_username_is_reverted_for_linked_instructor(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['username' => 'instr.one']);
        idlink::register($user, 601, 'sso');

        $DB->set_field('user', 'username', 'renamed.by.admin', ['id' => $user->id]);
        profile_sync::on_user_updated((int)$user->id);

        $this->assertSame('instr.one', $DB->get_field('user', 'username', ['id' => $user->id]));
    }

    public function test_scheduled_reconcile_restores_rename_without_event(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['username' => 'csv.target']);
        $other = $this->getDataGenerator()->create_user(['username' => 'unlinked.user']);
        idlink::register($user, 611, 'sso');

        // Simulates CSV rename-only / direct DB change: no user_updated event.
        $DB->set_field('user', 'username', 'csv.renamed', ['id' => $user->id]);
        $DB->set_field('user', 'username', 'unlinked.renamed', ['id' => $other->id]);

        $this->assertSame(1, profile_sync::reconcile_usernames());
        $this->assertSame('csv.target', $DB->get_field('user', 'username', ['id' => $user->id]));
        $this->assertSame('unlinked.renamed', $DB->get_field('user', 'username', ['id' => $other->id]));
    }

    /**
     * Native TM password changes must never touch the bridge: no observer on password events, and the
     * profile sync / queue code has no password handling at all (zero peer calls, nothing queued).
     */
    public function test_profile_sync_and_observer_never_handle_passwords(): void {
        $dir = __DIR__ . '/../classes/';
        foreach (['bridge/profile_sync.php', 'task/process_bridge_pending.php', 'task/reconcile_bridge_usernames.php'] as $file) {
            $this->assertDoesNotMatchRegularExpressionCompat('/password/i', file_get_contents($dir . $file), $file);
        }
        // The observer only references the password_control logging helper, never a password event or value.
        $this->assertDoesNotMatchRegularExpressionCompat('/password_updated|update_password|->password\b|newpassword/i',
            file_get_contents($dir . 'observer.php'), 'observer.php');
        $events = file_get_contents(__DIR__ . '/../db/events.php');
        $this->assertStringNotContainsString('password', strtolower($events));
    }

    /** Mark the bridge active towards an unreachable peer (nothing listens on port 9). */
    private function activate_bridge_with_dead_peer(): void {
        set_config('bridge_enabled', 1, 'local_tm_certification');
        set_config('peer_enabled_ack', 1, 'local_tm_certification');
        set_config('peer_wwwroot', 'https://127.0.0.1:9', 'local_tm_certification');
        set_config('shared_secret', str_repeat('k', 48), 'local_tm_certification');
        $this->assertTrue(\local_tm_certification\bridge\config::active());
    }

    public function test_password_control_source_audit_is_clean(): void {
        $this->assertSame([], password_control::audit_sources());
        password_control::assert_no_peer_dependency_on_password_paths();
    }

    public function test_password_control_audit_detects_each_rule_violation(): void {
        $src = realpath(__DIR__ . '/..');
        $dst = make_request_directory();
        $files = ['db/events.php', 'lib.php', 'classes/bridge/profile_sync.php', 'classes/bridge/password_service.php',
            'classes/task/process_bridge_pending.php', 'classes/task/reconcile_bridge_usernames.php', 'classes/observer.php'];
        foreach ($files as $rel) {
            @mkdir(dirname($dst . '/' . $rel), 0777, true);
            copy($src . '/' . $rel, $dst . '/' . $rel);
        }
        $this->assertSame([], password_control::audit_sources($dst), 'copy starts compliant');

        file_put_contents($dst . '/db/events.php', "\n// '\\core\\event\\user_password_updated'\n", FILE_APPEND);
        file_put_contents($dst . '/lib.php',
            "\nfunction local_tm_certification_check_password_policy(\$p, \$u) { return ''; }\n", FILE_APPEND);
        file_put_contents($dst . '/classes/bridge/profile_sync.php', "\n// newpassword\n", FILE_APPEND);
        file_put_contents($dst . '/classes/bridge/password_service.php', "\n// client::request('health', [])\n", FILE_APPEND);
        $obs = file_get_contents($dst . '/classes/observer.php');
        file_put_contents($dst . '/classes/observer.php', str_replace('catch (\Throwable', 'catch (\Exception', $obs));

        $violations = implode("\n", password_control::audit_sources($dst));
        $this->assertStringContainsString('R1 db/events.php', $violations);
        $this->assertStringContainsString('R1 lib.php: check_password_policy', $violations);
        $this->assertStringContainsString('R2 classes/bridge/profile_sync.php', $violations);
        $this->assertStringContainsString('R3 classes/bridge/password_service.php: client::', $violations);
        $this->assertStringContainsString('R4 classes/observer.php: user_updated', $violations);
        $this->assertStringContainsString('R4 classes/observer.php: user_deleted', $violations);

        $this->expectException(\coding_exception::class);
        password_control::assert_no_peer_dependency_on_password_paths($dst);
    }

    public function test_events_registry_has_no_password_observer(): void {
        $observers = [];
        include(__DIR__ . '/../db/events.php');
        $this->assertNotEmpty($observers);
        foreach ($observers as $o) {
            $this->assertDoesNotMatchRegularExpressionCompat('/password/i', $o['eventname'], $o['eventname']);
        }
    }

    public function test_pending_queue_rejects_every_non_shared_field(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $link = idlink::register($user, 711, 'sso');

        $this->assertSame(idlink::FIELDS, password_control::allowed_pending_fields());
        $this->assertNotContains('username', password_control::allowed_pending_fields());
        foreach (['password', 'username', 'auth', 'idnumber', 'secret', 'EMAIL', ''] as $field) {
            $this->assertFalse(password_control::is_allowed_pending_field($field), $field);
            try {
                profile_sync::enqueue($link, $field, 'Correct-Horse-1!', time(), 0);
                $this->fail('enqueue accepted ' . $field);
            } catch (bridge_exception $e) {
                $this->assertSame(bridge_exception::VALIDATION, $e->errcode);
            }
            try {
                profile_sync::validate_value($field, 'value', (int)$user->id);
                $this->fail('validate_value accepted ' . $field);
            } catch (bridge_exception $e) {
                $this->assertSame(bridge_exception::VALIDATION, $e->errcode);
            }
        }
        $this->assertSame(0, $DB->count_records('local_tm_cert_bridge_pend'));
    }

    public function test_flush_drops_rows_outside_allowlist_without_peer_call(): void {
        global $DB;
        $this->resetAfterTest();
        $this->activate_bridge_with_dead_peer();
        $user = $this->getDataGenerator()->create_user();
        $link = idlink::register($user, 712, 'sso');
        $DB->insert_record('local_tm_cert_bridge_pend', (object)[
            'linkid' => $link->id, 'parent_userid' => $user->id, 'aicc_userid' => 712,
            'fieldname' => 'username', 'newvalue' => 'x', 'value_hash' => idlink::field_hash('x'),
            'opid' => self::OPID, 'source_site' => 'tm', 'actorid' => 0, 'expected_version' => 1,
            'status' => profile_sync::ST_PENDING, 'attempts' => 0, 'nextretry' => 0,
            'timecreated' => time(), 'timemodified' => time(),
        ]);

        $stats = profile_sync::flush(30);
        $this->assertSame(1, $stats['dropped']);
        $this->assertSame(0, $stats['retry'] + $stats['committed'] + $stats['dead_letter']);
        $this->assertSame(0, $DB->count_records('local_tm_cert_bridge_pend'));
    }

    /**
     * R1 + R3: with the bridge active and the peer unreachable, native password writes succeed, queue nothing and
     * make no peer attempt (no pending row = attempt() never ran, it only delivers queued rows).
     */
    public function test_native_password_change_with_dead_peer_succeeds_and_queues_nothing(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/user/lib.php');
        $this->resetAfterTest();
        $this->activate_bridge_with_dead_peer();
        $user = $this->getDataGenerator()->create_user(['username' => 'pw.instr', 'password' => 'Old-Passw0rd!x']);
        idlink::register($user, 721, 'sso');

        // Own change / forgot password / Admin form: update_internal_user_password (user_password_updated only).
        $this->assertTrue(update_internal_user_password($DB->get_record('user', ['id' => $user->id]), 'New-Passw0rd!1'));
        $this->assertTrue(validate_internal_user_password($DB->get_record('user', ['id' => $user->id]), 'New-Passw0rd!1'));

        // Admin / WS path through user_update_user with a password: fires user_updated -> our observer.
        user_update_user((object)['id' => $user->id, 'password' => 'Newer-Passw0rd!2'], true, true);
        $this->assertTrue(validate_internal_user_password($DB->get_record('user', ['id' => $user->id]), 'Newer-Passw0rd!2'));

        // CSV path: hash written directly, then user_updated.
        $DB->set_field('user', 'password', hash_internal_user_password('Csv-Passw0rd!3'), ['id' => $user->id]);
        \core\event\user_updated::create_from_userid($user->id)->trigger();

        $this->assertSame(0, $DB->count_records('local_tm_cert_bridge_pend'));
        $this->assertSame('pw.instr', $DB->get_field('user', 'username', ['id' => $user->id]));
    }

    public function test_observer_push_is_deferred_inside_transaction(): void {
        global $DB;
        $this->resetAfterTest();
        $this->activate_bridge_with_dead_peer();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Before']);
        $link = idlink::register($user, 731, 'sso');

        $tx = $DB->start_delegated_transaction();
        $DB->set_field('user', 'firstname', 'After', ['id' => $user->id]);
        profile_sync::on_user_updated((int)$user->id);
        $tx->allow_commit();

        $row = $DB->get_record('local_tm_cert_bridge_pend', ['linkid' => $link->id, 'fieldname' => 'firstname'], '*', MUST_EXIST);
        $this->assertSame(0, (int)$row->attempts, 'no peer attempt inside the transaction');
        $this->assertSame(0, (int)$row->nextretry, 'due for the next scheduled run');
    }

    public function test_observer_failure_logger_accepts_errors(): void {
        password_control::log_observer_failure('test observer', new \TypeError('boom'));
        $this->assertDebuggingCalled();
    }

    public function test_username_reconcile_task_runs_every_minute_and_restores_csv_rename(): void {
        global $DB;
        $this->resetAfterTest();

        $tasks = [];
        include(__DIR__ . '/../db/tasks.php');
        $found = null;
        foreach ($tasks as $t) {
            if ($t['classname'] === 'local_tm_certification\\task\\reconcile_bridge_usernames') {
                $found = $t;
            }
        }
        $this->assertNotNull($found);
        $this->assertContains($found['minute'], ['*', '*/1']);
        $this->assertSame('*', $found['hour']);
        $this->assertSame(1, task\reconcile_bridge_usernames::RESIDUAL_WINDOW_MINUTES);

        $user = $this->getDataGenerator()->create_user(['username' => 'csv.minute']);
        idlink::register($user, 741, 'sso');
        $DB->set_field('user', 'username', 'csv.minute.renamed', ['id' => $user->id]);

        $this->expectOutputRegex('/usernames_reverted=1/');
        (new task\reconcile_bridge_usernames())->execute();
        $this->assertSame('csv.minute', $DB->get_field('user', 'username', ['id' => $user->id]));
    }

    public function test_username_reconcile_skips_inactive_links_and_survives_taken_username(): void {
        global $DB;
        $this->resetAfterTest();
        $revoked = $this->getDataGenerator()->create_user(['username' => 'revoked.instr']);
        $rlink = idlink::register($revoked, 751, 'sso');
        idlink::set_status((int)$rlink->id, idlink::STATUS_REVOKED);
        $DB->set_field('user', 'username', 'revoked.renamed', ['id' => $revoked->id]);

        $user = $this->getDataGenerator()->create_user(['username' => 'taken.orig']);
        idlink::register($user, 752, 'sso');
        $DB->set_field('user', 'username', 'taken.renamed', ['id' => $user->id]);
        $this->getDataGenerator()->create_user(['username' => 'taken.orig']);

        $stats = [];
        $this->assertSame(0, profile_sync::reconcile_usernames(500, $stats));
        $this->assertSame(1, $stats['conflict']);
        $this->assertSame('revoked.renamed', $DB->get_field('user', 'username', ['id' => $revoked->id]));
        $this->assertSame('taken.renamed', $DB->get_field('user', 'username', ['id' => $user->id]));
    }

    /**
     * D18: the original username is held by another account => that account is never overwritten, the outcome
     * is conflict (never success), the case is logged once with the user id only and stays in the alert list
     * until a later run can restore it.
     */
    public function test_username_revert_conflict_never_overwrites_other_account_and_is_tracked(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['username' => 'alice.instr']);
        $link = idlink::register($user, 761, 'sso');
        $DB->set_field('user', 'username', 'alice.tmp', ['id' => $user->id]);
        $taker = $this->getDataGenerator()->create_user(['username' => 'alice.instr']);

        $sink = $this->redirectEvents();
        $fresh = $DB->get_record('user', ['id' => $user->id]);
        $this->assertSame(profile_sync::REVERT_CONFLICT, profile_sync::revert_username_outcome($link, $fresh));
        $this->assertFalse(profile_sync::revert_username($link, $fresh), 'a conflict is never reported as success');
        $stats = [];
        $this->assertSame(0, profile_sync::reconcile_usernames(500, $stats));
        $this->assertSame(1, $stats['conflict']);

        $this->assertSame('alice.instr', $DB->get_field('user', 'username', ['id' => $taker->id]), 'other account untouched');
        $this->assertSame('alice.tmp', $DB->get_field('user', 'username', ['id' => $user->id]), 'drifted name kept');
        $alerts = profile_sync::username_alerts();
        $this->assertArrayHasKey((int)$user->id, $alerts);
        $this->assertSame(profile_sync::REVERT_CONFLICT, $alerts[(int)$user->id]['outcome']);
        $this->assertArrayNotHasKey((int)$taker->id, $alerts);

        $logged = array_values(array_filter($sink->get_events(), function($e) {
            return $e instanceof \local_tm_certification\event\bridge_activity && $e->other['action'] === 'username_reverted';
        }));
        $this->assertCount(1, $logged, 'persistent conflict is logged once, not on every run');
        $this->assertSame(profile_sync::REVERT_CONFLICT, $logged[0]->other['result']);
        $this->assertEquals($user->id, $logged[0]->relateduserid);
        $this->assertStringNotContainsString('alice', json_encode($logged[0]->other));
        $sink->close();

        // Admin frees the original username: the next run restores it and clears the alert.
        $DB->set_field('user', 'username', 'alice.other', ['id' => $taker->id]);
        $this->assertSame(1, profile_sync::reconcile_usernames(500, $stats));
        $this->assertSame('alice.instr', $DB->get_field('user', 'username', ['id' => $user->id]));
        $this->assertSame([], profile_sync::username_alerts());
    }

    public function test_username_revert_dml_failure_is_logged_and_not_success(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['username' => 'deleted.holder']);
        $link = idlink::register($user, 762, 'sso');
        $DB->set_field('user', 'username', 'deleted.holder.tmp', ['id' => $user->id]);
        // A deleted account still holding the name passes the non-deleted check but violates the unique index.
        $holder = $this->getDataGenerator()->create_user(['username' => 'deleted.holder']);
        $DB->set_field('user', 'deleted', 1, ['id' => $holder->id]);

        $sink = $this->redirectEvents();
        $outcome = profile_sync::revert_username_outcome($link, $DB->get_record('user', ['id' => $user->id]));
        $this->assertSame(profile_sync::REVERT_FAILED, $outcome);
        $this->assertSame('deleted.holder.tmp', $DB->get_field('user', 'username', ['id' => $user->id]));
        $this->assertSame(profile_sync::REVERT_FAILED, profile_sync::username_alerts()[(int)$user->id]['outcome']);
        $results = array_map(function($e) {
            return $e->other['action'] . ':' . $e->other['result'];
        }, $sink->get_events());
        $this->assertContains('username_reverted:revert_failed', $results);
        $this->assertNotContains('username_reverted:ok', $results);
        $sink->close();
    }

    public function test_reconcile_prunes_alerts_of_users_no_longer_drifted_and_logs_errors(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['username' => 'prune.me']);
        idlink::register($user, 763, 'sso');
        $DB->set_field('user', 'username', 'prune.tmp', ['id' => $user->id]);
        $this->getDataGenerator()->create_user(['username' => 'prune.me']);
        profile_sync::reconcile_usernames();
        $this->assertArrayHasKey((int)$user->id, profile_sync::username_alerts());

        // Admin resolves it by hand (link revoked): alert is pruned on the next full scan.
        idlink::set_status((int)idlink::get_by_parent((int)$user->id)->id, idlink::STATUS_REVOKED);
        profile_sync::reconcile_usernames();
        $this->assertSame([], profile_sync::username_alerts());

        $sink = $this->redirectEvents();
        profile_sync::log_reconcile_error(new \RuntimeException('secret detail'), (int)$user->id);
        $this->assertDebuggingCalled();
        $events = $sink->get_events();
        $this->assertCount(1, $events);
        $this->assertSame('username_reconcile', $events[0]->other['action']);
        $this->assertSame('error', $events[0]->other['result']);
        $this->assertStringNotContainsString('secret detail', json_encode($events[0]->other));
        $sink->close();
    }

    /**
     * D18: identity is the user id. While a linked username is drifted, auth plugins would resolve the CURRENT
     * (temporary) username, so verify / update / link are refused instead of matching a possibly wrong account.
     */
    public function test_password_paths_refuse_while_linked_username_is_drifted(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setup_instructor_role();
        $user = $this->make_instructor(['username' => 'drift.me', 'password' => 'Correct-Horse-1!']);
        idlink::register($user, 771, 'sso');
        $DB->set_field('user', 'username', 'drift.tmp', ['id' => $user->id]);
        $hash = $DB->get_field('user', 'password', ['id' => $user->id]);

        foreach (['verify' => ['parent_userid' => (int)$user->id, 'password' => 'Correct-Horse-1!'],
                'update' => ['parent_userid' => (int)$user->id, 'new_password' => 'Brand-New-Passw0rd!1']] as $m => $p) {
            try {
                password_service::$m($p, self::OPID);
                $this->fail($m . ' must refuse while drifted');
            } catch (bridge_exception $e) {
                $this->assertSame(bridge_exception::UNCERTAIN, $e->errcode, $m);
                $this->assertSame('username_drift', $e->detail, $m);
            }
        }
        $this->assertSame($hash, $DB->get_field('user', 'password', ['id' => $user->id]), 'no password write');

        // Another instructor now holds the linked username: a lookup by that username must not select them.
        $other = $this->make_instructor(['username' => 'drift.me', 'password' => 'Other-Horse-2!']);
        try {
            password_service::verify(['username' => 'drift.me', 'password' => 'Other-Horse-2!'], self::OPID);
            $this->fail('lookup by a linked username held by another account must refuse');
        } catch (bridge_exception $e) {
            $this->assertSame('username_drift', $e->detail);
        }
        $this->assertTrue(entitlement::username_drifted($DB->get_record('user', ['id' => $user->id])));
        $this->assertFalse(entitlement::username_drifted($other));

        // Restored => works again by user id.
        $DB->set_field('user', 'username', 'drift.other', ['id' => $other->id]);
        $this->assertSame(1, profile_sync::reconcile_usernames());
        $ok = password_service::verify(['parent_userid' => (int)$user->id, 'password' => 'Correct-Horse-1!'], self::OPID);
        $this->assertSame((int)$user->id, $ok['parent_userid']);
        $this->assertSame('drift.me', $ok['username']);
    }

    // ---------------------------------------------------------------- D16 directory accounts / field locks

    public function test_field_lock_helper_follows_core_lock_rules_with_fake_config(): void {
        $cfg = (object)[
            'field_lock_firstname' => field_lock::LOCKED,
            'field_lock_lastname' => field_lock::UNLOCKED_IF_EMPTY,
            'field_lock_email' => field_lock::UNLOCKED,
        ];
        $this->assertTrue(field_lock::is_locked($cfg, 'firstname', ''));
        $this->assertTrue(field_lock::is_locked($cfg, 'firstname', 'Ann'));
        $this->assertFalse(field_lock::is_locked($cfg, 'lastname', ''), 'unlockedifempty: empty value is writable');
        $this->assertTrue(field_lock::is_locked($cfg, 'lastname', 'Lee'), 'unlockedifempty: filled value is locked');
        $this->assertFalse(field_lock::is_locked($cfg, 'email', 'a@example.com'));
        $this->assertFalse(field_lock::is_locked($cfg, 'city', 'x'), 'no setting = unlocked');
        $this->assertFalse(field_lock::is_locked(null, 'firstname', 'x'));

        $user = (object)['auth' => 'ldap', 'firstname' => 'Ann', 'lastname' => '', 'email' => 'a@example.com'];
        $this->assertSame(['firstname'], field_lock::locked_fields($user, $cfg));
        $user->lastname = 'Lee';
        $this->assertSame(['firstname', 'lastname'], field_lock::locked_fields($user, $cfg));

        // Auth plugin that cannot be loaded: fail closed (directory is the authority).
        $this->assertSame(idlink::FIELDS, field_lock::locked_fields((object)['auth' => '',
            'firstname' => 'a', 'lastname' => 'b', 'email' => 'c@example.com']));
        $this->assertSame(idlink::FIELDS, field_lock::locked_fields((object)['auth' => 'no_such_auth_xyz',
            'firstname' => 'a', 'lastname' => 'b', 'email' => 'c@example.com']));
    }

    public function test_inbound_never_writes_locked_fields_and_still_syncs_unlocked(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Dir', 'lastname' => 'Old', 'email' => 'dir@example.com']);
        $link = idlink::register($user, 781, 'sso');
        $hashfirst = $link->hash_firstname;
        $cfg = (object)['field_lock_firstname' => 'locked', 'field_lock_email' => 'unlockedifempty'];

        $res = profile_sync::apply_inbound($link, $user,
            ['firstname' => 'Peer', 'lastname' => 'New', 'email' => 'peer@example.com'], [], [], $cfg);
        $this->assertSame(['lastname'], $res['applied']);
        $this->assertSame(['firstname' => 'field_locked', 'email' => 'field_locked'], $res['refused']);
        $now = $DB->get_record('user', ['id' => $user->id]);
        $this->assertSame('Dir', $now->firstname);
        $this->assertSame('dir@example.com', $now->email);
        $this->assertSame('New', $now->lastname);
        $this->assertSame($hashfirst, $DB->get_field(idlink::TABLE, 'hash_firstname', ['id' => $link->id]),
            'refused field is not marked synced');

        // Every requested field locked => conflict, nothing written.
        $link = idlink::get_by_parent((int)$user->id);
        try {
            profile_sync::apply_inbound($link, $now, ['firstname' => 'Peer'], [], [], $cfg);
            $this->fail('locked-only request must conflict');
        } catch (bridge_exception $e) {
            $this->assertSame(bridge_exception::CONFLICT, $e->errcode);
            $this->assertSame('field_locked', $e->detail);
        }
        // Same value as TM: harmless no-op, accepted.
        $res = profile_sync::apply_inbound($link, $now, ['firstname' => 'Dir'], [], [], $cfg);
        $this->assertSame([], $res['applied']);
        $this->assertSame([], $res['refused']);
        $this->assertSame('Dir', $DB->get_field('user', 'firstname', ['id' => $user->id]));
    }

    public function test_inbound_honours_real_auth_plugin_lock_setting(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('field_lock_lastname', 'locked', 'auth_manual');
        $user = $this->getDataGenerator()->create_user(['firstname' => 'A', 'lastname' => 'Locked']);
        $this->assertSame('manual', $user->auth);
        $link = idlink::register($user, 791, 'sso');

        $this->assertSame(['lastname'], field_lock::locked_fields($user));
        try {
            profile_sync::apply_inbound($link, $user, ['lastname' => 'Peer'], [], []);
            $this->fail('auth_manual field_lock_lastname=locked must refuse');
        } catch (bridge_exception $e) {
            $this->assertSame('field_locked', $e->detail);
        }
        $res = profile_sync::apply_inbound($link, $user, ['firstname' => 'B'], [], []);
        $this->assertSame(['firstname'], $res['applied']);
        $this->assertSame('Locked', $DB->get_field('user', 'lastname', ['id' => $user->id]));
    }

    public function test_ldap_field_lock_config_is_read_without_ldap_server(): void {
        $this->resetAfterTest();
        if (!exists_auth_plugin('ldap') || field_lock::auth_config('ldap') === null) {
            $this->markTestSkipped('auth_ldap cannot be loaded on this site.');
        }
        set_config('field_lock_email', 'locked', 'auth_ldap');
        set_config('field_lock_firstname', 'unlockedifempty', 'auth_ldap');
        $user = $this->getDataGenerator()->create_user(['auth' => 'ldap', 'firstname' => 'L', 'email' => 'l@example.com']);
        $this->assertSame('ldap', $user->auth);
        $this->assertSame(['firstname', 'email'], field_lock::locked_fields($user));
    }

    /**
     * D16: LDAP instructors never change passwords through the bridge, regardless of LDAP plugin settings.
     * Nothing is written locally and the account stays LDAP.
     */
    public function test_ldap_password_update_always_refused_contact_mis(): void {
        global $DB;
        $this->resetAfterTest();
        if (!exists_auth_plugin('ldap') || field_lock::auth_config('ldap') === null) {
            $this->markTestSkipped('auth_ldap cannot be loaded on this site.');
        }
        $this->setup_instructor_role();
        $user = $this->make_instructor(['auth' => 'ldap', 'username' => 'dir.instr']);
        $before = $DB->get_record('user', ['id' => $user->id]);
        $beforestd = get_config('auth_ldap', 'stdchangepassword');
        $beforeurl = get_config('auth_ldap', 'changepasswordurl');

        try {
            password_service::update(['username' => 'dir.instr', 'new_password' => 'Brand-New-Passw0rd!1'], self::OPID);
            $this->fail('LDAP password update through the bridge must be refused');
        } catch (bridge_exception $e) {
            $this->assertSame(bridge_exception::AUTH_UNSUPPORTED_PASSWORD, $e->errcode);
            $this->assertSame(password_service::DETAIL_LDAP_CONTACT_MIS, $e->detail);
        }
        $after = $DB->get_record('user', ['id' => $user->id]);
        $this->assertSame('ldap', $after->auth, 'never converted to manual');
        $this->assertSame($before->password, $after->password, 'no local password hash written');
        $this->assertSame($beforestd, get_config('auth_ldap', 'stdchangepassword'), 'LDAP plugin settings untouched');
        $this->assertSame($beforeurl, get_config('auth_ldap', 'changepasswordurl'), 'LDAP plugin settings untouched');

        $desc = entitlement::describe($after);
        $this->assertFalse($desc['password_change_allowed']);
        $this->assertSame(password_service::DETAIL_LDAP_CONTACT_MIS, $desc['password_change_reason']);
    }

    private function assertDoesNotMatchRegularExpressionCompat(string $pattern, string $subject, string $msg): void {
        $this->assertSame(0, preg_match($pattern, $subject), $msg);
    }

    public function test_pending_queue_merges_to_latest_value_and_never_stores_passwords(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $link = idlink::register($user, 701, 'sso');

        $a = profile_sync::enqueue($link, 'email', 'a@example.com', 1000, 0);
        $b = profile_sync::enqueue($link, 'email', 'b@example.com', 2000, 0);
        $this->assertEquals($a->id, $b->id, 'same field collapses to one row (last-write-wins)');
        $this->assertSame('b@example.com', $b->newvalue);
        $this->assertSame(1, $DB->count_records('local_tm_cert_bridge_pend'));

        foreach (array_keys($DB->get_columns('local_tm_cert_bridge_pend')) as $col) {
            $this->assertNotRegExp('/pass|secret|token|ticket/i', $col);
        }
    }

    public function test_inbound_update_applies_and_respects_pending_and_versions(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Old', 'lastname' => 'Name']);
        $link = idlink::register($user, 801, 'sso');

        $res = profile_sync::apply_inbound($link, $user, ['firstname' => 'New'], [], []);
        $this->assertSame(['firstname'], $res['applied']);
        $this->assertSame('New', \core_user::get_user($user->id)->firstname);

        // Unsynced TM-side pending change blocks the peer for that field (D10).
        $user = \core_user::get_user($user->id);
        profile_sync::enqueue($link, 'lastname', 'TmSide', time(), 0);
        try {
            profile_sync::apply_inbound($link, $user, ['lastname' => 'PeerSide'], [], []);
            $this->fail('pending TM->peer change must block peer write');
        } catch (bridge_exception $e) {
            $this->assertSame(bridge_exception::CONFLICT, $e->errcode);
        }

        // Stale base version.
        try {
            profile_sync::apply_inbound($link, $user, ['firstname' => 'Stale'], [], ['firstname' => 0]);
            $this->fail('stale base version must conflict');
        } catch (bridge_exception $e) {
            $this->assertSame(bridge_exception::CONFLICT, $e->errcode);
        }
    }

    public function test_inbound_rejects_invalid_values_and_duplicate_email(): void {
        $this->resetAfterTest();
        $taken = $this->getDataGenerator()->create_user(['email' => 'taken@example.com']);
        $user = $this->getDataGenerator()->create_user();
        $link = idlink::register($user, 901, 'sso');

        try {
            profile_sync::apply_inbound($link, $user, ['email' => 'not-an-email'], [], []);
            $this->fail('invalid email');
        } catch (bridge_exception $e) {
            $this->assertSame(bridge_exception::VALIDATION, $e->errcode);
        }
        try {
            profile_sync::apply_inbound($link, $user, ['email' => 'Taken@Example.com'], [], []);
            $this->fail('duplicate email');
        } catch (bridge_exception $e) {
            $this->assertSame(bridge_exception::CONFLICT, $e->errcode);
        }
        try {
            profile_sync::apply_inbound($link, $user, ['username' => 'x'], [], []);
            $this->fail('username is not a shared field');
        } catch (bridge_exception $e) {
            $this->assertSame(bridge_exception::VALIDATION, $e->errcode);
        }
    }

    public function test_password_verify_delegates_to_auth_plugin_and_never_confirms_wrong_password(): void {
        $this->resetAfterTest();
        $this->setup_instructor_role();
        $user = $this->make_instructor(['password' => 'Correct-Horse-1!', 'username' => 'verify.me']);

        $ok = password_service::verify(['username' => 'verify.me', 'password' => 'Correct-Horse-1!'], self::OPID);
        $this->assertTrue($ok['verified']);
        $this->assertSame((int)$user->id, $ok['parent_userid']);
        $this->assertArrayNotHasKey('password', $ok);

        try {
            password_service::verify(['username' => 'verify.me', 'password' => 'wrong'], self::OPID);
            $this->fail('wrong password');
        } catch (bridge_exception $e) {
            $this->assertSame(bridge_exception::AUTH_FAIL, $e->errcode);
        }
        try {
            password_service::verify(['username' => 'no.such.user', 'password' => 'x'], self::OPID);
            $this->fail('unknown user');
        } catch (bridge_exception $e) {
            $this->assertSame(bridge_exception::AUTH_FAIL, $e->errcode);
        }
    }

    /**
     * Pick an installed passwordless auth plugin. Prefers saml2 (the real SSO case) but does not require it:
     * core create_user() cleans an unknown auth (PARAM_AUTH) to '' so the fixture must use a plugin that exists.
     *
     * @return string|null auth shortname or null when none of the passwordless plugins is installed
     */
    private function pick_installed_passwordless_auth(): ?string {
        global $CFG;
        require_once($CFG->libdir . '/moodlelib.php');
        // Order: saml2 first, then core-bundled passwordless plugins (nologin ships with every Moodle).
        $candidates = array_unique(array_merge(['saml2', 'nologin', 'shibboleth', 'cas'], entitlement::PASSWORDLESS_AUTH));
        foreach ($candidates as $auth) {
            if (exists_auth_plugin($auth)) {
                return $auth;
            }
        }
        return null;
    }

    public function test_password_verify_and_update_report_unsupported_for_saml2_like_auth(): void {
        $this->resetAfterTest();
        $this->setup_instructor_role();

        $auth = $this->pick_installed_passwordless_auth();
        if ($auth === null) {
            $this->markTestSkipped('No passwordless auth plugin (saml2/nologin/shibboleth/cas/...) is installed on this site.');
        }
        $user = $this->make_instructor(['auth' => $auth, 'username' => 'sso.only']);
        // Guard against the fixture silently degrading (PARAM_AUTH clears unknown auth to '').
        $this->assertSame($auth, (string)$user->auth, 'fixture user must really carry the passwordless auth');

        foreach (['verify' => ['username' => 'sso.only', 'password' => 'x'],
                'update' => ['username' => 'sso.only', 'new_password' => 'New-Passw0rd!x']] as $method => $payload) {
            try {
                password_service::$method($payload, self::OPID);
                $this->fail($method);
            } catch (bridge_exception $e) {
                $this->assertSame(bridge_exception::AUTH_UNSUPPORTED_PASSWORD, $e->errcode);
                // Stable, auth-name independent detail for the peer's natural-language message.
                $this->assertSame(password_service::DETAIL_PASSWORDLESS, $e->detail, $method);
            }
        }
    }

    public function test_password_verify_and_update_fail_closed_for_empty_or_unknown_auth(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setup_instructor_role();
        $user = $this->make_instructor(['username' => 'no.auth', 'password' => 'Correct-Horse-1!']);
        // Force an empty auth regardless of how create_user() cleaned it (same state QA produced for unknown saml2).
        $DB->set_field('user', 'auth', '', ['id' => $user->id]);

        // Never verified/updated: verify answers auth_fail; update may answer auth_fail or unsupported (both fail closed).
        try {
            password_service::verify(['username' => 'no.auth', 'password' => 'Correct-Horse-1!'], self::OPID);
            $this->fail('empty auth must not verify');
        } catch (bridge_exception $e) {
            $this->assertSame(bridge_exception::AUTH_FAIL, $e->errcode);
        }
        try {
            password_service::update(['username' => 'no.auth', 'new_password' => 'Brand-New-Passw0rd!1'], self::OPID);
            $this->fail('empty auth must not update');
        } catch (bridge_exception $e) {
            $this->assertContains($e->errcode, [bridge_exception::AUTH_FAIL, bridge_exception::AUTH_UNSUPPORTED_PASSWORD]);
        }
    }

    public function test_password_update_changes_password_via_auth_plugin(): void {
        $this->resetAfterTest();
        $this->setup_instructor_role();
        $this->make_instructor(['password' => 'Old-Passw0rd!x', 'username' => 'change.me']);

        $res = password_service::update(['username' => 'change.me', 'new_password' => 'Brand-New-Passw0rd!1'], self::OPID);
        $this->assertTrue($res['updated']);
        $ok = password_service::verify(['username' => 'change.me', 'password' => 'Brand-New-Passw0rd!1'], self::OPID);
        $this->assertTrue($ok['verified']);
    }
}
