<?php
/**
 * Instructor bridge audit event (Logstore). Carries opid; NEVER passwords, hashes or tickets.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\event;

defined('MOODLE_INTERNAL') || die();

class bridge_activity extends \core\event\base {

    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * @param string $action e.g. password_verify, password_update, profile_update, profile_push, sso_ticket,
     *                       link_register, handshake, username_reverted
     * @param string $result ok|<machine error code>
     * @param int $relateduserid TM user id (0 if unknown)
     * @param string $opid operation id ('' if none)
     * @param array $extra small scalar details (field names, error codes). No secrets.
     */
    public static function log(string $action, string $result, int $relateduserid = 0, string $opid = '',
            array $extra = []): void {
        $other = ['action' => $action, 'result' => $result, 'opid' => $opid];
        foreach ($extra as $k => $v) {
            if (is_scalar($v)) {
                $other[(string)$k] = (string)$v;
            }
        }
        $data = [
            'context' => \context_system::instance(),
            'other' => $other,
        ];
        if ($relateduserid > 0) {
            $data['relateduserid'] = $relateduserid;
        }
        try {
            self::create($data)->trigger();
        } catch (\Throwable $e) {
            // Audit logging must never break the bridge operation itself.
            debugging('local_tm_certification bridge_activity log failed: ' . get_class($e), DEBUG_DEVELOPER);
        }
    }

    public static function get_name() {
        return get_string('event_bridge_activity', 'local_tm_certification');
    }

    public function get_description() {
        $o = $this->other;
        return 'Instructor bridge action "' . ($o['action'] ?? '') . '" result "' . ($o['result'] ?? '')
            . '" opid "' . ($o['opid'] ?? '') . '".';
    }
}
