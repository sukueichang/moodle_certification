<?php
/**
 * Generic bridge audit event (Logstore). One class, action/outcome in "other".
 *
 * Never put passwords, hashes, tickets, secrets or full emails in "other".
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\event;

defined('MOODLE_INTERNAL') || die();

class bridge_sync extends \core\event\base {

    /** Allowed keys inside "other" (whitelist keeps credentials out by construction). */
    private const OTHER_KEYS = ['action', 'outcome', 'opid', 'code', 'parent_userid', 'fields', 'endpoint', 'detail'];

    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    public static function get_name() {
        return get_string('event_bridge_sync', 'local_tm_certification');
    }

    public function get_description() {
        $o = is_array($this->other) ? $this->other : [];
        return 'Instructor bridge: ' . s((string)($o['action'] ?? '?')) . ' -> ' . s((string)($o['outcome'] ?? '?'))
            . (!empty($o['code']) ? ' (' . s((string)$o['code']) . ')' : '')
            . (!empty($o['opid']) ? ' opid=' . s((string)$o['opid']) : '');
    }

    /**
     * Fire an audit event. Never throws.
     *
     * @param string $action e.g. sso_redeem, password_verify, profile_push, entitlement, seed
     * @param string $outcome ok|fail|conflict|uncertain|skipped|info
     * @param array $other whitelisted extra data
     * @param int $relateduserid AICC user id when known
     */
    public static function log(string $action, string $outcome, array $other = [], int $relateduserid = 0): void {
        try {
            $clean = ['action' => $action, 'outcome' => $outcome];
            foreach (self::OTHER_KEYS as $k) {
                if (isset($other[$k]) && $k !== 'action' && $k !== 'outcome') {
                    $v = $other[$k];
                    $clean[$k] = is_scalar($v) ? (string)$v : json_encode($v);
                }
            }
            $data = [
                'context' => \context_system::instance(),
                'other' => $clean,
            ];
            if ($relateduserid > 0) {
                $data['relateduserid'] = $relateduserid;
            }
            self::create($data)->trigger();
        } catch (\Throwable $e) {
            // Audit must never break login or sync.
            debugging('local_tm_certification bridge event failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
