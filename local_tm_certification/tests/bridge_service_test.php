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
use local_tm_certification\bridge\idlink;
use local_tm_certification\bridge\password_service;
use local_tm_certification\bridge\profile_sync;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../classes/permissions_manager.php');

/**
 * @covers \local_tm_certification\bridge\entitlement
 * @covers \local_tm_certification\bridge\idlink
 * @covers \local_tm_certification\bridge\profile_sync
 * @covers \local_tm_certification\bridge\password_service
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
        foreach (['bridge/profile_sync.php', 'observer.php', 'task/process_bridge_pending.php'] as $file) {
            $this->assertDoesNotMatchRegularExpressionCompat('/password/i', file_get_contents($dir . $file), $file);
        }
        $events = file_get_contents(__DIR__ . '/../db/events.php');
        $this->assertStringNotContainsString('password', strtolower($events));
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

    public function test_password_verify_and_update_report_unsupported_for_saml2_like_auth(): void {
        $this->resetAfterTest();
        $this->setup_instructor_role();
        $this->make_instructor(['auth' => 'saml2', 'username' => 'sso.only']);

        foreach (['verify' => ['username' => 'sso.only', 'password' => 'x'],
                'update' => ['username' => 'sso.only', 'new_password' => 'New-Passw0rd!x']] as $method => $payload) {
            try {
                password_service::$method($payload, self::OPID);
                $this->fail($method);
            } catch (bridge_exception $e) {
                $this->assertSame(bridge_exception::AUTH_UNSUPPORTED_PASSWORD, $e->errcode);
            }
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
