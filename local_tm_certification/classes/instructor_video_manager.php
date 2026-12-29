<?php
/**
 * Instructor qualification video submit / review.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/catalog_manager.php');
require_once(__DIR__ . '/session_manager.php');
require_once(__DIR__ . '/certificate_helper.php');
require_once(__DIR__ . '/prerequisite_helper.php');
require_once(__DIR__ . '/instructor_cert_helper.php');
require_once(__DIR__ . '/permissions_manager.php');

class instructor_video_manager {

    public const FILEAREA = 'instvid';
    public const MAX_BYTES = 524288000; // 500 MB
    public const STATUS_PENDING = 'pending';
    public const STATUS_PASS = 'pass';
    public const STATUS_FAIL = 'fail';
    public const PURPOSE_RENEW = 'renew';
    public const PURPOSE_ADVANCED = 'advanced';

    /**
     * Upload permission matrix from the confirmed spec.
     *
     * @param int $userid
     * @return array<string,array{open:bool,purpose:string,labelkey:string}>
     */
    public static function upload_matrix(int $userid): array {
        $levels = catalog_manager::get_user_instructor_levels($userid);
        $highest = catalog_manager::highest_instructor_level($levels);
        $status = catalog_manager::get_instructor_unified_status($userid);
        $state = (string)($status['status'] ?? catalog_manager::INSTR_STATUS_PENDING);
        $valid = ($state === catalog_manager::INSTR_STATUS_VALID);
        $expired = ($state === catalog_manager::INSTR_STATUS_EXPIRED);

        $matrix = [
            'basic' => ['open' => false, 'purpose' => '', 'labelkey' => 'video_block_basic'],
            'intermediate' => ['open' => false, 'purpose' => '', 'labelkey' => 'video_block_intermediate'],
            'advanced' => ['open' => false, 'purpose' => '', 'labelkey' => 'video_advanced_cert'],
        ];
        if ($highest === 'advanced') {
            $matrix['advanced']['labelkey'] = 'video_renew_advanced';
        }
        if ($highest === 'basic' && $expired) {
            $matrix['basic'] = ['open' => true, 'purpose' => self::PURPOSE_RENEW, 'labelkey' => 'video_renew_basic'];
        } else if ($highest === 'intermediate' && $valid) {
            $matrix['advanced'] = ['open' => true, 'purpose' => self::PURPOSE_ADVANCED, 'labelkey' => 'video_advanced_cert'];
        } else if ($highest === 'intermediate' && $expired) {
            $matrix['intermediate'] = ['open' => true, 'purpose' => self::PURPOSE_RENEW, 'labelkey' => 'video_renew_intermediate'];
        } else if ($highest === 'advanced' && $expired) {
            $matrix['advanced'] = ['open' => true, 'purpose' => self::PURPOSE_RENEW, 'labelkey' => 'video_renew_advanced'];
        }
        return $matrix;
    }

    /**
     * @param int $userid
     * @param string $level
     * @return bool
     */
    public static function can_submit(int $userid, string $level): bool {
        $matrix = self::upload_matrix($userid);
        return !empty($matrix[$level]['open']);
    }

    /**
     * @return int
     */
    public static function effective_max_bytes(): int {
        $server = (int)get_max_upload_file_size();
        if ($server <= 0) {
            return self::MAX_BYTES;
        }
        return min(self::MAX_BYTES, $server);
    }

    /**
     * @return int
     */
    public static function pending_count(): int {
        global $DB;
        if (!$DB->get_manager()->table_exists('local_tm_cert_instvid')) {
            return 0;
        }
        return (int)$DB->count_records('local_tm_cert_instvid', ['status' => self::STATUS_PENDING]);
    }

    /**
     * @param int $userid
     * @return \stdClass[]
     */
    public static function history_for_user(int $userid): array {
        global $DB;
        if (!$DB->get_manager()->table_exists('local_tm_cert_instvid')) {
            return [];
        }
        return array_values($DB->get_records('local_tm_cert_instvid', ['userid' => $userid], 'timecreated DESC, id DESC'));
    }

    /**
     * @param int $userid
     * @param string $level
     * @return \stdClass|null
     */
    public static function pending_for_user_level(int $userid, string $level) {
        global $DB;
        if (!$DB->get_manager()->table_exists('local_tm_cert_instvid')) {
            return null;
        }
        $row = $DB->get_record('local_tm_cert_instvid', [
            'userid' => $userid,
            'certlevel' => $level,
            'status' => self::STATUS_PENDING,
        ], '*', IGNORE_MULTIPLE);
        return $row ?: null;
    }

    /**
     * @return \stdClass[]
     */
    public static function pending_reviews(): array {
        global $DB;
        if (!$DB->get_manager()->table_exists('local_tm_cert_instvid')) {
            return [];
        }
        return array_values($DB->get_records('local_tm_cert_instvid', ['status' => self::STATUS_PENDING], 'timecreated ASC, id ASC'));
    }

    /**
     * @param int $limit
     * @return \stdClass[]
     */
    public static function review_history(int $limit = 50): array {
        global $DB;
        if (!$DB->get_manager()->table_exists('local_tm_cert_instvid')) {
            return [];
        }
        return array_values($DB->get_records_select(
            'local_tm_cert_instvid',
            'status <> :pending',
            ['pending' => self::STATUS_PENDING],
            'reviewedat DESC, id DESC',
            '*',
            0,
            $limit
        ));
    }

    /**
     * @param int $userid
     * @param string $level
     * @param string $url
     * @param array|null $file
     * @return int
     */
    public static function submit(int $userid, string $level, string $url, $file = null): int {
        global $DB;
        if (!self::can_submit($userid, $level)) {
            throw new \moodle_exception('error_video_not_allowed', 'local_tm_certification');
        }
        if (self::pending_for_user_level($userid, $level)) {
            throw new \moodle_exception('error_video_pending_exists', 'local_tm_certification');
        }
        $matrix = self::upload_matrix($userid);
        $purpose = (string)$matrix[$level]['purpose'];
        $url = trim($url);
        $hasfile = is_array($file) && !empty($file['tmp_name']) && is_uploaded_file($file['tmp_name']);
        if ($hasfile === ($url !== '')) {
            throw new \moodle_exception('error_video_one_source', 'local_tm_certification');
        }
        if ($url !== '' && !self::url_allowed($url)) {
            throw new \moodle_exception('error_video_url_invalid', 'local_tm_certification');
        }
        if ($hasfile) {
            self::assert_video_file($file);
        }

        $now = time();
        $record = (object)[
            'userid' => $userid,
            'certlevel' => $level,
            'purpose' => $purpose,
            'sourcetype' => $hasfile ? 'file' : 'url',
            'videourl' => $hasfile ? null : $url,
            'status' => self::STATUS_PENDING,
            'reviewnote' => null,
            'reviewedby' => 0,
            'reviewedat' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $id = (int)$DB->insert_record('local_tm_cert_instvid', $record);
        if ($hasfile) {
            self::store_file($id, $file);
        }
        return $id;
    }

    /**
     * @param int $id
     * @param bool $pass
     * @param string $note
     * @param int $reviewerid
     * @return void
     */
    public static function review(int $id, bool $pass, string $note, int $reviewerid): void {
        global $DB;
        $row = $DB->get_record('local_tm_cert_instvid', ['id' => $id], '*', MUST_EXIST);
        if ((string)$row->status !== self::STATUS_PENDING) {
            throw new \moodle_exception('error_video_already_reviewed', 'local_tm_certification');
        }
        $note = trim($note);
        if (!$pass && $note === '') {
            throw new \moodle_exception('error_video_fail_reason_required', 'local_tm_certification');
        }
        if ($pass) {
            self::assert_pass_conditions($row);
        }
        $now = time();
        $row->status = $pass ? self::STATUS_PASS : self::STATUS_FAIL;
        $row->reviewnote = $note === '' ? null : $note;
        $row->reviewedby = $reviewerid;
        $row->reviewedat = $now;
        $row->timemodified = $now;
        $DB->update_record('local_tm_cert_instvid', $row);
        if ($pass) {
            self::apply_pass($row, $now);
        }
    }

    /**
     * @param \stdClass $row
     * @return void
     */
    private static function assert_pass_conditions(\stdClass $row): void {
        if ((string)$row->purpose !== self::PURPOSE_ADVANCED) {
            return;
        }
        if (!self::meets_advanced_exam_condition((int)$row->userid)) {
            throw new \moodle_exception('error_video_advanced_exam_required', 'local_tm_certification');
        }
        if (!self::meets_advanced_intermediate_condition((int)$row->userid)) {
            throw new \moodle_exception('error_video_advanced_intermediate_required', 'local_tm_certification');
        }
    }

    /**
     * Advanced instructor certification still requires a currently valid intermediate instructor qualification.
     *
     * @param int $userid
     * @return bool
     */
    public static function meets_advanced_intermediate_condition(int $userid): bool {
        $levels = catalog_manager::get_user_instructor_levels($userid);
        if (!in_array(session_manager::LEVEL_INTERMEDIATE, $levels, true)) {
            return false;
        }
        $status = catalog_manager::get_instructor_unified_status($userid);
        return ((string)($status['status'] ?? '') === catalog_manager::INSTR_STATUS_VALID);
    }

    /**
     * @param \stdClass $row
     * @param int $passday
     * @return void
     */
    private static function apply_pass(\stdClass $row, int $passday): void {
        $userid = (int)$row->userid;
        if ((string)$row->purpose === self::PURPOSE_ADVANCED) {
            catalog_manager::set_instructor_qualification($userid, 'advanced', true);
        }
        $profiles = catalog_manager::get_instructor_cert_profiles([$userid]);
        $profile = $profiles[$userid] ?? null;
        $certified = ($profile && !empty($profile->certifiedat)) ? (int)$profile->certifiedat : $passday;
        catalog_manager::save_instructor_cert_profile($userid, $certified, $passday);
        instructor_cert_helper::ensure_instructor_role($userid);
        require_once(__DIR__ . '/instructor_certificate_engine.php');
        instructor_certificate_engine::ensure_for_user($userid);
    }

    /**
     * Existing advanced examinee pass. Issued Customcert is accepted as evidence.
     *
     * @param int $userid
     * @return bool
     */
    public static function meets_advanced_exam_condition(int $userid): bool {
        $eval = prerequisite_helper::evaluate_level_pass($userid, session_manager::LEVEL_ADVANCED);
        if (!empty($eval['passed'])) {
            return true;
        }
        $certs = certificate_helper::get_user_exam_certificates($userid);
        foreach ($certs as $cert) {
            if ((string)($cert->certlevel ?? '') === 'advanced' && (int)($cert->issueid ?? 0) > 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param string $url
     * @return bool
     */
    public static function url_allowed(string $url): bool {
        if (!preg_match('#^https://#i', $url) || strlen($url) > 500) {
            return false;
        }
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        $allowed = [
            'youtube.com',
            'www.youtube.com',
            'm.youtube.com',
            'youtu.be',
            'drive.google.com',
            'docs.google.com',
        ];
        return in_array($host, $allowed, true);
    }

    /**
     * @param int $itemid
     * @param int $viewerid
     * @return bool
     */
    public static function user_can_view(int $itemid, int $viewerid): bool {
        global $DB;
        if ($itemid <= 0 || $viewerid <= 0) {
            return false;
        }
        if (!$DB->get_manager()->table_exists('local_tm_cert_instvid')) {
            return false;
        }
        $row = $DB->get_record('local_tm_cert_instvid', ['id' => $itemid]);
        if (!$row) {
            return false;
        }
        if ((int)$row->userid === $viewerid) {
            return true;
        }
        return permissions_manager::user_can_manage();
    }

    /**
     * @param array $file
     * @return void
     */
    private static function assert_video_file(array $file): void {
        $size = (int)($file['size'] ?? 0);
        $limit = self::effective_max_bytes();
        if ($size <= 0 || $size > $limit) {
            throw new \moodle_exception('error_video_too_large', 'local_tm_certification', '', display_size($limit));
        }
        $name = strtolower((string)($file['name'] ?? ''));
        if (!preg_match('/\.(mp4|webm|mov|m4v)$/', $name)) {
            throw new \moodle_exception('error_video_type_invalid', 'local_tm_certification');
        }
    }

    /**
     * @param int $itemid
     * @param array $file
     * @return void
     */
    private static function store_file(int $itemid, array $file): void {
        $fs = get_file_storage();
        $context = \context_system::instance();
        $filename = clean_param((string)$file['name'], PARAM_FILE);
        $fs->create_file_from_pathname([
            'contextid' => $context->id,
            'component' => 'local_tm_certification',
            'filearea' => self::FILEAREA,
            'itemid' => $itemid,
            'filepath' => '/',
            'filename' => $filename,
        ], (string)$file['tmp_name']);
    }

    /**
     * @param int $itemid
     * @return \stored_file|null
     */
    public static function get_file(int $itemid) {
        $fs = get_file_storage();
        $context = \context_system::instance();
        $files = $fs->get_area_files($context->id, 'local_tm_certification', self::FILEAREA, $itemid, 'filename', false);
        foreach ($files as $file) {
            if (!$file->is_directory()) {
                return $file;
            }
        }
        return null;
    }

    /**
     * @param int $itemid
     * @return \moodle_url|null
     */
    public static function file_url(int $itemid) {
        $file = self::get_file($itemid);
        if (!$file) {
            return null;
        }
        return \moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $file->get_itemid(),
            $file->get_filepath(),
            $file->get_filename()
        );
    }
}
