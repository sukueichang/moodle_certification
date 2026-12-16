<?php
/**
 * Instructor bridge integrity (PASSWORD_USERNAME_CONTROL sections 3, 4, 6): username revert,
 * local password neutralisation, auth restore. No TM network access.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use local_tm_certification\bridge\config;
use local_tm_certification\bridge\idlink;
use local_tm_certification\bridge\integrity;

/**
 * @covers \local_tm_certification\bridge\integrity
 * @covers \local_tm_certification\bridge\hooks
 */
class local_tm_certification_bridge_integrity_testcase extends advanced_testcase {

    /**
     * Integrated instructor with an active link and no local password.
     *
     * @param string $status link status
     * @return array [user, link]
     */
    private function make_integrated(string $status = idlink::STATUS_ACTIVE): array {
        global $DB;
        $auth = config::auth_plugin_installed() ? config::AUTH_NAME : 'nologin';
        $user = $this->getDataGenerator()->create_user(['auth' => $auth]);
        $DB->set_field('user', 'password', AUTH_PASSWORD_NOT_CACHED, ['id' => $user->id]);
        $link = idlink::create([
            'parent_userid' => 9000 + (int)$user->id,
            'aicc_userid' => (int)$user->id,
            'status' => $status,
            'link_source' => idlink::SOURCE_ADMIN,
            'username_at_link' => $user->username,
        ]);
        return [$DB->get_record('user', ['id' => $user->id]), $link];
    }

    private function require_auth_plugin(): void {
        if (!config::auth_plugin_installed()) {
            $this->markTestSkipped('auth_tm_instructor is not installed in this environment.');
        }
    }

    /**
     * CSV rename-only row (U4b/C6) fires no event: only scan() can see it.
     */
    public function test_scan_reverts_rename_only_csv(): void {
        global $DB;
        $this->resetAfterTest();
        [$user] = $this->make_integrated();
        $DB->set_field('user', 'username', 'renamed_by_csv', ['id' => $user->id]);

        $stats = integrity::scan();

        $this->assertSame(1, $stats['username']);
        $this->assertSame($user->username, $DB->get_field('user', 'username', ['id' => $user->id]));
    }

    /**
     * The uploaduser shutdown hook runs the same reconcile.
     */
    public function test_scan_at_shutdown_reverts_username(): void {
        global $DB;
        $this->resetAfterTest();
        [$user] = $this->make_integrated();
        $DB->set_field('user', 'username', 'renamed_cli', ['id' => $user->id]);

        integrity::scan_at_shutdown();

        $this->assertSame($user->username, $DB->get_field('user', 'username', ['id' => $user->id]));
    }

    /**
     * D18: if the original username is held by another account, do not overwrite it.
     */
    public function test_username_revert_conflict_never_overwrites_other_account(): void {
        global $DB;
        $this->resetAfterTest();
        [$user] = $this->make_integrated();
        $orig = $user->username;
        $DB->set_field('user', 'username', 'renamed_drift', ['id' => $user->id]);
        $taker = $this->getDataGenerator()->create_user(['username' => $orig]);

        $sink = $this->redirectEvents();
        $stats = integrity::scan();
        $this->assertSame(0, $stats['username']);
        $this->assertSame(1, $stats['username_conflict']);
        $this->assertSame($orig, $DB->get_field('user', 'username', ['id' => $taker->id]));
        $this->assertSame('renamed_drift', $DB->get_field('user', 'username', ['id' => $user->id]));
        $alerts = integrity::username_alerts();
        $this->assertArrayHasKey((int)$user->id, $alerts);
        $this->assertSame('conflict', $alerts[(int)$user->id]['outcome']);

        integrity::scan();
        $logged = array_values(array_filter($sink->get_events(), function($e) {
            return $e instanceof \local_tm_certification\event\bridge_sync
                && isset($e->other['action']) && $e->other['action'] === 'username_revert'
                && isset($e->other['outcome']) && $e->other['outcome'] === 'conflict';
        }));
        $this->assertCount(1, $logged, 'persistent conflict is logged once');
        $sink->close();

        $DB->set_field('user', 'username', $orig . '.other', ['id' => $taker->id]);
        integrity::scan();
        $this->assertSame($orig, $DB->get_field('user', 'username', ['id' => $user->id]));
        $this->assertSame([], integrity::username_alerts());
    }

    /**
     * Revoked links keep the username lock (credential rules are for active links only).
     */
    public function test_revoked_link_username_reverted(): void {
        global $DB;
        $this->resetAfterTest();
        [$user] = $this->make_integrated(idlink::STATUS_REVOKED);
        $DB->set_field('user', 'username', 'renamed_revoked', ['id' => $user->id]);

        integrity::scan();

        $this->assertSame($user->username, $DB->get_field('user', 'username', ['id' => $user->id]));
    }

