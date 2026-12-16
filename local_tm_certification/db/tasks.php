<?php
/**
 * Scheduled tasks for local_tm_certification.
 *
 * @package    local_tm_certification
 */

defined('MOODLE_INTERNAL') || die();

$tasks = [
    [
        'classname' => 'local_tm_certification\\task\\refresh_instructor_expiry',
        'blocking' => 0,
        'minute' => '20',
        'hour' => '3',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // Instructor bridge (D9): every 5 minutes. Does nothing while the bridge is off.
        'classname' => 'local_tm_certification\\task\\bridge_sync',
        'blocking' => 0,
        'minute' => '*/5',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // Username / password / auth integrity (PASSWORD_USERNAME_CONTROL A4): every minute, local only.
        // Effective window = max(this interval, how often the server cron calls admin/cli/cron.php).
        'classname' => 'local_tm_certification\\task\\bridge_integrity',
        'blocking' => 0,
        'minute' => '*/1',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
];
