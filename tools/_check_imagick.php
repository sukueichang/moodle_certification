<?php
/**
 * Quick host probe (no Moodle bootstrap). Prefer plugin CLI on the VM:
 *   php local/tm_certification/cli/diagnose_cert_thumbnails.php
 */
echo 'imagick=' . (extension_loaded('imagick') ? 'yes' : 'no') . PHP_EOL;
echo 'gd=' . (extension_loaded('gd') ? 'yes' : 'no') . PHP_EOL;
$disabled = (string)ini_get('disable_functions');
echo 'disable_functions=' . $disabled . PHP_EOL;
$df = array_change_key_case(array_flip(array_filter(array_map('trim', explode(',', $disabled)))), CASE_LOWER);
echo 'proc_open=' . ((function_exists('proc_open') && !isset($df['proc_open'])) ? 'yes' : 'no') . PHP_EOL;
echo 'exec=' . ((function_exists('exec') && !isset($df['exec'])) ? 'yes' : 'no') . PHP_EOL;
if (extension_loaded('imagick')) {
    $i = new Imagick();
    $formats = $i->queryFormats('PDF');
    echo 'pdf_formats=' . (empty($formats) ? 'none' : implode(',', $formats)) . PHP_EOL;
}
foreach (['/bin/gs', '/usr/bin/gs'] as $bin) {
    echo 'gs_file:' . $bin . '=' . (is_file($bin) ? 'yes' : 'no')
        . ' exec=' . (is_executable($bin) ? 'yes' : 'no') . PHP_EOL;
}
if (function_exists('exec') && !isset($df['exec'])) {
    foreach (['/bin/gs', '/usr/bin/gs', 'gs'] as $bin) {
        $out = [];
        $code = 0;
        @exec(escapeshellarg($bin) . ' --version 2>&1', $out, $code);
        if (!empty($out)) {
            echo 'gs_version:' . $bin . '=' . $out[0] . PHP_EOL;
        }
    }
    if (is_executable('/usr/bin/rpm')) {
        $out = [];
        @exec('/usr/bin/rpm -q --qf %{NAME}-%{VERSION}-%{RELEASE} ghostscript 2>&1', $out, $code);
        echo 'gs_rpm=' . (isset($out[0]) ? $out[0] : 'unknown') . PHP_EOL;
    }
}
