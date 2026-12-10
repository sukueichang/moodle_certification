<?php
/**
 * Encrypted permanent archive store for Site B migration imports and pre-import backups.
 *
 * Stored under $CFG->dataroot/tm_cert_migration/{imports,backups} (outside webroot),
 * encrypted at rest using AES-256-CBC + HMAC-SHA256 (Encrypt-then-MAC).
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\migration;

defined('MOODLE_INTERNAL') || die();

class archive_store {

    const MAGIC = 'TMCM1';
    const CIPHER = 'aes-256-cbc';
    const ALLOWED_SUBDIRS = ['imports', 'backups'];
    const MIN_FREE_BYTES = 524288000; // 500 MB

    /**
     * Base directory outside webroot.
     *
     * @return string
     */
    public static function base_dir(): string {
        global $CFG;
        return rtrim($CFG->dataroot, '/\\') . DIRECTORY_SEPARATOR . 'tm_cert_migration';
    }

    /**
     * Ensure archive directories, .htaccess guards, and encryption key exist.
     *
     * @return void
     * @throws \moodle_exception
     */
    public static function ensure_dirs(): void {
        $base = self::base_dir();
        if (!is_dir($base)) {
            if (!@mkdir($base, 0700, true) && !is_dir($base)) {
                throw new \moodle_exception('mig_imp_err_archive_dir', 'local_tm_certification', '', $base);
            }
        }
        @chmod($base, 0700);
        self::write_guard_files($base);

        foreach (self::ALLOWED_SUBDIRS as $sub) {
            $dir = $base . DIRECTORY_SEPARATOR . $sub;
            if (!is_dir($dir)) {
                if (!@mkdir($dir, 0700, true) && !is_dir($dir)) {
                    throw new \moodle_exception('mig_imp_err_archive_dir', 'local_tm_certification', '', $dir);
                }
            }
            @chmod($dir, 0700);
            self::write_guard_files($dir);
        }

        // Ensure key exists.
        self::get_keys();
    }

    /**
     * Write .htaccess and index.html deny guards inside a directory.
     *
     * @param string $dir
     * @return void
     */
    protected static function write_guard_files(string $dir): void {
        $htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!file_exists($htaccess)) {
            @file_put_contents($htaccess, "Require all denied\nOrder deny,allow\nDeny from all\n");
            @chmod($htaccess, 0600);
        }
        $index = $dir . DIRECTORY_SEPARATOR . 'index.html';
        if (!file_exists($index)) {
            @file_put_contents($index, '');
            @chmod($index, 0600);
        }
    }

    /**
     * Load or generate 64-byte master key (32-byte AES key + 32-byte HMAC key).
     *
     * @return array{enc:string,mac:string}
     * @throws \moodle_exception
     */
    protected static function get_keys(): array {
        $keypath = self::base_dir() . DIRECTORY_SEPARATOR . '.archive.key';
        if (!file_exists($keypath)) {
            $raw = random_bytes(64);
            $written = @file_put_contents($keypath, $raw, LOCK_EX);
            if ($written !== 64) {
                throw new \moodle_exception('mig_imp_err_archive_key', 'local_tm_certification');
            }
            @chmod($keypath, 0600);
        } else {
            $raw = @file_get_contents($keypath);
            if ($raw === false || strlen($raw) < 64) {
                throw new \moodle_exception('mig_imp_err_archive_key', 'local_tm_certification');
            }
        }
        return [
            'enc' => substr($raw, 0, 32),
            'mac' => substr($raw, 32, 32),
        ];
    }

    /**
     * Validate subdir name.
     *
     * @param string $subdir
     * @return string
     * @throws \moodle_exception
     */
    protected static function validate_subdir(string $subdir): string {
        if (!in_array($subdir, self::ALLOWED_SUBDIRS, true)) {
            throw new \moodle_exception('mig_imp_err_archive_path', 'local_tm_certification', '', $subdir);
        }
        return $subdir;
    }

    /**
     * Sanitize relative archive filename (no path traversal).
     *
     * @param string $filename
     * @return string
     * @throws \moodle_exception
     */
    public static function sanitize_relname(string $filename): string {
        $clean = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);
        if ($clean === null || $clean === '' || $clean === '.' || $clean === '..' || strpos($clean, '..') !== false) {
            throw new \moodle_exception('mig_imp_err_archive_path', 'local_tm_certification', '', $filename);
        }
        return $clean;
    }

    /**
     * Resolve full path inside allowed subdir.
     *
     * @param string $subdir
     * @param string $relname
     * @return string
     * @throws \moodle_exception
     */
    protected static function resolve_path(string $subdir, string $relname): string {
        $subdir = self::validate_subdir($subdir);
        $clean = self::sanitize_relname($relname);
        return self::base_dir() . DIRECTORY_SEPARATOR . $subdir . DIRECTORY_SEPARATOR . $clean;
    }

    /**
     * Encrypt plaintext using AES-256-CBC + HMAC-SHA256.
     *
     * @param string $plaintext
     * @return string
     * @throws \moodle_exception
     */
    protected static function encrypt_bytes(string $plaintext): string {
        if (!function_exists('openssl_encrypt')) {
            throw new \moodle_exception('mig_imp_err_openssl', 'local_tm_certification');
        }
        $keys = self::get_keys();
        $ivlen = openssl_cipher_iv_length(self::CIPHER);
        $iv = random_bytes($ivlen);
        $cipher = openssl_encrypt($plaintext, self::CIPHER, $keys['enc'], OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            throw new \moodle_exception('mig_imp_err_encrypt', 'local_tm_certification');
        }
        $mac = hash_hmac('sha256', self::MAGIC . $iv . $cipher, $keys['mac'], true);
        return self::MAGIC . $iv . $mac . $cipher;
    }

    /**
     * Decrypt payload and verify HMAC-SHA256.
     *
     * @param string $blob
     * @return string|null
     */
    protected static function decrypt_bytes(string $blob): ?string {
        if (!function_exists('openssl_decrypt')) {
            return null;
        }
        $magiclen = strlen(self::MAGIC);
        $ivlen = openssl_cipher_iv_length(self::CIPHER);
        $maclen = 32;
        if (strlen($blob) <= $magiclen + $ivlen + $maclen) {
            return null;
        }
        if (substr($blob, 0, $magiclen) !== self::MAGIC) {
            return null;
        }
        $iv = substr($blob, $magiclen, $ivlen);
        $mac = substr($blob, $magiclen + $ivlen, $maclen);
        $cipher = substr($blob, $magiclen + $ivlen + $maclen);

        $keys = self::get_keys();
        $expected = hash_hmac('sha256', self::MAGIC . $iv . $cipher, $keys['mac'], true);
        if (!hash_equals($expected, $mac)) {
            return null;
        }
        $plain = openssl_decrypt($cipher, self::CIPHER, $keys['enc'], OPENSSL_RAW_DATA, $iv);
        if ($plain === false) {
            return null;
        }
        return $plain;
    }

    /**
     * Encrypt and store a source file into the permanent archive.
     *
     * @param string $subdir 'imports' or 'backups'
     * @param string $sourcefilepath
     * @param string $filename target relative filename
     * @return string Stored relative filename
     * @throws \moodle_exception
     */
    public static function store_encrypted(string $subdir, string $sourcefilepath, string $filename): string {
        if (!is_file($sourcefilepath) || !is_readable($sourcefilepath)) {
            throw new \moodle_exception('mig_imp_err_archive_write', 'local_tm_certification', '', $sourcefilepath);
        }
        $plaintext = @file_get_contents($sourcefilepath);
        if ($plaintext === false) {
            throw new \moodle_exception('mig_imp_err_archive_write', 'local_tm_certification', '', $sourcefilepath);
        }
        return self::store_encrypted_string($subdir, $plaintext, $filename);
    }

    /**
     * Encrypt and store a string into the permanent archive (atomic temp + rename).
     *
     * @param string $subdir 'imports' or 'backups'
     * @param string $plaintext
     * @param string $filename
     * @return string Stored relative filename
     * @throws \moodle_exception
     */
    public static function store_encrypted_string(string $subdir, string $plaintext, string $filename): string {
        self::ensure_dirs();
        $relname = self::sanitize_relname($filename);
        $dest = self::resolve_path($subdir, $relname);
        $dir = dirname($dest);
        if (!is_dir($dir) || !is_writable($dir)) {
            throw new \moodle_exception('mig_imp_err_archive_write', 'local_tm_certification', '', $relname);
        }
        $blob = self::encrypt_bytes($plaintext);
        $tmp = $dest . '.tmp.' . bin2hex(random_bytes(6));
        $written = @file_put_contents($tmp, $blob, LOCK_EX);
        if ($written === false || $written !== strlen($blob)) {
            @unlink($tmp);
            throw new \moodle_exception('mig_imp_err_archive_write', 'local_tm_certification', '', $relname);
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $dest)) {
            @unlink($tmp);
            throw new \moodle_exception('mig_imp_err_archive_write', 'local_tm_certification', '', $relname);
        }
        return $relname;
    }

    /**
     * Check whether an archived file exists and is readable.
     *
     * @param string $subdir
     * @param string $relname
     * @return bool
     */
    public static function archive_exists(string $subdir, string $relname): bool {
        try {
            $path = self::resolve_path($subdir, $relname);
        } catch (\Throwable $e) {
            return false;
        }
        return is_file($path) && is_readable($path);
    }

    /**
     * Read and decrypt an archived file into a string.
     *
     * @param string $subdir
     * @param string $relname
     * @return string|null
     */
    public static function read_decrypted_string(string $subdir, string $relname): ?string {
        try {
            $path = self::resolve_path($subdir, $relname);
        } catch (\Throwable $e) {
            return null;
        }
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }
        $blob = @file_get_contents($path);
        if ($blob === false) {
            return null;
        }
        return self::decrypt_bytes($blob);
    }

    /**
     * Read and decrypt an archived file directly to a destination file path.
     *
     * @param string $subdir
     * @param string $relname
     * @param string $destpath
     * @return bool
     */
    public static function read_decrypted_to_file(string $subdir, string $relname, string $destpath): bool {
        $plain = self::read_decrypted_string($subdir, $relname);
        if ($plain === null) {
            return false;
        }
        $written = @file_put_contents($destpath, $plain, LOCK_EX);
        return ($written !== false && $written === strlen($plain));
    }

    /**
     * Stream a decrypted archive file as a browser download.
     *
     * @param string $subdir
     * @param string $relname
     * @param string $downloadname
     * @param string $contenttype
     * @return void
     * @throws \moodle_exception
     */
    public static function stream_decrypted_download(
        string $subdir,
        string $relname,
        string $downloadname,
        string $contenttype = 'application/zip'
    ): void {
        $plain = self::read_decrypted_string($subdir, $relname);
        if ($plain === null) {
            throw new \moodle_exception('mig_imp_err_archive_missing', 'local_tm_certification');
        }
        $safename = self::sanitize_relname($downloadname);
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: ' . $contenttype);
        header('Content-Disposition: attachment; filename="' . $safename . '"');
        header('Content-Length: ' . strlen($plain));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        echo $plain;
        exit;
    }

    /**
     * Check whether dataroot has sufficient free disk space for an import.
     *
     * @param int $zipsize
     * @return array{ok:bool,free_bytes:float,required_bytes:int}
     */
    public static function check_disk_space(int $zipsize): array {
        global $CFG;
        $base = self::base_dir();
        $checkpath = is_dir($base) ? $base : $CFG->dataroot;
        $free = @disk_free_space($checkpath);
        $required = max(self::MIN_FREE_BYTES, 3 * max(0, $zipsize));
        if ($free === false) {
            return [
                'ok' => true,
                'free_bytes' => -1.0,
                'required_bytes' => $required,
            ];
        }
        return [
            'ok' => ($free >= $required),
            'free_bytes' => (float)$free,
            'required_bytes' => $required,
        ];
    }

    /**
     * Gather disk usage statistics for imports and backups archives.
     *
     * @return array{
     *   base_dir:string,
     *   imports_count:int,
     *   imports_bytes:int,
     *   backups_count:int,
     *   backups_bytes:int,
     *   total_bytes:int,
     *   free_bytes:float
     * }
     */
    public static function get_disk_stats(): array {
        global $CFG;
        $base = self::base_dir();
        $stats = [
            'base_dir' => $base,
            'imports_count' => 0,
            'imports_bytes' => 0,
            'backups_count' => 0,
            'backups_bytes' => 0,
            'total_bytes' => 0,
            'free_bytes' => 0.0,
        ];

        foreach (self::ALLOWED_SUBDIRS as $sub) {
            $dir = $base . DIRECTORY_SEPARATOR . $sub;
            if (!is_dir($dir)) {
                continue;
            }
            $entries = @scandir($dir);
            if (!is_array($entries)) {
                continue;
            }
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..' || $entry === '.htaccess' || $entry === 'index.html') {
                    continue;
                }
                $full = $dir . DIRECTORY_SEPARATOR . $entry;
                if (is_file($full)) {
                    $sz = (int)@filesize($full);
                    $stats[$sub . '_count']++;
                    $stats[$sub . '_bytes'] += $sz;
                    $stats['total_bytes'] += $sz;
                }
            }
        }

        $checkpath = is_dir($base) ? $base : $CFG->dataroot;
        $free = @disk_free_space($checkpath);
        $stats['free_bytes'] = ($free === false) ? -1.0 : (float)$free;
        $stats['low_space_warning'] = ($free !== false && $free < self::MIN_FREE_BYTES);
        return $stats;
    }
}
