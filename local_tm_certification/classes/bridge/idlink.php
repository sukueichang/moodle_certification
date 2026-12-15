<?php
/**
 * local_tm_cert_idlink access (parent TM user id <-> peer AICC user id).
 *
 * Permanent key is the user id pair only; Username/Email/name are never identity keys.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\bridge;

defined('MOODLE_INTERNAL') || die();

class idlink {

    public const TABLE = 'local_tm_cert_idlink';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_REVOKED = 'revoked';
    public const STATUS_DELETED_PARENT = 'deleted_parent';
    public const STATUS_CONFLICT = 'conflict';
    public const STATUS_PENDING_ADMIN = 'pending_admin';

    /** Shared personal-data fields (the ONLY ones that sync). */
    public const FIELDS = ['firstname', 'lastname', 'email'];

    public static function get_by_parent(int $parentuserid): ?\stdClass {
        global $DB;
        $rec = $DB->get_record(self::TABLE, ['parent_userid' => $parentuserid]);
        return $rec ?: null;
    }

    public static function get_by_aicc(int $aiccuserid): ?\stdClass {
        global $DB;
        $recs = $DB->get_records(self::TABLE, ['aicc_userid' => $aiccuserid]);
        if (!$recs) {
            return null;
        }
        // Prefer the active row if (abnormally) several exist.
        foreach ($recs as $rec) {
            if ($rec->status === self::STATUS_ACTIVE) {
                return $rec;
            }
        }
        return reset($recs);
    }

    public static function field_hash(string $value): string {
        return hash('sha256', $value);
    }

    /**
     * Create or confirm a link. Never silently re-points an existing link (D13: no auto merge).
     *
     * @param \stdClass $parentuser TM user record
     * @return \stdClass link record
     * @throws bridge_exception conflict when ids disagree with an existing link
     */
    public static function register(\stdClass $parentuser, int $aiccuserid, string $source): \stdClass {
        global $DB;

        if ($aiccuserid < 1) {
            throw new bridge_exception(bridge_exception::VALIDATION, 'aicc_userid');
        }
        $allowed = ['sso', 'password', 'mig_map', 'admin'];
        if (!in_array($source, $allowed, true)) {
            $source = 'sso';
        }

        $existing = self::get_by_parent((int)$parentuser->id);
        if ($existing) {
            if ((int)$existing->aicc_userid !== $aiccuserid || $existing->status !== self::STATUS_ACTIVE) {
                throw new bridge_exception(bridge_exception::CONFLICT, 'link_exists_' . $existing->status);
            }
            return $existing;
        }
        $other = self::get_by_aicc($aiccuserid);
        if ($other && (int)$other->parent_userid !== (int)$parentuser->id) {
            throw new bridge_exception(bridge_exception::CONFLICT, 'aicc_userid_linked_elsewhere');
        }

        $now = time();
        $rec = (object)[
            'parent_userid' => (int)$parentuser->id,
            'aicc_userid' => $aiccuserid,
            'status' => self::STATUS_ACTIVE,
            'username_at_link' => (string)$parentuser->username,
            'link_source' => $source,
            'ver_firstname' => 0,
            'ver_lastname' => 0,
            'ver_email' => 0,
            'hash_firstname' => self::field_hash((string)$parentuser->firstname),
            'hash_lastname' => self::field_hash((string)$parentuser->lastname),
            'hash_email' => self::field_hash((string)$parentuser->email),
            'timechecked' => $now,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        try {
            $rec->id = $DB->insert_record(self::TABLE, $rec);
        } catch (\dml_exception $e) {
            // Concurrent register: re-read.
            $again = self::get_by_parent((int)$parentuser->id);
            if ($again && (int)$again->aicc_userid === $aiccuserid) {
                return $again;
            }
            throw new bridge_exception(bridge_exception::CONFLICT, 'link_race');
        }
        return $rec;
    }

    public static function set_status(int $linkid, string $status): void {
        global $DB;
        $DB->update_record(self::TABLE, (object)[
            'id' => $linkid,
            'status' => $status,
            'timemodified' => time(),
        ]);
    }

    /**
     * Record that $field now has $value on both sides, at version $version.
     */
    public static function mark_synced(\stdClass $link, string $field, string $value, int $version): void {
        global $DB;
        if (!in_array($field, self::FIELDS, true)) {
            return;
        }
        $upd = (object)['id' => $link->id, 'timemodified' => time()];
        $upd->{'hash_' . $field} = self::field_hash($value);
        $upd->{'ver_' . $field} = $version;
        $DB->update_record(self::TABLE, $upd);
        $link->{'hash_' . $field} = $upd->{'hash_' . $field};
        $link->{'ver_' . $field} = $version;
    }

    /**
     * @return array<string,int>
     */
    public static function versions(\stdClass $link): array {
        $out = [];
        foreach (self::FIELDS as $f) {
            $out[$f] = (int)$link->{'ver_' . $f};
        }
        return $out;
    }
}
