<?php
/**
 * Event observers for local_tm_certification.
 *
 * @package    local_tm_certification
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\core\event\user_updated',
        'callback' => '\local_tm_certification\observer::user_updated',
    ],
    [
        // Instructor bridge: user/editadvanced.php writes the password AFTER user_updated fired,
        // so an auth switch + new password in one save is only visible here.
        'eventname' => '\core\event\user_password_updated',
        'callback' => '\local_tm_certification\observer::user_password_updated',
    ],
    [
        'eventname' => '\core\event\user_deleted',
        'callback' => '\local_tm_certification\observer::user_deleted',
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_submitted',
        'callback' => '\local_tm_certification\observer::quiz_attempt_submitted',
    ],
];
