<?php
/**
 * Version metadata for local_tm_certification.
 *
 * AICC line: release must remain labelled AICC. Do not ship this build to the
 * original certification site.
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->version   = 2026120801;
$plugin->release   = '0.13.6-AICC';
$plugin->requires  = 2020060900; // Moodle 3.9+.
$plugin->component = 'local_tm_certification';
$plugin->maturity  = MATURITY_ALPHA;
