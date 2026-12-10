<?php
/**
 * ZIP security, structure, and SHA-256 integrity validator for migration packages (v1.0.0).
 *
 * Enforces path traversal protection, whitelist paths, symlink rejection,
 * zip bomb guards, manifest contract verification, and per-file SHA-256 verification.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification\migration;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/archive_store.php');

class package_validator {

    const SCHEMA = 'tm_cert_migration';
    const FORMAT_VERSION = '1.0.0';

    const MAX_ZIP_BYTES = 268435456;           // 256 MB
    const MAX_ENTRIES = 20000;
    const MAX_SINGLE_UNCOMPRESSED = 134217728; // 128 MB
    const MAX_TOTAL_UNCOMPRESSED = 536870912;  // 512 MB
    const BOMB_RATIO_THRESHOLD = 100;
    const BOMB_MIN_UNCOMPRESSED = 52428800;    // 50 MB

    /**
     * Required JSON files in data/ directory.
     *
     * @return string[]
     */
    public static function required_data_files(): array {
        return [
            'data/site_context.json',
            'data/users.json',
            'data/cert_catalog.json',
            'data/cert_sessions.json',
            'data/quiz_attempts.json',
            'data/grades_attendance_certs.json',
            'data/attachments_index.json',
        ];
    }

    /**
     * Validate ZIP security, manifest, checksums, and load all JSON data files.
     *
     * @param string $zippath
     * @param bool $checkdiskspace
     * @return array{
     *   ok:bool,
     *   errors:string[],
     *   manifest:array,
     *   checksums:array,
     *   data:array,
     *   zipsha256:string,
     *   zipsize:int
     * }
     */
    public static function validate_and_load(string $zippath, bool $checkdiskspace = true): array {
        $result = [
            'ok' => false,
            'errors' => [],
            'manifest' => [],
            'checksums' => [],
            'data' => [],
            'zipsha256' => '',
            'zipsize' => 0,
        ];

        if (!class_exists('ZipArchive')) {
            $result['errors'][] = 'PHP ZipArchive extension is not available.';
            return $result;
        }

        if ($zippath === '' || !is_file($zippath) || !is_readable($zippath)) {
            $result['errors'][] = 'Migration ZIP file does not exist or is not readable.';
            return $result;
        }

        $zipsize = @filesize($zippath);
        if ($zipsize === false || $zipsize <= 0) {
            $result['errors'][] = 'Migration ZIP file is empty.';
            return $result;
        }
        $result['zipsize'] = (int)$zipsize;

        if ($zipsize > self::MAX_ZIP_BYTES) {
            $result['errors'][] = 'Migration ZIP exceeds maximum allowed size (256 MB).';
            return $result;
        }

        // Magic bytes check: PK\x03\x04.
        $fh = @fopen($zippath, 'rb');
        if ($fh === false) {
            $result['errors'][] = 'Unable to open migration ZIP file.';
            return $result;
        }
        $magic = fread($fh, 4);
        fclose($fh);
        if ($magic !== "PK\x03\x04") {
            $result['errors'][] = 'Invalid ZIP magic bytes (expected PK\\x03\\x04).';
            return $result;
        }

        if ($checkdiskspace) {
            $disk = archive_store::check_disk_space((int)$zipsize);
            if (!$disk['ok']) {
                $result['errors'][] = 'Insufficient free disk space in dataroot for safe import and archive.';
                return $result;
            }
        }

        $zipsha256 = @hash_file('sha256', $zippath);
        if ($zipsha256 === false) {
            $result['errors'][] = 'Unable to compute ZIP SHA-256 digest.';
            return $result;
        }
        $result['zipsha256'] = $zipsha256;

        $zip = new \ZipArchive();
        $openrc = $zip->open($zippath);
        if ($openrc !== true) {
            $result['errors'][] = 'Failed to open ZIP archive (code ' . (int)$openrc . ').';
            return $result;
        }

        try {
            $numfiles = (int)$zip->numFiles;
            if ($numfiles <= 0) {
                $result['errors'][] = 'ZIP archive contains no entries.';
                $zip->close();
                return $result;
            }
            if ($numfiles > self::MAX_ENTRIES) {
                $result['errors'][] = 'ZIP archive exceeds maximum entry count (' . self::MAX_ENTRIES . ').';
                $zip->close();
                return $result;
            }

            $totaluncompressed = 0;
            $totalcompressed = 0;
            $entrymap = [];

            for ($i = 0; $i < $numfiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (!is_string($name) || $name === '') {
                    $result['errors'][] = 'ZIP contains an empty entry name at index ' . $i . '.';
                    $zip->close();
                    return $result;
                }

                // Reject control chars, backslash, leading slash, drive colon, or traversal.
                if (preg_match('/[\x00-\x1F\x7F]/', $name)
                        || strpos($name, '\\') !== false
                        || substr($name, 0, 1) === '/'
                        || strpos($name, ':') !== false
                        || strpos($name, '..') !== false) {
                    $result['errors'][] = 'Disallowed path characters or path traversal detected: ' . $name;
                    $zip->close();
                    return $result;
                }

                // Strict whitelist for every entry.
                if (!preg_match('/^(manifest\.json|checksums\.json|data\/[a-z0-9_]+\.json|attachments\/[0-9a-f]{40})$/', $name)) {
                    $result['errors'][] = 'ZIP entry not in strict whitelist: ' . $name;
                    $zip->close();
                    return $result;
                }

                // Reject duplicate entry names.
                if (isset($entrymap[$name])) {
                    $result['errors'][] = 'Duplicate ZIP entry detected: ' . $name;
                    $zip->close();
                    return $result;
                }

                // Reject Unix symlinks via external attributes.
                $opsys = 0;
                $attr = 0;
                if ($zip->getExternalAttributesIndex($i, $opsys, $attr)) {
                    $unixmode = ($attr >> 16) & 0170000;
                    if ($unixmode === 0120000) {
                        $result['errors'][] = 'Symlink entry is forbidden in migration ZIP: ' . $name;
                        $zip->close();
                        return $result;
                    }
                }

                $stat = $zip->statIndex($i);
                if (!is_array($stat)) {
                    $result['errors'][] = 'Unable to stat ZIP entry: ' . $name;
                    $zip->close();
                    return $result;
                }
                $uncomp = (int)($stat['size'] ?? 0);
                $comp = (int)($stat['comp_size'] ?? 0);
                if ($uncomp < 0 || $uncomp > self::MAX_SINGLE_UNCOMPRESSED) {
                    $result['errors'][] = 'ZIP entry exceeds single uncompressed limit (128 MB): ' . $name;
                    $zip->close();
                    return $result;
                }
                $totaluncompressed += $uncomp;
                $totalcompressed += max(0, $comp);
                if ($totaluncompressed > self::MAX_TOTAL_UNCOMPRESSED) {
                    $result['errors'][] = 'ZIP total uncompressed size exceeds limit (512 MB).';
                    $zip->close();
                    return $result;
                }

                $entrymap[$name] = $i;
            }

            // Zip bomb compression ratio check.
            if ($totaluncompressed > self::BOMB_MIN_UNCOMPRESSED) {
                $denom = max(1, $totalcompressed);
                if (($totaluncompressed / $denom) > self::BOMB_RATIO_THRESHOLD) {
                    $result['errors'][] = 'ZIP compression ratio exceeds safe threshold (possible zip bomb).';
                    $zip->close();
                    return $result;
                }
            }

            // Required entries check.
            $required = array_merge(['manifest.json', 'checksums.json'], self::required_data_files());
            foreach ($required as $req) {
                if (!isset($entrymap[$req])) {
                    $result['errors'][] = 'Missing required file in migration ZIP: ' . $req;
                }
            }
            if (!empty($result['errors'])) {
                $zip->close();
                return $result;
            }

            // Read and validate manifest.json.
            $manifestraw = $zip->getFromIndex($entrymap['manifest.json']);
            $manifest = is_string($manifestraw) ? json_decode($manifestraw, true) : null;
            if (!is_array($manifest)) {
                $result['errors'][] = 'manifest.json is not valid JSON.';
                $zip->close();
                return $result;
            }
            if (($manifest['schema'] ?? '') !== self::SCHEMA) {
                $result['errors'][] = 'Invalid manifest schema (expected ' . self::SCHEMA . ').';
            }
            if (($manifest['format_version'] ?? '') !== self::FORMAT_VERSION) {
                $result['errors'][] = 'Unsupported format_version (expected ' . self::FORMAT_VERSION . ').';
            }
            foreach (['package_id', 'source_site', 'export_time', 'date_from', 'date_to', 'payload_sha256'] as $reqfield) {
                if (!array_key_exists($reqfield, $manifest) || $manifest[$reqfield] === '' || $manifest[$reqfield] === null) {
                    $result['errors'][] = 'Missing required manifest field: ' . $reqfield;
                }
            }
            if (!empty($result['errors'])) {
                $zip->close();
                return $result;
            }

            // Read and validate checksums.json.
            $checksumsraw = $zip->getFromIndex($entrymap['checksums.json']);
            if (!is_string($checksumsraw) || $checksumsraw === '') {
                $result['errors'][] = 'checksums.json is empty or unreadable.';
                $zip->close();
                return $result;
            }
            $checksums = json_decode($checksumsraw, true);
            if (!is_array($checksums)) {
                $result['errors'][] = 'checksums.json is not valid JSON.';
                $zip->close();
                return $result;
            }

            // Verify manifest.payload_sha256 against checksums.json.
            $expectedpayload = strtolower(trim((string)$manifest['payload_sha256']));
            $actualrawsha = hash('sha256', $checksumsraw);
            $sortedchecksums = $checksums;
            ksort($sortedchecksums);
            $actualcanonsha = hash('sha256', json_encode($sortedchecksums, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            if (!hash_equals($expectedpayload, $actualrawsha) && !hash_equals($expectedpayload, $actualcanonsha)) {
                $result['errors'][] = 'manifest.payload_sha256 does not match checksums.json.';
                $zip->close();
                return $result;
            }

            // Every data/* and attachments/* entry in ZIP must be listed in checksums.json.
            foreach ($entrymap as $ename => $eidx) {
                if ($ename === 'manifest.json' || $ename === 'checksums.json') {
                    continue;
                }
                if (!isset($checksums[$ename])) {
                    $result['errors'][] = 'ZIP entry missing from checksums.json: ' . $ename;
                }
            }

            // Verify SHA-256 of EVERY file in checksums.json and load data/*.json.
            $loadeddata = [];
            foreach ($checksums as $relpath => $expectedsha) {
                if (!is_string($relpath) || !is_string($expectedsha)) {
                    $result['errors'][] = 'Malformed entry in checksums.json.';
                    continue;
                }
                if (!isset($entrymap[$relpath])) {
                    $result['errors'][] = 'File listed in checksums.json is missing from ZIP: ' . $relpath;
                    continue;
                }
                $bytes = $zip->getFromIndex($entrymap[$relpath]);
                if (!is_string($bytes)) {
                    $result['errors'][] = 'Unable to read entry from ZIP: ' . $relpath;
                    continue;
                }
                $actualsha = hash('sha256', $bytes);
                if (!hash_equals(strtolower(trim($expectedsha)), $actualsha)) {
                    $result['errors'][] = 'SHA-256 mismatch for ' . $relpath . '.';
                    continue;
                }

                if (substr($relpath, 0, 5) === 'data/' && substr($relpath, -5) === '.json') {
                    $decoded = json_decode($bytes, true);
                    if (!is_array($decoded)) {
                        $result['errors'][] = 'Invalid JSON in ' . $relpath . '.';
                        continue;
                    }
                    $datakey = substr($relpath, 5, -5);
                    $loadeddata[$datakey] = $decoded;
                }
            }

            $zip->close();

            if (!empty($result['errors'])) {
                return $result;
            }

            $result['ok'] = true;
            $result['manifest'] = $manifest;
            $result['checksums'] = $checksums;
            $result['data'] = $loadeddata;
            return $result;
        } catch (\Throwable $e) {
            $zip->close();
            $result['errors'][] = 'ZIP validation error: ' . $e->getMessage();
            return $result;
        }
    }

    /**
     * Read verified attachment bytes from a validated ZIP by contenthash.
     *
     * @param string $zippath
     * @param string $contenthash 40-char lowercase hex SHA-1
     * @return string|null
     */
    public static function read_attachment_bytes(string $zippath, string $contenthash): ?string {
        if (!preg_match('/^[0-9a-f]{40}$/', $contenthash)) {
            return null;
        }
        $zip = new \ZipArchive();
        if ($zip->open($zippath) !== true) {
            return null;
        }
        $bytes = $zip->getFromName('attachments/' . $contenthash);
        $zip->close();
        return is_string($bytes) ? $bytes : null;
    }
}
