<?php
/**
 * Instructor bridge password policy (D1/D3, spec section 5): nothing credential-shaped is ever
 * queued; with the bridge off or TM down, change / forgot password fail closed and never write
 * a local password. No TM network access (health is pre-seeded as "down").
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use local_tm_certification\bridge\auth_support;
use local_tm_certification\bridge\config;
use local_tm_certification\bridge\entitlement;
use local_tm_certification\bridge\idlink;
use local_tm_certification\bridge\pending;
use local_tm_certification\bridge\profile_sync;
use local_tm_certification\bridge\service;

/**
 * @covers \local_tm_certification\bridge\pending
 * @covers \local_tm_certification\bridge\service
 * @covers \local_tm_certification\bridge\auth_support
 */
class local_tm_certification_bridge_password_policy_testcase extends advanced_testcase {

    /**
     * @return array [user, link]
     */
    private function make_integrated(): array {
        global $DB;
        $auth = config::auth_plugin_installed() ? config::AUTH_NAME : 'nologin';
        $user = $this->getDataGenerator()->create_user(['auth' => $auth]);
        $DB->set_field('user', 'password', AUTH_PASSWORD_NOT_CACHED, ['id' => $user->id]);
        $link = idlink::create([
            'parent_userid' => 7000 + (int)$user->id,
            'aicc_userid' => (int)$user->id,
            'status' => idlink::STATUS_ACTIVE,
            'link_source' => idlink::SOURCE_ADMIN,
            'username_at_link' => $user->username,
        ]);
        return [$DB->get_record('user', ['id' => $user->id]), $link];
    }

    /**
     * Bridge switched on and configured, peer acked, but the last health ping failed (TM down).
     */
    private function bridge_on_peer_down(): void {
        set_config(config::CFG_PEER_URL, 'https://tm.example.invalid', config::COMPONENT);
        set_config(config::CFG_SECRET, str_repeat('s', 40), config::COMPONENT);
        set_config(config::CFG_ENABLED, 1, config::COMPONENT);
        set_config(config::CFG_PEER_ACK, 1, config::COMPONENT);
        config::store_health(false, 'peer_unreachable');
    }

    public function forbidden_field_provider(): array {
        return [['password'], ['Password'], ['new_password'], ['newpassword'], ['username'], ['auth'], ['oldpassword']];
    }

    /**
     * @dataProvider forbidden_field_provider
     */
    public function test_enqueue_hard_rejects_credentials(string $field): void {
        global $DB;
        $this->resetAfterTest();
        try {
            pending::enqueue(1, 2, $field, 'Secret-1', 'op1');
            $this->fail('Expected coding_exception');
        } catch (coding_exception $e) {
            $this->assertStringNotContainsString('Secret-1', $e->getMessage());
        }
        $this->assertSame(0, $DB->count_records(pending::TABLE));
    }

    /**
     * @dataProvider forbidden_field_provider
     */
    public function test_dead_letter_hard_rejects_credentials(string $field): void {
        global $DB;
        $this->resetAfterTest();
        $this->expectException(coding_exception::class);
        try {
            pending::dead_letter(1, 2, $field, 'Secret-1', 'op1', 'x');
        } finally {
            $this->assertSame(0, $DB->count_records(pending::TABLE));
        }
    }

    public function test_enqueue_profile_fields_only(): void {
        global $DB;
        $this->resetAfterTest();
        $this->assertNull(pending::enqueue(1, 2, 'city', 'Taipei', 'op1'));
        $this->assertNotNull(pending::enqueue(1, 2, 'email', 'a@example.com', 'op2'));
        $this->assertSame(1, $DB->count_records(pending::TABLE));
    }

    public function test_purge_forbidden_removes_legacy_rows(): void {
        global $DB;
        $this->resetAfterTest();
        $now = time();
        foreach (['password', 'email'] as $i => $field) {
            $DB->insert_record(pending::TABLE, (object)[
                'opid' => 'op' . $i, 'parent_userid' => 1, 'aicc_userid' => 2, 'fieldname' => $field,
                'value' => 'v', 'status' => pending::STATUS_PENDING, 'source_site' => 'tm', 'attempts' => 0,
                'nextretry' => $now, 'timecreated' => $now, 'timemodified' => $now,
            ]);
        }
        $this->assertSame(1, pending::purge_forbidden());
        $this->assertFalse($DB->record_exists(pending::TABLE, ['fieldname' => 'password']));
        $this->assertTrue($DB->record_exists(pending::TABLE, ['fieldname' => 'email']));
    }

    /**
     * Bridge off: change password refused, no local hash, nothing queued.
     */
    public function test_update_password_bridge_off_fails_closed(): void {
        global $DB;
        $this->resetAfterTest();
        [$user] = $this->make_integrated();

        $res = auth_support::update_password($user, 'New-Pass-123!');

        $this->assertFalse($res['success']);
        $this->assertSame('peer_disabled', $res['code']);
        $this->assertSame(AUTH_PASSWORD_NOT_CACHED, $DB->get_field('user', 'password', ['id' => $user->id]));
        $this->assertSame(0, $DB->count_records(pending::TABLE));
        $this->assertFalse(auth_support::verify_password($user, 'New-Pass-123!')['success']);
    }

    /**
     * TM down: the account page gate refuses before any call; the forgot-password gate is closed.
     */
    public function test_peer_down_change_and_reset_gates_closed(): void {
        global $CFG;
        $this->resetAfterTest();
        [$user] = $this->make_integrated();
        $this->bridge_on_peer_down();
        if (config::auth_plugin_installed()) {
            set_config('auth', trim($CFG->auth . ',' . config::AUTH_NAME, ','));
        }

        $state = service::password_change_state($user);
        $this->assertFalse($state['ok']);
        $this->assertContains($state['reason'], ['peerdown', 'noauth']);
        $this->assertFalse(auth_support::password_service_available());
    }

    /**
     * Bridge off: the AICC forgot-password gate sends nothing for integrated users, but does not
     * affect ordinary accounts.
     */
    public function test_reset_gate_bridge_off(): void {
        $this->resetAfterTest();
        [$user] = $this->make_integrated();
        $plain = $this->getDataGenerator()->create_user(['auth' => 'manual']);

        $this->assertFalse(service::reset_allowed_for($user->username, ''));
        $this->assertTrue(service::reset_allowed_for($plain->username, ''));
        $this->assertFalse(auth_support::password_service_available());
    }

    /**
     * D16: TM entitlement payload keeps LDAP password change refused with the MIS detail.
     */
    public function test_entitlement_interpret_ldap_password_change_refused(): void {
        $i = entitlement::interpret([
            'status' => 'active',
            'entitled' => true,
            'username' => 'ldap.instr',
            'auth' => 'ldap',
            'password_change_allowed' => false,
            'password_change_reason' => 'ldap_password_contact_mis',
        ]);
        $this->assertSame('ldap', $i['auth']);
        $this->assertFalse($i['password_change_allowed']);
        $this->assertSame('ldap_password_contact_mis', $i['password_change_reason']);
    }

    /**
     * D16: AICC keeps only known locked field names from the TM profile payload.
     */
    public function test_clean_locked_fields_ignores_unknown_names(): void {
        $this->assertSame(['email'], profile_sync::clean_locked_fields(['email', 'username', 'email', 1]));
        $this->assertSame(['firstname', 'email'], profile_sync::refused_fields([
            'refused' => ['firstname' => 'field_locked', 'city' => 'field_locked', 'email' => 'field_locked'],
        ]));
        $this->assertSame('bridge_edit_field_locked', profile_sync::error_key('conflict', 'field_locked'));
    }
}
