<?php
/**
 * Encrypted permanent archive store for Site A certification migration exports.
 *
 * Stores exported ZIP packages outside webroot under $CFG->dataroot/tm_cert_migration/exports
 * encrypted at rest with AES-256-CBC + HMAC-SHA256 (Encrypt-then-MAC).
 *
 * @package    local_tm_certification
 * @copyright  2026 Techman Robot
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tm_certification\migration;

defined('MOODLE_INTERNAL') || die();

class archive_store {

    /** Binary envelope magic + version (5 bytes). */
    const MAGIC = 'TMCE1';

    /** Cipher algorithm. */
    const CIPHER = 'aes-256-cbc';

    /** Minimum free disk space threshold in bytes (500 MB). */
    const LOW_SPACE_BYTES = 524288000;

    /**
     * Root migration directory inside $CFG->dataroot.
     *
     * @return string
     */
    public static function get_root_dir(): string {
        global $CFG;
        return rtrim((string)$CFG->dataroot, '/\\') . DIRECTORY_SEPARATOR . 'tm_cert_migration';
    }

    /**
     * Exports directory inside $CFG->dataroot.
     *
     * @return string
     */
    public static function get_exports_dir(): string {
        return self::get_root_dir() . DIRECTORY_SEPARATOR . 'exports';
    }

    /**
     * Key file path (0600, 32 random bytes).
     *
     * @return string
     */
    protected static function get_key_path(): string {
        return self::get_root_dir() . DIRECTORY_SEPARATOR . '.archive.key';
    }

    /**
     * Ensure migration directories and .htaccess protection exist.
     *
     * @return void
     */
    public static function ensure_directories(): void {
        $root = self::get_root_dir();
        $exports = self::get_exports_dir();

        foreach ([$root, $exports] as $dir) {
            if (!is_dir($dir)) {
                if (!@mkdir($dir, 0700, true) && !is_dir($dir)) {
                    throw new \moodle_exception('mig_exp_err_archive_dir', 'local_tm_certification');
                }
            }
            @chmod($dir, 0700);
            $htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
            if (!file_exists($htaccess)) {
                $content = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
                    . "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n";
                @file_put_contents($htaccess, $content);
                @chmod($htaccess, 0600);
            }
        }
    }

    /**
     * Load or auto-generate the 32-byte master archive key.
     *
     * @return string 32 raw bytes
     */
    protected static function get_or_create_key(): string {
        self::ensure_directories();
        $keypath = self::get_key_path();

        if (is_file($keypath)) {
            $raw = @file_get_contents($keypath);
            if ($raw !== false && strlen($raw) === 32) {
                return $raw;
            }
            throw new \moodle_exception('mig_exp_err_archive_key', 'local_tm_certification');
        }

        $key = random_bytes(32);
        $tmppath = $keypath . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmppath, $key, LOCK_EX) !== 32) {
            @unlink($tmppath);
            throw new \moodle_exception('mig_exp_err_archive_key', 'local_tm_certification');
        }
        @chmod($tmppath, 0600);
        if (!@rename($tmppath, $keypath)) {
            @unlink($tmppath);
            // Possible race with another process; re-check if key now exists.
            if (is_file($keypath)) {
                $raw = @file_get_contents($keypath);
                if ($raw !== false && strlen($raw) === 32) {
                    return $raw;
                }
            }
            throw new \moodle_exception('mig_exp_err_archive_key', 'local_tm_certification');
        }
        @chmod($keypath, 0600);
        return $key;
    }

    /**
     * Derive separate encryption and MAC keys from the master key.
     *
     * @param string $masterkey
     * @return array [enckey, mackey]
     */
    protected static function derive_keys(string $masterkey): array {
        $enckey = hash_hmac('sha256', 'tm_cert_migration_enc_v1', $masterkey, true);
        $mackey = hash_hmac('sha256', 'tm_cert_migration_mac_v1', $masterkey, true);
        return [$enckey, $mackey];
    }

    /**
     * Strictly sanitize a relative archive filename (basename only, safe characters).
     *
     * @param string $filename
     * @return string
     */
    public static function sanitize_filename(string $filename): string {
        $clean = basename(str_replace('\\', '/', trim($filename)));
        if ($clean === '' || $clean === '.' || $clean === '..') {
            throw new \moodle_exception('mig_exp_err_invalid_path', 'local_tm_certification');
        }
        if (strpos($clean, '..') !== false || !preg_match('/^[A-Za-z0-9._-]+$/', $clean)) {
            throw new \moodle_exception('mig_exp_err_invalid_path', 'local_tm_certification');
        }
        return $clean;
    }

    /**
     * Resolve and verify an existing archive file path stays strictly inside exports dir.
     *
     * @param string $relname
     * @return string Absolute real path
     */
    protected static function resolve_existing_path(string $relname): string {
        $clean = self::sanitize_filename($relname);
        $basedir = realpath(self::get_exports_dir());
        if ($basedir === false) {
            throw new \moodle_exception('mig_exp_err_archive_missing', 'local_tm_certification');
        }
        $candidate = $basedir . DIRECTORY_SEPARATOR . $clean;
        $real = realpath($candidate);
        if ($real === false || !is_file($real)) {
            throw new \moodle_exception('mig_exp_err_archive_missing', 'local_tm_certification');
        }
        $prefix = rtrim($basedir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (strpos($real, $prefix) !== 0) {
            throw new \moodle_exception('mig_exp_err_invalid_path', 'local_tm_certification');
        }
        return $real;
    }

    /**
     * Encrypt a source file and store it permanently under exports dir.
     *
     * @param string $sourcefilepath Path to plaintext file (e.g., ZIP)
     * @param string $filename Target filename inside exports dir (e.g., mig_xxx.zip.enc)
     * @return string Sanitized relative filename stored
     */
    public static function store_encrypted(string $sourcefilepath, string $filename): string {
        if (!function_exists('openssl_encrypt')) {
            throw new \moodle_exception('mig_exp_err_openssl', 'local_tm_certification');
        }
        if (!is_file($sourcefilepath) || !is_readable($sourcefilepath)) {
            throw new \moodle_exception('mig_exp_err_archive_write', 'local_tm_certification');
        }

        self::ensure_directories();
        $clean = self::sanitize_filename($filename);
        $basedir = realpath(self::get_exports_dir());
        if ($basedir === false) {
            throw new \moodle_exception('mig_exp_err_archive_dir', 'local_tm_certification');
        }

        $targetpath = $basedir . DIRECTORY_SEPARATOR . $clean;
        $plaintext = @file_get_contents($sourcefilepath);
        if ($plaintext === false) {
            throw new \moodle_exception('mig_exp_err_archive_write', 'local_tm_certification');
        }

        $masterkey = self::get_or_create_key();
        $keys = self::derive_keys($masterkey);
        $enckey = $keys[0];
        $mackey = $keys[1];

        $ivlen = openssl_cipher_iv_length(self::CIPHER);
        $iv = random_bytes($ivlen);
        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $enckey, OPENSSL_RAW_DATA, $iv);
        unset($plaintext);

        if ($ciphertext === false) {
            throw new \moodle_exception('mig_exp_err_archive_write', 'local_tm_certification');
        }

        $mac = hash_hmac('sha256', self::MAGIC . $iv . $ciphertext, $mackey, true);
        $payload = self::MAGIC . $iv . $mac . $ciphertext;
        unset($ciphertext);

        $tmppath = $targetpath . '.tmp.' . bin2hex(random_bytes(4));
        $written = @file_put_contents($tmppath, $payload, LOCK_EX);
        $expectedlen = strlen($payload);
        unset($payload);

        if ($written === false || $written !== $expectedlen) {
            @unlink($tmppath);
            throw new \moodle_exception('mig_exp_err_archive_write', 'local_tm_certification');
        }
        @chmod($tmppath, 0600);

        if (!@rename($tmppath, $targetpath)) {
            @unlink($tmppath);
            throw new \moodle_exception('mig_exp_err_archive_write', 'local_tm_certification');
        }
        @chmod($targetpath, 0600);

        return $clean;
    }

    /**
     * Decrypt an archived file to a destination path on disk.
     *
     * @param string $relname Relative filename in exports dir
     * @param string $destpath Destination path
     * @return bool True on success, false on verification/decryption failure
     */
    public static function read_decrypted_to_file(string $relname, string $destpath): bool {
        if (!function_exists('openssl_decrypt')) {
            return false;
        }
        try {
            $fullpath = self::resolve_existing_path($relname);
            $masterkey = self::get_or_create_key();
        } catch (\Throwable $e) {
            return false;
        }

        $blob = @file_get_contents($fullpath);
        $ivlen = openssl_cipher_iv_length(self::CIPHER);
        $headerlen = strlen(self::MAGIC) + $ivlen + 32;
        if ($blob === false || strlen($blob) <= $headerlen) {
            return false;
        }

        $magic = substr($blob, 0, strlen(self::MAGIC));
        if ($magic !== self::MAGIC) {
            return false;
        }

        $iv = substr($blob, strlen(self::MAGIC), $ivlen);
        $mac = substr($blob, strlen(self::MAGIC) + $ivlen, 32);
        $ciphertext = substr($blob, $headerlen);
        unset($blob);

        $keys = self::derive_keys($masterkey);
        $enckey = $keys[0];
        $mackey = $keys[1];

        $expectedmac = hash_hmac('sha256', self::MAGIC . $iv . $ciphertext, $mackey, true);
        if (!hash_equals($expectedmac, $mac)) {
            return false;
        }

        $plaintext = openssl_decrypt($ciphertext, self::CIPHER, $enckey, OPENSSL_RAW_DATA, $iv);
        unset($ciphertext);
        if ($plaintext === false) {
            return false;
        }

        $written = @file_put_contents($destpath, $plaintext, LOCK_EX);
        $expectedlen = strlen($plaintext);
        unset($plaintext);

        if ($written === false || $written !== $expectedlen) {
            @unlink($destpath);
            return false;
        }
        @chmod($destpath, 0600);
        return true;
    }

    /**
     * Check whether an archived file exists and is accessible.
     *
     * @param string $relname
     * @return bool
     */
    public static function archive_exists(string $relname): bool {
        if ($relname === '') {
            return false;
        }
        try {
            self::resolve_existing_path($relname);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Decrypt and stream an archived ZIP as an HTTP download.
     *
     * @param string $relname Relative archive filename
     * @param string $downloadname Suggested download filename
     * @return void
     */
    public static function stream_decrypted_download(string $relname, string $downloadname): void {
        $safedownload = self::sanitize_filename($downloadname);
        $tmpdir = make_request_directory('tm_cert_mig_dl');
        $tmpfile = $tmpdir . DIRECTORY_SEPARATOR . $safedownload;

        if (!self::read_decrypted_to_file($relname, $tmpfile)) {
            @unlink($tmpfile);
            throw new \moodle_exception('mig_exp_err_decrypt', 'local_tm_certification');
        }

        $filesize = @filesize($tmpfile);
        if ($filesize === false) {
            @unlink($tmpfile);
            throw new \moodle_exception('mig_exp_err_decrypt', 'local_tm_certification');
        }

        // Close session so download does not block other requests.
        if (class_exists('\core\session\manager')) {
            \core\session\manager::write_close();
        }

        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $safedownload . '"');
        header('Content-Length: ' . (string)$filesize);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');

        readfile($tmpfile);
        @unlink($tmpfile);
        exit;
    }

    /**
     * Compute disk usage statistics for the exports archive directory.
     *
     * @return array{archive_bytes:int,file_count:int,free_bytes:int,low_space_warning:bool}
     */
    public static function get_disk_stats(): array {
        global $CFG;

        $exportsdir = self::get_exports_dir();
        $archivebytes = 0;
        $filecount = 0;

        if (is_dir($exportsdir)) {
            $entries = @scandir($exportsdir);
            if (is_array($entries)) {
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..' || $entry === '.htaccess') {
                        continue;
                    }
                    $full = $exportsdir . DIRECTORY_SEPARATOR . $entry;
                    if (is_file($full)) {
                        $sz = @filesize($full);
                        if ($sz !== false) {
                            $archivebytes += (int)$sz;
                        }
                        $filecount++;
                    }
                }
            }
        }

        $statpath = is_dir($exportsdir) ? $exportsdir : (string)$CFG->dataroot;
        $free = @disk_free_space($statpath);
        $freebytes = ($free !== false) ? (int)$free : 0;

        return [
            'archive_bytes' => $archivebytes,
            'file_count' => $filecount,
            'free_bytes' => $freebytes,
            'low_space_warning' => ($freebytes > 0 && $freebytes < self::LOW_SPACE_BYTES),
        ];
    }
}