    /**
     * A local hash written outside the bridge (CSV with is_internal()=true style write) is removed,
     * and core password history for the account is dropped.
     */
    public function test_local_hash_forced_to_not_cached(): void {
        global $DB;
        $this->require_auth_plugin();
        $this->resetAfterTest();
        [$user, $link] = $this->make_integrated();
        $DB->set_field('user', 'password', hash_internal_user_password('Local-Backup-1'), ['id' => $user->id]);
        $DB->insert_record('user_password_history', (object)[
            'userid' => $user->id, 'hash' => password_hash('x', PASSWORD_DEFAULT), 'timecreated' => time(),
        ]);

        $raised = integrity::enforce($link, $DB->get_record('user', ['id' => $user->id]));

        $this->assertContains(integrity::ALERT_PASSWORD, $raised);
        $this->assertSame(AUTH_PASSWORD_NOT_CACHED, $DB->get_field('user', 'password', ['id' => $user->id]));
        $this->assertFalse($DB->record_exists('user_password_history', ['userid' => $user->id]));
    }

    /**
     * CSV `auth` column / overwrite-with-defaults (C4/C5): auth is restored to tm_instructor,
     * password is not cached, the link stays active.
     */
    public function test_auth_change_restores_tm_instructor(): void {
        global $DB;
        $this->require_auth_plugin();
        $this->resetAfterTest();
        [$user, $link] = $this->make_integrated();
        $DB->set_field('user', 'auth', 'manual', ['id' => $user->id]);
        $DB->set_field('user', 'password', hash_internal_user_password('Csv-Pass-1'), ['id' => $user->id]);

        $stats = integrity::scan();

        $this->assertSame(1, $stats['auth']);
        $row = $DB->get_record('user', ['id' => $user->id]);
        $this->assertSame(config::AUTH_NAME, $row->auth);
        $this->assertSame(AUTH_PASSWORD_NOT_CACHED, $row->password);
        $this->assertSame(idlink::STATUS_ACTIVE, $DB->get_field(idlink::TABLE, 'status', ['id' => $link->id]));
    }

    /**
     * WS core_user_update_users / editadvanced: user_update_user() fires user_updated and the
     * observer reverts username + auth in the same request.
     */
    public function test_user_updated_event_reverts_username_and_auth(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/user/lib.php');
        $this->require_auth_plugin();
        $this->resetAfterTest();
        [$user] = $this->make_integrated();

        user_update_user((object)['id' => $user->id, 'username' => 'ws_renamed', 'auth' => 'manual'], false, true);

        $row = $DB->get_record('user', ['id' => $user->id]);
        $this->assertSame($user->username, $row->username);
        $this->assertSame(config::AUTH_NAME, $row->auth);
        $this->assertSame(AUTH_PASSWORD_NOT_CACHED, $row->password);
    }

    /**
     * user/editadvanced.php order: user_updated fires before the new password is written by the
     * submitted (manual) auth; user_password_updated must clean that hash.
     */
    public function test_password_updated_event_neutralises_hash(): void {
        global $DB;
        $this->require_auth_plugin();
        $this->resetAfterTest();
        [$user] = $this->make_integrated();
        $submitted = $DB->get_record('user', ['id' => $user->id]);
        $submitted->auth = 'manual';

        update_internal_user_password($submitted, 'Edit-Advanced-1');

        $this->assertSame(AUTH_PASSWORD_NOT_CACHED, $DB->get_field('user', 'password', ['id' => $user->id]));
    }

    /**
     * Veto used by auth_tm_instructor::user_update() before editadvanced writes.
     */
    public function test_user_update_allowed_vetoes_username_change(): void {
        $this->resetAfterTest();
        [$user] = $this->make_integrated();
        $new = clone $user;
        $new->username = 'other_name';

        $this->assertFalse(integrity::user_update_allowed($user, $new));
        $this->assertTrue(integrity::user_update_allowed($user, clone $user));

        $plain = $this->getDataGenerator()->create_user();
        $renamed = clone $plain;
        $renamed->username = 'plain_renamed';
        $this->assertTrue(integrity::user_update_allowed($plain, $renamed));
    }

    /**
     * Accounts without a link are never touched.
     */
    public function test_unlinked_user_untouched(): void {
        global $DB;
        $this->resetAfterTest();
        $plain = $this->getDataGenerator()->create_user(['auth' => 'manual']);
        $DB->set_field('user', 'username', 'plain_csv_rename', ['id' => $plain->id]);
        $hash = $DB->get_field('user', 'password', ['id' => $plain->id]);

        integrity::scan();

        $this->assertSame('plain_csv_rename', $DB->get_field('user', 'username', ['id' => $plain->id]));
        $this->assertSame($hash, $DB->get_field('user', 'password', ['id' => $plain->id]));
    }
}
