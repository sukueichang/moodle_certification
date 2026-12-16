<?php
/**
 * TM (parent site) password control while the AICC peer may be down (PASSWORD_USERNAME_CONTROL §7.2).
 *
 *  R1  A TM password change never calls AICC synchronously: no observer on password events, and no plugin callback
 *      on the core password paths (login/change_password.php, forgot password, user/editadvanced.php, CSV, WS).
 *  R2  Neither the plaintext nor any hash is ever written to the S3 pending queue: the queue accepts only the
 *      shared personal-data fields (idlink::FIELDS); everything else is a hard failure.
 *  R3  A password change is never gated on AICC health: no peer / bridge-state check on any password path.
 *  R4  Any bridge observer that must exist for local-only side effects catches \Throwable and logs it, because the
 *      core event manager only swallows \Exception (an \Error would surface on the password page after the write).
 *
 * The source audit below is the executable form of R1-R4 (run by PHPUnit; Admins can call it from CLI).
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\bridge;

defined('MOODLE_INTERNAL') || die();

class password_control {

    /** Core callbacks that run inside password paths; this plugin must not implement them (R1/R3). */
    public const FORBIDDEN_CALLBACKS = ['check_password_policy', 'print_password_policy'];

    /** Peer / bridge-state symbols that must not appear in the password delegation service (R3). */
    public const PEER_SYMBOLS = ['client::', 'config::', 'handshake::', 'new \curl', 'curl_init', 'download_file_content'];

    /**
     * Fields that may ever enter the pending queue (R2). Username and credentials are never among them.
     *
     * @return string[]
     */
    public static function allowed_pending_fields(): array {
        return idlink::FIELDS;
    }

    public static function is_allowed_pending_field(string $field): bool {
        return in_array($field, self::allowed_pending_fields(), true);
    }

    /**
     * R4 logging for observers: class + location only (exception messages may carry personal data).
     */
    public static function log_observer_failure(string $where, \Throwable $e): void {
        $line = 'local_tm_certification ' . $where . ' failed: ' . get_class($e)
            . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
        error_log($line);
        debugging($line, DEBUG_DEVELOPER);
    }

    /**
     * Static audit of the plugin sources against R1-R4.
     *
     * @param string|null $root plugin root (defaults to this plugin)
     * @return string[] violations (empty = compliant)
     */
    public static function audit_sources(?string $root = null): array {
        $root = $root ?? dirname(__DIR__, 2);
        $violations = [];
        $read = function(string $rel) use ($root, &$violations): string {
            $path = $root . '/' . $rel;
            if (!is_readable($path)) {
                $violations[] = $rel . ': unreadable';
                return '';
            }
            return (string)file_get_contents($path);
        };

        // R1: no observer subscribed to any password event.
        if (preg_match('/password/i', $read('db/events.php'))) {
            $violations[] = 'R1 db/events.php: password event observer';
        }
        // R1/R3: no callback hooked into core password paths.
        $lib = $read('lib.php');
        foreach (self::FORBIDDEN_CALLBACKS as $cb) {
            if (preg_match('/function\s+local_tm_certification_' . $cb . '\s*\(/i', $lib)) {
                $violations[] = 'R1 lib.php: ' . $cb . ' callback';
            }
        }
        // R2: queue code and its scheduled tasks never handle credentials.
        foreach (['classes/bridge/profile_sync.php', 'classes/task/process_bridge_pending.php',
                'classes/task/reconcile_bridge_usernames.php'] as $rel) {
            if (preg_match('/passw|passwd|pwd/i', $read($rel))) {
                $violations[] = 'R2 ' . $rel . ': credential reference';
            }
        }
        // R3: password delegation runs on TM only and has no peer / bridge-state dependency.
        $svc = $read('classes/bridge/password_service.php');
        foreach (self::PEER_SYMBOLS as $sym) {
            if (stripos($svc, $sym) !== false) {
                $violations[] = 'R3 classes/bridge/password_service.php: ' . $sym;
            }
        }
        // R4: every observer method catches \Throwable.
        $obs = $read('classes/observer.php');
        $parts = preg_split('/public\s+static\s+function\s+/', $obs);
        array_shift($parts);
        foreach ($parts as $body) {
            $name = strtok($body, '(');
            if (strpos($body, 'catch (\Throwable') === false) {
                $violations[] = 'R4 classes/observer.php: ' . $name . ' does not catch \Throwable';
            }
        }
        return $violations;
    }

    /**
     * @throws \coding_exception listing every R1-R4 violation
     */
    public static function assert_no_peer_dependency_on_password_paths(?string $root = null): void {
        $violations = self::audit_sources($root);
        if ($violations) {
            throw new \coding_exception('Password control R1-R4 violated', implode('; ', $violations));
        }
    }
}
