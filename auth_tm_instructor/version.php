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
 * Version metadata for auth_tm_instructor.
 *
 * AICC site ONLY. Do not install on the TM Online Training (parent) site.
 *
 * Dependency note: requires the AICC-line local_tm_certification 0.27.2-AICC (2026121603),
 * which ships \local_tm_certification\bridge\auth_support with password_service_available()
 * (forgot-password gate while TM is down) and the 1-minute integrity task. Older local builds
 * are refused by Moodle until local has been upgraded. See README.md.
 *
 * @package    auth_tm_instructor
 * @copyright  2026 TM Online Training
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'auth_tm_instructor';
$plugin->version   = 2026121603;
$plugin->release   = '0.1.2-AICC';
$plugin->requires  = 2020110900; // Moodle 3.10.0.
$plugin->maturity  = MATURITY_ALPHA;

$plugin->dependencies = [
    // AICC local_tm_certification 0.27.2-AICC (bridge\auth_support + password_service_available()).
    'local_tm_certification' => 2026121603,
];
