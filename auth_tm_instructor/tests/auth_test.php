<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Basic invariants for auth_tm_instructor (no TM network access required).
 *
 * @package    auth_tm_instructor
 * @copyright  2026 TM Online Training
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/authlib.php');

/**
 * Tests for auth_plugin_tm_instructor.
 *
 * @covers \auth_plugin_tm_instructor
 */
class auth_tm_instructor_auth_testcase extends advanced_testcase {

    /**
     * Static auth API flags required by the design.
     */
    public function test_static_flags() {
        $auth = get_auth_plugin('tm_instructor');
        $this->assertTrue($auth->prevent_local_passwords());
        $this->assertFalse($auth->is_internal());
        $this->assertTrue($auth->can_be_manually_set());
    }

    /**
     * Without a usable bridge the plugin must fail closed and never use a local hash.
     */
    public function test_login_fails_closed_without_bridge() {
        $this->resetAfterTest();
        if (\auth_tm_instructor\bridge_gateway::is_enabled()) {
            $this->markTestSkipped('Bridge is enabled in this environment.');
        }
        $user = $this->getDataGenerator()->create_user([
            'auth' => 'tm_instructor',
            'username' => 'tminstructor1',
            'password' => 'Pass-word-1',
        ]);
        $auth = get_auth_plugin('tm_instructor');
        $this->assertFalse($auth->user_login($user->username, 'Pass-word-1'));
        $this->assertFalse($auth->can_change_password());
        $this->assertFalse($auth->can_reset_password());
    }

    /**
     * Without a usable bridge a password change is refused and no local hash is written.
     */
    public function test_password_change_fails_closed_without_bridge() {
        global $DB;
        $this->resetAfterTest();
        if (\auth_tm_instructor\bridge_gateway::is_enabled()) {
            $this->markTestSkipped('Bridge is enabled in this environment.');
        }
        $user = $this->getDataGenerator()->create_user(['auth' => 'tm_instructor', 'username' => 'tminstructor4']);
        $DB->set_field('user', 'password', AUTH_PASSWORD_NOT_CACHED, ['id' => $user->id]);
        $auth = get_auth_plugin('tm_instructor');

        $this->assertFalse($auth->user_update_password($user, 'New-Pass-123!'));
        $this->assertSame(AUTH_PASSWORD_NOT_CACHED, $DB->get_field('user', 'password', ['id' => $user->id]));
        $this->assertFalse(\auth_tm_instructor\bridge_gateway::password_service_available());
        $this->assertFalse($auth->user_login('tminstructor4', 'New-Pass-123!'));
    }

    /**
     * Username changes are rejected (before-write hook order).
     */
    public function test_user_update_rejects_username_change() {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['auth' => 'tm_instructor', 'username' => 'tminstructor2']);
        $auth = get_auth_plugin('tm_instructor');

        $new = clone $user;
        $new->username = 'renamed2';
        try {
            $auth->user_update($user, $new);
            $this->fail('Expected moodle_exception');
        } catch (moodle_exception $e) {
            $this->assertEquals('err_username_locked', $e->errorcode);
        }
        $this->assertSame('tminstructor2', $DB->get_field('user', 'username', ['id' => $user->id]));

        // Unchanged username is fine.
        $this->assertTrue($auth->user_update($user, clone $user));
    }

    /**
     * If core already wrote the new username, it is restored.
     */
    public function test_user_update_restores_written_username() {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['auth' => 'tm_instructor', 'username' => 'tminstructor3']);
        $auth = get_auth_plugin('tm_instructor');

        $DB->set_field('user', 'username', 'renamed3', ['id' => $user->id]);
        $new = clone $user;
        $new->username = 'renamed3';
        try {
            $auth->user_update($user, $new);
            $this->fail('Expected moodle_exception');
        } catch (moodle_exception $e) {
            $this->assertEquals('err_username_locked', $e->errorcode);
        }
        $this->assertSame('tminstructor3', $DB->get_field('user', 'username', ['id' => $user->id]));
    }

    /**
     * Users of other auth methods are never accepted by this plugin.
     */
    public function test_login_rejects_other_auth_users() {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['auth' => 'manual', 'username' => 'manualuser1']);
        $auth = get_auth_plugin('tm_instructor');
        $this->assertFalse($auth->user_login($user->username, 'anything'));
    }
}
