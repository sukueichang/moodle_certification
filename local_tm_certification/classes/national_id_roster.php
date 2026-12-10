<?php
/**
 * Session-roster national ID backfill (preview then write).
 *
 * Does not expand instructor overwrite rights. Empty input never clears.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class national_id_roster {

    const TOKEN_TTL = 900;

    /**
     * Validate input and store a one-time preview token. Does not write.
     *
     * @return array
     */
    public static function preview(int $sessionid, int $userid, string $raw, \stdClass $actor): array {
        global $SESSION, $DB;
        require_once(__DIR__ . '/national_id_helper.php');
        require_once(__DIR__ . '/national_id_manager.php');
        require_once(__DIR__ . '/enrolment_manager.php');
        require_once(__DIR__ . '/candidate_manager.php');

        $ctx = self::assert_roster_target($sessionid, $userid, $actor);
        $normalized = national_id_helper::normalize($raw);
        if ($normalized === '') {
            throw new \moodle_exception('nationalid_roster_empty', 'local_tm_certification');
        }
        $errors = national_id_helper::validate($normalized);
        if (!empty($errors)) {
            throw new \moodle_exception($errors[0], 'local_tm_certification');
        }
        if (!national_id_manager::can_edit($userid, $actor)) {
            throw new \moodle_exception('error_nationalid_noperm_edit', 'local_tm_certification');
        }

        $old = national_id_manager::get_raw($userid);
        $other = $DB->get_record('local_tm_cert_niduniq', ['nationalid' => $normalized]);
        if ($other && (int)$other->userid !== $userid) {
            throw new \moodle_exception('error_nationalid_duplicate', 'local_tm_certification');
        }

        $same = ($old !== '' && $old === $normalized);
        $willupdate = ($old !== '' && $old !== $normalized);
        $token = random_string(32);
        $SESSION->aicc_nid_roster_preview = [
            'token' => $token,
            'sessionid' => $sessionid,
            'userid' => $userid,
            'nid' => $normalized,
            'actorid' => (int)$actor->id,
            'time' => time(),
        ];

        $messagekey = 'nationalid_roster_preview_create';
        if ($same) {
            $messagekey = 'nationalid_roster_preview_same';
        } else if ($willupdate) {
            $messagekey = 'nationalid_roster_preview_update';
        }

        return [
            'ok' => true,
            'token' => $token,
            'userid' => $userid,
            'fullname' => $ctx['fullname'],
            'candidateid' => $ctx['candidateid'],
            'nationalid' => $normalized,
            'exists' => $old !== '',
            'same' => $same,
            'will_update' => $willupdate,
            'message' => get_string($messagekey, 'local_tm_certification'),
        ];
    }

    /**
     * Re-check permission and uniqueness, then write via national_id_manager.
     *
     * @return array
     */
    public static function confirm(int $sessionid, int $userid, string $token, \stdClass $actor): array {
        global $SESSION;
        require_once(__DIR__ . '/national_id_manager.php');

        $stored = isset($SESSION->aicc_nid_roster_preview) && is_array($SESSION->aicc_nid_roster_preview)
            ? $SESSION->aicc_nid_roster_preview
            : null;
        if (
            empty($stored['token'])
            || empty($stored['nid'])
            || !hash_equals((string)$stored['token'], $token)
            || (int)$stored['sessionid'] !== $sessionid
            || (int)$stored['userid'] !== $userid
            || (int)$stored['actorid'] !== (int)$actor->id
            || (time() - (int)$stored['time']) > self::TOKEN_TTL
        ) {
            throw new \moodle_exception('nationalid_roster_preview_expired', 'local_tm_certification');
        }

        $ctx = self::assert_roster_target($sessionid, $userid, $actor);
        if (!national_id_manager::can_edit($userid, $actor)) {
            throw new \moodle_exception('error_nationalid_noperm_edit', 'local_tm_certification');
        }

        $nid = (string)$stored['nid'];
        national_id_manager::set_for_user($userid, $nid, $actor, false);
        unset($SESSION->aicc_nid_roster_preview);

        return [
            'ok' => true,
            'userid' => $userid,
            'filled' => true,
            'fullname' => $ctx['fullname'],
            'message' => get_string('nationalid_roster_saved', 'local_tm_certification'),
        ];
    }

    /**
     * @return array{fullname:string,candidateid:string}
     */
    public static function assert_roster_target(int $sessionid, int $userid, \stdClass $actor): array {
        require_once(__DIR__ . '/session_manager.php');
        require_once(__DIR__ . '/enrolment_manager.php');
        require_once(__DIR__ . '/permissions_manager.php');
        require_once(__DIR__ . '/candidate_manager.php');

        $session = session_manager::get_session($sessionid);
        $canmanage = permissions_manager::user_can_manage($actor) || permissions_manager::user_can_approve($actor);
        $caninstruct = permissions_manager::user_can_instruct($actor)
            && ((int)$session->instructorid === (int)$actor->id || (int)$session->instructorid === 0);
        if (!$canmanage && !$caninstruct) {
            throw new \moodle_exception('error_view_access_denied', 'local_tm_certification');
        }

        $onroster = false;
        $row = null;
        foreach (enrolment_manager::get_session_roster($sessionid) as $item) {
            if ((int)$item->userid === $userid) {
                $onroster = true;
                $row = $item;
                break;
            }
        }
        if (!$onroster || !$row) {
            throw new \moodle_exception('error_view_access_denied', 'local_tm_certification');
        }

        $candidateid = trim((string)($row->candidateid ?? ''));
        if ($candidateid === '') {
            $fallback = candidate_manager::get_candidate_id($userid);
            $candidateid = $fallback ? $fallback : '';
        }

        return [
            'fullname' => fullname($row),
            'candidateid' => $candidateid,
        ];
    }
}
