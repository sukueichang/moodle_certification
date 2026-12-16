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
        // Instructor bridge S3 pending queue (D9): every 5 minutes.
        'classname' => 'local_tm_certification\\task\\process_bridge_pending',
        'blocking' => 0,
        'minute' => '*/5',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // Instructor bridge username reconcile only (CSV rename fires no event): every minute.
        'classname' => 'local_tm_certification\\task\\reconcile_bridge_usernames',
        'blocking' => 0,
        'minute' => '*',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
];
