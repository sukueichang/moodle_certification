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
 * English strings for auth_tm_instructor.
 *
 * @package    auth_tm_instructor
 * @copyright  2026 TM Online Training
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'TM instructor account (TM Online Training password)';
$string['auth_tm_instructordescription'] = 'Instructor accounts whose password is verified and changed on the TM Online Training parent site. No password is stored or validated locally. Install on the AICC site only.';
$string['settings_info'] = 'This method has no settings of its own. The peer URL, shared secret and the integration on/off switch are configured in <strong>local_tm_certification</strong> (Site administration &gt; Plugins &gt; Local plugins &gt; TM certification). When the integration is switched off, instructor accounts using this method cannot log in through it.';

$string['err_bridge_missing'] = 'Instructor sign-in is not available: the TM bridge is not installed or is outdated. Please contact an administrator.';
$string['err_bridge_disabled'] = 'Instructor sign-in through TM Online Training is currently switched off. Please contact an administrator.';
$string['err_bridge_error'] = 'Could not complete the request with TM Online Training. Please try again later.';
$string['err_invalid_user'] = 'The request could not be processed.';
$string['err_username_locked'] = 'The username of an instructor account linked to TM Online Training cannot be changed.';
$string['err_peer_disabled'] = 'Instructor sign-in through TM Online Training is currently unavailable: the integration is switched off or TM Online Training cannot be reached. Please try again later or contact an administrator.';
$string['err_auth_fail'] = 'The username or password is incorrect.';
$string['err_conflict'] = 'The account on TM Online Training conflicts with this account. Please contact an administrator.';
$string['err_uncertain'] = 'The result from TM Online Training is uncertain. The password was not changed; please try again later.';
$string['err_rate_limited'] = 'Too many attempts. Please wait a while and try again.';
$string['err_validation'] = 'The request was rejected by TM Online Training (invalid data or password policy).';
$string['err_auth_unsupported_password'] = 'Your TM Online Training account uses a directory or external sign-in (for example the company directory), and that system does not allow this password to be checked or changed from here. Nothing was changed. Use the "Instructor sign-in" button on the login page, and change the password through your company\'s usual process.';
$string['login_sso_button'] = 'Instructor sign-in (TM Online Training)';

$string['privacy:metadata:tm_peer'] = 'The TM Online Training parent site, which verifies and changes instructor passwords.';
$string['privacy:metadata:tm_peer:username'] = 'The username, sent so the parent site can identify the account.';
$string['privacy:metadata:tm_peer:password'] = 'The password entered at login or the new password when changing it, sent over HTTPS and never stored on this site.';
